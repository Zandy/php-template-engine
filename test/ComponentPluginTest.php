<?php
/**
 * 组件与槽插件测试（component/slot/embed 一等化）
 *
 * 锁定契约：
 * 1. 基础渲染：component 加载组件模板（includeTemplate 同口径），
 *    组件模板 slot 落点输出注入的默认槽内容，未注入输出槽默认值；
 * 2. attrs 注入：name 之外的 k="v" 标量属性在组件模板作用域可用（{$type}）；
 * 3. 具名槽：slot name="x" 注入与落点配对，未注入输出落点默认；
 * 4. 嵌套组件：slot 捕获段内再嵌 component——单栈类型标记路由，
 *    内层落点读内层 emit 帧，外层 pending 不劫持（本轮修复的回归锁）；
 * 5. 渲染配对：嵌套组件闭标签发射不携带键（无共享作用域变量可被
 *    内层覆盖），render 按栈顶 LIFO 配对；
 * 6. embed 为 component 同义指令；
 * 7. 组件外 slot 误用透传降级；
 * 8. 串行多组件互不干扰 + 无栈残留；
 * 9. 编译缓存复用：第二次渲染结果一致。
 *
 * 运行时架构注记（正名批排障结论，防止回退）：
 *   - slot/component handler 不得递归 parse $content——parsePlugins 栈式
 *     由内向外契约下 content 是静态文本形态（内层展开已按 heredoc
 *     "关+代码+重开"平衡嵌入），二次编译会把产物代码当文本损坏；
 *   - slot 路由必须按单栈栈顶帧类型分流（pending/emit 混栈），
 *     旧「pending 优先」双栈模型在 include 期间误路由（外层 pending
 *     帧在栈上劫持内层落点）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/component.php';

class ComponentPluginTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_comp_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 子进程渲染页面（组件插件 requires + siteConf 引导齐备） */
    private function render($tplName)
    {
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $body = $boot
            . "\$out = Zandy_Template::outString(" . var_export($tplName, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\n"
            . "echo \$out;\n";
        return self::runPhp($body, $stderr);
    }

    /** 契约 1+2+3：基础渲染 + attrs 注入 + 默认槽/具名槽配对 */
    public function testBasicRenderAndSlots()
    {
        // 组件模板：attrs 注入（{$type}）+ 默认槽落点 + 具名槽落点
        self::writeTemplate($this->root, 'alert.htm',
            '<div class="alert-{$type}"><!--{slot}-->（无内容）<!--{/slot}-->'
            . '<footer><!--{slot name="footer"}-->（无页脚）<!--{/slot}--></footer></div>');
        $name = 'p' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component name="alert.htm" type="danger"}-->磁盘空间不足！'
            . '<!--{slot name="footer"}-->请清理临时目录<!--{/slot}--><!--{/component}-->');
        $out = $this->render($name);
        $this->assertEquals(
            '<div class="alert-danger">磁盘空间不足！<footer>请清理临时目录</footer></div>',
            $out,
            '基础渲染：attrs + 默认槽 + 具名槽全配对'
        );

        // 只注入默认槽，footer 落点降级输出默认值
        $name2 = 'q' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name2,
            '<!--{component name="alert.htm" type="warn"}-->只有主内容<!--{/component}-->');
        $out2 = $this->render($name2);
        $this->assertEquals(
            '<div class="alert-warn">只有主内容<footer>（无页脚）</footer></div>',
            $out2,
            '未注入的具名槽落点输出默认值'
        );
    }

    /** 契约 4+5：嵌套组件（slot 捕获段内嵌 component）+ 栈顶 LIFO 配对 */
    public function testNestedComponents()
    {
        self::writeTemplate($this->root, 'alert.htm',
            '<div class="alert-{$type}"><!--{slot}-->（无内容）<!--{/slot}-->'
            . '<footer><!--{slot name="footer"}-->（无页脚）<!--{/slot}--></footer></div>');
        self::writeTemplate($this->root, 'outer.htm',
            '<!--{component name="alert.htm" type="info"}-->外层默认'
            . '<!--{slot name="footer"}-->外层页脚：<!--{component name="alert.htm" type="warn"}-->内层内容<!--{/component}-->'
            . '<!--{/slot}--><!--{/component}-->');
        $out = $this->render('outer.htm');
        $this->assertEquals(
            '<div class="alert-info">外层默认<footer>外层页脚：<div class="alert-warn">内层内容<footer>（无页脚）</footer></div></footer></div>',
            $out,
            '嵌套组件：内层落点读内层 emit 帧，外层槽不串帧'
        );

        // 三层：页面 → outer → alert（页面槽注入无落点时静默丢弃）
        $name = 'n' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component name="outer.htm"}-->页面主内容'
            . '<!--{slot name="footer"}-->页面页脚<!--{/slot}--><!--{/component}-->');
        $out2 = $this->render($name);
        $this->assertEquals(
            '<div class="alert-info">外层默认<footer>外层页脚：<div class="alert-warn">内层内容<footer>（无页脚）</footer></div></footer></div>',
            $out2,
            '三层嵌套：outer 模板无落点时页面槽注入静默丢弃（透传链需显式转发）'
        );
    }

    /** 契约 6：embed 同义指令 */
    public function testEmbedAlias()
    {
        self::writeTemplate($this->root, 'card.htm',
            '<article><!--{slot}-->（空）<!--{/slot}--></article>');
        $name = 'e' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{embed name="card.htm"}-->嵌入内容<!--{/embed}-->');
        $out = $this->render($name);
        $this->assertEquals('<article>嵌入内容</article>', $out, 'embed 与 component 同语义');
    }

    /** 契约 7：组件外 slot 误用透传降级 */
    public function testSlotOutsideComponent()
    {
        $name = 'x' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{slot}-->孤槽内容<!--{/slot}-->');
        $out = $this->render($name);
        $this->assertEquals('孤槽内容', $out, '无组件帧时 slot 内容透传');
    }

    /** 契约 8：串行多组件互不干扰 + 无栈残留 */
    public function testSerialComponents()
    {
        self::writeTemplate($this->root, 'alert.htm',
            '<div class="alert-{$type}"><!--{slot}-->（无内容）<!--{/slot}--></div>');
        $name = 's' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component name="alert.htm" type="a"}-->甲<!--{/component}-->'
            . '|<!--{component name="alert.htm" type="b"}-->乙<!--{/component}-->');
        $out = $this->render($name);
        $this->assertEquals(
            '<div class="alert-a">甲</div>|<div class="alert-b">乙</div>',
            $out,
            '串行组件各自配对，attrs 隔离'
        );

        // 进程内栈无残留（复用同一子进程检查）
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $body = $boot
            . "\$out = Zandy_Template::outString(" . var_export($name, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\n"
            . "\$st = zpte_component_stack();\n"
            . "echo count(\$st);\n";
        $cnt = self::runPhp($body);
        $this->assertEquals('0', trim($cnt), '渲染后组件栈归零（无帧泄漏）');
    }

    /** 契约 9：编译缓存复用——第二次渲染结果一致 */
    public function testCacheReuse()
    {
        self::writeTemplate($this->root, 'tip.htm',
            '<b><!--{slot}-->（空）<!--{/slot}--></b>');
        $name = 'r' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component name="tip.htm"}-->首次<!--{/component}-->');
        $first = $this->render($name);
        $second = $this->render($name);
        $this->assertEquals($first, $second, '缓存命中渲染结果一致');
        $this->assertEquals('<b>首次</b>', $second, '缓存产物内容正确');
    }

    /** 防御：缺 name 属性诊断注释（渲染不中断） */
    public function testMissingNameDiagnostic()
    {
        $name = 'm' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component type="x"}-->内容<!--{/component}-->');
        $out = $this->render($name);
        $this->assertTrue(strpos($out, '缺少 name 属性') !== false, '缺 name 输出诊断注释');
    }

    /** 复验回归锁①：单引号属性与单引号 name（preg 未匹配组填空串遮蔽单引号值的历史缺陷） */
    public function testSingleQuoteAttrs()
    {
        self::writeTemplate($this->root, 'sq.htm',
            '<i>{$v}</i>');
        $name = 'sq' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            "<!--{component name='sq.htm' v='带引号值'}-->正文<!--{/component}-->");
        $out = $this->render($name);
        $this->assertEquals('<i>带引号值</i>', $out, '单引号 name/attrs 正确解析');
    }

    /** 复验回归锁②：空体默认槽回退可达（组件模板 slot 默认值输出） */
    public function testEmptyBodyDefaultSlot()
    {
        self::writeTemplate($this->root, 'ed.htm',
            '<b><!--{slot}-->DEFAULT<!--{/slot}--></b>');
        $name = 'ed' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component name="ed.htm"}--><!--{/component}-->'); // 空体
        $out = $this->render($name);
        $this->assertEquals('<b>DEFAULT</b>', $out, '空体不注册默认槽，落点输出默认值');
    }

    /** 复验回归锁③：落点默认惰性求值（槽已注入时默认分支不渲染——含致命指令也不触发） */
    public function testOutletLazyDefault()
    {
        // 默认分支含不存在组件（渲染即 halt 255）——已注入时必须整页正常
        self::writeTemplate($this->root, 'lz.htm',
            '<b><!--{slot}-->D<!--{component name="no-such-file.htm"}-->x<!--{/component}--><!--{/slot}--></b>');
        $name = 'lz' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component name="lz.htm"}-->已注入<!--{/component}-->');
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $body = $boot
            . "\$out = Zandy_Template::outString(" . var_export($name, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\necho \$out;\n";
        // Windows 适配（CI run 2316）：cmd 的 escapeshellarg/引号语义差异
        // 致子进程渲染失败——Windows 改进程内渲染（8.x Throwable 可捕获，
        // 子进程隔离的 5.6 fatal 风险不适用）；其余平台维持子进程
        if (PHP_OS_FAMILY === 'Windows') {
            $GLOBALS['siteConf'] = array(
                'tplDir' => $this->root . 'tpl/',
                'tplBaseDir' => $this->root,
                'tplCacheBaseDir' => $this->root . 'cache/',
            );
            require_once self::baseDir() . '/plugins/component.php';
            try {
                $out = Zandy_Template::outString($name, $this->root . 'tpl/', $this->root . 'cache/');
                $this->assertTrue($out === '<b>已注入</b>', '惰性跳过后输出注入内容（进程内）——实际 ' . var_export($out, true));
            } catch (Throwable $e) {
                $this->assertTrue(false, '惰性跳过后输出注入内容（进程内异常）—— ' . $e->getMessage());
            }
            return;
        }
        $lines = array();
        $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($body) . ' 2>&1', $lines, $code);
        if ($code !== 0 || implode('', $lines) !== '<b>已注入</b>') {
            fwrite(STDERR, "[DIAG-LAZY] code={$code} lines=" . var_export($lines, true) . "\n");
        }
        $this->assertTrue($code === 0, '槽已注入时默认分支惰性跳过（不触发默认内容内的致命指令）');
        $this->assertTrue(implode('', $lines) === '<b>已注入</b>', '惰性跳过后输出注入内容');
    }

    /** 复验回归锁④：异常路径陈帧守卫（Error 后新渲染周期不被 pending 陈帧劫持） */
    public function testErrorPathStackCleanup()
    {
        self::writeTemplate($this->root, 'boom.htm',
            '<x><!--{slot}-->D<!--{/slot}--></x>');
        self::writeTemplate($this->root, 'good.htm',
            '<g><!--{slot}-->G<!--{/slot}--></g>');
        $name = 'er' . uniqid() . '.htm';
        // 5.6 兼容：undefined function 在 PHP 5.6 是 E_ERROR（不可捕获），
        // 7.0+ 才是 Error（组件 render 双 catch 的 Throwable 层）；5.6 用
        // 可捕获的 Exception（第一层 catch），7+ 用 Error（第二层）——
        // 两条 catch 路径分别覆盖
        $boomCode = PHP_VERSION_ID >= 70000 ? 'call_undefined_fn();' : 'throw new Exception("boom");';
        self::writeTemplate($this->root, $name,
            '<!--{component name="boom.htm"}--><!--{php}-->' . $boomCode . '<!--{/php}--><!--{/component}-->');
        $name2 = 'ok' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name2,
            '<!--{component name="good.htm"}-->正常内容<!--{/component}-->');
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $body = $boot
            . "try { Zandy_Template::outString(" . var_export($name, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . "); } catch (Exception \$e) {} catch (Throwable \$e) {}\n"
            // 异常后的新渲染周期：陈帧守卫应清栈，slot 路由不被上一轮 pending 劫持
            . "\$out = Zandy_Template::outString(" . var_export($name2, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\n"
            . "echo \$out, '|', count(zpte_component_stack());\n";
        $out = self::runPhp($body);
        $this->assertEquals('<g>正常内容</g>|0', trim($out), '异常后新渲染周期输出干净且栈归零');
    }

    /** 复验回归锁⑤：name 解析防劫持（连字符属性名内的 name 尾段不生效） */
    public function testNameHijackGuard()
    {
        self::writeTemplate($this->root, 'hj.htm',
            '<z>{$data_name}</z>');
        $name = 'hj' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{component data-name="evil.htm" name="hj.htm" data_name="DM"}-->正文<!--{/component}-->');
        $out = $this->render($name);
        $this->assertEquals('<z>DM</z>', $out, '连字符/下划线属性名的 name 尾段不劫持目标模板');
    }

    /** 复验二轮回归锁⑥：title 值内嵌 name= 不劫持（引号前字符排除） */
    public function testNameHijackViaQuotedValue()
    {
        self::writeTemplate($this->root, 'real.htm',
            '<r><!--{slot}-->D<!--{/slot}--></r>');
        self::writeTemplate($this->root, 'evil.htm',
            '<EVIL/>');
        $name = 'q' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            "<!--{component title='name=\"evil.htm\"' name=\"real.htm\"}-->正文<!--{/component}-->");
        $out = $this->render($name);
        $this->assertEquals('<r>正文</r>', $out, '单引号属性值内嵌 name= 不劫持目标模板');
    }

    /** 复验二轮回归锁⑦：slot 单引号 name + 捕获期异常后裸 slot 周期不被陈帧劫持 */
    public function testStaleFrameGuardOnBareSlot()
    {
        // 单引号 slot name
        self::writeTemplate($this->root, 's1.htm',
            "<s><!--{slot name='sq'}-->SINGLE<!--{/slot}--></s>");
        $n1 = 's1' . uniqid() . '.htm';
        self::writeTemplate($this->root, $n1,
            "<!--{component name='s1.htm'}-->主<!--{slot name='sq'}-->注入<!--{/slot}--><!--{/component}-->");
        $this->assertEquals('<s>注入</s>', $this->render($n1), 'slot 单引号 name 正确配对');

        // 捕获期异常 → 裸 slot 周期（页面无 component 直接写 slot）不被陈帧劫持
        self::writeTemplate($this->root, 'boom2.htm',
            '<x><!--{slot}-->D<!--{/slot}--></x>');
        $bad = 'b' . uniqid() . '.htm';
        // 5.6 兼容：同 testErrorPathStackCleanup——5.6 用 Exception、7+ 用 Error
        $boomCode2 = PHP_VERSION_ID >= 70000 ? 'call_undefined_fn2();' : 'throw new Exception("boom2");';
        self::writeTemplate($this->root, $bad,
            '<!--{component name="boom2.htm"}--><!--{php}-->' . $boomCode2 . '<!--{/php}--><!--{/component}-->');
        $bare = 'bare' . uniqid() . '.htm';
        self::writeTemplate($this->root, $bare,
            '前置<!--{slot}-->裸槽内容<!--{/slot}-->后置');
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $body = $boot
            . "try { Zandy_Template::outString(" . var_export($bad, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . "); } catch (Exception \$e) {} catch (Throwable \$e) {}\n"
            // 异常恢复口径：catch 后显式清栈（泄漏的 ob 捕获层使自动层比对失效——
            // 文档声明的边界），随后裸 slot 周期路由干净
            . "zpte_component_stack_reset();\n"
            . "echo Zandy_Template::outString(" . var_export($bare, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\n";
        $out = self::runPhp($body);
        $this->assertEquals('前置裸槽内容后置', trim($out), '捕获期异常后裸 slot 周期不被陈帧劫持（内容透传）');
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template 组件与槽插件测试\n";
        echo "========================================\n\n";

        $this->testBasicRenderAndSlots();
        $this->testNestedComponents();
        $this->testEmbedAlias();
        $this->testSlotOutsideComponent();
        $this->testSerialComponents();
        $this->testCacheReuse();
        $this->testMissingNameDiagnostic();
        $this->testSingleQuoteAttrs();
        $this->testEmptyBodyDefaultSlot();
        $this->testOutletLazyDefault();
        $this->testErrorPathStackCleanup();
        $this->testNameHijackGuard();
        $this->testNameHijackViaQuotedValue();
        $this->testStaleFrameGuardOnBareSlot();

        $ok = $this->summary('组件与槽插件');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ComponentPluginTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
