<?php
/**
 * 常用过滤器插件集合
 * 
 * 提供常用的变量过滤器，如 upper、lower、escape、truncate 等。
 * 
 * 本插件支持过滤器链功能，可以串联多个过滤器：
 *   {$var|upper|escape}              <!-- 两个过滤器 -->
 *   {$var|truncate:50|upper|escape}  <!-- 带参数的过滤器链 -->
 *   {$var|lower|truncate:15|escape}  <!-- 多个过滤器 -->
 * 
 * 过滤器链执行顺序：从左到右依次执行，每个过滤器的输出作为下一个过滤器的输入。
 * 
 * 使用方式：
 *   require_once 'plugins/filters.php';
 * 
 * 或者通过 builtin.php 加载：
 *   require_once 'plugins/builtin.php';
 * 
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册 upper 过滤器：转换为大写
Zandy_Template::registerFunction('upper', function($value, $params = '') {
    return "strtoupper($value)";
}, 'after');

// 注册 lower 过滤器：转换为小写
Zandy_Template::registerFunction('lower', function($value, $params = '') {
    return "strtolower($value)";
}, 'after');

// 注册 escape 过滤器：HTML 转义
Zandy_Template::registerFunction('escape', function($value, $params = '') {
    return "htmlspecialchars($value, ENT_QUOTES, 'UTF-8')";
}, 'after');

// 注册 truncate 过滤器：截断字符串（优先 mb_substr 按字符截断，避免 UTF-8 多字节截断产生非法字节序列）
Zandy_Template::registerFunction('truncate', function($value, $params = '') {
    $length = !empty($params) ? (int)$params : 50;
    if (function_exists('mb_substr')) {
        return "mb_substr($value, 0, $length, 'UTF-8')";
    }
    return "substr($value, 0, $length)";
}, 'after');

// 注册 default 过滤器：默认值
Zandy_Template::registerFunction('default', function($value, $params = '') {
    $default = !empty($params) ? $params : "''";
    // 如果参数是字符串，需要加引号
    if (!preg_match('/^[\'"]/', $default)) {
        $default = "'" . addslashes($default) . "'";
    }
    return "empty($value) ? $default : $value";
}, 'after');

// 注册 nl2br 过滤器：换行符转换为 <br>
Zandy_Template::registerFunction('nl2br', function($value, $params = '') {
    return "nl2br($value)";
}, 'after');

// 注册 date 过滤器：日期格式化
Zandy_Template::registerFunction('date', function($value, $params = '') {
    $format = !empty($params) ? $params : "'Y-m-d H:i:s'";
    // 如果参数不是字符串格式，需要加引号
    if (!preg_match('/^[\'"]/', $format)) {
        $format = "'" . addslashes($format) . "'";
    }
    return "date($format, is_numeric($value) ? $value : strtotime($value))";
}, 'after');

// 注册 raw 过滤器：不转义，返回原值
// 功能：当 auto_escape=true 时，可以使用 {$var|raw} 来禁用自动转义
// 说明：raw 过滤器会被自动移除，不会影响其他过滤器的执行
Zandy_Template::registerFunction('raw', function($value, $params = '') {
    return $value; // 返回原值，不转义
}, 'after');
