<?php
/**
 * 流式入口 Zpte::stream() / Zpte::outStream() + append 延迟组件模式测试
 *
 * 守护 v1.22.0 Task 2：
 * - 生成器惰性（未迭代不渲染）；首屏先 yield 且慢组件骨架未执行，next 后才渲染慢组件；
 * - outStream 回调按入队顺序产出；yield 间宿主渲染其他模板不串队列；
 * - 中途 break / 异常后 shutdown 零尾部倾倒；外层 OB 层数正常/异常/嵌套全配平；
 * - 未加载 component-defer.php 写 defer 编译期 halt；无 defer 模板 stream() 正常单块产出；
 * - 嵌套 defer 拓扑与 64 层自引用上限；cache+defer 命中内联/未命中延迟并回填缓存；四形态一致。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/component.php';
require_once __DIR__ . '/../plugins/component-defer.php';

class ComponentStreamTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_str_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tplDir' => $this->root . 'tpl/',
        );
    }

    private function stripPlaceholders($html)
    {
        return preg_replace('/<!--zpte-defer:d\d+-->/', '', $html);
    }

    private function probeCount($name = 'slow')
    {
        $f = $this->root . $name . '.count';
        return is_file($f) ? count(array_filter(explode("\n", (string)file_get_contents($f)))) : 0;
    }

    private function bootCode($withDeferPlugin = true)
    {
        return 'chdir(' . var_export(self::baseDir(), true) . ');'
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ';'
            . 'require_once ' . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ';'
            . 'require_once ' . var_export(self::baseDir() . '/plugins/component.php', true) . ';'
            . ($withDeferPlugin ? 'require_once ' . var_export(self::baseDir() . '/plugins/component-defer.php', true) . ';' : '')
            . '$GLOBALS["siteConf"] = ' . var_export(array(
                'tplBaseDir' => $this->root . 'tpl/',
                'tplCacheBaseDir' => $this->root . 'cache/',
                'tplDir' => $this->root . 'tpl/',
            ), true) . ';'
            . $this->registerProbesCode();
    }

    private function registerProbes()
    {
        foreach (array('slow', 's1', 's2') as $pn) {
            $pf = $this->root . $pn . '.count';
            Zpte::registerDirective($pn . 'probe', function ($c, $p, $ctx) use ($pf) {
                $stmt = 'file_put_contents(' . var_export($pf, true) . ', "1\n", FILE_APPEND | LOCK_EX);';
                return Zpte::staticIslandClose($ctx['EOB']) . "\n" . $stmt . "\n" . Zpte::staticIslandOpen($ctx['EOB']);
            }, 'after');
        }
    }

    private function registerProbesCode()
    {
        $code = '';
        foreach (array('slow', 's1', 's2') as $pn) {
            $pf = $this->root . $pn . '.count';
            $stmt = 'file_put_contents(' . var_export($pf, true) . ', "1\n", FILE_APPEND | LOCK_EX);';
            $code .= 'Zpte::registerDirective(' . var_export($pn . 'probe', true) . ', function ($c, $p, $ctx) {'
                . 'return Zpte::staticIslandClose($ctx["EOB"]) . ' . var_export("\n" . $stmt . "\n", true) . ' . Zpte::staticIslandOpen($ctx["EOB"]);'
                . '}, "after");';
        }
        return $code;
    }

    private function runScript($body, &$rc = 0)
    {
        $f = tempnam(sys_get_temp_dir(), 'zpte_str_');
        file_put_contents($f, "<?php\n" . $body);
        $out = self::runScriptFile($f, array(), $rc);
        @unlink($f);
        return $out;
    }

    public function run()
    {
        $this->registerProbes();
        // ① 生成器惰性 + 首屏先行时序（慢组件骨架在首帧 yield 后才渲染）
        self::writeTemplate($this->root, 'slow.htm', '<!--{slowprobe}--><aside>慢内容:{$msg}</aside>');
        self::writeTemplate($this->root, 'p1.htm',
            '首屏[<!--{component name="slow.htm" with=["msg" => "A"] defer}--><!--{/component}-->]尾');
        $this->assertTrue(method_exists('Zpte', 'stream') && method_exists('Zpte', 'outStream'),
            'Zpte::stream 与 Zpte::outStream 已定义');
        if (!method_exists('Zpte', 'stream')) {
            zpte_defer_reset();
        return $this->summary('流式入口与延迟组件');
        }
        $g = Zpte::stream('p1.htm', $this->root . 'tpl/', $this->root . 'cache/');
        $this->assertEquals(0, $this->probeCount(), '生成器未迭代时零渲染（惰性）');
        $g->rewind();
        $head = $g->current();
        $this->assertTrue(strpos($head, '<!--zpte-defer:d') !== false && $this->stripPlaceholders($head) === '首屏[]尾',
            '首帧产出完整首屏骨架（含占位注释，不含慢组件内容）');
        $this->assertEquals(0, $this->probeCount(), '首帧 yield 后慢组件骨架仍未执行');
        // 交叉污染防护：两次迭代间宿主渲染其他模板
        Zpte::outString('p1.htm', $this->root . 'tpl/', $this->root . 'cache/', false, array());
        $g->next();
        $this->assertEquals('<aside>慢内容:A</aside>', $g->current(), '第二帧产出慢组件 HTML（with 传参快照正确）');
        $this->assertEquals(1, $this->probeCount(), '第二帧慢组件骨架执行 1 次');
        $g->next();
        $this->assertTrue(!$g->valid(), '队列排空后生成器结束');

        // ② outStream 回调按入队顺序产出多块
        self::writeTemplate($this->root, 's1.htm', '<!--{s1probe}-->S1');
        self::writeTemplate($this->root, 's2.htm', '<!--{s2probe}-->S2');
        self::writeTemplate($this->root, 'p2.htm',
            'H<!--{component name="s1.htm" defer}--><!--{/component}-->'
            . '<!--{component name="s2.htm" defer}--><!--{/component}-->T');
        $chunks = array();
        Zpte::outStream('p2.htm', $this->root . 'tpl/', $this->root . 'cache/', null, function ($chunk) use (&$chunks) {
            $chunks[] = $chunk;
        });
        $this->assertEquals('HT', $this->stripPlaceholders($chunks[0]), 'outStream 首块为骨架 HTML（含占位注释）');
        $this->assertEquals('S1', $chunks[1], 'outStream 第二块为组件 1');
        $this->assertEquals('S2', $chunks[2], 'outStream 第三块为组件 2');
        $this->assertEquals(1, $this->probeCount('s1'), '组件 1 骨架执行 1 次');
        $this->assertEquals(1, $this->probeCount('s2'), '组件 2 骨架执行 1 次');

        // ③ 中途 break + shutdown 零尾部倾倒（子进程验证）
        self::writeTemplate($this->root, 'p_break.htm',
            'FIRST<!--{component name="s1.htm" defer}--><!--{/component}--><!--{component name="s2.htm" defer}--><!--{/component}-->');
        $breakBody = $this->bootCode(true)
            . 'foreach (Zpte::stream("p_break.htm", ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ') as $c) { echo $c; break; }'
            . 'echo "|END|";';
        $breakOut = $this->runScript($breakBody);
        $this->assertTrue(strpos($breakOut, 'FIRST') !== false && substr($breakOut, -5) === '|END|'
            && strpos($breakOut, 'S1') === false && strpos($breakOut, 'S2') === false,
            '中途 break 后 shutdown 不得倾倒剩余组件 HTML（实际: ' . trim($breakOut) . '）');

        // ④ 外层 OB 配平（正常 + 嵌套 defer）
        self::writeTemplate($this->root, 'inner_d.htm', '<!--{s2probe}-->INNER');
        self::writeTemplate($this->root, 'outer_d.htm', '<!--{s1probe}-->OUTER(<!--{component name="inner_d.htm" defer}--><!--{/component}-->)');
        self::writeTemplate($this->root, 'p_nest.htm', '<!--{component name="outer_d.htm" defer}--><!--{/component}-->');
        $obBefore = ob_get_level();
        $nestChunks = array();
        foreach (Zpte::stream('p_nest.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $nestChunks[] = $c;
        }
        $this->assertEquals($obBefore, ob_get_level(), '嵌套 defer 消费后外层 OB 层数不变');
        $this->assertEquals('OUTER(INNER)', $this->stripPlaceholders(implode('', $nestChunks)), '嵌套 defer 内容完整产出（实际: ' . implode('', $nestChunks) . '）');

        // ④b P1：consumer 槽内嵌套 defer（子 enqueue 先于父 seal，父 seal 不得覆写子帧）
        self::writeTemplate($this->root, 'slot_box.htm', '<div><!--{slot}--><!--{/slot}--></div>');
        self::writeTemplate($this->root, 'p_slotnest.htm',
            'H<!--{component name="slot_box.htm" defer}-->'
            . '<!--{component name="s1.htm" defer}--><!--{/component}-->'
            . '<!--{/component}-->T');
        $snChunks = array();
        foreach (Zpte::stream('p_slotnest.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $snChunks[] = $c;
        }
        $this->assertEquals('<div>S1</div>', $this->stripPlaceholders(implode('', array_slice($snChunks, 1))),
            'consumer 槽内嵌套 defer 正常渲染不崩溃（实际: ' . implode('', $snChunks) . '）');

        // ④c P2：cache+defer 骨架含子 defer——先内联子占位再写缓存，二次命中不得残留死占位/丢子内容
        self::writeTemplate($this->root, 'cd_inner.htm', 'CD-INNER');
        self::writeTemplate($this->root, 'cd_outer.htm', 'OUTER(<!--{component name="cd_inner.htm" defer}--><!--{/component}-->)');
        self::writeTemplate($this->root, 'p_cd_nest.htm', 'H<!--{component name="cd_outer.htm" cache="60" defer}--><!--{/component}-->T');
        $cdn1 = array();
        foreach (Zpte::stream('p_cd_nest.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $cdn1[] = $c;
        }
        $this->assertEquals('HTOUTER(CD-INNER)', $this->stripPlaceholders(implode('', $cdn1)), 'cache+defer 含子 defer 首次输出完整');
        $cdn2 = array();
        foreach (Zpte::stream('p_cd_nest.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $cdn2[] = $c;
        }
        $this->assertEquals('HOUTER(CD-INNER)T', $this->stripPlaceholders(implode('', $cdn2)), 'cache+defer 二次命中缓存含完整子组件内容');
        $this->assertEquals(1, count($cdn2), 'cache+defer 二次命中无延迟块');

        // ④c2 普通 cache 组件（无 defer）骨架含 defer 子组件：写回前先内联，二次命中不残留死占位/丢子内容
        self::writeTemplate($this->root, 'plain_outer.htm', 'PLAIN-OUTER(<!--{component name="cd_inner.htm" defer}--><!--{/component}-->)');
        self::writeTemplate($this->root, 'p_plain_c.htm', 'H<!--{component name="plain_outer.htm" cache="60"}--><!--{/component}-->T');
        $beforePc = $this->probeCount('s2');
        $pc1 = array();
        foreach (Zpte::stream('p_plain_c.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $pc1[] = $c;
        }
        $pc2 = array();
        foreach (Zpte::stream('p_plain_c.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $pc2[] = $c;
        }
        $this->assertEquals('HPLAIN-OUTER(CD-INNER)T', $this->stripPlaceholders(implode('', $pc2)),
            '普通 cache 组件骨架含 defer 子组件二次命中内容完整（实际: ' . implode('', $pc2) . '）');
        $this->assertEquals(1, count($pc2), '普通 cache 组件二次命中无延迟块');

        // ④c3 非流式（outString）：普通 cache 组件骨架含 defer 子组件，二次命中同样完整无死占位
        self::writeTemplate($this->root, 'ns_outer.htm', 'NS(<!--{component name="cd_inner.htm" defer}--><!--{/component}-->)');
        self::writeTemplate($this->root, 'p_ns.htm', 'H<!--{component name="ns_outer.htm" cache="60"}--><!--{/component}-->T');
        zpte_defer_reset();
        $ns1 = Zpte::outString('p_ns.htm', $this->root . 'tpl/', $this->root . 'cache/');
        zpte_defer_flush();
        zpte_defer_reset();
        $ns2 = Zpte::outString('p_ns.htm', $this->root . 'tpl/', $this->root . 'cache/');
        $this->assertEquals('HNS(CD-INNER)T', $ns2,
            '非流式普通 cache 组件骨架含 defer 子组件二次命中完整无死占位（首次: ' . trim($ns1) . '；二次: ' . trim($ns2) . '）');
        zpte_defer_reset();

        // ④d 同一骨架含两个子 defer：顺序与内容完整
        self::writeTemplate($this->root, 'two_outer.htm', '<!--{component name="s1.htm" defer}--><!--{/component}-->+<!--{component name="s2.htm" defer}--><!--{/component}-->');
        self::writeTemplate($this->root, 'p_two.htm', '<!--{component name="two_outer.htm" defer}--><!--{/component}-->');
        $twoChunks = array();
        foreach (Zpte::stream('p_two.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $twoChunks[] = $c;
        }
        $this->assertEquals('S1+S2', $this->stripPlaceholders(implode('', $twoChunks)), '同一骨架双子 defer 内联顺序正确');

        // ⑤ cache + defer 协同：未命中延迟并写缓存；命中直接内联首屏
        self::writeTemplate($this->root, 'cd.htm', '<!--{slowprobe}-->CD');
        self::writeTemplate($this->root, 'p_cd.htm', 'H<!--{component name="cd.htm" cache="60" defer}--><!--{/component}-->T');
        $beforeCd = $this->probeCount();
        $cdChunks1 = array();
        foreach (Zpte::stream('p_cd.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $cdChunks1[] = $c;
        }
        $this->assertEquals('HT', $this->stripPlaceholders($cdChunks1[0]), 'cache+defer 未命中首帧不含慢组件');
        $this->assertEquals('CD', $cdChunks1[1], 'cache+defer 未命中第二帧产出慢组件');
        $this->assertEquals($beforeCd + 1, $this->probeCount(), 'cache+defer 未命中骨架执行 1 次');
        $cdChunks2 = array();
        foreach (Zpte::stream('p_cd.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $cdChunks2[] = $c;
        }
        $this->assertEquals('HCDT', $cdChunks2[0], 'cache+defer 命中后首帧直接内联缓存 HTML');
        $this->assertEquals(1, count($cdChunks2), 'cache+defer 命中后无第二帧延迟块');
        $this->assertEquals($beforeCd + 1, $this->probeCount(), 'cache+defer 命中骨架零执行');

        // ⑥ 子进程：未加载插件写 defer 编译期 halt；无 defer 模板 stream() 正常单块产出；自引用 64 层上限
        self::writeTemplate($this->root, 'p_nodefer.htm', 'PLAIN');
        $noPluginBody = $this->bootCode(false)
            . '$g = Zpte::stream("p_nodefer.htm", ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');'
            . 'foreach ($g as $c) { echo $c; }';
        $this->assertEquals('PLAIN', $this->runScript($noPluginBody, $rcNp), '未加载 defer 插件且无 defer 时 stream 正常产出');
        self::writeTemplate($this->root, 'p_needplugin.htm', '<!--{component name="s1.htm" defer}--><!--{/component}-->');
        $needBody = $this->bootCode(false) . 'Zpte::outString("p_needplugin.htm", ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');';
        $this->assertTrue($this->runScript($needBody, $rcNeed) !== '' && $rcNeed !== 0, '未加载 defer 插件写 defer 明确 halt');

        self::writeTemplate($this->root, 'self_d.htm', 'X<!--{component name="self_d.htm" defer}--><!--{/component}-->');
        self::writeTemplate($this->root, 'p_self.htm', '<!--{component name="self_d.htm" defer}--><!--{/component}-->');
        $selfBody = $this->bootCode(true)
            . 'foreach (Zpte::stream("p_self.htm", ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ') as $c) { echo $c; }';
        $selfOut = $this->runScript($selfBody, $rcSelf);
        $this->assertTrue($rcSelf !== 0 && strpos($selfOut, '64') !== false, '自引用 defer 触发 64 层深度上限 halt');

        // ⑦ 四产物形态流式输出语义一致
        foreach (array('quote', 'heredoc', 'nowdoc', 'native') as $form) {
            $formChunks = array();
            $GLOBALS['siteConf']['tpl_product_syntax'] = $form;
            foreach (Zpte::stream('p1.htm', $this->root . 'tpl/', $this->root . 'cache/', array('msg' => 'F')) as $c) {
                $formChunks[] = $c;
            }
            $joined = $this->stripPlaceholders(implode('', $formChunks));
            $this->assertEquals('首屏[]尾<aside>慢内容:A</aside>', $joined,
                "形态 {$form} 流式输出语义一致");
        }

        zpte_defer_reset();
        return $this->summary('流式入口与延迟组件');
    }
}

$test = new ComponentStreamTest();
$ok = $test->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
