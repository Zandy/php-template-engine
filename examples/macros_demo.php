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
$cacheDir = __DIR__ . '/cachezptec/';

// 实例化引擎（tplDir/cacheDir 便捷键——自动联动路径校验基准目录）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$engine = Zpte::engine(array(
    'tplDir' => $tplDir,
    'cacheDir' => $cacheDir,
));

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
$html = $engine->outString('macros_demo.zpte.htm');

echo $html;
