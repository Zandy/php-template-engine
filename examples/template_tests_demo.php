<?php
/**
 * 模板测试（Tests）功能示例
 * 
 * 展示 <!--{if $var is empty}-->, <!--{if $var is null}--> 等模板测试语法的用法
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cacheztec/';

// 准备测试数据
$data = array(
    'emptyVar' => '',
    'nullVar' => null,
    'arrayVar' => array(1, 2, 3),
    'nonEmptyVar' => 'hello',
    'nonNullVar' => 'world',
    'nonArrayVar' => 'string',
    'emptyArray' => array(),
    'zeroVar' => 0,
    'falseVar' => false,
    'objectVar' => new stdClass(),
    'stringVar' => 'hello',
);

foreach ($data as $key => $value) {
    $GLOBALS[$key] = $value;
}

// 输出模板
$html = Zandy_Template::outString('template_tests_demo.htm', $tplDir, $cacheDir);
echo $html;

// 清理
foreach (array_keys($data) as $key) {
    unset($GLOBALS[$key]);
}
