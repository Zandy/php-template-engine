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

// 路径配置（tplBaseDir/tplCacheBaseDir/tplDir 供路径校验使用）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array_merge(isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array(), array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
));

$GLOBALS['show'] = true;
$GLOBALS['items'] = array('苹果', '香蕉', '橙子');

// 渲染输出
echo Zandy_Template::outString('whitespace_control_demo.htm', $tplDir, $cacheDir);
