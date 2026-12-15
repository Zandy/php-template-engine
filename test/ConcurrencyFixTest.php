<?php
/**
 * 并发生命周期高危修复回归测试（批次 1：D-01 / D-02）
 *
 * 来源：/tmp/zpte_conc_report.md（并发与生命周期专项审计）。
 *
 * 覆盖：
 *   D-01 check_syntax 窗口 503——产物写完→php -l 期间产物被清缓存/部署删除，
 *        "Could not open input file" 被误判为模板语法错误并 halt(255)。
 *        修复：先对 tempnam 临时文件做语法检查，通过后再 rename 原子替换。
 *   D-02 编译中模板被原地改写→半成品产物被长期视为新鲜（静默内容截断）。
 *        修复：isCompiledCacheStale 在 mtime 判定后追加产物头 ZPTE-TPL-MD5
 *        内容指纹比对（默认启用）。
 *
 * 编写守则：halt 会 die 的用例一律子进程验证；并发用例经 proc_open worker 执行，不可用即失败。
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class ConcurrencyFixTest extends TestKit
{
    private function makeEnv()
    {
        $tplDir = sys_get_temp_dir() . '/zpte_concfix_' . uniqid() . '/';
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
        $script = sys_get_temp_dir() . '/zpte_concfix_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        $rc = 0;
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output, $rc);
        @unlink($script);
        return array($rc, implode("\n", $output));
    }

    /** 递归收集目录下匹配后缀的文件（产物路径为 host/index/相对目录 多级结构） */
    private function findFiles($dir, $suffix)
    {
        $out = array();
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if (substr($f->getFilename(), -strlen($suffix)) === $suffix) {
                $out[] = $f->getPathname();
            }
        }
        return $out;
    }

    public function run()
    {
        $this->testD01SyntaxErrorLeavesNoArtifact();
        $this->testD01NormalCompileStillWorks();
        $this->testD01LintWindowRace();
        $this->testD02MidCompileRewriteDetected();
        $this->testD02UnchangedContentStillHitsCache();

        return $this->summary('并发高危修复测试');
    }

    // ==================== D-01 check_syntax 窗口 ====================

    /**
     * 语法错误模板的失败路径：lint 在临时文件上进行——
     * 正式产物从未出现（不留坏产物），临时文件也被清理（不留 .ztew 残渣）
     */
    private function testD01SyntaxErrorLeavesNoArtifact()
    {
        $tplDir = $this->makeEnv();
        // php 块是原始 PHP（编译期不做表达式校验），其语法错误只能由 lint 拦截
        file_put_contents($tplDir . 'bad.htm', '<!--{php}-->if (<!--{/php}-->');
        touch($tplDir . 'bad.htm', time() - 10);
        $cacheDir = $tplDir . 'cache/';
        $baseDir = dirname(__DIR__);
        $code = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n"
            . '$GLOBALS["siteConf"]["tpl_debug"] = true;' . "\n"
            . 'Zpte::outCache("bad.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\n"
            . 'echo "NO_HALT";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $this->assertTrue($rc === 255 && strpos($out, 'NO_HALT') === false, 'D-01 语法错误模板仍按契约 halt(255)');
        $this->assertTrue(stripos($out, 'syntax') !== false || stripos($out, 'Parse error') !== false, 'D-01 halt 诊断仍为语法错误（非"文件不存在"误判）');

        // 缓存目录不得留下坏产物（.php）或临时文件残渣（.ztew*）
        $artifacts = $this->findFiles($cacheDir, '.php');
        $this->assertTrue(empty($artifacts), 'D-01 lint 失败后缓存目录无坏产物（实际 ' . count($artifacts) . ' 个）');
        $temps = $this->findFiles($cacheDir, '.ztew');
        $temps = array_merge($temps, glob($cacheDir . '*/.ztew*') ?: array(), glob($cacheDir . '*/*/.ztew*') ?: array(), glob($cacheDir . '*/*/*/.ztew*') ?: array());
        $this->assertTrue(empty($temps), 'D-01 lint 失败后无 .ztew 临时文件残渣（实际 ' . count($temps) . ' 个）');
    }

    /** 正常编译路径不回归：产物生成、语法检查通过、可渲染 */
    private function testD01NormalCompileStillWorks()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'ok.htm', 'OK={$x}');
        touch($tplDir . 'ok.htm', time() - 10);
        $cache = Zpte::outCache('ok.htm', $tplDir, $tplDir . 'cache/');
        $this->assertTrue(is_string($cache) && is_file($cache), 'D-01 正常编译产物生成');
        $out = Zpte::outString('ok.htm', $tplDir, $tplDir . 'cache/', false, array('x' => 'V'));
        $this->assertTrue($out === 'OK=V', 'D-01 正常编译渲染正确（实际: ' . var_export($out, true) . '）');
        // 临时文件不残留
        $temps = $this->findFiles($tplDir . 'cache/', '.ztew');
        $this->assertTrue(empty($temps), 'D-01 正常编译后无临时文件残渣');
    }

    /**
     * 清缓存竞态（proc_open worker）：子进程紧凑删除正式产物（模拟 rm -rf cache/部署），
     * 父进程持续强制重编译——修复前 php -l 命中"产物已删除"窗口必 halt(255)，
     * 修复后 lint 作用于临时文件，删除正式产物不影响编译。
     */
    private function testD01LintWindowRace()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'race.htm', str_repeat('R{$x}', 200));
        touch($tplDir . 'race.htm', time() - 10);
        $cacheDir = $tplDir . 'cache/';
        $artifact = Zpte::outCache('race.htm', $tplDir, $cacheDir, true);
        $this->assertTrue(is_string($artifact) && is_file($artifact), 'D-01 竞态前置：产物已生成');

        // 独立 worker：紧凑循环删除正式产物（模拟 rm -rf cache/ 部署窗口；
        // 只删 .php 产物，不碰 .ztew 临时文件与 .lock；就绪屏障 + 删除计数防扰动空转）
        $worker = TestKit::workerBody($tplDir, <<<'PHP'
$artifact = $argv[1];
$ready = $argv[2];
$stop = $argv[3];
$countFile = $argv[4];
file_put_contents($ready, '1');
$deleted = 0;
$end = microtime(true) + 4.0;
while (!file_exists($stop) && microtime(true) < $end) {
    if (@unlink($artifact)) {
        $deleted++;
    }
    usleep(200);
}
file_put_contents($countFile, (string)$deleted);
exit(0);
PHP
        );
        $readyFile = $tplDir . 'ready_d01';
        $stopFile = $tplDir . 'stop_d01';
        $countFile = $tplDir . 'count_d01';
        $pool = TestKit::spawnWorkers(array($worker), array(array($artifact, $readyFile, $stopFile, $countFile)), 10);
        $readyOk = TestKit::waitFiles(array($readyFile), 5);

        // 主进程：持续强制重编译（每次都会写临时文件 + lint + rename）
        $survived = true;
        for ($i = 0; $i < 30; $i++) {
            $r = Zpte::outCache('race.htm', $tplDir, $cacheDir, true);
            if (!is_string($r)) {
                $survived = false;
                break;
            }
        }
        file_put_contents($stopFile, 'stop');
        $res = TestKit::collectWorkers($pool);
        $deleted = (int)@file_get_contents($countFile);
        $this->assertTrue($readyOk, 'D-01 扰动 worker 5s 内就绪（就绪屏障保证竞态窗口重叠）');
        $this->assertTrue($survived, 'D-01 清缓存竞态下 30 次强制重编译全部存活（lint 作用于临时文件）');
        $this->assertTrue($res[0]['code'] === 0, 'D-01 扰动 worker 正常退出（实际 ' . $res[0]['code'] . '；输出 ' . trim($res[0]['out']) . '）');
        $this->assertTrue($deleted > 0, 'D-01 扰动非空转：实际删除产物 ' . $deleted . ' 次');
    }

    // ==================== D-02 编译中模板被改写 ====================

    /**
     * D-02 核心场景：产物 mtime 比模板新（编译期间模板被补全写入），
     * mtime 判定失效——产物头 ZPTE-TPL-MD5 与当前模板内容不符时必须重编译。
     */
    private function testD02MidCompileRewriteDetected()
    {
        $tplDir = $this->makeEnv();
        $cacheDir = $tplDir . 'cache/';
        $baseDir = dirname(__DIR__);
        // 子进程内排除 SCRIPT_FILENAME mtime 干扰（测试脚本本身是新文件）
        $code = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$_SERVER["SCRIPT_FILENAME"] = "/nonexistent-zte-d02";' . "\n"
            . '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n"
            . '$tpl = ' . var_export($tplDir . 'd02.htm', true) . ";\n"
            . 'file_put_contents($tpl, "V1-{\$x}");' . "\n"
            . 'touch($tpl, time() - 100);' . "\n"
            . '$out1 = Zpte::outString("d02.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ', false, array("x" => "X"));' . "\n"
            // 模拟"编译中模板被原地改写"：内容已变，但 mtime 被回拨到产物之前
            . 'file_put_contents($tpl, "V2-{\$x}");' . "\n"
            . 'touch($tpl, time() - 50);' . "\n"
            . '$out2 = Zpte::outString("d02.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ', false, array("x" => "X"));' . "\n"
            . 'echo "OUT1=" . base64_encode($out1) . "\nOUT2=" . base64_encode($out2) . "\n";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $o1 = preg_match('/OUT1=([A-Za-z0-9+\/=]*)/', $out, $m1) ? base64_decode($m1[1]) : null;
        $o2 = preg_match('/OUT2=([A-Za-z0-9+\/=]*)/', $out, $m2) ? base64_decode($m2[1]) : null;
        $this->assertTrue($o1 === 'V1-X', 'D-02 首次编译渲染 V1（实际: ' . var_export($o1, true) . '）');
        $this->assertTrue($o2 === 'V2-X', 'D-02 产物 mtime 比模板新但内容指纹不符→重编译渲染 V2（实际: ' . var_export($o2, true) . '）');
    }

    /** 内容未变（仅 mtime 回拨）不得引发重复编译——MD5 比对命中即新鲜 */
    private function testD02UnchangedContentStillHitsCache()
    {
        $tplDir = $this->makeEnv();
        $cacheDir = $tplDir . 'cache/';
        $counter = $tplDir . 'compile.count';
        file_put_contents($counter, '');
        Zpte::registerDirective('d02count', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            return '';
        });
        file_put_contents($tplDir . 'hit.htm', 'H<!--{d02count}-->={$x}');
        touch($tplDir . 'hit.htm', time() - 100);
        Zpte::outString('hit.htm', $tplDir, $cacheDir, false, array('x' => '1'));
        // 内容不变，仅把模板 mtime 回拨到产物之前（不触发 mtime 失效分支）
        touch($tplDir . 'hit.htm', time() - 50);
        $out = Zpte::outString('hit.htm', $tplDir, $cacheDir, false, array('x' => '1'));
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assertTrue(count($lines) === 1, 'D-02 内容未变时 MD5 比对命中缓存（编译计数 = 1，实际 ' . count($lines) . '）');
        $this->assertTrue($out === 'H=1', 'D-02 缓存命中渲染正确（实际: ' . var_export($out, true) . '）');
    }
}

$test = new ConcurrencyFixTest();
exit($test->run() ? 0 : 1);
