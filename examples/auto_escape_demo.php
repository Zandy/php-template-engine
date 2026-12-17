<?php
/**
 * 自动 HTML 转义功能示例
 *
 * 展示 auto_escape 配置的三种状态：
 * 1. auto_escape=true - 自动转义所有变量
 * 2. auto_escape=false - 显式关闭自动转义
 * 3. auto_escape 不设置 - 默认行为（不自动转义）
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/builtin.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

// 实例化引擎（tplDir/cacheDir 便捷键——自动联动路径校验基准目录）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$engine = Zpte::engine(array(
    'tplDir' => $tplDir,
    'cacheDir' => $cacheDir,
));

// 准备测试数据
$testData = array(
    'title' => '<h1>标题</h1>',
    'content' => '<p>内容 & 说明</p>',
    'script' => '<script>alert("XSS")</script>',
    'normal' => '普通文本',
);

// 将数据放入全局变量
foreach ($testData as $key => $value) {
    $GLOBALS[$key] = $value;
}

echo "=== 测试 1: auto_escape 不设置（默认行为）===\n";
unset($GLOBALS['siteConf']['auto_escape']);
// 强制刷新缓存，确保使用正确的配置
$html = $engine->outString('auto_escape_demo.zpte.htm', null, true);
echo $html;
echo "\n\n";

echo "=== 测试 2: auto_escape=false（显式关闭）===\n";
$GLOBALS['siteConf']['auto_escape'] = false;
// 强制刷新缓存，确保使用正确的配置
$html = $engine->outString('auto_escape_demo.zpte.htm', null, true);
echo $html;
echo "\n\n";

echo "=== 测试 3: auto_escape=true（自动转义）===\n";
$GLOBALS['siteConf']['auto_escape'] = true;
// 强制刷新缓存，确保使用正确的配置
$html = $engine->outString('auto_escape_demo.zpte.htm', null, true);
echo $html;
echo "\n\n";

echo "=== 测试 4: auto_escape=true + raw 过滤器 ===\n";
$GLOBALS['siteConf']['auto_escape'] = true;
// 强制刷新缓存，确保使用正确的配置
$html = $engine->outString('auto_escape_demo_raw.zpte.htm', null, true);
echo $html;
echo "\n";
