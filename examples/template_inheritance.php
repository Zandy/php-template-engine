<?php
/**
 * 模板包含示例
 *
 * 展示如何使用 template 和 include 包含其他模板和 PHP 文件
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

// 准备数据
$data = array(
    'pageTitle' => '模板包含示例',
    'content' => '这是页面的主要内容。',
);

// 将数据放入全局变量
foreach ($data as $key => $value) {
    $GLOBALS[$key] = $value;
}

// 输出模板
$html = $engine->outString('page.zpte.htm');
echo $html;
