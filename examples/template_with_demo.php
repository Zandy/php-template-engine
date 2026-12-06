<?php
/**
 * template with 传参示例（v1.12.0）
 *
 * 演示 template 指令的 with= 传参：上下文继承、with 覆盖、only 隔离三种模式。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/filters.php';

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

$GLOBALS['siteName'] = 'ZPTE 站点';
$GLOBALS['user'] = 'Zandy';

// 渲染输出
echo Zandy_Template::outString('template_with_demo.htm', $tplDir, $cacheDir);
