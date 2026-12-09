<?php
/**
 * 目录存在性 memo 外部清缓存自愈测试（mkdir memo 回归锁）
 *
 * 锁定契约（针对 15173d2 引入、本批次修复的回归）：
 * 1. 渲染后外部删除整个缓存目录树（模拟生产清缓存/部署窗口），
 *    后续渲染必须自愈：重建目录树、产物正确、输出与首次渲染一致；
 * 2. 不得触发 "is not a valid cache path" halt——15173d2 的 mkdir
 *    存在性 memo 跨外部删除失效，is_dir 缺失 + memo 命中导致
 *    buildCacheArtifactPath 跳过目录重建、validatePathInBase halt；
 * 3. 多轮"渲染 → 外部清缓存 → 渲染"循环稳定（部署窗口反复发生）；
 * 4. 循环类指令（foreach/loop-else）在自愈渲染后输出一致。
 *
 * 注：halt 是进程级 exit(255)——回归发生时本套件直接以非零退出码
 * 失败（run_tests.sh 的 run_test 语义），后续套件由 run_tests.sh 继续执行。
 *
 * 运行时架构注记（防止回退）：
 *   - 修复机制：buildCacheArtifactPath 在 self::mkdir 后增加 is_dir
 *     复检；缺失则清空 self::$dirExistMemo 并强制重建目录树。
 *     热路径仍为 memo 命中（省 3-4 次 stat），仅外部删除后首轮付出
 *     重建成本；
 *   - 不要把 memo 改回"零 stat 直返 true"——那正是本回归的根源。
 */

require_once __DIR__ . '/lib/TestKit.php';

class DirMemoExternalClearTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_dirmemo_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
        require_once __DIR__ . '/../plugins/filters.php'; // |upper 链测试随 filters 插件
    }

    /** 递归删除目录树（模拟生产清缓存/部署窗口的外部删除） */
    private function nukeTree($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        if (is_dir($dir)) {
            @rmdir($dir);
        }
    }

    /** 渲染一轮（outString 完整生产入口）并返回输出 */
    private function renderOnce($tplFile, $vars)
    {
        $GLOBALS['a'] = isset($vars['a']) ? $vars['a'] : true;
        $GLOBALS['items'] = $vars['items'];
        $out = Zandy_Template::outString('bench.htm', $this->root . 'tpl/', $this->root . 'cache/');
        unset($GLOBALS['a'], $GLOBALS['items']);
        return $out;
    }

    public function runAll()
    {
        $this->testExternalClearSelfHeal();
        $this->testRepeatedExternalClearCycles();

        $ok = $this->summary('目录存在性 memo 外部清缓存自愈');
        self::cleanupRoots();
        return $ok;
    }

    /** 主契约：外部清缓存后渲染自愈且输出一致 */
    public function testExternalClearSelfHeal()
    {
        $tpl = '<!--{if $a}--><ul><!--{foreach $items as $it}--><li>{$it}</li><!--{/foreach}--></ul><!--{/if}-->';
        file_put_contents($this->root . 'tpl/bench.htm', $tpl);
        $vars = array('a' => true, 'items' => array('甲', '乙', '丙'));

        $out1 = $this->renderOnce('bench.htm', $vars);
        $this->assertTrue(strpos($out1, '<li>甲</li>') !== false, '首次渲染包含循环项输出');

        // 外部删除整个缓存目录树（引擎进程外操作——memo 无法感知）
        $this->nukeTree($this->root . 'cache/');

        // 自愈渲染：不得 halt（回归发生时本进程 exit 255，套件失败）
        $out2 = $this->renderOnce('bench.htm', $vars);
        $this->assertTrue(strpos($out2, '<li>甲</li>') !== false, '外部清缓存后渲染自愈且包含循环项输出');
        $this->assertEquals($out1, $out2, '外部清缓存前后渲染输出逐字节一致');
    }

    /** 反复清缓存循环（部署窗口反复发生的稳态场景） */
    public function testRepeatedExternalClearCycles()
    {
        $tpl = '<!--{foreach $items as $it}--><b>{$it|upper}</b><!--{/foreach}-->';
        file_put_contents($this->root . 'tpl/cycle.htm', $tpl);
        $vars = array('items' => array('甲', '乙'));

        $first = $this->renderOnce('cycle.htm', $vars);
        for ($cycle = 1; $cycle <= 3; $cycle++) {
            $this->nukeTree($this->root . 'cache/');
            $out = $this->renderOnce('cycle.htm', $vars);
            $this->assertTrue(strpos($out, 'Array') === false, "第 {$cycle} 轮外部清缓存后输出不含 Array 字样");
            $this->assertEquals($first, $out, "第 {$cycle} 轮外部清缓存后输出一致（|upper 插件链生效）");
        }
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new DirMemoExternalClearTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
