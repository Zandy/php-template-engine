<?php
/**
 * 模板继承插件
 *
 * 实现模板继承功能，支持 extends、block、parent、append、prepend 等指令。
 *
 * 核心功能：
 * - extends 指令：<!--{extends parent.htm}-->（字面量路径；动态表达式编译期明确拒绝）
 * - block 指令：<!--{block name="content"}-->...<!--{/block}-->
 * - parent 调用：<!--{parent}-->
 * - append 追加：<!--{block name="content" append}-->...<!--{/block}-->
 * - prepend 前置：<!--{block name="content" prepend}-->...<!--{/block}-->
 *
 * 语法示例：
 *
 * 父模板 base.htm：
 * ```html
 * <!DOCTYPE html>
 * <html>
 * <head>
 *     <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
 * </head>
 * <body>
 *     <main><!--{block name="content"}-->默认内容<!--{/block}--></main>
 * </body>
 * </html>
 * ```
 *
 * 子模板 page.htm：
 * ```html
 * <!--{extends base.htm}-->
 *
 * <!--{block name="title"}-->页面标题<!--{/block}-->
 *
 * <!--{block name="content"}-->
 *     <p>页面内容</p>
 *     <!--{parent}-->  <!-- 调用父模板的块内容 -->
 * <!--{/block}-->
 * ```
 *
 * 使用方式：
 *   require_once 'plugins/template-inheritance.php';
 *
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zpte')) {
    require_once __DIR__ . '/../Template.php';
}

/**
 * 顶层引号感知扫描指令参数中的 name="..." / name='...' 属性
 * （单一实现：component/embed 与静态依赖提取共用；字符串值内的 name= 不劫持）
 *
 * @param string $params 指令参数
 * @return string name 属性值（无则空串）
 */
if (!function_exists('zpte_scan_directive_name_attr')) {
    function zpte_scan_directive_name_attr($params)
    {
        $len = strlen($params);
        $quote = null;
        $i = 0;
        while ($i < $len) {
            $ch = $params[$i];
            if ($quote !== null) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $i += 2;
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                $i++;
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $i++;
                continue;
            }
            if (($ch === 'n' || $ch === 'N') && ($i === 0 || !preg_match('/[A-Za-z0-9_\-]/', $params[$i - 1]))) {
                if (preg_match('/\Gname\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $params, $m, 0, $i)) {
                    return isset($m[2]) && $m[2] !== '' ? $m[2] : (isset($m[3]) ? $m[3] : '');
                }
            }
            $i++;
        }
        return '';
    }
}

/**
 * 从模板源码提取静态字面量模板依赖（extends / embed / component / template）
 *
 * 屏蔽 literal 块与模板注释（<!--{* ... *}-->）；普通 HTML 文本不屏蔽（与编译器
 * 对非 literal 区域指令照常解析的语义一致）；含 $ 的动态路径表达式不产静态依赖。
 * 按首次出现保序去重，供依赖链联合指纹消费。
 *
 * @param string $source 模板源码
 * @return array array(array('type' => string, 'name' => string), ...)
 */
if (!function_exists('zpte_extract_static_template_deps')) {
    function zpte_extract_static_template_deps($source)
    {
        if (!is_string($source) || $source === '') {
            return array();
        }
        $guards = array();
        $protected = Zpte::protectLiteralBlocks($source, $guards);
        $left = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
        $right = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');
        // 模板注释透明剥离（与词法层阶段 3 语义一致）
        $protected = preg_replace('/' . $left . '\*.*?\*' . $right . '/s', '', $protected);

        $deps = array();
        $seen = array();
        if (!preg_match_all('/' . $left . '([A-Za-z_][A-Za-z0-9_\-]*)(?:\s+(.*?))?' . $right . '/s', $protected, $ms, PREG_SET_ORDER)) {
            return array();
        }
        foreach ($ms as $m) {
            $op = strtolower($m[1]);
            $params = isset($m[2]) ? trim($m[2]) : '';
            $name = '';
            if ($op === 'embed' || $op === 'component') {
                $name = zpte_scan_directive_name_attr($params);
            } elseif ($op === 'extends' || $op === 'template') {
                if ($params === '' || strpos($params, '$') !== false
                    || (strpos($params, '?') !== false && strpos($params, ':') !== false)
                ) {
                    continue; // 动态/条件表达式不产静态依赖（与编译期判定同口径）
                }
                if ($params[0] === '"' || $params[0] === "'") {
                    if (!preg_match('/^(["\'])(.*?)\1/s', $params, $qm)) {
                        continue; // 未闭合引号（病态模板，编译期自会报错）
                    }
                    $name = $qm[2];
                } else {
                    // 无引号形态：取首个空白前 token（template sub.htm with=[...]）
                    $parts = preg_split('/\s+/', $params, 2);
                    $name = $parts[0];
                }
            } else {
                continue;
            }
            if ($name === '') {
                continue;
            }
            $dedupKey = $op . "\0" . $name;
            if (isset($seen[$dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;
            $deps[] = array('type' => $op, 'name' => $name);
        }
        return $deps;
    }
}

/**
 * 解析 block（辅助函数，正确处理嵌套 block）
 *
 * @param string $content 模板内容
 * @param string $delimiterLeft 左分隔符
 * @param string $delimiterRight 右分隔符
 * @return array block 数组
 */
if (!function_exists('zpte_parse_blocks')) {
    function zpte_parse_blocks($content, $delimiterLeft, $delimiterRight)
    {
        $blocks = array();
        $anyStartPattern = "/" . $delimiterLeft . "block\\s+name=[\"']([^\"']+)[\"'](?:\\s+(append|prepend))?" . $delimiterRight . "/is";
        $anyEndPattern = "/" . $delimiterLeft . "\\/block" . $delimiterRight . "/is";

        $offset = 0;
        while (preg_match($anyStartPattern, $content, $startMatch, PREG_OFFSET_CAPTURE, $offset)) {
            $blockName = $startMatch[1][0];
            $blockMode = isset($startMatch[2]) && $startMatch[2][0] ? $startMatch[2][0] : 'replace';
            $startPos = $startMatch[0][1];
            $startLen = strlen($startMatch[0][0]);
            $contentAfter = substr($content, $startPos + $startLen);

            // 找到对应的结束标签（处理嵌套 block）
            $depth = 1;
            $pos = 0;
            $endPos = false;

            while ($depth > 0 && $pos < strlen($contentAfter)) {
                $nextStart = preg_match($anyStartPattern, $contentAfter, $nestedStart, PREG_OFFSET_CAPTURE, $pos);
                $nestedEnd = array();
                $nextEnd = preg_match($anyEndPattern, $contentAfter, $nestedEnd, PREG_OFFSET_CAPTURE, $pos);

                if ($nextStart && $nextEnd) {
                    if ($nestedStart[0][1] < $nestedEnd[0][1]) {
                        $depth++;
                        $pos = $nestedStart[0][1] + strlen($nestedStart[0][0]);
                    } else {
                        $depth--;
                        if ($depth === 0) {
                            $endPos = $nestedEnd[0][1] + strlen($nestedEnd[0][0]);
                            break;
                        }
                        $pos = $nestedEnd[0][1] + strlen($nestedEnd[0][0]);
                    }
                } elseif ($nextStart) {
                    $depth++;
                    $pos = $nestedStart[0][1] + strlen($nestedStart[0][0]);
                } elseif ($nextEnd) {
                    $depth--;
                    if ($depth === 0) {
                        $endPos = $nestedEnd[0][1] + strlen($nestedEnd[0][0]);
                        break;
                    }
                    $pos = $nestedEnd[0][1] + strlen($nestedEnd[0][0]);
                } else {
                    break;
                }
            }

            if ($endPos !== false) {
                // 找到结束标签的位置，block 内容是从开始标签后到结束标签前
                $blockContent = substr($contentAfter, 0, $endPos - strlen($nestedEnd[0][0]));
                $blocks[] = array(
                    'name' => $blockName,
                    'mode' => $blockMode,
                    'content' => $blockContent,
                    'start' => $startPos,
                    'end' => $startPos + $startLen + $endPos,
                );
                $offset = $startPos + $startLen + $endPos;
            } else {
                $offset = $startPos + $startLen;
            }
        }

        return $blocks;
    }
}

/**
 * 替换 block 内容（辅助函数）
 *
 * @param string $content 模板内容
 * @param string $blockName block 名称
 * @param string $replacement 替换内容
 * @param string $delimiterLeft 左分隔符
 * @param string $delimiterRight 右分隔符
 * @return string 处理后的内容
 */
if (!function_exists('zpte_replace_block')) {
    function zpte_replace_block($content, $blockName, $replacement, $delimiterLeft, $delimiterRight)
    {
        // 匹配特定名称的 block 开始标签
        $targetStartPattern = "/" . $delimiterLeft . "block\\s+name=[\"']" . preg_quote($blockName, '/') . "[\"'](?:\\s+(append|prepend))?" . $delimiterRight . "/is";
        // 匹配任何 block 的开始标签（用于计算嵌套深度）
        $anyStartPattern = "/" . $delimiterLeft . "block\\s+name=[\"']([^\"']+)[\"'](?:\\s+(append|prepend))?" . $delimiterRight . "/is";
        // 匹配任何 block 的结束标签
        $anyEndPattern = "/" . $delimiterLeft . "\\/block" . $delimiterRight . "/is";

        $offset = 0;
        while (preg_match($targetStartPattern, $content, $startMatch, PREG_OFFSET_CAPTURE, $offset)) {
            $startPos = $startMatch[0][1];
            $startLen = strlen($startMatch[0][0]);
            $contentAfter = substr($content, $startPos + $startLen);

            // 找到对应的结束标签（处理嵌套 block）
            // 需要计算深度：遇到同名 block 开始标签时深度+1，遇到结束标签时深度-1
            $depth = 1;
            $pos = 0;
            $endPos = false;

            while ($depth > 0 && $pos < strlen($contentAfter)) {
                // 查找下一个 block 开始或结束标签
                $nextTargetStart = preg_match($targetStartPattern, $contentAfter, $nestedTargetStart, PREG_OFFSET_CAPTURE, $pos);
                $nextAnyStart = preg_match($anyStartPattern, $contentAfter, $nestedAnyStart, PREG_OFFSET_CAPTURE, $pos);
                $nextEnd = preg_match($anyEndPattern, $contentAfter, $nestedEnd, PREG_OFFSET_CAPTURE, $pos);

                // 确定下一个匹配的位置
                $nextPositions = array();
                if ($nextTargetStart) {
                    $nextPositions[] = array('type' => 'target_start', 'pos' => $nestedTargetStart[0][1], 'len' => strlen($nestedTargetStart[0][0]));
                }
                if ($nextAnyStart && (!$nextTargetStart || $nestedAnyStart[0][1] !== $nestedTargetStart[0][1])) {
                    $nextPositions[] = array('type' => 'any_start', 'pos' => $nestedAnyStart[0][1], 'len' => strlen($nestedAnyStart[0][0]), 'name' => $nestedAnyStart[1][0]);
                }
                if ($nextEnd) {
                    $nextPositions[] = array('type' => 'end', 'pos' => $nestedEnd[0][1], 'len' => strlen($nestedEnd[0][0]));
                }

                if (empty($nextPositions)) {
                    // 没有找到，跳出循环
                    break;
                }

                // 找到最近的匹配
                usort($nextPositions, function ($a, $b) {
                    return $a['pos'] - $b['pos'];
                });
                $next = $nextPositions[0];

                if ($next['type'] === 'target_start') {
                    // 遇到同名 block 开始标签，深度+1
                    $depth++;
                    $pos = $next['pos'] + $next['len'];
                } elseif ($next['type'] === 'any_start') {
                    // 遇到其他 block 开始标签，需要跳过整个 block
                    // 找到这个 block 的结束标签
                    $otherBlockStart = $next['pos'];
                    $otherBlockName = $next['name'];
                    $otherBlockStartLen = $next['len'];
                    $otherBlockContent = substr($contentAfter, $otherBlockStart + $otherBlockStartLen);

                    // 查找这个 block 的结束标签（需要处理嵌套）
                    $otherBlockDepth = 1;
                    $otherBlockPos = 0;
                    $otherBlockEndPos = false;

                    $otherBlockStartPattern = "/" . $delimiterLeft . "block\\s+name=[\"']" . preg_quote($otherBlockName, '/') . "[\"'](?:\\s+(append|prepend))?" . $delimiterRight . "/is";

                    while ($otherBlockDepth > 0 && $otherBlockPos < strlen($otherBlockContent)) {
                        $otherNextStart = preg_match($otherBlockStartPattern, $otherBlockContent, $otherNestedStart, PREG_OFFSET_CAPTURE, $otherBlockPos);
                        $otherNextEnd = preg_match($anyEndPattern, $otherBlockContent, $otherNestedEnd, PREG_OFFSET_CAPTURE, $otherBlockPos);

                        if ($otherNextStart && $otherNextEnd) {
                            if ($otherNestedStart[0][1] < $otherNestedEnd[0][1]) {
                                $otherBlockDepth++;
                                $otherBlockPos = $otherNestedStart[0][1] + strlen($otherNestedStart[0][0]);
                            } else {
                                $otherBlockDepth--;
                                if ($otherBlockDepth === 0) {
                                    $otherBlockEndPos = $otherNestedEnd[0][1] + strlen($otherNestedEnd[0][0]);
                                    break;
                                }
                                $otherBlockPos = $otherNestedEnd[0][1] + strlen($otherNestedEnd[0][0]);
                            }
                        } elseif ($otherNextStart) {
                            $otherBlockDepth++;
                            $otherBlockPos = $otherNestedStart[0][1] + strlen($otherNestedStart[0][0]);
                        } elseif ($otherNextEnd) {
                            $otherBlockDepth--;
                            if ($otherBlockDepth === 0) {
                                $otherBlockEndPos = $otherNestedEnd[0][1] + strlen($otherNestedEnd[0][0]);
                                break;
                            }
                            $otherBlockPos = $otherNestedEnd[0][1] + strlen($otherNestedEnd[0][0]);
                        } else {
                            break;
                        }
                    }

                    if ($otherBlockEndPos !== false) {
                        // 跳过整个其他 block
                        $pos = $otherBlockStart + $otherBlockStartLen + $otherBlockEndPos;
                    } else {
                        // 没有找到结束标签，只跳过开始标签
                        $pos = $next['pos'] + $next['len'];
                    }
                } elseif ($next['type'] === 'end') {
                    // 遇到结束标签，深度-1
                    $depth--;
                    if ($depth === 0) {
                        $endPos = $next['pos'] + $next['len'];
                        break;
                    }
                    $pos = $next['pos'] + $next['len'];
                }
            }

            if ($endPos !== false) {
                // 替换这个 block
                $content = substr($content, 0, $startPos) . $replacement . substr($contentAfter, $endPos);
                $offset = $startPos + strlen($replacement);
            } else {
                // 没有找到结束标签，跳过这个匹配
                $offset = $startPos + $startLen;
            }
        }

        return $content;
    }
}

/**
 * 收集整条模板继承链（从最顶层父模板到 leaf）
 *
 * 历史实现每层递归都立即把父模板的 block 替换掉再返回，返回给上层的父内容
 * 已经没有 block 标记，上层（尤其 leaf）无法再覆盖，导致三级及以上继承中
 * leaf 的 block 覆盖丢失。这里改为先收集完整继承链，最后由调用方自底向上合并。
 *
 * @param string $template 模板内容
 * @param string $tplDir 模板目录
 * @param string $cacheDir 缓存目录
 * @param array $visited 已访问的模板（用于检测循环继承）
 * @param string $delimiterLeft 左分隔符（已 preg_quote）
 * @param string $delimiterRight 右分隔符（已 preg_quote）
 * @param array $chain 输出：继承链，chain[0] 为最顶层父模板，末元素为 leaf
 * @param array &$inheritGuards literal 保护区（跨递归累积，最终由调用方还原——C2，v1.15.0）
 * @return void
 */
if (!function_exists('zpte_collect_inheritance_chain')) {
function zpte_collect_inheritance_chain($template, $tplDir, $cacheDir, &$visited, $delimiterLeft, $delimiterRight, &$chain, &$inheritGuards)
{
    // F-01：tplDir 统一规范化（补尾部分隔符）——与核心 parse() 同一约定，
    // 无尾斜杠时父模板路径曾拼成 "<dir>parent.htm" 报文件不存在
    $tplDir = Zpte::normalizeTplDir($tplDir);
    // C2：literal 保护区——extends/block 预处理不得穿透 literal 词法语义。
    // literal 内的字面 <!--{block ...}--> 不是可覆盖 block、字面 <!--{extends}-->
    // 不是继承指令（与 macros/fragment-cache/插件三路径同一保护形态）。
    // guards 跨递归累积（每层模板各保护一次），由 zpte_parse_inheritance 统一还原。
    $template = Zpte::protectLiteralBlocks($template, $inheritGuards);
    // 检测 extends 指令（必须在模板第一行，忽略空白和注释）
    // F-02：线性扫描判定（核心共享实现）——嵌套量词正则在 16+ 个 HTML
    // 注释时回溯爆炸，合法模板被误判"extends 不在第一行"
    $leadingExtends = Zpte::matchLeadingExtends($template);
    if ($leadingExtends === null) {
        // 没有 extends 指令：继承链的顶层，内容中的 block 标记保持原样
        $chain[] = array(
            'content' => $template,
            'blocks' => zpte_parse_blocks($template, $delimiterLeft, $delimiterRight),
        );
        return;
    }

    // 解析父模板路径（支持表达式，如 $condition ? 'parent1.htm' : 'parent2.htm'）
    $parentPathExpr = trim($leadingExtends['expr']);

    // 移除 extends 指令（含其前的空白与注释，与旧正则替换语义一致）
    $template = substr($template, $leadingExtends['end']);

    // 解析父模板路径
    // 如果是表达式（包含 ? : 或变量），需要在运行时计算
    $isExpression = (strpos($parentPathExpr, '$') !== false ||
        (strpos($parentPathExpr, '?') !== false && strpos($parentPathExpr, ':') !== false));

    $parentPath = '';
    if ($isExpression) {
        // 条件继承表达式：显式拒绝（显式失败优于静默错误——历史实现静默取第一个字面量，
        // 条件永远不生效，用户以为运行时会选择，实际输出与预期不符且无任何告警）。
        // 替代方案：使用字面量路径的多模板方案，或在控制器层选择模板后传入
        $quoted = preg_match_all('/[\'"]([^\'"]+)[\'"]/', $parentPathExpr, $qm);
        Zpte::halt('不支持运行时条件继承: <!--{extends ' . htmlspecialchars($parentPathExpr, ENT_QUOTES, 'UTF-8') . '}-->——'
            . '编译期无法计算条件，历史实现会静默使用第一个路径 (' . ($quoted ? htmlspecialchars($qm[1][0], ENT_QUOTES, 'UTF-8') : '(未知)') . ')。'
            . '请改用字面量路径，或在控制器层完成模板选择。', true);
    } else {
        // 字符串字面量
        if (preg_match('/^[\'"](.+?)[\'"]$/', $parentPathExpr, $m)) {
            $parentPath = $m[1];
        } else {
            // 没有引号，直接使用
            $parentPath = $parentPathExpr;
        }
    }

    // 检测循环继承（使用路径作为键）
    $parentKey = md5($tplDir . $parentPath);
    if (isset($visited[$parentKey])) {
        $cycle = implode(' -> ', array_keys($visited)) . ' -> ' . $parentPath;
        Zpte::halt("模板继承错误：检测到循环继承 - $cycle", true);
    }
    $visited[$parentKey] = true;

    // 加载父模板
    if ($isExpression) {
        // 条件继承：需要在运行时根据表达式选择父模板
        // 这里我们需要生成特殊的代码来处理
        // 为了简化实现，我们先尝试计算表达式（如果变量已定义）
        // 如果无法计算，则抛出错误提示用户使用字符串字面量
        $parentFile = null;
        // 尝试提取所有可能的路径
        if (preg_match_all('/[\'"]([^\'"]+)[\'"]/', $parentPathExpr, $pathMatches)) {
            // 有多个可能的路径，尝试第一个
            $tryPath = $pathMatches[1][0];
            $tryFile = $tplDir . $tryPath;
            if (file_exists($tryFile)) {
                $parentFile = $tryFile;
                $parentPath = $tryPath;
            }
        }

        if (!$parentFile) {
            Zpte::halt("模板继承错误：条件继承需要在运行时计算，但当前无法确定父模板路径。请确保表达式中的变量已定义，或使用字符串字面量。表达式: $parentPathExpr", true);
        }
    } else {
        $parentFile = $tplDir . $parentPath;
        if (!file_exists($parentFile)) {
            Zpte::halt("模板继承错误：父模板文件不存在 - $parentFile", true);
        }
        // 路径边界校验：父模板必须位于模板目录之内（../ 可读取目录外任意文件）
        if (!Zpte::isTemplatePathInTplDir($parentFile, $tplDir)) {
            Zpte::halt('模板继承错误：父模板路径越界（模板目录之外）- ' . $parentFile, true);
        }
    }

    $parentContent = file_get_contents($parentFile);
    // M12：父模板同样容忍 UTF-8 BOM（否则父模板的 extends 首行判定失效）
    if (strncmp($parentContent, "\xEF\xBB\xBF", 3) === 0) {
        $parentContent = substr($parentContent, 3);
    }
    // 展示上下文：父模板内容先过栅栏 literal 化——继承合并阶段对父内
    // 指令标签的扫描（块提取/布局切分）不得把栅栏内示例当真指令处理
    //（未保护时"栅栏内含指令"形态的父布局切分会咬掉栅栏前缀）
    $parentContent = Zpte::displayFenceLiteralize($parentContent);

    // 先递归收集父模板一侧的继承链，再把自己追加到链尾（顶层父模板在前）
    zpte_collect_inheritance_chain($parentContent, $tplDir, $cacheDir, $visited, $delimiterLeft, $delimiterRight, $chain, $inheritGuards);
    $chain[] = array(
        'content' => $template,
        'blocks' => zpte_parse_blocks($template, $delimiterLeft, $delimiterRight),
    );
}
}

/**
 * 解析模板继承关系
 *
 * 先收集整条继承链，再从最顶层父模板向 leaf 逐层合并 block 定义，
 * 最后一次性替换顶层父模板中的 block 标记。这样 leaf 的覆盖始终参与最终合并，
 * 且 {parent} 在每个层级都能取到上一层累计的父内容（多级链不丢失）。
 *
 * @param string $template 模板内容
 * @param string $tplDir 模板目录
 * @param string $cacheDir 缓存目录
 * @param array $visited 已访问的模板（用于检测循环继承）
 * @return string 处理后的模板内容
 */
if (!function_exists('zpte_parse_inheritance')) {
function zpte_parse_inheritance($template, $tplDir, $cacheDir, &$visited = array())
{
    $delimiterLeft = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
    $delimiterRight = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');

    $chain = array();
    $inheritGuards = array();
    zpte_collect_inheritance_chain($template, $tplDir, $cacheDir, $visited, $delimiterLeft, $delimiterRight, $chain, $inheritGuards);

    // 没有 extends 指令：继承链只有自身，原样返回（先还原 literal 保护区）
    if (count($chain) < 2) {
        return Zpte::restoreLiteralBlocks(isset($chain[0]['content']) ? $chain[0]['content'] : $template, $inheritGuards);
    }

    // 自底向上合并：顶层父模板提供默认内容，派生模板逐层覆盖
    $blocks = array();
    $parentCallPattern = "/" . $delimiterLeft . "parent" . $delimiterRight . "/i";
    foreach ($chain as $level) {
        foreach ($level['blocks'] as $block) {
            $blockName = $block['name'];
            $blockMode = $block['mode'];
            $blockContent = $block['content'];

            if (!isset($blocks[$blockName])) {
                // 该层首次定义此 block（顶层父模板的默认内容），无父内容可继承
                $blocks[$blockName] = array(
                    'parent' => '',
                    'mode' => 'replace',
                );
            }

            // 处理 parent 调用：替换为当前层级累计的父块内容
            // 使用回调返回父块内容：preg_replace 的 replacement 参数会解释 $数字/\数字 反向引用，
            // 父块内容含 $100、\1 之类的文本会被反向引用机制吞掉（历史缺陷）
            if (preg_match($parentCallPattern, $blockContent)) {
                $parentBlockContent = $blocks[$blockName]['parent'];
                $blockContent = preg_replace_callback($parentCallPattern, function ($m) use ($parentBlockContent) {
                    return $parentBlockContent;
                }, $blockContent);
            }

            // 根据模式合并内容
            if ($blockMode === 'append') {
                // append：在父模板内容后追加
                $blocks[$blockName]['parent'] = $blocks[$blockName]['parent'] . $blockContent;
            } elseif ($blockMode === 'prepend') {
                // prepend：在父模板内容前追加
                $blocks[$blockName]['parent'] = $blockContent . $blocks[$blockName]['parent'];
            } else {
                // replace：完全替换
                $blocks[$blockName]['parent'] = $blockContent;
            }
            $blocks[$blockName]['mode'] = $blockMode;
        }
    }

    // 顶层父模板内容：其中的 block 标记在此前从未被替换，leaf 覆盖得以生效
    $rootContent = $chain[0]['content'];

    // 按 block 首次出现顺序替换（顶层父模板的 block 在前，派生的新 block 在后）：
    // 外层 block 的内容可能包含内层 block 标记，先外层后内层才能逐层落到最终内容
    $blockNames = array_keys($blocks);
    foreach ($blockNames as $blockName) {
        $rootContent = zpte_replace_block($rootContent, $blockName, $blocks[$blockName]['parent'], $delimiterLeft, $delimiterRight);
    }

    // C2：还原 literal 保护区（占位符 → 原始字面块）
    return Zpte::restoreLiteralBlocks($rootContent, $inheritGuards);
}
}

/**
 * 预处理模板继承（在 parse() 方法调用之前处理）
 * 这个方法会在 Template.php 的 parse() 方法中被调用
 *
 * @param string $template 模板内容
 * @param string $tplDir 模板目录
 * @param string $cacheDir 缓存目录
 * @return string 处理后的模板内容
 */
if (!function_exists('zpte_preprocess_inheritance')) {
function zpte_preprocess_inheritance($template, $tplDir, $cacheDir)
{
    $visited = array();
    return zpte_parse_inheritance($template, $tplDir, $cacheDir, $visited);
}
}

// 注册一个特殊的处理函数，在 parsePlugins 之前处理继承关系
// 由于插件系统的限制，我们需要在 parse() 方法中特殊处理
// 这里先注册指令，实际处理在 parsePlugins 中特殊处理

// 注意：extends 指令的处理需要在模板级别，而不是单个指令级别
// 我们需要在 parsePlugins 方法中特殊处理 extends 指令

// 注册 block 指令（在阶段 1 执行，before 位置）
// 有 extends 时 block 已在源码预处理阶段（zpte_preprocess_inheritance）合并替换；
// 走到这里说明当前模板无 extends。改写为内部指令 __zpte_comp_block，交由 after 阶段
// 生成「仅组件渲染帧（embed/component 引入）内按槽路由，非组件上下文输出空」的运行时代码：
// 既让 block 骨架可直接被 component/embed 复用（对齐主流引擎内嵌继承），又保持直接渲染、
// 漏写 extends 时 block 不输出内容的既有契约，且产物缓存全场景通用、零内核改动。
Zpte::registerDirective('block', function ($content, $params, $context) {
    if (!preg_match('/name\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $params, $m)) {
        return '';
    }
    $name = isset($m[2]) && $m[2] !== '' ? $m[2] : (isset($m[3]) ? $m[3] : '');
    if ($name === '') {
        return '';
    }
    $left = ZPTE_DELIMITER_LOGIC_LEFT;
    $right = ZPTE_DELIMITER_LOGIC_RIGHT;
    // name 原样透传（不 json_encode——避免中文名被 \uXXXX 转义后与 after 阶段提取失配；
    // 含双引号且不含单引号时改用单引号包裹，防截断）
    $q = (strpos($name, '"') !== false && strpos($name, "'") === false) ? "'" : '"';
    return $left . '__zpte_comp_block name=' . $q . $name . $q . $right
        . $content
        . $left . '/__zpte_comp_block' . $right;
}, 'before');

// 内部指令 __zpte_comp_block（after 阶段，$content 已为编译产物，与 slot 落点同构）：
// 仅当 component.php 已加载且当前处于组件 emit 渲染帧时输出注入槽/默认内容；
// 其余上下文（含未加载 component.php、直接渲染骨架）输出空串，保持原行为。
Zpte::registerDirective('__zpte_comp_block', function ($content, $params, $context) {
    if (!preg_match('/name\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $params, $m)) {
        return '';
    }
    $name = isset($m[2]) && $m[2] !== '' ? $m[2] : (isset($m[3]) ? $m[3] : '');
    if ($name === '') {
        return '';
    }
    $EOB = $context['EOB'];
    $nameExp = var_export($name, true);
    return Zpte::staticIslandClose($EOB) . "\r\n"
        . 'if (function_exists(\'zpte_component_has_frame\') && zpte_component_has_frame()) {' . "\r\n"
        . 'if (!zpte_component_slot_gate(' . $nameExp . ')) {' . "\r\n"
        . 'ob_start();' . "\r\n"
        . Zpte::staticIslandOpen($EOB)
        . $content . Zpte::staticIslandClose($EOB) . "\r\n"
        . 'zpte_component_slot_close(' . $nameExp . ');' . "\r\n"
        . '}' . "\r\n"
        . '}' . Zpte::staticIslandOpen($EOB);
}, 'after');

// 注册 parent 指令（在阶段 1 执行，before 位置）
// 有 extends 时 parent 已在源码预处理阶段替换为父块内容；无 extends 时改写为内部
// 单行指令 __zpte_comp_parent，由 after 阶段判定：仅在组件捕获期（pending 帧）输出
// parent 占位符（供骨架落点用同名默认内容替换），其余上下文保持输出空（零回归）。
Zpte::registerDirective('parent', function ($content, $params, $context) {
    return ZPTE_DELIMITER_LOGIC_LEFT . '__zpte_comp_parent' . ZPTE_DELIMITER_LOGIC_RIGHT;
}, 'before');

Zpte::registerDirective('__zpte_comp_parent', function ($content, $params, $context) {
    if (!function_exists('zpte_component_parent_token')) {
        return '';
    }
    // after 处理器在编译期执行——帧类型判定必须发射到产物中运行时求值：
    // 仅 pending 捕获期输出占位符；emit 渲染期与空栈（孤立 parent）输出空
    $EOB = $context['EOB'];
    return Zpte::staticIslandClose($EOB) . "\r\n"
        . 'if (function_exists(\'zpte_component_stack\') && function_exists(\'zpte_component_parent_token\')) {' . "\r\n"
        . '$__zpte_ps = &zpte_component_stack();' . "\r\n"
        . 'if (count($__zpte_ps) > 0 && $__zpte_ps[count($__zpte_ps) - 1][\'type\'] === \'pending\') {' . "\r\n"
        . 'echo ' . var_export(zpte_component_parent_token(), true) . ';' . "\r\n"
        . '}' . "\r\n"
        . 'unset($__zpte_ps);' . "\r\n"
        . '}' . Zpte::staticIslandOpen($EOB);
}, 'after');

/**
 * 兼容转发（ZPTE 正名批）：zte_ 旧名转发 zpte_ 规范名——
 * @deprecated 语义：移除时机另行公告
 */
if (!function_exists('zte_parse_blocks')) {
    /** @deprecated 兼容转发——请用 zpte_parse_blocks（ZPTE 正名批旧名，将随退役段移除） */
    function zte_parse_blocks($content, $delimiterLeft, $delimiterRight)
    {
        return zpte_parse_blocks($content, $delimiterLeft, $delimiterRight);
    }
}

if (!function_exists('zte_replace_block')) {
    /** @deprecated 兼容转发——请用 zpte_replace_block（ZPTE 正名批旧名，将随退役段移除） */
    function zte_replace_block($content, $blockName, $replacement, $delimiterLeft, $delimiterRight)
    {
        return zpte_replace_block($content, $blockName, $replacement, $delimiterLeft, $delimiterRight);
    }
}

if (!function_exists('zte_collect_inheritance_chain')) {
    /** @deprecated 兼容转发——请用 zpte_collect_inheritance_chain（ZPTE 正名批旧名，将随退役段移除） */
    function zte_collect_inheritance_chain($template, $tplDir, $cacheDir, &$visited, $delimiterLeft, $delimiterRight, &$chain, &$inheritGuards)
    {
        return zpte_collect_inheritance_chain($template, $tplDir, $cacheDir, $visited, $delimiterLeft, $delimiterRight, $chain, $inheritGuards);
    }
}

if (!function_exists('zte_parse_inheritance')) {
    /** @deprecated 兼容转发——请用 zpte_parse_inheritance（ZPTE 正名批旧名，将随退役段移除） */
    function zte_parse_inheritance($template, $tplDir, $cacheDir, &$visited = array())
    {
        return zpte_parse_inheritance($template, $tplDir, $cacheDir, $visited);
    }
}

if (!function_exists('zte_preprocess_inheritance')) {
    /** @deprecated 兼容转发——请用 zpte_preprocess_inheritance（ZPTE 正名批旧名，将随退役段移除） */
    function zte_preprocess_inheritance($template, $tplDir, $cacheDir)
    {
        return zpte_preprocess_inheritance($template, $tplDir, $cacheDir);
    }
}

