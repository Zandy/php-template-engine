<?php
/**
 * 模板片段缓存插件
 *
 * 实现模板片段缓存功能，支持缓存模板片段，提高性能。
 *
 * 核心功能：
 * - cache 指令：<!--{cache key="缓存键" time="缓存时间（秒）"}-->...<!--{/cache}-->
 * - 支持缓存时间控制
 * - 支持缓存键自定义（字符串字面量或变量）
 * - 保持与现有缓存机制兼容
 *
 * 实现方式：
 * - 预处理阶段：识别缓存块，用特殊标记包裹块内容
 * - 模板解析阶段：正常解析块内容为 PHP 代码
 * - 后处理阶段：将标记替换为运行时缓存检查代码
 *
 * 语法示例：
 *
 * ```html
 * <!--{cache key="user_list" time="3600"}-->
 *     <!-- 需要缓存的内容 -->
 *     <!--{loop $users as $user}-->
 *         <li>{$user['name']}</li>
 *     <!--{/loop}-->
 * <!--{/cache}-->
 * ```
 *
 * 使用方式：
 *   require_once 'plugins/fragment-cache.php';
 *
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zpte')) {
    require_once __DIR__ . '/../Template.php';
}

if (!function_exists('zpte_fragment_unserialize')) {
    /**
     * 反序列化片段缓存数据（PHP 7+ 禁止对象实例化，防反序列化对象注入）
     *
     * @param string $raw 序列化字符串
     * @return mixed|false
     */
    function zpte_fragment_unserialize($raw)
    {
        if (!is_string($raw)) {
            return false;
        }
        if (PHP_VERSION_ID >= 70000) {
            return @unserialize($raw, array('allowed_classes' => false));
        }
        return @unserialize($raw);
    }
}

/**
 * 预处理模板片段缓存（在模板解析之前）
 *
 * 处理流程：
 * 1. 解析所有 <!--{cache key="..." time="..."}-->...<!--{/cache}--> 块
 * 2. 用特殊标记包裹块内容，等待后续处理
 *
 * @param string $content 模板内容
 * @param string $tplDir 模板目录
 * @param string $cacheDir 缓存目录
 * @return string 处理后的模板内容
 */
if (!function_exists('zpte_fragment_store_exists')) {
    /**
     * 片段缓存存储委托：存在性判定
     *
     * 默认（未注册外部存储）：文件存在性判定，语义与历史实现逐字等价。
     * 注册外部存储（Zpte::setFragmentCacheStore）后委托钩子——
     * 适配 PSR-16 等外部后端（zpte-cache-psr16 桥提供适配器）。
     *
     * 注意：外部存储模式下进程内 memo（文件 mtime 键控）自动旁路
     * （无文件则 mtime 缺失，memo_get 返回 null 落到本委托读取）。
     *
     * @param string $file 片段缓存文件路径（委托键——适配器可自行映射）
     * @return bool
     */
    function zpte_fragment_store_exists($file)
    {
        $hooks = Zpte::fragmentStoreHooks();
        if ($hooks !== null) {
            return (bool)call_user_func($hooks['exists'], $file);
        }
        return file_exists($file);
    }
}

if (!function_exists('zpte_fragment_store_read')) {
    /**
     * 片段缓存存储委托：读取原始串（serialize 形态）
     * 返回 false = 未命中（调用方按缓存 miss 处理）
     */
    function zpte_fragment_store_read($file)
    {
        $hooks = Zpte::fragmentStoreHooks();
        if ($hooks !== null) {
            return call_user_func($hooks['read'], $file);
        }
        return @file_get_contents($file);
    }
}

if (!function_exists('zpte_fragment_store_write')) {
    /**
     * 片段缓存存储委托：写入原始串
     *
     * 默认实现 = V2-11 文件原子写语义逐字保留：is_link 符号链接复核
     * （防御性跳写）+ tempnam 随机临时文件（同目录）+ 0644 + rename
     * 原子替换。返回 false = 写失败（调用方按失败路径处理）。
     */
    function zpte_fragment_store_write($file, $raw)
    {
        $hooks = Zpte::fragmentStoreHooks();
        if ($hooks !== null) {
            return (bool)call_user_func($hooks['write'], $file, $raw);
        }
        if (is_link($file)) {
            return false;
        }
        $tmp = @tempnam(dirname($file), '.ztef');
        if ($tmp !== false && @file_put_contents($tmp, $raw) !== false) {
            @chmod($tmp, 0644);
            if (!@rename($tmp, $file)) {
                @unlink($tmp);
                return false;
            }
            @chmod($file, 0644);
            return true;
        }
        if ($tmp !== false) {
            @unlink($tmp);
        }
        return false;
    }
}

if (!function_exists('zpte_fragment_literal_spans')) {
    /**
     * 提取内容中全部 literal 块的跨度（P0-3）
     *
     * literal 承诺"一律不解析"——其中的 cache 标签不得被片段缓存预处理
     * 转换（历史实现把 literal 内的 cache 块换成运行时缓存代码，生成的
     * PHP 源码（含绝对路径）被当字面文本打印到页面）。
     * 入口一次扫描（O(n)），扫描循环内只做位置比较，不重复跑正则。
     *
     * @param string $content 模板内容
     * @return array 跨度列表，每项 array(起点, 终点[不含])，按起点升序
     */
    function zpte_fragment_literal_spans($content)
    {
        // literal 开/闭标签正则由 LOGIC 定界符常量驱动（与
        // Zpte::protectLiteralBlocks 同构；-? 空白控制适配）
        $leftQ = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
        $rightQ = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');
        $openPattern = '/' . $leftQ . '-?literal-?' . $rightQ . '/is';
        $closePattern = '/' . $leftQ . '-?\/literal-?' . $rightQ . '/is';
        $spans = array();
        $pos = 0;
        $len = strlen($content);
        while ($pos < $len && preg_match($openPattern, $content, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $start = $m[0][1];
            $bodyStart = $start + strlen($m[0][0]);
            if (!preg_match($closePattern, $content, $cm, PREG_OFFSET_CAPTURE, $bodyStart)) {
                // 未闭合 literal：余下全部按字面（与词法"无闭合不解析内部"一致）
                $spans[] = array($start, $len);
                break;
            }
            $end = $cm[0][1] + strlen($cm[0][0]);
            $spans[] = array($start, $end);
            $pos = $end;
        }
        return $spans;
    }
}

if (!function_exists('zpte_preprocess_fragment_cache')) {
    function zpte_preprocess_fragment_cache($content, $tplDir = '', $cacheDir = '', $skipNested = false)
    {
        // 注意：不再跳过嵌套的缓存块，而是递归处理它们
        // 这样可以支持嵌套缓存

        $delimiterLeft = ZPTE_DELIMITER_LOGIC_LEFT;
        $delimiterRight = ZPTE_DELIMITER_LOGIC_RIGHT;
        $delimiterLeftPattern = preg_quote($delimiterLeft, '/');
        $delimiterRightPattern = preg_quote($delimiterRight, '/');

        // 初始化缓存块存储
        if (Zpte::fragmentRuntimeGet('__fragment_cache_blocks') === null) {
            Zpte::fragmentRuntimeSet('__fragment_cache_blocks', array());
        }

        // 缓存目录：$cacheDir . '/fragments/'
        // 如果 $cacheDir 为空，尝试从站点配置（siteConf）获取
        if (empty($cacheDir)) {
            $siteConf = Zpte::getSiteConf();
            $cacheDir = isset($siteConf['tplCacheBaseDir']) ? $siteConf['tplCacheBaseDir'] : '';
        }
        $fragmentCacheDir = rtrim($cacheDir, '/') . '/fragments/';

        // {{{ 解析所有缓存块（支持嵌套）
        // 使用栈来正确处理嵌套的缓存块
        // F-04：块序号为函数局部计数（每次顶层调用从 0 开始）——历史实现用
        // static 计数 + microtime，同一模板两次编译产物不同（确定性破坏）；
        // 嵌套递归调用（skipNested=true）只剥离标签不生成标记，不消费序号
        $markerCounter = 0;

        // 匹配缓存开始标签的模式（支持 if、tags、depends 属性）
        // 语法：<!--{cache key="..." time="..." if="..." tags="..." depends="..."}-->
        $cacheStartPattern = "/" . $delimiterLeftPattern .
            "cache\\s+key=[\"']([^\"']+)[\"']" .
            "(?:\\s+time=[\"']([^\"']+)[\"'])?" .
            "(?:\\s+if=[\"']([^\"']+)[\"'])?" .
            "(?:\\s+tags=[\"']([^\"']+)[\"'])?" .
            "(?:\\s+depends=[\"']([^\"']+)[\"'])?" .
            "\\s*" .
            $delimiterRightPattern . "/i";
        // 匹配缓存结束标签的模式
        $cacheEndPattern = "/" . $delimiterLeftPattern .
            "\\/cache" .
            $delimiterRightPattern . "/i";

        $result = '';
        $pos = 0;
        $len = strlen($content);
        $stack = array(); // 栈：存储嵌套的缓存块信息
        // P0-3：literal 跨度表（入口一次扫描）——扫描指针前方的 cache 标签
        // 若位于 literal 块内，整个 literal 段按字面跳过
        $literalSpans = zpte_fragment_literal_spans($content);
        $literalSpanIdx = 0;

        while ($pos < $len) {
            // 查找下一个缓存开始标签
            if (preg_match($cacheStartPattern, $content, $startMatch, PREG_OFFSET_CAPTURE, $pos)) {
                $startPos = $startMatch[0][1];
                $startLen = strlen($startMatch[0][0]);
                // P0-3：推进 literal 跨度指针，跳过已越过的跨度
                while ($literalSpanIdx < count($literalSpans) && $literalSpans[$literalSpanIdx][1] <= $pos) {
                    $literalSpanIdx++;
                }
                if ($literalSpanIdx < count($literalSpans) && $literalSpans[$literalSpanIdx][0] < $startPos) {
                    // literal 起点在 cache 标签之前：literal 段（含其中的
                    // cache 标签）按字面附加，扫描指针越过整个 literal 段
                    $spanEnd = $literalSpans[$literalSpanIdx][1];
                    $result .= substr($content, $pos, $spanEnd - $pos);
                    $pos = $spanEnd;
                    $literalSpanIdx++;
                    continue;
                }
                $cacheKey = trim($startMatch[1][0]);
                $cacheTime = isset($startMatch[2]) && !empty(trim($startMatch[2][0])) ? trim($startMatch[2][0]) : '3600';
                $cacheIf = isset($startMatch[3]) && !empty(trim($startMatch[3][0])) ? trim($startMatch[3][0]) : '';
                $cacheTags = isset($startMatch[4]) && !empty(trim($startMatch[4][0])) ? trim($startMatch[4][0]) : '';
                $cacheDepends = isset($startMatch[5]) && !empty(trim($startMatch[5][0])) ? trim($startMatch[5][0]) : '';

                // 将开始标签之前的内容添加到结果
                $result .= substr($content, $pos, $startPos - $pos);

                // 查找对应的结束标签（考虑嵌套）
                $depth = 1;
                $searchPos = $startPos + $startLen;
                $endPos = false;
                $endLen = 0;

                while ($depth > 0 && $searchPos < $len) {
                    // 查找下一个开始或结束标签
                    $nextStart = preg_match($cacheStartPattern, $content, $nextStartMatch, PREG_OFFSET_CAPTURE, $searchPos);
                    $nextEnd = preg_match($cacheEndPattern, $content, $nextEndMatch, PREG_OFFSET_CAPTURE, $searchPos);

                    $nextStartPos = $nextStart ? $nextStartMatch[0][1] : $len;
                    $nextEndPos = $nextEnd ? $nextEndMatch[0][1] : $len;

                    if ($nextStartPos < $nextEndPos) {
                        // 找到嵌套的开始标签
                        $depth++;
                        $searchPos = $nextStartPos + strlen($nextStartMatch[0][0]);
                    } elseif ($nextEndPos < $len) {
                        // 找到结束标签
                        $depth--;
                        if ($depth == 0) {
                            $endPos = $nextEndPos;
                            $endLen = strlen($nextEndMatch[0][0]);
                        } else {
                            $searchPos = $nextEndPos + strlen($nextEndMatch[0][0]);
                        }
                    } else {
                        // 没有找到匹配的结束标签，跳出循环
                        break;
                    }
                }

                if ($endPos !== false) {
                    // 提取块内容
                    $cacheContent = substr($content, $startPos + $startLen, $endPos - ($startPos + $startLen));

                    if ($skipNested) {
                        // v1.14.0：嵌套缓存——内层块不独立缓存（外层缓存已含整个
                        // 子树结果）。严格剥离内层标签保留内容，并继续递归剥除
                        // 更深层；历史实现让内外层各自生成标记，标记替换的
                        // heredoc 拆分会把静态文本拆到外层缓存分支之外，
                        // 导致每次渲染多输出一层 O/T（OOITT / OOOITTT 累积）。
                        $result .= zpte_preprocess_fragment_cache($cacheContent, $tplDir, $cacheDir, true);
                        $pos = $endPos + $endLen;
                        continue;
                    }

                    // 递归处理块内容（包括内层的缓存块）
                    // 注意：这里会递归调用 zpte_preprocess_fragment_cache，处理内层的缓存块
                    // 内层缓存块会被替换为标记，然后外层缓存块的内容会包含这些标记
                    $processedContent = zpte_preprocess_fragment_cache($cacheContent, $tplDir, $cacheDir, true);

                    // 然后解析为 PHP 代码（此时内层缓存块已经被替换为标记）
                    // 注意：需要跳过后处理阶段，避免内层标记被提前替换
                    $originalFlag = Zpte::fragmentRuntimeGet('__zpte_parsing_fragment_cache', false);
                    Zpte::fragmentRuntimeSet('__zpte_parsing_fragment_cache', true);
                    // 临时禁用后处理，避免内层标记被提前替换
                    $originalPostprocessFlag = Zpte::fragmentRuntimeGet('__zpte_skip_postprocess_fragment_cache', false);
                    Zpte::fragmentRuntimeSet('__zpte_skip_postprocess_fragment_cache', true);
                    $parsedContent = Zpte::parse($processedContent, $tplDir, $cacheDir);
                    Zpte::fragmentRuntimeSet('__zpte_skip_postprocess_fragment_cache', $originalPostprocessFlag);
                    Zpte::fragmentRuntimeSet('__zpte_parsing_fragment_cache', $originalFlag);

                    // parse() 产物本身是完整合法的 PHP 片段（heredoc 包裹的静态文本 +
                    // 指令代码），直接作为片段内容嵌入即可，无需剥离外层 heredoc。
                    // 历史实现在这里剥离外层 heredoc：当块内容以指令/输出节点开头时，
                    // 产物首个 heredoc 为空，剥离正则的 \s* 会滑过空 heredoc 的结束标记
                    // 并吃掉指令前缀，随后框架化状态机丢弃首段 → Parse error 或静默空输出。

                    // 生成唯一标记（F-04：确定性派生——块序号 + 内容哈希，
                    // 不含 microtime；同内容两次编译产物逐字节一致，
                    // 同模板内相同 key/time/内容的重复块由序号区分）
                    $markerCounter++;
                    $marker = '__FRAGMENT_CACHE_MARKER_' . $markerCounter . '_' . md5($cacheKey . $cacheTime . $cacheContent) . '__';

                    // 存储块信息和已解析的内容
                    $fragmentBlocks = Zpte::fragmentRuntimeGet('__fragment_cache_blocks', array());
                    $fragmentBlocks[$marker] = array(
                        'key' => $cacheKey,
                        'time' => $cacheTime,
                        'if' => $cacheIf, // 条件表达式（可选）
                        'tags' => $cacheTags, // 缓存标签（可选，逗号分隔）
                        'depends' => $cacheDepends, // 缓存依赖（可选）
                        'content' => $cacheContent, // 原始内容（用于调试）
                        'parsedContent' => $parsedContent, // 已解析的 PHP 代码
                        'cacheDir' => $fragmentCacheDir,
                        'tplDir' => $tplDir
                    );
                    Zpte::fragmentRuntimeSet('__fragment_cache_blocks', $fragmentBlocks);

                    // 将标记添加到结果
                    $result .= $marker;

                    // 移动到结束标签之后
                    $pos = $endPos + $endLen;
                } else {
                    // 没有找到匹配的结束标签，保留原样
                    $result .= substr($content, $startPos, $startLen);
                    $pos = $startPos + $startLen;
                }
            } else {
                // 没有找到更多的缓存块，添加剩余内容
                $result .= substr($content, $pos);
                break;
            }
        }

        $content = $result;
        // }}}

        return $content;
    }
}

/**
 * 单遍定位产物中所有已知标记的出现位置
 *
 * 标记格式固定为 __FRAGMENT_CACHE_MARKER_<序号>_<md5>__（本插件生成），
 * 用字面前缀 + 下一个 "__" 边界解析即可，无需对整份产物跑正则。
 *
 * @param string $content 已解析的模板内容（PHP 代码）
 * @param array $blocks 当前待处理的片段块表（标记 => 块信息）
 * @return array 形如 array(array(位置, 标记), ...)，按位置升序
 */
if (!function_exists('zpte_fragment_locate_markers')) {
    function zpte_fragment_locate_markers($content, $blocks)
    {
        $prefix = '__FRAGMENT_CACHE_MARKER_';
        $prefixLen = strlen($prefix);
        $out = array();
        $pos = 0;
        while (($pos = strpos($content, $prefix, $pos)) !== false) {
            $end = strpos($content, '__', $pos + $prefixLen);
            if ($end === false) {
                break;
            }
            $marker = substr($content, $pos, $end + 2 - $pos);
            if (isset($blocks[$marker])) {
                $out[] = array($pos, $marker);
            }
            $pos = $end + 2;
        }
        return $out;
    }
}

/**
 * 单遍定位产物中的 heredoc 输出块
 *
 * 只做字面量定位与一次 \G 锚定的 ID 解析，不对整份产物跑回溯正则——
 * 历史实现的 `(?:(?!\2;).)*?` 嵌套量词在 ≥400 块时触发 PCRE JIT 栈上限
 * （preg_last_error()=6），preg_match 静默返回 false 后兜底把运行时代码
 * 写进 heredoc，产物直接 Parse error。
 *
 * @param string $content 已解析的模板内容（PHP 代码）
 * @return array 每项 array('start','body','close','end')：
 *               start=echo <<<ID 起点，body=块体起点，close=结束符起点，end=结束符之后
 */
if (!function_exists('zpte_fragment_locate_heredocs')) {
    function zpte_fragment_locate_heredocs($content)
    {
        $out = array();
        $pos = 0;
        $len = strlen($content);
        while ($pos < $len && ($pos = strpos($content, 'echo <<<', $pos)) !== false) {
            // 两形态共享后续定位逻辑：heredoc（echo <<<ID）与 nowdoc
            // （echo <<<'ID'，tpl_product_syntax='nowdoc'）——结束标识符
            // 同形（\r\nID;）。短路 || 保证单一匹配语义
            if (preg_match('/\Gecho <<<([A-Za-z_][A-Za-z0-9_]*)[ \t]*\r?\n/', $content, $m, 0, $pos)
                || preg_match('/\Gecho <<<\'([A-Za-z_][A-Za-z0-9_]*)\'[ \t]*\r?\n/', $content, $m, 0, $pos)) {
                $id = $m[1];
                $body = $pos + strlen($m[0]);
                $close = strpos($content, "\r\n" . $id . ';', $body);
                $closeLen = 2 + strlen($id) + 1;
                if ($close === false) {
                    $close = strpos($content, "\n" . $id . ';', $body);
                    $closeLen = 1 + strlen($id) + 1;
                }
                if ($close !== false) {
                    $out[] = array('start' => $pos, 'body' => $body, 'close' => $close, 'end' => $close + $closeLen);
                    $pos = $close + $closeLen;
                    continue;
                }
            }
            // 不是 heredoc 起始（模板字面文本等）：跳过这 7 个字符继续
            $pos += 7;
        }
        return $out;
    }
}

/**
 * 提取成对标记之间的内容
 *
 * 等价于历史正则 marker\s*\r?\n(.*?)\r?\n\s*marker 的捕获组，
 * 但改为字面量定位 + 两个只作用于小片段的首尾锚定正则，避免大回溯。
 *
 * @param string $content 已解析的模板内容
 * @param string $marker 标记
 * @param int $from 从该位置开始查找首个标记
 * @return string|false 提取到的内容；PCRE 失败时返回 false（调用方必须报错，
 *                      不得降级为把代码塞进 heredoc）
 */
if (!function_exists('zpte_fragment_extract_between')) {
    function zpte_fragment_extract_between($content, $marker, $from = 0)
    {
        $first = strpos($content, $marker, $from);
        if ($first === false) {
            return '';
        }
        $bodyStart = $first + strlen($marker);
        $second = strpos($content, $marker, $bodyStart);
        if ($second === false) {
            return '';
        }
        $text = substr($content, $bodyStart, $second - $bodyStart);
        // 首部 \s*\r?\n：吃掉标记后到首个换行（含）的空白
        $m = array();
        if (preg_match('/^\s*\r?\n/', $text, $m)) {
            $text = substr($text, strlen($m[0]));
        } elseif (preg_last_error() !== PREG_NO_ERROR) {
            return false;
        }
        // 尾部 \r?\n\s*：吃掉末个换行及其后的空白
        $m = array();
        if (preg_match('/\r?\n\s*$/', $text, $m)) {
            $text = substr($text, 0, strlen($text) - strlen($m[0]));
        } elseif (preg_last_error() !== PREG_NO_ERROR) {
            return false;
        }
        return $text;
    }
}

/**
 * 是否 quote 产物语法形态（tpl_product_syntax='quote'）
 *
 * quote 产物无 heredoc/nowdoc 岛——静态文本在单引号 echo 串中，
 * 片段缓存标记后处理需走语句级拆分通道（zpte_fragment_quote_edits），
 * 不得落入 outside 兜底（str_replace 会把缓存 PHP 嵌进单引号串，
 * 产物直接 Parse error）。
 */
if (!function_exists('zpte_fragment_quote_product')) {
    function zpte_fragment_quote_product()
    {
        if (!class_exists('Zpte') || !method_exists('Zpte', 'productSyntaxMode')) {
            return false;
        }
        // 与引擎同一判定（env 矩阵钩子 > siteConf > 默认）——插件自读
        // siteConf 会漏掉 ZPTE_PRODUCT_SYNTAX 环境覆盖（矩阵测试下
        // quote 产物落入 heredoc 通道，缓存 PHP 被 str_replace 进单引号串）
        return Zpte::productSyntaxMode() === 'quote';
    }
}

/**
 * 是否 native 产物语法形态（tpl_product_syntax='native'）
 *
 * native 产物中标记在 HTML 游程（PHP 岛外）——缓存代码须岛包裹
 *（<?php ... ?>）替换，与 quote 通道（语句级拆分）不同构。
 */
if (!function_exists('zpte_fragment_native_product')) {
    function zpte_fragment_native_product()
    {
        if (!class_exists('Zpte') || !method_exists('Zpte', 'productSyntaxMode')) {
            return false;
        }
        return Zpte::productSyntaxMode() === 'native';
    }
}

/**
 * PHP 单引号串反转义（quote 形态产物专用）
 *
 * 仅 \\ 与 \' 为转义序列，其余 \ 原样保留——与引擎 echo 累加器的
 * 发射规则互逆（先逐字符扫描，不用 str_replace 链避免 \\' 序歧义）。
 */
if (!function_exists('zpte_fragment_sq_decode')) {
    function zpte_fragment_sq_decode($s)
    {
        $out = '';
        $l = strlen($s);
        for ($i = 0; $i < $l; $i++) {
            if ($s[$i] === '\\' && $i + 1 < $l && ($s[$i + 1] === '\\' || $s[$i + 1] === "'")) {
                $out .= $s[$i + 1];
                $i++;
            } else {
                $out .= $s[$i];
            }
        }
        return $out;
    }
}

/**
 * PHP 单引号串转义（quote 形态产物专用）——与引擎发射规则一致
 */
if (!function_exists('zpte_fragment_sq_encode')) {
    function zpte_fragment_sq_encode($s)
    {
        return str_replace(array('\\', "'"), array('\\\\', "\\'"), $s);
    }
}

/**
 * 扫描产物中顶层 echo 语句跨度（quote 形态专用）
 *
 * 状态机跳过单/双引号串（含 \ 转义）、行/块注释、圆括号深度——只在
 * 深度 0、非串非注释处识别 echo 关键字与其配对 ;。产物虽为编译器
 * 机器生成，但字符串/注释内容可含任意字符（缓存代码模板的 // 注释
 * 可带用户 key 的引号），必须状态机扫描，不得用正则。
 *
 * @param string $content 产物 PHP
 * @return array 每项 array('start','end')：end 为配对 ; 之后位置
 */
if (!function_exists('zpte_fragment_locate_quote_echoes')) {
    function zpte_fragment_locate_quote_echoes($content)
    {
        $spans = array();
        $len = strlen($content);
        $i = 0;
        $depth = 0;
        while ($i < $len) {
            $c = $content[$i];
            if ($c === "'" || $c === '"') {
                // 单/双引号串：\ 转义下一字符
                $q = $c;
                $i++;
                while ($i < $len && $content[$i] !== $q) {
                    if ($content[$i] === '\\') {
                        $i++;
                    }
                    $i++;
                }
                $i++;
                continue;
            }
            if ($c === '/' && $i + 1 < $len && $content[$i + 1] === '/') {
                $nl = strpos($content, "\n", $i + 2);
                $i = ($nl === false) ? $len : $nl + 1;
                continue;
            }
            if ($c === '/' && $i + 1 < $len && $content[$i + 1] === '*') {
                $be = strpos($content, '*/', $i + 2);
                $i = ($be === false) ? $len : $be + 2;
                continue;
            }
            if ($c === '(') {
                $depth++;
                $i++;
                continue;
            }
            if ($c === ')') {
                $depth--;
                $i++;
                continue;
            }
            if ($depth === 0 && substr($content, $i, 5) === 'echo '
                && ($i === 0 || strpos('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_$', $content[$i - 1]) === false)) {
                // 配对语句终点：串/括号深度 0 的 ;
                $j = $i + 5;
                $d2 = 0;
                while ($j < $len) {
                    $cj = $content[$j];
                    if ($cj === "'" || $cj === '"') {
                        $q = $cj;
                        $j++;
                        while ($j < $len && $content[$j] !== $q) {
                            if ($content[$j] === '\\') {
                                $j++;
                            }
                            $j++;
                        }
                        $j++;
                        continue;
                    }
                    if ($cj === '(') {
                        $d2++;
                        $j++;
                        continue;
                    }
                    if ($cj === ')') {
                        $d2--;
                        $j++;
                        continue;
                    }
                    if ($cj === ';' && $d2 === 0) {
                        break;
                    }
                    $j++;
                }
                if ($j < $len) {
                    $spans[] = array('start' => $i, 'end' => $j + 1);
                    $i = $j + 1;
                    continue;
                }
            }
            $i++;
        }
        return $spans;
    }
}

/**
 * 单条 quote echo 语句的标记拆分重建
 *
 *   echo 'a',($v),'pre__MARKER__post','b';
 * 重建为：
 *   echo 'a',($v),'pre';<缓存代码>echo 'post','b';
 * echo 参数按序拼接输出，拆分前后渲染输出逐字节一致；空段省略。
 *
 * @param string $stmt 完整语句（echo 到 ; 含）
 * @param array $markersInStmt 语句内标记（去重）
 * @param array $blocks 标记 => 块信息
 * @param array &$processed 已处理标记（累加输出）
 * @return string|null 重建文本；parsedContent 缺失返回 null（保留原语句）
 */
if (!function_exists('zpte_fragment_quote_split_stmt')) {
    function zpte_fragment_quote_split_stmt($stmt, $markersInStmt, $blocks, &$processed)
    {
        // 去 echo 前缀与 ; 后缀，按顶层逗号切参数（串/括号感知）
        $inner = substr($stmt, 5, -1);
        $args = array();
        $len = strlen($inner);
        $i = 0;
        $depth = 0;
        $argStart = 0;
        while ($i < $len) {
            $c = $inner[$i];
            if ($c === "'" || $c === '"') {
                $q = $c;
                $i++;
                while ($i < $len && $inner[$i] !== $q) {
                    if ($inner[$i] === '\\') {
                        $i++;
                    }
                    $i++;
                }
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
            } elseif ($c === ',' && $depth === 0) {
                $args[] = substr($inner, $argStart, $i - $argStart);
                $argStart = $i + 1;
            }
            $i++;
        }
        $args[] = substr($inner, $argStart);

        $outParts = array();
        $pending = array();
        $flushPending = function () use (&$pending, &$outParts) {
            if (!empty($pending)) {
                $outParts[] = 'echo ' . implode(',', $pending) . ';';
                $pending = array();
            }
        };
        foreach ($args as $arg) {
            $isString = strlen($arg) >= 2 && $arg[0] === "'" && substr($arg, -1) === "'";
            if (!$isString) {
                $pending[] = $arg; // 表达式参数原样保留
                continue;
            }
            $raw = zpte_fragment_sq_decode(substr($arg, 1, -1));
            // 该串参数内的标记（按串内位置升序；标记唯一哈希，全串至多一次）
            $hits = array();
            foreach ($markersInStmt as $marker) {
                $p = strpos($raw, $marker);
                if ($p !== false) {
                    $hits[] = array($p, $marker);
                }
            }
            if (empty($hits)) {
                $pending[] = $arg;
                continue;
            }
            usort($hits, function ($a, $b) {
                return $a[0] - $b[0];
            });
            $cur = 0;
            foreach ($hits as $h) {
                $pre = substr($raw, $cur, $h[0] - $cur);
                if ($pre !== '') {
                    $pending[] = "'" . zpte_fragment_sq_encode($pre) . "'";
                }
                $flushPending();
                $block = $blocks[$h[1]];
                $parsedContent = isset($block['parsedContent']) ? $block['parsedContent'] : '';
                if (empty($parsedContent)) {
                    // 与 heredoc 通道同语义：明确报错保留原标记，绝不静默降级
                    error_log('Fragment cache: 标记内容提取失败（' . $h[1] . '），保留原标记以免产物损坏');
                    return null;
                }
                $outParts[] = zpte_generate_fragment_cache_code($block, $parsedContent);
                $processed[$h[1]] = true;
                $cur = $h[0] + strlen($h[1]);
            }
            $post = substr($raw, $cur);
            if ($post !== '') {
                $pending[] = "'" . zpte_fragment_sq_encode($post) . "'";
            }
        }
        $flushPending();
        return implode("\n", $outParts);
    }
}

/**
 * quote 形态标记拆分通道：产出与 heredoc 通道同形的 edits
 *
 * @param string $content 产物
 * @param array $blocks 标记 => 块信息
 * @param array $occurrences 标记出现位置（升序）
 * @param array &$processed 已处理标记（累加输出）
 * @return array edits：array(起点, 终点, 替换文本)，按起点升序互不重叠
 */
if (!function_exists('zpte_fragment_quote_edits')) {
    function zpte_fragment_quote_edits($content, $blocks, $occurrences, &$processed)
    {
        $edits = array();
        if (empty($occurrences)) {
            return $edits;
        }
        $spans = zpte_fragment_locate_quote_echoes($content);
        // 标记 → 所属 echo 语句分组（occurrences 与 spans 均按位置升序，
        // 单调指针一趟分组；不属于任何 echo 语句的标记留 outside 兜底）
        $byStmt = array();
        $spanIdx = 0;
        $spanCount = count($spans);
        foreach ($occurrences as $item) {
            while ($spanIdx < $spanCount && $spans[$spanIdx]['end'] <= $item[0]) {
                $spanIdx++;
            }
            if ($spanIdx < $spanCount && $item[0] >= $spans[$spanIdx]['start']) {
                $byStmt[$spanIdx][$item[1]] = $item[1];
            }
        }
        foreach ($byStmt as $si => $markersInStmt) {
            $span = $spans[$si];
            $stmt = substr($content, $span['start'], $span['end'] - $span['start']);
            $replacement = zpte_fragment_quote_split_stmt($stmt, $markersInStmt, $blocks, $processed);
            if ($replacement === null) {
                continue; // 保留原语句，标记留 outside 兜底
            }
            $edits[] = array($span['start'], $span['end'], $replacement);
        }
        return $edits;
    }
}

/**
 * 后处理模板片段缓存（在模板解析完成后）
 *
 * 处理流程：
 * 1. 查找所有特殊标记
 * 2. 提取标记之间的已解析 PHP 代码
 * 3. 生成运行时缓存检查代码
 * 4. 替换标记为缓存检查代码
 *
 * @param string $content 已解析的模板内容（PHP 代码）
 * @param string $tplDir 模板目录
 * @param string $cacheDir 缓存目录
 * @return string 处理后的模板内容（PHP 代码）
 */
if (!function_exists('zpte_postprocess_fragment_cache')) {
    function zpte_postprocess_fragment_cache($content, $tplDir = '', $cacheDir = '')
    {
        if (empty(Zpte::fragmentRuntimeGet('__fragment_cache_blocks'))) {
            return $content;
        }

        // 支持嵌套缓存：需要按顺序处理标记（从内到外）
        // 内层标记在外层标记的 parsedContent 中，所以需要多次遍历，直到所有标记都被处理
        $maxIterations = 10; // 防止无限循环
        $iteration = 0;
        // F-04：拆分 heredoc 标识符的确定性序号（不含 microtime）——
        // 遍历顺序确定，同内容两次编译产物逐字节一致
        $heredocSeq = 0;

        while (!empty(Zpte::fragmentRuntimeGet('__fragment_cache_blocks')) && $iteration < $maxIterations) {
            $iteration++;
            $processedAny = false;
            $blocks = Zpte::fragmentRuntimeGet('__fragment_cache_blocks', array());

            // D3：本轮的标记位置与 heredoc 边界各扫一遍（O(内容)），
            // 不再对每个标记重跑"嵌套负向断言"大正则（块数 × 产物大小，且会触发 JIT 栈上限）
            $occurrences = zpte_fragment_locate_markers($content, $blocks);
            if (empty($occurrences)) {
                break;
            }
            $heredocs = zpte_fragment_locate_heredocs($content);

            // 同一 heredoc 内的多个标记合并为一次重建：前置文本 heredoc + 各段缓存代码 + 后置文本 heredoc
            $edits = array();      // array(起点, 终点, 替换文本)
            $processed = array();  // 已处理的标记
            $occIndex = 0;
            $occCount = count($occurrences);
            if (zpte_fragment_native_product()) {
                // native 产物语法形态：标记在 HTML 游程（PHP 岛外）——
                // 缓存代码岛包裹（开标签+代码+闭合标签）直接 str_replace；
                // 标记是静态文本不可能位于 PHP 岛内，无需 quote 通道的语句拆分。
                // 处理后落入下方统一的「移除已处理标记」清理（不得 continue 跳过）
                foreach ($occurrences as $item) {
                    $marker = $item[1];
                    if (isset($processed[$marker])) {
                        continue;
                    }
                    $block = $blocks[$marker];
                    $parsedContent = isset($block['parsedContent']) ? $block['parsedContent'] : '';
                    if (empty($parsedContent)) {
                        $parsedContent = zpte_fragment_extract_between($content, $marker, $item[0]);
                        if ($parsedContent === false) {
                            error_log('Fragment cache: 标记内容提取失败（' . $marker . '），保留原标记以免产物损坏');
                            continue;
                        }
                    }
                    $cacheCode = zpte_generate_fragment_cache_code($block, $parsedContent);
                    // H2 复核修复（复验）：native 通道闭标签后无条件补 \n——
                    // PHP 恒吞噬闭标签后第一个换行（补的被吞噬、原换行保住）；
                    // 否则缓存块标记后跟换行时丢一个换行（与 staticIslandOpen
                    // native 分支同一修复原则，1121 行既有正确代码同款手法）
                    $content = str_replace($marker, '<?php ' . $cacheCode . ' ?>' . "\n", $content);
                    $processed[$marker] = true;
                    $processedAny = true;
                }
            } elseif (zpte_fragment_quote_product()) {
                // quote 产物语法形态：产物无 heredoc 岛（静态文本在单引号
                // echo 串中）——走语句级拆分通道，产出同形 $edits/$processed，
                // 由下方统一的 rebuild 与 outside 兜底收尾
                $edits = zpte_fragment_quote_edits($content, $blocks, $occurrences, $processed);
            } else {
            foreach ($heredocs as $hd) {
                while ($occIndex < $occCount && $occurrences[$occIndex][0] < $hd['body']) {
                    $occIndex++;
                }
                $group = array();
                while ($occIndex < $occCount && $occurrences[$occIndex][0] < $hd['close']) {
                    $group[] = $occurrences[$occIndex];
                    $occIndex++;
                }
                if (empty($group)) {
                    continue;
                }
                $replacement = '';
                $cursor = $hd['body'];
                $groupMarkers = array();
                $groupOk = true;
                foreach ($group as $item) {
                    $marker = $item[1];
                    $markerPos = $item[0];
                    $block = $blocks[$marker];
                    $parsedContent = isset($block['parsedContent']) ? $block['parsedContent'] : '';
                    if (empty($parsedContent)) {
                        $parsedContent = zpte_fragment_extract_between($content, $marker, $markerPos);
                        if ($parsedContent === false) {
                            // 明确报错而非静默降级：绝不把运行时代码塞进 heredoc（会毁掉产物语法）
                            error_log('Fragment cache: 标记内容提取失败（' . $marker . '），保留原标记以免产物损坏');
                            $groupOk = false;
                            break;
                        }
                    }
                    $cacheCode = zpte_generate_fragment_cache_code($block, $parsedContent);
                    // 标记前的静态文本单独成块，避免缓存代码吞掉同一 heredoc 里的既有静态文本
                    $preText = substr($content, $cursor, $markerPos - $cursor);
                    if ('' !== $preText) {
                        $preId = 'Z_' . md5($preText . '_pre_' . $heredocSeq) . '_Y';
                        $heredocSeq++;
                        // M2 复核修复：pre 重发按产品形态走（getHeredocStart/End）——
                        // nowdoc 模式下不再被按 heredoc 发射（$foo 插值/\t 变 TAB）
                        $replacement .= Zpte::getHeredocStart($preId) . $preText . Zpte::getHeredocEnd($preId) . "\n";
                    }
                    $replacement .= $cacheCode;
                    $cursor = $markerPos + strlen($marker);
                    $groupMarkers[] = $marker;
                }
                if (!$groupOk) {
                    continue; // 本 heredoc 保持原样，标记留在未处理列表
                }
                foreach ($groupMarkers as $marker) {
                    $processed[$marker] = true;
                }
                $postText = substr($content, $cursor, $hd['close'] - $cursor);
                if ('' !== $postText) {
                    $postId = 'Z_' . md5($postText . '_post_' . $heredocSeq) . '_Y';
                    $heredocSeq++;
                    // M2 复核修复：post 重发按产品形态走（同 pre）
                    $replacement .= Zpte::getHeredocStart($postId) . $postText . Zpte::getHeredocEnd($postId) . "\n";
                }
                $edits[] = array($hd['start'], $hd['end'], $replacement);
            }
            }

            // 一次性重建内容（edits 按起点升序且互不重叠）
            if (!empty($edits)) {
                $rebuilt = '';
                $last = 0;
                foreach ($edits as $edit) {
                    $rebuilt .= substr($content, $last, $edit[0] - $last) . $edit[2];
                    $last = $edit[1];
                }
                $rebuilt .= substr($content, $last);
                $content = $rebuilt;
                $processedAny = true;
            }

            // 不在 heredoc 内的标记：保持旧语义，直接替换标记本身
            $outside = array();
            foreach ($occurrences as $item) {
                if (isset($processed[$item[1]]) || isset($outside[$item[1]])) {
                    continue;
                }
                $outside[$item[1]] = $item[1];
            }
            foreach ($outside as $marker) {
                $block = $blocks[$marker];
                $parsedContent = isset($block['parsedContent']) ? $block['parsedContent'] : '';
                if (empty($parsedContent)) {
                    $parsedContent = zpte_fragment_extract_between($content, $marker);
                    if ($parsedContent === false) {
                        error_log('Fragment cache: 标记内容提取失败（' . $marker . '），跳过该片段以免产物损坏');
                        continue;
                    }
                }
                $cacheCode = zpte_generate_fragment_cache_code($block, $parsedContent);
                $content = str_replace($marker, $cacheCode, $content);
                $processed[$marker] = true;
                $processedAny = true;
            }

            // 移除已处理的标记
            foreach (array_keys($processed) as $marker) {
                $fragmentBlocks = Zpte::fragmentRuntimeGet('__fragment_cache_blocks', array());
                unset($fragmentBlocks[$marker]);
                Zpte::fragmentRuntimeSet('__fragment_cache_blocks', $fragmentBlocks);
            }

            // 如果这一轮没有处理任何标记，跳出循环
            if (!$processedAny) {
                break;
            }
        }

        // 清理剩余的未处理标记（如果有）
        if (!empty(Zpte::fragmentRuntimeGet('__fragment_cache_blocks'))) {
            // 记录警告，但不影响执行
            error_log('Fragment cache: Some markers were not processed: ' . implode(', ', array_keys(Zpte::fragmentRuntimeGet('__fragment_cache_blocks', array()))));
        }
        Zpte::fragmentRuntimeUnset('__fragment_cache_blocks');

        return $content;
    }
}

/**
 * 生成片段缓存的运行时 PHP 代码
 *
 * @param array $block 缓存块信息 ['key' => ..., 'time' => ..., 'cacheDir' => ..., 'tplDir' => ...]
 * @param string $parsedContent 已解析的块内容（PHP 代码）
 * @return string 生成的 PHP 代码
 */
if (!function_exists('zpte_generate_fragment_cache_code')) {
    function zpte_generate_fragment_cache_code($block, $parsedContent)
    {
        $cacheKey = $block['key'];
        $cacheTime = $block['time'];
        $cacheIf = isset($block['if']) ? $block['if'] : '';
        $cacheTags = isset($block['tags']) ? $block['tags'] : '';
        $cacheDepends = isset($block['depends']) ? $block['depends'] : '';
        $fragmentCacheDir = $block['cacheDir'];
        $tplDir = $block['tplDir'];

        // C1：属性值会裸拼进产物 PHP（if 恒为表达式；key/time/depends 以 $
        // 开头时按表达式直通）——沙箱/策略下复用核心表达式检查。
        if (class_exists('Zpte')) {
            foreach (array('key' => $cacheKey, 'time' => $cacheTime, 'if' => $cacheIf, 'tags' => $cacheTags, 'depends' => $cacheDepends) as $attrName => $attrRaw) {
                if (strpos($attrRaw, "\n") !== false || strpos($attrRaw, "\r") !== false) {
                    Zpte::halt('fragment-cache 属性非法：' . $attrName . ' 不得包含换行', true);
                }
            }
            if ('' !== trim($cacheIf)) {
                Zpte::checkExpressionAllowed($cacheIf);
            }
            foreach (array($cacheKey, $cacheTime, $cacheDepends) as $attrValue) {
                if ('' !== $attrValue && $attrValue[0] === '$') {
                    Zpte::checkExpressionAllowed($attrValue);
                }
            }
        }

        // 注释内嵌值清洗：key/time/if/tags/depends 会出现在 // 与 /* */ 注释中，
        // 未清洗时 `*/` 可提前闭合块注释注入代码。
        $commentSafe = function ($value) {
            return str_replace(array("\r", "\n", '*/'), array(' ', ' ', '* /'), (string)$value);
        };

        // 生成缓存键表达式（用于运行时计算）
        if (preg_match('/^\$/', $cacheKey)) {
            // 变量：在运行时计算
            $cacheKeyExpr = $cacheKey;
        } else {
            // 字符串字面量：var_export 单引号转义（防双引号插值）
            $cacheKeyExpr = var_export($cacheKey, true);
        }

        // 生成缓存依赖表达式（如果提供了 depends 属性）
        $dependsExpr = '';
        if (!empty($cacheDepends)) {
            if (preg_match('/^\$/', $cacheDepends)) {
                // 变量：在运行时计算
                $dependsExpr = $cacheDepends;
            } else {
                // 字符串字面量：var_export 单引号转义（防双引号插值）
                $dependsExpr = var_export($cacheDepends, true);
            }
        }

        // 生成缓存时间表达式
        if (preg_match('/^\$/', $cacheTime)) {
            // 变量：在运行时计算
            $cacheTimeExpr = $cacheTime;
        } elseif (is_numeric($cacheTime)) {
            // 数字字面量：直接使用
            $cacheTimeExpr = intval($cacheTime);
        } else {
            // 字符串字面量：尝试转换为数字
            $cacheTimeExpr = intval($cacheTime);
        }

        // 生成缓存文件路径表达式（优化：编译时计算固定部分）
        // 优化前：md5($key . $tplDir) - 每次运行时计算
        // 优化后：md5($key . $cacheKeyBase) - 编译时计算 $cacheKeyBase
        // 缓存键基础：模板目录 + 模板文件标识（历史实现只有模板目录，
        // 不同模板共用相同 key 时会互相覆盖内容、跨页面串内容）
        $tplFileId = Zpte::$fragmentTplFile !== null ? Zpte::$fragmentTplFile : "";
        $cacheKeyBase = md5($tplDir . '|' . $tplFileId); // 编译时计算固定部分
        $cacheKeyBaseExpr = '"' . $cacheKeyBase . '"';

        // 如果提供了 depends，将依赖版本号包含在缓存键中
        if (!empty($dependsExpr)) {
            $cacheFileExpr = 'md5(' . $cacheKeyExpr . ' . ' . $cacheKeyBaseExpr . ' . "_" . ' . $dependsExpr . ')';
        } else {
            $cacheFileExpr = 'md5(' . $cacheKeyExpr . ' . ' . $cacheKeyBaseExpr . ')';
        }

        // 片段内容处理：parse() 产物本身就是一段完整合法的 PHP 程序
        //（静态文本被 heredoc 包裹、指令展开为 PHP 代码），直接嵌入
        // ob_start()/ob_get_clean() 之间即可得到完整块渲染结果。
        // 历史实现按"是否含 PHP 代码"分两支：纯静态块二次包装 heredoc，
        // 混合块剥离外层 heredoc 后再用状态机猜框架——块首为指令时剥离正则
        // 会吃掉指令前缀，框架化又丢弃首段，导致 Parse error 或静默空输出。
        $contentCode = $parsedContent;
        // 尾部换行补齐仅对 PHP 代码形态（heredoc/nowdoc/quote）有意义——
        // native 的内容是 HTML+岛，追加的换行会成为字面输出（缓存内容
        // 多一个 \n，渲染字节不一致）
        if ($contentCode !== '' && substr($contentCode, -1) !== "\n" && !zpte_fragment_native_product()) {
            $contentCode .= "\n";
        }
        // native 产物语法形态：内容 = HTML+岛（PHP 岛外序列）——嵌入点
        // 位于下方生成的 PHP 代码串内，闭岛/开岛包裹使内容落回 HTML
        // 上下文（ob_start 捕获语义不变；岛嵌套平衡由生成代码保证）
        if (zpte_fragment_native_product()) {
            $contentCode = ' ?>' . "\n" . $contentCode . '<?php ';
        }

        // 生成标签数组（如果提供了 tags 属性）
        $tagsCode = '';
        if (!empty($cacheTags)) {
            // 解析标签（逗号分隔）
            $tagsArray = array_map('trim', explode(',', $cacheTags));
            $tagsExpr = 'array(' . implode(', ', array_map(function ($tag) {
                    return var_export($tag, true);
                }, $tagsArray)) . ')';
            $tagsCode = "            'tags' => " . $tagsExpr . ",\n";
        }

        // 检查是否使用辅助函数（ZPTE_FRAGMENT_CACHE_USE_HELPER 或旧名 ZTE_ 任一开启）
        $useHelper = (defined('ZPTE_FRAGMENT_CACHE_USE_HELPER') && ZPTE_FRAGMENT_CACHE_USE_HELPER) || (defined('ZTE_FRAGMENT_CACHE_USE_HELPER') && ZTE_FRAGMENT_CACHE_USE_HELPER);

        // 检查是否启用压缩（如果定义了 ZTE_FRAGMENT_CACHE_COMPRESS）
        $enableCompress = (defined('ZPTE_FRAGMENT_CACHE_COMPRESS') && ZPTE_FRAGMENT_CACHE_COMPRESS) || (defined('ZTE_FRAGMENT_CACHE_COMPRESS') && ZTE_FRAGMENT_CACHE_COMPRESS);
        $compressThreshold = (defined('ZPTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD') ? ZPTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD : (defined('ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD') ? ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD : 10240)); // 默认 10KB

        if ($useHelper) {
            // 使用辅助函数（简洁的调用代码）
            // 生成参数数组
            $helperParams = array();
            $helperParams[] = $cacheKeyExpr;
            $helperParams[] = $cacheTimeExpr;
            if (!empty($dependsExpr)) {
                $helperParams[] = $dependsExpr;
            } else {
                $helperParams[] = 'null';
            }
            if (!empty($cacheTags)) {
                $tagsArray = array_map('trim', explode(',', $cacheTags));
                $tagsExpr = 'array(' . implode(', ', array_map(function ($tag) {
                        return var_export($tag, true);
                    }, $tagsArray)) . ')';
                $helperParams[] = $tagsExpr;
            } else {
                $helperParams[] = 'null';
            }

            $helperParamsStr = implode(', ', $helperParams);

            // 生成辅助函数调用代码
            // P0-6：ob_start 配 try/finally——块内容抛异常时 finally 清理
            // 输出缓冲（PHP 5.5+ 支持 finally），异常上抛但缓冲不泄漏
            $generateCacheCode = "        // 使用辅助函数生成缓存\n" .
                "        zpte_fragment_cache(" . $helperParamsStr . ", function() use (\$fragmentCacheDir) {\n" .
                "            ob_start();\n" .
                "            try {\n" .
                $contentCode .
                "            } finally {\n" .
                "                \$fragmentCacheContent = ob_get_clean();\n" .
                "            }\n" .
                "            return \$fragmentCacheContent;\n" .
                "        });\n";
        } else {
            // 生成 PHP 代码（优化：减少代码重复，提取公共逻辑）
            // 公共的缓存生成逻辑（只写一次）
            $compressCode = '';
            if ($enableCompress) {
                $compressCode = "        // 检查是否需要压缩（只压缩大于阈值的内容）\n" .
                    "        \$fragmentCacheCompressed = false;\n" .
                    "        if (strlen(\$fragmentCacheContent) > " . $compressThreshold . ") {\n" .
                    "            \$fragmentCacheContent = gzcompress(\$fragmentCacheContent);\n" .
                    "            \$fragmentCacheCompressed = true;\n" .
                    "        }\n";
            }

            // P0-6：ob_start 配 try/finally——块内容抛异常时 finally 清理
            // 输出缓冲（历史实现无清理，异常后缓冲层级 +1 泄漏）
            $generateCacheCode = "        // 生成缓存内容\n" .
                "        \$fragmentDeferGuard = function_exists('zpte_defer_queue_ids') ? zpte_defer_queue_ids() : null;\n" .
                "        ob_start();\n" .
                "        try {\n" .
                $contentCode .
                "        } finally {\n" .
                "            \$fragmentCacheContent = ob_get_clean();\n" .
                "        }\n" .
                "        if (function_exists('zpte_defer_inline_placeholders')) { \$fragmentCacheContent = zpte_defer_inline_placeholders(\$fragmentCacheContent, 0); }\n" .
                "        if (\$fragmentDeferGuard !== null && function_exists('zpte_defer_cache_guard_check')) { zpte_defer_cache_guard_check(\$fragmentDeferGuard, array(), \$fragmentCacheContent); }\n" .
                $compressCode .
                "        // 确保缓存目录存在\n" .
                "        if (!is_dir(\$fragmentCacheDir)) {\n" .
                "            if (!@mkdir(\$fragmentCacheDir, 0755, true)) {\n" .
                "                // 缓存目录创建失败，记录错误但继续执行\n" .
                "                error_log('Fragment cache: Failed to create cache directory: ' . \$fragmentCacheDir);\n" .
                "            }\n" .
                "            @chmod(\$fragmentCacheDir, 0755);\n" .
                "        }\n" .
                "        // 写入缓存（带错误处理）\n" .
                "        \$fragmentCacheData = array(\n" .
                "            'content' => \$fragmentCacheContent,\n" .
                "            'expire' => \$fragmentCacheExpire,\n" .
                "            'key' => " . $cacheKeyExpr . ",\n" .
                // 编译器世代：引擎升级（bump 世代）后片段缓存自动失效重渲染，
                // 杜绝升级后片段输出仍为旧编译逻辑产物（与编译缓存世代盐同一语义）
                "            'compiler_version' => ZPTE_COMPILER_VERSION,\n";

            if ($enableCompress) {
                $generateCacheCode .= "            'compressed' => \$fragmentCacheCompressed,\n";
            }

            $generateCacheCode .= $tagsCode .
                "        );\n" .
                "        // 存储委托：默认文件原子写（is_link 复核 + tempnam + rename 语义在委托内逐字保留）；\n" .
                "        // 注册外部存储（setFragmentCacheStore）时走注册钩子\n" .
                "        if (zpte_fragment_store_write(\$fragmentCacheFile, serialize(\$fragmentCacheData))) {\n" .
                "            zpte_fragment_memo_set(\$fragmentCacheFile, serialize(\$fragmentCacheData));\n" .
                "        } else {\n" .
                "            // 缓存写入失败，记录错误但继续执行\n" .
                "            error_log('Fragment cache: Failed to write cache: ' . \$fragmentCacheFile);\n" .
                "        }\n";

            if ($enableCompress) {
                $generateCacheCode .= "        // 如果压缩了，需要解压后输出\n" .
                    "        if (\$fragmentCacheCompressed) {\n" .
                    "            echo gzuncompress(\$fragmentCacheContent);\n" .
                    "        } else {\n" .
                    "            echo \$fragmentCacheContent;\n" .
                    "        }\n";
            } else {
                $generateCacheCode .= "        echo \$fragmentCacheContent;\n";
            }
        }

        // 生成调试信息（如果启用了调试模式）
        $debugInfo = '';
        if ((defined('ZPTE_FRAGMENT_CACHE_DEBUG') && ZPTE_FRAGMENT_CACHE_DEBUG) || (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG)) {
            $debugInfo = "/* Fragment Cache Debug: key=" . $commentSafe($cacheKey) .
                ", time=" . $commentSafe($cacheTime) .
                (!empty($cacheIf) ? ", if=" . $commentSafe($cacheIf) : '') .
                (!empty($cacheTags) ? ", tags=" . $commentSafe($cacheTags) : '') .
                (!empty($cacheDepends) ? ", depends=" . $commentSafe($cacheDepends) : '') .
                " */\n";
        }

        // 优化：合并 if/else 分支，进一步减少代码重复
        $phpCode = "\n" . $debugInfo .
            "// {{{ 模板片段缓存：key=" . $commentSafe($cacheKey) . ", time=" . $commentSafe($cacheTime) .
            (!empty($cacheIf) ? ", if=" . $commentSafe($cacheIf) : '') .
            (!empty($cacheTags) ? ", tags=" . $commentSafe($cacheTags) : '') .
            (!empty($cacheDepends) ? ", depends=" . $commentSafe($cacheDepends) : '') .
            "\n" .
            "\$fragmentCacheDir = " . var_export($fragmentCacheDir, true) . ";\n" .
            "\$fragmentCacheFile = \$fragmentCacheDir . " . $cacheFileExpr . " . '.cache';\n" .
            "\$fragmentCacheTime = " . (is_numeric($cacheTimeExpr) ? $cacheTimeExpr : '(' . $cacheTimeExpr . ')') . ";\n" .
            "\$fragmentCacheExpire = time() + \$fragmentCacheTime;\n" .
            "\n";

        // 如果有条件，需要在外层添加条件检查
        if (!empty($cacheIf)) {
            $conditionExpr = preg_match('/^\$/', $cacheIf) ? $cacheIf : $cacheIf;
            $phpCode .= "// 检查缓存条件\n" .
                "\$fragmentCacheCondition = " . $conditionExpr . ";\n" .
                "if (!\$fragmentCacheCondition) {\n" .
                "    // 条件不满足，直接执行内容，不缓存\n";
            // 添加统计（如果启用了调试模式）
            if ((defined('ZPTE_FRAGMENT_CACHE_DEBUG') && ZPTE_FRAGMENT_CACHE_DEBUG) || (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG)) {
                $phpCode .= "    if (function_exists('zpte_fragment_cache_stats')) {\n" .
                    "        zpte_fragment_cache_stats('skip', " . $cacheKeyExpr . ");\n" .
                    "    }\n";
            }
            // P0-6：跳过分支同样 try/finally——条件不满足直接执行内容时
            // 块内异常也不得泄漏输出缓冲
            $phpCode .= "    ob_start();\n" .
                "    try {\n" .
                $contentCode .
                "    } finally {\n" .
                "        \$fragmentCacheContent = ob_get_clean();\n" .
                "    }\n" .
                "    echo \$fragmentCacheContent;\n" .
                "} else {\n" .
                "    // 条件满足，检查缓存\n";
        }

        $phpCode .= "// 检查缓存是否存在且未过期\n" .
            "\$fragmentCacheData = null;\n" .
            "\$fragmentCacheValid = false;\n" .
            "if (zpte_fragment_store_exists(\$fragmentCacheFile)) {\n" .
            // D-04：file_get_contents 加 @——file_exists 与读取之间文件被并发删除时，
            // 告警文本（含缓存绝对路径）不得进入页面；读取失败按缓存 miss 处理
            // B2：进程内 memo 先查（mtime 失效键复核，外部修改自动回源）
            "    \$fragmentCacheRaw = zpte_fragment_memo_get(\$fragmentCacheFile);\n" .
            "    if (\$fragmentCacheRaw === null) {\n" .
            "        \$fragmentCacheRaw = zpte_fragment_store_read(\$fragmentCacheFile);\n" .
            "        zpte_fragment_memo_set(\$fragmentCacheFile, \$fragmentCacheRaw);\n" .
            "    }\n" .
            (PHP_VERSION_ID >= 70000
                ? "    \$fragmentCacheData = \$fragmentCacheRaw === false ? false : @unserialize(\$fragmentCacheRaw, array('allowed_classes' => false));\n"
                : "    \$fragmentCacheData = \$fragmentCacheRaw === false ? false : @unserialize(\$fragmentCacheRaw);\n") .
            "    if (\$fragmentCacheData && is_array(\$fragmentCacheData) && isset(\$fragmentCacheData['expire']) && \$fragmentCacheData['expire'] > time() && isset(\$fragmentCacheData['compiler_version']) && \$fragmentCacheData['compiler_version'] === ZPTE_COMPILER_VERSION) {\n" .
            "        \$fragmentCacheValid = true;\n" .
            "        // 如果内容被压缩，需要解压\n";

        if ($enableCompress) {
            $phpCode .= "        if (isset(\$fragmentCacheData['compressed']) && \$fragmentCacheData['compressed']) {\n" .
                "            \$fragmentCacheData['content'] = @gzuncompress(\$fragmentCacheData['content']);\n" .
                "            if (\$fragmentCacheData['content'] === false) {\n" .
                "                // 解压失败，缓存无效\n" .
                "                \$fragmentCacheValid = false;\n" .
                "            }\n" .
                "        }\n";
        }

        // 添加缓存命中统计（如果启用了调试模式）
        if ((defined('ZPTE_FRAGMENT_CACHE_DEBUG') && ZPTE_FRAGMENT_CACHE_DEBUG) || (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG)) {
            $phpCode .= "        // 统计缓存命中\n" .
                "        if (function_exists('zpte_fragment_cache_stats')) {\n" .
                "            zpte_fragment_cache_stats('hit', " . $cacheKeyExpr . ");\n" .
                "        }\n";
        }

        $phpCode .= "    }\n" .
            "}\n" .
            "\n";

        // 添加缓存未命中统计（如果启用了调试模式）
        if ((defined('ZPTE_FRAGMENT_CACHE_DEBUG') && ZPTE_FRAGMENT_CACHE_DEBUG) || (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG)) {
            $phpCode .= "// 统计缓存未命中\n" .
                "if (!\$fragmentCacheValid && function_exists('zpte_fragment_cache_stats')) {\n" .
                "    zpte_fragment_cache_stats('miss', " . $cacheKeyExpr . ");\n" .
                "}\n";
        }

        $phpCode .= "// 根据缓存有效性决定输出方式（统一处理，减少重复）\n" .
            "if (\$fragmentCacheValid) {\n" .
            "    // 缓存有效，直接输出缓存内容\n" .
            "    // 如果内容被压缩，需要解压\n";

        if ($enableCompress) {
            $phpCode .= "    if (isset(\$fragmentCacheData['compressed']) && \$fragmentCacheData['compressed']) {\n" .
                "        echo gzuncompress(\$fragmentCacheData['content']);\n" .
                "    } else {\n" .
                "        echo \$fragmentCacheData['content'];\n" .
                "    }\n";
        } else {
            $phpCode .= "    echo \$fragmentCacheData['content'];\n";
        }

        $phpCode .= "} else {\n" .
            "    // 缓存无效或不存在，生成并缓存\n" .
            $generateCacheCode .
            "}\n";

        if (!empty($cacheIf)) {
            $phpCode .= "}\n";
        }

        $phpCode .= "// }}}\n";

        return $phpCode;
    }
}

/**
 * 根据标签批量清除缓存
 *
 * @param string|array $tags 标签（字符串或数组）
 * @param string $cacheDir 缓存目录（可选，默认从全局配置获取）
 * @return int 清除的缓存文件数量
 */
if (!function_exists('zpte_clear_cache_by_tag')) {
    function zpte_clear_cache_by_tag($tags, $cacheDir = '')
    {
        // 获取缓存目录
        if (empty($cacheDir)) {
            $siteConf = Zpte::getSiteConf();
            $cacheDir = isset($siteConf['tplCacheBaseDir']) ? $siteConf['tplCacheBaseDir'] : '';
            if (empty($cacheDir)) {
                error_log('Fragment cache: Cache directory not specified');
                return 0;
            }
        }

        $fragmentCacheDir = rtrim($cacheDir, '/') . '/fragments/';
        if (!is_dir($fragmentCacheDir)) {
            return 0;
        }

        // 标准化标签为数组
        if (is_string($tags)) {
            $tags = array_map('trim', explode(',', $tags));
        }

        $clearedCount = 0;
        $files = glob($fragmentCacheDir . '*.cache');

        foreach ($files as $file) {
            // D-04：@ 抑制删除竞态告警（glob 与读取之间文件可能被并发清除）——
            // zpte_fragment_unserialize 对非字符串输入返回 false（按无标签跳过）
            $cacheData = zpte_fragment_unserialize(@file_get_contents($file));
            if ($cacheData && is_array($cacheData) && isset($cacheData['tags']) && is_array($cacheData['tags'])) {
                // 检查是否有匹配的标签
                $hasMatch = false;
                foreach ($tags as $tag) {
                    if (in_array($tag, $cacheData['tags'])) {
                        $hasMatch = true;
                        break;
                    }
                }

                if ($hasMatch) {
                    @unlink($file);
                    $clearedCount++;
                }
            }
        }

        // B2：清缓存后同步失效进程内 memo（mtime 键的第二道防线之外
        // 的严格路径——被清片段的同请求后续渲染立即回源）
        if ($clearedCount > 0 && function_exists('zpte_fragment_memo_flush')) {
            zpte_fragment_memo_flush();
        }

        return $clearedCount;
    }
}

/**
 * 清除所有片段缓存
 *
 * @param string $cacheDir 缓存目录（可选，默认从全局配置获取）
 * @return int 清除的缓存文件数量
 */
if (!function_exists('zpte_clear_all_fragment_cache')) {
    function zpte_clear_all_fragment_cache($cacheDir = '')
    {
        // 获取缓存目录
        if (empty($cacheDir)) {
            $siteConf = Zpte::getSiteConf();
            $cacheDir = isset($siteConf['tplCacheBaseDir']) ? $siteConf['tplCacheBaseDir'] : '';
            if (empty($cacheDir)) {
                error_log('Fragment cache: Cache directory not specified');
                return 0;
            }
        }

        $fragmentCacheDir = rtrim($cacheDir, '/') . '/fragments/';
        if (!is_dir($fragmentCacheDir)) {
            return 0;
        }

        $clearedCount = 0;
        $files = glob($fragmentCacheDir . '*.cache');

        foreach ($files as $file) {
            @unlink($file);
            $clearedCount++;
        }

        // B2：清缓存后同步失效进程内 memo（严格路径，与 by_tag 版一致）
        if ($clearedCount > 0 && function_exists('zpte_fragment_memo_flush')) {
            zpte_fragment_memo_flush();
        }

        return $clearedCount;
    }
}

/**
 * 缓存统计函数（用于调试模式）
 *
 * @param string $type 统计类型：'hit'（命中）、'miss'（未命中）、'skip'（跳过）
 * @param string $key 缓存键
 */
// L3 复核修复（复验）：守卫名与块内容名实相符——块内含
// zpte_fragment_memo_get/set/flush 与 zpte_fragment_cache_stats；原守卫
// 旧名（L2 前 zte_fragment_cache_stats）在外部先定义该名时整块跳过，
// memo 函数未定义致产物运行期致命
if (!function_exists('zpte_fragment_memo_get')) {
    /**
     * 片段缓存进程内 memo 读取（B2 复活版，v1.15.0）
     *
     * 同一请求内多次渲染同一片段时跳过 file_get_contents + unserialize
     * （约 25µs/片段/次，memo 命中路径只剩一次 filemtime stat ~2µs）。
     *
     * 失效模型（双保险）：
     *   - mtime 键：memo 记录读取时的文件 mtime，get 时 stat 复核——外部
     *     修改缓存文件（部署/手改/其他进程写盘）自动失效，与「失效重渲染」
     *     语义兼容；同秒修改窗口内 mtime 不变可能返回旧内容（与引擎
     *     outHTML 同秒边车指纹的处理哲学一致，边缘中的边缘）
     *   - zpte_fragment_memo_flush()：清缓存 API（zpte_clear_cache_by_tag /
     *     zpte_clear_all_fragment_cache）显式批量失效——严格路径
     *
     * miss（false）不 memo 化：miss 后的重渲染会写盘，回源保证一致性。
     * 容量上限 96 条，超限全清——长驻进程内存有界。
     *
     * @param string $file 缓存文件绝对路径
     * @return string|null memo 命中的原文；null = 未命中
     */
    if (!function_exists('zpte_fragment_memo_get')) {
        function zpte_fragment_memo_get($file)
        {
            $fragmentMemo = Zpte::fragmentRuntimeGet('__zpte_fragment_memo', array());
            if (!isset($fragmentMemo[$file])) {
                return null;
            }
            $entry = $fragmentMemo[$file];
            // mtime+size 失效键：文件被外部修改（或删除）时 memo 失效回源。
            // 先针对性清 stat 缓存——PHP 进程内 stat cache 会对已修改/已删除
            // 文件返回陈旧 mtime（引擎 D-07 修复同类竞态的同一教训）。
            // mtime 为秒级——同秒改写是盲区，叠加 size 键覆盖（同长度改写
            // 残余盲区由 flush API 严格路径兜底）
            clearstatcache(true, $file);
            $mtime = @filemtime($file);
            if ($mtime === false || $mtime !== $entry['mtime'] || filesize($file) !== $entry['size']) {
                unset($fragmentMemo[$file]);
                Zpte::fragmentRuntimeSet('__zpte_fragment_memo', $fragmentMemo);
                return null;
            }
            return $entry['raw'];
        }
    }

    if (!function_exists('zpte_fragment_memo_set')) {
        function zpte_fragment_memo_set($file, $raw)
        {
            if ($raw === false) {
                return; // miss 不 memo 化（见上）
            }
            clearstatcache(true, $file); // stat 缓存针对性清除（同 get 侧教训）
            $mtime = @filemtime($file);
            if ($mtime === false) {
                return; // 文件不可见（已被删除）：不 memo
            }
            $fragmentMemo = Zpte::fragmentRuntimeGet('__zpte_fragment_memo', array());
            if (count($fragmentMemo) > 96) {
                $fragmentMemo = array();
            }
            $fragmentMemo[$file] = array('raw' => $raw, 'mtime' => $mtime, 'size' => filesize($file));
            Zpte::fragmentRuntimeSet('__zpte_fragment_memo', $fragmentMemo);
        }
    }

    /**
     * 清空片段缓存进程内 memo（B2 显式生命周期）
     *
     * 引擎的清缓存 API 在删除缓存文件后调用本函数批量失效 memo；
     * 应用侧直接删缓存目录/文件后也可手动调用（mtime 失效键已兜底
     * 大多数场景，本函数保证严格路径零延迟）。
     *
     * @return void
     */
    if (!function_exists('zpte_fragment_memo_flush')) {
        function zpte_fragment_memo_flush()
        {
            Zpte::fragmentRuntimeSet('__zpte_fragment_memo', array());
        }
    }

    function zpte_fragment_cache_stats($type, $key)
    {
        // 调试门禁：ZPTE_FRAGMENT_CACHE_DEBUG 规范名（ZPTE 正名批），
        // ZTE_FRAGMENT_CACHE_DEBUG 保留兼容——任一为 true 即开启
        $debugOn = (defined('ZPTE_FRAGMENT_CACHE_DEBUG') && ZPTE_FRAGMENT_CACHE_DEBUG)
            || (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG);
        if (!$debugOn) {
            return;
        }

        // 初始化/更新统计（存储委托：fragmentRuntimeState 注册表）
        $statsState = Zpte::fragmentRuntimeGet('__zpte_fragment_cache_stats', array(
            'hit' => 0,
            'miss' => 0,
            'skip' => 0,
            'keys' => array()
        ));

        // 更新统计
        if (isset($statsState[$type])) {
            $statsState[$type]++;
        }

        // 记录缓存键
        if (!isset($statsState['keys'][$key])) {
            $statsState['keys'][$key] = array(
                'hit' => 0,
                'miss' => 0,
                'skip' => 0
            );
        }

        if (isset($statsState['keys'][$key][$type])) {
            $statsState['keys'][$key][$type]++;
        }
        Zpte::fragmentRuntimeSet('__zpte_fragment_cache_stats', $statsState);
    }
}

/**
 * 获取缓存统计信息
 *
 * @return array 统计信息数组
 */
if (!function_exists('zpte_get_fragment_cache_stats')) {
    /** 片段缓存统计（规范名，ZPTE 正名批；zte_ 旧名由下方兼容包装承接） */
    function zpte_get_fragment_cache_stats()
    {
        $stats = Zpte::fragmentRuntimeGet('__zpte_fragment_cache_stats', array(
            'hit' => 0,
            'miss' => 0,
            'skip' => 0,
            'keys' => array(),
            'hit_rate' => 0
        ));
        $total = $stats['hit'] + $stats['miss'];
        $hitRate = $total > 0 ? ($stats['hit'] / $total) * 100 : 0;

        return array(
            'hit' => $stats['hit'],
            'miss' => $stats['miss'],
            'skip' => $stats['skip'],
            'keys' => $stats['keys'],
            'hit_rate' => round($hitRate, 2)
        );
    }
}

/**
 * 重置缓存统计信息
 */
if (!function_exists('zpte_reset_fragment_cache_stats')) {
    function zpte_reset_fragment_cache_stats()
    {
        Zpte::fragmentRuntimeUnset('__zpte_fragment_cache_stats');
    }
}

/**
 * 片段缓存辅助函数（如果启用了 ZTE_FRAGMENT_CACHE_USE_HELPER）
 *
 * 使用方式：
 * ```php
 * zpte_fragment_cache('cache_key', 3600, function() {
 *     // 生成缓存内容
 *     return '<div>Content</div>';
 * });
 * ```
 *
 * 或者带依赖和标签：
 * ```php
 * zpte_fragment_cache('cache_key', 3600, $userVersion, array('user', 'profile'), function() {
 *     return '<div>Content</div>';
 * });
 * ```
 *
 * @param string $key 缓存键
 * @param int $time 缓存时间（秒）
 * @param string|null $depends 缓存依赖（可选）
 * @param array|null $tags 缓存标签（可选）
 * @param callable $callback 生成缓存内容的回调函数
 * @return void
 */
if (!function_exists('zpte_fragment_cache')) {
    function zpte_fragment_cache($key, $time, $depends = null, $tags = null, $callback = null)
    {
        // 兼容旧版本调用方式：zpte_fragment_cache($key, $time, $callback)
        if (is_callable($depends)) {
            $callback = $depends;
            $depends = null;
            $tags = null;
        } elseif (is_callable($tags)) {
            $callback = $tags;
            $tags = null;
        }

        if (!is_callable($callback)) {
            error_log('Fragment cache: Invalid callback provided');
            return;
        }

        // 获取缓存目录
        $siteConf = Zpte::getSiteConf();
        $cacheDir = isset($siteConf['tplCacheBaseDir']) ? $siteConf['tplCacheBaseDir'] : '';
        if (empty($cacheDir)) {
            // 直接执行回调，不缓存
            echo call_user_func($callback);
            return;
        }

        $fragmentCacheDir = rtrim($cacheDir, '/') . '/fragments/';

        // 生成缓存键（包含依赖）
        // 注意：这里简化处理，实际应该从编译时获取 cacheKeyBase
        $tplDir = isset($siteConf['tplDir']) ? $siteConf['tplDir'] : '';
        $cacheKeyBase = md5($tplDir);
        if ($depends !== null) {
            $cacheKey = md5($key . $cacheKeyBase . '_' . $depends);
        } else {
            $cacheKey = md5($key . $cacheKeyBase);
        }

        $fragmentCacheFile = $fragmentCacheDir . $cacheKey . '.cache';
        $fragmentCacheExpire = time() + $time;

        // 检查缓存
        if (zpte_fragment_store_exists($fragmentCacheFile)) {
            // D-04：@ 抑制删除竞态告警——读取失败按缓存 miss 处理
            $fragmentCacheData = zpte_fragment_unserialize(zpte_fragment_store_read($fragmentCacheFile));
            if ($fragmentCacheData && is_array($fragmentCacheData) &&
                isset($fragmentCacheData['expire']) &&
                $fragmentCacheData['expire'] > time()) {
                // 缓存有效
                $content = $fragmentCacheData['content'];
                // 如果内容被压缩，需要解压
                if (isset($fragmentCacheData['compressed']) && $fragmentCacheData['compressed']) {
                    $content = @gzuncompress($content);
                    if ($content === false) {
                        // 解压失败，重新生成
                        $content = call_user_func($callback);
                    }
                }
                echo $content;

                // 统计
                if ((defined('ZPTE_FRAGMENT_CACHE_DEBUG') && ZPTE_FRAGMENT_CACHE_DEBUG) || (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG)) {
                    zpte_fragment_cache_stats('hit', $key);
                }
                return;
            }
        }

        // 缓存无效或不存在，生成内容（defer 子项先内联并校验，防片段缓存固化请求级占位）
        $fragmentDeferGuard = function_exists('zpte_defer_queue_ids') ? zpte_defer_queue_ids() : null;
        $fragmentCacheContent = call_user_func($callback);
        if (function_exists('zpte_defer_inline_placeholders')) {
            $fragmentCacheContent = zpte_defer_inline_placeholders($fragmentCacheContent, 0);
        }
        if ($fragmentDeferGuard !== null && function_exists('zpte_defer_cache_guard_check')) {
            zpte_defer_cache_guard_check($fragmentDeferGuard, array(), $fragmentCacheContent);
        }

        // 检查是否需要压缩
        $compressed = false;
        if ((defined('ZPTE_FRAGMENT_CACHE_COMPRESS') && ZPTE_FRAGMENT_CACHE_COMPRESS) || (defined('ZTE_FRAGMENT_CACHE_COMPRESS') && ZTE_FRAGMENT_CACHE_COMPRESS)) {
            $compressThreshold = (defined('ZPTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD') ? ZPTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD : (defined('ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD') ? ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD : 10240));
            if (strlen($fragmentCacheContent) > $compressThreshold) {
                $compressedContent = @gzcompress($fragmentCacheContent);
                if ($compressedContent !== false) {
                    $fragmentCacheContent = $compressedContent;
                    $compressed = true;
                }
            }
        }

        // 确保缓存目录存在（V2-11：0755，不随 umask 放大）
        if (!is_dir($fragmentCacheDir)) {
            @mkdir($fragmentCacheDir, 0755, true);
            @chmod($fragmentCacheDir, 0755);
        }

        // 写入缓存
        $fragmentCacheData = array(
            'content' => $fragmentCacheContent,
            'expire' => $fragmentCacheExpire,
            'key' => $key,
        );

        if ($compressed) {
            $fragmentCacheData['compressed'] = true;
        }

        if ($tags !== null && is_array($tags)) {
            $fragmentCacheData['tags'] = $tags;
        }

        // 存储委托（默认文件原子写语义在委托内逐字保留；外部存储走注册钩子）
        zpte_fragment_store_write($fragmentCacheFile, serialize($fragmentCacheData));

        // 输出内容
        if ($compressed) {
            echo gzuncompress($fragmentCacheContent);
        } else {
            echo $fragmentCacheContent;
        }

        // 统计
        if ((defined('ZPTE_FRAGMENT_CACHE_DEBUG') && ZPTE_FRAGMENT_CACHE_DEBUG) || (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG)) {
            zpte_fragment_cache_stats('miss', $key);
        }
    }
}


/**
 * 兼容包装（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_fragment_cache_stats')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_cache_stats（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_cache_stats($type, $key)
    {
        zpte_fragment_cache_stats($type, $key);
    }
}

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_clear_all_fragment_cache')) {
    /** @deprecated 兼容转发——请用 zpte_clear_all_fragment_cache（ZPTE 正名批旧名，将随退役段移除） */
    function zte_clear_all_fragment_cache($cacheDir = '')
    {
        return zpte_clear_all_fragment_cache($cacheDir);
    }
}

if (!function_exists('zte_clear_cache_by_tag')) {
    /** @deprecated 兼容转发——请用 zpte_clear_cache_by_tag（ZPTE 正名批旧名，将随退役段移除） */
    function zte_clear_cache_by_tag($tags, $cacheDir = '')
    {
        return zpte_clear_cache_by_tag($tags, $cacheDir);
    }
}

if (!function_exists('zte_fragment_cache')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_cache（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_cache($key, $time, $depends = null, $tags = null, $callback = null)
    {
        return zpte_fragment_cache($key, $time, $depends, $tags, $callback);
    }
}

if (!function_exists('zte_fragment_extract_between')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_extract_between（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_extract_between($content, $marker, $from = 0)
    {
        return zpte_fragment_extract_between($content, $marker, $from);
    }
}

if (!function_exists('zte_fragment_literal_spans')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_literal_spans（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_literal_spans($content)
    {
        return zpte_fragment_literal_spans($content);
    }
}

if (!function_exists('zte_fragment_locate_heredocs')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_locate_heredocs（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_locate_heredocs($content)
    {
        return zpte_fragment_locate_heredocs($content);
    }
}

if (!function_exists('zte_fragment_locate_markers')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_locate_markers（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_locate_markers($content, $blocks)
    {
        return zpte_fragment_locate_markers($content, $blocks);
    }
}

if (!function_exists('zte_fragment_memo_flush')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_memo_flush（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_memo_flush()
    {
        return zpte_fragment_memo_flush();
    }
}

if (!function_exists('zte_fragment_memo_get')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_memo_get（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_memo_get($file)
    {
        return zpte_fragment_memo_get($file);
    }
}

if (!function_exists('zte_fragment_memo_set')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_memo_set（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_memo_set($file, $raw)
    {
        return zpte_fragment_memo_set($file, $raw);
    }
}

if (!function_exists('zte_fragment_store_exists')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_store_exists（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_store_exists($file)
    {
        return zpte_fragment_store_exists($file);
    }
}

if (!function_exists('zte_fragment_store_read')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_store_read（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_store_read($file)
    {
        return zpte_fragment_store_read($file);
    }
}

if (!function_exists('zte_fragment_store_write')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_store_write（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_store_write($file, $raw)
    {
        return zpte_fragment_store_write($file, $raw);
    }
}

if (!function_exists('zte_fragment_unserialize')) {
    /** @deprecated 兼容转发——请用 zpte_fragment_unserialize（ZPTE 正名批旧名，将随退役段移除） */
    function zte_fragment_unserialize($raw)
    {
        return zpte_fragment_unserialize($raw);
    }
}

if (!function_exists('zte_generate_fragment_cache_code')) {
    /** @deprecated 兼容转发——请用 zpte_generate_fragment_cache_code（ZPTE 正名批旧名，将随退役段移除） */
    function zte_generate_fragment_cache_code($block, $parsedContent)
    {
        return zpte_generate_fragment_cache_code($block, $parsedContent);
    }
}

if (!function_exists('zte_get_fragment_cache_stats')) {
    /** @deprecated 兼容转发——请用 zpte_get_fragment_cache_stats（ZPTE 正名批旧名，将随退役段移除） */
    function zte_get_fragment_cache_stats()
    {
        return zpte_get_fragment_cache_stats();
    }
}

if (!function_exists('zte_postprocess_fragment_cache')) {
    /** @deprecated 兼容转发——请用 zpte_postprocess_fragment_cache（ZPTE 正名批旧名，将随退役段移除） */
    function zte_postprocess_fragment_cache($content, $tplDir = '', $cacheDir = '')
    {
        return zpte_postprocess_fragment_cache($content, $tplDir, $cacheDir);
    }
}

if (!function_exists('zte_preprocess_fragment_cache')) {
    /** @deprecated 兼容转发——请用 zpte_preprocess_fragment_cache（ZPTE 正名批旧名，将随退役段移除） */
    function zte_preprocess_fragment_cache($content, $tplDir = '', $cacheDir = '', $skipNested = false)
    {
        return zpte_preprocess_fragment_cache($content, $tplDir, $cacheDir, $skipNested);
    }
}

if (!function_exists('zte_reset_fragment_cache_stats')) {
    /** @deprecated 兼容转发——请用 zpte_reset_fragment_cache_stats（ZPTE 正名批旧名，将随退役段移除） */
    function zte_reset_fragment_cache_stats()
    {
        return zpte_reset_fragment_cache_stats();
    }
}

