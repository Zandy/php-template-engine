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
Zandy_Template::registerFunction('upper', function ($value, $params = '') {
    return "strtoupper($value)";
}, 'after');

// 注册 lower 过滤器：转换为小写
Zandy_Template::registerFunction('lower', function ($value, $params = '') {
    return "strtolower($value)";
}, 'after');

// 注册 escape 过滤器：HTML 转义
Zandy_Template::registerFunction('escape', function ($value, $params = '') {
    // ENT_SUBSTITUTE：非法 UTF-8 用替代符而非吞成空串（评审批次 N4 修复）
    return "htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')";
}, 'after');

// 注册 truncate 过滤器：截断字符串。
// 按 UTF-8 字符截断，纯正则实现（/s 让 . 匹配换行、/u 保证按字符且拒绝非法 UTF-8），
// 无 mbstring 扩展依赖——所有环境行为一致（历史实现按环境分叉：有 mbstring 按字符、
// 无则 substr 按字节截断中文产生乱码，同一模板跨环境输出不一致）
Zandy_Template::registerFunction('truncate', function ($value, $params = '') {
    $length = !empty($params) ? (int)$params : 50;
    return "preg_replace('/^(.{0," . $length . "}).*/su', '\\\\1', $value)";
}, 'after');

// 注册 default 过滤器：默认值
Zandy_Template::registerFunction('default', function ($value, $params = '') {
    $default = !empty($params) ? $params : "''";
    // 如果参数是字符串，需要加引号
    if (!preg_match('/^[\'"]/', $default)) {
        $default = "'" . addslashes($default) . "'";
    }
    return "empty($value) ? $default : $value";
}, 'after');

// 注册 nl2br 过滤器：换行符转换为 <br>
Zandy_Template::registerFunction('nl2br', function ($value, $params = '') {
    return "nl2br($value)";
}, 'after');

// 注册 date 过滤器：日期格式化
Zandy_Template::registerFunction('date', function ($value, $params = '') {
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
Zandy_Template::registerFunction('raw', function ($value, $params = '') {
    return $value; // 返回原值，不转义
}, 'after');

// ============================================================
// v1.11.0 扩充（A：内置过滤器库 8 → 22）
// 数组类过滤器（slice/first/last/reverse/merge）在输出上下文
// 常与 json 链用（{$arr|reverse|json}）；字符串类 UTF-8 安全
// ============================================================

// capitalize：首字母大写，其余小写
Zandy_Template::registerFunction('capitalize', function ($value, $params = '') {
    return "ucfirst(strtolower($value))";
}, 'after');

// title：每个单词首字母大写
Zandy_Template::registerFunction('title', function ($value, $params = '') {
    return "ucwords(strtolower($value))";
}, 'after');

// trim：去除首尾空白
Zandy_Template::registerFunction('trim', function ($value, $params = '') {
    return "trim($value)";
}, 'after');

// length：字符串 UTF-8 字符数或数组元素数（无 mbstring 依赖）
Zandy_Template::registerFunction('length', function ($value, $params = '') {
    return "(is_array($value) ? count($value) : preg_match_all('/./us', (string)$value))";
}, 'after');

// number_format：数字格式化，参数 "小数位[,小数点,千分位]"
Zandy_Template::registerFunction('number_format', function ($value, $params = '') {
    $parts = !empty($params) ? explode(',', $params) : array();
    $dec = isset($parts[0]) && trim($parts[0]) !== '' ? (int)$parts[0] : 2;
    $point = isset($parts[1]) && trim($parts[1]) !== '' ? "'" . addslashes(trim(trim($parts[1]), "'\"")) . "'" : "'.'";
    $sep = isset($parts[2]) && trim($parts[2]) !== '' ? "'" . addslashes(trim(trim($parts[2]), "'\"")) . "'" : "','";
    return "number_format((float)$value, $dec, $point, $sep)";
}, 'after');

// json：JSON 编码（HEX 全套，JS 上下文安全）
Zandy_Template::registerFunction('json', function ($value, $params = '') {
    return "json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)";
}, 'after');

// slice：切片，参数 "偏移[,长度]"——数组 array_slice / 字符串 UTF-8 字符切片
Zandy_Template::registerFunction('slice', function ($value, $params = '') {
    $parts = !empty($params) ? explode(',', $params) : array('0');
    $offset = (int)$parts[0];
    if (isset($parts[1]) && trim($parts[1]) !== '') {
        $length = (int)$parts[1];
        return "(is_array($value) ? array_slice($value, $offset, $length) : preg_replace('/^(.{0," . $offset . "})(.{" . $length . "}).*$/su', '\\\\2', $value))";
    }
    return "(is_array($value) ? array_slice($value, $offset) : preg_replace('/^(.{0," . $offset . "})(.*)$/su', '\\\\2', $value))";
}, 'after');

// first：数组首元素或字符串首字符（UTF-8 安全）
Zandy_Template::registerFunction('first', function ($value, $params = '') {
    return "(is_array($value) ? (count($value) ? array_values($value)[0] : null) : preg_replace('/^(.).*$/su', '\\\\1', (string)$value))";
}, 'after');

// last：数组末元素或字符串末字符（UTF-8 安全）
Zandy_Template::registerFunction('last', function ($value, $params = '') {
    return "(is_array($value) ? (count($value) ? array_values($value)[count($value) - 1] : null) : preg_replace('/^.*(.)$/su', '\\\\1', (string)$value))";
}, 'after');

// reverse：数组逆序或字符串反转（UTF-8 安全）
Zandy_Template::registerFunction('reverse', function ($value, $params = '') {
    return "(is_array($value) ? array_reverse($value) : implode('', array_reverse(preg_split('//u', (string)$value, -1, PREG_SPLIT_NO_EMPTY))))";
}, 'after');

// merge：数组合并，参数为要合并的表达式（不透明 PHP 串）
Zandy_Template::registerFunction('merge', function ($value, $params = '') {
    $with = !empty($params) ? $params : 'array()';
    return "array_merge((array)$value, (array)$with)";
}, 'after');

// round：四舍五入，参数 "精度"
Zandy_Template::registerFunction('round', function ($value, $params = '') {
    $precision = !empty($params) ? (int)$params : 0;
    return "round((float)$value, $precision)";
}, 'after');

// abs：绝对值
Zandy_Template::registerFunction('abs', function ($value, $params = '') {
    return "abs($value)";
}, 'after');

// url_encode：URL 编码（rawurlencode，RFC 3986）
Zandy_Template::registerFunction('url_encode', function ($value, $params = '') {
    return "rawurlencode((string)$value)";
}, 'after');
