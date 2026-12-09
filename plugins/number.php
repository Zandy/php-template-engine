<?php
/**
 * 数字人性化插件（按需引入，不进 builtin 自动加载链）
 *
 * 三个数字过滤器：
 *   {$n|filesize}            <!-- 1536 → 1.5 KB -->
 *   {$n|money:"¥"}           <!-- 1234.5 → ¥1,234.50 -->
 *   {$n|percent:1}           <!-- 0.855 → 85.5%（小数转百分比） -->
 *
 * 使用方式：
 *   require_once 'plugins/number.php';
 *
 * @author Zandy
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

if (!function_exists('zpte_number_filesize')) {
    /**
     * 字节数人性化（运行时函数）：B/KB/MB/GB/TB，保留 1 位小数（整数去尾零）
     *
     * @param mixed $bytes 字节数
     * @return string 人性化尺寸
     */
    function zpte_number_filesize($bytes)
    {
        $bytes = (float)$bytes;
        $units = array('B', 'KB', 'MB', 'GB', 'TB', 'PB');
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }
        $num = $i === 0 ? (string)(int)$bytes : rtrim(rtrim(number_format($bytes, 1, '.', ''), '0'), '.');
        return $num . ' ' . $units[$i];
    }
}

// filesize：字节人性化
Zandy_Template::registerFunction('filesize', function ($value, $params = '') {
    return "zpte_number_filesize($value)";
}, 'after');

// money：货币格式，参数 "符号[,小数位]"（默认符号 $、2 位小数）
Zandy_Template::registerFunction('money', function ($value, $params = '') {
    $parts = !empty($params) ? zpte_filter_split_top($params) : array(); // 顶层逗号分割（感知引号/括号——与 filters.php 同款）
    $symbol = isset($parts[0]) && trim($parts[0]) !== '' ? trim(trim($parts[0]), "'\"") : '$';
    $dec = isset($parts[1]) && trim($parts[1]) !== '' ? (int)$parts[1] : 2;
    return "('" . addslashes($symbol) . "' . number_format((float)$value, $dec, '.', ','))";
}, 'after');

// percent：百分比，参数 "小数位"（默认 1）；输入为小数（0.855 → 85.5%）
Zandy_Template::registerFunction('percent', function ($value, $params = '') {
    $dec = !empty($params) ? (int)$params : 1;
    return "(rtrim(rtrim(number_format((float)$value * 100, $dec, '.', ''), '0'), '.') . '%')";
}, 'after');

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_number_filesize')) {
    /** @deprecated 兼容转发——请用 zpte_number_filesize（ZPTE 正名批旧名，将随退役段移除） */
    function zte_number_filesize($bytes)
    {
        return zpte_number_filesize($bytes);
    }
}

