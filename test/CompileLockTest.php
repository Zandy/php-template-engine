<?php
/**
 * 并发编译锁测试（v1.10.0，#29）
 *
 * 同一缓存文件的并发编译串行化 + 双重检查（获锁后复检新鲜度，
 * 等待期间其他进程已完成编译则直接复用——惊群消解）。
 * pcntl 可用时做真实并发验证（4 子进程同时编译同一过期模板，
 * 编译计数必须恰为 1）；不可用时跳过并发用例。
 */
require_once __DIR__ . '/../Template.php';

class CompileLockTest
{
    private $pass = 0;
    private $fail = 0;

    private function assert($condition, $message)
    {
        if ($condition) {
            $this->pass++;
            echo "✓ PASS: {$message}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$message}\n";
        }
    }

    private function makeEnv()
    {
        $tplDir = sys_get_temp_dir() . '/zte_lock_' . uniqid() . '/';
        mkdir($tplDir, 0777, true);
        mkdir($tplDir . 'cache/', 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tplDir),
            'tplCacheBaseDir' => $tplDir . 'cache/',
            'tplDir' => $tplDir,
        );
        return $tplDir;
    }

    public function run()
    {
        $this->testLockLifecycle();
        $this->testSequentialCacheHit();
        $this->testConcurrentSingleCompile();

        echo "\n===== 并发编译锁测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    /** 锁文件生命周期：编译后 .lock 存在且已释放（非阻塞独占探测成功） */
    private function testLockLifecycle()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'a.htm', 'A={$x}');
        $cache = Zandy_Template::outCache('a.htm', $tplDir, $tplDir . 'cache/');
        $lockFile = $cache . '.lock';
        $ok = is_file($lockFile);
        if ($ok) {
            $fp = fopen($lockFile, 'c');
            $ok = $fp !== false && flock($fp, LOCK_EX | LOCK_NB);
            if ($ok) {
                flock($fp, LOCK_UN);
            }
            fclose($fp);
        }
        $this->assert($ok, '编译后 .lock 文件存在且锁已释放（非阻塞独占探测成功）');
    }

    /** 顺序调用：第二次为缓存命中，不重复编译 */
    private function testSequentialCacheHit()
    {
        $tplDir = $this->makeEnv();
        $counter = $tplDir . 'compile.count';
        file_put_contents($counter, '');
        Zandy_Template::registerDirective('countcompile', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            return '';
        });
        file_put_contents($tplDir . 'b.htm', 'B<!--{countcompile}-->={$x}');
        // 回拨模板 mtime：避开同秒 mtime 精度陷阱（tplMtime >= cacheMtime 会误判过期）
        touch($tplDir . 'b.htm', time() - 10);
        Zandy_Template::outCache('b.htm', $tplDir, $tplDir . 'cache/');
        Zandy_Template::outCache('b.htm', $tplDir, $tplDir . 'cache/');
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assert(count($lines) === 1, '顺序二次调用为缓存命中（编译计数 = 1）');
    }

    /** 真实并发（pcntl）：4 子进程同时编译同一过期模板，编译计数必须恰为 1 */
    private function testConcurrentSingleCompile()
    {
        if (!function_exists('pcntl_fork')) {
            echo "  [跳过] pcntl 不可用，并发用例跳过（本地验证背书）\n";
            return;
        }
        $tplDir = $this->makeEnv();
        $counter = $tplDir . 'compile.count';
        file_put_contents($counter, '');
        $goFile = $tplDir . 'go';
        // 编译计数 + 200ms 睡眠（拉宽竞态窗口，无锁时必现重复编译）
        Zandy_Template::registerDirective('slowcompile', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            usleep(200000);
            return '';
        });
        // 大模板拉宽编译窗口
        file_put_contents($tplDir . 'c.htm', str_repeat("<!--{loop \$rows AS \$r}--><i>{\$r}</i><!--{/loop}-->", 50) . '<!--{slowcompile}-->');
        // 回拨模板 mtime：同秒写入会使 tplMtime >= cacheMtime 判过期（主流框架模板 保守语义），
        // 双重检查将误判失效导致重复编译——测试须确定性
        touch($tplDir . 'c.htm', time() - 10);
        $children = array();
        for ($i = 0; $i < 4; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                // 子进程：等 go 信号后同时编译
                while (!file_exists($goFile)) {
                    usleep(10000);
                }
                try {
                    Zandy_Template::outCache('c.htm', $tplDir, $tplDir . 'cache/');
                } catch (Throwable $e) {
                    // 子进程异常不中断父进程
                }
                exit(0);
            }
            $children[] = $pid;
        }
        usleep(100000); // 确保全部子进程已 fork 并在等 go
        file_put_contents($goFile, 'go');
        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assert(count($lines) === 1, '并发编译锁：4 子进程同时编译同一过期模板，编译计数恰为 1（实际 ' . count($lines) . '）');
    }
}

$test = new CompileLockTest();
$ok = $test->run();
exit($ok ? 0 : 1);
