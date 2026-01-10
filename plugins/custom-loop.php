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
 * 使用方式：
 *   require_once 'plugins/custom-loop.php';
 * 
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
Zandy_Template::registerDirective('custom-loop', function($content, $params, $context) {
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
