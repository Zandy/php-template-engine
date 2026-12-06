<?php
/**
 * when/else-when/end-when 指令插件
 *
 * 自定义条件指令插件，功能类似于内置的 if/elseif/else，但语法更简洁。
 *
 * 语法：
 *   <!--{when $score >= 90}-->
 *       <p>优秀！</p>
 *   <!--{else-when $score >= 60}-->
 *       <p>及格</p>
 *   <!--{else-when}-->
 *       <p>不及格</p>
 *   <!--{end-when}-->
 *
 * 验证规则：
 * - when 和 end-when 必须配对
 * - else-when 必须在 when 之后、end-when 之前
 * - 支持嵌套结构
 * - 如果结构不完整，会在编译时提供友好的错误提示
 *
 * 使用方式：
 *   require_once 'plugins/when-directive.php';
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

    // 匹配所有 when/else-when/end-when 指令及其位置
    $pattern = "/$delimiterLeft(when|else-when|end-when)(?:\\s+(.*?))?$delimiterRight/si";
    preg_match_all($pattern, $s, $matches, PREG_OFFSET_CAPTURE);

    if (empty($matches[0])) {
        return; // 没有 when 相关指令，无需验证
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

    $stack = []; // 用于跟踪嵌套的 when 块
    $whenCount = 0;
    $endWhenCount = 0;

    foreach ($matches[0] as $index => $match) {
        $position = $match[1]; // 指令在模板中的位置
        if ($inProtected($position)) {
            continue;
        }
        $directive = strtolower(trim($matches[1][$index][0]));
        // 大小写归一（fuzz D-3：校验正则 /si 不敏感匹配，此处比较若大小写
        // 敏感则 WHEN/END-WHEN 落空全部配对分支——配对校验形同虚设）

        // 计算行号（用于错误提示）
        $lineNumber = substr_count(substr($s, 0, $position), "\n") + 1;

        if ($directive === 'when') {
            $whenCount++;
            $stack[] = ['type' => 'when', 'line' => $lineNumber];
        } elseif ($directive === 'else-when') {
            if (empty($stack) || $stack[count($stack) - 1]['type'] !== 'when') {
                // else-when 必须在 when 之后
                Zandy_Template::halt("模板语法错误：'else-when' 指令必须在 'when' 指令之后（第 $lineNumber 行）", true);
            }
            // else-when 不改变栈结构，只是标记
        } elseif ($directive === 'end-when') {
            $endWhenCount++;
            if (empty($stack)) {
                // 多余的 end-when
                Zandy_Template::halt("模板语法错误：多余的 'end-when' 指令（第 $lineNumber 行），没有对应的 'when' 指令", true);
            }
            array_pop($stack);
        }
    }

    // 检查 when 和 end-when 是否配对
    if ($whenCount !== $endWhenCount) {
        $unclosedLines = array_map(function ($item) {
            return $item['line'];
        }, $stack);
        $linesStr = implode(', ', $unclosedLines);
        Zandy_Template::halt("模板语法错误：'when' 和 'end-when' 不配对（when: $whenCount 个，end-when: $endWhenCount 个）。未闭合的 'when' 在第 $linesStr 行", true);
    }
});

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
Zandy_Template::registerDirective('when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // C1：参数直接拼进 if(...)——沙箱/策略下复用核心表达式检查
    if (trim($params) !== '') {
        Zandy_Template::checkExpressionAllowed($params);
    }
    // F-08：参数直接拼进 if(...)，编译期语法校验（引号/括号不配对曾致产物 php -l 致命）
    Zandy_Template::assertExpressionSyntax('if (' . $params . '){}', 0, "'when' 条件表达式");
    return Zandy_Template::staticIslandClose($EOB) . "\r\nif ($params){ " . Zandy_Template::staticIslandOpen($EOB);
}, 'after');

Zandy_Template::registerDirective('else-when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    if (empty(trim($params))) {
        return Zandy_Template::staticIslandClose($EOB) . "\r\n}else{ " . Zandy_Template::staticIslandOpen($EOB);
    }
    // C1：同 when，elseif 参数必须过沙箱/策略检查
    Zandy_Template::checkExpressionAllowed($params);
    // F-08：同 when，编译期语法校验
    Zandy_Template::assertExpressionSyntax('if (' . $params . '){}', 0, "'else-when' 条件表达式");
    return Zandy_Template::staticIslandClose($EOB) . "\r\n}elseif ($params){ " . Zandy_Template::staticIslandOpen($EOB);
}, 'after');

Zandy_Template::registerDirective('end-when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    return Zandy_Template::staticIslandClose($EOB) . "\r\n}" . Zandy_Template::staticIslandOpen($EOB);
}, 'after');
