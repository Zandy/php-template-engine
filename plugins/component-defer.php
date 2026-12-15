<?php
/**
 * 组件延迟交付与流式队列插件（v1.22.0）
 *
 * 语法：<!--{component name="slow.htm" defer}--><!--{/component}-->（无值等同 defer="append"）
 * 模式：append（默认，零 JS 顺序分块）；script / event / esi 见后续批次。
 *
 * 生命周期红线：
 * - 流实例 owner token 上下文：stream()/outStream() 存活期间 shutdown 自动 flush 恒为 no-op；
 * - 每次 yield 前挂起流上下文（防两次迭代间宿主渲染其他模板造成交叉污染）；
 * - 捕获帧快照经 zpte_component_frame_take() 取出，渲染时重锚当前 obLevel；
 * - 嵌套 defer 先登记父占位再捕获默认槽；64 层深度上限防自引用死循环。
 */

if (!function_exists('zpte_defer_state')) {
    /** 插件运行态（流栈 / 各流队列 / 非流队列 / ID 序号 / autoFlush） */
    function &zpte_defer_state()
    {
        static $state = array(
            'streamStack' => array(),
            'queues' => array(),
            'manualQueue' => array(),
            'seq' => 0,
            'autoFlush' => true,
        );
        return $state;
    }
}

if (!function_exists('zpte_defer_begin_stream')) {
    function zpte_defer_begin_stream()
    {
        $st = &zpte_defer_state();
        $id = 's' . (++$st['seq']) . '_' . substr(md5(uniqid('', true)), 0, 8);
        $st['queues'][$id] = array();
        $st['streamStack'][] = $id;
        return $id;
    }
}

if (!function_exists('zpte_defer_suspend_stream')) {
    function zpte_defer_suspend_stream($id)
    {
        $st = &zpte_defer_state();
        $st['streamStack'] = array_values(array_filter($st['streamStack'], function ($v) use ($id) {
            return $v !== $id;
        }));
    }
}

if (!function_exists('zpte_defer_resume_stream')) {
    function zpte_defer_resume_stream($id)
    {
        $st = &zpte_defer_state();
        if (isset($st['queues'][$id])) {
            $st['streamStack'][] = $id;
        }
    }
}

if (!function_exists('zpte_defer_end_stream')) {
    function zpte_defer_end_stream($id, $discard = true)
    {
        $st = &zpte_defer_state();
        if ($discard) {
            unset($st['queues'][$id]);
        }
        zpte_defer_suspend_stream($id);
    }
}

if (!function_exists('zpte_defer_reset')) {
    /** 长驻进程请求边界清理全部队列与流栈 */
    function zpte_defer_reset()
    {
        $st = &zpte_defer_state();
        $st['streamStack'] = array();
        $st['queues'] = array();
        $st['manualQueue'] = array();
    }
}

if (!function_exists('zpte_defer_set_auto_flush')) {
    function zpte_defer_set_auto_flush($bool)
    {
        $st = &zpte_defer_state();
        $st['autoFlush'] = (bool)$bool;
    }
}

if (!function_exists('zpte_defer_compile_handler')) {
    /**
     * defer 组件编译处理器（支持 cache+defer：命中内联，未命中入队延迟渲染并回填缓存）
     */
    function zpte_defer_compile_handler($directive, $tplName, $params, $content, $context, array $deferSpec)
    {
        $mode = $deferSpec['mode'];
        if (!in_array($mode, array('append'), true)) {
            Zpte::halt('组件 ' . $tplName . ' 的 defer 模式 ' . $mode . ' 在当前版本未启用（支持 append）', true);
        }
        $EOB = $context['EOB'];
        $tplDir = $context['tplDir'];
        $cacheDir = $context['cacheDir'];
        $key = md5($directive . '|defer|' . $tplName . '|' . $params);
        $cacheSpec = null;
        $paramsForAttrs = zpte_component_extract_cache_spec($params, $cacheSpec);
        if ($cacheSpec !== null && !zpte_component_is_static_body($content, $EOB)) {
            Zpte::halt('组件 ' . $tplName . ' 使用 cache 时要求纯静态组件体（动态数据请通过 with/props 传入）', true);
        }
        $attrsCode = zpte_component_parse_attrs($paramsForAttrs, $tplName);
        $vx = '$__zpte_d_' . substr(md5($key), 0, 10);
        $heredocEnd = Zpte::staticIslandClose($EOB) . "\r\n";
        $heredocStart = Zpte::staticIslandOpen($EOB);
        $consumerTpl = isset($context['tplFileName']) && $context['tplFileName'] !== '' ? (string)$context['tplFileName'] : $tplDir;
        $bodyHash = md5($content);

        $specCode = 'false';
        if ($cacheSpec !== null) {
            $specCode = 'zpte_component_cache_spec('
                . zpte_component_compile_cache_expr($cacheSpec['cache'], '组件 cache 属性') . ', '
                . zpte_component_compile_cache_expr($cacheSpec['key'], '组件 cache-key 属性') . ', '
                . zpte_component_compile_cache_expr($cacheSpec['tags'], '组件 cache-tags 属性') . ', '
                . var_export($tplName, true) . ', ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ', ' . $vx . '_attrs, '
                . var_export($consumerTpl, true) . ', ' . var_export($bodyHash, true) . ')';
        }

        return $heredocEnd . "\r\n"
            . $vx . '_attrs = ' . $attrsCode . ";\r\n"
            . $vx . '_spec = ' . $specCode . ";\r\n"
            . 'if (' . $vx . '_spec !== false && (' . $vx . '_hit = zpte_component_cache_fetch(' . $vx . '_spec)) !== false) {' . "\r\n"
            . 'echo ' . $vx . '_hit;' . "\r\n"
            . '} else {' . "\r\n"
            // 先登记父占位（拓扑顺序），再捕获默认槽
            . $vx . '_id = zpte_defer_enqueue_placeholder(' . var_export($mode, true) . ');' . "\r\n"
            . 'echo \'<!--zpte-defer:\' . ' . $vx . '_id . \'-->\';' . "\r\n"
            . 'zpte_component_begin(' . var_export($key, true) . ', ' . var_export($tplName, true) . ', ' . $vx . '_attrs, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\r\n"
            . 'ob_start();' . "\r\n"
            . $heredocStart
            . $content . Zpte::staticIslandClose($EOB) . "\r\n"
            . $vx . '_body = ob_get_clean();' . "\r\n"
            . 'if (trim(' . $vx . '_body) !== \'\') { zpte_component_slot(\'_\', ' . $vx . '_body); }' . "\r\n"
            . 'zpte_defer_seal_placeholder(' . $vx . '_id, ' . $vx . '_spec);' . "\r\n"
            . 'unset(' . $vx . '_attrs, ' . $vx . '_spec, ' . $vx . '_hit, ' . $vx . '_body);' . "\r\n"
            . '}' . "\r\n"
            . $heredocStart;
    }
}

if (!function_exists('zpte_defer_enqueue_placeholder')) {
    /** 登记占位并入当前流队列（返回请求内唯一 ID） */
    function zpte_defer_enqueue_placeholder($mode)
    {
        $st = &zpte_defer_state();
        $id = 'd' . (++$st['seq']);
        $cur = count($st['streamStack']) > 0 ? $st['streamStack'][count($st['streamStack']) - 1] : null;
        $item = array('id' => $id, 'mode' => $mode, 'frame' => null, 'cacheSpec' => false);
        if ($cur !== null) {
            $st['queues'][$cur][] = $item;
        } else {
            $st['manualQueue'][] = $item;
        }
        return $id;
    }
}

if (!function_exists('zpte_defer_seal_placeholder')) {
    /** 槽捕获完成后按 id 精确取走 pending 帧快照并回填到对应队列项（槽内嵌套 defer 时子项在后，严禁用队尾索引） */
    function zpte_defer_seal_placeholder($id, $cacheSpec = false)
    {
        $frame = zpte_component_frame_take();
        $st = &zpte_defer_state();
        $cur = count($st['streamStack']) > 0 ? $st['streamStack'][count($st['streamStack']) - 1] : null;
        $queue = &$st['manualQueue'];
        if ($cur !== null) {
            $queue = &$st['queues'][$cur];
        }
        foreach ($queue as $k => $item) {
            if ($item['id'] === $id) {
                $queue[$k]['frame'] = $frame;
                $queue[$k]['cacheSpec'] = $cacheSpec;
                return;
            }
        }
        Zpte::halt('延迟组件占位登记缺失：' . $id, true);
    }
}


if (!function_exists('zpte_defer_dequeue')) {
    /** 从指定流队列取出一项（FIFO） */
    function zpte_defer_dequeue($streamId)
    {
        $st = &zpte_defer_state();
        if (!isset($st['queues'][$streamId]) || count($st['queues'][$streamId]) === 0) {
            return null;
        }
        return array_shift($st['queues'][$streamId]);
    }
}

if (!function_exists('zpte_defer_inline_placeholders')) {
    /** 将 HTML 中的子 defer 占位从当前流队列（非流式回退 manualQueue）取出并内联递归渲染 */
    function zpte_defer_inline_placeholders($html, $depth = 0)
    {
        if (strpos($html, '<!--zpte-defer:') === false) {
            return $html;
        }
        $st = &zpte_defer_state();
        $cur = count($st['streamStack']) > 0 ? $st['streamStack'][count($st['streamStack']) - 1] : null;
        return preg_replace_callback('/<!--zpte-defer:(d\d+)-->/', function ($m) use (&$st, $cur, $depth) {
            $queue = &$st['manualQueue'];
            if ($cur !== null) {
                if (!isset($st['queues'][$cur])) {
                    return $m[0];
                }
                $queue = &$st['queues'][$cur];
            }
            $target = null;
            foreach ($queue as $k => $child) {
                if ($child['id'] === $m[1]) {
                    $target = $child;
                    unset($queue[$k]);
                    $queue = array_values($queue);
                    break;
                }
            }
            if ($target === null) {
                return $m[0];
            }
            return zpte_defer_render_item($target, $depth + 1);
        }, $html);
    }
}


if (!function_exists('zpte_defer_render_item')) {
    /** 渲染队列项（重锚 OB 层级 → 内联子 defer 占位 → 回填完整组件缓存，64 层上限） */
    function zpte_defer_render_item(array $item, $depth = 0)
    {
        if ($depth > 64) {
            Zpte::halt('延迟组件嵌套深度超限（64 层）——疑似自引用死循环', true);
        }
        if (!is_array($item['frame'])) {
            Zpte::halt('延迟组件帧快照缺失', true);
        }
        $html = zpte_component_emit_frame_render($item['frame']);
        // P2 修复：先内联子 defer 占位，再写入组件缓存（防缓存残缺死占位导致命中丢内容）
        $html = zpte_defer_inline_placeholders($html, $depth);
        if ($item['cacheSpec'] !== false) {
            zpte_component_cache_store($item['cacheSpec'], $html);
        }
        return $html;
    }
}


if (!function_exists('zpte_defer_flush')) {
    /** 非流式手动队列冲刷（流存活期间拒绝输出，防交叉倾倒） */
    function zpte_defer_flush()
    {
        $st = &zpte_defer_state();
        if (count($st['streamStack']) > 0) {
            return;
        }
        while (count($st['manualQueue']) > 0) {
            $item = array_shift($st['manualQueue']);
            echo zpte_defer_render_item($item);
        }
    }
}

if (!function_exists('zpte_defer_shutdown')) {
    function zpte_defer_shutdown()
    {
        $st = &zpte_defer_state();
        if ($st['autoFlush']) {
            zpte_defer_flush();
        }
        zpte_defer_reset();
    }
}
register_shutdown_function('zpte_defer_shutdown');
