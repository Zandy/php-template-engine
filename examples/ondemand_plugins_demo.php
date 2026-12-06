<?php
/**
 * 按需插件示例（v1.12.0 六件）
 *
 * 演示六件按需插件（pagination/asset/text/number/nav/seo）——需显式 require_once 引入，不进 builtin 自动加载链。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/pagination.php';
require_once __DIR__ . '/../plugins/asset.php';
require_once __DIR__ . '/../plugins/text.php';
require_once __DIR__ . '/../plugins/number.php';
require_once __DIR__ . '/../plugins/nav.php';
require_once __DIR__ . '/../plugins/seo.php';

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

$GLOBALS['page'] = 5;
$GLOBALS['totalPages'] = 20;
$GLOBALS['title'] = 'Hello World Article';
$GLOBALS['phone'] = '13812341234';
$GLOBALS['size'] = 1536;
$GLOBALS['price'] = 1234.5;
$GLOBALS['ratio'] = 0.855;
$GLOBALS['desc'] = '这是页面描述';
$GLOBALS['ldData'] = array('@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $GLOBALS['title']);

// 渲染输出
echo Zandy_Template::outString('ondemand_plugins_demo.htm', $tplDir, $cacheDir);
