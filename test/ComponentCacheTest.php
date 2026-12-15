<?php
/**
 * 组件级输出缓存（cache / cache-key / cache-tags）测试
 *
 * 守护 v1.22.0 Task 1：
 * - 命中零执行（骨架内探针指令计数不增）且输出逐字节一致；
 * - 动态组件体即使显式 cache-key 也编译期 halt（防跨用户串数据）；
 * - 骨架主文件 / with attrs / auto_escape 配置变更各自隔离失效；
 * - 空字符串输出正常缓存；平铺 fragments/*.cache 支持 zpte_clear_cache_by_tag；
 * - setFragmentCacheStore 外部存储钩子自动委托；嵌套缓存组件变量唯一化；
 * - 未写 cache 的组件行为零变化。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/component.php';

class ComponentCacheTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_cc_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tplDir' => $this->root . 'tpl/',
        );
    }

    /** 子进程渲染（boot 注册 cacheprobe 计数指令；可选额外 siteConf / 外部存储钩子） */
    private function renderInSub($tplName, array $extraConf = array(), $useExternalStore = false, $times = 1, array $vars = array())
    {
        $probeFile = $this->root . 'probe.count';
        $conf = array_merge(array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tplDir' => $this->root . 'tpl/',
        ), $extraConf);
        $boot = 'chdir(' . var_export(self::baseDir(), true) . ');'
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ';'
            . 'require_once ' . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ';'
            . 'require_once ' . var_export(self::baseDir() . '/plugins/component.php', true) . ';'
            . '$GLOBALS["siteConf"] = ' . var_export($conf, true) . ';'
            . '$__pf = ' . var_export($probeFile, true) . ';'
            . 'Zpte::registerDirective("cacheprobe", function ($c, $p, $ctx) use ($__pf) {'
            . 'return Zpte::staticIslandClose($ctx["EOB"]) . "\nfile_put_contents(" . var_export($__pf, true) . ", \"1\\n\", FILE_APPEND | LOCK_EX);\n" . Zpte::staticIslandOpen($ctx["EOB"]);'
            . '}, "after");';
        if ($useExternalStore) {
            $boot .= '$__store = array();'
                . 'Zpte::setFragmentCacheStore(array('
                . '"exists" => function ($k) use (&$__store) { return array_key_exists($k, $__store); },'
                . '"read" => function ($k) use (&$__store) { return isset($__store[$k]) ? $__store[$k] : false; },'
                . '"write" => function ($k, $v) use (&$__store) { $__store[$k] = $v; file_put_contents(' . var_export($this->root . 'ext.count', true) . ', "1\n", FILE_APPEND); return true; },'
                . '));';
        }
        $call = 'Zpte::outString(' . var_export($tplName, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ')';
        $varsCode = '';
        foreach ($vars as $vk => $vv) {
            $varsCode .= 'extract(' . var_export(array($vk => $vv), true) . ');';
        }
        $body = $boot . $varsCode . 'echo ' . $call . ';'
            . ($times > 1 ? 'echo "|"; echo ' . $varsCode . $call . ';' : '');
        $out = self::runPhp($body, $stderr);
        $probeCount = is_file($probeFile) ? count(array_filter(explode("\n", (string)file_get_contents($probeFile)))) : 0;
        return $out;
    }

    private function runSubHalt($tplName, array $extraConf = array(), &$rc = 0)
    {
        $conf = array_merge(array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tplDir' => $this->root . 'tpl/',
        ), $extraConf);
        $f = tempnam(sys_get_temp_dir(), 'zpte_cch_');
        file_put_contents($f, "<?php\nchdir(" . var_export(self::baseDir(), true) . ');'
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ';'
            . 'require_once ' . var_export(self::baseDir() . '/plugins/component.php', true) . ';'
            . '$GLOBALS["siteConf"] = ' . var_export($conf, true) . ';'
            . 'Zpte::outString(' . var_export($tplName, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $out = self::runScriptFile($f, array(), $rc);
        @unlink($f);
        return $out;
    }

    private function probeCount()
    {
        $f = $this->root . 'probe.count';
        return is_file($f) ? count(array_filter(explode("\n", (string)file_get_contents($f)))) : 0;
    }

    public function run()
    {
        // ① 命中零执行 + 输出一致 + 嵌套变量唯一化
        self::writeTemplate($this->root, 'widget.htm', '<!--{cacheprobe}--><div>{$title}</div><!--{slot}--><!--{/slot}-->');
        self::writeTemplate($this->root, 'p1.htm',
            '<!--{component name="widget.htm" with=["title" => "Hello"] cache="60"}-->静态尾<!--{/component}-->');
        $o1 = $this->renderInSub('p1.htm');
        $this->assertEquals('<div>Hello</div>静态尾', $o1, '首次渲染输出正确');
        $this->assertEquals(1, $this->probeCount(), '首次渲染骨架探针执行 1 次');
        $o2 = $this->renderInSub('p1.htm');
        $this->assertEquals($o1, $o2, '二次渲染命中缓存输出逐字节一致');
        $this->assertEquals(1, $this->probeCount(), '命中缓存骨架探针零执行（仍为 1 次）');

        // ② 动态组件体即使显式 cache-key 也编译期 halt
        self::writeTemplate($this->root, 'p_dyn.htm',
            '<!--{component name="widget.htm" cache="60" cache-key="k"}-->{$x}<!--{/component}-->');
        $haltOut = $this->runSubHalt('p_dyn.htm', array(), $rcDyn);
        $this->assertTrue($rcDyn !== 0 && strpos($haltOut, '纯静态') !== false,
            '动态组件体含 {$x} 即使显式 cache-key 也明确 halt（exit=' . $rcDyn . '）');
        self::writeTemplate($this->root, 'p_slot.htm',
            '<!--{component name="widget.htm" cache="60"}--><!--{slot name="f"}-->x<!--{/slot}--><!--{/component}-->');
        $haltOut2 = $this->runSubHalt('p_slot.htm', array(), $rcSlot);
        $this->assertTrue($rcSlot !== 0 && strpos($haltOut2, '纯静态') !== false,
            '含 slot 的组件体写 cache 明确 halt（exit=' . $rcSlot . '）');

        // ③ 骨架主文件变更 → 缓存失效重渲染
        self::writeTemplate($this->root, 'widget.htm', '<!--{cacheprobe}--><section>{$title}</section><!--{slot}--><!--{/slot}-->');
        $o3 = $this->renderInSub('p1.htm');
        $this->assertEquals('<section>Hello</section>静态尾', $o3, '骨架主文件变更后重渲染输出新 HTML');
        $this->assertEquals(2, $this->probeCount(), '骨架变更后探针执行增至 2 次');

        // ④ with attrs 隔离 + auto_escape 配置隔离
        self::writeTemplate($this->root, 'p_attr.htm',
            '<!--{component name="widget.htm" with=["title" => "A"] cache="60"}--><!--{/component}-->');
        self::writeTemplate($this->root, 'p_attr_b.htm',
            '<!--{component name="widget.htm" with=["title" => "B"] cache="60"}--><!--{/component}-->');
        $this->renderInSub('p_attr.htm');
        $outB = $this->renderInSub('p_attr_b.htm');
        $this->assertTrue(strpos($outB, '<section>B</section>') !== false, '不同 attrs 不串缓存');
        self::writeTemplate($this->root, 'esc.htm', '<!--{cacheprobe}-->{$title}');
        self::writeTemplate($this->root, 'p_esc.htm',
            '<!--{component name="esc.htm" with=["title" => "<b>X</b>"] cache="60"}--><!--{/component}-->');
        $escOff = $this->renderInSub('p_esc.htm', array('auto_escape' => false));
        $escOn = $this->renderInSub('p_esc.htm', array('auto_escape' => true));
        $this->assertTrue(strpos($escOff, '<b>X</b>') !== false && strpos($escOn, '<b>X</b>') === false,
            '切换 auto_escape 后不复用未转义旧缓存');

        // ⑤ 空字符串输出正常缓存
        self::writeTemplate($this->root, 'empty.htm', '<!--{cacheprobe}-->');
        self::writeTemplate($this->root, 'p_empty.htm', '<!--{component name="empty.htm" cache="60"}--><!--{/component}-->');
        $beforeEmpty = $this->probeCount();
        $this->assertEquals('', $this->renderInSub('p_empty.htm'), '空输出首次渲染为空串');
        $this->assertEquals($beforeEmpty + 1, $this->probeCount(), '空输出首次探针 +1');
        $this->assertEquals('', $this->renderInSub('p_empty.htm'), '空输出二次渲染仍为空串');
        $this->assertEquals($beforeEmpty + 1, $this->probeCount(), '空输出命中缓存探针零执行');

        // ⑥ 平铺 fragments/*.cache + zpte_clear_cache_by_tag 标签清理
        $fragDir = $this->root . 'cache/fragments/';
        $fragFiles = is_dir($fragDir) ? glob($fragDir . '*.cache') : array();
        $this->assertTrue(is_array($fragFiles) && count($fragFiles) > 0, '组件缓存平铺写入 cache/fragments/*.cache');
        self::writeTemplate($this->root, 'tagged.htm', '<!--{cacheprobe}-->T1');
        self::writeTemplate($this->root, 'p_tag.htm', '<!--{component name="tagged.htm" cache="60" cache-tags="wtag"}--><!--{/component}-->');
        $this->renderInSub('p_tag.htm');
        $this->renderInSub('p_tag.htm');
        $cntTagged = $this->probeCount();
        $clearCode = 'chdir(' . var_export(self::baseDir(), true) . ');'
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ';'
            . 'require_once ' . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ';'
            . 'echo zpte_clear_cache_by_tag(array("wtag"), ' . var_export($this->root . 'cache/', true) . ');';
        $cleared = self::runPhp($clearCode);
        $this->renderInSub('p_tag.htm');
        $this->assertTrue((int)$cleared >= 1 && $this->probeCount() === $cntTagged + 1,
            'zpte_clear_cache_by_tag 清理组件缓存后重渲染（cleared=' . trim($cleared) . '）');

        // ⑦ PSR-16 外部存储钩子自动委托（不落本地 fragments 文件）
        self::writeTemplate($this->root, 'ext.htm', '<!--{cacheprobe}-->EXT');
        self::writeTemplate($this->root, 'p_ext.htm', '<!--{component name="ext.htm" cache="60"}--><!--{/component}-->');
        $beforeExt = $this->probeCount();
        $fragBefore = is_dir($fragDir) ? count(glob($fragDir . '*.cache')) : 0;
        $outExt = $this->renderInSub('p_ext.htm', array(), true, 2);
        $extWrites = is_file($this->root . 'ext.count') ? count(array_filter(explode("\n", (string)file_get_contents($this->root . 'ext.count')))) : 0;
        $fragAfter = is_dir($fragDir) ? count(glob($fragDir . '*.cache')) : 0;
        $this->assertEquals('EXT|EXT', $outExt, '外部存储同进程二次渲染命中输出一致');
        $this->assertTrue($extWrites === 1 && $fragAfter === $fragBefore && $this->probeCount() === $beforeExt + 1,
            '外部存储钩子接管组件缓存读写且二次命中零执行（extWrites=' . $extWrites . '）');

        // ⑧ 外层普通组件包裹内层缓存组件：变量唯一化不串扰；外层含嵌套组件写 cache 明确拒绝
        self::writeTemplate($this->root, 'outer_c.htm', '[O:<!--{slot}--><!--{/slot}-->]');
        self::writeTemplate($this->root, 'p_nest.htm',
            '<!--{component name="outer_c.htm"}-->'
            . '<!--{component name="widget.htm" with=["title" => "IN"] cache="60"}--><!--{/component}-->'
            . '<!--{/component}-->');
        $nestOut = $this->renderInSub('p_nest.htm');
        $nestOut2 = $this->renderInSub('p_nest.htm');
        $this->assertEquals('[O:<section>IN</section>]', $nestOut, '嵌套内层缓存组件输出正确');
        $this->assertEquals($nestOut, $nestOut2, '嵌套内层缓存组件二次命中输出一致（无变量覆写）');
        self::writeTemplate($this->root, 'p_nest_cache.htm',
            '<!--{component name="outer_c.htm" cache="60"}-->'
            . '<!--{component name="widget.htm" with=["title" => "IN"] cache="60"}--><!--{/component}-->'
            . '<!--{/component}-->');
        $nestHalt = $this->runSubHalt('p_nest_cache.htm', array(), $rcNest);
        $this->assertTrue($rcNest !== 0 && strpos($nestHalt, '纯静态') !== false,
            '含嵌套组件的外层组件体写 cache 明确 halt（exit=' . $rcNest . '）');

        // ⑨ 未写 cache 的组件行为零变化（每次渲染均执行骨架）
        self::writeTemplate($this->root, 'nocache.htm', '<!--{cacheprobe}-->NC');
        self::writeTemplate($this->root, 'p_nc.htm', '<!--{component name="nocache.htm"}--><!--{/component}-->');
        $beforeNc = $this->probeCount();
        $this->assertEquals('NC', $this->renderInSub('p_nc.htm'), '无 cache 首次渲染');
        $this->assertEquals('NC', $this->renderInSub('p_nc.htm'), '无 cache 二次渲染');
        $this->assertEquals($beforeNc + 2, $this->probeCount(), '无 cache 组件每次渲染均执行骨架（不启用缓存）');

        // ⑩ P0-3：动态 TTL / cache-key / cache-tags 在宿主作用域求值（无 Undefined 告警混入页面）
        self::writeTemplate($this->root, 'dyn.htm', '<!--{cacheprobe}-->D:{$lang}');
        self::writeTemplate($this->root, 'p_dyn_attr.htm',
            '<!--{component name="dyn.htm" with=["lang" => $lang] cache="$ttl" cache-key="k_{$lang}" cache-tags="t_{$lang}"}--><!--{/component}-->');
        $dyn1 = $this->renderInSub('p_dyn_attr.htm', array(), false, 1, array('ttl' => 60, 'lang' => 'en'));
        $dyn2 = $this->renderInSub('p_dyn_attr.htm', array(), false, 1, array('ttl' => 60, 'lang' => 'en'));
        $this->assertEquals('D:en', $dyn1, '动态 cache 属性首次输出正确（无告警混入）');
        $this->assertEquals('D:en', $dyn2, '动态 cache 属性二次输出正确');
        $beforeDynClear = $this->probeCount();
        $this->renderInSub('p_dyn_attr.htm', array(), false, 1, array('ttl' => 60, 'lang' => 'en'));
        $this->assertEquals($beforeDynClear, $this->probeCount(), '动态 TTL/key 二次渲染命中缓存零执行');
        $clearDyn = 'chdir(' . var_export(self::baseDir(), true) . ');'
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ';'
            . 'require_once ' . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ';'
            . 'echo zpte_clear_cache_by_tag(array("t_en"), ' . var_export($this->root . 'cache/', true) . ');';
        $this->assertTrue((int)self::runPhp($clearDyn) >= 1, '动态 cache-tags 插值 t_en 可被标签清理命中');

        // ⑪ P0-2：不同宿主页面（不同静态组件体）不得共享组件缓存
        self::writeTemplate($this->root, 'shared_w.htm', '<b><!--{slot}--><!--{/slot}--></b>');
        self::writeTemplate($this->root, 'host_a.htm', '<!--{component name="shared_w.htm" cache="60"}-->AAA-body<!--{/component}-->');
        self::writeTemplate($this->root, 'host_b.htm', '<!--{component name="shared_w.htm" cache="60"}-->BBB-body<!--{/component}-->');
        $this->assertEquals('<b>AAA-body</b>', $this->renderInSub('host_a.htm'), '宿主 A 输出');
        $this->assertEquals('<b>BBB-body</b>', $this->renderInSub('host_b.htm'), '宿主 B 不得命中宿主 A 的组件缓存');

        // ⑫ P0-1：四产物形态下动态组件体写 cache 一律 halt
        foreach (array('quote', 'heredoc', 'nowdoc', 'native') as $form) {
            self::writeTemplate($this->root, 'p_form_' . $form . '.htm',
                '<!--{component name="shared_w.htm" cache="60"}-->DX{$x}<!--{/component}-->');
            $fOut = $this->runSubHalt('p_form_' . $form . '.htm', array('tpl_product_syntax' => $form), $rcForm);
            $this->assertTrue($rcForm !== 0 && strpos($fOut, '纯静态') !== false,
                "形态 {$form} 动态组件体写 cache 必须 halt（exit={$rcForm}）");
        }

        return $this->summary('组件级输出缓存');
    }
}

$test = new ComponentCacheTest();
$ok = $test->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
