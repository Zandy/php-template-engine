<?php
/**
 * 宏定义功能示例
 * 
 * 演示如何使用宏定义功能来定义可重复使用的代码块。
 * 
 * 使用方式：
 *   php examples/macros_demo.php
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/macros.php';

// 设置模板目录和缓存目录
$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cacheztec/';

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

// 准备数据
$postDate = '2026-01-15 10:30:00';
$currentUser = array(
    'name' => '张三',
    'email' => 'zhangsan@example.com',
    'avatar' => 'avatar.jpg'
);

$users = array(
    array('name' => '李四', 'email' => 'lisi@example.com'),
    array('name' => '王五', 'email' => 'wangwu@example.com'),
    array('name' => '赵六', 'email' => 'zhaoliu@example.com'),
);

// 设置全局变量
$GLOBALS['postDate'] = $postDate;
$GLOBALS['currentUser'] = $currentUser;
$GLOBALS['users'] = $users;

// 渲染模板
$html = Zandy_Template::outString('macros_demo.htm', $tplDir, $cacheDir);

echo $html;
