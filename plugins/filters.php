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
 * 常量输出（v1.19.0）：{'PHP_VERSION'|constant}——字符串字面量常量名在编译期
 * 已定义时内联常量值；编译期未定义 / 动态常量名（{$name|constant}）走运行时
 * constant() 解析。与 {|constant:'PHP_VERSION'} 函数通道并存（不同语法入口）。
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
    // v1.19.0：顶层逗号分割（感知引号/括号）——千分位 "," 等引号包裹的实参不再被
    // explode 误拆成空串（{$v|number_format:2,".",","} 曾丢失千分位）。判空用 !== ''：
    // '0' 是合法的小数位实参（empty('0') 为真，曾使 number_format:0 被当成无参数）
    $parts = $params !== '' ? zpte_filter_split_top($params) : array();
    $dec = isset($parts[0]) && $parts[0] !== '' ? (int)$parts[0] : 2;
    $point = isset($parts[1]) && $parts[1] !== '' ? "'" . addslashes(trim($parts[1], "'\"")) . "'" : "'.'";
    $sep = isset($parts[2]) && $parts[2] !== '' ? "'" . addslashes(trim($parts[2], "'\"")) . "'" : "','";
    return "number_format((float)$value, $dec, $point, $sep)";
}, 'after');

// json：JSON 编码（HEX 全套，JS 上下文安全）
Zandy_Template::registerFunction('json', function ($value, $params = '') {
    return "json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)";
}, 'after');

// slice：切片，参数 "偏移[,长度]"——数组 array_slice / 字符串 UTF-8 字符切片
Zandy_Template::registerFunction('slice', function ($value, $params = '') {
    // v1.19.0：顶层逗号分割（感知引号/括号），与 number_format / reduce 同口径
    $parts = $params !== '' ? zpte_filter_split_top($params) : array('0');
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

// ── plural 词形过滤器（v1.19.0 ICU 批，清单对齐项）──
// {$noun|plural}：英文词形复数（纯英文规则表 + 常见不规则词 + 不可数
// 清单；不做 locale 参数化——文档口径仅英文规则）。大小写行为：小写与
// 首字母大写词正确（头部保留 + 规则变换尾部）；全大写词变换为小写尾
// （边缘形态，文档注明）。handler 为编译期 codegen（契约同集合管道
// 过滤器——返回运行时表达式串），词形逻辑在 zpte_filter_plural 运行时
// 辅助函数内
if (!function_exists('zpte_filter_plural')) {
    /**
     * plural 词形复数运行时辅助（英文规则）
     *
     * @param string $value 单数名词
     * @return string 复数形态（不可数词原样）
     */
    function zpte_filter_plural($value)
    {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        $w = strtolower($value);
        $tail = strlen($value) - strlen($w); // 前缀长度（首字母大写词=1，纯小写=0）
        $head = substr($value, 0, $tail);
        // 不可数清单（无复数形态，原样返回）
        $uncountable = array(
            'news', 'information', 'water', 'music', 'advice', 'rice', 'money',
            'equipment', 'furniture', 'luggage', 'software', 'hardware',
            'feedback', 'knowledge', 'traffic', 'homework', 'housework',
            'progress', 'research', 'series', 'species', 'aircraft',
            'salmon', 'deer', 'sheep', 'fish', 'offspring',
        );
        if (in_array($w, $uncountable, true)) {
            return $value;
        }
        // 不规则词表（高频优先维护面）
        $irregular = array(
            'person' => 'people', 'man' => 'men', 'woman' => 'women',
            'child' => 'children', 'mouse' => 'mice', 'foot' => 'feet',
            'tooth' => 'teeth', 'goose' => 'geese', 'ox' => 'oxen',
            'louse' => 'lice', 'die' => 'dice',
            'leaf' => 'leaves', 'loaf' => 'loaves', 'thief' => 'thieves',
            'knife' => 'knives', 'wife' => 'wives', 'life' => 'lives',
            'half' => 'halves', 'calf' => 'calves', 'shelf' => 'shelves',
            'wolf' => 'wolves', 'elf' => 'elves', 'self' => 'selves',
            'potato' => 'potatoes', 'tomato' => 'tomatoes',
            'volcano' => 'volcanoes', 'hero' => 'heroes', 'echo' => 'echoes',
            'veto' => 'vetoes',
            'cactus' => 'cacti', 'focus' => 'foci', 'fungus' => 'fungi',
            'nucleus' => 'nuclei', 'syllabus' => 'syllabi', 'radius' => 'radii',
            'analysis' => 'analyses', 'diagnosis' => 'diagnoses',
            'oasis' => 'oases', 'thesis' => 'theses', 'crisis' => 'crises',
            'basis' => 'bases', 'ellipsis' => 'ellipses',
            'phenomenon' => 'phenomena', 'criterion' => 'criteria',
            'datum' => 'data', 'index' => 'indices', 'matrix' => 'matrices',
            'vertex' => 'vertices', 'axis' => 'axes',
            'bacterium' => 'bacteria', 'curriculum' => 'curricula',
            'medium' => 'media', 'memorandum' => 'memoranda',
        );
        if (isset($irregular[$w])) {
            return $head . $irregular[$w];
        }
        $last = substr($w, -1);
        $last2 = strlen($w) >= 2 ? substr($w, -2) : '';
        // -ch/-sh 结尾 +es；-s/-x/-z 结尾 +es
        // M12 复核修复：-ch 例外（stomach/epoch 等希腊/拉丁源 -ch 词 +s 而非 +es）
        if ($last2 === 'ch' && in_array($w, array('stomach', 'epoch', 'monarch', 'patriarch', 'matriarch', 'oligarch', 'hierarch'), true)) {
            return $head . $w . 's';
        }
        if (in_array($last2, array('ch', 'sh'), true) || in_array($last, array('s', 'x', 'z'), true)) {
            // M12 复核修复：-z 双写（quiz→quizzes——原规则 quizes 错误）
            if ($last === 'z' && strlen($w) > 1 && $w[strlen($w) - 2] === 'z') {
                return $head . $w . 'es';
            }
            if ($last === 'z' && strlen($w) > 1 && !in_array($w[strlen($w) - 2], array('a', 'e', 'i', 'o', 'u'), true)) {
                return $head . $w . 'zes';
            }
            return $head . $w . 'es';
        }
        // 辅音+y → -ies；元音+y → +s
        if ($last === 'y' && strlen($w) > 1 && strpos('aeiou', $w[strlen($w) - 2]) === false) {
            return $head . substr($w, 0, -1) . 'ies';
        }
        // -fe → -ves；-f → -ves（例外词白名单原样 +s）
        if ($last2 === 'fe') {
            return $head . substr($w, 0, -2) . 'ves';
        }
        // M12 复核修复：-f/-fe 例外表扩充（safe/cafe/chef/reef/brief/sheriff/
        // stomach/epoch 等常见词——原规则误输出 saves/caves/cheves/reeves）
        if ($last === 'f' && !in_array($w, array('roof', 'proof', 'chief', 'belief', 'grief', 'cliff', 'staff', 'skiff', 'safe', 'cafe', 'chef', 'reef', 'brief', 'sheriff', 'stomach', 'epoch', 'giraffe', 'coffee', 'toffee', 'puff', 'cuff', 'bluff', 'gruff', 'sniff', 'stiff', 'whiff'), true)) {
            return $head . substr($w, 0, -1) . 'ves';
        }
        // 常见 +o 词例外（photo/piano 等元音引导的外来词 +s）；-o 结尾
        // +es 的典型词已进不规则表（potato/hero 等）
        if ($last === 'o' && !in_array($w, array('photo', 'piano', 'halo', 'solo', 'logo', 'kilo', 'memo', 'pro', 'auto', 'demo', 'ego'), true) && strlen($w) > 1 && strpos('aeiou', $w[strlen($w) - 2]) === false) {
            return $head . $w . 'es';
        }
        return $head . $w . 's';
    }
}

Zandy_Template::registerFunction('plural', function ($value, $params = '') {
    // 编译期 codegen：返回运行时词形表达式串（$value=链值表达式串——
    // 契约同集合管道过滤器，勿按运行时值范式写）
    return 'zpte_filter_plural(' . $value . ')';
});

if (!function_exists('zpte_filter_constant_inlinable')) {
    /**
     * 常量值是否可安全内联进产物（constant 过滤器的编译期 codegen 辅助）
     *
     * 仅 null / 标量 / 纯标量数组：对象的 var_export 产物依赖类实现
     * __set_state（未实现即运行期致命）、资源/闭包不可导出——这类值一律
     * 退回运行时 constant() 解析（输出等价，仅产物形态不同）。
     *
     * @param mixed $v 常量值
     * @return bool
     */
    function zpte_filter_constant_inlinable($v)
    {
        if ($v === null || is_scalar($v)) {
            return true;
        }
        if (!is_array($v)) {
            return false;
        }
        foreach ($v as $item) {
            if (!zpte_filter_constant_inlinable($item)) {
                return false;
            }
        }
        return true;
    }
}

// 注册 constant 过滤器（v1.19.0，内置 28 → 29）：过滤器通道的常量输出
// {'PHP_VERSION'|constant}——语法已符合既有管道规则（F-10：变量段以引号开头，
// {"path"|asset} 先例），无需新词法。与 {|constant:'PHP_VERSION'} 函数通道并存。
Zandy_Template::registerFunction('constant', function ($value, $params = '') {
    // 编译期 codegen（契约同集合管道过滤器 / plural）——$value 是链值表达式串：
    //   {'PHP_VERSION'|constant}   字面量常量名（单/双引号）
    //   {$name|constant}           动态常量名
    if (!is_string($value)) {
        $value = (string)$value;
    }
    $value = trim($value);
    $name = trim($value, "'\"");
    if ($name !== '' && $name !== $value && defined($name)) {
        // a. 字面量 + 编译期已定义 → 内联常量值：编译期已知、PHP 常量不可
        //    重定义、零运行时调用（最快）。内联值位于产物代码段，且本替换发生在
        //    产物级 after 插件通道的最后一步（functions），不会被二次匹配
        // M1 复核修复：内联前同样过沙箱策略门（与运行时形态一致）——否则
        // 沙箱模板可通过内联读取任意已定义常量（DB 密码/密钥类常量泄露）
        Zandy_Template::checkExpressionAllowed("constant('" . $name . "')");
        $constVal = constant($name);
        if (zpte_filter_constant_inlinable($constVal)) {
            // A.4 复核修复：默认转义（tpl_default_escape/setDefaultEscape）开启时
            // 编译期转义字面量——内联形态经产物级通道替换（词法层为静态文本，
            // 不经 token 管道转义包装），不转义会与动态形态 {$n|constant} 行为
            // 不一致（XSS 面）。与 contextEscapedExpr 各上下文同语义，编译期
            // 求值零运行时成本。autoescape 块内形态产物无块边界可识别，
            // 保持例外（常量值来自宿主可信源，见 security.md）
            $escCtx = Zandy_Template::resolveDefaultEscapeCtx();
            if ($escCtx !== '') {
                if ($escCtx === 'js') {
                    $constVal = json_encode($constVal, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                } elseif ($escCtx === 'url') {
                    $constVal = rawurlencode((string)$constVal);
                } elseif ($escCtx === 'css') {
                    $constVal = preg_replace('/[^a-zA-Z0-9_#%,.\s-]/', '', (string)$constVal);
                } else {
                    $constVal = htmlspecialchars((string)$constVal, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                }
            }
            return var_export($constVal, true);
        }
    }
    // b/c. 编译期未定义的字面量（常量可能渲染前才 define）、动态常量名与不可
    //      内联的值（对象等）→ 运行时 constant() 解析（内部调用 PHP 内置
    //      constant()）；运行时仍未定义则遵循 PHP 语义（PHP 8+ 抛 Error，
    //      7.x 及以下告警并返回 null），不在编译期拦截（与 {echo} 同哲学）。运行时
    //      形态引入 constant() 调用面——沙箱策略口径与 {echo constant(…)} 一致
    //      （插件边界：模板表达式进产物前复用核心安全门）
    Zandy_Template::checkExpressionAllowed('constant(' . $value . ')');
    return 'constant(' . $value . ')';
});
