<?php
/**
 * 插件系统高级示例
 *
 * 本示例演示插件系统的高级用法：
 * 1. 创建复杂的自定义指令
 * 2. 实现模板继承功能（通过插件）
 * 3. 实现组件系统（通过插件）
 * 4. 实现过滤器语法（通过插件）
 *
 * @author Zandy
 * @date 2026-01
 */

require_once __DIR__ . '/../Template.php';

// ========================================================================
// 高级示例 1: 实现模板继承功能
// ========================================================================

echo "========================================\n";
echo "高级示例 1: 模板继承功能\n";
echo "========================================\n\n";

// 注册 extends 指令（在核心功能之前执行，以便处理继承）
Zpte::registerDirective('extends', function ($content, $params, $context) {
    // $params 应该是父模板的文件路径
    // 注意：这是一个简化实现，实际使用中需要处理文件加载和 block 替换
    $tplDir = $context['tplDir'];
    $parentTemplate = trim($params);

    // 加载父模板内容（简化示例，实际需要处理路径和缓存）
    $parentContent = "<!-- Parent template: $parentTemplate -->\n";

    return $parentContent;
}, 'before');

// 注册 block 指令
Zpte::registerDirective('block', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    $blockName = trim($params);

    // 简化实现：直接输出 block 内容
    // 实际实现中需要将 block 内容存储起来，在 extends 时进行替换
    // 注意：block 不是控制结构，不需要额外的 }
    return Zandy_Template::staticIslandClose($EOB)
        . "\r\n// Block: " . $blockName . "\r\n"
        . Zandy_Template::staticIslandOpen($EOB)
        . $content
        . Zandy_Template::staticIslandClose($EOB)
        . Zandy_Template::staticIslandOpen($EOB);
}, 'after');

$template1 = <<<'TPL'
<!--{extends base.htm}-->
<!--{block content}-->
    <h1>页面标题</h1>
    <p>这是页面内容</p>
<!--{/block}-->
TPL;

echo "模板内容:\n";
echo $template1 . "\n\n";

$phpCode1 = Zpte::parse($template1, __DIR__);
echo "解析后的 PHP 代码（部分）:\n";
echo substr($phpCode1, 0, 500) . "...\n\n";

// ========================================================================
// 高级示例 2: 实现组件系统
// ========================================================================

echo "========================================\n";
echo "高级示例 2: 组件系统\n";
echo "========================================\n\n";

// 注册 component 指令
Zpte::registerDirective('component', function ($content, $params, $context) {
    $EOB = $context['EOB'];

    // 解析参数：component name="Button" props="$buttonProps"
    $componentName = '';
    $props = 'array()';

    if (preg_match('/name\s*=\s*["\'](\w+)["\']/', $params, $matches)) {
        $componentName = $matches[1];
    }

    // 修复：匹配 props 时需要考虑引号和变量名
    if (preg_match('/props\s*=\s*(["\']?)([^"\']+)\1/', $params, $matches)) {
        $props = $matches[2];
    }

    // 简化实现：直接输出组件内容
    // 实际实现中需要加载组件模板并传递 props
    // 注意：这里需要先 extract props，然后输出内容
    // 注意：component 不是控制结构，不需要额外的 }
    return Zandy_Template::staticIslandClose($EOB)
        . "\r\n// Component: " . $componentName . " with props: " . $props . "\r\n"
        . "if (is_array(" . $props . ")) { extract(" . $props . "); }\r\n"
        . Zandy_Template::staticIslandOpen($EOB)
        . $content
        . Zandy_Template::staticIslandClose($EOB)
        . Zandy_Template::staticIslandOpen($EOB);
}, 'after');

$template2 = <<<'TPL'
<!--{component name="Button" props="$buttonProps"}-->
    <button class="btn">{$text}</button>
<!--{/component}-->
TPL;

$buttonProps = ['text' => 'Click Me'];
$vars2 = ['buttonProps' => $buttonProps];

echo "模板内容:\n";
echo $template2 . "\n\n";

$phpCode2 = Zpte::parse($template2);
echo "解析后的 PHP 代码:\n";
echo $phpCode2 . "\n\n";

echo "执行结果:\n";
extract($vars2);
eval($phpCode2);
echo "\n\n";

// ========================================================================
// 高级示例 3: 实现过滤器语法（通过插件）
// ========================================================================

echo "========================================\n";
echo "高级示例 3: 过滤器语法（通过插件）\n";
echo "========================================\n\n";

// 注意：过滤器功能可以通过 {echo} 语法实现，但这里演示如何通过插件实现
// 注册一个过滤器处理指令
Zpte::registerDirective('filter', function ($content, $params, $context) {
    $EOB = $context['EOB'];

    // 解析参数：filter $var upper|escape
    // 简化实现：只处理 upper 和 escape 两个过滤器
    if (preg_match('/^(\S+)\s+(.+)$/', $params, $matches)) {
        $var = $matches[1];
        $filters = explode('|', trim($matches[2]));

        $result = $var;
        foreach ($filters as $filter) {
            $filter = trim($filter);
            switch ($filter) {
                case 'upper':
                    $result = "strtoupper($result)";
                    break;
                case 'lower':
                    $result = "strtolower($result)";
                    break;
                case 'escape':
                    $result = "htmlspecialchars($result, ENT_QUOTES, 'UTF-8')";
                    break;
                case 'trim':
                    $result = "trim($result)";
                    break;
            }
        }

        return Zandy_Template::staticIslandClose($EOB)
            . "\r\necho " . $result . "; "
            . Zandy_Template::staticIslandOpen($EOB);
    }

    return $content;
}, 'after');

// 注意：这个示例展示了如何通过插件实现过滤器，但实际使用中建议使用 {echo} 语法
// 例如：{echo htmlspecialchars(strtoupper($var))} 更直接和灵活

$template3 = <<<'TPL'
原始值: {$text}
大写: <!--{filter $text upper}-->
转义: <!--{filter $text escape}-->
大写+转义: <!--{filter $text upper|escape}-->
TPL;

$vars3 = ['text' => '<Hello World>'];

echo "模板内容:\n";
echo $template3 . "\n\n";

$phpCode3 = Zpte::parse($template3);
echo "解析后的 PHP 代码:\n";
echo $phpCode3 . "\n\n";

echo "执行结果:\n";
extract($vars3);
eval($phpCode3);
echo "\n\n";

// ========================================================================
// 高级示例 4: 实现条件循环（组合指令）
// ========================================================================

echo "========================================\n";
echo "高级示例 4: 条件循环（组合指令）\n";
echo "========================================\n\n";

// 注册一个条件循环指令，结合了 if 和 loop 的功能
Zpte::registerDirective('loop-if', function ($content, $params, $context) {
    $EOB = $context['EOB'];

    // 解析参数：loop-if $items $item $item['active'] == true
    // 格式：loop-if $array $item $condition
    if (preg_match('/^(\S+)\s+(\S+)\s+(.+)$/', $params, $matches)) {
        $array = $matches[1];
        $item = $matches[2];
        $condition = $matches[3];

        return Zandy_Template::staticIslandClose($EOB)
            . "\r\nif (is_array($array) && count($array) > 0) { foreach($array as $item) { if ($condition) { "
            . Zandy_Template::staticIslandOpen($EOB)
            . $content
            . Zandy_Template::staticIslandClose($EOB)
            . " } } } "
            . Zandy_Template::staticIslandOpen($EOB);
    }

    return $content;
}, 'after');

$template4 = <<<'TPL'
<!--{loop-if $users $user $user['active'] == true}-->
    <div>{$user['name']} (活跃)</div>
<!--{/loop-if}-->
TPL;

$users = [
    ['name' => 'Alice', 'active' => true],
    ['name' => 'Bob', 'active' => false],
    ['name' => 'Charlie', 'active' => true],
];
$vars4 = ['users' => $users];

echo "模板内容:\n";
echo $template4 . "\n\n";

$phpCode4 = Zpte::parse($template4);
echo "解析后的 PHP 代码:\n";
echo $phpCode4 . "\n\n";

echo "执行结果:\n";
extract($vars4);
eval($phpCode4);
echo "\n\n";

// ========================================================================
// 高级示例 5: 实现缓存指令
// ========================================================================

echo "========================================\n";
echo "高级示例 5: 缓存指令\n";
echo "========================================\n\n";

// 注册一个缓存指令，用于缓存模板片段
Zpte::registerDirective('cache', function ($content, $params, $context) {
    $EOB = $context['EOB'];

    // 解析参数：cache key="user_list" ttl=3600
    $key = 'default';
    $ttl = 3600;

    if (preg_match('/key\s*=\s*["\'](\w+)["\']/', $params, $matches)) {
        $key = $matches[1];
    }

    if (preg_match('/ttl\s*=\s*(\d+)/', $params, $matches)) {
        $ttl = intval($matches[1]);
    }

    // 简化实现：直接输出内容，实际实现中需要处理缓存逻辑
    // 注意：cache 不是控制结构，不需要额外的 }
    return Zandy_Template::staticIslandClose($EOB)
        . "\r\n// Cache: key=" . $key . ", ttl=" . $ttl . "\r\n"
        . Zandy_Template::staticIslandOpen($EOB)
        . $content
        . Zandy_Template::staticIslandClose($EOB)
        . Zandy_Template::staticIslandOpen($EOB);
}, 'after');

$template5 = <<<'TPL'
<!--{cache key="user_list" ttl=3600}-->
    <ul>
        <!--{loop $users $user}-->
            <li>{$user['name']}</li>
        <!--{/loop}-->
    </ul>
<!--{/cache}-->
TPL;

$users = [
    ['name' => 'Alice'],
    ['name' => 'Bob'],
    ['name' => 'Charlie'],
];
$vars5 = ['users' => $users];

echo "模板内容:\n";
echo $template5 . "\n\n";

$phpCode5 = Zpte::parse($template5);
echo "解析后的 PHP 代码（部分）:\n";
echo substr($phpCode5, 0, 500) . "...\n\n";

echo "========================================\n";
echo "所有高级示例演示完成！\n";
echo "========================================\n";
echo "\n";
echo "提示：\n";
echo "1. 这些示例展示了插件系统的灵活性\n";
echo "2. 实际使用中，建议优先使用内置功能（性能更好）\n";
echo "3. 插件系统适合实现项目特定的自定义语法\n";
echo "4. 可以通过 'before' 和 'after' 参数控制插件执行顺序\n";
echo "\n";
