<?php
/**
 * Switch 语句示例
 *
 * 展示 switch、case、break-case、break-default、default、break、continue 的用法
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
$status = 1;
$value = 5;
$day = 3;

$GLOBALS['status'] = $status;
$GLOBALS['value'] = $value;
$GLOBALS['day'] = $day;
$GLOBALS['items'] = array('项目0', '项目1', '项目2');

// 输出模板
$html = $engine->outString('switch_demo.zpte.htm');
echo $html;
