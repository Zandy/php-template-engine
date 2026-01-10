<?php
/**
 * 内置插件使用示例
 * 
 * 本示例演示如何使用 Zandy_Template 的内置插件。
 * 
 * 内置插件位于 plugins/ 目录，可以通过以下方式加载：
 * 1. 使用 loadBuiltinPlugins() 方法（推荐）
 * 2. 直接 require 插件文件
 * 3. 选择性加载特定插件
 * 
 * @author Zandy
 * @date 2026-01
 */

require_once __DIR__ . '/../Template.php';

// ========================================================================
// 方式 1: 使用 loadBuiltinPlugins() 方法加载所有内置插件（推荐）
// ========================================================================

echo "========================================\n";
echo "方式 1: 加载所有内置插件\n";
echo "========================================\n\n";

Zandy_Template::loadBuiltinPlugins();

// 现在可以使用所有内置插件
$template1 = <<<'TPL'
<!--{custom-loop $items as $item}-->
    <div>Item: {$item}</div>
<!--{/custom-loop}-->

<!--{when $score >= 90}-->
    <p>优秀！</p>
<!--{else-when $score >= 60}-->
    <p>及格</p>
<!--{else-when}-->
    <p>不及格</p>
<!--{end-when}-->

当前日期: <!--{date-format Y-m-d}-->
TPL;

$items = ['Apple', 'Banana', 'Cherry'];
$vars1 = ['items' => $items, 'score' => 85];

echo "模板内容:\n";
echo $template1 . "\n\n";

$phpCode1 = Zandy_Template::parse($template1);
echo "执行结果:\n";
extract($vars1);
eval($phpCode1);
echo "\n\n";

// ========================================================================
// 方式 2: 选择性加载特定插件
// ========================================================================

echo "========================================\n";
echo "方式 2: 选择性加载特定插件\n";
echo "========================================\n\n";

// 清空之前注册的插件（仅用于演示）
$reflection = new ReflectionClass('Zandy_Template');
$property = $reflection->getProperty('plugins');
if (PHP_VERSION_ID < 80100) {
    $property->setAccessible(true);
}
$property->setValue(null, [
    'directives_before' => [],
    'directives_after' => [],
    'functions_before' => [],
    'functions_after' => [],
]);

// 只加载 date-format 插件
// 注意：由于之前已通过 builtin.php 加载过，如果使用 require_once 不会重新执行
// 但由于我们已清空插件数组，需要使用 require 来重新加载
// registerDirective 方法内部已包含防重复注册机制，多次调用不会重复注册
require __DIR__ . '/../plugins/date-format.php';

$template2 = <<<'TPL'
当前日期: <!--{date-format Y-m-d}-->
当前时间: <!--{date-format H:i:s}-->
TPL;

echo "模板内容:\n";
echo $template2 . "\n\n";

$phpCode2 = Zandy_Template::parse($template2);
echo "执行结果:\n";
eval($phpCode2);
echo "\n\n";

// ========================================================================
// 方式 3: 直接 require 插件文件
// ========================================================================

echo "========================================\n";
echo "方式 3: 直接 require 插件文件\n";
echo "========================================\n\n";

// 清空之前注册的插件（仅用于演示）
$property->setValue(null, [
    'directives_before' => [],
    'directives_after' => [],
    'functions_before' => [],
    'functions_after' => [],
]);

// 直接 require 插件文件
// 注意：由于之前已通过 builtin.php 加载过，如果使用 require_once 不会重新执行
// 但由于我们已清空插件数组，需要使用 require 来重新加载
// registerDirective 方法内部已包含防重复注册机制，多次调用不会重复注册
require __DIR__ . '/../plugins/custom-loop.php';
require __DIR__ . '/../plugins/when-directive.php';

$template3 = <<<'TPL'
<!--{custom-loop $users as $user}-->
    <div class="user">
        <h2>{$user['name']}</h2>
        <!--{when $user['active']}-->
            <span class="status-active">活跃</span>
        <!--{else-when}-->
            <span class="status-inactive">非活跃</span>
        <!--{end-when}-->
    </div>
<!--{/custom-loop}-->
TPL;

$users = [
    ['name' => 'Alice', 'active' => true],
    ['name' => 'Bob', 'active' => false],
    ['name' => 'Charlie', 'active' => true],
];
$vars3 = ['users' => $users];

echo "模板内容:\n";
echo $template3 . "\n\n";

$phpCode3 = Zandy_Template::parse($template3);
echo "执行结果:\n";
extract($vars3);
eval($phpCode3);
echo "\n\n";

echo "========================================\n";
echo "所有示例执行完成！\n";
echo "========================================\n";
echo "\n";
echo "提示：\n";
echo "1. 使用 loadBuiltinPlugins() 方法可以一次性加载所有内置插件\n";
echo "2. 选择性加载可以只加载需要的插件，减少不必要的开销\n";
echo "3. 直接 require 插件文件可以更精确地控制加载顺序\n";
echo "4. 内置插件是可选功能，默认不启用，不影响性能\n";
echo "\n";
