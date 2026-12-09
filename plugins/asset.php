<?php
/**
 * 资源指纹插件（按需引入，不进 builtin 自动加载链）
 *
 * 静态资源缓存 busting——文件 mtime 作版本号：
 *   {"css/app.css"|asset}                        <!-- 输出 css/app.css?v=1699999999 -->
 *   {"css/app.css"|asset:$docroot}               <!-- 显式指定文件系统根 -->
 *
 * 版本号取自文件 mtime：文件变更 → URL 变更 → 浏览器/CDN 缓存自动失效。
 * 文件不存在时原样输出路径（不追加版本号，不报错——开发期容忍）。
 *
 * 使用方式：
 *   require_once 'plugins/asset.php';
 *
 * @author Zandy
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

if (!function_exists('zpte_asset_url')) {
    /**
     * 追加资源版本号（运行时函数）
     *
     * @param string $path 资源路径（站点相对，如 css/app.css 或 /css/app.css）
     * @param string|null $docroot 文件系统根（null 时取 DOCUMENT_ROOT）
     * @return string 带版本号的 URL
     */
    function zpte_asset_url($path, $docroot = null)
    {
        static $mtimeCache = array();
        $path = (string)$path;
        // 已有查询串的路径不处理（避免破坏外部 URL）
        if (strpos($path, '?') !== false || preg_match('#^https?://#i', $path)) {
            return $path;
        }
        $root = $docroot !== null ? rtrim($docroot, '/') : (isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/') : '');
        $fsPath = $root . '/' . ltrim($path, '/');
        if (!isset($mtimeCache[$fsPath])) {
            $mtimeCache[$fsPath] = is_file($fsPath) ? filemtime($fsPath) : null;
        }
        if ($mtimeCache[$fsPath] === null) {
            return $path;
        }
        return $path . '?v=' . $mtimeCache[$fsPath];
    }
}

// 注册 asset 过滤器：路径 | asset[:docroot表达式]
Zandy_Template::registerFunction('asset', function ($value, $params = '') {
    // 参数包装约定：$ 开头按表达式直通，其余按字符串字面量
    //（引擎会剥掉整体包裹参数的引号，裸值须由插件补引号）
    $root = trim($params);
    if ($root === '') {
        $root = 'null';
    } elseif ($root[0] !== '$') {
        $root = "'" . addslashes(trim($root, "'\"")) . "'";
    }
    return "zpte_asset_url($value, $root)";
}, 'after');

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_asset_url')) {
    /** @deprecated 兼容转发——请用 zpte_asset_url（ZPTE 正名批旧名，将随退役段移除） */
    function zte_asset_url($path, $docroot = null)
    {
        return zpte_asset_url($path, $docroot);
    }
}

