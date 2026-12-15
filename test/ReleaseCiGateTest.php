<?php
/**
 * 发布 CI 验绿脚本（scripts/check-ci-green.sh）契约测试
 *
 * 守护 release.yml 的 verify-ci 判定逻辑：
 * - 普通 CI（ci.yml）最新 run 为 completed + success → 放行（exit 0）
 * - 进行中 / 排队中 → 拒绝（exit 1，提示等待全绿）
 * - 失败 / 取消 → 拒绝（exit 1）
 * - 无运行记录 / 非法 JSON → 拒绝（exit 1）
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class ReleaseCiGateTest extends TestKit
{
    private function runGateBash(array $payload, &$out = '')
    {
        $script = self::baseDir() . '/scripts/check-ci-green.sh';
        $jsonFile = tempnam(sys_get_temp_dir(), 'zpte_cigate_');
        file_put_contents($jsonFile, json_encode($payload));
        $lines = array();
        $rc = 0;
        exec('bash ' . escapeshellarg($script) . ' ' . escapeshellarg($jsonFile) . ' 2>&1', $lines, $rc);
        @unlink($jsonFile);
        $out = implode("\n", $lines);
        return $rc;
    }

    public function run()
    {
        $green = array('workflow_runs' => array(
            array('id' => 101, 'status' => 'completed', 'conclusion' => 'success'),
        ));
        $this->assertTrue($this->runGateBash($green, $out1) === 0 && strpos($out1, '全绿') !== false,
            'completed + success 放行（实际: ' . trim($out1) . '）');

        $running = array('workflow_runs' => array(
            array('id' => 102, 'status' => 'in_progress', 'conclusion' => null),
        ));
        $this->assertTrue($this->runGateBash($running, $out2) !== 0 && strpos($out2, '尚未完成') !== false,
            'in_progress 拒绝并提示等待（实际: ' . trim($out2) . '）');

        $failed = array('workflow_runs' => array(
            array('id' => 103, 'status' => 'completed', 'conclusion' => 'failure'),
        ));
        $this->assertTrue($this->runGateBash($failed, $out3) !== 0 && strpos($out3, '未通过') !== false,
            'failure 拒绝发版（实际: ' . trim($out3) . '）');

        $empty = array('workflow_runs' => array());
        $this->assertTrue($this->runGateBash($empty, $out4) !== 0 && strpos($out4, '无有效普通 CI 运行记录') !== false,
            '无运行记录拒绝发版（实际: ' . trim($out4) . '）');

        // 取最新一次 run（列表首条）：旧 run 失败但最新 run 重跑成功 → 放行
        $rerun = array('workflow_runs' => array(
            array('id' => 105, 'status' => 'completed', 'conclusion' => 'success'),
            array('id' => 104, 'status' => 'completed', 'conclusion' => 'failure'),
        ));
        $this->assertTrue($this->runGateBash($rerun, $out5) === 0,
            '取最新一次 run（重跑成功即放行）');

        // 最新 run 被取消（如并发组取消旧 run），跳过 cancelled 取最近一条有效终态 run
        $cancelledFirst = array('workflow_runs' => array(
            array('id' => 107, 'status' => 'completed', 'conclusion' => 'cancelled'),
            array('id' => 106, 'status' => 'completed', 'conclusion' => 'success'),
        ));
        $this->assertTrue($this->runGateBash($cancelledFirst, $out6) === 0,
            '跳过 cancelled 取最近一条有效终态 run（重跑成功即放行）');

        return $this->summary('发布 CI 验绿门禁');
    }
}

$test = new ReleaseCiGateTest();
exit($test->run() ? 0 : 1);
