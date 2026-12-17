<?php
/**
 * 链式测试语法功能示例
 *
 * 展示链式测试语法的用法：
 * - 显式指定变量的链式语法：$var1 is not empty and $var2 is empty
 * - 省略变量的链式语法：$var is array and is not empty
 * - 混合使用：$var1 is not empty and $var2 is empty and $var3 is not null and is not empty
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

// 准备测试数据
$data = array(
    // 基本测试变量
    'var1' => 'hello',
    'var2' => '',
    'var3' => 'world',
    'var4' => null,
    'var5' => array(1, 2, 3),
    'var6' => array(),
    'var7' => new stdClass(),
    'var8' => 'test',

    // 用于复杂测试
    'user' => array(
        'name' => 'John',
        'email' => '',
        'age' => 25
    ),
    'items' => array('item1', 'item2'),
    'emptyItems' => array(),
);

foreach ($data as $key => $value) {
    $GLOBALS[$key] = $value;
}

// 输出模板
$html = $engine->outString('chained_test_syntax_demo.zpte.htm');
echo $html;

// 清理
foreach (array_keys($data) as $key) {
    unset($GLOBALS[$key]);
}
