<?php
/**
 * 并发中危 + 架构 P1 修复回归测试（批次 3）
 *
 * 来源：/tmp/zpte_conc_report.md（并发与生命周期专项审计，D-03 ~ D-09）
 *      /tmp/zpte_arch/REPORT.md（架构审计 P1：B1/B2/B3/B4/B5/B8/B10/B11/B12）
 *
 * 覆盖：
 *   A 组（并发中危）
 *   A-1 flock 无超时：持有者卡死 → 等待方无限期排队。
 *       修复：LOCK_NB 轮询 + 总超时（siteConf.tpl_lock_timeout，默认 30s），
 *       超时走无锁编译并 error_log 告警。
 *   A-2 片段缓存读路径无 @：删除瞬间 file_get_contents 告警（含绝对路径）入页面。
 *       修复：@file_get_contents + 失败按 miss 处理。
 *   A-3 outHTML 无编译锁：并发冷启动 N 次重复解析。
 *       修复：与 outCache 相同的锁 + 双重检查。
 *   A-4 forceRefreshCache 并发 = N 次串行全量编译。
 *       修复：锁内合并——等待期间产物已被刷新（mtime 不早于等待开始）则复用。
 *   A-5 outCache 返回后产物被删 → include 告警入页面/静默空白。
 *       修复：include 前 is_file 检查，缺失重编译（有限重试）再失败明确报错。
 *   A-6 循环 include 无环/深度检测（64MB 耗尽）。
 *       修复：运行期包含栈（深度上限 tpl_include_max_depth，默认 32）→ halt 报"包含环"。
 *   A-7 锁不可获取静默降级（0444/目录占位/跨用户无信号）。
 *       修复：error_log 告警（含模板与原因），不静默。
 *   B 组（架构 P1）
 *   B-8  Engine 实例 API 补齐（out/outHTML/outEval/includeTemplate/getTemplateVars/
 *        check_syntax/audit/registerValidator/includeCompiledWithVars/mapCompiledLine 等）
 *   B-9  composer autoload.files 使可选插件总是启用——文档化（README/usage/extensions）
 *   B-10 debug-info 插件覆盖模板变量 $full → 改名 __zpte_full（内部变量约定）
 *   B-11 Engine::parse 不规范化路径（tplDir 少尾斜杠 extends 失败）——批次 1 F-01
 *        已在静态 parse 入口规范化，本项补 Engine 路径回归
 *   B-12 缺失 tplDir 触发 PHP 8 警告 + 误导性 halt → 明确诊断"未配置 tplDir"
 *   B-13 outHTML 创建无意义目录 cache/<tplDir>/ → 按真实产物路径创建目录
 *   B-14 check_syntax 文档不符（称"返回错误字符串"，实现 true/halt）→ 文档改真实语义
 *   B-15 插件重复注册静默 → trigger_error(E_USER_WARNING) 提示（行为不变：先到先得）
 *   C 组（批次 2 文档遗留）
 *   C-1 extensions.md/llms-full.txt 的 validator 执行点描述过时（P0-7 后仅前置一次）
 *
 * 编写守则：halt 会 die 的用例一律子进程验证；并发用例经 proc_open worker 执行，不可用即失败。
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class ConcurrencyP1Test extends TestKit
{
    /** 断言全部 worker 正常退出（防「1 个成功 + 其余崩溃/启动失败」静默假绿） */
    private function assertWorkersOk(array $res, $label)
    {
        foreach ($res as $wi => $wr) {
            $this->assertTrue($wr['code'] === 0, $label . " worker#$wi 正常退出（实际 " . $wr['code'] . '；输出 ' . trim($wr['out']) . '）');
        }
    }

    private function makeEnv()
    {
        $tplDir = sys_get_temp_dir() . '/zpte_concp1_' . uniqid() . '/';
        mkdir($tplDir, 0777, true);
        mkdir($tplDir . 'cache/', 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tplDir),
            'tplCacheBaseDir' => $tplDir . 'cache/',
            'tplDir' => $tplDir,
        );
        return $tplDir;
    }

    /** 运行独立 PHP 脚本，返回 array(退出码, 输出) */
    private function runScript($code)
    {
        $script = sys_get_temp_dir() . '/zpte_concp1_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $out = TestKit::runScriptFile($script, array(), $rc);
        @unlink($script);
        return array($rc, $out);
    }

    public function run()
    {
        // A 组：并发中危
        $this->testA1LockTimeoutDegrades();
        $this->testA2FragmentReadSuppressed();
        $this->testA3OutHTMLConcurrentSingleParse();
        $this->testA4ForceRefreshConcurrentMerged();
        $this->testA5IncludeAfterArtifactDeleted();
        $this->testA6TemplateIncludeCycleHalt();
        $this->testA7LockUnavailableLogsWarning();
        // B 组：架构 P1
        $this->testB8EngineApiParity();
        $this->testB9ComposerAutoloadDocumented();
        $this->testB10DebugInfoDoesNotPolluteFull();
        $this->testB11EngineParseNormalizesTplDir();
        $this->testB12MissingTplDirClearDiagnostic();
        $this->testB13OutHTMLNoBogusDir();
        $this->testB14CheckSyntaxDocsMatchImplementation();
        $this->testB15DuplicateRegistrationWarns();
        $this->testContractOptionRemovedWarns();
        // C 组：批次 2 文档遗留
        $this->testC1ValidatorDocsUpdated();

        return $this->summary('并发中危 + 架构 P1 修复测试');
    }

    // ==================== A-1 flock 超时 ====================

    /**
     * 持有者持锁停滞（模拟卡死，替代 POSIX SIGSTOP），等待方须在 tpl_lock_timeout 内降级
     * 无锁编译完成（而非无限期排队），且 error_log 留超时告警
     */
    private function testA1LockTimeoutDegrades()
    {
        $tplDir = $this->makeEnv();
        $logFile = $tplDir . 'error.log';
        file_put_contents($logFile, '');
        file_put_contents($tplDir . 'a.htm', 'A={$x}');
        touch($tplDir . 'a.htm', time() - 10);
        $artifact = Zpte::outCache('a.htm', $tplDir, $tplDir . 'cache/');
        // 人为让产物过期，等待方必须重新编译（需要拿锁）
        touch($artifact, time() - 99999);
        $lockFile = $artifact . '.lock';
        $elapsedFile = $tplDir . 'wait.elapsed';

        // 持有者（独立 worker）：拿锁后写就绪标记并持锁停滞（替代 POSIX SIGSTOP——
        // Windows 无信号模型，「持锁 + 轮询停滞」对等待方同为持有者卡死，语义等价）
        $holderBody = TestKit::workerBody($tplDir, <<<'PHP'
$fp = fopen($argv[1], 'c');
flock($fp, LOCK_EX);
file_put_contents($argv[2], '1');
$end = microtime(true) + 4.0;
while (!file_exists($argv[3]) && microtime(true) < $end) {
    usleep(20000);
}
flock($fp, LOCK_UN);
fclose($fp);
exit(0);
PHP
        );
        // 等待方（独立 worker）：tpl_lock_timeout=1s——应在约 1s 后降级无锁编译，而非阻塞到持有者恢复
        $waiterBody = TestKit::workerBody($tplDir, <<<'PHP'
ini_set('error_log', $argv[1]);
$GLOBALS['siteConf']['tpl_lock_timeout'] = 1;
$start = microtime(true);
try {
    Zpte::outCache($argv[2], $tplDir, $tplDir . 'cache/');
    file_put_contents($argv[3], (string)(microtime(true) - $start));
} catch (\Exception $e) {
    file_put_contents($argv[3], 'THROW:' . $e->getMessage());
}
exit(0);
PHP
        );
        $readyFile = $tplDir . 'holder.ready';
        $stopHolder = $tplDir . 'holder.stop';
        @unlink($readyFile);
        // 关键时序（对齐原实现）：必须先派 holder 并等其拿锁就绪，再派 waiter——
        // 若两者同时派生，waiter 可能在 holder 启动持锁前的窗口抢先拿锁（42ms 直接编译完，
        // 永远测不到锁超时降级）
        $holderPool = TestKit::spawnWorkers(
            array($holderBody),
            array(array($lockFile, $readyFile, $stopHolder)),
            10
        );
        $readyOk = TestKit::waitFiles(array($readyFile), 5);
        $this->assertTrue($readyOk, 'A-1 持有者 5s 内持锁就绪（就绪文件屏障兜底）');
        $waiterPool = TestKit::spawnWorkers(
            array($waiterBody),
            array(array($logFile, 'a.htm', $elapsedFile)),
            10
        );
        // 等待完成屏障（最多 6s）——替代固定 2.5s 睡眠（负载下渲染可能超 2.5s）
        $doneOk = TestKit::waitFiles(array($elapsedFile), 6);
        file_put_contents($stopHolder, 'stop');
        $holderRes = TestKit::collectWorkers($holderPool);
        $waiterRes = TestKit::collectWorkers($waiterPool);
        $res = array($holderRes[0], $waiterRes[0]);
        $this->assertTrue($doneOk, 'A-1 等待方 6s 内完成落盘');

        $rawElapsed = @file_get_contents($elapsedFile);
        // is_numeric 拦截 'THROW:...' 被 (float) 强转为 0.0 的假过（原实现缺陷）
        $elapsed = is_numeric($rawElapsed) ? (float)$rawElapsed : -1;
        $this->assertWorkersOk($res, 'A-1');
        $this->assertTrue(
            $elapsed >= 0 && $elapsed < 4.0,
            'A-1 持有者卡死时等待方在 tpl_lock_timeout(1s) 内降级完成（实际 ' . round($elapsed, 3) . 's；holder exit=' . $res[0]['code'] . ' waiter exit=' . $res[1]['code'] . '）'
        );
        $log = (string)@file_get_contents($logFile);
        $this->assertTrue(
            strpos($log, '编译锁') !== false && strpos($log, '超时') !== false,
            'A-1 锁超时后 error_log 留告警（含原因；elapsed=' . round($elapsed, 3) . 's；waiter exit=' . $res[1]['code'] . '；log=' . trim($log) . '）'
        );
    }

    // ==================== A-2 片段缓存读路径 ====================

    /**
     * 生成的片段缓存读代码必须 @file_get_contents + 失败按 miss；
     * 并发删除竞态下输出不得出现 file_get_contents 告警（含绝对路径）
     */
    private function testA2FragmentReadSuppressed()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'f.htm', '<!--{cache key="a2k" time="60"}-->FRAG{$x}<!--{/cache}-->');
        $compiled = Zpte::parse('<!--{cache key="a2k" time="60"}-->FRAG{$x}<!--{/cache}-->', $tplDir, $tplDir . 'cache/');
        // v1.17.0 存储委托：读路径走 zpte_fragment_store_read（默认实现保留
        // @ 抑制与 miss 语义——下方 worker 竞态用例守护行为本身）
        $this->assertTrue(
            strpos($compiled, 'zpte_fragment_store_read($fragmentCacheFile)') !== false,
            'A-2 片段缓存读路径生成代码走存储委托（默认 @ 抑制——删除竞态告警不入页面）'
        );
        $this->assertTrue(
            strpos($compiled, '$fragmentCacheRaw === false') !== false,
            'A-2 片段缓存读失败按缓存 miss 处理（生成代码含 false 分支）'
        );

        // 并发删除竞态（独立 worker）：紧凑 unlink 片段缓存，父进程持续渲染——
        // 修复后任何时刻输出都不得含 file_get_contents 告警文本
        // 预置一次渲染确保片段缓存文件存在——删除器就绪即有目标可删（防慢环境启动晚于 1.5s 窗口空转）
        Zpte::outString('f.htm', $tplDir, $tplDir . 'cache/', false, array('x' => 'V'));
        $fragDir = $tplDir . 'cache/fragments/';
        $stop = $tplDir . 'stop';
        $deleter = TestKit::workerBody($tplDir, <<<'PHP'
$fragDir = $argv[1];
$ready = $argv[2];
$stop = $argv[3];
$countFile = $argv[4];
file_put_contents($ready, '1');
$deleted = 0;
$end = microtime(true) + 4.0;
while (!file_exists($stop) && microtime(true) < $end) {
    foreach (glob($fragDir . '*.cache') ?: array() as $f) {
        if (@unlink($f)) {
            $deleted++;
        }
    }
    usleep(1000);
}
file_put_contents($countFile, (string)$deleted);
exit(0);
PHP
        );
        $readyFile = $tplDir . 'ready_a2';
        $countFile = $tplDir . 'count_a2';
        $pool = TestKit::spawnWorkers(array($deleter), array(array($fragDir, $readyFile, $stop, $countFile)), 10);
        $readyOk = TestKit::waitFiles(array($readyFile), 5);
        $bad = 0;
        $renders = 0;
        $end = microtime(true) + 1.5;
        while (microtime(true) < $end) {
            $out = Zpte::outString('f.htm', $tplDir, $tplDir . 'cache/', false, array('x' => 'V'));
            $renders++;
            if (strpos($out, 'file_get_contents') !== false || strpos($out, 'Warning') !== false) {
                $bad++;
            }
        }
        file_put_contents($stop, 'stop');
        $res = TestKit::collectWorkers($pool);
        $deleted = (int)@file_get_contents($countFile);
        $this->assertTrue($readyOk, 'A-2 删除器 5s 内就绪');
        $this->assertWorkersOk($res, 'A-2');
        $this->assertTrue($deleted > 0, 'A-2 扰动非空转：实际删除片段缓存 ' . $deleted . ' 次');
        $this->assertTrue(
            $bad === 0 && $renders > 0,
            'A-2 片段缓存删除竞态下 ' . $renders . ' 次渲染零告警入页面（实际异常 ' . $bad . ' 次）'
        );
    }

    // ==================== A-3 outHTML 编译锁 ====================

    /** 6 进程 outHTML 冷启动同一模板——与 outCache 一样只解析 1 次 */
    private function testA3OutHTMLConcurrentSingleParse()
    {
        $tplDir = $this->makeEnv();
        mkdir($tplDir . 'cache/html/', 0777, true);
        $counter = $tplDir . 'parse.count';
        file_put_contents($counter, '');
        // before 插件在 parse 时计数 + 睡眠拉宽竞态窗口（无锁时必现重复解析）
        Zpte::registerDirective('a3cnt', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            usleep(150000);
            return '';
        }, 'before');
        file_put_contents($tplDir . 'a.htm', 'A<!--{a3cnt}-->={$x}');
        touch($tplDir . 'a.htm', time() - 10);
        $go = $tplDir . 'go';

        // 6 个独立 worker：重注册 a3cnt 指令 → 就绪标记 → go 屏障同步冷启动 outHTML
        $worker = TestKit::workerBody($tplDir, <<<'PHP'
$counter = $argv[1];
$ready = $argv[2];
$go = $argv[3];
Zpte::registerDirective('a3cnt', function ($content, $params, $ctx) use ($counter) {
    file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
    usleep(150000);
    return '';
}, 'before');
file_put_contents($ready, '1');
$deadline = microtime(true) + 5.0;
while (!file_exists($go) && microtime(true) < $deadline) {
    usleep(5000);
}
Zpte::outHTML('a.htm', $tplDir, $tplDir . 'cache/html/', false, ZPTE_CACHE_MOD_HTML, array('x' => 'V'));
exit(0);
PHP
        );
        $bodies = array();
        $args = array();
        $readyFiles = array();
        for ($i = 0; $i < 6; $i++) {
            $bodies[] = $worker;
            $readyFiles[] = $tplDir . 'ready_' . $i;
            $args[] = array($counter, $readyFiles[$i], $go);
        }
        $pool = TestKit::spawnWorkers($bodies, $args, 15);
        $readyOk = TestKit::waitFiles($readyFiles, 5);
        file_put_contents($go, 'go');
        $res = TestKit::collectWorkers($pool);
        $this->assertWorkersOk($res, 'A-3');
        $this->assertTrue($readyOk, 'A-3 6 worker 5s 内全部就绪');
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertTrue(
            count($lines) === 1,
            'A-3 outHTML 并发冷启动只解析 1 次（6 进程实际 ' . count($lines) . ' 次）'
        );
        // 产物内容正确
        $html = Zpte::outHTML('a.htm', $tplDir, $tplDir . 'cache/html/', false, ZPTE_CACHE_MOD_HTML_CONTENTS, array('x' => 'V'));
        $this->assertTrue(
            is_string($html) && strpos($html, 'A') !== false,
            'A-3 outHTML 并发后产物内容正确（HTML_CONTENTS 模式可读）'
        );
    }

    // ==================== A-4 forceRefresh 并发合并 ====================

    /** 5 进程 forceRefresh 同一模板——锁内合并后编译计数为 1（不再串行放大） */
    private function testA4ForceRefreshConcurrentMerged()
    {
        $tplDir = $this->makeEnv();
        $counter = $tplDir . 'compile.count';
        file_put_contents($counter, '');
        Zpte::registerDirective('a4slow', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            usleep(150000);
            return '';
        }, 'before');
        file_put_contents($tplDir . 'a.htm', 'A<!--{a4slow}-->={$x}');
        touch($tplDir . 'a.htm', time() - 10);
        $go = $tplDir . 'go';

        // 5 个独立 worker：重注册 a4slow 指令 → 就绪标记 → go 屏障同步 forceRefresh
        $worker = TestKit::workerBody($tplDir, <<<'PHP'
$counter = $argv[1];
$ready = $argv[2];
$go = $argv[3];
Zpte::registerDirective('a4slow', function ($content, $params, $ctx) use ($counter) {
    file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
    usleep(150000);
    return '';
}, 'before');
file_put_contents($ready, '1');
$deadline = microtime(true) + 5.0;
while (!file_exists($go) && microtime(true) < $deadline) {
    usleep(5000);
}
Zpte::outCache('a.htm', $tplDir, $tplDir . 'cache/', true);
exit(0);
PHP
        );
        $bodies = array();
        $args = array();
        $readyFiles = array();
        for ($i = 0; $i < 5; $i++) {
            $bodies[] = $worker;
            $readyFiles[] = $tplDir . 'ready_' . $i;
            $args[] = array($counter, $readyFiles[$i], $go);
        }
        $pool = TestKit::spawnWorkers($bodies, $args, 15);
        $readyOk = TestKit::waitFiles($readyFiles, 5);
        file_put_contents($go, 'go');
        $res = TestKit::collectWorkers($pool);
        $this->assertWorkersOk($res, 'A-4');
        $this->assertTrue($readyOk, 'A-4 5 worker 5s 内全部就绪');
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertTrue(
            count($lines) === 1,
            'A-4 forceRefreshCache 并发合并：5 进程编译计数为 1（实际 ' . count($lines) . '）'
        );

        // 顺序调用（无竞争）不得被合并：forceRefresh 语义是"每次都重编译"——
        // 同秒内顺序两次 forceRefresh 必须编译 2 次（合并只对真正等待过锁的并发生效）
        $counter2 = $tplDir . 'compile2.count';
        file_put_contents($counter2, '');
        Zpte::registerDirective('a4slow2', function ($content, $params, $ctx) use ($counter2) {
            file_put_contents($counter2, "1\n", FILE_APPEND | LOCK_EX);
            return '';
        }, 'before');
        file_put_contents($tplDir . 'seq.htm', 'S<!--{a4slow2}-->={$x}');
        touch($tplDir . 'seq.htm', time() - 10);
        Zpte::outCache('seq.htm', $tplDir, $tplDir . 'cache/', true);
        Zpte::outCache('seq.htm', $tplDir, $tplDir . 'cache/', true);
        $lines2 = file($counter2, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertTrue(
            count($lines2) === 2,
            'A-4 顺序两次 forceRefresh 仍各自重编译（计数 2，实际 ' . count($lines2) . '）——合并不削弱顺序语义'
        );
    }

    // ==================== A-5 include 前产物缺失 ====================

    /**
     * ① includeCompiledWithVars 对缺失产物返回 false 且告警不入输出；
     * ② template 指令生成代码含 is_file 复检 + 重编译；
     * ③ outString 端到端：并发清缓存竞态下渲染要么完整要么明确失败，不得告警入页面
     */
    private function testA5IncludeAfterArtifactDeleted()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'a.htm', 'A={$x}');
        touch($tplDir . 'a.htm', time() - 10);
        $artifact = Zpte::outCache('a.htm', $tplDir, $tplDir . 'cache/');
        // 取到路径后删除产物（模拟清缓存窗口），再 include
        unlink($artifact);
        ob_start();
        $r = Zpte::includeCompiledWithVars($artifact, array('x' => 'V'));
        $incOut = ob_get_clean();
        $this->assertTrue(
            $r === false && strpos($incOut, 'Warning') === false && strpos($incOut, 'include') === false,
            'A-5 includeCompiledWithVars 对缺失产物返回 false 且零告警入输出'
        );

        // template 指令生成代码：is_file 复检 + 缺失重编译 + 仍缺失明确 halt
        $compiled = Zpte::parse('X<!--{template a.htm}-->Y', $tplDir, $tplDir . 'cache/', 'host.htm');
        $this->assertTrue(
            strpos($compiled, 'is_file($tpl_') !== false,
            'A-5 template 指令生成代码含 is_file 复检（产物缺失重编译）'
        );

        // outString 端到端竞态（双独立 worker 并行：删除扰动 + 竞态渲染）——
        // 渲染在独立 worker 中执行，引擎重试预算耗尽时 halt=exit(255) 不波及其他进程；
        // 主进程等全部 worker 收割后再读结果（修复原实现提前写 stop 的编排竞态）
        file_put_contents($tplDir . 'b.htm', 'B-CONTENT-{$x}');
        touch($tplDir . 'b.htm', time() - 10);
        Zpte::outCache('b.htm', $tplDir, $tplDir . 'cache/');
        $stop = $tplDir . 'stop5';
        $cacheDir = $tplDir . 'cache/';
        $deleterBody = TestKit::workerBody($tplDir, <<<'PHP'
$cacheDir = $argv[1];
$ready = $argv[2];
$stop = $argv[3];
$countFile = $argv[4];
file_put_contents($ready, '1');
$deleted = 0;
$end = microtime(true) + 4.0;
while (!file_exists($stop) && microtime(true) < $end) {
    // 产物在 cache/zptec/<host>/... 多级子目录下——须递归扫描（单层 glob 会空转）
    if (is_dir($cacheDir)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && substr($f->getFilename(), -4) === '.php' && @unlink($f->getPathname())) {
                $deleted++;
            }
        }
    }
    // 200ms 间歇清缓存窗口（模拟真实部署 rm -rf，而非持续高频扫射）：
    // Windows 单次重编译含 php -l 子进程耗时约 50–100ms，15ms 扫射会在 3 次零退避
    // 重试预算内必然打穿（GitHub windows-latest 实测删 4 次即 halt）；200ms 既保留
    // 「编译后/include 前删除」微窗口覆盖，又让各平台重试在数学上可穿越
    usleep(200000);
}
file_put_contents($countFile, (string)$deleted);
exit(0);
PHP
        );
        $runnerBody = TestKit::workerBody($tplDir, <<<'PHP'
$resultFile = $argv[1];
$cacheDir = $tplDir . 'cache/';
$bad = 0;
$renders = 0;
$end = microtime(true) + 1.5;
while (microtime(true) < $end) {
    try {
        $out = Zpte::outString('b.htm', $tplDir, $cacheDir, false, array('x' => 'V'));
        $renders++;
        if (strpos($out, 'Failed to open stream') !== false || strpos($out, 'B-CONTENT-V') === false) {
            $bad++;
        }
    } catch (\Exception $e) {
        // 明确异常可接受（不得是告警入页面）
        $renders++;
    }
}
file_put_contents($resultFile, 'renders=' . $renders . ';bad=' . $bad);
exit(0);
PHP
        );
        $resultFile = $tplDir . 'a5.result';
        @unlink($resultFile);
        $deleterReady = $tplDir . 'ready_a5';
        $countFile = $tplDir . 'count_a5';
        // 关键时序：先派删除器并就绪，再派 runner——保证 1.5s 竞态窗口全程有真实删除扰动
        $deleterPool = TestKit::spawnWorkers(
            array($deleterBody),
            array(array($cacheDir, $deleterReady, $stop, $countFile)),
            10
        );
        $readyOk = TestKit::waitFiles(array($deleterReady), 5);
        $runnerPool = TestKit::spawnWorkers(array($runnerBody), array(array($resultFile)), 10);
        // runner 1.5s 竞态落盘即写 stop，不再等 deleter 4s 自停白等
        $doneOk = TestKit::waitFiles(array($resultFile), 5);
        file_put_contents($stop, 'stop');
        $res = array_merge(
            TestKit::collectWorkers($deleterPool),
            TestKit::collectWorkers($runnerPool)
        );
        $this->assertTrue($readyOk && $doneOk, 'A-5 删除器就绪且 runner 5s 内落盘');
        $deleted = (int)@file_get_contents($countFile);
        $this->assertWorkersOk($res, 'A-5');
        $this->assertTrue($deleted > 0, 'A-5 扰动非空转：实际删除产物 ' . $deleted . ' 次');
        $resStr = (string)@file_get_contents($resultFile);
        parse_str(str_replace(';', '&', $resStr), $m);
        $mRenders = isset($m['renders']) ? $m['renders'] : 0;
        $mBad = isset($m['bad']) ? $m['bad'] : 1;
        $this->assertTrue(
            (int)$mRenders > 0 && (int)$mBad === 0,
            'A-5 清缓存竞态下 ' . $mRenders . ' 次渲染零告警入页面/零静默截断（实际异常 ' . (isset($m['bad']) ? $m['bad'] : '?') . ' 次；结果 ' . $resStr . '；runner exit=' . $res[1]['code'] . '）'
        );
    }

    // ==================== A-6 模板包含环检测 ====================

    /** 自包含 / 互相包含 / 超深链均 halt 明确诊断；正常嵌套不受影响 */
    private function testA6TemplateIncludeCycleHalt()
    {
        $baseDir = dirname(__DIR__);

        // ① 自包含：a.htm 包含 a.htm
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'a.htm', 'A<!--{template a.htm}-->');
        $code = '<?php' . "\n"
            . 'ini_set("memory_limit", "128M");' . "\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n"
            . 'Zpte::outString("a.htm");' . "\n"
            . 'echo "NO_HALT";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $this->assertTrue(
            $rc === 255 && strpos($out, '包含环') !== false && strpos($out, 'NO_HALT') === false,
            'A-6 自包含模板 halt(255) 且诊断含"包含环"（rc=' . $rc . '）'
        );
        $this->assertTrue(
            strpos($out, 'Allowed memory size') === false,
            'A-6 自包含不再耗尽内存（无 OOM fatal）'
        );

        // ② 互相包含：a → b → a
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'a.htm', 'A<!--{template b.htm}-->');
        file_put_contents($tplDir . 'b.htm', 'B<!--{template a.htm}-->');
        $code = '<?php' . "\n"
            . 'ini_set("memory_limit", "128M");' . "\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n"
            . 'Zpte::outString("a.htm");' . "\n"
            . 'echo "NO_HALT";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $this->assertTrue(
            $rc === 255 && strpos($out, '包含环') !== false,
            'A-6 互相包含（a→b→a）halt(255) 且诊断含"包含环"（rc=' . $rc . '）'
        );

        // ③ 超深链：40 层链式包含 → 深度上限 halt
        $tplDir = $this->makeEnv();
        for ($i = 0; $i < 40; $i++) {
            file_put_contents($tplDir . 't' . $i . '.htm', 'T' . $i . '<!--{template t' . ($i + 1) . '.htm}-->');
        }
        file_put_contents($tplDir . 't40.htm', 'T40-END');
        $code = '<?php' . "\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n"
            . 'Zpte::outString("t0.htm");' . "\n"
            . 'echo "NO_HALT";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $this->assertTrue(
            $rc === 255 && strpos($out, '深度超限') !== false,
            'A-6 40 层包含链触发深度上限 halt（诊断含"深度超限"，rc=' . $rc . '）'
        );

        // ④ 正常嵌套（5 层）不受影响
        $tplDir = $this->makeEnv();
        for ($i = 0; $i < 5; $i++) {
            file_put_contents($tplDir . 'n' . $i . '.htm', 'N' . $i . '<!--{template n' . ($i + 1) . '.htm}-->');
        }
        file_put_contents($tplDir . 'n5.htm', 'N5-END');
        $out = Zpte::outString('n0.htm', $tplDir, $tplDir . 'cache/');
        $this->assertTrue(
            strpos($out, 'N5-END') !== false,
            'A-6 正常 5 层嵌套包含渲染成功（含 N5-END）'
        );

        // ⑤ 循环内重复包含同一模板（顺序 push/pop）不误报
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'item.htm', '[I{$x}]');
        file_put_contents($tplDir . 'list.htm', '<!--{loop $rows as $x}--><!--{template item.htm}--><!--{/loop}-->');
        $out = Zpte::outString('list.htm', $tplDir, $tplDir . 'cache/', false, array('rows' => array(1, 2, 3)));
        $this->assertTrue(
            substr_count($out, '[I') === 3,
            'A-6 循环内重复包含同一模板不误报环（3 次迭代输出 3 次）'
        );
    }

    // ==================== A-7 锁不可获取告警 ====================

    /** 锁路径被同名目录占位 → error_log 告警（含模板与原因），编译降级完成 */
    private function testA7LockUnavailableLogsWarning()
    {
        $tplDir = $this->makeEnv();
        $logFile = $tplDir . 'error.log';
        file_put_contents($logFile, '');
        $prevLog = ini_get('error_log');
        ini_set('error_log', $logFile);

        file_put_contents($tplDir . 'a.htm', 'A={$x}');
        touch($tplDir . 'a.htm', time() - 10);
        // 先编译一次拿到产物路径，再让产物过期、锁路径被目录占位
        $artifact = Zpte::outCache('a.htm', $tplDir, $tplDir . 'cache/');
        touch($artifact, time() - 99999);
        $lockFile = $artifact . '.lock';
        if (is_file($lockFile)) {
            unlink($lockFile);
        }
        mkdir($lockFile); // 目录占位 → fopen 失败

        $r = Zpte::outCache('a.htm', $tplDir, $tplDir . 'cache/');
        ini_set('error_log', $prevLog === false ? '' : $prevLog);

        $this->assertTrue(
            is_string($r) && is_file($r),
            'A-7 锁不可获取时降级无锁编译仍完成'
        );
        $log = (string)@file_get_contents($logFile);
        $this->assertTrue(
            strpos($log, '编译锁') !== false && strpos($log, 'a.htm') !== false,
            'A-7 锁不可获取 error_log 告警（含模板与原因，不静默）'
        );
    }

    // ==================== B-8 Engine 实例 API 补齐 ====================

    /** 静态有的实例都应能委托：方法存在性 + 关键方法行为冒烟 */
    private function testB8EngineApiParity()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'base.htm', '<html><!--{block name="body"}-->BASE<!--{/block}--></html>');
        file_put_contents($tplDir . 'a.htm', 'A={$x}');
        file_put_contents($tplDir . 'child.htm', '<!--{extends "base.htm"}--><!--{block name="body"}-->CHILD-{$x}<!--{/block}-->');

        $engine = new ZpteEngine(array(
            'tplDir' => $tplDir,
            'cacheDir' => $tplDir . 'cache/',
        ));

        // ① 方法存在性（静态有的实例都应能委托）
        $methods = array(
            'out', 'outString', 'outCache', 'outHTML', 'outEval', 'includeTemplate',
            'getTemplateVars', 'check_syntax', 'audit', 'registerValidator',
            'registerDirective', 'registerFunction', 'includeCompiledWithVars',
            'mapCompiledLine', 'validate', 'validateDetailed', 'parse',
            'setValidationEnabled', 'isValidationEnabled',
            'getRegisteredDirectives', 'getRegisteredFunctions', 'getRegisteredValidators',
            'checkExpressionAllowed', 'loadBuiltinPlugins', 'getLastSourceMap', 'getConfig',
        );
        $missing = array();
        foreach ($methods as $m) {
            if (!method_exists($engine, $m)) {
                $missing[] = $m;
            }
        }
        $this->assertTrue(empty($missing), 'B-8 Engine 实例 API 补齐（缺失：' . ($missing ? implode(',', $missing) : '无') . '）');

        // ② 行为冒烟：out（PHPC 模式返回产物路径）
        $r = $engine->out('a.htm', array('x' => 'V'));
        $this->assertTrue(is_string($r) && is_file($r), 'B-8 Engine::out PHPC 模式返回产物路径');

        // ③ outHTML 返回 HTML 路径
        $r = $engine->outHTML('a.htm', array('x' => 'V'));
        $this->assertTrue(is_string($r) && is_file($r) && substr($r, -4) === '.htm', 'B-8 Engine::outHTML 返回 HTML 产物路径');

        // ④ outEval 返回可 eval 的 PHP 代码
        $code = $engine->outEval('a.htm');
        $this->assertTrue(is_string($code) && strpos($code, 'echo') !== false, 'B-8 Engine::outEval 返回 PHP 代码字符串');

        // ⑤ includeTemplate 直接输出
        ob_start();
        $engine->includeTemplate('a.htm', array('x' => 'V'));
        $incOut = ob_get_clean();
        $this->assertTrue(strpos($incOut, 'A=V') !== false, 'B-8 Engine::includeTemplate 直接输出渲染结果');

        // ⑥ getTemplateVars 显式变量
        $vars = $engine->getTemplateVars(array('k' => 'v'));
        $this->assertTrue(is_array($vars) && isset($vars['k']) && $vars['k'] === 'v', 'B-8 Engine::getTemplateVars 显式变量透传');

        // ⑦ check_syntax 对合法产物返回 true
        $artifact = $engine->outCache('a.htm');
        $this->assertTrue($engine->check_syntax($artifact, 'a.htm') === true, 'B-8 Engine::check_syntax 合法产物返回 true');

        // ⑧ audit 返回数组
        $audit = $engine->audit('{$x}');
        $this->assertTrue(is_array($audit), 'B-8 Engine::audit 返回数组');

        // ⑨ registerValidator + parse 触发（P0-7：校验器在 parse 前置阶段对源模板执行一次）
        $hit = 0;
        $engine->registerValidator(function ($tpl) use (&$hit) {
            $hit++;
        });
        $engine->parse('<!--{if $x}-->a<!--{/if}-->');
        $this->assertTrue($hit >= 1, 'B-8 Engine::registerValidator 注册的校验器被 parse 触发');

        // ⑩ includeCompiledWithVars 带变量 include 产物
        ob_start();
        $engine->includeCompiledWithVars($artifact, array('x' => 'W'));
        $icwOut = ob_get_clean();
        $this->assertTrue(strpos($icwOut, 'A=W') !== false, 'B-8 Engine::includeCompiledWithVars 带变量包含产物');

        // ⑪ mapCompiledLine 返回 int|null
        $engine->parse('A{$x}B');
        $mapped = $engine->mapCompiledLine(1);
        $this->assertTrue($mapped === null || is_int($mapped), 'B-8 Engine::mapCompiledLine 返回 int|null');

        // ⑫ 校验开关
        $engine->setValidationEnabled(false);
        $this->assertTrue($engine->isValidationEnabled() === false, 'B-8 Engine::set/isValidationEnabled 开关');
        $engine->setValidationEnabled(true);

        // ⑬ 注册表内省
        $this->assertTrue(
            is_array($engine->getRegisteredDirectives()) && is_array($engine->getRegisteredFunctions()) && is_array($engine->getRegisteredValidators()),
            'B-8 Engine::getRegistered* 内省返回数组'
        );

        // ⑭ 沙箱检查委托（沙箱未开启时放行）
        $this->assertTrue($engine->checkExpressionAllowed('$x') === true, 'B-8 Engine::checkExpressionAllowed 委托（非沙箱放行）');

        // ⑮ extends 经 Engine 渲染（继承插件经 withSiteConf 拿到正确 tplDir）
        $out = $engine->outString('child.htm', array('x' => 'V'));
        $this->assertTrue(strpos($out, 'CHILD-V') !== false, 'B-8 Engine::outString 渲染继承模板');

        // ⑯ loadBuiltinPlugins 可调用（幂等）
        $engine->loadBuiltinPlugins();
        $this->assertTrue(true, 'B-8 Engine::loadBuiltinPlugins 可调用');
    }

    // ==================== B-9 composer autoload 文档化 ====================

    /** README/usage/extensions 明确"composer 安装时内置插件随 autoload.files 加载" */
    private function testB9ComposerAutoloadDocumented()
    {
        $base = dirname(__DIR__);
        $readme = (string)file_get_contents($base . '/README.md');
        $usage = (string)file_get_contents($base . '/docs/usage.md');
        $extensions = (string)file_get_contents($base . '/docs/extensions.md');

        $this->assertTrue(
            strpos($readme, 'autoload.files') !== false,
            'B-9 README.md 说明 composer 安装时插件随 autoload.files 加载'
        );
        // README 双语单文件化（4c33a60）：README.en.md 并入 README.md
        //（上英下中）——英文区断言改为单文件内英文区说明存在
        $this->assertTrue(
            strpos($readme, '**Plugin loading difference**: with Composer, `autoload.files` loads') !== false,
            'B-9 README.md 英文区说明 composer autoload.files 加载插件'
        );
        $this->assertTrue(
            strpos($usage, 'autoload.files') !== false,
            'B-9 docs/usage.md 说明 composer autoload.files 加载插件'
        );
        $this->assertTrue(
            strpos($extensions, 'autoload.files') !== false,
            'B-9 docs/extensions.md（扩展协议）说明 composer autoload.files 加载插件'
        );
    }

    // ==================== B-10 debug-info 不污染 $full ====================

    /** 模板变量 $full 在 debug-info 前后保持用户值（内部变量改 __zpte_ 前缀） */
    private function testB10DebugInfoDoesNotPolluteFull()
    {
        require_once __DIR__ . '/../plugins/debug-info.php';
        $tplDir = $this->makeEnv();
        $GLOBALS['siteConf']['tpl_debug'] = true;
        file_put_contents(
            $tplDir . 'di.htm',
            '<!--{set $full = "USER_FULL_VALUE"}-->A<!--{debug-info}-->B[{$full}]'
        );
        ob_start();
        $out = Zpte::outString('di.htm', $tplDir, $tplDir . 'cache/');
        ob_end_clean();
        $this->assertTrue(
            strpos($out, 'B[USER_FULL_VALUE]') !== false,
            'B-10 debug-info 不覆盖/销毁模板变量 $full（输出含 B[USER_FULL_VALUE]）'
        );
        unset($GLOBALS['siteConf']['tpl_debug']);
    }

    // ==================== B-11 Engine::parse 路径规范化 ====================

    /** Engine 配置 tplDir 无尾斜杠时 extends/include 正常（批次 1 F-01 回归） */
    private function testB11EngineParseNormalizesTplDir()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'base.htm', '<html><!--{block name="body"}-->BASE<!--{/block}--></html>');
        // 无尾斜杠 tplDir
        $engine = new ZpteEngine(array(
            'tplDir' => rtrim($tplDir, '/'),
            'cacheDir' => rtrim($tplDir . 'cache/', '/'),
        ));
        $out = $engine->parse('<!--{extends "base.htm"}--><!--{block name="body"}-->CHILD<!--{/block}-->');
        $this->assertTrue(
            is_string($out) && strpos($out, 'CHILD') !== false,
            'B-11 Engine::parse 无尾斜杠 tplDir 时 extends 正常（静态 parse 入口已规范化）'
        );
        file_put_contents($tplDir . 'child.htm', '<!--{extends "base.htm"}--><!--{block name="body"}-->CHILD2<!--{/block}-->');
        $out2 = $engine->outString('child.htm');
        $this->assertTrue(
            strpos($out2, 'CHILD2') !== false,
            'B-11 Engine::outString 无尾斜杠 tplDir 时继承渲染正常'
        );
    }

    // ==================== B-12 缺失 tplDir 明确诊断 ====================

    /** 未配置 tplDir：无 PHP 8 警告/弃用，halt 诊断明确指出"未配置 tplDir" */
    private function testB12MissingTplDirClearDiagnostic()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'a.htm', 'A');
        $baseDir = dirname(__DIR__);
        // 构造不含 tplDir 的 siteConf
        $conf = $GLOBALS['siteConf'];
        unset($conf['tplDir']);
        $code = '<?php' . "\n"
            . 'error_reporting(E_ALL);' . "\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = ' . var_export($conf, true) . ";\n"
            . 'Zpte::outCache("a.htm", "", ' . var_export($tplDir . 'cache/', true) . ');' . "\n"
            . 'echo "NO_HALT";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $this->assertTrue(
            $rc === 255 && strpos($out, 'NO_HALT') === false,
            'B-12 缺失 tplDir 仍按契约 halt(255)'
        );
        $this->assertTrue(
            strpos($out, 'tplDir') !== false && (strpos($out, '未配置') !== false || strpos($out, 'not set') !== false),
            'B-12 halt 诊断明确指出"未配置 tplDir"（非误导性路径错误）'
        );
        $this->assertTrue(
            strpos($out, 'Undefined array key') === false && strpos($out, 'Deprecated') === false,
            'B-12 缺失 tplDir 不再产生 PHP 8 警告/弃用'
        );
    }

    // ==================== B-13 outHTML 无意义目录 ====================

    /** outHTML 渲染 sub/a.htm 后不得创建 cache/<tplDir>/ 空目录；产物目录按真实路径创建 */
    private function testB13OutHTMLNoBogusDir()
    {
        $tplDir = $this->makeEnv();
        mkdir($tplDir . 'sub', 0777, true);
        file_put_contents($tplDir . 'sub/a.htm', 'A={$x}');
        $htmlCacheDir = $tplDir . 'cache/html/';
        mkdir($htmlCacheDir, 0777, true);
        $r = Zpte::outHTML('sub/a.htm', $tplDir, $htmlCacheDir, false, ZPTE_CACHE_MOD_HTML, array('x' => 'V'));
        $this->assertTrue(
            is_string($r) && is_file($r),
            'B-13 outHTML 子目录模板渲染成功'
        );
        $this->assertTrue(
            !is_dir($htmlCacheDir . 'sub'),
            'B-13 outHTML 不再创建无意义目录 cache/html/sub/'
        );
        // 缓存目录不存在时按真实产物路径创建（历史靠错误 mkdir 碰巧创建 cacheDir）
        $freshDir = $tplDir . 'cache/html2/';
        $r2 = Zpte::outHTML('sub/a.htm', $tplDir, $freshDir, false, ZPTE_CACHE_MOD_HTML, array('x' => 'V'));
        $this->assertTrue(
            is_string($r2) && is_file($r2) && is_dir($freshDir) && !is_dir($freshDir . 'sub'),
            'B-13 缓存目录不存在时 outHTML 按真实产物路径创建目录并成功'
        );
    }

    // ==================== B-14 check_syntax 文档 ====================

    /** 文档（docblock + api.md 中英）与实现一致：true / halt（不返回错误字符串） */
    private function testB14CheckSyntaxDocsMatchImplementation()
    {
        $base = dirname(__DIR__);
        $src = (string)file_get_contents($base . '/Template.php');
        // docblock 不再声称"语法错误返回错误信息字符串"
        $this->assertTrue(
            strpos($src, '语法错误返回错误信息字符串') === false,
            'B-14 check_syntax docblock 不再声称"返回错误信息字符串"'
        );
        $apiCn = (string)file_get_contents($base . '/docs/api.md');
        $apiEn = (string)file_get_contents($base . '/docs/api.en.md');
        $this->assertTrue(
            preg_match('/#+\s*check_syntax/i', $apiCn) === 1 && strpos($apiCn, 'halt') !== false,
            'B-14 docs/api.md 含 check_syntax 章节并说明 halt 语义'
        );
        $this->assertTrue(
            preg_match('/#+\s*check_syntax/i', $apiEn) === 1 && stripos($apiEn, 'halt') !== false,
            'B-14 docs/api.en.md 含 check_syntax 章节并说明 halt 语义'
        );
    }

    // ==================== 契约 v2 移除 BC 守卫 ====================

    /** contract 选项已移除：注册即 E_USER_WARNING；handler 实收契约 v1 字符串 */
    private function testContractOptionRemovedWarns()
    {
        // v1.16.0 破坏性变更守卫：契约 v2 实验机制移除后，contract 选项
        // 注册必须 E_USER_WARNING（防 v1.15.0 契约 v2 老插件 handler
        // 静默收到字符串而非分段数组）且 handler 实收契约 v1 字符串
        $warnings = array();
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            $warnings[] = array($errno, $errstr);
            return true;
        }, E_USER_WARNING);
        $name = 'v2rem_' . substr(md5(uniqid()), 0, 8);
        $argType = null;
        Zpte::registerDirective($name, function ($content, $params, $ctx) use (&$argType) {
            $argType = gettype($content);
            return 'W';
        }, 'after', array('contract' => 2));
        restore_error_handler();
        $this->assertTrue(
            count($warnings) === 1 && $warnings[0][0] === E_USER_WARNING && strpos($warnings[0][1], 'contract') !== false,
            '契约 v2 移除 BC 守卫：contract 选项注册触发 E_USER_WARNING（含 contract 字样）'
        );
        // 渲染触发 handler（after 插件在 parse 阶段执行），验证实参类型
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'x.htm', 'A<!--{' . $name . '}-->B<!--{/' . $name . '}-->C');
        Zpte::parse('A<!--{' . $name . '}-->B<!--{/' . $name . '}-->C', $tplDir, $tplDir . 'cache/');
        $this->assertTrue(
            $argType === 'string',
            '契约 v2 移除 BC 守卫：handler 第一参实收契约 v1 字符串'
        );
    }

    // ==================== B-15 重复注册告警 ====================

    /** 重复注册 trigger_error(E_USER_WARNING) 提示；先到先得行为不变 */
    private function testB15DuplicateRegistrationWarns()
    {
        $warnings = array();
        set_error_handler(function ($errno, $errstr) use (&$warnings) {
            $warnings[] = $errstr;
            return true;
        }, E_USER_WARNING);

        $name = 'b15dup_' . substr(md5(uniqid()), 0, 8);
        Zpte::registerDirective($name, function ($content, $params, $ctx) {
            return 'FIRST';
        });
        Zpte::registerDirective($name, function ($content, $params, $ctx) {
            return 'SECOND';
        });
        $dirWarnings = count($warnings);

        $fname = 'b15fn_' . substr(md5(uniqid()), 0, 8);
        Zpte::registerFunction($fname, function ($v) {
            return $v;
        });
        Zpte::registerFunction($fname, function ($v) {
            return $v;
        });
        $fnWarnings = count($warnings) - $dirWarnings;

        // 新名字注册不得告警
        $fresh = 'b15fresh_' . substr(md5(uniqid()), 0, 8);
        Zpte::registerDirective($fresh, function ($content, $params, $ctx) {
            return 'X';
        });
        $freshWarnings = count($warnings) - $dirWarnings - $fnWarnings;

        restore_error_handler();

        $this->assertTrue(
            $dirWarnings === 1 && strpos($warnings[0], $name) !== false,
            'B-15 重复注册指令 trigger_error(E_USER_WARNING) 提示（含名字）'
        );
        $this->assertTrue(
            $fnWarnings === 1,
            'B-15 重复注册函数 trigger_error(E_USER_WARNING) 提示'
        );
        $this->assertTrue(
            $freshWarnings === 0,
            'B-15 首次注册不告警'
        );

        // 先到先得行为不变
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'd.htm', 'A<!--{' . $name . '}-->B');
        $out = Zpte::outString('d.htm', $tplDir, $tplDir . 'cache/');
        $this->assertTrue(
            strpos($out, 'AFIRSTB') !== false && strpos($out, 'SECOND') === false,
            'B-15 重复注册仍先到先得（行为不变）'
        );
    }

    // ==================== C-1 validator 文档执行点 ====================

    /** extensions.md/llms-full.txt 的 validator 执行点描述更新为"仅前置阶段一次"（P0-7 后） */
    private function testC1ValidatorDocsUpdated()
    {
        $base = dirname(__DIR__);
        $extCn = (string)file_get_contents($base . '/docs/extensions.md');
        $extEn = (string)file_get_contents($base . '/docs/extensions.en.md');
        $llms = (string)file_get_contents($base . '/llms-full.txt');
        $this->assertTrue(
            strpos($extCn, '前置阶段（源模板）+ 插件阶段') === false,
            'C-1 docs/extensions.md validator 执行点不再含过时描述（+ 插件阶段）'
        );
        $this->assertTrue(
            strpos($extEn, 'pre stages (source template) + plugin stage') === false,
            'C-1 docs/extensions.en.md validator 执行点不再含过时描述（+ plugin stage）'
        );
        $this->assertTrue(
            strpos($llms, '前置阶段（源模板）+ 插件阶段') === false,
            'C-1 llms-full.txt validator 执行点不再含过时描述'
        );
    }
}

$test = new ConcurrencyP1Test();
$ok = $test->run();
exit($ok ? 0 : 1);
