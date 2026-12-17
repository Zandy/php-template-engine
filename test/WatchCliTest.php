<?php
/**
 * watch CLI 测试（scripts/watch.php）
 *
 * 覆盖：初始快照识别 .zpte / .zpte.htm / .htm 且排除 .php；
 * 运行期修改 .zpte 触发强制重编译。
 * 就绪等待全程使用 stream_select（设超时上限，禁止固定 usleep 赌时序）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class WatchCliTest extends TestKit
{
    public function run()
    {
        $root = self::makeRoot('zpte_watch_cli_');
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        file_put_contents($tplDir . 'a.zpte', 'A1-{$v}');
        file_put_contents($tplDir . 'b.zpte.htm', 'B1-{$v}');
        file_put_contents($tplDir . 'c.htm', 'C1-{$v}');
        file_put_contents($tplDir . 'd.php', '<?php echo "D";');

        $script = dirname(__DIR__) . '/scripts/watch.php';
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
            . ' ' . escapeshellarg($tplDir) . ' ' . escapeshellarg($cacheDir) . ' 1';
        $descriptors = array(
            0 => array('pipe', 'r'),
            1 => array('pipe', 'w'),
            2 => array('pipe', 'w'),
        );
        $pipes = array();
        $options = self::isWindows() ? array('bypass_shell' => true) : array();
        $proc = proc_open($cmd, $descriptors, $pipes, null, null, $options);
        $this->assertTrue(is_resource($proc), 'watch 子进程启动成功');
        if (!is_resource($proc)) {
            TestKit::cleanupRoots();
            return $this->summary('watch CLI 测试');
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        try {
            // ① 初始快照：a.zpte + b.zpte.htm + c.htm = 3（d.php 不计入）
            $ready = $this->waitForOutput($pipes[1], $pipes[2], $stdout, $stderr, '[watch] 初始快照:', 15);
            $this->assertTrue($ready, 'watch 输出初始快照（stream_select 就绪）', 'stdout=' . var_export($stdout, true) . ' stderr=' . var_export($stderr, true));
            $this->assertTrue(
                strpos($stdout, '[watch] 初始快照: 3 个模板') !== false,
                '初始快照数为 3（识别 .zpte / .zpte.htm / .htm，排除 .php）',
                '实际输出: ' . var_export($stdout, true)
            );

            // ② 修改 a.zpte（改变 size，规避同秒 mtime 相同），等待重编译日志
            file_put_contents($tplDir . 'a.zpte', 'A2-CHANGED-{$v}-LONGER');
            clearstatcache(true, $tplDir . 'a.zpte');
            $recompiled = $this->waitForOutput($pipes[1], $pipes[2], $stdout, $stderr, '[watch] 重编译 a.zpte', 15);
            $this->assertTrue(
                $recompiled,
                '修改 a.zpte 后触发 [watch] 重编译 a.zpte',
                'stdout=' . var_export($stdout, true) . ' stderr=' . var_export($stderr, true)
            );
        } finally {
            $this->stopProcess($proc, $pipes);
            TestKit::cleanupRoots();
        }

        return $this->summary('watch CLI 测试');
    }

    /**
     * stream_select 阻塞等待目标输出出现（带超时上限）
     */
    private function waitForOutput($stdoutPipe, $stderrPipe, &$stdout, &$stderr, $needle, $timeoutSec)
    {
        $deadline = microtime(true) + $timeoutSec;
        while (true) {
            if (strpos($stdout, $needle) !== false) {
                return true;
            }
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                return false;
            }
            $sec = (int)$remaining;
            $usec = (int)(($remaining - $sec) * 1000000);
            if ($sec === 0 && $usec === 0) {
                $usec = 1000;
            }
            $read = array($stdoutPipe, $stderrPipe);
            $write = null;
            $except = null;
            $n = @stream_select($read, $write, $except, $sec, $usec);
            if ($n === false) {
                // Windows 不支持对 proc_open 管道 select：非阻塞排空后再让出片刻重试
                $stdout .= $this->drainPipe($stdoutPipe);
                $stderr .= $this->drainPipe($stderrPipe);
                usleep(10000);
                continue;
            }
            if ($n > 0) {
                if (in_array($stdoutPipe, $read, true)) {
                    $stdout .= $this->drainPipe($stdoutPipe);
                }
                if (in_array($stderrPipe, $read, true)) {
                    $stderr .= $this->drainPipe($stderrPipe);
                }
            }
        }
    }

    /**
     * 非阻塞读取管道当前可用字节
     */
    private function drainPipe($pipe)
    {
        $chunk = fread($pipe, 8192);
        return (is_string($chunk) && $chunk !== '') ? $chunk : '';
    }

    /**
     * 终止并收割 watch 子进程，关闭全部管道，确保零残留进程
     */
    private function stopProcess($proc, $pipes)
    {
        if (is_resource($proc)) {
            $st = proc_get_status($proc);
            if ($st['running']) {
                proc_terminate($proc, 9);
            }
        }
        foreach ($pipes as $p) {
            if (is_resource($p)) {
                fclose($p);
            }
        }
        if (is_resource($proc)) {
            proc_close($proc);
        }
    }
}

$test = new WatchCliTest();
exit($test->run() ? 0 : 1);
