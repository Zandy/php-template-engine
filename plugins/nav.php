<?php
/**
 * 导航/URL 插件（按需引入，不进 builtin 自动加载链）
 *
 * 两个导航过滤器：
 *   {"/about"|nav_active}                  <!-- 当前路径匹配 → 输出 active -->
 *   {"/about"|nav_active:"on"}             <!-- 自定义命中输出 -->
 *   {"page=1"|query_merge:["page"=>2,"s"=>"x"]}  <!-- 合并 query -->
 *
 * 使用方式：
 *   require_once 'plugins/nav.php';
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

if (!function_exists('zpte_nav_active')) {
    /**
     * 当前路径命中判断（运行时函数）：REQUEST_URI 的路径部分与给定路径
     * 前缀匹配（首页精确匹配）则输出命中串，否则空串
     *
     * @param string $path 待判路径
     * @param string $hit 命中输出（默认 'active'）
     * @param string|null $uri 显式 URI（测试用；null 取 REQUEST_URI）
     * @return string 命中输出或空串
     */
    function zpte_nav_active($path, $hit = 'active', $uri = null)
    {
        $uri = $uri !== null ? $uri : (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '');
        $currentPath = parse_url($uri, PHP_URL_PATH);
        $currentPath = $currentPath === false || $currentPath === null ? '/' : $currentPath;
        $path = '/' . ltrim((string)$path, '/');
        if ($path === '/') {
            return $currentPath === '/' ? $hit : '';
        }
        // 前缀匹配：/about 命中 /about 与 /about/team，不命中 /abouts
        if ($currentPath === $path || strpos($currentPath, $path . '/') === 0) {
            return $hit;
        }
        return '';
    }
}

if (!function_exists('zpte_query_merge')) {
    /**
     * query 合并（运行时函数）：解析 base query 串，并入新参数
     *（同键覆盖），生成新 query 串（不含 ? 前缀）
     *
     * @param string $base 基础 query 串（如 page=1&s=x）
     * @param array $params 并入参数
     * @return string 合并后的 query 串
     */
    function zpte_query_merge($base, $params)
    {
        $query = array();
        parse_str((string)$base, $query);
        if (is_array($params)) {
            foreach ($params as $k => $v) {
                $query[$k] = $v;
            }
        }
        return http_build_query($query);
    }
}

// nav_active：导航命中，参数 "命中输出[:URI表达式]"（默认 active）
Zandy_Template::registerFunction('nav_active', function ($value, $params = '') {
    // 参数包装约定：$ 开头按表达式直通，其余按字符串字面量
    $wrap = function ($p) {
        $p = trim($p);
        if ($p === '') return "''";
        if ($p[0] === '$') return $p;
        return "'" . addslashes(trim($p, "'\"")) . "'";
    };
    $parts = !empty($params) ? zpte_filter_split_top($params) : array(); // 顶层逗号分割（感知引号/括号——与 filters.php 同款）
    $hit = isset($parts[0]) && trim($parts[0]) !== '' ? $wrap($parts[0]) : "'active'";
    $uri = isset($parts[1]) && trim($parts[1]) !== '' ? $wrap($parts[1]) : 'null';
    return "zpte_nav_active($value, $hit, $uri)";
}, 'after');

// query_merge：query 合并，参数为并入数组表达式
Zandy_Template::registerFunction('query_merge', function ($value, $params = '') {
    $with = !empty($params) ? $params : 'array()';
    return "zpte_query_merge($value, $with)";
}, 'after');

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_nav_active')) {
    /** @deprecated 兼容转发——请用 zpte_nav_active（ZPTE 正名批旧名，将随退役段移除） */
    function zte_nav_active($path, $hit = 'active', $uri = null)
    {
        return zpte_nav_active($path, $hit, $uri);
    }
}

if (!function_exists('zte_query_merge')) {
    /** @deprecated 兼容转发——请用 zpte_query_merge（ZPTE 正名批旧名，将随退役段移除） */
    function zte_query_merge($base, $params)
    {
        return zpte_query_merge($base, $params);
    }
}

