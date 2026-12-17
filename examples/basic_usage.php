<?php
/**
 * 基础使用示例
 *
 * 展示 Zpte 的基本用法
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
    'title' => '欢迎使用 Zpte',
    'user' => array(
        'name' => '张三',
        'email' => 'zhangsan@example.com',
        'age' => 25,
    ),
    'items' => array('苹果', '香蕉', '橙子'),
);

// 将数据放入全局变量
foreach ($data as $key => $value) {
    $GLOBALS[$key] = $value;
}

echo "=== 方式1: outString() ===\n";
$html = $engine->outString('basic.zpte.htm');
echo $html;
echo "\n\n";

echo "=== 方式2: outCache() + include ===\n";
$cacheFile = $engine->outCache('basic.zpte.htm');
include $cacheFile;
echo "\n";
