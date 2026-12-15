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
            . "\$out = Zpte::outString(" . var_export($tplName, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\n"
            . "echo \$out;\n";
        return self::runPhp($body, $stderr);
    }

    /** 同时加载继承插件的渲染（block 骨架 ↔ embed 打通测试专用，不改动既有 render 环境） */
    private function renderWithBlocks($tplName)
    {
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/template-inheritance.php', true) . ";\n"
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $body = $boot
            . "\$out = Zpte::outString(" . var_export($tplName, true)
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
            . "\$out = Zpte::outString(" . var_export($name, true)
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
            . "\$out = Zpte::outString(" . var_export($name, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\necho \$out;\n";
        // Windows 适配（CI run 2316）：cmd 的 escapeshellarg/引号语义差异
        // 致子进程渲染失败——Windows 改进程内渲染（8.x Throwable 可捕获，
        // 子进程隔离的 5.6 fatal 风险不适用）；其余平台维持子进程
        if (TestKit::isWindows()) {
            $GLOBALS['siteConf'] = array(
                'tplDir' => $this->root . 'tpl/',
                'tplBaseDir' => $this->root,
                'tplCacheBaseDir' => $this->root . 'cache/',
            );
            require_once self::baseDir() . '/plugins/component.php';
            try {
                $out = Zpte::outString($name, $this->root . 'tpl/', $this->root . 'cache/');
                $this->assertTrue($out === '<b>已注入</b>', '惰性跳过后输出注入内容（进程内）——实际 ' . var_export($out, true));
            } catch (Throwable $e) {
                $this->assertTrue(false, '惰性跳过后输出注入内容（进程内异常）—— ' . $e->getMessage());
            }
            return;
        }
        $tmpScript = tempnam(sys_get_temp_dir(), 'zpte_lazy_');
        file_put_contents($tmpScript, "<?php\n" . $body);
        $out = TestKit::runScriptFile($tmpScript, array(), $code);
        @unlink($tmpScript);
        if ($code !== 0 || trim($out) !== '<b>已注入</b>') {
            fwrite(STDERR, "[DIAG-LAZY] code={$code} out=" . var_export($out, true) . "\n");
        }
        $this->assertTrue($code === 0, '槽已注入时默认分支惰性跳过（不触发默认内容内的致命指令）');
        $this->assertTrue(trim($out) === '<b>已注入</b>', '惰性跳过后输出注入内容');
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
            . "try { Zpte::outString(" . var_export($name, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . "); } catch (Exception \$e) {} catch (Throwable \$e) {}\n"
            // 异常后的新渲染周期：陈帧守卫应清栈，slot 路由不被上一轮 pending 劫持
            . "\$out = Zpte::outString(" . var_export($name2, true)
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
            . "try { Zpte::outString(" . var_export($bad, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . "); } catch (Exception \$e) {} catch (Throwable \$e) {}\n"
            // 异常恢复口径：catch 后显式清栈（泄漏的 ob 捕获层使自动层比对失效——
            // 文档声明的边界），随后裸 slot 周期路由干净
            . "zpte_component_stack_reset();\n"
            . "echo Zpte::outString(" . var_export($bare, true)
            . ", " . var_export($this->root . 'tpl/', true)
            . ", " . var_export($this->root . 'cache/', true) . ");\n";
        $out = self::runPhp($body);
        $this->assertEquals('前置裸槽内容后置', trim($out), '捕获期异常后裸 slot 周期不被陈帧劫持（内容透传）');
    }

    /** 补齐①：block 骨架可直接被 embed 覆盖（方案 C 运行时分流：extends 不变、非组件直渲仍抹空） */
    public function testEmbedWithBlockSkeleton()
    {
        self::writeTemplate($this->root, 'block_card.htm',
            '<div class="card"><h3><!--{block name="title"}-->默认标题<!--{/block}--></h3>'
            . '<div><!--{block name="body"}-->默认内容<!--{/block}--></div></div>');

        // ① 非组件上下文直接渲染骨架：保持既有契约（无 extends 时 block 不输出内容）
        $direct = $this->renderWithBlocks('block_card.htm');
        $this->assertEquals('<div class="card"><h3></h3><div></div></div>', $direct,
            '零回归：无 extends 直接渲染骨架时 block 仍不输出内容');

        // ② extends 继承链：预处理阶段替换 block，行为不变
        self::writeTemplate($this->root, 'block_page.htm',
            '<!--{extends block_card.htm}--><!--{block name="title"}-->整页标题<!--{/block}-->');
        $inherited = $this->renderWithBlocks('block_page.htm');
        $this->assertEquals('<div class="card"><h3>整页标题</h3><div>默认内容</div></div>', $inherited,
            '零回归：extends 继承 block 骨架行为不变');

        // ③ 新能力：embed 嵌入 block 骨架，同名 slot 覆盖，未覆盖 block 输出默认内容
        self::writeTemplate($this->root, 'embed_block.htm',
            '<!--{embed name="block_card.htm"}--><!--{slot name="title"}-->手机<!--{/slot}--><!--{/embed}-->');
        $embedded = $this->renderWithBlocks('embed_block.htm');
        $this->assertEquals('<div class="card"><h3>手机</h3><div>默认内容</div></div>', $embedded,
            'block 骨架直接被 embed 覆盖：title 注入手机，未注入的 body 回退默认内容');

        // ④ 缓存复用：同一骨架先 extends 再 embed 再直渲，产物缓存不串上下文
        $againInherited = $this->renderWithBlocks('block_page.htm');
        $againDirect = $this->renderWithBlocks('block_card.htm');
        $this->assertEquals($inherited, $againInherited, '缓存复用：extends 二次渲染一致');
        $this->assertEquals($direct, $againDirect, '缓存复用：直渲二次渲染仍不输出 block 内容');
    }

    /** 补齐②：embed/component 支持 with=[...] 表达式传参 + k="v" 优先级 + 保留字防劫持 */
    public function testEmbedWithExpressionAttrs()
    {
        self::writeTemplate($this->root, 'user_card.htm',
            "<div><!--{slot name=\"info\"}-->{\$user['name']}:{\$tags[0]}<!--{/slot}--></div>");
        $name = 'w' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name,
            '<!--{embed name="user_card.htm" with=["user" => array("name" => "张三"), "tags" => array("vip", "admin")]}--><!--{/embed}-->');
        $out = $this->render($name);
        $this->assertEquals('<div>张三:vip</div>', $out, 'embed with=[...] 注入数组与表达式');

        self::writeTemplate($this->root, 'attr_card.htm', '<span>{$type}:{$label}</span>');
        $name2 = 'p' . uniqid() . '.htm';
        self::writeTemplate($this->root, $name2,
            '<!--{embed name="attr_card.htm" with=["type" => "info", "label" => "来自with", "name" => "evil.htm"]} type="danger" label="字面优先"--><!--{/embed}-->');
        $out2 = $this->render($name2);
        $this->assertEquals('<span>danger:字面优先</span>', $out2,
            'k="v" 覆盖 with 同名键，且 with 内 name 保留字不得劫持组件模板路径');

        // 非法 with 表达式编译期明确 halt
        $bad = 'b' . uniqid() . '.htm';
        self::writeTemplate($this->root, $bad,
            '<!--{embed name="attr_card.htm" with=["type" => ]}-->x<!--{/embed}-->');
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $out3 = self::runPhp($boot . 'Zpte::outString(' . var_export($bad, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');', $stderr3);
        $this->assertTrue(strpos($out3 . $stderr3, 'with') !== false && strpos($out3, 'Zpte halt') === false,
            '非法 with 表达式由引擎编译期 halt 拦截（不进入运行时）');

        // 边界：`my_with="1"` 不得被误判为 with 传参；`with [...]` 缺等号须明确 halt 而非静默丢参
        self::writeTemplate($this->root, 'dw_card.htm', '<i>{$my_with}|{$x}</i>');
        $dw = 'dw' . uniqid() . '.htm';
        self::writeTemplate($this->root, $dw,
            '<!--{embed name="dw_card.htm" my_with="1" x="ok"}--><!--{/embed}-->');
        $dwOut = $this->render($dw);
        $this->assertEquals('<i>1|ok</i>', $dwOut, 'my_with 属性名尾段不得误判为 with 传参');

        $nw = 'nw' . uniqid() . '.htm';
        self::writeTemplate($this->root, $nw,
            '<!--{embed name="dw_card.htm" with ["x" => "1"]}-->x<!--{/embed}-->');
        $bootNw = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $nwOut = self::runPhp($bootNw . 'Zpte::outString(' . var_export($nw, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');', $nwErr);
        $this->assertTrue(strpos($nwOut . $nwErr, 'with') !== false && strpos($nwOut, 'Zpte halt') === false,
            'with 缺等号形态编译期明确 halt（不静默丢参）');

        // 沙箱模式：embed with 中的超全局/危险构造必须与 template with 同口径编译期拦截
        $sb = 'sb' . uniqid() . '.htm';
        self::writeTemplate($this->root, $sb,
            '<!--{embed name="attr_card.htm" with=["type" => $_GET[\'x\']]}-->x<!--{/embed}-->');
        $bootSb = self::bootstrapCode($this->root)
            . "\$GLOBALS['siteConf']['tpl_sandbox'] = true;\n"
            . "\$_GET['x'] = 'LEAK';\n"
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $outSb = self::runPhp($bootSb . 'Zpte::outString(' . var_export($sb, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');', $stderrSb);
        $this->assertTrue(
            strpos($outSb . $stderrSb, '沙箱模式：禁用超全局变量访问') !== false && strpos($outSb, 'LEAK') === false,
            '沙箱下 embed with 超全局访问被编译期拦截（实际: ' . substr(trim($outSb . $stderrSb), 0, 100) . '）'
        );
    }

    /** 复核 P1 回归：非 ASCII（中文）block 名在 embed 覆盖时不得因编码失配静默失效 */
    public function testNonAsciiBlockNameEmbed()
    {
        self::writeTemplate($this->root, 'cn_card.htm',
            '<h1><!--{block name="标题"}-->默认标题<!--{/block}--></h1>');
        self::writeTemplate($this->root, 'cn_page.htm',
            '<!--{embed name="cn_card.htm"}--><!--{slot name="标题"}-->新标题<!--{/slot}--><!--{/embed}-->');
        $out = $this->renderWithBlocks('cn_page.htm');
        $this->assertEquals('<h1>新标题</h1>', $out, '中文 block 名 embed 覆盖正常生效（不静默丢弃）');
    }

    /** 复核 P2 回归：属性值内的 with 文本不得被 extract_with 截断篡改或误判缺等号 */
    public function testWithKeywordInsideAttrValue()
    {
        self::writeTemplate($this->root, 'tip_card.htm', '<span>{$tip}</span>');
        $t1 = 't1_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $t1,
            '<!--{embed name="tip_card.htm" tip="先 with=[1] 再确认"}--><!--{/embed}-->');
        $this->assertEquals('<span>先 with=[1] 再确认</span>', $this->render($t1),
            '属性值内含 with=[1] 文本原样保留，不被提取器截断篡改');

        $t2 = 't2_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $t2,
            '<!--{embed name="tip_card.htm" tip="go with me"}--><!--{/embed}-->');
        $this->assertEquals('<span>go with me</span>', $this->render($t2),
            '属性值内含 "go with me" 不触发缺等号误 halt');
    }

    /** 复核回验边缘项闭环：双 with 显式 halt、with- 前缀属性不误判、无括号表达式含空格、单引号 block 名含双引号 */
    public function testComponentEdgeCasesClosure()
    {
        self::writeTemplate($this->root, 'edge_card.htm', '<b>{$my_with}|{$a}|{$b}</b>');
        // ① 双 with 不得静默丢第二个，须 fail-loud
        $d = 'd_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $d,
            '<!--{embed name="edge_card.htm" with=["a" => "1"] with=["b" => "2"]}--><!--{/embed}-->');
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $dFile = tempnam(sys_get_temp_dir(), 'zpte_dup_');
        file_put_contents($dFile, "<?php\n" . $boot . 'Zpte::outString(' . var_export($d, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $outD = self::runScriptFile($dFile, array(), $rcD);
        @unlink($dFile);
        $this->assertTrue($rcD !== 0 && strpos($outD, 'with') !== false,
            '重复 with 传参编译期明确 halt（exit=' . $rcD . '，不静默丢弃第二个）');

        // ② with- 前缀属性名（with-foo）不误判为缺等号 with
        $h = 'h_' . uniqid() . '.htm';
        self::writeTemplate($this->root, 'hy_card.htm', '<b>ok</b>');
        self::writeTemplate($this->root, $h,
            '<!--{embed name="hy_card.htm" with-foo="1"}--><!--{/embed}-->');
        $this->assertEquals('<b>ok</b>', $this->render($h), 'with-foo 连字符属性名不触发缺等号误 halt');

        // ③ 无括号表达式 with=$map["k v"] 含空格字符串键不截断
        $sp = 'sp_' . uniqid() . '.htm';
        self::writeTemplate($this->root, 'sp_card.htm', '<b>{$a}</b>');
        self::writeTemplate($this->root, $sp,
            '<!--{set $map = array("k v" => "SPACED")}--><!--{embed name="sp_card.htm" with=array("a" => $map["k v"])}--><!--{/embed}-->');
        $this->assertEquals('<b>SPACED</b>', $this->render($sp), '无括号表达式含空格字符串键完整求值');

        // ④ 单引号 block 名含双引号原样配对
        self::writeTemplate($this->root, 'q_card.htm',
            "<h2><!--{block name='a\"b'}-->D<!--{/block}--></h2>");
        self::writeTemplate($this->root, 'q_page.htm',
            "<!--{embed name=\"q_card.htm\"}--><!--{slot name='a\"b'}-->Q<!--{/slot}--><!--{/embed}-->");
        $this->assertEquals('<h2>Q</h2>', $this->renderWithBlocks('q_page.htm'),
            '单引号 block 名含双引号透传不变形');
    }

    /** 方案 C+：embed 体内直写 block 注入 + parent 引用骨架默认内容（slot/block 双写法 + 惰性保持） */
    public function testEmbedBlockAndParentSupport()
    {
        self::writeTemplate($this->root, 'pcard.htm',
            '<h1><!--{block name="t"}-->默认标题<!--{/block}--></h1>');

        // ① 消费方在 embed 体内直接写 block（不写 slot）即可覆盖骨架 block
        self::writeTemplate($this->root, 'p1.htm',
            '<!--{embed name="pcard.htm"}--><!--{block name="t"}-->直写块<!--{/block}--><!--{/embed}-->');
        $this->assertEquals('<h1>直写块</h1>', $this->renderWithBlocks('p1.htm'),
            'embed 体内直写 block 直接注入骨架同名 block');

        // ② slot 写法 + parent 包装骨架默认内容
        self::writeTemplate($this->root, 'p2.htm',
            '<!--{embed name="pcard.htm"}--><!--{slot name="t"}-->【<!--{parent}-->】<!--{/slot}--><!--{/embed}-->');
        $this->assertEquals('<h1>【默认标题】</h1>', $this->renderWithBlocks('p2.htm'),
            'slot 内 parent 输出骨架 block 默认内容（前后包装）');

        // ③ block 写法 + parent 完整对齐主流内嵌继承手感
        self::writeTemplate($this->root, 'p3.htm',
            '<!--{embed name="pcard.htm"}--><!--{block name="t"}-->新<!--{parent}-->尾<!--{/block}--><!--{/embed}-->');
        $this->assertEquals('<h1>新默认标题尾</h1>', $this->renderWithBlocks('p3.htm'),
            'block 内 parent 输出骨架 block 默认内容');

        // ④ slot 骨架 + parent 同样生效
        self::writeTemplate($this->root, 'scard.htm',
            '<h2><!--{slot name="t"}-->槽默认<!--{/slot}--></h2>');
        self::writeTemplate($this->root, 'p4.htm',
            '<!--{embed name="scard.htm"}--><!--{block name="t"}-->包(<!--{parent}-->)<!--{/block}--><!--{/embed}-->');
        $this->assertEquals('<h2>包(槽默认)</h2>', $this->renderWithBlocks('p4.htm'),
            'slot 骨架落点同样支持 parent 默认值替换');

        // ⑤ 未使用 parent 时骨架默认内容仍惰性跳过（默认内容内嵌组件不执行）
        self::writeTemplate($this->root, 'lazy_card.htm',
            '<h3><!--{block name="t"}-->默认<!--{component name="nonexistent_lazy.htm"}-->x<!--{/component}--><!--{/block}--></h3>');
        self::writeTemplate($this->root, 'p5.htm',
            '<!--{embed name="lazy_card.htm"}--><!--{block name="t"}-->纯覆盖无parent<!--{/block}--><!--{/embed}-->');
        $this->assertEquals('<h3>纯覆盖无parent</h3>', $this->renderWithBlocks('p5.htm'),
            '未调用 parent 时骨架默认内容（含内嵌组件）保持惰性跳过');

        // ⑤b 嵌套组件双 parent 帧隔离：外层 block 内嵌内层 component，两层各自引用骨架默认内容互不串扰
        self::writeTemplate($this->root, 'inner_pc.htm',
            '<i><!--{block name="u"}-->IU<!--{/block}--></i>');
        self::writeTemplate($this->root, 'outer_pc.htm',
            '<o><!--{block name="t"}-->OT<!--{/block}--></o>');
        self::writeTemplate($this->root, 'p5b.htm',
            '<!--{embed name="outer_pc.htm"}--><!--{block name="t"}-->A<!--{parent}-->B'
            . '<!--{component name="inner_pc.htm"}--><!--{block name="u"}-->U<!--{parent}-->V<!--{/block}--><!--{/component}-->'
            . '<!--{/block}--><!--{/embed}-->');
        $this->assertEquals('<o>AOTB<i>UIUV</i></o>', $this->renderWithBlocks('p5b.htm'),
            '嵌套组件双 parent：内外层帧与占位符替换互不串扰');

        // ⑤c 骨架默认内容内嵌组件 + parent 正路径：调用 parent 时默认内容（含内层组件）完整渲染
        self::writeTemplate($this->root, 'lazy_ok.htm',
            '<h3><!--{block name="t"}-->D<!--{component name="inner_pc.htm"}--><!--{block name="u"}-->X<!--{/block}--><!--{/component}--><!--{/block}--></h3>');
        self::writeTemplate($this->root, 'p5c.htm',
            '<!--{embed name="lazy_ok.htm"}--><!--{block name="t"}-->P[<!--{parent}-->]<!--{/block}--><!--{/embed}-->');
        $this->assertEquals('<h3>P[D<i>X</i>]</h3>', $this->renderWithBlocks('p5c.htm'),
            '骨架默认内容内嵌组件在 parent 调用时完整渲染并注入');

        // ⑥ 非组件上下文 parent 仍输出空（零回归）
        self::writeTemplate($this->root, 'bare_parent.htm', 'A<!--{parent}-->B');
        $this->assertEquals('AB', $this->renderWithBlocks('bare_parent.htm'),
            '零回归：组件外孤立 parent 仍输出空');
    }

    /** E③a：组件 props 契约（默认值 / 覆盖优先级 / 必填与类型校验 / 保留字 / 非组件 no-op / 异常自愈） */
    public function testComponentPropsContract()
    {
        self::writeTemplate($this->root, 'form_card.htm',
            '<!--{props title="未命名" kind:required count:int="0" tags:array}-->'
            . '<div>{$title}|{$kind}|{$count}|{echo count($tags)}</div>');

        // ① 默认值兜底
        $p1 = 'pr1_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p1,
            '<!--{embed name="form_card.htm" kind="primary"}--><!--{/embed}-->');
        $this->assertEquals('<div>未命名|primary|0|0</div>', $this->render($p1),
            'props 默认值兜底（title/count/tags 默认值生效）');

        // ② k="v" 与 with 覆盖默认值
        $p2 = 'pr2_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p2,
            '<!--{embed name="form_card.htm" with=["title" => "W", "tags" => array(1, 2)] kind="info"}--><!--{/embed}-->');
        $this->assertEquals('<div>W|info|0|2</div>', $this->render($p2),
            'with 传参覆盖 props 默认值');

        // ③ 必填缺失 halt（子进程 exit != 0，点名组件与缺失键）
        $p3 = 'pr3_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p3, '<!--{embed name="form_card.htm"}--><!--{/embed}-->');
        $boot = self::bootstrapCode($this->root)
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $f3 = tempnam(sys_get_temp_dir(), 'zpte_pr3_');
        file_put_contents($f3, "<?php\n" . $boot . 'Zpte::outString(' . var_export($p3, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $out3 = self::runScriptFile($f3, array(), $rc3);
        @unlink($f3);
        $this->assertTrue($rc3 !== 0 && strpos($out3, 'form_card.htm') !== false && strpos($out3, 'kind') !== false,
            '缺少必填 prop kind 时明确 halt 并点名组件与键（exit=' . $rc3 . '）');

        // ④ 类型错误 halt（count="abc" 期望 int）
        $p4 = 'pr4_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p4,
            '<!--{embed name="form_card.htm" kind="x" count="abc"}--><!--{/embed}-->');
        $f4 = tempnam(sys_get_temp_dir(), 'zpte_pr4_');
        file_put_contents($f4, "<?php\n" . $boot . 'Zpte::outString(' . var_export($p4, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $out4 = self::runScriptFile($f4, array(), $rc4);
        @unlink($f4);
        $this->assertTrue($rc4 !== 0 && strpos($out4, 'count') !== false && strpos($out4, 'int') !== false,
            'prop count 类型不符时明确 halt 并点名期望 int（exit=' . $rc4 . '）');

        // ⑤ 保留字拒绝声明（name/key/with/only）
        self::writeTemplate($this->root, 'bad_props.htm', '<!--{props name="x"}-->x');
        $p5 = 'pr5_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p5, '<!--{embed name="bad_props.htm"}--><!--{/embed}-->');
        $f5 = tempnam(sys_get_temp_dir(), 'zpte_pr5_');
        file_put_contents($f5, "<?php\n" . $boot . 'Zpte::outString(' . var_export($p5, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $out5 = self::runScriptFile($f5, array(), $rc5);
        @unlink($f5);
        $this->assertTrue($rc5 !== 0 && strpos($out5, 'props') !== false,
            'props 声明保留字 name 时明确拒绝');

        // ⑤b P1：literal 块与模板注释内的 props 示例不得被运行期误解析为契约
        self::writeTemplate($this->root, 'doc_card.htm',
            '<!--{literal}--><!--{props ghost:required}--><!--{/literal}-->'
            . '<!--{* <!--{props ghost2:required}--> *}--><span>文档组件</span>');
        $p5b = 'pr5b_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p5b, '<!--{embed name="doc_card.htm"}--><!--{/embed}-->');
        $this->assertEquals('<!--{props ghost:required}--><span>文档组件</span>', $this->render($p5b),
            'literal 内 props 示例按字面输出且不触发必填校验，注释内 props 被剥离');

        // ⑤c P2：未知类型别名（integer）编译期/解析期明确拒绝并提示合法类型
        self::writeTemplate($this->root, 'bad_type.htm', '<!--{props n:integer="0"}-->x');
        $p5c = 'pr5c_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p5c, '<!--{embed name="bad_type.htm" with=["n" => 5]}--><!--{/embed}-->');
        $f5c = tempnam(sys_get_temp_dir(), 'zpte_pr5c_');
        file_put_contents($f5c, "<?php\n" . $boot . 'Zpte::outString(' . var_export($p5c, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $out5c = self::runScriptFile($f5c, array(), $rc5c);
        @unlink($f5c);
        $this->assertTrue($rc5c !== 0 && strpos($out5c, '未知类型') !== false && strpos($out5c, 'int') !== false,
            '未知 prop 类型 integer 明确报错并提示合法类型（exit=' . $rc5c . '）');

        // ⑤d P3：k="v" 合法数字/布尔字面量与默认值同口径自动强转；非法字符串仍 halt
        $p5d = 'pr5d_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p5d,
            '<!--{embed name="form_card.htm" kind="x" count="3"}--><!--{/embed}-->');
        $this->assertEquals('<div>未命名|x|3|0</div>', $this->render($p5d),
            'k="v" 传 count="3" 自动强转为 int（与默认值 coerce 对称）');

        // ⑤e P4：重复声明同名 prop 明确拒绝（fail-loud）
        self::writeTemplate($this->root, 'dup_prop.htm', '<!--{props a="1" a:int="2"}-->x');
        $p5e = 'pr5e_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p5e, '<!--{embed name="dup_prop.htm"}--><!--{/embed}-->');
        $f5e = tempnam(sys_get_temp_dir(), 'zpte_pr5e_');
        file_put_contents($f5e, "<?php\n" . $boot . 'Zpte::outString(' . var_export($p5e, true) . ', '
            . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $out5e = self::runScriptFile($f5e, array(), $rc5e);
        @unlink($f5e);
        $this->assertTrue($rc5e !== 0 && strpos($out5e, '重复声明') !== false,
            '重复声明同名 prop 明确报错（exit=' . $rc5e . '）');

        // ⑥ 非组件上下文 props 标签零输出无副作用
        $p6 = 'pr6_' . uniqid() . '.htm';
        self::writeTemplate($this->root, $p6, '<!--{props title="x"}-->正文');
        $this->assertEquals('正文', $this->render($p6), '非组件上下文 props 为 no-op');

        // ⑦ 异常模式（tpl_error_mode=exception）：props 校验抛异常后栈/OB 无泄漏，后续正常渲染不受影响
        $bootEx = self::bootstrapCode($this->root)
            . "\$GLOBALS['siteConf']['tpl_error_mode'] = 'exception';\n"
            . "require_once " . var_export(self::baseDir() . '/plugins/component.php', true) . ";\n";
        $f7 = tempnam(sys_get_temp_dir(), 'zpte_pr7_');
        file_put_contents($f7,
            "<?php\n" . $bootEx
            . 'try { Zpte::outString(' . var_export($p3, true) . ', ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . '); }'
            . 'catch (Exception $e) { echo "CAUGHT;"; }'
            . 'echo Zpte::outString(' . var_export($p1, true) . ', ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $out7 = self::runScriptFile($f7, array(), $rc7);
        @unlink($f7);
        $this->assertTrue($rc7 === 0 && $out7 === 'CAUGHT;<div>未命名|primary|0|0</div>',
            '异常模式 props 失败被捕获后无陈帧/OB 泄漏，后续组件渲染正常（实际: ' . trim($out7) . '）');
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zpte 组件与槽插件测试\n";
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
        $this->testEmbedWithBlockSkeleton();
        $this->testEmbedWithExpressionAttrs();
        $this->testNonAsciiBlockNameEmbed();
        $this->testWithKeywordInsideAttrValue();
        $this->testComponentEdgeCasesClosure();
        $this->testEmbedBlockAndParentSupport();
        $this->testComponentPropsContract();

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
