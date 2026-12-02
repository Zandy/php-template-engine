<?php
/**
 * 性能基准 CLI（v1.16.0，B4 配套）
 *
 * 编译路径基准：校验开（流式两遍）/校验关（单遍）的编译耗时对比——
 * 诊断遍成本、流式内存峰值的可复现测量（性能回归自测工具）。
 *
 * 用法：
 *   php scripts/benchmark.php [模板大小KB，默认 420]
 *
 * 输出：
 *   - 编译时间（校验开/关，多轮中位数）
 *   - 诊断遍成本差值（ms 与百分比）
 *   - 编译内存峰值（占模板大小倍数）
 *
 * @author Zandy
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "本脚本仅允许 CLI 运行\n");
    exit(1);
}

$sizeKB = isset($argv[1]) ? max(10, (int)$argv[1]) : 420;
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => sys_get_temp_dir() . '/',
    'tplCacheBaseDir' => sys_get_temp_dir() . '/',
    'tplDir' => sys_get_temp_dir() . '/',
);

require_once dirname(__DIR__) . '/Template.php';

// 生成测试模板（if/foreach 嵌套 + 输出指令 + 静态文本——真实形态）
$parts = array();
for ($i = 0; $i < (int)($sizeKB * 1024 / 210); $i++) {
    $parts[] = "<!--{if \$a}--><div class=\"row{$i}\"><!--{foreach \$items as \$it}--><span>{\$it}</span><!--{/foreach}--></div><!--{/if}-->";
    $parts[] = str_repeat("静态段落静态段落静态段落静态段落静态段落静态段落\n", 10);
}
$tpl = implode('', $parts);
$tplSize = strlen($tpl);

function medianMs($fn, $rounds = 5)
{
    $times = array();
    for ($i = 0; $i < $rounds; $i++) {
        $t0 = microtime(true);
        $fn();
        $times[] = (microtime(true) - $t0) * 1000;
    }
    sort($times);
    return $times[(int)(count($times) / 2)];
}

echo "模板: " . round($tplSize / 1024) . "KB（if/foreach 嵌套 + 静态文本）\n";

Zandy_Template::setValidationEnabled(true);
$tOn = medianMs(function () use ($tpl) {
    Zandy_Template::parse($tpl, $GLOBALS['siteConf']['tplDir'], $GLOBALS['siteConf']['tplCacheBaseDir']);
});
Zandy_Template::setValidationEnabled(false);
$tOff = medianMs(function () use ($tpl) {
    Zandy_Template::parse($tpl, $GLOBALS['siteConf']['tplDir'], $GLOBALS['siteConf']['tplCacheBaseDir']);
});

$peak = memory_get_peak_usage(true);
echo "校验开（流式两遍：诊断 Gen + 编译 Gen）: " . round($tOn, 1) . "ms\n";
echo "校验关（单遍 Gen）: " . round($tOff, 1) . "ms\n";
echo "诊断遍成本差值: " . round($tOn - $tOff, 1) . "ms（" . round(($tOn - $tOff) / max($tOff, 0.01) * 100) . "% 编译时间）\n";
echo "编译内存峰值: " . round($peak / 1048576, 1) . "MB（模板的 " . round($peak / $tplSize, 1) . "×）\n";
echo "\n提示：诊断融合（单遍完成诊断+编译）可省去上表差值——\n当前架构下生产环境可用 setValidationEnabled(false) 关闭校验获取同等收益。\n";
