<?php
/**
 * 性能基准 CLI（v1.17.0 融合口径修订）
 *
 * 编译路径基准：校验开（融合单遍）/校验关（跳过结构校验）耗时对比——
 * 结构校验残余成本、流式内存峰值的可复现测量（性能回归自测工具）。
 *
 * v1.17.0 起诊断单遍融合：结构校验内联编译循环，词法只走一遍——
 * 双口径百分比同时报告（历史版本只报 delta/off 分母，口径偏大）。
 *
 * 用法：
 *   php scripts/benchmark.php [模板大小KB，默认 400]
 *
 * 输出：
 *   - 编译时间（校验开/关，多轮中位数）
 *   - 校验成本差值（ms + delta/on 与 delta/off 双口径百分比）
 *   - 编译内存峰值（占模板大小倍数）
 *
 * @author Zandy
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "本脚本仅允许 CLI 运行\n");
    exit(1);
}

$sizeKB = isset($argv[1]) ? max(10, (int)$argv[1]) : 400;
require_once dirname(__DIR__) . '/Template.php';
Zandy_Template::setSiteConf(array(
    'tplBaseDir' => sys_get_temp_dir() . '/',
    'tplCacheBaseDir' => sys_get_temp_dir() . '/',
    'tplDir' => sys_get_temp_dir() . '/',
));

// 生成测试模板（if/foreach 嵌套 + 输出指令 + 静态文本——真实形态）
// v1.17.0 修正：历史按 210B/迭代估算导致实际大小 ≈ 参数 × 4（传 400
// 生成 1695KB，测量口径失真）——改为累积到精确目标大小
$parts = array();
$i = 0;
while (strlen(implode('', $parts)) < $sizeKB * 1024) {
    $parts[] = "<!--{if \$a}--><div class=\"row{$i}\"><!--{foreach \$items as \$it}--><span>{\$it}</span><!--{/foreach}--></div><!--{/if}-->";
    $parts[] = str_repeat("静态段落静态段落静态段落静态段落静态段落静态段落\n", 10);
    $i++;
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
    Zandy_Template::parse($tpl, Zandy_Template::siteConfValue('tplDir'), Zandy_Template::siteConfValue('tplCacheBaseDir'));
});
Zandy_Template::setValidationEnabled(false);
$tOff = medianMs(function () use ($tpl) {
    Zandy_Template::parse($tpl, Zandy_Template::siteConfValue('tplDir'), Zandy_Template::siteConfValue('tplCacheBaseDir'));
});

$peak = memory_get_peak_usage(true);
echo "校验开（融合单遍：结构校验内联编译循环）: " . round($tOn, 1) . "ms\n";
echo "校验关（跳过结构校验）: " . round($tOff, 1) . "ms\n";
$delta = $tOn - $tOff;
echo "校验成本差值: " . round($delta, 1) . "ms";
if ($delta > 0) {
    // 双口径（v1.17.0 修订）：delta/on = 相对当前默认开启态的真实降幅
    //（用户视角）；delta/off = 历史口径（相对关闭态，数值偏大仅作对照）
    echo "（delta/on " . round($delta / max($tOn, 0.01) * 100, 1) . "%"
        . " / delta/off " . round($delta / max($tOff, 0.01) * 100, 1) . "% 对照口径）";
} elseif ($delta < 0) {
    // 负差值 = 本次运行负载噪声（校验成本不可能为负）——明示避免误读
    echo "（本次运行为负载噪声：差值为负不代表校验零成本，建议空闲时复测）";
}
echo "\n";

// 栅栏展示上下文步骤独立测量（literalizeDisplayFences 单遍）——
// 与编译全程区分口径：无栅栏输入 strpos 早退；含栅栏输入含配对与包裹
$rm = new ReflectionMethod('Zandy_Template', 'literalizeDisplayFences');
if (PHP_VERSION_ID < 80100) {
    $rm->setAccessible(true);
}
$tplFenced = preg_replace('/(\r?\n)/', "$1\n```\n<!--{if \$f}-->示例<!--{/if}-->\n```$1", $tpl, 200);
$tFenceNone = medianMs(function () use ($rm, $tpl) {
    $rm->invoke(null, $tpl);
});
$tFenceHit = medianMs(function () use ($rm, $tplFenced) {
    $rm->invoke(null, $tplFenced);
});
echo "栅栏步（无栅栏模板·早退路径）: " . round($tFenceNone, 2) . "ms\n";
echo "栅栏步（含 200 组栅栏）: " . round($tFenceHit, 2) . "ms\n";

echo "编译内存峰值: " . round($peak / 1048576, 1) . "MB（模板的 " . round($peak / $tplSize, 1) . "×）\n";
echo "\n提示：v1.17.0 起诊断单遍融合，校验成本已大幅下降——\n生产环境建议保持默认开启（结构错误编译期拦截，消息质量完整）。\n";
