<?php
/**
 * 发射模型重构测试（P1+P2 批：单引号静态 + echo 参数合并）
 *
 * 背景：历史产物形态为 heredoc 状态机——静态文本住在 heredoc 内、
 * 指令 PHP 代码岛在 heredoc 之间（close+reopen 过渡），且每个静态块
 * 被迫带 \r\n 填充（heredoc 闭合标签顶格行首约束），阶段 13 再对
 * heredoc 内容做 $ 转义。该形态的问题：
 *   1. 每个静态块 2 个填充换行混入渲染输出（输出≠模板原文）；
 *   2. 每个输出 token 独立 echo 语句（<span>{$it}</span> = 3 条语句）；
 *   3. 产物体积与解析成本高（标签行 + 填充）。
 *
 * 锁定契约（新发射模型）：
 * 1. 产物无 heredoc 标签（<<<Z_ / Z_xxx_Y; 不出现）；
 * 2. 静态文本以单引号串发射（转义仅 \ 与 '，$ 天然安全）；
 * 3. 相邻「静态 + 输出表达式 + 静态」合并为单条多参数 echo
 *    （<span>{$it}</span> → echo '<span>', ($it), '</span>';）；
 * 4. 渲染输出与模板原文逐字节一致（无填充换行）；
 * 5. 未注册过滤器仍在编译期点名 halt（诊断不因模型重构丢失）；
 * 6. literal 块保持 nowdoc 零转义隔离；
 * 7. autoescape/过滤器链/ICU 等输出语义零变化（渲染结果断言）。
 */

require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../Template.php';

class EmitModelTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_emit_');
        $GLOBALS['siteConf'] = array(
            'tplDir' => $this->root . 'tpl/',
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tpl_product_syntax' => 'quote', // 本套件锁定 quote 形态
        );
        @mkdir($this->root . 'tpl', 0777, true);
        @mkdir($this->root . 'cache', 0777, true);
        require_once __DIR__ . '/../plugins/filters.php'; // |upper 链测试随 filters 插件
    }

    private function compileTpl($tpl, $name = 't.htm')
    {
        return Zandy_Template::parse($tpl, $this->root . 'tpl/', $this->root . 'cache/', $name);
    }

    private function renderTpl($tpl, $vars, $name = 't.htm')
    {
        file_put_contents($this->root . 'tpl/' . $name, $tpl);
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        $out = Zandy_Template::outString($name, $this->root . 'tpl/', $this->root . 'cache/');
        foreach ($vars as $k => $v) {
            unset($GLOBALS[$k]);
        }
        return $out;
    }

    public function runAll()
    {
        // ZPTE_PRODUCT_SYNTAX 环境变量（全套件×三形态矩阵钩子）覆盖
        // siteConf——本套件锁定 quote 形态产物结构，env 覆盖为其他形态
        // 时结构断言无意义，整体跳过（三形态语义等价由
        // ThreeFormConsistencyTest 独立锁定）
        $envOverride = getenv('ZPTE_PRODUCT_SYNTAX');
        if (is_string($envOverride) && strtolower(trim($envOverride)) !== 'quote' && trim($envOverride) !== '') {
            echo "（ZPTE_PRODUCT_SYNTAX={$envOverride} 覆盖生效——quote 形态结构断言跳过）\n";
            $ok = $this->summary('发射模型重构（env 覆盖跳过）');
            self::cleanupRoots();
            return $ok;
        }
        $this->testNoHeredocLabels();
        $this->testSingleQuotedStatic();
        $this->testMergedEchoPerItem();
        $this->testOutputByteFaithful();
        $this->testUnregisteredFilterStillHalts();
        $this->testLiteralNowdocIsolated();
        $this->testRenderSemanticsUnchanged();

        $ok = $this->summary('发射模型重构（单引号静态 + echo 合并）');
        self::cleanupRoots();
        return $ok;
    }

    /** 契约 1：产物无 heredoc 标签 */
    public function testNoHeredocLabels()
    {
        $code = $this->compileTpl('<!--{foreach $items as $it}--><span>{$it}</span><!--{/foreach}-->');
        $this->assertFalse(strpos($code, '<<<Z_') !== false, '产物不得含 heredoc 开始标签');
        $this->assertFalse(preg_match('/^Z_[a-f0-9]{32}_Y;$/m', $code) === 1, '产物不得含 heredoc 结束标签行');
    }

    /** 契约 2：静态文本单引号发射（含 $ 与引号的转义正确性） */
    public function testSingleQuotedStatic()
    {
        $code = $this->compileTpl("<p>价格 \$100 & 'quote' \\back</p>");
        $this->assertTrue(strpos($code, "echo '<p>价格 \$100 & \\'quote\\' \\\\back</p>';") !== false, '静态文本应为单引号串（$ 免转义、引号/反斜杠转义）');
    }

    /** 契约 3：相邻静态+输出合并为单条多参数 echo */
    public function testMergedEchoPerItem()
    {
        $code = $this->compileTpl('<!--{foreach $items as $it}--><span class="it">{$it}</span><!--{/foreach}-->');
        // 每项一条合并 echo：静态开 + 表达式 + 静态闭
        $this->assertTrue(
            strpos($code, "echo '<span class=\"it\">',(\$it),'</span>';") !== false,
            '每项应为单条合并 echo（静态+表达式+静态）'
        );
        // 不得残留独立的 span 开/闭 echo
        $this->assertFalse(substr_count($code, 'echo ') > 3, '合并后 echo 语句数应显著减少（开+循环体合并+闭 ≤3）');
    }

    /** 契约 4：渲染输出与模板原文逐字节一致（无填充换行） */
    public function testOutputByteFaithful()
    {
        $tpl = '<div>A</div><!--{foreach $items as $it}--><span>{$it}</span><!--{/foreach}--><div>B</div>';
        $out = $this->renderTpl($tpl, array('items' => array('x', 'y')));
        $this->assertEquals('<div>A</div><span>x</span><span>y</span><div>B</div>', $out, '渲染输出须与模板原文逐字节一致（无 heredoc 填充换行）');
    }

    /** 契约 5：未注册过滤器仍编译期点名 halt（子进程隔离——halt 是 exit） */
    public function testUnregisteredFilterStillHalts()
    {
        $body = self::bootstrapCode($this->root)
            . "file_put_contents(\$GLOBALS['siteConf']['tplBaseDir'] . 'halt.htm', '{\$v|nonexistent_filter_xyz}');\n"
            . "Zandy_Template::outString('halt.htm', \$GLOBALS['siteConf']['tplBaseDir'], \$GLOBALS['siteConf']['tplCacheBaseDir']);\n";
        $out = self::runPhp($body, $stderr);
        $this->assertTrue(
            strpos($out, '未注册的过滤器') !== false || strpos($stderr, '未注册的过滤器') !== false,
            '未注册过滤器仍在编译期点名 halt（诊断不因发射模型重构丢失）'
        );
    }

    /** 契约 6：literal 块保持 nowdoc 零转义隔离 */
    public function testLiteralNowdocIsolated()
    {
        $tpl = "<!--{literal}-->\$not_var \\raw 'quote'<!--{/literal}-->";
        $out = $this->renderTpl($tpl, array());
        $this->assertEquals("\$not_var \\raw 'quote'", $out, 'literal 块内容零转义原样输出');
    }

    /** 契约 7：输出语义零变化（转义/过滤器链/循环） */
    public function testRenderSemanticsUnchanged()
    {
        $out = $this->renderTpl(
            '<!--{foreach $items as $it}-->[{$it|upper}]<!--{/foreach}-->',
            array('items' => array('a', 'b'))
        );
        $this->assertEquals('[A][B]', $out, '过滤器链渲染语义不变');

        $out2 = $this->renderTpl('{$v}', array('v' => '<b>&</b>'));
        $this->assertEquals('<b>&</b>', $out2, '默认不转义语义不变');
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new EmitModelTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
