<?php
/**
 * 过滤器链功能演示
 * 
 * 本示例演示如何使用过滤器链语法：{$var|filter1|filter2|filter3}
 * 
 * @author Zandy
 * @date 2026-01
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/builtin.php';

echo "========================================\n";
echo "过滤器链功能演示\n";
echo "========================================\n\n";

// ========================================================================
// 示例 1: 单个过滤器（向后兼容）
// ========================================================================

echo "示例 1: 单个过滤器\n";
echo "----------------------------------------\n";

$template1 = <<<'TPL'
单个过滤器：{$name|upper}
TPL;

$vars1 = ['name' => 'hello world'];

echo "模板内容:\n";
echo $template1 . "\n\n";

$phpCode1 = Zandy_Template::parse($template1);
echo "解析后的 PHP 代码:\n";
echo $phpCode1 . "\n\n";

echo "执行结果:\n";
extract($vars1);
eval($phpCode1);
echo "\n\n";

// ========================================================================
// 示例 2: 过滤器链（两个过滤器）
// ========================================================================

echo "示例 2: 过滤器链（两个过滤器）\n";
echo "----------------------------------------\n";

$template2 = <<<'TPL'
过滤器链：{$name|upper|escape}
TPL;

$vars2 = ['name' => 'hello <script>alert("XSS")</script> world'];

echo "模板内容:\n";
echo $template2 . "\n\n";

$phpCode2 = Zandy_Template::parse($template2);
echo "解析后的 PHP 代码:\n";
echo $phpCode2 . "\n\n";

echo "执行结果:\n";
extract($vars2);
eval($phpCode2);
echo "\n\n";

// ========================================================================
// 示例 3: 过滤器链（带参数）
// ========================================================================

echo "示例 3: 过滤器链（带参数）\n";
echo "----------------------------------------\n";

$template3 = <<<'TPL'
过滤器链（带参数）：{$text|truncate:10|upper|escape}
TPL;

$vars3 = ['text' => 'This is a long text that will be truncated'];

echo "模板内容:\n";
echo $template3 . "\n\n";

$phpCode3 = Zandy_Template::parse($template3);
echo "解析后的 PHP 代码:\n";
echo $phpCode3 . "\n\n";

echo "执行结果:\n";
extract($vars3);
eval($phpCode3);
echo "\n\n";

// ========================================================================
// 示例 4: 过滤器链（多个过滤器）
// ========================================================================

echo "示例 4: 过滤器链（多个过滤器）\n";
echo "----------------------------------------\n";

$template4 = <<<'TPL'
过滤器链（多个过滤器）：{$text|lower|truncate:15|escape}
TPL;

$vars4 = ['text' => 'HELLO WORLD THIS IS A TEST'];

echo "模板内容:\n";
echo $template4 . "\n\n";

$phpCode4 = Zandy_Template::parse($template4);
echo "解析后的 PHP 代码:\n";
echo $phpCode4 . "\n\n";

echo "执行结果:\n";
extract($vars4);
eval($phpCode4);
echo "\n\n";

// ========================================================================
// 示例 5: 数组变量过滤器链
// ========================================================================

echo "示例 5: 数组变量过滤器链\n";
echo "----------------------------------------\n";

$template5 = <<<'TPL'
数组变量过滤器链：{$user['name']|upper|escape}
TPL;

$vars5 = ['user' => ['name' => 'john doe']];

echo "模板内容:\n";
echo $template5 . "\n\n";

$phpCode5 = Zandy_Template::parse($template5);
echo "解析后的 PHP 代码:\n";
echo $phpCode5 . "\n\n";

echo "执行结果:\n";
extract($vars5);
eval($phpCode5);
echo "\n\n";

// ========================================================================
// 示例 6: 引号参数（参数中包含 | 字符）
// ========================================================================

echo "示例 6: 引号参数（参数中包含 | 字符）\n";
echo "----------------------------------------\n";

$template6 = <<<'TPL'
双引号参数：{$name|truncate:"10|20"|upper|escape}
单引号参数：{$name|truncate:'10|20'|upper|escape}
TPL;

$vars6 = ['name' => 'hello world'];

echo "模板内容:\n";
echo $template6 . "\n\n";

$phpCode6 = Zandy_Template::parse($template6);
echo "解析后的 PHP 代码:\n";
echo $phpCode6 . "\n\n";

echo "执行结果:\n";
extract($vars6);
eval($phpCode6);
echo "\n\n";

echo "========================================\n";
echo "演示完成！\n";
echo "========================================\n";
