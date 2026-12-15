<?php
/**
 * coverage CLI 测试（scripts/coverage.php 库函数面）
 *
 * 锁定契约（聚合/近似/报告三段，无需 pcov 扩展）：
 * 1. 聚合：多份采集按「同行取最大命中」合并；非法行（<=0）剔除；
 * 2. 可执行行近似：注释/空白/HTML 行剔除，代码行保留；
 * 3. 报告：命中率、未覆盖行区间合并（连续行归并 a-b）、边界标注。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

define('ZPTE_COV_LIB', true); // 库形态：只定义函数，不执行 CLI
require_once __DIR__ . '/../scripts/coverage.php';

class CoverageCliTest extends TestKit
{
    /** 契约 1：聚合取最大 + 非法行剔除 */
    public function testMergeTakesMaxAndDropsInvalid()
    {
        $a = array('/t.php' => array(10 => 1, 12 => 2, 0 => 5, -3 => 9));
        $b = array('/t.php' => array(10 => 4, 15 => 1));
        $agg = zpte_cov_merge(array($a, $b));
        $this->assertEquals(4, $agg['/t.php'][10], '同行取最大命中');
        $this->assertEquals(2, $agg['/t.php'][12], '单侧保留');
        $this->assertEquals(1, $agg['/t.php'][15], '后侧引入');
        $this->assertTrue(!isset($agg['/t.php'][0]) && !isset($agg['/t.php'][-3]), '非正行号剔除');
    }

    /** 契约 2：可执行行近似（注释/空白剔除，代码行保留） */
    public function testCodeLinesApproximation()
    {
        $root = self::makeRoot('zpte_cov_');
        $file = $root . 'fixture.php';
        file_put_contents($file, "<?php\n// 注释行\n\$x = 1;\n\n/* 块注释 */\n\$y = \$x + 1;\necho \$y;\n");
        $lines = zpte_cov_code_lines($file);
        $this->assertTrue(in_array(3, $lines, true), '代码行计入（$x = 1）');
        $this->assertTrue(in_array(6, $lines, true) && in_array(7, $lines, true), '代码行计入（$y/echo）');
        $this->assertTrue(!in_array(2, $lines, true), '注释行剔除');
        $this->assertTrue(!in_array(5, $lines, true), '块注释行剔除');
        self::cleanupRoots();
    }

    /** 契约 3：报告（覆盖率数值 + 连续未覆盖行归并区间 + 边界标注） */
    public function testReportRangesAndRate()
    {
        $root = self::makeRoot('zpte_cov_');
        $file = $root . 'target.php';
        file_put_contents($file, "<?php\n\$a = 1;\n\$b = 2;\n\$c = 3;\n\$d = 4;\n");
        // 可执行行近似 = L1..L5（<?php 起始行计入）；命中 L2/L3/L5 → 未覆盖 L1、L4
        $agg = zpte_cov_merge(array(array($file => array(2 => 1, 3 => 2, 5 => 1))));
        $report = zpte_cov_report($agg, $file, 2, 0);
        $this->assertTrue(strpos($report, '60.00%') !== false, '覆盖率 3/5 = 60.00%（实际: ' . $report . '）');
        $this->assertTrue(strpos($report, '- L1') !== false && strpos($report, '- L4') !== false, '未覆盖区间 L1 与 L4');
        $this->assertTrue(strpos($report, '套件：2 个') !== false, '套件计数展示');
        $this->assertTrue(strpos($report, 'runScriptFile / spawnWorkers 子进程已并入采集') !== false, '采集边界标注');

        // 连续未覆盖行归并（L1-L4 区间）
        $agg2 = zpte_cov_merge(array(array($file => array(5 => 1))));
        $report2 = zpte_cov_report($agg2, $file, 1, 0);
        $this->assertTrue(strpos($report2, '- L1-L4') !== false, '连续行归并为区间 L1-L4');
        self::cleanupRoots();
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zpte coverage CLI 测试\n";
        echo "========================================\n\n";

        $this->testMergeTakesMaxAndDropsInvalid();
        $this->testCodeLinesApproximation();
        $this->testReportRangesAndRate();

        $ok = $this->summary('coverage CLI');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new CoverageCliTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
