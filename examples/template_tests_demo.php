<?php
/**
 * 模板测试（Tests）功能示例
 *
 * 展示 <!--{if $var is empty}-->, <!--{if $var is null}--> 等模板测试语法的用法
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

// 设置站点配置（tplBaseDir/tplCacheBaseDir/tplDir 供路径校验使用；
// 历史实现缺失此配置会静默回退 CWD，现会明确报错）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
);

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
    // 用于链式语法测试的额外变量
    'var1' => 'value1',
    'var2' => '',
    'var3' => 'value3',
    'var4' => array(1, 2),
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
