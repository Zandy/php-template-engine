<?php
/**
 * Switch 只有 Default 测试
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
$value = 999;

$GLOBALS['value'] = $value;

// 输出模板
$html = $engine->outString('switch_default_only.zpte.htm');
echo $html;
