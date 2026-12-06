<?php
/**
 * 展示上下文（markdown 代码栅栏）示例（v1.17.0）
 *
 * 展示行首 ``` / ~~~ 代码栅栏的展示上下文语义：
 * - 栅栏内的指令标签逐字输出——不执行、不产生结构诊断
 * - 文档类模板内嵌语法示例不再需要手动 literal 包裹
 * - 栅栏外指令照常解析执行
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
);

if (!is_dir($tplDir)) {
    mkdir($tplDir, 0777, true);
}
file_put_contents($tplDir . 'display_fence_demo.htm',
    "## 语法速览\n" .
    "\n" .
    "```\n" .
    "<!--{if \$user}-->欢迎回来<!--{/if}-->\n" .
    "```\n" .
    "\n" .
    "栅栏外照常执行：" .
    '<!--{if $user}-->你好，{$user}<!--{/if}-->' . "\n"
);

/* 栅栏内 if 指令逐字输出（即使 $user 未定义也不报错不执行）；
 * 栅栏外同一指令正常执行 */
$html = Zandy_Template::outString('display_fence_demo.htm', $tplDir, $cacheDir, true, array('user' => '张三'));
echo $html, "\n";

/* 断言形态（教学自检） */
$hasLiteralForm = strpos($html, '<!--{if $user}-->') !== false;
$hasExecuted = strpos($html, '你好，张三') !== false;
echo "栅栏内逐字保留: " . ($hasLiteralForm ? '是' : '否') . "\n";
echo "栅栏外正常执行: " . ($hasExecuted ? '是' : '否') . "\n";
