<?php
/**
 * date-format 插件
 * 
 * 日期格式化指令插件，用于输出格式化的日期。
 * 
 * 语法：
 *   <!--{date-format Y-m-d}-->
 *   <!--{date-format H:i:s}-->
 * 
 * 使用方式：
 *   require_once 'plugins/date-format.php';
 * 
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
Zandy_Template::registerDirective('date-format', function($content, $params, $context) {
    $EOB = $context['EOB'];
    // $params 应该是日期格式，例如 "Y-m-d"
    $format = !empty($params) ? $params : 'Y-m-d H:i:s';
    return "\r\n$EOB;\r\necho date('$format'); echo <<<$EOB\r\n";
}, 'after');
