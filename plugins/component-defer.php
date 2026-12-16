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
            'streamFlags' => array(),
            'manualQueue' => array(),
            'depthStack' => array(),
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
        $st['streamFlags'][$id] = array('hasEvent' => false, 'allowEvent' => null);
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
        // 正常路径循环结束队列已空，同样必须释放，防长驻进程逐流累积空数组
        unset($st['queues'][$id]);
        unset($st['streamFlags'][$id]);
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
        $st['streamFlags'] = array();
        $st['manualQueue'] = array();
        $st['depthStack'] = array();
    }
}

if (!function_exists('zpte_defer_set_auto_flush')) {
    function zpte_defer_set_auto_flush($bool)
    {
        $st = &zpte_defer_state();
        $st['autoFlush'] = (bool)$bool;
    }
}

if (!function_exists('zpte_defer_in_stream')) {
    /** 当前是否处于流式捕获上下文 */
    function zpte_defer_in_stream()
    {
        $st = &zpte_defer_state();
        return count($st['streamStack']) > 0;
    }
}

if (!function_exists('zpte_defer_set_stream_allow_event')) {
    /** 首屏校验完成后锁定本流是否允许 event 帧（null=首屏捕获期尚未判定） */
    function zpte_defer_set_stream_allow_event($id, $allow)
    {
        $st = &zpte_defer_state();
        if (isset($st['streamFlags'][$id])) {
            $st['streamFlags'][$id]['allowEvent'] = (bool)$allow;
        }
    }
}

if (!function_exists('zpte_defer_event_allowed')) {
    /** 阶段 2 嵌套 event 只允许进入已验证的纯 event 流 */
    function zpte_defer_event_allowed($id)
    {
        $st = &zpte_defer_state();
        return !isset($st['streamFlags'][$id]) || $st['streamFlags'][$id]['allowEvent'] !== false;
    }
}

if (!function_exists('zpte_defer_queue_ids')) {
    /** 当前流（非流式回退 manualQueue）的 defer ID 集合 */
    function zpte_defer_queue_ids()
    {
        $st = &zpte_defer_state();
        $cur = count($st['streamStack']) > 0 ? $st['streamStack'][count($st['streamStack']) - 1] : null;
        $queue = $cur !== null && isset($st['queues'][$cur]) ? $st['queues'][$cur] : $st['manualQueue'];
        $ids = array();
        foreach ($queue as $item) {
            if (isset($item['id'])) {
                $ids[$item['id']] = true;
            }
        }
        return $ids;
    }
}

if (!function_exists('zpte_defer_cache_guard_check')) {
    /**
     * 缓存写入前校验本次组件新产生的子 defer：
     * append 已内联的可缓存；script/event 等未闭合项、带 sig 的 ESI 签名 include
     * 无法形成请求无关缓存（签名会过期），明确拒绝；无签名静态注释不误伤。
     */
    function zpte_defer_cache_guard_check(array $beforeIds, array $nestedIds, $html)
    {
        if (preg_match('/<!--esi:include\s+src="[^"]*sig=[0-9a-f]{64}/', $html)) {
            Zpte::halt('缓存组件含 defer="esi" 子项，签名会过期，无法生成请求无关缓存', true);
        }
        if (strpos($html, '<!--zpte-defer:') !== false || strpos($html, '<div id="zpte-defer-') !== false) {
            Zpte::halt('缓存组件含未闭合 defer 占位，无法生成请求无关缓存', true);
        }
        $st = &zpte_defer_state();
        $cur = count($st['streamStack']) > 0 ? $st['streamStack'][count($st['streamStack']) - 1] : null;
        $queue = $cur !== null && isset($st['queues'][$cur]) ? $st['queues'][$cur] : $st['manualQueue'];
        foreach ($queue as $child) {
            if (!isset($child['id'])) {
                continue;
            }
            $isNew = !isset($beforeIds[$child['id']]) || in_array($child['id'], $nestedIds, true);
            if ($isNew && (isset($child['mode']) ? $child['mode'] : 'append') !== 'append') {
                Zpte::halt('缓存组件骨架含非 append 子 defer，无法生成请求无关缓存', true);
            }
        }
    }
}

if (!function_exists('zpte_defer_event_child_guard')) {
    /** event 父项只允许 append（已内联）/event 子项；script 子项禁止作为裸块混入 SSE/JSONL */
    function zpte_defer_event_child_guard(array $beforeIds, array $nestedIds)
    {
        $st = &zpte_defer_state();
        $cur = count($st['streamStack']) > 0 ? $st['streamStack'][count($st['streamStack']) - 1] : null;
        $queue = $cur !== null && isset($st['queues'][$cur]) ? $st['queues'][$cur] : $st['manualQueue'];
        foreach ($queue as $child) {
            if (!isset($child['id'])) {
                continue;
            }
            $isNew = !isset($beforeIds[$child['id']]) || in_array($child['id'], $nestedIds, true);
            if ($isNew && (isset($child['mode']) ? $child['mode'] : 'append') === 'script') {
                Zpte::halt('event 组件骨架含 script 子 defer，禁止非事件帧混入 SSE/JSONL', true);
            }
        }
    }
}

if (!function_exists('zpte_defer_cached_hit')) {
    /** 缓存命中按交付模式保持与未命中一致的协议边界 */
    function zpte_defer_cached_hit($mode, $html)
    {
        if ($mode === 'event') {
            if (!zpte_defer_in_stream()) {
                Zpte::halt('defer="event" 仅支持 stream() 独立 SSE 端点（options[\'emitHead\'] => false），不支持非流式渲染', true);
            }
            zpte_defer_enqueue_cached('event', $html);
            return '';
        }
        if ($mode === 'script' && Zpte::siteConfValue('tpl_defer_allow_script') !== true) {
            return '<!--zpte-defer-disabled:cache-->';
        }
        return (string)$html;
    }
}

if (!function_exists('zpte_defer_enqueue_cached')) {
    /** 缓存命中的延迟组件按协议包装入队（event 模式命中时保持首屏为空、阶段 2 输出合法 SSE 帧） */
    function zpte_defer_enqueue_cached($mode, $html)
    {
        $st = &zpte_defer_state();
        $id = 'd' . (++$st['seq']);
        $item = array('id' => $id, 'mode' => $mode, 'frame' => null, 'cacheSpec' => false, 'cachedHtml' => (string)$html);
        if (count($st['streamStack']) > 0) {
            $cur = $st['streamStack'][count($st['streamStack']) - 1];
            if ($mode === 'event' && !zpte_defer_event_allowed($cur)) {
                Zpte::halt('defer="event" 禁止混入普通 HTML 流（仅支持独立 event 端点）', true);
            }
            $st['queues'][$cur][] = $item;
            if ($mode === 'event') {
                $st['streamFlags'][$cur]['hasEvent'] = true;
            }
        } else {
            $st['manualQueue'][] = $item;
        }
        return $id;
    }
}

if (!function_exists('zpte_defer_stream_has_event')) {
    function zpte_defer_stream_has_event($id)
    {
        $st = &zpte_defer_state();
        return !empty($st['streamFlags'][$id]['hasEvent']);
    }
}

if (!function_exists('zpte_defer_sign_esi_params')) {
    /** ESI 参数 HMAC-SHA256 签名（含 exp 过期时间戳） */
    function zpte_defer_sign_esi_params(array $params, $secret, $ttl)
    {
        $params['exp'] = time() + (int)$ttl;
        ksort($params);
        $params['sig'] = hash_hmac('sha256', http_build_query($params, '', '&'), (string)$secret);
        return $params;
    }
}

if (!function_exists('zpte_defer_verify_esi_params')) {
    /** ESI 参数验签：校验签名、exp 未过期、可选模板白名单回调；通过返回参数数组，否则 false */
    function zpte_defer_verify_esi_params(array $query, $secret, $allowTpl = null)
    {
        if (!isset($query['sig']) || !is_string($query['sig']) || !isset($query['exp']) || !is_numeric($query['exp'])) {
            return false;
        }
        if ((int)$query['exp'] < time()) {
            return false;
        }
        $sig = $query['sig'];
        unset($query['sig']);
        ksort($query);
        $expected = hash_hmac('sha256', http_build_query($query, '', '&'), (string)$secret);
        if (!hash_equals($expected, $sig)) {
            return false;
        }
        if ($allowTpl !== null) {
            if (!isset($query['tpl']) || !is_string($query['tpl'])) {
                return false;
            }
            try {
                if (!call_user_func($allowTpl, $query['tpl'])) {
                    return false;
                }
            } catch (Exception $e) {
                return false;
            }
        }
        return $query;
    }
}

if (!function_exists('zpte_defer_compile_handler')) {
    /**
     * defer 组件编译处理器（支持 cache+defer：命中内联，未命中入队延迟渲染并回填缓存）
     */
    function zpte_defer_compile_handler($directive, $tplName, $params, $content, $context, array $deferSpec)
    {
        $mode = $deferSpec['mode'];
        if (!in_array($mode, array('append', 'script', 'event', 'esi'), true)) {
            Zpte::halt('组件 ' . $tplName . ' 的 defer 模式 ' . $mode . ' 未知（支持 append/script/event/esi）', true);
        }
        $EOB = $context['EOB'];
        $tplDir = $context['tplDir'];
        $cacheDir = $context['cacheDir'];
        $key = md5($directive . '|defer|' . $tplName . '|' . $params);
        $cacheSpec = null;
        $paramsForAttrs = zpte_component_extract_cache_spec($params, $cacheSpec);
        if ($mode === 'esi' && $cacheSpec !== null) {
            Zpte::halt('组件 ' . $tplName . ' 的 defer="esi" 不支持 cache（边缘缓存由 CDN 承担）', true);
        }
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

        if ($mode === 'esi') {
            // ESI 边缘并发：阶段 1 直接输出签名 include 注释，源站零入队零骨架渲染
            return $heredocEnd . "\r\n"
                . 'if (!function_exists(\'zpte_defer_sign_esi_params\')) { Zpte::halt('
                . var_export('组件 ' . $tplName . ' 的 ESI 编译产物需要加载 plugins/component-defer.php', true) . ', true); }' . "\r\n"
                . $vx . '_attrs = ' . $attrsCode . ";\r\n"
                . $vx . '_secret = Zpte::siteConfValue(\'tpl_defer_secret\');' . "\r\n"
                . 'if (!is_string(' . $vx . '_secret) || ' . $vx . '_secret === \'\') { Zpte::halt('
                . var_export('组件 ' . $tplName . ' 使用 defer="esi" 需要配置 siteConf.tpl_defer_secret', true) . ', true); }' . "\r\n"
                . $vx . '_base = Zpte::siteConfValue(\'tpl_defer_esi_base\');' . "\r\n"
                . $vx . '_ttl = (int)Zpte::siteConfValue(\'tpl_defer_esi_ttl\');' . "\r\n"
                . 'echo \'<!--esi:include src="\' . htmlspecialchars((is_string(' . $vx . '_base) && ' . $vx . '_base !== \'\' ? ' . $vx . '_base : \'/_zpte/esi\')'
                . ' . \'?\' . http_build_query(zpte_defer_sign_esi_params(array_merge(' . $vx . '_attrs, array(\'tpl\' => ' . var_export($tplName, true) . ')), '
                . $vx . '_secret, ' . $vx . '_ttl > 0 ? ' . $vx . '_ttl' . ' : 60), \'\', \'&\'), ENT_QUOTES, \'UTF-8\') . \'"-->\';' . "\r\n"
                . 'unset(' . $vx . '_attrs, ' . $vx . '_secret, ' . $vx . '_base, ' . $vx . '_ttl);' . "\r\n"
                . $heredocStart;
        }
        return $heredocEnd . "\r\n"
            . 'if (!function_exists(\'zpte_defer_enqueue_placeholder\')) { Zpte::halt('
            . var_export('组件 ' . $tplName . ' 的延迟编译产物需要加载 plugins/component-defer.php', true) . ', true); }' . "\r\n"
            . $vx . '_attrs = ' . $attrsCode . ";\r\n"
            . $vx . '_spec = ' . $specCode . ";\r\n"
            . 'if (' . $vx . '_spec !== false && (' . $vx . '_hit = zpte_component_cache_fetch(' . $vx . '_spec)) !== false) {' . "\r\n"
            . 'echo zpte_defer_cached_hit(' . var_export($mode, true) . ', ' . $vx . '_hit);' . "\r\n"
            . '} else {' . "\r\n"
            . $vx . '_id = zpte_defer_enqueue_placeholder(' . var_export($mode, true) . ');' . "\r\n"
            . ($mode === 'script'
                ? 'echo \'<div id="zpte-defer-\' . ' . $vx . '_id . \'">\';' . "\r\n"
                : ($mode === 'event' ? '' : 'echo \'<!--zpte-defer:\' . ' . $vx . '_id . \'-->\';' . "\r\n"))
            . 'zpte_component_begin(' . var_export($key, true) . ', ' . var_export($tplName, true) . ', ' . $vx . '_attrs, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\r\n"
            . 'ob_start();' . "\r\n"
            . $heredocStart
            . $content . Zpte::staticIslandClose($EOB) . "\r\n"
            . $vx . '_body = ob_get_clean();' . "\r\n"
            . ($mode === 'script' ? 'echo ' . $vx . '_body . \'</div>\';' . "\r\n" : '')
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
        $depth = count($st['depthStack']) > 0 ? $st['depthStack'][count($st['depthStack']) - 1] + 1 : 0;
        $item = array('id' => $id, 'mode' => $mode, 'frame' => null, 'cacheSpec' => false, 'cacheChildren' => array(), 'depth' => $depth);
        if ($cur !== null) {
            if ($mode === 'event' && !zpte_defer_event_allowed($cur)) {
                Zpte::halt('defer="event" 禁止混入普通 HTML 流（仅支持独立 event 端点）', true);
            }
            $st['queues'][$cur][] = $item;
            if ($mode === 'event') {
                $st['streamFlags'][$cur]['hasEvent'] = true;
            }
        } else {
            if ($mode === 'event') {
                Zpte::halt('defer="event" 仅支持 stream() 独立 SSE 端点（options[\'emitHead\'] => false），不支持非流式渲染', true);
            }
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
                // seal 时位于父项之后的队列项均在其 consumer 槽捕获期产生
                $children = array();
                for ($j = $k + 1; $j < count($queue); $j++) {
                    if (isset($queue[$j]['id'])) {
                        $children[] = $queue[$j]['id'];
                    }
                }
                $queue[$k]['cacheChildren'] = $children;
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
        // 仅内联注释占位；script 模式子占位 <div id="zpte-defer-ID"> 保留给阶段 2 回填脚本按 id 替换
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
        if ($depth === 0 && isset($item['depth'])) {
            $depth = (int)$item['depth'];
        }
        if ($depth > 64) {
            Zpte::halt('延迟组件嵌套深度超限（64 层）——疑似自引用死循环', true);
        }
        $beforeIds = array();
        $nestedIds = isset($item['cacheChildren']) && is_array($item['cacheChildren'])
            ? $item['cacheChildren'] : array();
        if (isset($item['cachedHtml'])) {
            $html = (string)$item['cachedHtml'];
        } elseif (!is_array($item['frame'])) {
            Zpte::halt('延迟组件帧快照缺失', true);
        } else {
            $beforeIds = function_exists('zpte_defer_queue_ids') ? zpte_defer_queue_ids() : array();
            $st = &zpte_defer_state();
            $st['depthStack'][] = $depth;
            try {
                $html = zpte_component_emit_frame_render($item['frame']);
            } finally {
                array_pop($st['depthStack']);
            }
            // 先内联子 defer 占位，再写入组件缓存（防缓存残缺死占位导致命中丢内容）
            $html = zpte_defer_inline_placeholders($html, $depth);
            if ($item['cacheSpec'] !== false) {
                if (function_exists('zpte_defer_cache_guard_check')) {
                    zpte_defer_cache_guard_check($beforeIds, $nestedIds, $html);
                }
                zpte_component_cache_store($item['cacheSpec'], $html);
            }
        }
        $mode = isset($item['mode']) ? $item['mode'] : 'append';
        if ($mode === 'event' && function_exists('zpte_defer_event_child_guard')) {
            zpte_defer_event_child_guard($beforeIds, $nestedIds);
        }
        if ($mode === 'script') {
            // 运行时显式开关：旧产物在关闭配置后不得输出脚本
            if (Zpte::siteConfValue('tpl_defer_allow_script') !== true) {
                return '<!--zpte-defer-disabled:' . $item['id'] . '-->';
            }
            // 仅用四个 HEX 旗标，禁用 JSON_UNESCAPED_UNICODE（防 5.6/7.0 U+2028/U+2029 脚本语法错误）
            $json = json_encode($html, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            if ($json === false) {
                return '<!--zpte-defer-error:' . $item['id'] . '-->';
            }
            $nonce = Zpte::siteConfValue('tpl_defer_csp_nonce');
            $nonceAttr = is_string($nonce) && $nonce !== '' ? ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') . '"' : '';
            $domId = 'zpte-defer-' . $item['id'];
            return '<script' . $nonceAttr . '>(function(){var e=document.getElementById("' . $domId . '");if(e){e.outerHTML=' . $json . ';}})();</script>';
        }
        if ($mode === 'event') {
            $payload = json_encode(array('id' => $item['id'], 'html' => $html), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
            if (Zpte::siteConfValue('tpl_defer_event_format') === 'jsonl') {
                return ($payload === false ? '{"error":true}' : $payload) . "\n";
            }
            if ($payload === false) {
                return 'id: ' . $item['id'] . "\nevent: zpte-error\ndata: {}\n\n";
            }
            return 'id: ' . $item['id'] . "\ndata: " . $payload . "\n\n";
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
