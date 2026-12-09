<?php
/**
 * 穷举发布门（打 tag 前运行一次）
 *
 * 7 个可嵌套块级指令 × 深度 1-5 全序列枚举（结构平衡模板）：
 *   7 + 49 + 343 + 2401 + 16807 = 19,607 模板
 *
 * 每个模板断言：零 halt、零异常、无标签字面泄漏（输出不含 `<!--{`）。
 * 定位：一次性发布门——不进常规 CI（逐 case 子进程隔离是 halt 不可
 * 捕获所必需的，会让 CI 时长 ×170；常规守卫由 NestCombMatrixTest 的
 * 49 组合矩阵 + 30 轮 fuzz 承担）。
 *
 * 用法：php scripts/exhaustive-gate.php [并行度]
 *   默认并行度 8（批渲染 worker 进程数）。实测参考：8 并行约 240s。
 * 退出码：0 = 全部通过；1 = 存在失败（失败清单打印前 20 条）。
 *
 * 实现说明：halt（exit）不可捕获，故按批隔离——60 模板/批、每批独立
 * 子进程；批内 halt 时该批记为失败并保留诊断（--worker 模式重放单批
 * 可精确定位）。
 */

if (isset($argv[2]) && $argv[1] === '--worker') {
    // ---- worker 模式：渲染单个批次 ----
    $gateDir = $argv[2];
    $batchId = $argv[3];
    $list = json_decode(file_get_contents($gateDir . '/batch_' . $batchId . '.json'), true);
    $root = $gateDir . '/w' . $batchId . '/';
    @mkdir($root . 'tpl', 0777, true);
    @mkdir($root . 'cache', 0777, true);
    require __DIR__ . '/../Template.php';
    Zandy_Template::setSiteConf(array('tplBaseDir' => $root . 'tpl/', 'tplCacheBaseDir' => $root . 'cache/'));
    require __DIR__ . '/../plugins/custom-loop.php';
    require __DIR__ . '/../plugins/when-directive.php';
    $pairs = array('p1', 'p2');
    $fails = array();
    foreach ($list as $name => $tpl) {
        file_put_contents($root . 'tpl/' . $name . '.htm', $tpl);
        try {
            $out = Zandy_Template::outString($name . '.htm', $root . 'tpl/', $root . 'cache/', true, array('pairs' => $pairs));
            if (strpos($out, '<!--{') !== false) {
                $fails[] = $name . ':标签字面泄漏';
            }
        } catch (Throwable $e) {
            $fails[] = $name . ':' . mb_substr($e->getMessage(), 0, 80);
        }
    }
    echo count($list) - count($fails) . '/' . count($list) . ($fails ? ' FAILS: ' . implode('; ', $fails) : '');
    exit(0);
}

// ---- 主模式：生成批次 + 并行调度 + 汇总 ----
$parallel = isset($argv[1]) && (int)$argv[1] > 0 ? (int)$argv[1] : 8;

$dirs = array('if', 'foreach', 'for', 'loop', 'autoescape', 'custom-loop', 'when');
$openBody = array(
    'if' => ' true', 'when' => ' true', 'autoescape' => ' html',
    'foreach' => ' $pairs as $vN', 'loop' => ' $pairs as $vN', 'custom-loop' => ' $pairs as $vN',
    'for' => ' $ix = 0; $ix < 2; $ix++',
);
$close = array('if' => '/if', 'when' => 'end-when', 'autoescape' => '/autoescape',
    'foreach' => '/foreach', 'loop' => '/loop', 'custom-loop' => '/custom-loop', 'for' => '/for');

// 枚举深度 1-5 全序列（闭序 = 逆序闭合，结构平衡）
$cases = array();
$stacks = array(array());
for ($depth = 1; $depth <= 5; $depth++) {
    $next = array();
    foreach ($stacks as $stack) {
        foreach ($dirs as $dir) {
            $s = array_merge($stack, array($dir));
            $cases[] = $s;
            $next[] = $s;
        }
    }
    $stacks = $next;
}
$total = count($cases);
echo "穷举模板总数: {$total}（7 指令 × 深度 1-5 全序列）\n";

// 生成批次清单（60/批）到独立临时目录
$gateDir = sys_get_temp_dir() . '/zpte_gate_' . uniqid() . '/';
@mkdir($gateDir, 0777, true);
$batches = array();
foreach (array_chunk($cases, 60) as $bi => $chunk) {
    $list = array();
    foreach ($chunk as $ci => $stack) {
        $tpl = '';
        foreach ($stack as $di => $dir) {
            $body = str_replace('$vN', '$v' . $di, $openBody[$dir]);
            $tpl .= '<!--{' . $dir . $body . '}-->' . 'L' . $di;
        }
        foreach (array_reverse($stack) as $dir) {
            $tpl .= '<!--{' . $close[$dir] . '}-->';
        }
        $list['c' . $ci] = $tpl;
    }
    file_put_contents($gateDir . '/batch_' . $bi . '.json', json_encode($list));
    $batches[] = $bi;
}
echo "批次: " . count($batches) . " × 60，并行度 {$parallel}\n";

// 并行调度（proc_open 同时最多 $parallel 个 worker）
$t0 = microtime(true);
$running = array();
$next = 0;
$allOutput = array();
while ($next < count($batches) || !empty($running)) {
    while (count($running) < $parallel && $next < count($batches)) {
        $bi = $batches[$next++];
        $proc = proc_open(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --worker ' . escapeshellarg($gateDir) . ' ' . escapeshellarg((string)$bi),
            array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes
        );
        if (!is_resource($proc)) {
            $allOutput[$bi] = 'worker 启动失败';
            continue;
        }
        $running[$bi] = array('proc' => $proc, 'pipes' => $pipes);
    }
    foreach (array_keys($running) as $bi) {
        $st = proc_get_status($running[$bi]['proc']);
        if (!$st['running']) {
            $out = stream_get_contents($running[$bi]['pipes'][1]);
            fclose($running[$bi]['pipes'][1]);
            fclose($running[$bi]['pipes'][2]);
            proc_close($running[$bi]['proc']);
            $allOutput[$bi] = trim($out) !== '' ? trim($out) : 'worker 无输出（批内 halt 中断）';
            unset($running[$bi]);
        }
    }
    usleep(20000);
}
$elapsed = microtime(true) - $t0;

// 汇总
$passed = 0;
$totalDone = 0;
$failBatches = array();
foreach ($allOutput as $bi => $out) {
    if (preg_match('/^(\d+)\/(\d+)/', $out, $m)) {
        $passed += (int)$m[1];
        $totalDone += (int)$m[2];
        if ((int)$m[1] !== (int)$m[2]) {
            $failBatches[] = '批 ' . $bi . ': ' . $out;
        }
    } else {
        $failBatches[] = '批 ' . $bi . ': ' . mb_substr($out, 0, 120);
        $totalDone += 60;
    }
}

echo "穷举总耗时: " . sprintf('%.1f', $elapsed) . "s（并行度 {$parallel}）\n";
echo "通过 {$passed}/{$totalDone}\n";

// 清理临时目录
foreach (glob($gateDir . 'w*/tpl/*.htm') as $f) { @unlink($f); }
foreach (array('tpl', 'cache') as $sub) {
    foreach (glob($gateDir . 'w*/' . $sub, GLOB_ONLYDIR) as $d) { @rmdir($d); }
}
foreach (glob($gateDir . '/batch_*.json') as $f) { @unlink($f); }
@rmdir($gateDir);

if ($passed === $totalDone && $totalDone === $total) {
    echo "穷举发布门：全部通过 ✓\n";
    exit(0);
}
echo "穷举发布门：存在失败 ✗\n";
foreach (array_slice($failBatches, 0, 20) as $fb) {
    echo "  - {$fb}\n";
}
exit(1);
