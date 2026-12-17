<?php
/**
 * is 测试语法示例（v1.12.0 扩充 9 类型）
 *
 * 演示 is 测试 9 类型（empty/null/array/object/int/string/bool/float/numeric）单式、否定、链式与省略主语组合。
 */

require_once __DIR__ . '/../Template.php';

// 配置模板目录和缓存目录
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

$GLOBALS['count'] = 42;
$GLOBALS['price'] = 9.9;
$GLOBALS['name'] = 'ZPTE';
$GLOBALS['flag'] = true;
$GLOBALS['tags'] = array('a', 'b');
$GLOBALS['emptyVal'] = '';
$GLOBALS['nullVal'] = null;
$GLOBALS['fnName'] = 'strtoupper';

// 渲染输出
echo $engine->outString('is_tests_demo.zpte.htm');
