<?php
/**
 * 插件系统使用示例
 *
 * 本示例演示如何使用 Zandy_Template 的插件系统来扩展模板语法。
 *
 * 插件系统允许用户：
 * 1. 注册自定义指令（directives）
 * 2. 注册自定义函数（functions）
 * 3. 控制插件执行顺序（before/after）
 *
 * @author Zandy
 * @date 2026-01
 */

require_once __DIR__ . '/../Template.php';

// ========================================================================
// 示例 1: 注册自定义循环指令（在核心功能之后执行）
// ========================================================================

echo "========================================\n";
echo "示例 1: 自定义循环指令\n";
echo "========================================\n\n";

// 注册一个自定义循环指令，功能类似于内置的 loop，但使用不同的语法
Zandy_Template::registerDirective('custom-loop', function ($content, $params, $context) {
    // $params: 指令参数，例如 "$items"
    // $content: 开始和结束标签之间的内容
    // $context: 上下文信息（tplDir, cacheDir, EOB）

    $EOB = $context['EOB'];

    // 解析参数，支持 $arr as $item 或 $arr 两种格式
    if (preg_match('/^(\S+)\s+as\s+(\S+)$/i', $params, $matches)) {
        $arr = $matches[1];
        $item = $matches[2];
        return "\r\n$EOB;\r\nif (is_array($arr) && count($arr) > 0) { foreach($arr as $item) { echo <<<$EOB\r\n$content\r\n$EOB;\r\n} } echo <<<$EOB\r\n";
    } else {
        // 简单格式：$arr
        $arr = $params;
        $item = '$item';
        return "\r\n$EOB;\r\nif (is_array($arr) && count($arr) > 0) { foreach($arr as $item) { echo <<<$EOB\r\n$content\r\n$EOB;\r\n} } echo <<<$EOB\r\n";
    }
}, 'after');

// 使用自定义循环指令
$template1 = <<<'TPL'
<!--{custom-loop $items as $item}-->
    <div>Item: {$item}</div>
<!--{/custom-loop}-->
TPL;

$items = ['Apple', 'Banana', 'Cherry'];
$vars = ['items' => $items];

echo "模板内容:\n";
echo $template1 . "\n\n";

$phpCode = Zandy_Template::parse($template1);
echo "解析后的 PHP 代码:\n";
echo $phpCode . "\n\n";

echo "执行结果:\n";
extract($vars);
eval($phpCode);
echo "\n\n";

// ========================================================================
// 示例 1b: 嵌套块指令（v1.15.0 C1——栈式配对支持同名块嵌套）
// ========================================================================
// v1.15.0 起块级插件指令支持嵌套（外层套内层同名块）：
//   - 栈式配对提取完整嵌套块（不再非贪婪截断、无孤立闭合标签残留）
//   - 由内向外逐层替换，外层循环体里内层循环正确展开

$template1b = <<<'TPL'
<!--{custom-loop $rows as $row}-->
  <tr><!--{custom-loop $row as $cell}-->
    <td>cell</td>
  <!--{/custom-loop}-->
  </tr>
<!--{/custom-loop}-->
TPL;

$rows = array(
    array('a1', 'a2'),
    array('b1', 'b2', 'b3'),
);
$vars1b = array('rows' => $rows);

echo "嵌套块模板内容:\n";
echo $template1b . "\n\n";

$phpCode1b = Zandy_Template::parse($template1b);
echo "执行结果（外层 2 行 × 内层行内元素数；注意：循环体内为静态文本——\n";
echo "块插件循环体内的 {\$var} 输出指令在嵌套形态下受 heredoc 接管契约限制，\n";
echo "单层形态正常（见示例 1），混合形态见 syntax.md 已知限制）:\n";
extract($vars1b);
eval($phpCode1b);
echo "\n\n";

// ========================================================================
// 示例 2: 注册预处理指令（在核心功能之前执行）
// ========================================================================

echo "========================================\n";
echo "示例 2: 预处理指令（before）\n";
echo "========================================\n\n";

// 注册一个预处理指令，用于在模板解析前进行一些转换
Zandy_Template::registerDirective('pre-process', function ($content, $params, $context) {
    // 示例：将模板中的特殊标记转换为标准语法
    // 这里我们只是简单返回一个标记，实际使用中可以做更复杂的转换
    return "<!-- PREPROCESSED: $params -->";
}, 'before');

$template2 = <<<'TPL'
<!--{pre-process}-->
Hello, {$name}!
TPL;

$vars2 = ['name' => 'World'];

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
// 示例 3: 自定义条件指令（使用单行语法）
// ========================================================================

echo "========================================\n";
echo "示例 3: 自定义条件指令（使用单行语法）\n";
echo "========================================\n\n";

// 注意：when/else-when/end-when 这种语法不适合用块级语法实现
// 因为它们不是真正的块级结构（开始和结束标签不匹配）
// 这里改用单行语法，每个指令独立处理

// 注册 when 指令（单行语法，开始 if 块）
Zandy_Template::registerDirective('when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // 参考内置 if：先关闭当前 heredoc，然后开始 if 块
    return "\r\n$EOB;\r\nif ($params){echo <<<$EOB\r\n";
}, 'after');

// 注册 else-when 指令（单行语法，elseif 或 else）
Zandy_Template::registerDirective('else-when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // 如果没有参数，则作为 else 处理
    if (empty(trim($params))) {
        return "\r\n$EOB;\r\n}else{echo <<<$EOB\r\n";
    }
    return "\r\n$EOB;\r\n}elseif ($params){echo <<<$EOB\r\n";
}, 'after');

// 注册 end-when 指令（单行语法，结束 if 块）
Zandy_Template::registerDirective('end-when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // 参考内置 /if：先关闭当前 heredoc，然后关闭 if 块
    return "\r\n$EOB;\r\n}echo <<<$EOB\r\n";
}, 'after');

$template3 = <<<'TPL'
<!--{when $score >= 90}-->
    <p>优秀！</p>
<!--{else-when $score >= 60}-->
    <p>及格</p>
<!--{else-when}-->
    <p>不及格</p>
<!--{end-when}-->
TPL;

$vars3 = ['score' => 85];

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
// 示例 4: 自定义输出指令（单行语法）
// ========================================================================

echo "========================================\n";
echo "示例 4: 自定义输出指令（单行语法）\n";
echo "========================================\n\n";

// 注册一个单行指令，用于输出格式化的日期
Zandy_Template::registerDirective('date-format', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // $params 应该是日期格式，例如 "Y-m-d"
    $format = !empty($params) ? $params : 'Y-m-d H:i:s';
    return "\r\n$EOB;\r\necho date('$format'); echo <<<$EOB\r\n";
}, 'after');

$template4 = <<<'TPL'
当前日期: <!--{date-format Y-m-d}-->
当前时间: <!--{date-format H:i:s}-->
TPL;

echo "模板内容:\n";
echo $template4 . "\n\n";

$phpCode4 = Zandy_Template::parse($template4);
echo "解析后的 PHP 代码:\n";
echo $phpCode4 . "\n\n";

echo "执行结果:\n";
eval($phpCode4);
echo "\n\n";

// ========================================================================
// 示例 5: 组合使用内置功能和插件
// ========================================================================

echo "========================================\n";
echo "示例 5: 组合使用内置功能和插件\n";
echo "========================================\n\n";

$template5 = <<<'TPL'
<h1>用户列表</h1>
<!--{custom-loop $users as $user}-->
    <div class="user">
        <h2>{$user['name']}</h2>
        <!--{when $user['active']}-->
            <span class="status-active">活跃</span>
        <!--{else-when}-->
            <span class="status-inactive">非活跃</span>
        <!--{end-when}-->
        <p>注册时间: <!--{date-format Y-m-d}--></p>
    </div>
<!--{/custom-loop}-->
TPL;

$users = [
    ['name' => 'Alice', 'active' => true],
    ['name' => 'Bob', 'active' => false],
    ['name' => 'Charlie', 'active' => true],
];
$vars5 = ['users' => $users];

echo "模板内容:\n";
echo $template5 . "\n\n";

$phpCode5 = Zandy_Template::parse($template5);
echo "执行结果:\n";
extract($vars5);
eval($phpCode5);
echo "\n\n";

// ========================================================================
// 示例 6: 使用上下文信息
// ========================================================================

echo "========================================\n";
echo "示例 6: 使用上下文信息\n";
echo "========================================\n\n";

// 注册一个使用上下文信息的插件
Zandy_Template::registerDirective('debug-info', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    $tplDir = $context['tplDir'];
    $cacheDir = $context['cacheDir'];

    $info = [
        'tplDir' => $tplDir ?: '(未设置)',
        'cacheDir' => $cacheDir ?: '(未设置)',
        'timestamp' => date('Y-m-d H:i:s'),
    ];

    $infoStr = htmlspecialchars(print_r($info, true));
    return "\r\n$EOB;\r\necho '<pre>Debug Info:\\n$infoStr</pre>'; echo <<<$EOB\r\n";
}, 'after');

$template6 = <<<'TPL'
<!--{debug-info}-->
TPL;

echo "模板内容:\n";
echo $template6 . "\n\n";

$phpCode6 = Zandy_Template::parse($template6, '/path/to/templates', '/path/to/cache');
echo "执行结果:\n";
eval($phpCode6);
echo "\n\n";

// ========================================================================
// 示例 7: 函数插件（过滤器）
// ========================================================================

echo "========================================\n";
echo "示例 7: 函数插件（过滤器）\n";
echo "========================================\n\n";

// 注册函数插件（过滤器）
Zandy_Template::registerFunction('upper', function ($value, $params = '') {
    return "strtoupper($value)";
}, 'after');

Zandy_Template::registerFunction('truncate', function ($value, $params = '') {
    $length = !empty($params) ? (int)$params : 50;
    return "substr($value, 0, $length)";
}, 'after');

$template7 = <<<'TPL'
用户名: {$username|upper}
简介: {$description|truncate:20}
TPL;

$vars7 = [
    'username' => 'john doe',
    'description' => 'This is a very long description that will be truncated',
];

echo "模板内容:\n";
echo $template7 . "\n\n";

$phpCode7 = Zandy_Template::parse($template7);
echo "执行结果:\n";
extract($vars7);
eval($phpCode7);
echo "\n\n";

echo "========================================\n";
echo "所有示例执行完成！\n";
echo "========================================\n";
