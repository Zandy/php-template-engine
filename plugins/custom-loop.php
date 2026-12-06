<?php
/**
 * custom-loop 插件
 *
 * 自定义循环指令插件，功能类似于内置的 loop，但使用不同的语法。
 *
 * 语法：
 *   <!--{custom-loop $items as $item}-->
 *       <div>Item: {$item}</div>
 *   <!--{/custom-loop}-->
 *
 * 验证规则：
 * - custom-loop 和 /custom-loop 必须配对
 * - 支持嵌套结构
 * - 如果结构不完整，会在编译时提供友好的错误提示
 *
 * 使用方式：
 *   require_once 'plugins/custom-loop.php';
 *
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册验证回调（在插件处理之前执行）
Zandy_Template::registerValidator(function ($s, $protectedRanges = null) {
    $delimiterLeft = preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT, '/');
    $delimiterRight = preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT, '/');

    // 匹配所有 custom-loop 和 /custom-loop 指令及其位置
    $pattern = "/$delimiterLeft(custom-loop|\\/custom-loop)(?:\\s+(.*?))?$delimiterRight/si";
    preg_match_all($pattern, $s, $matches, PREG_OFFSET_CAPTURE);

    if (empty($matches[0])) {
        return; // 没有 custom-loop 相关指令，无需验证
    }

    // 受保护区间（literal 块 + 栅栏展示上下文）内的指令是展示文本，
    // 不参与校验（台账 #5：文档类模板示例文本不误报）
    $inProtected = function ($offset) use ($protectedRanges) {
        if (!is_array($protectedRanges)) {
            return false;
        }
        foreach ($protectedRanges as $rg) {
            if ($offset >= $rg[0] && $offset < $rg[1]) {
                return true;
            }
        }
        return false;
    };

    $stack = []; // 用于跟踪嵌套的 custom-loop 块
    $openCount = 0;
    $closeCount = 0;

    foreach ($matches[0] as $index => $match) {
        $position = $match[1]; // 指令在模板中的位置
        if ($inProtected($position)) {
            continue;
        }
        $directive = trim($matches[1][$index][0]);

        // 计算行号（用于错误提示）
        $lineNumber = substr_count(substr($s, 0, $position), "\n") + 1;

        if ($directive === 'custom-loop') {
            $openCount++;
            $stack[] = ['type' => 'custom-loop', 'line' => $lineNumber];
        } elseif ($directive === '/custom-loop') {
            $closeCount++;
            if (empty($stack)) {
                // 多余的 /custom-loop
                Zandy_Template::halt("模板语法错误：多余的 '/custom-loop' 指令（第 $lineNumber 行），没有对应的 'custom-loop' 指令", true);
            }
            array_pop($stack);
        }
    }

    // 检查 custom-loop 和 /custom-loop 是否配对
    if ($openCount !== $closeCount) {
        $unclosedLines = array_map(function ($item) {
            return $item['line'];
        }, $stack);
        $linesStr = implode(', ', $unclosedLines);
        Zandy_Template::halt("模板语法错误：'custom-loop' 和 '/custom-loop' 不配对（custom-loop: $openCount 个，/custom-loop: $closeCount 个）。未闭合的 'custom-loop' 在第 $linesStr 行", true);
    }
});

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
// 契约 v1：handler 收字符串 content——核心块/输出指令/插件嵌插件形态
// 全部完全可用（49 组合矩阵 + 穷举 19607 实证），契约 v2 实验机制
// （曾随 v1.15.0 发布）已随 v1.16.0 冻结期破坏性移除（立项动机系误诊，
// 迁移说明见 CHANGELOG）
Zandy_Template::registerDirective('custom-loop', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    $params = trim($params);

    // C1：参数直接拼进 foreach(...)——沙箱/策略下复用核心表达式检查
    Zandy_Template::checkExpressionAllowed($params);

    // 结构白名单：数组表达式只允许变量/下标/属性访问形态。
    // 参数是裸拼接进 foreach(...) 的，含括号/分号/花括号即可注入任意语句。
    $safeArrayExpr = '/^\$[a-zA-Z_][a-zA-Z0-9_]*(\[[^\[\]]*\])*(->[a-zA-Z_][a-zA-Z0-9_]*)?$/';

    // 解析参数，支持 $arr as $item 或 $arr 两种格式
    if (preg_match('/^(\S+)\s+as\s+(\S+)$/i', $params, $matches)) {
        $arr = $matches[1];
        $item = $matches[2];
        // 循环变量必须是合法 PHP 变量名：否则可注入任意语句（如 "as $x) { ... }"）
        if (!preg_match('/^\$[a-zA-Z_][a-zA-Z0-9_]*$/', $item)) {
            Zandy_Template::halt('custom-loop 语法错误：循环变量必须是 $name 形式（实际：' . $item . '）', true);
        }
        if (!preg_match($safeArrayExpr, $arr)) {
            Zandy_Template::halt('custom-loop 语法错误：数组表达式必须是变量/下标/属性访问形态（实际：' . $arr . '）', true);
        }
        return Zandy_Template::staticIslandClose($EOB) . "\r\nif (is_array($arr) && count($arr) > 0) { foreach($arr as $item) { " . Zandy_Template::staticIslandOpen($EOB) . $content . Zandy_Template::staticIslandClose($EOB) . "\r\n} } " . Zandy_Template::staticIslandOpen($EOB);
    } else {
        // 简单格式：$arr
        $arr = $params;
        $item = '$item';
        if (!preg_match($safeArrayExpr, $arr)) {
            Zandy_Template::halt('custom-loop 语法错误：数组表达式必须是变量/下标/属性访问形态（实际：' . $arr . '）', true);
        }
        return Zandy_Template::staticIslandClose($EOB) . "\r\nif (is_array($arr) && count($arr) > 0) { foreach($arr as $item) { " . Zandy_Template::staticIslandOpen($EOB) . $content . Zandy_Template::staticIslandClose($EOB) . "\r\n} } " . Zandy_Template::staticIslandOpen($EOB);
    }
}, 'after');
