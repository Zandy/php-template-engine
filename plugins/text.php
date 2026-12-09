<?php
/**
 * 文本增强插件（按需引入，不进 builtin 自动加载链）
 *
 * 三个文本过滤器：
 *   {$t|slug}              <!-- URL 友好化：hello world → hello-world -->
 *   {$t|excerpt:100}       <!-- 摘要：UTF-8 截断 100 字符 + 省略号 -->
 *   {$t|mask:3,4}          <!-- 打码：13812341234 → 138****1234（留前3后4） -->
 *
 * 全部 UTF-8 安全（纯正则 /u，无 mbstring 依赖）。
 *
 * 使用方式：
 *   require_once 'plugins/text.php';
 *
 * @author Zandy
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

if (!function_exists('zpte_text_slug')) {
    /**
     * URL 友好化（运行时函数）：小写、空白与特殊字符折叠为连字符；
     * 保留中日韩等 Unicode 字母（URL 编码后合法），连续连字符折叠
     *
     * @param string $s 原文
     * @return string slug
     */
    function zpte_text_slug($s)
    {
        $s = trim((string)$s);
        $s = function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
        // 非字母数字（Unicode 范围保留）替换为连字符
        $s = preg_replace('/[^\p{L}\p{N}]+/u', '-', $s);
        $s = trim($s, '-');
        return $s === null ? '' : $s;
    }
}

if (!function_exists('zpte_text_excerpt')) {
    /**
     * 摘要（运行时函数）：UTF-8 字符截断，超长追加省略号；空白折叠
     *
     * @param string $s 原文
     * @param int $length 最大字符数
     * @return string 摘要
     */
    function zpte_text_excerpt($s, $length = 100)
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string)$s));
        $length = max(1, (int)$length);
        if (preg_match_all('/./us', $s) <= $length) {
            return $s;
        }
        return preg_replace('/^(.{' . $length . '}).*$/su', '\\1', $s) . '…';
    }
}

if (!function_exists('zpte_text_mask')) {
    /**
     * 打码（运行时函数）：保留前 $head 后 $tail 字符，中间以 **** 替代；
     * 长度不足时整体打码
     *
     * @param string $s 原文
     * @param int $head 头部保留字符数
     * @param int $tail 尾部保留字符数
     * @return string 打码结果
     */
    function zpte_text_mask($s, $head = 3, $tail = 4)
    {
        $s = (string)$s;
        $head = max(0, (int)$head);
        $tail = max(0, (int)$tail);
        $len = preg_match_all('/./us', $s);
        if ($len <= $head + $tail) {
            return str_repeat('*', $len);
        }
        $h = preg_replace('/^(.{' . $head . '}).*$/su', '\\1', $s);
        $t = $tail > 0 ? preg_replace('/^.*(.{' . $tail . '})$/su', '\\1', $s) : '';
        return $h . '****' . $t;
    }
}

// slug：URL 友好化
Zandy_Template::registerFunction('slug', function ($value, $params = '') {
    return "zpte_text_slug($value)";
}, 'after');

// excerpt：摘要，参数 "长度"（默认 100）
Zandy_Template::registerFunction('excerpt', function ($value, $params = '') {
    $len = !empty($params) ? (int)$params : 100;
    return "zpte_text_excerpt($value, $len)";
}, 'after');

// mask：打码，参数 "头部保留,尾部保留"（默认 3,4）
Zandy_Template::registerFunction('mask', function ($value, $params = '') {
    $parts = !empty($params) ? zpte_filter_split_top($params) : array(); // 顶层逗号分割（感知引号/括号——与 filters.php 同款）
    $head = isset($parts[0]) && trim($parts[0]) !== '' ? (int)$parts[0] : 3;
    $tail = isset($parts[1]) && trim($parts[1]) !== '' ? (int)$parts[1] : 4;
    return "zpte_text_mask($value, $head, $tail)";
}, 'after');

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_text_slug')) {
    /** @deprecated 兼容转发——请用 zpte_text_slug（ZPTE 正名批旧名，将随退役段移除） */
    function zte_text_slug($s)
    {
        return zpte_text_slug($s);
    }
}

if (!function_exists('zte_text_excerpt')) {
    /** @deprecated 兼容转发——请用 zpte_text_excerpt（ZPTE 正名批旧名，将随退役段移除） */
    function zte_text_excerpt($s, $length = 100)
    {
        return zpte_text_excerpt($s, $length);
    }
}

if (!function_exists('zte_text_mask')) {
    /** @deprecated 兼容转发——请用 zpte_text_mask（ZPTE 正名批旧名，将随退役段移除） */
    function zte_text_mask($s, $head = 3, $tail = 4)
    {
        return zpte_text_mask($s, $head, $tail);
    }
}

