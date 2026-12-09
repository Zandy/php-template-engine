<?php
/**
 * 分页插件（按需引入，不进 builtin 自动加载链）
 *
 * 提供分页 HTML 生成过滤器：
 *   {$page|page_links:$totalPages:"?page=%d"}        <!-- 基础分页 -->
 *   {$page|page_links:$totalPages:"?page=%d":3}      <!-- 窗口半径 3 -->
 *
 * 生成形态：上一页/页码序列（当前页高亮 span）/省略号/下一页；
 * 页码围绕当前页开窗（默认半径 2），首尾始终可见。
 *
 * 使用方式：
 *   require_once 'plugins/pagination.php';
 *
 * @author Zandy
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 依赖自举：编译期使用 zpte_filter_split_top（定义于 filters.php）——
// 手动安装（仅 require 本插件）场景下缺失会导致编译期 Fatal
if (!function_exists('zpte_filter_split_top')) {
    require_once __DIR__ . '/filters.php';
}

if (!function_exists('zpte_pagination_links')) {
    /**
     * 生成分页链接 HTML（运行时函数）
     *
     * @param mixed $current 当前页码
     * @param mixed $totalPages 总页数
     * @param string $urlPattern URL 模式（%d 为页码占位）
     * @param int $window 当前页两侧页码半径
     * @return string 分页 HTML
     */
    function zpte_pagination_links($current, $totalPages, $urlPattern, $window = 2)
    {
        $current = max(1, (int)$current);
        $totalPages = max(1, (int)$totalPages);
        $window = max(1, (int)$window);
        if ($totalPages <= 1) {
            return '';
        }
        $current = min($current, $totalPages);
        $html = '';
        // 上一页
        if ($current > 1) {
            $html .= '<a href="' . htmlspecialchars(sprintf($urlPattern, $current - 1), ENT_QUOTES, 'UTF-8') . '" class="page-prev">&laquo;</a>';
        }
        // 页码序列：首尾恒在，当前页开窗，缺口省略号
        $pages = array(1);
        for ($p = $current - $window; $p <= $current + $window; $p++) {
            if ($p > 1 && $p < $totalPages) {
                $pages[] = $p;
            }
        }
        $pages[] = $totalPages;
        $pages = array_values(array_unique($pages));
        sort($pages);
        $prev = 0;
        foreach ($pages as $p) {
            if ($prev && $p - $prev > 1) {
                $html .= '<span class="page-ellipsis">&hellip;</span>';
            }
            if ($p === $current) {
                $html .= '<span class="page-current">' . $p . '</span>';
            } else {
                $html .= '<a href="' . htmlspecialchars(sprintf($urlPattern, $p), ENT_QUOTES, 'UTF-8') . '">' . $p . '</a>';
            }
            $prev = $p;
        }
        // 下一页
        if ($current < $totalPages) {
            $html .= '<a href="' . htmlspecialchars(sprintf($urlPattern, $current + 1), ENT_QUOTES, 'UTF-8') . '" class="page-next">&raquo;</a>';
        }
        return $html;
    }
}

// 注册 page_links 过滤器：当前页 | page_links:总页数:URL模式[:窗口半径]
Zandy_Template::registerFunction('page_links', function ($value, $params = '') {
    $parts = !empty($params) ? zpte_filter_split_top($params) : array(); // 顶层逗号分割（感知引号/括号——与 filters.php 同款）
    $total = isset($parts[0]) && trim($parts[0]) !== '' ? trim($parts[0]) : '1';
    $window = isset($parts[2]) && trim($parts[2]) !== '' ? (int)$parts[2] : 2;
    // URL 模式包装约定：$ 开头按表达式直通，其余按字符串字面量
    //（引擎会剥掉整体包裹参数的引号，裸值须由插件补引号）
    $pattern = isset($parts[1]) && trim($parts[1]) !== '' ? trim($parts[1]) : '?page=%d';
    if ($pattern[0] === '$') {
        // 表达式直通
    } else {
        $pattern = "'" . addslashes(trim($pattern, "'\"")) . "'";
    }
    return "zpte_pagination_links($value, $total, $pattern, $window)";
}, 'after');

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_pagination_links')) {
    /** @deprecated 兼容转发——请用 zpte_pagination_links（ZPTE 正名批旧名，将随退役段移除） */
    function zte_pagination_links($current, $totalPages, $urlPattern, $window = 2)
    {
        return zpte_pagination_links($current, $totalPages, $urlPattern, $window);
    }
}

