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
/**
 * ============================================================
 * 集合管道过滤器（ZPTE 正名批，业界通行数据管道对齐）
 * · map / filter / reduce / sort / column
 * · 架构口径：本插件 handler 为「编译期代码生成器」——入参 $value
 *   是当前链值的 PHP 表达式串，返回值是拼入产物的 PHP 表达式串
 *   （与 json/url_encode 等 codegen 过滤器同范式）。
 * · 安全：callable/键表达式由编译期 checkExpressionAllowed 沙箱
 *   复检（V2-06 表达式直通同门），产物零 eval。
 * · 5.6 兼容：callable 字符串形态（'strtolower'）全版本可用；
 *   fn() 箭头闭包形态需 PHP 7.4+（文档口径）。
 * ============================================================
 */

if (!function_exists('zpte_filter_split_top')) {
    /** 顶层逗号分割（感知 ()/[]/{}/引号——reduce "fn($a, $b) => $a + $b, 10" 场景） */
    function zpte_filter_split_top($s)
    {
        $parts = array();
        $depth = 0;
        $quote = null;
        $buf = '';
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $buf .= $s[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $depth++;
                $buf .= $ch;
                continue;
            }
            if ($ch === ')' || $ch === ']' || $ch === '}') {
                $depth--;
                $buf .= $ch;
                continue;
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $parts[] = $buf;
        return array_map('trim', $parts);
    }
}

if (!function_exists('zpte_filter_split_top')) {
    /** 顶层逗号分割（感知 ()/[]/{}/引号——reduce "fn($a, $b) => $a + $b, 10" 场景） */
    function zpte_filter_split_top($s)
    {
        $parts = array();
        $depth = 0;
        $quote = null;
        $buf = '';
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $ch = $s[$i];
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $buf .= $s[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $depth++;
                $buf .= $ch;
                continue;
            }
            if ($ch === ')' || $ch === ']' || $ch === '}') {
                $depth--;
                $buf .= $ch;
                continue;
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        $parts[] = $buf;
        return array_map('trim', $parts);
    }
}

if (!function_exists('zpte_filter_resolve_callable')) {
    /** 参数表达式 → callable（函数名/方法串快路径；闭包表达式求值） */
    function zpte_filter_resolve_callable($expr)
    {
        $expr = trim($expr);
        if ($expr === '') {
            return null;
        }
        if (function_exists($expr) || is_callable($expr)) {
            return $expr;
        }
        return eval("return {$expr};");
    }
}

if (!function_exists('zpte_filter_resolve_scalar')) {
    /** 参数表达式 → 标量（引号串剥引号 / 数字 / $ 表达式求值） */
    function zpte_filter_resolve_scalar($expr)
    {
        $expr = trim($expr);
        $len = strlen($expr);
        if ($len >= 2 && (($expr[0] === '"' && $expr[$len - 1] === '"') || ($expr[0] === "'" && $expr[$len - 1] === "'"))) {
            return substr($expr, 1, -1);
        }
        if (is_numeric($expr)) {
            return $expr + 0;
        }
        return eval("return {$expr};");
    }
}



if (!function_exists('zpte_filter_key_expr')) {
    /** 键/初值参数 → PHP 表达式（裸标识符按字符串；数字字面；$ 表达式原样） */
    function zpte_filter_key_expr($expr)
    {
        $expr = trim($expr);
        if ($expr === '') {
            return 'null';
        }
        if (is_numeric($expr)) {
            return $expr;
        }
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $expr)) {
            return "'" . $expr . "'"; // 裸词按字符串键（列名/键名惯例）
        }
        return $expr; // $expr / $arr['k'] / 函数调用等表达式原样嵌入（编译期已过沙箱门）
    }
}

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
    // v1.14.0：参数 $ 开头按表达式直通（与插件参数约定一致），其余按字面量；
    // 表达式模式须运行时拼接进正则（单引号正则内变量不插值）
    if ($params !== '' && $params[0] === '$') {
        return "preg_replace('/^(.{0,' . " . $params . " . '}).*/su', '\\\\1', $value)";
    }
    $length = !empty($params) ? (int)$params : 50;
    return "preg_replace('/^(.{0," . $length . "}).*/su', '\\\\1', $value)";
}, 'after');

// 注册 default 过滤器：默认值
Zandy_Template::registerFunction('default', function ($value, $params = '') {
    $default = !empty($params) ? $params : "''";
    // v1.14.0：$ 开头按表达式直通；引号包裹原样；其余按字符串字面量
    if ($default !== "''" && $default[0] !== '$' && !preg_match('/^[\'"]/', $default)) {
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
    // v1.14.0：$ 开头按表达式直通；引号包裹原样；其余按字符串字面量
    if ($format[0] !== '$' && !preg_match('/^[\'"]/', $format)) {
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
    // v1.14.0：各项 $ 开头按表达式直通，其余按整数；表达式模式运行时拼接进正则
    $offExpr = trim($parts[0]) !== '' && trim($parts[0])[0] === '$';
    $offCode = $offExpr ? trim($parts[0]) : (string)(int)$parts[0];
    if (isset($parts[1]) && trim($parts[1]) !== '') {
        $lenExpr = trim($parts[1])[0] === '$';
        $lenCode = $lenExpr ? trim($parts[1]) : (string)(int)$parts[1];
        if ($offExpr || $lenExpr) {
            return "(is_array($value) ? array_slice($value, " . $offCode . ", " . $lenCode . ") : preg_replace('/^(.{0,' . " . $offCode . " . '})(.{' . " . $lenCode . " . '}).*$/su', '\\\\2', $value))";
        }
        return "(is_array($value) ? array_slice($value, $offCode, $lenCode) : preg_replace('/^(.{0," . $offCode . "})(.{" . $lenCode . "}).*$/su', '\\\\2', $value))";
    }
    if ($offExpr) {
        return "(is_array($value) ? array_slice($value, " . $offCode . ") : preg_replace('/^(.{0,' . " . $offCode . " . '})(.*)$/su', '\\\\2', $value))";
    }
    return "(is_array($value) ? array_slice($value, $offCode) : preg_replace('/^(.{0," . $offCode . "})(.*)$/su', '\\\\2', $value))";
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

// ── 集合管道过滤器（业界通行数据管道，ZPTE 正名批）──
Zandy_Template::registerFunction('map', function ($value, $params = '') {
    // {$items|map:fn($r) => $r["score"] * 2} / {$items|map:'strtoupper'}
    if ($value === '' || trim($params) === '') { return $value; } // 空表达式透传
    $cb = trim($params);
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $cb)) { $cb = "'" . $cb . "'"; } // 裸函数名 → 字符串回调
    return 'array_map(' . $cb . ', (array)(' . $value . '))';
});

Zandy_Template::registerFunction('filter', function ($value, $params = '') {
    // {$items|filter:fn($v) => $v > 10}；空参 = 真值过滤（键保留）
    if (!is_string($value) || $value === '') {
        return $value;
    }
    $cb = trim($params);
    if ($cb === '') {
        return 'array_filter((array)(' . $value . '))';
    }
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $cb)) {
        $cb = "'" . $cb . "'"; // 裸函数名 → 字符串回调
    }
    return 'array_filter((array)(' . $value . '), ' . $cb . ')';
});

Zandy_Template::registerFunction('reduce', function ($value, $params = '') {
    // {$nums|reduce:fn($a, $b) => $a + $b, 10}——顶层逗号分割闭包与初值
    if (!is_string($value) || $value === '') { return $value; }
    $parts = zpte_filter_split_top($params);
    $cbExpr = trim(isset($parts[0]) ? $parts[0] : '');
    $initialExpr = trim(isset($parts[1]) ? $parts[1] : '0');
    if ($cbExpr === '') {
        return $value;
    }
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $cbExpr)) {
        $cbExpr = "'" . $cbExpr . "'"; // 裸函数名 → 字符串回调
    }
    return 'array_reduce((array)(' . $value . '), ' . $cbExpr . ', ' . zpte_filter_key_expr($initialExpr) . ')';
});

Zandy_Template::registerFunction('sort', function ($value, $params = '') {
    // {$items|sort}（关联键保留，值升序）/ {$items|sort:fn($a, $b) => $a["id"] <=> $b["id"]}（重建索引）
    if (!is_string($value) || $value === '') { return $value; }
    $cb = trim($params);
    if ($cb === '') {
        // 单表达式形态：IIFE 内 asort（值升序、关联键保留）
        return 'call_user_func(function ($arr) { asort($arr); return $arr; }, (array)(' . $value . '))';
    }
    if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $cb)) { $cb = "'" . $cb . "'"; }
    return 'call_user_func(function ($arr, $cmp) { usort($arr, $cmp); return $arr; }, (array)(' . $value . '), ' . $cb . ')';
});

Zandy_Template::registerFunction('column', function ($value, $params = '') {
    // {$rows|column:'name'}（array_column；键经 zpte_filter_key_expr）
    if (!is_string($value) || $value === '') { return $value; }
    return 'array_column((array)(' . $value . '), ' . zpte_filter_key_expr($params) . ')';
});
