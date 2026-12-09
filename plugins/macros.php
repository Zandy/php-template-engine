<?php
/**
 * 宏定义插件
 *
 * 实现宏定义功能，支持定义可重复使用的代码块，类似函数。
 *
 * 核心功能：
 * - macro 指令：<!--{macro name="宏名称" 参数1="默认值1" 参数2="默认值2"}-->...<!--{/macro}-->
 * - call 指令：<!--{call name="宏名称" 参数1="值1" 参数2="值2"}-->
 *
 * 语法示例：
 *
 * 定义宏：
 * ```html
 * <!--{macro name="formatDate" date="" format="Y-m-d"}-->
 *     {echo date($format, strtotime($date))}
 * <!--{/macro}-->
 * ```
 *
 * 调用宏：
 * ```html
 * <p>发布日期：<!--{call name="formatDate" date="$postDate" format="Y-m-d H:i:s"}--></p>
 * ```
 *
 * 使用方式：
 *   require_once 'plugins/macros.php';
 *
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

/**
 * 宏注册表（静态变量，每个模板文件独立）
 * 结构：['宏名称' => ['content' => '宏内容', 'params' => ['param1' => 'default1', ...]]]
 */
if (!function_exists('zpte_get_macros')) {
    function zpte_get_macros()
    {
        global $zpte_macros_storage;
        if (!isset($GLOBALS['zte_macros_storage'])) {
            $GLOBALS['zte_macros_storage'] = array();
        }
        return $GLOBALS['zte_macros_storage'];
    }

    function zpte_set_macros($macros)
    {
        $GLOBALS['zte_macros_storage'] = $macros;
        return $macros;
    }

    function zpte_clear_macros()
    {
        $GLOBALS['zte_macros_storage'] = array();
    }
}

/**
 * 预处理宏定义和调用
 *
 * 处理流程：
 * 1. 解析所有 <!--{macro}-->...<!--{/macro}--> 定义，存储到宏注册表
 * 2. 替换所有 <!--{call name="..." ...}--> 为宏内容，并替换参数
 *
 * @param string $content 模板内容
 * @param string $tplDir 模板目录
 * @param string $cacheDir 缓存目录
 * @return string 处理后的模板内容
 */
if (!function_exists('zpte_preprocess_macros')) {
    function zpte_preprocess_macros($content, $tplDir = '', $cacheDir = '')
    {
        $delimiterLeft = ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT;
        $delimiterRight = ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT;
        $delimiterLeftPattern = preg_quote($delimiterLeft, '/');
        $delimiterRightPattern = preg_quote($delimiterRight, '/');

        // P0-3：literal 块内容不经过宏处理——literal 承诺"一律不解析"，
        // 其中的 macro/call 标签必须原样输出（历史实现宏正则在 literal
        // 内照常定义/展开）。处理完毕统一还原。
        $literalGuards = array();
        $content = Zandy_Template::protectLiteralBlocks($content, $literalGuards);

        // 清空宏注册表（每个模板文件独立）
        zpte_clear_macros();
        $macros = array();

        // {{{ 第一步：解析所有宏定义
        // 模式：<!--{macro name="宏名称" 参数1="默认值1" 参数2="默认值2"}-->...<!--{/macro}-->
        $macroPattern = "/" . $delimiterLeftPattern .
            "macro\\s+name=[\"']([^\"']+)[\"'](.*?)" .
            $delimiterRightPattern .
            "(.*?)" .
            $delimiterLeftPattern .
            "\\/macro" .
            $delimiterRightPattern . "/is";

        $offset = 0;
        while (preg_match($macroPattern, $content, $matches, PREG_OFFSET_CAPTURE, $offset)) {
            $macroName = trim($matches[1][0]);
            $paramsStr = trim($matches[2][0]);
            $macroContent = $matches[3][0];
            $fullMatch = $matches[0][0];
            $matchPos = $matches[0][1];

            // 解析参数
            $defaultParams = array();
            if (!empty($paramsStr)) {
                // 匹配 name="value" 格式的参数
                preg_match_all('/(\w+)=["\']([^"\']*)["\']/', $paramsStr, $paramMatches, PREG_SET_ORDER);
                foreach ($paramMatches as $paramMatch) {
                    $paramName = trim($paramMatch[1]);
                    $paramValue = trim($paramMatch[2]);
                    $defaultParams[$paramName] = $paramValue;
                }
            }

            // 存储宏定义
            $macros[$macroName] = array(
                'content' => $macroContent,
                'params' => $defaultParams
            );

            // 从模板中移除宏定义（宏定义不输出到最终模板）
            $content = substr_replace($content, '', $matchPos, strlen($fullMatch));

            // 更新偏移量（因为已经移除了匹配的内容）
            $offset = $matchPos;
        }

        // 保存宏注册表
        zpte_set_macros($macros);
        // }}}

        // {{{ 第二步：替换所有宏调用
        // 模式：<!--{call name="宏名称" 参数1="值1" 参数2="值2"}-->
        $callPattern = "/" . $delimiterLeftPattern .
            "call\\s+name=[\"']([^\"']+)[\"'](.*?)" .
            $delimiterRightPattern . "/is";

        $content = preg_replace_callback($callPattern, function ($matches) use ($macros, $delimiterLeft, $delimiterRight) {
            $macroName = trim($matches[1]);
            $paramsStr = trim($matches[2]);

            // 检查宏是否存在
            if (!isset($macros[$macroName])) {
                // 宏不存在，保留原样（历史实现 $matches[0][0] 把整个标签替换成单个字符 "<"）
                return $matches[0];
            }

            $macro = $macros[$macroName];
            $macroContent = $macro['content'];
            $defaultParams = $macro['params'];

            // 解析调用参数
            $callParams = array();
            if (!empty($paramsStr)) {
                // 匹配 name="value" 格式的参数
                preg_match_all('/(\w+)=["\']([^"\']*)["\']/', $paramsStr, $paramMatches, PREG_SET_ORDER);
                foreach ($paramMatches as $paramMatch) {
                    $paramName = trim($paramMatch[1]);
                    $paramValue = trim($paramMatch[2]);
                    $callParams[$paramName] = $paramValue;
                }
            }

            // 合并参数：调用参数覆盖默认参数
            $finalParams = array_merge($defaultParams, $callParams);

            // 替换宏内容中的参数
            $replacedContent = $macroContent;
            foreach ($finalParams as $paramName => $paramValue) {
                // 替换 $paramName 为参数值
                // 注意：参数值可能是变量（$var）或字符串字面量
                // 使用 (?!\w) 确保只匹配完整的参数名（避免匹配到 $paramName2 中的 $paramName）
                // 输出位置 {$param}：字符串字面量直接输出字面值（历史实现输出带引号的 {"Hi"}）；
                // 表达式位置 $param / {echo $param}：字符串字面量使用带引号的 PHP 字面量
                if (preg_match('/^\$/', $paramValue)) {
                    // 变量参数：输出位置保持 {$变量名}（变量名自带 $，不再重复拼接），表达式位置直接使用变量名
                    $bracedReplacement = '{' . $paramValue . '}';
                    $exprReplacement = $paramValue;
                    $replacedContent = preg_replace_callback(
                        '/\\{\\$' . preg_quote($paramName, '/') . '(?!\\w)\\}/',
                        function ($m) use ($bracedReplacement) {
                            return $bracedReplacement;
                        },
                        $replacedContent
                    );
                    $replacedContent = preg_replace(
                        '/\\$' . preg_quote($paramName, '/') . '(?!\\w)/',
                        $exprReplacement,
                        $replacedContent
                    );
                } else {
                    // 字符串字面量参数：输出位置用回调返回原始字面值，表达式位置加引号
                    $replacedContent = preg_replace_callback(
                        '/\\{\\$' . preg_quote($paramName, '/') . '(?!\\w)\\}/',
                        function ($m) use ($paramValue) {
                            return $paramValue;
                        },
                        $replacedContent
                    );
                    $quotedValue = '"' . addslashes($paramValue) . '"';
                    $replacedContent = preg_replace('/\\$' . preg_quote($paramName, '/') . '(?!\\w)/', $quotedValue, $replacedContent);
                }
            }

            return $replacedContent;
        }, $content);
        // }}}

        // P0-3：还原 literal 保护区
        return Zandy_Template::restoreLiteralBlocks($content, $literalGuards);
    }
}

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_get_macros')) {
    /** @deprecated 兼容转发——请用 zpte_get_macros（ZPTE 正名批旧名，将随退役段移除） */
    function zte_get_macros()
    {
        return zpte_get_macros();
    }
}

if (!function_exists('zte_set_macros')) {
    /** @deprecated 兼容转发——请用 zpte_set_macros（ZPTE 正名批旧名，将随退役段移除） */
    function zte_set_macros($macros)
    {
        return zpte_set_macros($macros);
    }
}

if (!function_exists('zte_clear_macros')) {
    /** @deprecated 兼容转发——请用 zpte_clear_macros（ZPTE 正名批旧名，将随退役段移除） */
    function zte_clear_macros()
    {
        return zpte_clear_macros();
    }
}

if (!function_exists('zte_preprocess_macros')) {
    /** @deprecated 兼容转发——请用 zpte_preprocess_macros（ZPTE 正名批旧名，将随退役段移除） */
    function zte_preprocess_macros($content, $tplDir = '', $cacheDir = '')
    {
        return zpte_preprocess_macros($content, $tplDir, $cacheDir);
    }
}

