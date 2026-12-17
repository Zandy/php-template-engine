<?php
/**
 * 模板注释示例
 *
 * 展示 <!--{*...*}--> 模板注释的用法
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
    'title' => '模板注释示例',
    'content' => '这是主要内容。',
);

foreach ($data as $key => $value) {
    $GLOBALS[$key] = $value;
}

// 输出模板
$html = $engine->outString('template_comment_demo.zpte.htm');
echo $html;
