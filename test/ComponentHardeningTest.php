<?php
/**
 * v1.22.0 组件缓存与流式延迟复核加固测试
 *
 * 每个用例针对独立复核发现的实际回归：四形态静态判据、旧属性兼容、
 * 标签失效、缓存摘要与存储钩子、阶段 2 流上下文和协议边界。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/fragment-cache.php';
require_once __DIR__ . '/../plugins/component.php';
require_once __DIR__ . '/../plugins/component-defer.php';

class ComponentHardeningTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_harden_');
        $GLOBALS['siteConf'] = $this->conf();
    }

    private function conf(array $extra = array())
    {
        return array_merge(array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tplDir' => $this->root . 'tpl/',
        ), $extra);
    }

    private function bootCode(array $extra = array(), $withDefer = true, $withFragment = true)
    {
        return 'chdir(' . var_export(self::baseDir(), true) . ');'
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ';'
            . ($withFragment ? 'require_once ' . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ';' : '')
            . 'require_once ' . var_export(self::baseDir() . '/plugins/component.php', true) . ';'
            . ($withDefer ? 'require_once ' . var_export(self::baseDir() . '/plugins/component-defer.php', true) . ';' : '')
            . '$GLOBALS["siteConf"] = ' . var_export($this->conf($extra), true) . ';';
    }

    private function runCode($code, &$rc = 0)
    {
        $file = tempnam(sys_get_temp_dir(), 'zpte_harden_');
        file_put_contents($file, "<?php\n" . $code);
        $out = self::runScriptFile($file, array(), $rc);
        @unlink($file);
        return $out;
    }

    private function renderSub($tpl, array $extra = array(), &$rc = 0, $withDefer = true, $withFragment = true)
    {
        return $this->runCode($this->bootCode($extra, $withDefer, $withFragment)
            . 'echo Zpte::outString(' . var_export($tpl, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', '
            . var_export($this->root . 'cache/', true) . ');', $rc);
    }

    private function assertHalt($code, $needle, $message)
    {
        $out = $this->runCode($code, $rc);
        $this->assertTrue($rc !== 0 && strpos($out, $needle) !== false,
            $message, 'exit=' . $rc . '；输出=' . trim($out));
    }

    public function run()
    {
        self::writeTemplate($this->root, 'sk.htm', '<SK><!--{slot}--><!--{/slot}--></SK>');

        // ① 无 $ 的动态节点在四形态均不得绕过纯静态体约束
        foreach (array('quote', 'heredoc', 'nowdoc', 'native') as $form) {
            $tpl = 'p_dyn_nodollar_' . $form . '.htm';
            self::writeTemplate($this->root, $tpl,
                '<!--{component name="sk.htm" cache="60"}-->{echo mt_rand(100000, 999999)}<!--{/component}-->');
            $this->assertHalt($this->bootCode(array('tpl_product_syntax' => $form))
                . 'Zpte::outString(' . var_export($tpl, true) . ', ' . var_export($this->root . 'tpl/', true) . ', '
                . var_export($this->root . 'cache/', true) . ');', '纯静态',
                "形态 {$form}：无 \$ 的动态 echo 组件体写 cache 必须 halt");
        }

        // ② 合法静态 <?xml、裸 $ 与 ${name} 在四形态均放行且可命中缓存
        foreach (array('quote', 'heredoc', 'nowdoc', 'native') as $form) {
            $tpl = 'p_static_chars_' . $form . '.htm';
            self::writeTemplate($this->root, $tpl,
                '<!--{component name="sk.htm" cache="60"}--><?xml version="1.0"?> price $foo ${bar}<!--{/component}-->');
            $expected = '<SK><?xml version="1.0"?> price $foo ${bar}</SK>';
            $one = $this->renderSub($tpl, array('tpl_product_syntax' => $form), $rcOne);
            $two = $this->renderSub($tpl, array('tpl_product_syntax' => $form), $rcTwo);
            $this->assertTrue($rcOne === 0 && $rcTwo === 0 && $one === $expected && $two === $expected,
                "形态 {$form}：合法静态字符放行且二次命中一致",
                'one=' . trim($one) . '；two=' . trim($two));
        }

        // ③ 非功能取值继续作为旧组件自定义属性传递，不被新语法抢占
        self::writeTemplate($this->root, 'prop_cache.htm', '[cache={$cache}]');
        self::writeTemplate($this->root, 'p_prop_cache.htm',
            '<!--{component name="prop_cache.htm" cache="off"}--><!--{/component}-->');
        $propCache = $this->renderSub('p_prop_cache.htm', array(), $rcPropCache);
        $this->assertEquals('[cache=off]', $propCache, '旧 cache="off" 自定义属性保持原语义');

        self::writeTemplate($this->root, 'prop_defer.htm', '[defer={$defer}]');
        self::writeTemplate($this->root, 'p_prop_defer.htm',
            '<!--{component name="prop_defer.htm" defer="lazy"}--><!--{/component}-->');
        $propDefer = $this->renderSub('p_prop_defer.htm', array(), $rcPropDefer);
        $this->assertEquals('[defer=lazy]', $propDefer, '旧 defer="lazy" 自定义属性保持原语义');

        // ④ 修改 cache-tags 必须形成新缓存条目，新标签可立即清理
        self::writeTemplate($this->root, 'tagged_h.htm', '<!--{tagprobe}-->TAG');
        $tagProbe = $this->root . 'tag.count';
        $tagBoot = $this->bootCode();
        $register = 'Zpte::registerDirective("tagprobe", function ($c, $p, $ctx) {'
            . 'return Zpte::staticIslandClose($ctx["EOB"]) . '
            . var_export('file_put_contents(' . var_export($tagProbe, true) . ', "1\\n", FILE_APPEND);', true)
            . ' . Zpte::staticIslandOpen($ctx["EOB"]); }, "after");';
        self::writeTemplate($this->root, 'p_tag_change.htm',
            '<!--{component name="tagged_h.htm" cache="60" cache-tags="tagA"}--><!--{/component}-->');
        $this->runCode($tagBoot . $register . 'Zpte::outString("p_tag_change.htm");');
        self::writeTemplate($this->root, 'p_tag_change.htm',
            '<!--{component name="tagged_h.htm" cache="60" cache-tags="tagB"}--><!--{/component}-->');
        $this->runCode($tagBoot . $register . 'Zpte::outString("p_tag_change.htm");');
        $clearB = $this->runCode($this->bootCode()
            . 'echo zpte_clear_cache_by_tag(array("tagB"), ' . var_export($this->root . 'cache/', true) . ');');
        $this->assertTrue((int)$clearB >= 1, '修改 cache-tags 后新标签可清理对应缓存条目', 'clearB=' . trim($clearB));

        // ⑤ 未加引号的非数字数组键在编译期明确诊断，不生成 PHP 8 未定义常量 Error
        self::writeTemplate($this->root, 'p_unquoted_key.htm',
            '<!--{component name="sk.htm" cache="60" cache-key="k_{$arr[k]}"}-->X<!--{/component}-->');
        $this->assertHalt($this->bootCode() . '$arr = array("k" => "V"); Zpte::outString("p_unquoted_key.htm");',
            '不支持的插值', 'cache-key 未加引号数组键必须明确 halt');

        // ⑥ Closure 属性摘要不调用 serialize，不抛异常且输出完整
        self::writeTemplate($this->root, 'p_closure_attr.htm',
            '<!--{component name="sk.htm" with=["cb" => $cb] cache="60"}-->X<!--{/component}-->');
        $closureOut = $this->runCode($this->bootCode()
            . '$cb = function () { return "x"; }; echo Zpte::outString("p_closure_attr.htm");', $rcClosure);
        $this->assertEquals('<SK>X</SK>', $closureOut, 'Closure 属性缓存摘要安全且不抛序列化异常',
            'exit=' . $rcClosure);

        // ⑦ 仅加载 component.php 时也委托 setFragmentCacheStore 外部存储
        // 使用独立静态模板，避免外部存储用例依赖宿主变量
        self::writeTemplate($this->root, 'p_ext_only.htm',
            '<!--{component name="sk.htm" cache="60"}-->X<!--{/component}-->');
        $storeCode = $this->bootCode(array(), true, false)
            . '$store = array(); $writes = 0;'
            . 'Zpte::setFragmentCacheStore(array('
            . '"exists" => function ($k) use (&$store) { return isset($store[$k]); },'
            . '"read" => function ($k) use (&$store) { return isset($store[$k]) ? $store[$k] : false; },'
            . '"write" => function ($k, $v) use (&$store, &$writes) { $store[$k] = $v; $writes++; return true; },'
            . '));'
            . 'echo Zpte::outString("p_ext_only.htm"); echo Zpte::outString("p_ext_only.htm"); echo "|" . $writes;';
        $this->assertEquals('<SK>X</SK><SK>X</SK>|1', $this->runCode($storeCode, $rcStore),
            '未加载 fragment-cache.php 时外部存储仍接管组件缓存读写');

        // ⑧ 原子 rename 失败返回 false 并清理临时文件
        $spec = zpte_component_cache_spec(60, '', '', 'sk.htm', $this->root . 'tpl/', $this->root . 'cache/',
            array(), 'p_rename_fail.htm', 'body-hash');
        $made = mkdir($spec['file'], 0777, true);
        $targetWasDir = is_dir($spec['file']);
        $stored = zpte_component_cache_store($spec, 'DATA');
        $leftovers = glob(dirname($spec['file']) . '/.ztec*');
        $this->assertTrue($made && $targetWasDir && $stored === false && count($leftovers) === 0,
            'rename 失败返回 false 且无 .ztec 临时文件残留',
            'made=' . var_export($made, true) . '；dir=' . var_export($targetWasDir, true)
            . '；stored=' . var_export($stored, true) . '；leftovers=' . count($leftovers));

        // ⑨ 阶段 2 每次 yield 前挂起流上下文：宿主在迭代间渲染 defer 模板不得串入当前流
        self::writeTemplate($this->root, 'h_s1.htm', 'S1');
        self::writeTemplate($this->root, 'h_s2.htm', 'S2');
        self::writeTemplate($this->root, 'h_other.htm', 'OTHER');
        self::writeTemplate($this->root, 'h_multi.htm',
            'H<!--{component name="h_s1.htm" defer}--><!--{/component}-->'
            . '<!--{component name="h_s2.htm" defer}--><!--{/component}-->T');
        self::writeTemplate($this->root, 'h_other_page.htm',
            'O[<!--{component name="h_other.htm" defer}--><!--{/component}-->]');
        $streamCode = $this->bootCode()
            . '$g = Zpte::stream("h_multi.htm"); $g->rewind(); $g->next(); $first = $g->current();'
            . '$other = Zpte::outString("h_other_page.htm"); $rest = array();'
            . 'while ($g->valid()) { $g->next(); if ($g->valid()) { $rest[] = $g->current(); } }'
            . '$st = zpte_defer_state();'
            . 'echo json_encode(array("first" => $first, "other" => $other, "rest" => $rest, "manual" => count($st["manualQueue"])));'
            . 'unset($g); zpte_defer_reset();';
        $streamState = json_decode($this->runCode($streamCode), true);
        $this->assertTrue(is_array($streamState) && $streamState['first'] === 'S1'
            && $streamState['rest'] === array('S2') && $streamState['manual'] === 1
            && strpos($streamState['other'], '<!--zpte-defer:') !== false,
            '阶段 2 yield 后宿主 defer 渲染保持 manualQueue，不被当前流接管',
            'state=' . var_export($streamState, true));

        // ⑩ 正常消费结束后流队列/栈/标记全部清空
        self::writeTemplate($this->root, 'h_plain_stream.htm', 'P<!--{component name="h_s1.htm" defer}--><!--{/component}-->');
        $stateCode = $this->bootCode()
            . 'foreach (Zpte::stream("h_plain_stream.htm") as $c) {} $st = zpte_defer_state();'
            . 'echo count($st["queues"]) . "|" . count($st["streamStack"]) . "|" . count($st["streamFlags"]);';
        $this->assertEquals('0|0|0', $this->runCode($stateCode), '正常流结束后队列、栈与标记零残留');

        // ⑪ 无 defer 插件时 emitHead=false 不得静默吞掉首屏
        self::writeTemplate($this->root, 'h_plain.htm', 'PLAIN');
        $this->assertHalt($this->bootCode(array(), false)
            . 'foreach (Zpte::stream("h_plain.htm", ' . var_export($this->root . 'tpl/', true) . ', '
            . var_export($this->root . 'cache/', true) . ', null, array("emitHead" => false)) as $c) {}',
            'emitHead', '无 defer 插件时 emitHead=false 明确诊断而非静默空输出');

        // ⑫ 普通 HTML 流阶段 2 不得混入嵌套 event SSE 帧
        self::writeTemplate($this->root, 'h_ev.htm', 'EV');
        self::writeTemplate($this->root, 'h_outer_ev.htm',
            'OUTER(<!--{component name="h_ev.htm" defer="event"}--><!--{/component}-->)');
        self::writeTemplate($this->root, 'h_page_ev.htm',
            'H<!--{component name="h_outer_ev.htm" defer}--><!--{/component}-->T');
        $this->assertHalt($this->bootCode()
            . 'foreach (Zpte::stream("h_page_ev.htm") as $c) {}', 'event',
            '普通 HTML 流内嵌套 event 子组件明确拒绝混流');

        // ⑬ event+cache 预热后，非流式 outString 命中也必须与未命中同口径 halt
        self::writeTemplate($this->root, 'h_evc.htm', 'EV-C');
        self::writeTemplate($this->root, 'h_evc_page.htm',
            '<!--{component name="h_evc.htm" cache="60" defer="event"}--><!--{/component}-->');
        $this->runCode($this->bootCode()
            . 'foreach (Zpte::stream("h_evc_page.htm", ' . var_export($this->root . 'tpl/', true) . ', '
            . var_export($this->root . 'cache/', true) . ', null, array("emitHead" => false)) as $c) {}');
        $this->assertHalt($this->bootCode() . 'Zpte::outString("h_evc_page.htm");', 'event',
            'event+cache 缓存命中后非流式 outString 仍明确 halt');

        // ⑭ defer 编译产物在未加载 defer 插件的进程命中时给出明确诊断而非 Fatal
        self::writeTemplate($this->root, 'h_plugin_page.htm',
            '<!--{component name="h_s1.htm" defer}--><!--{/component}-->');
        $this->renderSub('h_plugin_page.htm', array(), $rcPre, true);
        $this->assertHalt($this->bootCode(array(), false) . 'Zpte::outString("h_plugin_page.htm");',
            'component-defer.php', 'defer 产物缺少插件时明确提示加载 component-defer.php');

        // ⑮ 缓存组件骨架含 script 子 defer：普通 cache 与 cache+defer 均不得写入残缺/请求级占位缓存
        self::writeTemplate($this->root, 'h_outer_script.htm',
            'OUTER(<!--{component name="h_s1.htm" defer="script"}--><!--{/component}-->)');
        self::writeTemplate($this->root, 'h_cache_script.htm',
            'H<!--{component name="h_outer_script.htm" cache="60"}--><!--{/component}-->T');
        $this->assertHalt($this->bootCode() . 'Zpte::outString("h_cache_script.htm");', '无法生成请求无关缓存',
            '普通 cache 骨架含 script 子 defer 明确拒绝残缺缓存');
        self::writeTemplate($this->root, 'h_defer_cache_script.htm',
            'H<!--{component name="h_outer_script.htm" cache="60" defer}--><!--{/component}-->T');
        $this->assertHalt($this->bootCode()
            . 'foreach (Zpte::stream("h_defer_cache_script.htm") as $c) {}', '无法生成请求无关缓存',
            'cache+defer 骨架含 script 子 defer 同样明确拒绝');

        // ⑯ script+cache 命中不得绕过 tpl_defer_allow_script=false 门控
        self::writeTemplate($this->root, 'h_script_page.htm',
            'H<!--{component name="h_s1.htm" cache="60" defer="script"}--><!--{/component}-->T');
        $this->runCode($this->bootCode(array('tpl_defer_allow_script' => true))
            . 'Zpte::outString("h_script_page.htm");');
        $scriptHit = $this->renderSub('h_script_page.htm', array('tpl_defer_allow_script' => false), $rcScriptHit);
        $this->assertTrue(strpos($scriptHit, 'S1') === false && strpos($scriptHit, 'zpte-defer-disabled') !== false,
            'script+cache 命中在 allow_script=false 时仍抑制内容', 'hit=' . trim($scriptHit));

        // ⑰ ESI 与组件 cache 同写明确拒绝，不静默忽略缓存属性
        self::writeTemplate($this->root, 'h_esi_cache.htm',
            '<!--{component name="h_s1.htm" cache="60" defer="esi"}--><!--{/component}-->');
        $this->assertHalt($this->bootCode(array('tpl_defer_secret' => 'secret'))
            . 'Zpte::outString("h_esi_cache.htm");', '不支持 cache',
            'defer="esi" 与 cache 同写明确诊断');

        // ⑱ 顶层 <!--{cache}--> 片段内的 append defer：写片段前内联，首/二次流输出完全一致
        self::writeTemplate($this->root, 'h_frag_s.htm', 'OK-CONTENT');
        self::writeTemplate($this->root, 'h_frag_page.htm',
            'F-HEAD<!--{cache key="frag_defer" time="60"}-->C[<!--{component name="h_frag_s.htm" defer}--><!--{/component}-->]<!--{/cache}-->F-TAIL');
        $fragCode = $this->bootCode()
            . '$runs = array(); for ($i = 0; $i < 2; $i++) { $chunks = array();'
            . 'foreach (Zpte::stream("h_frag_page.htm") as $c) { $chunks[] = $c; } $runs[] = $chunks; }'
            . 'echo json_encode($runs); zpte_defer_reset();';
        $fragRuns = json_decode($this->runCode($fragCode), true);
        $expectedFrag = array(array('F-HEADC[OK-CONTENT]F-TAIL'), array('F-HEADC[OK-CONTENT]F-TAIL'));
        $this->assertEquals($expectedFrag, $fragRuns, '片段缓存内 defer 首次与二次输出完整一致');

        // ⑲ 嵌在 defer 骨架内的片段缓存：二次渲染不得出现死占位
        self::writeTemplate($this->root, 'h_frag_outer.htm',
            'HOST(<!--{cache key="frag_nested" time="60"}-->[<!--{component name="h_frag_s.htm" defer}--><!--{/component}-->]<!--{/cache}-->)');
        self::writeTemplate($this->root, 'h_frag_nested_page.htm',
            '<!--{component name="h_frag_outer.htm" defer}--><!--{/component}-->');
        $nestedFragCode = $this->bootCode()
            . '$runs = array(); for ($i = 0; $i < 2; $i++) { $out = "";'
            . 'foreach (Zpte::stream("h_frag_nested_page.htm") as $c) { $out .= $c; } $runs[] = $out; }'
            . 'echo json_encode($runs); zpte_defer_reset();';
        $nestedRuns = json_decode($this->runCode($nestedFragCode), true);
        $this->assertTrue(is_array($nestedRuns) && count($nestedRuns) === 2
            && strpos($nestedRuns[0], 'HOST([OK-CONTENT])') !== false
            && strpos($nestedRuns[1], 'HOST([OK-CONTENT])') !== false
            && strpos($nestedRuns[1], 'HOST([<!--zpte-defer:') === false,
            'defer 骨架内片段缓存二次渲染内容完整且无死占位', 'runs=' . var_export($nestedRuns, true));

        // ⑳ script/event 队列递归同样受 64 层上限约束（有界消费防测试自身死循环）
        self::writeTemplate($this->root, 'h_self_s.htm',
            'X<!--{component name="h_self_s.htm" defer="script"}--><!--{/component}-->');
        self::writeTemplate($this->root, 'h_self_s_page.htm',
            '<!--{component name="h_self_s.htm" defer="script"}--><!--{/component}-->');
        $this->assertHalt($this->bootCode(array('tpl_defer_allow_script' => true))
            . '$n = 0; foreach (Zpte::stream("h_self_s_page.htm") as $c) { if (++$n > 70) { break; } }',
            '64', 'script 自引用在有界消费内触发 64 层诊断');

        self::writeTemplate($this->root, 'h_self_e.htm',
            'X<!--{component name="h_self_e.htm" defer="event"}--><!--{/component}-->');
        self::writeTemplate($this->root, 'h_self_e_page.htm',
            '<!--{component name="h_self_e.htm" defer="event"}--><!--{/component}-->');
        $this->assertHalt($this->bootCode()
            . '$n = 0; foreach (Zpte::stream("h_self_e_page.htm", ' . var_export($this->root . 'tpl/', true) . ', '
            . var_export($this->root . 'cache/', true) . ', null, array("emitHead" => false)) as $c) {'
            . 'if (++$n > 70) { break; } }', '64', 'event 自引用在有界消费内触发 64 层诊断');

        // ㉑ event 父组件内的 script 子项不得作为裸块混入 SSE/JSONL
        self::writeTemplate($this->root, 'h_ev_with_script.htm',
            '<!--{component name="h_s1.htm" defer="script"}--><!--{/component}-->');
        self::writeTemplate($this->root, 'h_ev_with_script_page.htm',
            '<!--{component name="h_ev_with_script.htm" defer="event"}--><!--{/component}-->');
        $this->assertHalt($this->bootCode(array('tpl_defer_allow_script' => true, 'tpl_defer_event_format' => 'jsonl'))
            . 'foreach (Zpte::stream("h_ev_with_script_page.htm", ' . var_export($this->root . 'tpl/', true) . ', '
            . var_export($this->root . 'cache/', true) . ', null, array("emitHead" => false)) as $c) {}',
            'script', 'event 父组件的 script 子项明确拒绝混入 JSONL/SSE');

        // ㉒ 流体内 halt 后不得出现 PHP 5.6/7.0 的二次生成器 Fatal（高版本亦保持零该输出）
        $missingOut = $this->runCode($this->bootCode()
            . 'foreach (Zpte::stream("h_missing_template.htm") as $c) {}', $rcMissing);
        $this->assertTrue($rcMissing !== 0 && strpos($missingOut, 'Cannot resume') === false,
            '流体内 halt 不输出 Cannot resume an already running generator', 'exit=' . $rcMissing . '；输出=' . trim($missingOut));

        // ㉓ 对象属性无法稳定跨进程摘要：禁用组件缓存，防进程内 object id 碰撞导致跨用户串数据
        self::writeTemplate($this->root, 'h_profile.htm', 'Hello {$user->name}!');
        self::writeTemplate($this->root, 'h_profile_page.htm',
            '<!--{component name="h_profile.htm" with=["user" => $user] cache="60"}--><!--{/component}-->');
        $objBoot = $this->bootCode();
        $filesBeforeObj = count(glob($this->root . 'cache/fragments/*.cache'));
        $alice = $this->runCode($objBoot . '$user = (object)array("name" => "Alice"); echo Zpte::outString("h_profile_page.htm");');
        $bob = $this->runCode($objBoot . '$user = (object)array("name" => "Bob"); echo Zpte::outString("h_profile_page.htm");');
        $filesAfterObj = count(glob($this->root . 'cache/fragments/*.cache'));
        $this->assertTrue($alice === 'Hello Alice!' && $bob === 'Hello Bob!' && $filesAfterObj === $filesBeforeObj,
            '对象属性不生成可碰撞缓存，跨进程各自输出且不落缓存文件',
            'alice=' . $alice . '；bob=' . $bob . '；delta=' . ($filesAfterObj - $filesBeforeObj));

        // ㉔ heredoc/nowdoc 字面 <<< 是合法静态文本，不得误判为产物开标记
        foreach (array('quote', 'heredoc', 'nowdoc', 'native') as $form) {
            $tpl = 'p_literal_shift_' . $form . '.htm';
            self::writeTemplate($this->root, $tpl, '<!--{component name="sk.htm" cache="60"}-->x <<< 5<!--{/component}-->');
            $out = $this->renderSub($tpl, array('tpl_product_syntax' => $form), $rcShift);
            $this->assertEquals('<SK>x <<< 5</SK>', $out, "形态 {$form}：字面 <<< 静态组件体可缓存");
        }

        // ㉕ 非正数 cache 与不可稳定摘要的 attrs 均不进入新缓存路径
        self::writeTemplate($this->root, 'p_prop_cache_zero.htm',
            '<!--{component name="prop_cache.htm" cache="0"}--><!--{/component}-->');
        $this->assertEquals('[cache=0]', $this->renderSub('p_prop_cache_zero.htm'), 'cache="0" 保持旧自定义属性语义');
        $deep = 'leaf';
        for ($i = 0; $i < 36; $i++) {
            $deep = array($deep);
        }
        $fp = fopen(__FILE__, 'r');
        $uncacheable = array(
            zpte_component_cache_spec(60, '', '', 'sk.htm', $this->root . 'tpl/', $this->root . 'cache/',
                array('o' => (object)array('x' => 1)), 'p_uncacheable.htm', 'h'),
            zpte_component_cache_spec(60, '', '', 'sk.htm', $this->root . 'tpl/', $this->root . 'cache/',
                array('r' => $fp), 'p_uncacheable.htm', 'h'),
            zpte_component_cache_spec(60, '', '', 'sk.htm', $this->root . 'tpl/', $this->root . 'cache/',
                array('deep' => $deep), 'p_uncacheable.htm', 'h'),
        );
        fclose($fp);
        $this->assertEquals(array(false, false, false), $uncacheable,
            '对象/资源/超深 attrs 均明确禁用组件缓存');

        // ㉖ defer="esi" 不入队，但带 exp 的签名 include 同样不得固化进组件/片段缓存
        self::writeTemplate($this->root, 'h_outer_esi.htm',
            'OUTER(<!--{component name="h_s1.htm" defer="esi"}--><!--{/component}-->)');
        self::writeTemplate($this->root, 'h_cache_esi.htm',
            '<!--{component name="h_outer_esi.htm" cache="3600"}--><!--{/component}-->');
        $esiConf = array('tpl_defer_secret' => 'secret', 'tpl_defer_esi_ttl' => 60);
        $this->assertHalt($this->bootCode($esiConf) . 'Zpte::outString("h_cache_esi.htm");',
            '无法生成请求无关缓存', '组件缓存骨架含 ESI 子项明确拒绝固化签名');
        self::writeTemplate($this->root, 'h_frag_esi.htm',
            '<!--{cache key="frag_esi" time="3600"}-->A<!--{component name="h_s1.htm" defer="esi"}--><!--{/component}-->B<!--{/cache}-->');
        $this->assertHalt($this->bootCode($esiConf)
            . 'foreach (Zpte::stream("h_frag_esi.htm") as $c) {}',
            '无法生成请求无关缓存', '片段缓存含 ESI 子项明确拒绝固化签名');
        self::writeTemplate($this->root, 'h_static_esi_comment.htm',
            '<!--{component name="sk.htm" cache="60"}--><!--esi:include src="/demo"--><!--{/component}-->');
        $this->assertEquals('<SK><!--esi:include src="/demo"--></SK>',
            $this->renderSub('h_static_esi_comment.htm', array(), $rcStaticEsi),
            '无签名静态 ESI 注释不会过期，可正常缓存');

        // ㉗ 纯 event 流中 event+cache 父组件含 event 子项：覆盖 guard 的非 append 队列分支
        self::writeTemplate($this->root, 'h_outer_ev_child.htm',
            '<!--{component name="h_ev.htm" defer="event"}--><!--{/component}-->');
        self::writeTemplate($this->root, 'h_cache_ev_child.htm',
            '<!--{component name="h_outer_ev_child.htm" cache="60" defer="event"}--><!--{/component}-->');
        $this->assertHalt($this->bootCode()
            . 'foreach (Zpte::stream("h_cache_ev_child.htm", ' . var_export($this->root . 'tpl/', true) . ', '
            . var_export($this->root . 'cache/', true) . ', null, array("emitHead" => false)) as $c) {}',
            '非 append', 'event 父组件的 event 子项触发非 append 缓存守卫');

        // ㉘ helper 片段路径与孤儿占位：append 内联完整、script/孤儿占位拒绝
        self::writeTemplate($this->root, 'h_helper_frag.htm',
            '<!--{cache key="helper_frag" time="60"}-->A<!--{component name="h_frag_s.htm" defer}--><!--{/component}-->B<!--{/cache}-->');
        $helperRuns = json_decode($this->runCode('define("ZPTE_FRAGMENT_CACHE_USE_HELPER", true);' . $this->bootCode()
            . '$r = array(); for ($i = 0; $i < 2; $i++) { $s = ""; foreach (Zpte::stream("h_helper_frag.htm") as $c) { $s .= $c; } $r[] = $s; }'
            . 'echo json_encode($r); zpte_defer_reset();'), true);
        $this->assertEquals(array('AOK-CONTENTB', 'AOK-CONTENTB'), $helperRuns,
            'ZPTE_FRAGMENT_CACHE_USE_HELPER 片段内 append defer 首/二次输出一致');
        self::writeTemplate($this->root, 'h_helper_frag_script.htm',
            '<!--{cache key="helper_frag_script" time="60"}-->A<!--{component name="h_s1.htm" defer="script"}--><!--{/component}-->B<!--{/cache}-->');
        $this->assertHalt('define("ZPTE_FRAGMENT_CACHE_USE_HELPER", true);' . $this->bootCode(array('tpl_defer_allow_script' => true))
            . 'foreach (Zpte::stream("h_helper_frag_script.htm") as $c) {}',
            '无法生成请求无关缓存', 'helper 片段内 script 子项拒绝残缺缓存');
        self::writeTemplate($this->root, 'h_orphan_cache.htm',
            '<!--{component name="sk.htm" cache="60"}--><!--zpte-defer:d999--><!--{/component}-->');
        $this->assertHalt($this->bootCode() . 'Zpte::outString("h_orphan_cache.htm");',
            '无法生成请求无关缓存', '孤儿 defer 占位不得写入组件缓存');

        zpte_defer_reset();
        return $this->summary('组件缓存与流式加固');
    }
}

$test = new ComponentHardeningTest();
$ok = $test->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
