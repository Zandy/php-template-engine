<?php
/**
 * SEO 插件（按需引入，不进 builtin 自动加载链）
 *
 * 两个 SEO 指令：
 *   <!--{seo_meta title="页面标题" description="$desc"}-->
 *     → <title>页面标题</title><meta name="description" content="...">
 *   <!--{seo_og title="..." description="..." image="$img" url="$u" type="article"}-->
 *     → og: 系列 meta 标签
 *   <!--{seo_jsonld $data}-->
 *     → <script type="application/ld+json">{...}</script>（数组运行时编码）
 *
 * 属性值支持字面量与表达式（$ 开头直通 PHP）；HTML 属性转义内建。
 *
 * 使用方式：
 *   require_once 'plugins/seo.php';
 *
 * @author Zandy
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

if (!function_exists('zpte_seo_meta_tags')) {
    /**
     * 生成 meta 标签组（运行时函数）
     *
     * @param array $attrs 名值对（title 生成 <title>，其余生成 <meta name>）
     * @return string HTML
     */
    function zpte_seo_meta_tags($attrs)
    {
        $html = '';
        foreach ((array)$attrs as $name => $value) {
            $value = (string)$value;
            if ($value === '') {
                continue;
            }
            if ($name === 'title') {
                $html .= '<title>' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</title>';
            } else {
                $html .= '<meta name="' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" content="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
            }
        }
        return $html;
    }
}

if (!function_exists('zpte_seo_og_tags')) {
    /**
     * 生成 Open Graph 标签组（运行时函数）
     *
     * @param array $attrs og 属性名值对（自动加 og: 前缀）
     * @return string HTML
     */
    function zpte_seo_og_tags($attrs)
    {
        $html = '';
        foreach ((array)$attrs as $name => $value) {
            $value = (string)$value;
            if ($value === '') {
                continue;
            }
            $html .= '<meta property="og:' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '" content="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '">';
        }
        return $html;
    }
}

if (!function_exists('zpte_seo_jsonld_tag')) {
    /**
     * 生成 JSON-LD 结构化数据脚本（运行时函数）
     *
     * @param array $data 结构化数据
     * @return string script 标签 HTML
     */
    function zpte_seo_jsonld_tag($data)
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
        return '<script type="application/ld+json">' . $json . '</script>';
    }
}

// seo_meta / seo_og 指令：属性解析（key="字面量" 或 key="$expr" 表达式）
if (!function_exists('zpte_seo_parse_attrs')) {
    /**
     * 解析指令体属性为 PHP 数组表达式（编译期辅助）
     *
     * @param string $body 指令体（去掉指令名后的部分）
     * @return string PHP array(...) 表达式
     */
    function zpte_seo_parse_attrs($body)
    {
        $pairs = array();
        if (preg_match_all('/(\w+)\s*=\s*"([^"]*)"/', $body, $m, PREG_SET_ORDER)) {
            foreach ($m as $attr) {
                $v = $attr[2];
                // $ 开头视为表达式直通，其余按字符串字面量
                if ($v !== '' && $v[0] === '$') {
                    // P0-2：表达式直通前必须过核心沙箱/策略检查（与
                    // custom-loop/fragment-cache 等插件同一契约）——历史实现
                    // 未检查，沙箱下 $GLOBALS 等超级全局可经属性注入执行
                    Zandy_Template::checkExpressionAllowed($v);
                }
                $pairs[] = var_export($attr[1], true) . ' => ' . ($v !== '' && $v[0] === '$' ? $v : var_export($v, true));
            }
        }
        return 'array(' . implode(', ', $pairs) . ')';
    }
}

Zandy_Template::registerDirective('seo_meta', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    return Zandy_Template::staticIslandClose($EOB) . "\r\necho zpte_seo_meta_tags(" . zpte_seo_parse_attrs($params) . "); " . Zandy_Template::staticIslandOpen($EOB);
});

Zandy_Template::registerDirective('seo_og', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    return Zandy_Template::staticIslandClose($EOB) . "\r\necho zpte_seo_og_tags(" . zpte_seo_parse_attrs($params) . "); " . Zandy_Template::staticIslandOpen($EOB);
});

Zandy_Template::registerDirective('seo_jsonld', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    $expr = trim($params);
    if ($expr === '') {
        $expr = 'array()';
    } else {
        // P0-2：参数整体拼进产物 PHP（echo zpte_seo_jsonld_tag(<expr>)），
        // 沙箱/策略下必须过核心表达式检查——历史实现未检查，
        // <!--{seo_jsonld $GLOBALS["siteConf"]["tplBaseDir"]}--> 可回显内部配置
        Zandy_Template::checkExpressionAllowed($expr);
    }
    return Zandy_Template::staticIslandClose($EOB) . "\r\necho zpte_seo_jsonld_tag(" . $expr . "); " . Zandy_Template::staticIslandOpen($EOB);
});

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_seo_meta_tags')) {
    /** @deprecated 兼容转发——请用 zpte_seo_meta_tags（ZPTE 正名批旧名，将随退役段移除） */
    function zte_seo_meta_tags($attrs)
    {
        return zpte_seo_meta_tags($attrs);
    }
}

if (!function_exists('zte_seo_og_tags')) {
    /** @deprecated 兼容转发——请用 zpte_seo_og_tags（ZPTE 正名批旧名，将随退役段移除） */
    function zte_seo_og_tags($attrs)
    {
        return zpte_seo_og_tags($attrs);
    }
}

if (!function_exists('zte_seo_jsonld_tag')) {
    /** @deprecated 兼容转发——请用 zpte_seo_jsonld_tag（ZPTE 正名批旧名，将随退役段移除） */
    function zte_seo_jsonld_tag($data)
    {
        return zpte_seo_jsonld_tag($data);
    }
}

if (!function_exists('zte_seo_parse_attrs')) {
    /** @deprecated 兼容转发——请用 zpte_seo_parse_attrs（ZPTE 正名批旧名，将随退役段移除） */
    function zte_seo_parse_attrs($body)
    {
        return zpte_seo_parse_attrs($body);
    }
}

