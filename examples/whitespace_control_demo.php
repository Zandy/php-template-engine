<?php
/**
 * 空白控制修饰符示例（v1.12.0）
 *
 * 演示 <!--{- -}--> 左右修剪标记：左修剪裁标签前静态尾空白、右修剪裁标签后空白、闭合标签同样支持。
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

$GLOBALS['show'] = true;
$GLOBALS['items'] = array('苹果', '香蕉', '橙子');

// 渲染输出
echo $engine->outString('whitespace_control_demo.zpte.htm');
