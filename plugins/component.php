<?php
/**
 * 组件与槽插件（ZPTE 正名批——组件/槽一等化，业界通行组件模型对齐）
 *
 * 语法：
 *   <!--{component name="alert.htm" type="danger"}-->
 *       默认槽内容（type = {$type}）
 *   <!--{slot name="footer"}-->页脚槽<!--{/slot}-->
 *   <!--{/component}-->
 *
 *   组件模板（alert.htm）：
 *       <div class="alert-{$type}"><!--{slot}-->（无内容）<!--{/slot}--></div>
 *       <!--{slot name="footer"}-->（无页脚）<!--{/slot}-->
 *
 * 语义（对齐主流组件模型）：
 *   - name = 组件模板路径（tplDir 相对，同 template/include）；
 *   - 其余 k="v" 参数 = 组件变量（字符串标量，在组件模板作用域可用）；
 *     亦支持 with=[...] 表达式传参（对齐 template with=，k="v" 覆盖同名键）；
 *   - 消费方块体内：具名 `<!--{slot name="x"}-->` 定义具名槽内容，
 *     槽标签之外的内容 = 默认槽；
 *   - 组件模板内 `<!--{slot}-->` 输出注入的槽内容，未注入则输出
 *     槽标签自身内容（默认值）；
 *   - 槽内容在消费方作用域求值（先渲染后注入）——与主流组件模型一致；
 *   - 组件可嵌套；embed 为同义指令；
 *   - 消费方体内直写 block（需加载 template-inheritance.php）与 slot 同权注入；
 *     注入内容中的 parent 由骨架落点替换为同名 block/slot 默认内容（未调用
 *     parent 时骨架默认内容保持惰性跳过）。
 *
 * 运行时架构（单栈类型标记）：
 *   - begin 压 pending 帧（捕获期）；slot 按栈顶帧类型路由：pending 顶
 *     注册槽内容、emit 顶输出注入槽/默认值、空栈透传降级；
 *   - render 弹 pending 顶转为 emit 帧压回，includeTemplate 渲染后弹出；
 *     嵌套时外层 pending 帧在栈中但在顶之下，不劫持内层路由。
 *
 * 使用方式：
 *   require_once 'plugins/component.php';
 *
 * @author Zandy
 * @date 2026-12
 */

if (!class_exists('Zpte')) {
    require_once __DIR__ . '/../Template.php';
}

if (!function_exists('zpte_component_stack')) {
    /**
     * 组件运行时单栈引用（pending/emit 混栈，帧带类型标记）
     *
     * 嵌套正确性的关键模型：begin 压 pending 帧（捕获期）、render 弹
     * pending 顶并压 emit 帧（渲染期）、include 完成后弹 emit。slot
     * 路由按**栈顶帧类型**分流——组件模板落点执行时其 pending 帧已弹出、
     * 栈顶是本组件的 emit 帧；嵌套时外层 pending 帧在栈中但在顶之下，
     * 不会劫持路由（旧「pending 优先」双栈模型在 include 期间误路由）。
     */
    function &zpte_component_stack()
    {
        static $stack = array();
        return $stack;
    }
}

if (!function_exists('zpte_component_is_emitting')) {
    /**
     * 当前是否处于组件渲染帧（栈顶为 emit）——供继承插件 block 兜底做运行时分流：
     * 骨架被 component/embed 引入时为 true（block 升级为可覆盖槽）；直接渲染或
     * extends 预处理后的模板为 false（保持 block 无 extends 不输出的既有契约）。
     */
    function zpte_component_is_emitting()
    {
        $stack = &zpte_component_stack();
        $n = count($stack);
        return $n > 0 && $stack[$n - 1]['type'] === 'emit';
    }
}

if (!function_exists('zpte_component_has_frame')) {
    /**
     * 当前是否处于组件栈帧内（pending 捕获期或 emit 渲染期）——供 block 桥接：
     * 消费方 pending 帧内直写的 block 与 slot 同权注册为槽；骨架 emit 帧内 block
     * 作为落点输出注入槽/默认内容；空栈（组件外直渲骨架）仍不输出。
     */
    function zpte_component_has_frame()
    {
        $stack = &zpte_component_stack();
        zpte_component_stack_purge_stale();
        return count($stack) > 0;
    }
}

if (!function_exists('zpte_component_parent_token')) {
    /** 捕获期 parent 占位符（不可见控制字符序列，骨架落点收口时替换为同名默认内容） */
    function zpte_component_parent_token()
    {
        return "\x1AZPTE_PARENT\x1A";
    }
}

if (!function_exists('zpte_component_stack_purge_stale')) {
    /**
     * 陈帧清理（slot 三入口统一前置守卫）
     *
     * 捕获期异常（begin→render 之间抛出）可能留下 pending 陈帧——
     * begin 守卫只在下一组件周期触发，裸 slot 周期（页面直接写 slot）
     * 会被陈帧劫持路由（复验二轮发现）。判定：栈顶 pending 帧快照的
     * ob 层 > 当前 ob 层 → 其捕获层已不存在（异常复原后）→ 整栈清理。
     * 正常链路中 slot 调用都在帧捕获层内（当前层 ≥ 帧快照层），不误清。
     */
    function zpte_component_stack_purge_stale()
    {
        $stack = &zpte_component_stack();
        $n = count($stack);
        if ($n > 0 && $stack[$n - 1]['type'] === 'pending' && ob_get_level() < $stack[$n - 1]['obLevel']) {
            array_splice($stack, 0, $n);
        }
    }
}

if (!function_exists('zpte_component_stack_reset')) {
    /**
     * 显式清空组件栈（异常恢复/长驻进程请求边界清理钩子）
     *
     * 捕获期异常（begin→render 之间抛出）可能同时留下 pending 陈帧
     * 与泄漏的 ob 捕获层——此时 ob 层高于帧快照，purge_stale 的层比对
     * 无法识别（其只覆盖 ob 复位场景）。调用方 catch 异常后（或长驻
     * 进程框架的请求边界处）显式调用本函数清栈，保证后续渲染路由
     * 干净。常规 SaaS/CGI 每请求进程结束栈自然消亡，无需调用。
     */
    function zpte_component_stack_reset()
    {
        $stack = &zpte_component_stack();
        $n = count($stack);
        if ($n > 0) {
            // M3 复核修复：先关闭高于最外层帧 obLevel 的泄漏 ob 捕获层
            // （捕获期异常 begin→render 之间抛出时，body 的 ob_start 层
            // 泄漏——stack_reset 只清栈不清 ob 会吞掉后续输出）
            $minObLevel = PHP_INT_MAX;
            foreach ($stack as $f) {
                if (isset($f['obLevel']) && $f['obLevel'] < $minObLevel) {
                    $minObLevel = $f['obLevel'];
                }
            }
            if ($minObLevel !== PHP_INT_MAX) {
                while (ob_get_level() > $minObLevel) {
                    ob_end_clean();
                }
            }
            array_splice($stack, 0, $n);
        }
    }
}

if (!function_exists('zpte_component_begin')) {
    /**
     * 捕获期开始：压入 pending 帧（含生成键与 ob 层快照）
     *
     * 陈帧守卫：捕获期异常（begin 与 render 之间抛出——render 的
     * catch 够不到）会留下 pending 陈帧，劫持后续渲染的槽路由。
     * begin 时若当前 ob 层 ≤ 栈顶帧快照层，说明栈顶帧的捕获层已
     * 不存在（异常复原后的新渲染周期）——整栈清理后再压帧。
     * 正常嵌套时内层 begin 的 ob 层必然大于外层（外层捕获层在前），
     * 不会误清；串行组件在 render 弹出后栈已空，同样不触发。
     */
    function zpte_component_begin($key, $tpl, $attrs, $tplDir, $cacheDir)
    {
        $stack = &zpte_component_stack();
        $n = count($stack);
        // L8 复核修复：递归深度保护——自引用组件（self.htm 内再 component
        // self.htm）无限递归会耗尽内存；同 tpl 深嵌套（评论树等）是合法用法，
        // 故只限总深度（64 层远超正常嵌套）而非禁止同 tpl
        if ($n >= 64) {
            if (class_exists('Zpte', false)) {
                Zpte::halt('组件嵌套深度超限（64 层）——疑似组件模板自引用无限递归（' . htmlspecialchars((string)$tpl, ENT_QUOTES, 'UTF-8') . '）', true);
            }
            throw new RuntimeException('组件嵌套深度超限（64 层）——疑似组件模板自引用无限递归：' . $tpl);
        }
        $obLevel = ob_get_level();
        if ($n > 0 && $obLevel <= $stack[$n - 1]['obLevel']) {
            array_splice($stack, 0, $n); // 陈帧泄漏：异常复原后的新周期
        }
        $stack[] = array('type' => 'pending', 'key' => $key, 'tpl' => $tpl, 'attrs' => $attrs, 'slots' => array(), 'tplDir' => $tplDir, 'cacheDir' => $cacheDir, 'obLevel' => $obLevel);
    }
}

if (!function_exists('zpte_component_slot')) {
    /**
     * 槽统一运行时出口（slot 指令发射，双语义按栈顶帧类型路由）：
     *   - 栈顶 pending（消费方捕获期）→ 捕获内容注册进该帧具名槽；
     *   - 栈顶 emit（组件模板渲染期）→ 输出注入槽内容，未注入输出
     *     槽标签自身内容（默认值）；
     *   - 空栈（组件外误用）→ 透传降级。
     *
     * @param string $name 槽名
     * @param string $html 槽内容（消费方=编译产物求值输出；组件模板=默认值）
     * @return void
     */
    function zpte_component_slot($name, $html)
    {
        $stack = &zpte_component_stack();
        zpte_component_stack_purge_stale();
        $n = count($stack);
        if ($n === 0) {
            echo $html; // 组件外误用：透传降级
            return;
        }
        $frame = &$stack[$n - 1];
        if ($frame['type'] === 'pending') {
            $frame['slots'][$name] = (isset($frame['slots'][$name]) ? $frame['slots'][$name] : '') . $html;
            return;
        }
        echo array_key_exists($name, $frame['slots']) ? $frame['slots'][$name] : $html;
    }
}

if (!function_exists('zpte_component_slot_gate')) {
    /**
     * 槽渲染门控（slot 发射段的 if 条件，返回 true 跳过内容渲染）：
     *   - 栈顶 emit 帧已注入同名槽 → 输出注入内容并返回 true
     *     （默认内容惰性跳过）；
     *   - 其余（pending 捕获期 / emit 未注入 / 空栈透传）→ false
     *     （ob 捕获层与收口由发射段/close 负责，gate 不操作 ob 层）。
     *
     * @param string $name 槽名
     * @return bool true=跳过渲染段
     */
    function zpte_component_slot_gate($name)
    {
        $stack = &zpte_component_stack();
        zpte_component_stack_purge_stale();
        $n = count($stack);
        if ($n > 0) {
            $frame = &$stack[$n - 1];
            if ($frame['type'] === 'emit' && array_key_exists($name, $frame['slots'])) {
                $injected = $frame['slots'][$name];
                if (strpos($injected, zpte_component_parent_token()) !== false) {
                    // 注入内容调用了 parent：不跳过——进入骨架默认内容渲染，
                    // 由 slot_close 用默认内容替换占位符（未调用 parent 仍惰性跳过）
                    $frame['wrapParent'][$name] = true;
                    return false;
                }
                echo $injected; // 注入内容输出（默认内容被跳过）
                return true;
            }
        }
        return false; // ob 捕获层由发射段开启（gate 不碰 ob——避免叠层错位）
    }
}

if (!function_exists('zpte_component_slot_close')) {
    /**
     * 槽渲染收口（slot 发射段 if 块内，与 gate 的 ob 层配平）：
     *   - 栈顶 pending → 捕获内容注册进具名槽；
     *   - 栈顶 emit（未注入才走到此）→ 默认内容直接输出；
     *   - 空栈（组件外误用）→ 透传输出。
     *
     * @param string $name 槽名
     * @return void
     */
    function zpte_component_slot_close($name)
    {
        $stack = &zpte_component_stack();
        zpte_component_stack_purge_stale();
        $n = count($stack);
        $html = ob_get_clean();
        if ($n === 0) {
            echo $html;
            return;
        }
        $frame = &$stack[$n - 1];
        if ($frame['type'] === 'pending') {
            $frame['slots'][$name] = (isset($frame['slots'][$name]) ? $frame['slots'][$name] : '') . $html;
            return;
        }
        if ($frame['type'] === 'emit' && !empty($frame['wrapParent'][$name])) {
            unset($frame['wrapParent'][$name]);
            echo str_replace(zpte_component_parent_token(), $html, $frame['slots'][$name]);
            return;
        }
        echo $html;
    }
}

if (!function_exists('zpte_component_render')) {
    /**
     * 渲染（component 关闭时调用）：弹出 pending 栈顶帧 → 转为 emit 帧
     * 压回栈顶 → includeTemplate 独立作用域渲染（路径校验由引擎守护）
     * → echo → 弹 emit 帧。
     *
     * 嵌套组件共用产物作用域变量（$__zpte_key 被内层覆盖），闭标签发射
     * 不携带 key——$key 仅作防御性校验（null/相同值直接渲染栈顶；
     * LIFO 序保证 begin/render 天然配对）。
     *
     * @param string|null $key 组件生成键（防御性校验；null 渲染栈顶）
     * @return void 直接 echo
     */
    function zpte_component_render($key = null)
    {
        echo zpte_component_emit_render($key);
    }
}

if (!function_exists('zpte_component_emit_render')) {
    /**
     * 渲染栈顶 pending 帧并返回 HTML 字符串（v1.22.0 抽取：供组件缓存未命中写回与 defer 流式复用）
     */
    function zpte_component_emit_render($key = null)
    {
        $stack = &zpte_component_stack();
        $n = count($stack);
        if ($n === 0 || $stack[$n - 1]['type'] !== 'pending') {
            return ''; // 空栈/栈顶非捕获帧：忽略（组件外误用防御）
        }
        if ($key !== null && $stack[$n - 1]['key'] !== $key) {
            return ''; // 键不匹配：忽略（防御）
        }
        $frame = array_pop($stack);
        return zpte_component_emit_frame_render($frame);
    }
}

if (!function_exists('zpte_component_frame_take')) {
    /**
     * 弹出栈顶 pending 帧并返回完整快照（供 defer 流式延迟渲染；不压 emit 帧）
     */
    function zpte_component_frame_take()
    {
        $stack = &zpte_component_stack();
        $n = count($stack);
        if ($n === 0 || $stack[$n - 1]['type'] !== 'pending') {
            return null;
        }
        return array_pop($stack);
    }
}

if (!function_exists('zpte_component_emit_frame_render')) {
    /**
     * 压入帧快照并以当前 OB 层重锚 obLevel 后渲染骨架返回 HTML（防跨阶段陈旧 obLevel 误关外层缓冲）
     */
    function zpte_component_emit_frame_render(array $frame)
    {
        $stack = &zpte_component_stack();
        $frame['type'] = 'emit';
        $frame['obLevel'] = ob_get_level();
        $stack[] = $frame;
        $level = ob_get_level();
        ob_start();
        try {
            // Zpte 实例 API：独立引擎实例（tplDir 烘焙）+ includeTemplate
            // 变量隔离作用域渲染；attrs 注入在 extract 之后（来源路径键不可覆盖）。
            // cacheDir 回退链：帧烘焙值（管线编译期可能为空串）→ siteConf
            // 公共 API（与引擎 resolveCacheDirectories 同口径；siteConf
            // 未配时引擎 halt——主路径既有语义，本组件不放宽）
            $cacheDir = $frame['cacheDir'];
            if ($cacheDir === '') {
                $siteCache = Zpte::siteConfValue('tplCacheBaseDir');
                $cacheDir = is_string($siteCache) ? $siteCache : '';
            }
            $engineConf = array('tplDir' => $frame['tplDir']);
            if ($cacheDir !== '') {
                $engineConf['tplCacheBaseDir'] = $cacheDir;
            }
            // 受限运行时声明继承（tpl_skip_exec_lint）：withSiteConf overlay
            // 语义为"宿主 siteConf + 实例配置合并"，宿主键通常保留——显式写入
            // engineConf 属防御性继承，确保实例 lint 的 exec 档在任何 overlay
            // 语义变化下都被跳过（php-wasm 等 exec 调用即抛异常会使请求挂起）
            $skipExecLint = Zpte::siteConfValue('tpl_skip_exec_lint');
            if ($skipExecLint !== null) {
                $engineConf['tpl_skip_exec_lint'] = $skipExecLint;
            }
            $engine = Zpte::engine($engineConf);
            $mergedAttrs = zpte_component_apply_props(
                rtrim($frame['tplDir'], '/\\') . '/' . $frame['tpl'],
                $frame['tpl'],
                $frame['attrs']
            );
            $engine->includeTemplate($frame['tpl'], $mergedAttrs);
            // 组件模板发射遗留的未配平 ob 层：丢弃（end_clean 不 flush——
            // flush 会窜层把内容送出本组件边界；$level+1 为本函数捕获层，
            // 必须保留给下方 ob_get_clean）
            while (ob_get_level() > $level + 1) { ob_end_clean(); }
        } catch (Exception $e) {
            // M3 复核修复：清理到帧的 obLevel（覆盖外层 consumer body 缓冲——
            // 捕获期异常时 body 的 ob_start 层也泄漏，只清 render 自己的层不够）
            $targetLevel = isset($frame['obLevel']) ? $frame['obLevel'] : $level;
            while (ob_get_level() > $targetLevel) { ob_end_clean(); }
            array_pop($stack);
            throw $e;
        } catch (Throwable $e) {
            // PHP 7+：Error 类（TypeError/Error 等）不继承 Exception——
            // 双 catch 保证异常路径栈与 ob 层复原（否则 pending 残留会
            // 劫持后续渲染的槽路由，造成跨渲染内容泄漏）
            $targetLevel = isset($frame['obLevel']) ? $frame['obLevel'] : $level;
            while (ob_get_level() > $targetLevel) { ob_end_clean(); }
            array_pop($stack);
            throw $e;
        }
        $html = ob_get_clean();
        array_pop($stack);
        return $html;
    }
}

if (!function_exists('zpte_component_extract_with')) {
    /**
     * 引号感知顶层扫描提取 with=[...] / with=array(...) / with=$expr 表达式
     * （对齐 zpte_component_parse_name 的 M4 形态：单/双引号字符串内的 with 文本
     * 一律跳过，防 tip="go with me" 误拒或 tip="with=[1]" 被截断篡改）。
     *
     * @param string $params 原始参数串
     * @param string|null &$withExpr 提取出的 with 表达式（无则为 null）
     * @param bool &$bareWith 是否遇到引号外缺等号的 with 词形
     * @return string 剔除 with 段后的剩余参数串
     */
    function zpte_component_extract_with($params, &$withExpr, &$bareWith = false)
    {
        $withExpr = null;
        $bareWith = false;
        $len = strlen($params);
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $ch = $params[$i];
            if ($quote !== null) {
                if ($ch === '\\') {
                    $i++;
                } elseif ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                continue;
            }
            // 引号外：词首守卫 + with 关键字（后随空白/=/[/(/{
            if (($i === 0 || !preg_match('/[A-Za-z0-9_\-]/', $params[$i - 1]))
                && strncasecmp(substr($params, $i, 4), 'with', 4) === 0
                && ($i + 4 >= $len || !preg_match('/[A-Za-z0-9_\-]/', $params[$i + 4]))
            ) {
                $j = $i + 4;
                while ($j < $len && ctype_space($params[$j])) {
                    $j++;
                }
                if ($j >= $len || $params[$j] !== '=') {
                    $bareWith = true;
                    $i += 3;
                    continue;
                }
                $j++;
                while ($j < $len && ctype_space($params[$j])) {
                    $j++;
                }
                $exprStart = $j;
                $end = $j;
                if ($j < $len && ($params[$j] === '[' || $params[$j] === '(')) {
                    $open = $params[$j];
                    $close = $open === '[' ? ']' : ')';
                    $depth = 0;
                    $innerQuote = null;
                    for (; $j < $len; $j++) {
                        $c = $params[$j];
                        if ($innerQuote !== null) {
                            if ($c === '\\') {
                                $j++;
                            } elseif ($c === $innerQuote) {
                                $innerQuote = null;
                            }
                            continue;
                        }
                        if ($c === "'" || $c === '"') {
                            $innerQuote = $c;
                        } elseif ($c === $open) {
                            $depth++;
                        } elseif ($c === $close) {
                            $depth--;
                            if ($depth === 0) {
                                $end = $j + 1;
                                break;
                            }
                        }
                    }
                    if ($depth !== 0) {
                        $end = $len;
                    }
                } else {
                    // 无外层括号形态（如 with=$map["k v"]）：同样感知引号与嵌套括号，
                    // 仅在顶层空白处截止，防字符串键内空格截断合法 PHP 表达式
                    $uQuote = null;
                    $uDepth = 0;
                    for ($end = $exprStart; $end < $len; $end++) {
                        $c = $params[$end];
                        if ($uQuote !== null) {
                            if ($c === '\\') {
                                $end++;
                            } elseif ($c === $uQuote) {
                                $uQuote = null;
                            }
                            continue;
                        }
                        if ($c === "'" || $c === '"') {
                            $uQuote = $c;
                        } elseif ($c === '[' || $c === '(' || $c === '{') {
                            $uDepth++;
                        } elseif ($c === ']' || $c === ')' || $c === '}') {
                            $uDepth--;
                        } elseif ($uDepth === 0 && ctype_space($c)) {
                            break;
                        }
                    }
                }
                $withExpr = trim(substr($params, $exprStart, $end - $exprStart));
                $rest = substr($params, 0, $i) . ' ' . substr($params, $end);
                // 重复 with 词形复查（引号感知）：防第二个 with 被静默忽略
                $dupExpr = null;
                $dupBare = false;
                zpte_component_extract_with($rest, $dupExpr, $dupBare);
                if ($dupExpr !== null || $dupBare) {
                    $bareWith = true;
                }
                return $rest;
            }
        }
        return $params;
    }
}

if (!function_exists('zpte_component_parse_attrs')) {
    /**
     * 编译组件属性为 PHP 数组表达式：
     * - k="v" 字面字符串属性（保持原语义，不隐式求值 $ 字面量）；
     * - with=[...] 表达式（复用内核 template 同一 assertExpressionSyntax 校验，含沙箱拦截）；
     * - 同写时 k="v" 覆盖 with 同名键；name/key/with/only 保留字不注入。
     */
    function zpte_component_parse_attrs($params, $tplName)
    {
        $withExpr = null;
        $bareWith = false;
        $restParams = zpte_component_extract_with($params, $withExpr, $bareWith);
        // 缺等号形态（with [...] / with {...}）显式 halt，防静默丢参（对齐 template 指令契约）
        if ($bareWith) {
            Zpte::halt('模板语法错误：组件 with 传参缺少 "="——正确形态 <!--{component name="c.htm" with=["k" => $v]}-->', true);
        }
        $attrs = array();
        // L9 复核修复：词首负向断言——data-id/x_id 等属性名的尾段不得映射为
        // 独立属性（原正则未锚定，data-id="5" 会额外产出 $id="5"）
        if (preg_match_all('/(?<![A-Za-z0-9_\-])([A-Za-z_][\w]*)\s*=\s*("([^"]*)"|\'([^\']*)\')/', $restParams, $ms, PREG_SET_ORDER)) {
            foreach ($ms as $pair) {
                $k = strtolower($pair[1]);
                if ($k === 'name' || $k === 'key' || $k === 'with' || $k === 'only') {
                    continue;
                }
                // 第 2 组（含引号整体）首字符判别引号形态——未匹配组被
                // preg 填充空串，isset 判别会遮蔽单引号值
                $attrs[$k] = isset($pair[2][0]) && $pair[2][0] === '"' ? (isset($pair[3]) ? $pair[3] : '') : (isset($pair[4]) ? $pair[4] : '');
            }
        }
        if ($withExpr !== null && $withExpr !== '') {
            Zpte::assertExpressionSyntax('(array)(' . $withExpr . ');', 0, "'" . $tplName . "' 组件 with 传参表达式");
            // 插件指令不在内核 $exprCarrierNames 内——显式走 public 沙箱/策略校验（与 template with= 同口径）
            Zpte::checkExpressionAllowed($withExpr, 0);
            if (empty($attrs)) {
                return '(array)(' . $withExpr . ')';
            }
            return 'array_merge((array)(' . $withExpr . '), ' . var_export($attrs, true) . ')';
        }
        return var_export($attrs, true);
    }
}
if (!function_exists('zpte_component_extract_cache_spec')) {
    /**
     * 顶层引号感知提取 cache / cache-key / cache-tags 属性（从组件参数中剔除，避免透传进组件作用域）
     *
     * @param string $params 原始参数
     * @param array|null &$spec 命中 cache 时返回 array('cache'=>raw,'key'=>raw,'tags'=>raw)
     * @return string 剔除三属性后的剩余参数串
     */
    function zpte_component_extract_cache_spec($params, &$spec = null)
    {
        $spec = null;
        $found = array();
        $rest = '';
        $len = strlen($params);
        $i = 0;
        while ($i < $len) {
            $ch = $params[$i];
            if ($ch === '"' || $ch === "'") {
                $q = $ch;
                $j = $i + 1;
                while ($j < $len) {
                    if ($params[$j] === '\\') {
                        $j += 2;
                        continue;
                    }
                    if ($params[$j] === $q) {
                        $j++;
                        break;
                    }
                    $j++;
                }
                $rest .= substr($params, $i, $j - $i);
                $i = $j;
                continue;
            }
            if (preg_match('/\G(cache-key|cache-tags|cache)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s]+))/i', $params, $m, 0, $i)
                && ($i === 0 || !preg_match('/[A-Za-z0-9_\-]/', $params[$i - 1]))
            ) {
                $attr = strtolower($m[1]);
                $val = isset($m[3]) && $m[3] !== '' ? $m[3] : (isset($m[4]) && $m[4] !== '' ? $m[4] : (isset($m[5]) ? $m[5] : ''));
                $found[$attr] = $val;
                $i += strlen($m[0]);
                continue;
            }
            $rest .= $ch;
            $i++;
        }
        if (array_key_exists('cache', $found)) {
            $cacheRaw = trim($found['cache']);
            // 兼容旧组件自定义属性：仅数值 TTL 或宿主表达式启用组件缓存；
            // cache="off"/"foo" 等非功能取值保持原有属性透传语义
            $enabled = $cacheRaw !== '' && ($cacheRaw[0] === '$'
                || strpos($cacheRaw, '{$') !== false || (is_numeric($cacheRaw) && (float)$cacheRaw > 0));
            if (!$enabled) {
                return $params;
            }
            $spec = array(
                'cache' => $found['cache'],
                'key' => isset($found['cache-key']) ? $found['cache-key'] : '',
                'tags' => isset($found['cache-tags']) ? $found['cache-tags'] : '',
            );
            return $rest;
        }
        return $params;
    }
}

if (!function_exists('zpte_component_extract_defer_spec')) {
    /** 顶层引号感知提取 defer 属性（无值 defer 等同 defer="append"） */
    function zpte_component_extract_defer_spec($params, &$spec = null)
    {
        $spec = null;
        $rest = '';
        $len = strlen($params);
        $i = 0;
        while ($i < $len) {
            $ch = $params[$i];
            if ($ch === '"' || $ch === "'") {
                $q = $ch;
                $j = $i + 1;
                while ($j < $len) {
                    if ($params[$j] === '\\') {
                        $j += 2;
                        continue;
                    }
                    if ($params[$j] === $q) {
                        $j++;
                        break;
                    }
                    $j++;
                }
                $rest .= substr($params, $i, $j - $i);
                $i = $j;
                continue;
            }
            if (preg_match('/\Gdefer(?:\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s]+)))?/i', $params, $m, 0, $i)
                && ($i === 0 || !preg_match('/[A-Za-z0-9_\-]/', $params[$i - 1]))
                && ($i + strlen($m[0]) >= $len || !preg_match('/[A-Za-z0-9_\-]/', $params[$i + strlen($m[0])]))
            ) {
                $val = isset($m[2]) && $m[2] !== '' ? $m[2] : (isset($m[3]) && $m[3] !== '' ? $m[3] : (isset($m[4]) && $m[4] !== '' ? $m[4] : 'append'));
                $mode = strtolower(trim($val));
                // 未知值不抢占旧组件 defer 自定义属性；仅白名单模式进入延迟编译
                if (!in_array($mode, array('append', 'script', 'event', 'esi'), true)) {
                    $rest .= $m[0];
                    $i += strlen($m[0]);
                    continue;
                }
                $spec = array('mode' => $mode);
                $i += strlen($m[0]);
                continue;
            }
            $rest .= $ch;
            $i++;
        }
        return $spec !== null ? $rest : $params;
    }
}

if (!function_exists('zpte_component_is_static_body')) {
    /**
     * 纯静态组件体判定（兼容原文与产物两种输入形态）：
     * - 含 EOB 碎片或 heredoc 开标记（产物形态）：先剥首尾各一个上下文边界，再循环剥完整静态块
     * - 纯原文形态（heredoc/nowdoc 纯文本）：拒绝指令/输出定界符与 PHP 开标签；heredoc 另拒绝未转义 $
     * - quote / native 产物：先剥首尾边界再循环剥完整静态输出块
     */
    function zpte_component_is_static_body($content, $EOB)
    {
        if (strpos($content, ZPTE_DELIMITER_LOGIC_LEFT) !== false) {
            return false;
        }
        $mode = Zpte::productSyntaxMode();
        $eobQ = preg_quote($EOB, '/');
        if ($mode === 'native') {
            $inner = preg_replace('/^\s*\?>/', '', $content, 1);
            $inner = preg_replace('/<\?php\s*$/', '', $inner, 1);
            // 仅剥离编译器为静态「<?」生成的保护岛；任何真实 PHP 岛仍须拒绝
            $inner = str_replace("<?php echo '<'.'?'; ?>", '', $inner);
            return strpos($inner, '<?') === false;
        }
        if ($mode === 'quote') {
            $stripped = preg_replace('/^\s*\'\s*;/s', '', $content, 1);
            $stripped = preg_replace('/\s*echo\s+\'\s*$/s', '', $stripped, 1);
            $stripped = preg_replace('/\s*echo\s+\'(?:[^\'\\\\]|\\\\.)*\'\s*;/s', '', $stripped);
            return trim($stripped) === '';
        }
        // heredoc / nowdoc：静态文本可合法含 <?、$foo 等字符，须由完整静态块剥离结果判定
        $isProduct = strpos($content, $EOB) !== false;
        if (!$isProduct) {
            // 原文形态：仅 {$ / {| / {echo 属动态输出；裸 $foo / ${bar} 是静态文本，
            // 后续 heredoc 编译会负责转义，不能提前按产物插值规则误拒
            return !preg_match('/\{(?:\$|\||echo\b)/i', $content);
        }
        // 产物形态：先剥首闭合边界与尾重开边界，再循环剥完整静态块
        $open = $mode === 'nowdoc' ? "<<<\\s*'" . $eobQ . "'" : "<<<\\s*" . $eobQ;
        $bodyPat = $mode === 'nowdoc'
            ? "(?:(?!\\r?\\n\\s*" . $eobQ . ";).)*"
            : "(?:(?!\\r?\\n\\s*" . $eobQ . ";)|\\\\.|(?!\\$)[^\\\\])*";
        $stripped = preg_replace('/^\s*' . $eobQ . ';/s', '', $content, 1);
        $stripped = preg_replace('/\s*echo\s+' . $open . '\s*$/s', '', $stripped, 1);
        $prev = null;
        while ($prev !== $stripped) {
            $prev = $stripped;
            $stripped = preg_replace('/\s*echo\s+' . $open . '\r?\n' . $bodyPat . '\r?\n\s*' . $eobQ . ';/s', '', $stripped);
        }
        // 与 quote 同口径：完整静态块之外不得残留任何 PHP 代码/输出指令（包括无 $ 的 echo 调用）
        return trim($stripped) === '';
    }
}


if (!function_exists('zpte_component_compile_cache_expr')) {
    /**
     * 编译期把 cache/cache-key/cache-tags 编译为宿主产物作用域求值表达式（零运行时 eval）：
     * $expr 整值（语法+沙箱校验）、受限 {$path} 纯路径插值拼接、纯字面量 var_export
     */
    function zpte_component_compile_cache_expr($raw, $what)
    {
        $raw = trim((string)$raw);
        if ($raw === '') {
            return "''";
        }
        if ($raw[0] === '$') {
            Zpte::assertExpressionSyntax('(' . $raw . ');', 0, $what);
            Zpte::checkExpressionAllowed($raw, 0);
            return '(' . $raw . ')';
        }
        if (strpos($raw, '{$') !== false) {
            if (!preg_match_all('/\{\$([A-Za-z_]\w*(?:(?:\[\s*[\'"]?[A-Za-z0-9_]+[\'"]?\s*\])|(?:->[A-Za-z_]\w*))*)\}/', $raw, $ms, PREG_OFFSET_CAPTURE)) {
                Zpte::halt($what . ' 含不支持的插值（仅允许纯变量路径）', true);
            }
            $out = '';
            $pos = 0;
            foreach ($ms[0] as $idx => $hit) {
                $lit = substr($raw, $pos, $hit[1] - $pos);
                if ($lit !== '') {
                    $out .= ($out === '' ? '' : ' . ') . var_export($lit, true);
                }
                $expr = '$' . $ms[1][$idx][0];
                if (preg_match('/\[\s*[A-Za-z_][A-Za-z0-9_]*\s*\]/', $ms[1][$idx][0])) {
                    Zpte::halt($what . ' 含不支持的插值（数组键须加引号或使用数字键）', true);
                }
                Zpte::checkExpressionAllowed($expr, 0);
                $out .= ($out === '' ? '' : ' . ') . '(' . $expr . ')';
                $pos = $hit[1] + strlen($hit[0]);
            }
            $tail = substr($raw, $pos);
            if ($tail !== '') {
                $out .= ($out === '' ? '' : ' . ') . var_export($tail, true);
            }
            if ($out === '' || preg_match('/\{\$(?![A-Za-z_])/', $raw) || preg_match('/\{\$[A-Za-z_][^\}]*/', preg_replace('/\{\$[A-Za-z_]\w*(?:(?:\[\s*[\'"]?[A-Za-z0-9_]+[\'"]?\s*\])|(?:->[A-Za-z_]\w*))*\}/', '', $raw))) {
                Zpte::halt($what . ' 含不支持的插值语法', true);
            }
            return $out;
        }
        return var_export($raw, true);
    }
}

if (!function_exists('zpte_component_attrs_cacheable')) {
    /**
     * 属性可稳定跨进程摘要判定：对象（含 Closure）、资源与超深数组无法形成
     * 跨进程稳定键，直接禁用该组件缓存，防进程内 object id 碰撞跨用户串数据。
     */
    function zpte_component_attrs_cacheable($value, $depth = 0)
    {
        if ($depth > 32 || is_object($value) || is_resource($value)) {
            return false;
        }
        if (is_array($value)) {
            foreach ($value as $v) {
                if (!zpte_component_attrs_cacheable($v, $depth + 1)) {
                    return false;
                }
            }
        }
        return true;
    }
}

if (!function_exists('zpte_component_digest_value')) {
    /**
     * 无副作用缓存摘要规范化：标量/数组递归展开（调用前须经 attrs_cacheable
     * 排除对象/资源/超深结构）；防御性保留对象/资源分支，不调用 serialize/__sleep。
     */
    function zpte_component_digest_value($value, $depth = 0)
    {
        if ($depth > 32) {
            return array('type' => 'max-depth');
        }
        if ($value === null || is_scalar($value)) {
            return array('type' => gettype($value), 'value' => $value);
        }
        if (is_array($value)) {
            $items = array();
            foreach ($value as $k => $v) {
                $items[] = array($k, zpte_component_digest_value($v, $depth + 1));
            }
            return array('type' => 'array', 'value' => $items);
        }
        if (is_object($value)) {
            $objectId = function_exists('spl_object_id') ? (string)spl_object_id($value) : spl_object_hash($value);
            return array('type' => 'object', 'class' => get_class($value), 'id' => $objectId);
        }
        if (is_resource($value)) {
            return array('type' => 'resource', 'resource' => get_resource_type($value), 'id' => (int)$value);
        }
        return array('type' => gettype($value));
    }
}

if (!function_exists('zpte_component_cache_spec')) {
    /**
     * 构造组件缓存规格与全维安全存储键（缺任一维度即视为缺陷）：
     * 消费方模板+组件体摘要 | 组件名 | 骨架主文件 md5 | 依赖链签名 | 引擎配置签名 | host+世代 | 原始 attrs 摘要 | 显式 key
     */
    function zpte_component_cache_spec($ttl, $explicitKey, $tagStr, $tplName, $tplDir, $cacheDir, array $attrs, $consumerTpl, $bodyHash)
    {
        $ttl = (int)$ttl;
        if ($ttl <= 0 || !zpte_component_attrs_cacheable($attrs)) {
            return false;
        }
        if ($cacheDir === '') {
            $siteCache = Zpte::siteConfValue('tplCacheBaseDir');
            $cacheDir = is_string($siteCache) ? $siteCache : '';
        }
        if ($cacheDir === '') {
            return false;
        }
        static $depsMemo = array();
        $skelFile = rtrim($tplDir, '/\\') . '/' . $tplName;
        $st = @stat($skelFile);
        $skelMeta = $st === false ? 'missing' : $st['mtime'] . '-' . $st['size'] . '-' . $st['ctime'];
        if (isset($depsMemo[$skelFile]) && $depsMemo[$skelFile]['meta'] === $skelMeta
            && microtime(true) - $depsMemo[$skelFile]['t'] < 1.0
        ) {
            $mainMd5 = $depsMemo[$skelFile]['main'];
            $depsSig = $depsMemo[$skelFile]['sig'];
        } else {
            $mainMd5 = $st === false ? 'missing' : (string)@md5_file($skelFile);
            $depsSig = Zpte::getTemplateDepsSignature($skelFile, $tplDir);
            if (count($depsMemo) > 128) {
                $depsMemo = array();
            }
            $depsMemo[$skelFile] = array('meta' => $skelMeta, 't' => microtime(true), 'main' => $mainMd5, 'sig' => $depsSig);
        }
        $host = isset($_SERVER['HTTP_HOST']) ? (string)$_SERVER['HTTP_HOST'] : 'cli';
        $tags = array();
        foreach (preg_split('/,/', (string)$tagStr) as $tg) {
            $tg = trim($tg);
            if ($tg !== '') {
                $tags[] = $tg;
            }
        }
        $storageKey = md5(implode('|', array(
            'zpte-comp-v1',
            $tplDir . '|' . $consumerTpl . '|' . $bodyHash,
            $tplName,
            $mainMd5,
            $depsSig,
            Zpte::getCompileConfigSignature(),
            $host . '|' . ZPTE_COMPILER_VERSION,
            md5(serialize(zpte_component_digest_value($attrs))),
            (string)$explicitKey,
            md5(serialize(array('ttl' => $ttl, 'tags' => $tags))),
        )));
        return array(
            'ttl' => $ttl,
            'key' => $storageKey,
            'file' => rtrim($cacheDir, '/\\') . '/fragments/' . $storageKey . '.cache',
            'cacheDir' => $cacheDir,
            'tags' => $tags,
        );
    }
}


if (!function_exists('zpte_component_cache_fetch')) {
    /** 读取组件缓存（命中返回原始 HTML 字符串，未命中/过期/世代不符返回 false） */
    function zpte_component_cache_fetch(array $spec)
    {
        $hooks = Zpte::fragmentStoreHooks();
        if (function_exists('zpte_fragment_store_read')) {
            $raw = zpte_fragment_store_read($spec['file']);
        } elseif ($hooks !== null) {
            $raw = call_user_func($hooks['read'], $spec['file']);
        } else {
            $raw = is_file($spec['file']) ? @file_get_contents($spec['file']) : false;
        }
        if (!is_string($raw) || $raw === '') {
            return false;
        }
        if (function_exists('zpte_fragment_unserialize')) {
            $data = zpte_fragment_unserialize($raw);
        } else {
            $data = PHP_VERSION_ID >= 70000 ? @unserialize($raw, array('allowed_classes' => false)) : @unserialize($raw);
        }
        if (!is_array($data) || !isset($data['key'], $data['compiler_version'], $data['expire'])
            || $data['key'] !== $spec['key'] || $data['compiler_version'] !== ZPTE_COMPILER_VERSION
            || ((int)$data['expire'] > 0 && (int)$data['expire'] <= time())
            || !array_key_exists('content', $data) || !is_string($data['content'])
        ) {
            return false;
        }
        return $data['content'];
    }
}

if (!function_exists('zpte_component_cache_store')) {
    /** 写入组件缓存（仅存未包装原始 HTML；失败静默回退不影响渲染输出） */
    function zpte_component_cache_store(array $spec, $html)
    {
        $payload = serialize(array(
            'content' => (string)$html,
            'expire' => time() + (int)$spec['ttl'],
            'key' => $spec['key'],
            'compiler_version' => ZPTE_COMPILER_VERSION,
            'tags' => $spec['tags'],
        ));
        $hooks = Zpte::fragmentStoreHooks();
        if ($hooks === null) {
            Zpte::mkdir($spec['cacheDir'] . '/fragments/', 0755, true);
            if (!Zpte::isCachePathSafe($spec['file'], $spec['cacheDir'])) {
                return false;
            }
        }
        if (function_exists('zpte_fragment_store_write')) {
            return zpte_fragment_store_write($spec['file'], $payload);
        }
        if ($hooks !== null) {
            return (bool)call_user_func($hooks['write'], $spec['file'], $payload);
        }
        if (is_link($spec['file'])) {
            return false;
        }
        $tmp = @tempnam(dirname($spec['file']), '.ztec');
        if ($tmp !== false && @file_put_contents($tmp, $payload) !== false) {
            @chmod($tmp, 0644);
            if (!@rename($tmp, $spec['file'])) {
                @unlink($tmp);
                return false;
            }
            @chmod($spec['file'], 0644);
            return true;
        }
        if ($tmp !== false) {
            @unlink($tmp);
        }
        return false;
    }
}

if (!function_exists('zpte_component_compile_handler')) {
    /**
     * component/embed 共用编译处理器（parsePlugins 栈式配对契约，v1.15.0 C1）
     *
     * 框架由内向外逐层替换：$content 已是编译产物 PHP 代码（内层嵌套
     * component 已展开，slot 标签对由后续 slot 轮消费）。handler 不得对
     * $content 递归 parse——产物代码无 LOGIC 定界符，会被二次编译当
     * 静态文本塞进 heredoc 并遭阶段 13 转义（组件嵌套时产物必然损坏）。
     * 此处只做发射：ob 捕获段包裹产物代码，运行时由 begin/render 路由。
     *
     * @param string $content 编译产物（组件体代码，含待 slot 轮消费的字面 slot 标签对）
     * @param string $params 标签参数
     * @param array $context 编译上下文
     * @param string $directive 指令名（component/embed——用于缺参诊断）
     * @return string PHP 产物代码
     */
    /**
     * 引号感知属性扫描器（M4 复核修复）
     *
     * 只在顶层（非引号内）识别 name=——属性值内的 name=（如
     * title="see name='evil'"）不构成真实属性键，不得劫持目标模板。
     * 词首检查：name 前不能是标识符字符（data-name/x_name 尾段不劫持）。
     *
     * @param string $params 标签参数
     * @return string name 属性值（无则空串）
     */
    function zpte_component_parse_name($params)
    {
        if (function_exists('zpte_scan_directive_name_attr')) {
            return zpte_scan_directive_name_attr($params);
        }
        // 独立加载 component.php（未加载 template-inheritance.php）时的同款兜底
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

    function zpte_component_compile_handler($content, $params, $context, $directive)
    {
        $EOB = $context['EOB'];
        $tplDir = $context['tplDir'];
        $cacheDir = $context['cacheDir'];
        $tplName = zpte_component_parse_name($params);
        if ($tplName === '') {
            return '<!-- ZPTE ' . $directive . ': 缺少 name 属性 -->';
        }
        $deferSpec = null;
        $paramsNoDefer = zpte_component_extract_defer_spec($params, $deferSpec);
        if ($deferSpec !== null) {
            if (!function_exists('zpte_defer_compile_handler')) {
                Zpte::halt('组件 ' . $tplName . ' 使用 defer 需要加载 plugins/component-defer.php', true);
            }
            return zpte_defer_compile_handler($directive, $tplName, $paramsNoDefer, $content, $context, $deferSpec);
        }
        $cacheSpec = null;
        $paramsForAttrs = zpte_component_extract_cache_spec($params, $cacheSpec);
        if ($cacheSpec !== null && !zpte_component_is_static_body($content, $context['EOB'])) {
            Zpte::halt('组件 ' . $tplName . ' 使用 cache 时要求纯静态组件体（动态数据请通过 with/props 传入）', true);
        }
        $key = md5($directive . '|' . $tplName . '|' . $params);
        $attrsCode = zpte_component_parse_attrs($paramsForAttrs, $tplName);

        $heredocEnd = Zpte::staticIslandClose($EOB) . "\r\n";
        $heredocStart = Zpte::staticIslandOpen($EOB);
        // heredoc 接管契约（custom-loop 同构）：$content 是静态文本形态
        // （内层展开的代码已按"关+代码+重开"平衡嵌入），须以 heredoc 重开
        // 包住再关闭——EOB 终止/重开数量守恒，产物语法完整。
        // 键与帧由 begin/render 的 pending 栈 LIFO 配对——嵌套组件共用
        // 产物作用域变量会互相覆盖（$__zpte_key 被内层 begin 重写），
        // 故发射段不携带键传递，闭侧 render 无参渲染栈顶
        // cacheDir 只烘焙编译期字面量（管线编译期 context 可能为空串）——
        // 禁止引用产物作用域变量（$cacheDir 可被模板/全局污染，重定向
        // 组件缓存目录会突破引擎 H1 路径守护不变量）；空串的回退链在
        // zpte_component_render 运行时处理
        if ($cacheSpec !== null) {
            // v1.22.0 组件级缓存：站点唯一变量防嵌套覆写；命中零 begin/capture/render；未命中渲染后写回原始 HTML
            $vx = '$__zpte_c_' . substr(md5($key), 0, 10);
            $EOB = $context['EOB'];
            return $heredocEnd . "\r\n"
                . $vx . '_attrs = ' . $attrsCode . ';' . "\r\n"
                . $vx . '_spec = function_exists(\'zpte_component_cache_spec\') ? zpte_component_cache_spec('
                . zpte_component_compile_cache_expr($cacheSpec['cache'], '组件 cache 属性') . ', '
                . zpte_component_compile_cache_expr($cacheSpec['key'], '组件 cache-key 属性') . ', '
                . zpte_component_compile_cache_expr($cacheSpec['tags'], '组件 cache-tags 属性') . ', '
                . var_export($tplName, true) . ', ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ', ' . $vx . '_attrs, '
                . var_export(isset($context['tplFileName']) && $context['tplFileName'] !== '' ? (string)$context['tplFileName'] : $tplDir, true) . ', '
                . var_export(md5($content), true) . ') : false;' . "\r\n"
                . 'if (' . $vx . '_spec !== false && (' . $vx . '_hit = zpte_component_cache_fetch(' . $vx . '_spec)) !== false) {' . "\r\n"
                . 'echo ' . $vx . '_hit;' . "\r\n"
                . '} else {' . "\r\n"
                . $vx . '_guard = (' . $vx . '_spec !== false && function_exists(\'zpte_defer_queue_ids\')) ? zpte_defer_queue_ids() : null;' . "\r\n"
                . 'zpte_component_begin(' . var_export($key, true) . ', ' . var_export($tplName, true) . ', ' . $vx . '_attrs, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\r\n"
                . 'ob_start();' . "\r\n"
                . $heredocStart
                . $content . Zpte::staticIslandClose($EOB) . "\r\n"
                . $vx . '_body = ob_get_clean();' . "\r\n"
                . 'if (trim(' . $vx . '_body) !== \'\') { zpte_component_slot(\'_\', ' . $vx . '_body); }' . "\r\n"
                . $vx . '_html = zpte_component_emit_render();' . "\r\n"
                . 'if (function_exists(\'zpte_defer_inline_placeholders\')) { ' . $vx . '_html = zpte_defer_inline_placeholders(' . $vx . '_html, 0); }' . "\r\n"
                . 'if (' . $vx . '_guard !== null && function_exists(\'zpte_defer_cache_guard_check\')) { zpte_defer_cache_guard_check(' . $vx . '_guard, array(), ' . $vx . '_html); }' . "\r\n"
                . 'echo ' . $vx . '_html;' . "\r\n"
                . 'if (' . $vx . '_spec !== false && function_exists(\'zpte_component_cache_store\')) { zpte_component_cache_store(' . $vx . '_spec, ' . $vx . '_html); }' . "\r\n"
                . 'unset(' . $vx . '_attrs, ' . $vx . '_spec, ' . $vx . '_hit, ' . $vx . '_body, ' . $vx . '_html, ' . $vx . '_guard);' . "\r\n"
                . '}' . "\r\n"
                . $heredocStart;
        }
        return $heredocEnd . "\r\n" .
            'zpte_component_begin(' . var_export($key, true) . ', ' . var_export($tplName, true) . ', ' . $attrsCode . ', ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\r\n" .
            'ob_start();' . "\r\n" .
            $heredocStart .
            $content . Zpte::staticIslandClose($EOB) . "\r\n" .
            '$__zpte_body = ob_get_clean();' . "\r\n" .
            'if (trim($__zpte_body) !== \'\') { zpte_component_slot(\'_\', $__zpte_body); }' . "\r\n" .
            'zpte_component_render();' . "\r\n" .
            $heredocStart;
    }
}

if (!function_exists('zpte_component_parse_props')) {
    /**
     * 解析组件模板中的 <!--{props ...}--> 契约声明（带 1s 固定窗 memo）
     *
     * 语法（空白分隔多项）：
     *   title="未命名"           字符串默认值
     *   count:int="0"            类型 + 字面量默认值（int/float/bool/string 自动转换）
     *   tags:array               无值类型声明（array 默认 array()，其余默认 null）
     *   kind:required            必填（可组合如 id:int|required）
     *
     * @param string $tplPath 组件模板文件路径
     * @param string $tplName 组件模板名（诊断用）
     * @return array array('defaults' => array, 'types' => array, 'required' => array)
     */
    function zpte_component_parse_props($tplPath, $tplName)
    {
        static $memo = array();
        $st = @stat($tplPath);
        $key = $tplPath . '|' . ($st === false ? 'missing' : $st['mtime'] . '-' . $st['size'] . '-' . $st['ctime']);
        $now = microtime(true);
        if (isset($memo[$key]) && $now - $memo[$key]['t'] < 1.0) {
            return $memo[$key]['contract'];
        }
        $contract = array('defaults' => array(), 'types' => array(), 'required' => array());
        $declaredProps = array();
        $src = is_file($tplPath) ? (string)@file_get_contents($tplPath) : '';
        if ($src !== '') {
            // P1 修复：literal 块与模板注释内的 props 示例不视为契约（与静态依赖提取同口径）
            $litGuards = array();
            $src = Zpte::protectLiteralBlocks($src, $litGuards);
            $src = preg_replace('/<!--\{\*.*?\*\}-->/s', '', $src);
        }
        if ($src !== '' && preg_match_all('/<!--\{\s*props\s+(.*?)\s*-->/is', $src, $ms, PREG_SET_ORDER)) {
            foreach ($ms as $m) {
                $spec = trim($m[1]);
                if (!preg_match_all('/([A-Za-z_]\w*)(?::([a-zA-Z_|]+))?(?:\s*=\s*("([^"]*)"|\'([^\']*)\'))?/', $spec, $pairs, PREG_SET_ORDER)) {
                    continue;
                }
                foreach ($pairs as $p) {
                    $name = $p[1];
                    if (in_array(strtolower($name), array('name', 'key', 'with', 'only'), true)) {
                        zpte_component_prop_fail('组件 ' . $tplName . ' 的 props 声明含保留字 ' . $name . '（name/key/with/only 不可声明）');
                    }
                    if (isset($declaredProps[$name])) {
                        zpte_component_prop_fail('组件 ' . $tplName . ' 的 props 重复声明 ' . $name);
                    }
                    $declaredProps[$name] = true;
                    $mods = isset($p[2]) ? strtolower($p[2]) : '';
                    $modList = $mods === '' ? array() : explode('|', $mods);
                    if (in_array('required', $modList, true)) {
                        $contract['required'][$name] = true;
                    }
                    $types = array_diff($modList, array('required'));
                    $allowedTypes = array('int', 'float', 'bool', 'string', 'array', 'object', 'callable', 'scalar', 'numeric');
                    $unknownTypes = array_diff($types, $allowedTypes);
                    if (!empty($unknownTypes)) {
                        zpte_component_prop_fail('组件 ' . $tplName . ' 的 props.' . $name . ' 含未知类型 '
                            . implode('|', $unknownTypes) . '（合法类型：' . implode('|', $allowedTypes) . '）');
                    }
                    if (!empty($types)) {
                        $contract['types'][$name] = $types;
                    }
                    $hasVal = isset($p[3]) && $p[3] !== '';
                    $rawVal = $hasVal ? ($p[4] !== '' ? $p[4] : (isset($p[5]) ? $p[5] : '')) : null;
                    if (!$hasVal && in_array('required', $modList, true)) {
                        continue; // 必填无默认值
                    }
                    $contract['defaults'][$name] = zpte_component_coerce_prop_default($rawVal, $types, $tplName, $name);
                }
            }
        }
        if (count($memo) > 128) {
            $memo = array();
        }
        $memo[$key] = array('t' => $now, 'contract' => $contract);
        return $contract;
    }
}

if (!function_exists('zpte_component_coerce_prop_default')) {
    /** props 字面量默认值按声明类型转换 */
    function zpte_component_coerce_prop_default($rawVal, array $types, $tplName, $name)
    {
        if ($rawVal === null) {
            return in_array('array', $types, true) ? array() : null;
        }
        $primary = !empty($types) ? $types[0] : 'string';
        switch ($primary) {
            case 'int':
                return (int)$rawVal;
            case 'float':
                return (float)$rawVal;
            case 'bool':
                return in_array(strtolower($rawVal), array('1', 'true', 'yes', 'on'), true);
            case 'array':
                if ($rawVal === '') {
                    return array();
                }
                zpte_component_prop_fail('组件 ' . $tplName . ' 的 props.' . $name . ' 数组默认值仅支持留空（array()）');
                return array();
            default:
                return (string)$rawVal;
        }
    }
}

if (!function_exists('zpte_component_prop_fail')) {
    /** props 契约失败统一出口：异常模式抛 ZpteError（由 render catch 清理帧/OB），否则 halt */
    function zpte_component_prop_fail($msg)
    {
        $mode = Zpte::siteConfValue('tpl_error_mode');
        if ($mode === null && defined('ZPTE_ERROR_MODE')) {
            $mode = ZPTE_ERROR_MODE;
        }
        if ($mode === 'exception' && class_exists('ZpteError')) {
            throw new ZpteError($msg, 'ZPTE400', 'ZTE400', 0, '检查组件 props 声明与调用方传参');
        }
        Zpte::halt($msg, true);
    }
}

if (!function_exists('zpte_component_apply_props')) {
    /**
     * 渲染前应用 props 契约：默认值兜底（attrs 优先）→ 必填校验 → 类型校验
     */
    function zpte_component_apply_props($tplPath, $tplName, array $attrs)
    {
        $contract = zpte_component_parse_props($tplPath, $tplName);
        $merged = array_merge($contract['defaults'], $attrs);
        foreach ($contract['required'] as $req => $flag) {
            if (!array_key_exists($req, $merged) || $merged[$req] === null || $merged[$req] === '') {
                zpte_component_prop_fail('组件 ' . $tplName . ' 缺少必填属性 props.' . $req);
            }
        }
        foreach ($contract['types'] as $prop => $types) {
            if (!array_key_exists($prop, $merged) || $merged[$prop] === null) {
                continue;
            }
            $val = $merged[$prop];
            // P3 修复：k="v" 字面量对单一 int/float/bool 类型按默认值同一口径自动强转；
            // 非法字符串（如 count="abc"）不强转，落入下方类型校验明确报错；array/object 须用 with
            if (is_string($val) && count($types) === 1) {
                if ($types[0] === 'int' && preg_match('/^-?\d+$/', $val)) {
                    $val = (int)$val;
                    $merged[$prop] = $val;
                } elseif ($types[0] === 'float' && is_numeric($val)) {
                    $val = (float)$val;
                    $merged[$prop] = $val;
                } elseif ($types[0] === 'bool' && in_array(strtolower($val), array('1', '0', 'true', 'false', 'yes', 'no', 'on', 'off'), true)) {
                    $val = in_array(strtolower($val), array('1', 'true', 'yes', 'on'), true);
                    $merged[$prop] = $val;
                }
            }
            $ok = false;
            foreach ($types as $t) {
                switch ($t) {
                    case 'int': if (is_int($val)) {
                        $ok = true;
                    } break;
                    case 'float': if (is_float($val) || is_int($val)) {
                        $ok = true;
                    } break;
                    case 'bool': if (is_bool($val)) {
                        $ok = true;
                    } break;
                    case 'string': if (is_string($val)) {
                        $ok = true;
                    } break;
                    case 'array': if (is_array($val)) {
                        $ok = true;
                    } break;
                    case 'object': if (is_object($val)) {
                        $ok = true;
                    } break;
                    case 'callable': if (is_callable($val)) {
                        $ok = true;
                    } break;
                    case 'scalar': if (is_scalar($val)) {
                        $ok = true;
                    } break;
                    case 'numeric': if (is_numeric($val)) {
                        $ok = true;
                    } break;
                }
                if ($ok) {
                    break;
                }
            }
            if (!$ok) {
                zpte_component_prop_fail('组件 ' . $tplName . ' 的属性 props.' . $prop
                    . ' 类型不符（期望 ' . implode('|', $types) . '，实际 ' . gettype($val) . '）');
            }
        }
        return $merged;
    }
}

// props 契约声明指令：编译期校验保留字后零输出（组件模板与非组件上下文均为 no-op 输出）
Zpte::registerDirective('props', function ($content, $params, $context) {
    if (preg_match_all('/([A-Za-z_]\w*)(?::[a-zA-Z_|]+)?(?:\s*=\s*("[^"]*"|\'[^\']*\'))?/', $params, $pm)) {
        foreach ($pm[1] as $propName) {
            if (in_array(strtolower($propName), array('name', 'key', 'with', 'only'), true)) {
                zpte_component_prop_fail('props 声明含保留字 ' . $propName . '（name/key/with/only 不可声明）');
            }
        }
    }
    return '';
}, 'after');

Zpte::registerDirective('component', function ($content, $params, $context) {
    return zpte_component_compile_handler($content, $params, $context, 'component');
}, 'after');

Zpte::registerDirective('embed', function ($content, $params, $context) {
    return zpte_component_compile_handler($content, $params, $context, 'embed');
}, 'after');

// slot：双上下文运行时路由（捕获期 → pending；渲染期 → emit 帧）。
// heredoc 接管契约（custom-loop 同构）：$content 是静态文本形态，
// 重开 heredoc 包住再关闭，EOB 数量守恒——不得递归 parse（产物代码
// 会被二次编译损坏）。
// gate/close 门控形态：落点（emit 帧）已注入同名槽时 gate 返回 true
// 跳过整段渲染——默认内容惰性求值（默认分支含重指令/嵌套组件时
// 不再产生急切求值副作用）
Zpte::registerDirective('slot', function ($content, $params, $context) {
    $name = '_';
    if (preg_match('/(?<![A-Za-z0-9_\-\'\"])name\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $params, $m)) {
        // 组序：m[1]=含引号整体、m[2]=双引号内容、m[3]=单引号内容
        $name = trim(isset($m[1][0]) && $m[1][0] === '"' ? $m[2] : (isset($m[3]) ? $m[3] : ''));
    }
    $EOB = $context['EOB'];
    return Zpte::staticIslandClose($EOB) . "\r\n" .
        'if (!zpte_component_slot_gate(' . var_export($name, true) . ')) {' . "\r\n" .
        'ob_start();' . "\r\n" .
        Zpte::staticIslandOpen($EOB) .
        $content . Zpte::staticIslandClose($EOB) . "\r\n" .
        'zpte_component_slot_close(' . var_export($name, true) . ');' . "\r\n" .
        '}' . Zpte::staticIslandOpen($EOB);
}, 'after');
