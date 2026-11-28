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

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

if (!function_exists('zte_fragment_unserialize')) {
    /**
     * 反序列化片段缓存数据（PHP 7+ 禁止对象实例化，防反序列化对象注入）
     *
     * @param string $raw 序列化字符串
     * @return mixed|false
     */
    function zte_fragment_unserialize($raw) {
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
if (!function_exists('zte_preprocess_fragment_cache')) {
    function zte_preprocess_fragment_cache($content, $tplDir = '', $cacheDir = '') {
        // 注意：不再跳过嵌套的缓存块，而是递归处理它们
        // 这样可以支持嵌套缓存
        
        $delimiterLeft = ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT;
        $delimiterRight = ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT;
        $delimiterLeftPattern = preg_quote($delimiterLeft, '/');
        $delimiterRightPattern = preg_quote($delimiterRight, '/');
        
        // 初始化缓存块存储
        if (!isset($GLOBALS['__fragment_cache_blocks'])) {
            $GLOBALS['__fragment_cache_blocks'] = array();
        }
        
        // 缓存目录：$cacheDir . '/fragments/'
        // 如果 $cacheDir 为空，尝试从 $GLOBALS['siteConf'] 获取
        if (empty($cacheDir)) {
            $siteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array();
            $cacheDir = isset($siteConf['tplCacheBaseDir']) ? $siteConf['tplCacheBaseDir'] : '';
        }
        $fragmentCacheDir = rtrim($cacheDir, '/') . '/fragments/';
        
        // {{{ 解析所有缓存块（支持嵌套）
        // 使用栈来正确处理嵌套的缓存块
        static $markerCounter = 0;
        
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
        
        while ($pos < $len) {
            // 查找下一个缓存开始标签
            if (preg_match($cacheStartPattern, $content, $startMatch, PREG_OFFSET_CAPTURE, $pos)) {
                $startPos = $startMatch[0][1];
                $startLen = strlen($startMatch[0][0]);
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
                    
                    // 递归处理块内容（包括内层的缓存块）
                    // 注意：这里会递归调用 zte_preprocess_fragment_cache，处理内层的缓存块
                    // 内层缓存块会被替换为标记，然后外层缓存块的内容会包含这些标记
                    $processedContent = zte_preprocess_fragment_cache($cacheContent, $tplDir, $cacheDir);
                    
                    // 然后解析为 PHP 代码（此时内层缓存块已经被替换为标记）
                    // 注意：需要跳过后处理阶段，避免内层标记被提前替换
                    $originalFlag = isset($GLOBALS['__zte_parsing_fragment_cache']) ? $GLOBALS['__zte_parsing_fragment_cache'] : false;
                    $GLOBALS['__zte_parsing_fragment_cache'] = true;
                    // 临时禁用后处理，避免内层标记被提前替换
                    $originalPostprocessFlag = isset($GLOBALS['__zte_skip_postprocess_fragment_cache']) ? $GLOBALS['__zte_skip_postprocess_fragment_cache'] : false;
                    $GLOBALS['__zte_skip_postprocess_fragment_cache'] = true;
                    $parsedContent = Zandy_Template::parse($processedContent, $tplDir, $cacheDir);
                    $GLOBALS['__zte_skip_postprocess_fragment_cache'] = $originalPostprocessFlag;
                    $GLOBALS['__zte_parsing_fragment_cache'] = $originalFlag;
                    
                    // 提取解析后的内容（去掉外层的 echo <<<HEREDOC 和 HEREDOC;）
                    if (preg_match('/^echo\s+<<<Z_[^_]+_Y\s*\r?\n(.*?)\r?\nZ_[^_]+_Y;?\s*$/s', $parsedContent, $parsedMatches)) {
                        $parsedContent = $parsedMatches[1];
                    }
                    
                    // 生成唯一标记
                    $markerCounter++;
                    $marker = '__FRAGMENT_CACHE_MARKER_' . $markerCounter . '_' . md5($cacheKey . $cacheTime . microtime()) . '__';
                    
                    // 存储块信息和已解析的内容
                    $GLOBALS['__fragment_cache_blocks'][$marker] = array(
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
if (!function_exists('zte_postprocess_fragment_cache')) {
    function zte_postprocess_fragment_cache($content, $tplDir = '', $cacheDir = '') {
        if (!isset($GLOBALS['__fragment_cache_blocks']) || empty($GLOBALS['__fragment_cache_blocks'])) {
            return $content;
        }
        
        // 支持嵌套缓存：需要按顺序处理标记（从内到外）
        // 内层标记在外层标记的 parsedContent 中，所以需要多次遍历，直到所有标记都被处理
        $maxIterations = 10; // 防止无限循环
        $iteration = 0;
        
        while (!empty($GLOBALS['__fragment_cache_blocks']) && $iteration < $maxIterations) {
            $iteration++;
            $processedAny = false;
            $blocksToRemove = array();
            
            // 处理每个缓存块
            foreach ($GLOBALS['__fragment_cache_blocks'] as $marker => $block) {
                // 查找标记（标记可能在 heredoc 内部，也可能在普通代码中）
                if (strpos($content, $marker) !== false) {
                    // 获取已解析的内容（如果存在）
                    $parsedContent = isset($block['parsedContent']) ? $block['parsedContent'] : '';
                    
                    // 如果没有预处理阶段解析的内容，尝试从标记中提取
                    if (empty($parsedContent)) {
                        // 查找标记之间的内容
                        $pattern = '/' . preg_quote($marker, '/') . '\s*\r?\n(.*?)\r?\n\s*' . preg_quote($marker, '/') . '/s';
                        if (preg_match($pattern, $content, $matches)) {
                            $parsedContent = $matches[1];
                        }
                    }
                    
                    // 生成运行时缓存检查代码
                    $cacheCode = zte_generate_fragment_cache_code($block, $parsedContent);
                    
                    // 替换标记为缓存检查代码
                    // 注意：标记可能在 heredoc 内部，我们需要替换整个包含标记的 heredoc
                    // 尝试匹配包含标记的 heredoc
                    // 反向引用 \1 保证起止为同一个 heredoc；temporal 负向断言防止跨越其结束标记，
                    // 同时允许内容包含大写字母 Z 等任意文本（历史实现 [^Z]*? 在文本含 Z 时匹配失败，
                    // 回退为在 heredoc 内部直接替换标记——运行时代码沦为字面文本、缓存完全不工作）
                    // 捕获标记前后的静态文本，拆分为"前置文本 heredoc + 缓存代码 + 后置文本 heredoc"三段，
                    // 避免整段替换吞掉与标记同处一个 heredoc 的静态文本（如页头标题）
                    $pattern = '/(echo\s+<<<(Z_[^_]+_Y)\s*\r?\n)((?:(?!\2;).)*?)' . preg_quote($marker, '/') . '((?:(?!\2;).)*?)(\r?\n\2;)/s';
                    if (preg_match($pattern, $content, $matches)) {
                        // 找到包含标记的 heredoc，拆分替换
                        $preText = $matches[3];
                        $postText = $matches[4];
                        $preId = 'Z_' . md5($preText . microtime() . '_pre') . '_Y';
                        $postId = 'Z_' . md5($postText . microtime() . '_post') . '_Y';
                        $replacement = '';
                        if ('' !== $preText) {
                            $replacement .= "echo <<<" . $preId . "\n" . $preText . "\n" . $preId . ";\n";
                        }
                        $replacement .= $cacheCode;
                        if ('' !== $postText) {
                            $replacement .= "echo <<<" . $postId . "\n" . $postText . "\n" . $postId . ";\n";
                        }
                        $content = str_replace($matches[0], $replacement, $content);
                        $processedAny = true;
                        $blocksToRemove[] = $marker;
                    } elseif (strpos($content, $marker) !== false) {
                        // 如果没找到 heredoc，直接替换标记（标记不在 heredoc 内部）
                        $content = str_replace($marker, $cacheCode, $content);
                        $processedAny = true;
                        $blocksToRemove[] = $marker;
                    }
                }
            }
            
            // 移除已处理的标记
            foreach ($blocksToRemove as $marker) {
                unset($GLOBALS['__fragment_cache_blocks'][$marker]);
            }
            
            // 如果这一轮没有处理任何标记，跳出循环
            if (!$processedAny) {
                break;
            }
        }
        
        // 清理剩余的未处理标记（如果有）
        if (!empty($GLOBALS['__fragment_cache_blocks'])) {
            // 记录警告，但不影响执行
            error_log('Fragment cache: Some markers were not processed: ' . implode(', ', array_keys($GLOBALS['__fragment_cache_blocks'])));
        }
        unset($GLOBALS['__fragment_cache_blocks']);
        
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
if (!function_exists('zte_generate_fragment_cache_code')) {
    function zte_generate_fragment_cache_code($block, $parsedContent) {
        $cacheKey = $block['key'];
        $cacheTime = $block['time'];
        $cacheIf = isset($block['if']) ? $block['if'] : '';
        $cacheTags = isset($block['tags']) ? $block['tags'] : '';
        $cacheDepends = isset($block['depends']) ? $block['depends'] : '';
        $fragmentCacheDir = $block['cacheDir'];
        $tplDir = $block['tplDir'];
        
        // 生成缓存键表达式（用于运行时计算）
        if (preg_match('/^\$/', $cacheKey)) {
            // 变量：在运行时计算
            $cacheKeyExpr = $cacheKey;
        } else {
            // 字符串字面量：直接使用
            $cacheKeyExpr = '"' . addslashes($cacheKey) . '"';
        }
        
        // 生成缓存依赖表达式（如果提供了 depends 属性）
        $dependsExpr = '';
        if (!empty($cacheDepends)) {
            if (preg_match('/^\$/', $cacheDepends)) {
                // 变量：在运行时计算
                $dependsExpr = $cacheDepends;
            } else {
                // 字符串字面量：直接使用
                $dependsExpr = '"' . addslashes($cacheDepends) . '"';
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
        $tplFileId = isset($GLOBALS['__zte_fragment_tpl_file']) ? $GLOBALS['__zte_fragment_tpl_file'] : '';
        $cacheKeyBase = md5($tplDir . '|' . $tplFileId); // 编译时计算固定部分
        $cacheKeyBaseExpr = '"' . $cacheKeyBase . '"';
        
        // 如果提供了 depends，将依赖版本号包含在缓存键中
        if (!empty($dependsExpr)) {
            $cacheFileExpr = 'md5(' . $cacheKeyExpr . ' . ' . $cacheKeyBaseExpr . ' . "_" . ' . $dependsExpr . ')';
        } else {
            $cacheFileExpr = 'md5(' . $cacheKeyExpr . ' . ' . $cacheKeyBaseExpr . ')';
        }
        
        // 片段内容处理（parse() 编译后已剥离外层 heredoc）：
        // - 纯静态块得到纯文本 → 需要包装 heredoc 才能作为 PHP 输出
        // - 混合块（块内含 loop/if 等指令）得到"静态文本 + PHP 代码"混合段 → 本就是合法 PHP 代码，直接嵌入
        // 历史实现一律二次包装 heredoc，混合段会被当作字面文本，编译必然 Parse error（整页 halt）
        $fragmentHasPhpCode = (strpos($parsedContent, 'echo <<<') !== false)
            || preg_match('/Z_[^_]+_Y;/', $parsedContent);
        if ($fragmentHasPhpCode) {
            // 混合段框架化：剥离外层 heredoc 后的主体是"静态文本与 PHP 代码"交替的混合体，
            // 用状态机扫描标记序列，精确补齐首/尾框架：
            // ① 首段为静态文本（首个标记是结束标记，或无标记）→ 补 echo <<<内层ID 开始标记
            // ② 尾段处于 heredoc 内（最后标记是开始标记，或无标记）→ 补 内层ID; 结束标记
            // 历史实现一律二次包装 heredoc，混合段被当作字面文本，编译必然 Parse error
            if (preg_match('/(Z_[a-f0-9]+_Y);/', $parsedContent, $fragIdMatches)) {
                $innerId = $fragIdMatches[1];
                $fragParts = preg_split(
                    '/(echo\\s+<<<' . $innerId . '\\s*\\r?\\n|\\r?\\n' . $innerId . ';)/s',
                    $parsedContent,
                    -1,
                    PREG_SPLIT_DELIM_CAPTURE
                );
                $fragCount = count($fragParts);
                $framed = '';
                // ① 开头框架：首段为静态文本且非空
                $needHeadFrame = ($fragCount === 1)
                    || ($fragCount >= 3 && strpos($fragParts[1], 'echo <<<') !== 0 && $fragParts[0] !== '');
                if ($needHeadFrame) {
                    $framed .= "echo <<<" . $innerId . "\n" . $fragParts[0];
                }
                // 中段：标记与其后文本交替拼接
                for ($fi = 1; $fi < $fragCount; $fi++) {
                    $framed .= $fragParts[$fi];
                }
                // ② 结尾框架：最后一个标记是开始标记（其后文本处于 heredoc 内）或无标记
                $needTailFrame = ($fragCount === 1)
                    || ($fragCount >= 3 && strpos($fragParts[$fragCount - 2], 'echo <<<') === 0);
                if ($needTailFrame) {
                    $framed .= "\n" . $innerId . ";\n";
                }
                $contentCode = $framed;
            } else {
                // 无内层标记（理论不发生）：保守原样嵌入
                $contentCode = $parsedContent;
            }
        } else {
            $heredocId = 'Z_' . md5($parsedContent . microtime()) . '_Y';
            $contentCode = "echo <<<$heredocId\n" . $parsedContent . "\n$heredocId;\n";
        }
        
        // 生成标签数组（如果提供了 tags 属性）
        $tagsCode = '';
        if (!empty($cacheTags)) {
            // 解析标签（逗号分隔）
            $tagsArray = array_map('trim', explode(',', $cacheTags));
            $tagsExpr = 'array(' . implode(', ', array_map(function($tag) {
                return '"' . addslashes($tag) . '"';
            }, $tagsArray)) . ')';
            $tagsCode = "            'tags' => " . $tagsExpr . ",\n";
        }
        
        // 检查是否使用辅助函数（如果定义了 ZTE_FRAGMENT_CACHE_USE_HELPER）
        $useHelper = defined('ZTE_FRAGMENT_CACHE_USE_HELPER') && ZTE_FRAGMENT_CACHE_USE_HELPER;
        
        // 检查是否启用压缩（如果定义了 ZTE_FRAGMENT_CACHE_COMPRESS）
        $enableCompress = defined('ZTE_FRAGMENT_CACHE_COMPRESS') && ZTE_FRAGMENT_CACHE_COMPRESS;
        $compressThreshold = defined('ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD') ? ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD : 10240; // 默认 10KB
        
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
                $tagsExpr = 'array(' . implode(', ', array_map(function($tag) {
                    return '"' . addslashes($tag) . '"';
                }, $tagsArray)) . ')';
                $helperParams[] = $tagsExpr;
            } else {
                $helperParams[] = 'null';
            }
            
            $helperParamsStr = implode(', ', $helperParams);
            
            // 生成辅助函数调用代码
            $generateCacheCode = "        // 使用辅助函数生成缓存\n" .
                               "        zte_fragment_cache(" . $helperParamsStr . ", function() use (\$fragmentCacheDir) {\n" .
                               "            ob_start();\n" .
                               $contentCode .
                               "            return ob_get_clean();\n" .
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
            
            $generateCacheCode = "        // 生成缓存内容\n" .
                               "        ob_start();\n" .
                               $contentCode .
                               "        \$fragmentCacheContent = ob_get_clean();\n" .
                               $compressCode .
                               "        // 确保缓存目录存在\n" .
                               "        if (!is_dir(\$fragmentCacheDir)) {\n" .
                               "            if (!@mkdir(\$fragmentCacheDir, 0755, true)) {\n" .
                               "                // 缓存目录创建失败，记录错误但继续执行\n" .
                               "                error_log('Fragment cache: Failed to create cache directory: ' . \$fragmentCacheDir);\n" .
                               "            }\n" .
                               "        }\n" .
                               "        // 写入缓存（带错误处理）\n" .
                               "        \$fragmentCacheData = array(\n" .
                               "            'content' => \$fragmentCacheContent,\n" .
                               "            'expire' => \$fragmentCacheExpire,\n" .
                               "            'key' => " . $cacheKeyExpr . ",\n" .
                               // 编译器世代：引擎升级（bump 世代）后片段缓存自动失效重渲染，
                               // 杜绝升级后片段输出仍为旧编译逻辑产物（与编译缓存世代盐同一语义）
                               "            'compiler_version' => ZANDY_TEMPLATE_COMPILER_VERSION,\n";
            
            if ($enableCompress) {
                $generateCacheCode .= "            'compressed' => \$fragmentCacheCompressed,\n";
            }
            
            $generateCacheCode .= $tagsCode .
                               "        );\n" .
                               "        // 原子写：临时文件 + rename，避免并发读到半截缓存\n" .
                               "        \$fragmentTmpFile = \$fragmentCacheFile . uniqid('w', true);\n" .
                               "        if (@file_put_contents(\$fragmentTmpFile, serialize(\$fragmentCacheData)) !== false) {\n" .
                               "            @rename(\$fragmentTmpFile, \$fragmentCacheFile);\n" .
                               "        } else {\n" .
                               "            // 缓存写入失败，记录错误但继续执行\n" .
                               "            error_log('Fragment cache: Failed to write cache file: ' . \$fragmentCacheFile);\n" .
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
        if (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG) {
            $debugInfo = "/* Fragment Cache Debug: key=" . $cacheKey . 
                        ", time=" . $cacheTime . 
                        (!empty($cacheIf) ? ", if=" . $cacheIf : '') .
                        (!empty($cacheTags) ? ", tags=" . $cacheTags : '') .
                        (!empty($cacheDepends) ? ", depends=" . $cacheDepends : '') .
                        " */\n";
        }
        
        // 优化：合并 if/else 分支，进一步减少代码重复
        $phpCode = "\n" . $debugInfo .
                  "// {{{ 模板片段缓存：key=" . $cacheKey . ", time=" . $cacheTime . 
                  (!empty($cacheIf) ? ", if=" . $cacheIf : '') .
                  (!empty($cacheTags) ? ", tags=" . $cacheTags : '') .
                  (!empty($cacheDepends) ? ", depends=" . $cacheDepends : '') .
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
            if (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG) {
                $phpCode .= "    if (function_exists('zte_fragment_cache_stats')) {\n" .
                           "        zte_fragment_cache_stats('skip', " . $cacheKeyExpr . ");\n" .
                           "    }\n";
            }
            $phpCode .= "    ob_start();\n" .
                       $contentCode .
                       "    echo ob_get_clean();\n" .
                       "} else {\n" .
                       "    // 条件满足，检查缓存\n";
        }
        
        $phpCode .= "// 检查缓存是否存在且未过期\n" .
                  "\$fragmentCacheData = null;\n" .
                  "\$fragmentCacheValid = false;\n" .
                  "if (file_exists(\$fragmentCacheFile)) {\n" .
                  "    \$fragmentCacheRaw = file_get_contents(\$fragmentCacheFile);\n" .
                  (PHP_VERSION_ID >= 70000
                      ? "    \$fragmentCacheData = @unserialize(\$fragmentCacheRaw, array('allowed_classes' => false));\n"
                      : "    \$fragmentCacheData = @unserialize(\$fragmentCacheRaw);\n") .
                  "    if (\$fragmentCacheData && is_array(\$fragmentCacheData) && isset(\$fragmentCacheData['expire']) && \$fragmentCacheData['expire'] > time() && isset(\$fragmentCacheData['compiler_version']) && \$fragmentCacheData['compiler_version'] === ZANDY_TEMPLATE_COMPILER_VERSION) {\n" .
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
        if (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG) {
            $phpCode .= "        // 统计缓存命中\n" .
                       "        if (function_exists('zte_fragment_cache_stats')) {\n" .
                       "            zte_fragment_cache_stats('hit', " . $cacheKeyExpr . ");\n" .
                       "        }\n";
        }
        
        $phpCode .= "    }\n" .
                  "}\n" .
                  "\n";
        
        // 添加缓存未命中统计（如果启用了调试模式）
        if (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG) {
            $phpCode .= "// 统计缓存未命中\n" .
                       "if (!\$fragmentCacheValid && function_exists('zte_fragment_cache_stats')) {\n" .
                       "    zte_fragment_cache_stats('miss', " . $cacheKeyExpr . ");\n" .
                       "}\n";
        }
        
        $phpCode .=                   "// 根据缓存有效性决定输出方式（统一处理，减少重复）\n" .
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
if (!function_exists('zte_clear_cache_by_tag')) {
    function zte_clear_cache_by_tag($tags, $cacheDir = '') {
        // 获取缓存目录
        if (empty($cacheDir)) {
            $siteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array();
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
            $cacheData = zte_fragment_unserialize(file_get_contents($file));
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
        
        return $clearedCount;
    }
}

/**
 * 清除所有片段缓存
 * 
 * @param string $cacheDir 缓存目录（可选，默认从全局配置获取）
 * @return int 清除的缓存文件数量
 */
if (!function_exists('zte_clear_all_fragment_cache')) {
    function zte_clear_all_fragment_cache($cacheDir = '') {
        // 获取缓存目录
        if (empty($cacheDir)) {
            $siteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array();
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
        
        return $clearedCount;
    }
}

/**
 * 缓存统计函数（用于调试模式）
 * 
 * @param string $type 统计类型：'hit'（命中）、'miss'（未命中）、'skip'（跳过）
 * @param string $key 缓存键
 */
if (!function_exists('zte_fragment_cache_stats')) {
    function zte_fragment_cache_stats($type, $key) {
        if (!defined('ZTE_FRAGMENT_CACHE_DEBUG') || !ZTE_FRAGMENT_CACHE_DEBUG) {
            return;
        }
        
        // 初始化统计数组
        if (!isset($GLOBALS['__zte_fragment_cache_stats'])) {
            $GLOBALS['__zte_fragment_cache_stats'] = array(
                'hit' => 0,
                'miss' => 0,
                'skip' => 0,
                'keys' => array()
            );
        }
        
        // 更新统计
        if (isset($GLOBALS['__zte_fragment_cache_stats'][$type])) {
            $GLOBALS['__zte_fragment_cache_stats'][$type]++;
        }
        
        // 记录缓存键
        if (!isset($GLOBALS['__zte_fragment_cache_stats']['keys'][$key])) {
            $GLOBALS['__zte_fragment_cache_stats']['keys'][$key] = array(
                'hit' => 0,
                'miss' => 0,
                'skip' => 0
            );
        }
        
        if (isset($GLOBALS['__zte_fragment_cache_stats']['keys'][$key][$type])) {
            $GLOBALS['__zte_fragment_cache_stats']['keys'][$key][$type]++;
        }
    }
}

/**
 * 获取缓存统计信息
 * 
 * @return array 统计信息数组
 */
if (!function_exists('zte_get_fragment_cache_stats')) {
    function zte_get_fragment_cache_stats() {
        if (!isset($GLOBALS['__zte_fragment_cache_stats'])) {
            return array(
                'hit' => 0,
                'miss' => 0,
                'skip' => 0,
                'keys' => array(),
                'hit_rate' => 0
            );
        }
        
        $stats = $GLOBALS['__zte_fragment_cache_stats'];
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
if (!function_exists('zte_reset_fragment_cache_stats')) {
    function zte_reset_fragment_cache_stats() {
        unset($GLOBALS['__zte_fragment_cache_stats']);
    }
}

/**
 * 片段缓存辅助函数（如果启用了 ZTE_FRAGMENT_CACHE_USE_HELPER）
 * 
 * 使用方式：
 * ```php
 * zte_fragment_cache('cache_key', 3600, function() {
 *     // 生成缓存内容
 *     return '<div>Content</div>';
 * });
 * ```
 * 
 * 或者带依赖和标签：
 * ```php
 * zte_fragment_cache('cache_key', 3600, $userVersion, array('user', 'profile'), function() {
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
if (!function_exists('zte_fragment_cache')) {
    function zte_fragment_cache($key, $time, $depends = null, $tags = null, $callback = null) {
        // 兼容旧版本调用方式：zte_fragment_cache($key, $time, $callback)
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
        $siteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array();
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
        if (file_exists($fragmentCacheFile)) {
            $fragmentCacheData = zte_fragment_unserialize(file_get_contents($fragmentCacheFile));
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
                if (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG) {
                    zte_fragment_cache_stats('hit', $key);
                }
                return;
            }
        }
        
        // 缓存无效或不存在，生成内容
        $fragmentCacheContent = call_user_func($callback);
        
        // 检查是否需要压缩
        $compressed = false;
        if (defined('ZTE_FRAGMENT_CACHE_COMPRESS') && ZTE_FRAGMENT_CACHE_COMPRESS) {
            $compressThreshold = defined('ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD') ? ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD : 10240;
            if (strlen($fragmentCacheContent) > $compressThreshold) {
                $compressedContent = @gzcompress($fragmentCacheContent);
                if ($compressedContent !== false) {
                    $fragmentCacheContent = $compressedContent;
                    $compressed = true;
                }
            }
        }
        
        // 确保缓存目录存在
        if (!is_dir($fragmentCacheDir)) {
            @mkdir($fragmentCacheDir, 0755, true);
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
        
        // 原子写：临时文件 + rename，避免并发读到半截缓存
        $fragmentTmpFile = $fragmentCacheFile . uniqid('w', true);
        if (@file_put_contents($fragmentTmpFile, serialize($fragmentCacheData)) !== false) {
            @rename($fragmentTmpFile, $fragmentCacheFile);
        }
        
        // 输出内容
        if ($compressed) {
            echo gzuncompress($fragmentCacheContent);
        } else {
            echo $fragmentCacheContent;
        }
        
        // 统计
        if (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG) {
            zte_fragment_cache_stats('miss', $key);
        }
    }
}
