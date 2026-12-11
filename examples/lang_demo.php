<?php
/**
 * 语言包功能示例
 *
 * 展示 {LANG key} 的用法
 */

require_once __DIR__ . '/../Template.php';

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

// 准备语言包数据
$_LANG = array(
    'welcome' => '欢迎使用 Zandy_Template',
    'hello' => '你好',
    'goodbye' => '再见',
    'title' => '语言包示例',
);

$GLOBALS['_LANG'] = $_LANG;

// 输出模板
$html = $engine->outString('lang_demo.htm');
echo $html;
