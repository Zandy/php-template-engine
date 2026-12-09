<?php
/**
 * foreach 循环包装按需生成测试（P3 批：无 foreach-else → 裸 foreach）
 *
 * 背景：compileForeachOpen 历史实现无条件生成循环包装
 * （$__zpte_fe_had 标志 + $__zpte_fe_src 源物化 + is_array/sizeof/
 * instanceof 三重守卫 + 每项 had=true 重设）——这些簿记的**唯一消费者**
 * 是 foreach-else 的空态判定。块内没有 foreach-else 时全部是无效语句
 * （200KB 合成模板 239 单元 ≈ 2600 条多余语句 ≈ 渲染 0.1-0.15ms）。
 *
 * 锁定契约：
 * 1. 无 foreach-else 的 foreach：产物为裸 `foreach (数据源 as 目标) {`，
 *    不含 __zpte_fe_had_ / __zpte_fe_src_ / 守卫语句；
 * 2. 含 foreach-else 的 foreach：保持完整包装（had 标志 + 空态判定）
 *    ——行为零变化；
 * 3. 嵌套混合：外层有 else、内层无 else——外层完整包装、内层裸形态
 *    （lookahead 配对扫描必须按嵌套深度归属，内层 else 不算外层的）；
 * 4. 引用遍历（as &$v）无 else：裸 foreach 直接绑定（原守卫双求值
 *    路径仅在 else 场景需要）；
 * 5. 渲染输出零变化：有/无 else、空/非空数据，渲染结果与历史一致；
 * 6. 空 Traversable + foreach-else：空态分支（had 标志语义）不变。
 *
 * 注：产物形态断言基于 Zandy_Template::parse() 返回的产物源码。
 */

require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../Template.php';

class LoopWrapperSlimTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_loopw_');
        $GLOBALS['siteConf'] = array(
            'tplDir' => $this->root . 'tpl/',
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
        @mkdir($this->root . 'tpl', 0777, true);
        @mkdir($this->root . 'cache', 0777, true);
    }

    /** 编译模板并返回产物源码 */
    private function compileTpl($tpl, $name = 't.htm')
    {
        return Zandy_Template::parse($tpl, $this->root . 'tpl/', $this->root . 'cache/', $name);
    }

    /** 渲染模板（写源文件 + outString 生产入口） */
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
        $this->testPlainForeachBare();
        $this->testForeachElseKeepsWrapper();
        $this->testNestedMixed();
        $this->testReferenceIterationBare();
        $this->testRenderOutputUnchanged();
        $this->testRenderElseBranch();

        $ok = $this->summary('foreach 循环包装按需生成');
        self::cleanupRoots();
        return $ok;
    }

    /** 契约 1：无 foreach-else → 裸 foreach（无簿记语句） */
    public function testPlainForeachBare()
    {
        $code = $this->compileTpl('<!--{foreach $items as $it}-->{$it}<!--{/foreach}-->');
        $this->assertFalse(strpos($code, '__zpte_fe_had_') !== false, '无 else 的 foreach 产物不得含 had 簿记变量');
        $this->assertFalse(strpos($code, '__zpte_fe_src_') !== false, '无 else 的 foreach 产物不得含源物化变量');
        $this->assertTrue(strpos($code, 'foreach ($items as $it)') !== false, '无 else 的 foreach 产物应为裸 foreach');
    }

    /** 契约 2：含 foreach-else → 保持完整包装（行为零变化） */
    public function testForeachElseKeepsWrapper()
    {
        $code = $this->compileTpl('<!--{foreach $items as $it}-->{$it}<!--{foreach-else}-->空<!--{/foreach}-->');
        $this->assertTrue(strpos($code, '__zpte_fe_had_') !== false, '含 else 的 foreach 必须保留 had 簿记');
        $this->assertTrue(strpos($code, 'if(!$') !== false, '含 else 的 foreach 必须保留空态判定');
    }

    /** 契约 3：嵌套混合——外层 else 完整包装、内层无 else 裸形态 */
    public function testNestedMixed()
    {
        $tpl = '<!--{foreach $rows as $row}-->'
            . '<!--{foreach $row[\'items\'] as $it}-->{$it}<!--{/foreach}-->'
            . '<!--{foreach-else}-->外层空<!--{/foreach}-->';
        $code = $this->compileTpl($tpl);
        // 外层（有 else）保留 had；内层（无 else）不得有自己的 had
        $hadCount = substr_count($code, '__zpte_fe_had_');
        $this->assertTrue($hadCount >= 2, '外层含 else：had 变量声明 + 空态判定至少 2 处');
        // 内层裸 foreach：直接 foreach ($row['items'] as $it)
        $this->assertTrue(strpos($code, 'foreach ($row[\'items\'] as $it)') !== false, '内层无 else 应为裸 foreach');
        // 源物化只属于外层完整包装（赋值+is_array+sizeof+instanceof+foreach
        // 共 5 处引用）；内层裸形态零物化——总数恰为 5
        $this->assertEquals(5, substr_count($code, '__zpte_fe_src_'), '源物化只应出现在外层完整包装（内层裸形态零物化）');
    }

    /** 契约 4：引用遍历无 else → 裸 foreach 直接绑定 */
    public function testReferenceIterationBare()
    {
        $code = $this->compileTpl('<!--{foreach $items as &$it}-->{$it}<!--{/foreach}-->');
        $this->assertFalse(strpos($code, '__zpte_fe_had_') !== false, '引用遍历无 else 不得含 had 簿记');
        $this->assertTrue(strpos($code, 'foreach ($items as &$it)') !== false, '引用遍历无 else 应为裸 foreach');
    }

    /** 契约 5：渲染输出与历史一致（普通循环） */
    public function testRenderOutputUnchanged()
    {
        $out = $this->renderTpl(
            '<!--{foreach $items as $it}-->[{$it}]<!--{/foreach}-->',
            array('items' => array('a', 'b', 'c'))
        );
        $this->assertEquals('[a][b][c]', $out, '普通循环渲染输出不变');
    }

    /** 契约 6：foreach-else 空态语义不变（空数组走 else，非空走循环） */
    public function testRenderElseBranch()
    {
        $tpl = '<!--{foreach $items as $it}-->[{$it}]<!--{foreach-else}-->空<!--{/foreach}-->';
        $outEmpty = $this->renderTpl($tpl, array('items' => array()));
        $this->assertEquals('空', $outEmpty, '空数组渲染走 foreach-else 分支');
        $outFull = $this->renderTpl($tpl, array('items' => array('a')));
        $this->assertEquals('[a]', $outFull, '非空数组渲染走循环体');
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new LoopWrapperSlimTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
