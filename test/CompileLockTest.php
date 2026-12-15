<?php
/**
 * 并发编译锁测试（v1.10.0，#29）
 *
 * 同一缓存文件的并发编译串行化 + 双重检查（获锁后复检新鲜度，
 * 等待期间其他进程已完成编译则直接复用——惊群消解）。
 * proc_open worker 做真实并发验证（4 子进程同时编译同一过期模板，
 * 编译计数必须恰为 1）；worker 不可用即失败。
 */
require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class CompileLockTest extends TestKit
{
    private function makeEnv()
    {
        $tplDir = sys_get_temp_dir() . '/zpte_lock_' . uniqid() . '/';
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

        return $this->summary('并发编译锁测试');
    }

    /** 锁文件生命周期：编译后 .lock 存在且已释放（非阻塞独占探测成功） */
    private function testLockLifecycle()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'a.htm', 'A={$x}');
        $cache = Zpte::outCache('a.htm', $tplDir, $tplDir . 'cache/');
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
        $this->assertTrue($ok, '编译后 .lock 文件存在且锁已释放（非阻塞独占探测成功）');
    }

    /** 顺序调用：第二次为缓存命中，不重复编译 */
    private function testSequentialCacheHit()
    {
        $tplDir = $this->makeEnv();
        $counter = $tplDir . 'compile.count';
        file_put_contents($counter, '');
        Zpte::registerDirective('countcompile', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            return '';
        });
        file_put_contents($tplDir . 'b.htm', 'B<!--{countcompile}-->={$x}');
        // 回拨模板 mtime：避开同秒 mtime 精度陷阱（tplMtime >= cacheMtime 会误判过期）
        touch($tplDir . 'b.htm', time() - 10);
        Zpte::outCache('b.htm', $tplDir, $tplDir . 'cache/');
        Zpte::outCache('b.htm', $tplDir, $tplDir . 'cache/');
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertTrue(count($lines) === 1, '顺序二次调用为缓存命中（编译计数 = 1）');
    }

    /** 真实并发（proc_open worker）：4 子进程同时编译同一过期模板，编译计数必须恰为 1 */
    private function testConcurrentSingleCompile()
    {
        $tplDir = $this->makeEnv();
        $counter = $tplDir . 'compile.count';
        file_put_contents($counter, '');
        $goFile = $tplDir . 'go';
        // 编译计数 + 200ms 睡眠（拉宽竞态窗口，无锁时必现重复编译）
        Zpte::registerDirective('slowcompile', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            usleep(200000);
            return '';
        });
        file_put_contents($tplDir . 'c.htm', str_repeat("<!--{loop \$rows AS \$r}--><i>{\$r}</i><!--{/loop}-->", 50) . '<!--{slowcompile}-->');
        // 回拨模板 mtime：同秒写入会使 tplMtime >= cacheMtime 判过期（主流框架模板 保守语义），
        // 双重检查将误判失效导致重复编译——测试须确定性
        touch($tplDir . 'c.htm', time() - 10);

        // 4 个独立 worker：重新注册同名指令（闭包不跨进程继承）→ 写就绪标记 → 等 go 屏障同时编译
        $worker = TestKit::workerBody($tplDir, <<<'PHP'
$counter = $argv[1];
$ready = $argv[2];
$go = $argv[3];
Zpte::registerDirective('slowcompile', function ($content, $params, $ctx) use ($counter) {
    file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
    usleep(200000);
    return '';
});
file_put_contents($ready, '1');
$deadline = microtime(true) + 5.0;
while (!file_exists($go) && microtime(true) < $deadline) {
    usleep(5000);
}
Zpte::outCache('c.htm', $tplDir, $tplDir . 'cache/');
exit(0);
PHP
        );
        $bodies = array();
        $args = array();
        $readyFiles = array();
        for ($i = 0; $i < 4; $i++) {
            $bodies[] = $worker;
            $readyFiles[] = $tplDir . 'ready_' . $i;
            $args[] = array($counter, $readyFiles[$i], $goFile);
        }
        $pool = TestKit::spawnWorkers($bodies, $args, 15);
        $readyOk = TestKit::waitFiles($readyFiles, 5);
        file_put_contents($goFile, 'go');
        $res = TestKit::collectWorkers($pool);
        $this->assertTrue($readyOk, '4 worker 5s 内全部就绪（go 屏障前确定性同步）');
        foreach ($res as $wi => $wr) {
            $this->assertTrue($wr['code'] === 0, "并发编译锁 worker#$wi 正常退出（防「1 个成功 + 其余崩溃」假绿；实际 " . $wr['code'] . '；输出 ' . trim($wr['out']) . '）');
        }
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertTrue(count($lines) === 1, '并发编译锁：4 子进程同时编译同一过期模板，编译计数恰为 1（实际 ' . count($lines) . '）');
    }
}

$test = new CompileLockTest();
$ok = $test->run();
exit($ok ? 0 : 1);
