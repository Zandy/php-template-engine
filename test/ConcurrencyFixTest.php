<?php
/**
 * 并发生命周期高危修复回归测试（批次 1：D-01 / D-02）
 *
 * 来源：/tmp/zte_conc_report.md（并发与生命周期专项审计）。
 *
 * 覆盖：
 *   D-01 check_syntax 窗口 503——产物写完→php -l 期间产物被清缓存/部署删除，
 *        "Could not open input file" 被误判为模板语法错误并 halt(255)。
 *        修复：先对 tempnam 临时文件做语法检查，通过后再 rename 原子替换。
 *   D-02 编译中模板被原地改写→半成品产物被长期视为新鲜（静默内容截断）。
 *        修复：isCompiledCacheStale 在 mtime 判定后追加产物头 ZTE-TPL-MD5
 *        内容指纹比对（默认启用）。
 *
 * 编写守则：halt 会 die 的用例一律子进程验证；pcntl 不可用时并发用例跳过。
 */

require_once __DIR__ . '/../Template.php';

class ConcurrencyFixTest
{
    private $pass = 0;
    private $fail = 0;

    private function assert($cond, $msg)
    {
        if ($cond) {
            $this->pass++;
            echo "✓ PASS: {$msg}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$msg}\n";
        }
    }

    private function makeEnv()
    {
        $tplDir = sys_get_temp_dir() . '/zte_concfix_' . uniqid() . '/';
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
        $script = sys_get_temp_dir() . '/zte_concfix_run_' . uniqid() . '.php';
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

        echo "\n===== 并发高危修复测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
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
            . 'Zandy_Template::outCache("bad.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\n"
            . 'echo "NO_HALT";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $this->assert($rc === 255 && strpos($out, 'NO_HALT') === false, 'D-01 语法错误模板仍按契约 halt(255)');
        $this->assert(stripos($out, 'syntax') !== false || stripos($out, 'Parse error') !== false, 'D-01 halt 诊断仍为语法错误（非"文件不存在"误判）');

        // 缓存目录不得留下坏产物（.php）或临时文件残渣（.ztew*）
        $artifacts = $this->findFiles($cacheDir, '.php');
        $this->assert(empty($artifacts), 'D-01 lint 失败后缓存目录无坏产物（实际 ' . count($artifacts) . ' 个）');
        $temps = $this->findFiles($cacheDir, '.ztew');
        $temps = array_merge($temps, glob($cacheDir . '*/.ztew*') ?: array(), glob($cacheDir . '*/*/.ztew*') ?: array(), glob($cacheDir . '*/*/*/.ztew*') ?: array());
        $this->assert(empty($temps), 'D-01 lint 失败后无 .ztew 临时文件残渣（实际 ' . count($temps) . ' 个）');
    }

    /** 正常编译路径不回归：产物生成、语法检查通过、可渲染 */
    private function testD01NormalCompileStillWorks()
    {
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'ok.htm', 'OK={$x}');
        touch($tplDir . 'ok.htm', time() - 10);
        $cache = Zandy_Template::outCache('ok.htm', $tplDir, $tplDir . 'cache/');
        $this->assert(is_string($cache) && is_file($cache), 'D-01 正常编译产物生成');
        $out = Zandy_Template::outString('ok.htm', $tplDir, $tplDir . 'cache/', false, array('x' => 'V'));
        $this->assert($out === 'OK=V', 'D-01 正常编译渲染正确（实际: ' . var_export($out, true) . '）');
        // 临时文件不残留
        $temps = $this->findFiles($tplDir . 'cache/', '.ztew');
        $this->assert(empty($temps), 'D-01 正常编译后无临时文件残渣');
    }

    /**
     * 清缓存竞态（pcntl）：子进程紧凑删除正式产物（模拟 rm -rf cache/部署），
     * 父进程持续强制重编译——修复前 php -l 命中"产物已删除"窗口必 halt(255)，
     * 修复后 lint 作用于临时文件，删除正式产物不影响编译。
     */
    private function testD01LintWindowRace()
    {
        if (!function_exists('pcntl_fork')) {
            echo "  [跳过] pcntl 不可用，清缓存竞态用例跳过（本地验证背书）\n";
            return;
        }
        $tplDir = $this->makeEnv();
        file_put_contents($tplDir . 'race.htm', str_repeat('R{$x}', 200));
        touch($tplDir . 'race.htm', time() - 10);
        $cacheDir = $tplDir . 'cache/';
        // 先编译一次确定产物路径
        $artifact = Zandy_Template::outCache('race.htm', $tplDir, $cacheDir, true);
        $this->assert(is_string($artifact) && is_file($artifact), 'D-01 竞态前置：产物已生成');

        $pid = pcntl_fork();
        if ($pid === 0) {
            // 子进程：紧凑循环删除正式产物（模拟 rm -rf cache/ 部署窗口；
            // 只删 .php 产物，不碰 .ztew 临时文件与 .lock）
            $end = microtime(true) + 4.0;
            while (microtime(true) < $end) {
                @unlink($artifact);
                usleep(200);
            }
            exit(0);
        }
        // 父进程：持续强制重编译（每次都会写临时文件 + lint + rename）
        $survived = true;
        for ($i = 0; $i < 30; $i++) {
            $r = Zandy_Template::outCache('race.htm', $tplDir, $cacheDir, true);
            if (!is_string($r)) {
                $survived = false;
                break;
            }
        }
        // 等子进程结束
        pcntl_waitpid($pid, $status);
        $this->assert($survived, 'D-01 清缓存竞态下 30 次强制重编译全部存活（lint 作用于临时文件）');
    }

    // ==================== D-02 编译中模板被改写 ====================

    /**
     * D-02 核心场景：产物 mtime 比模板新（编译期间模板被补全写入），
     * mtime 判定失效——产物头 ZTE-TPL-MD5 与当前模板内容不符时必须重编译。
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
            . '$out1 = Zandy_Template::outString("d02.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ', false, array("x" => "X"));' . "\n"
            // 模拟"编译中模板被原地改写"：内容已变，但 mtime 被回拨到产物之前
            . 'file_put_contents($tpl, "V2-{\$x}");' . "\n"
            . 'touch($tpl, time() - 50);' . "\n"
            . '$out2 = Zandy_Template::outString("d02.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ', false, array("x" => "X"));' . "\n"
            . 'echo "OUT1=" . base64_encode($out1) . "\nOUT2=" . base64_encode($out2) . "\n";' . "\n";
        list($rc, $out) = $this->runScript($code);
        $o1 = preg_match('/OUT1=([A-Za-z0-9+\/=]*)/', $out, $m1) ? base64_decode($m1[1]) : null;
        $o2 = preg_match('/OUT2=([A-Za-z0-9+\/=]*)/', $out, $m2) ? base64_decode($m2[1]) : null;
        $this->assert($o1 === 'V1-X', 'D-02 首次编译渲染 V1（实际: ' . var_export($o1, true) . '）');
        $this->assert($o2 === 'V2-X', 'D-02 产物 mtime 比模板新但内容指纹不符→重编译渲染 V2（实际: ' . var_export($o2, true) . '）');
    }

    /** 内容未变（仅 mtime 回拨）不得引发重复编译——MD5 比对命中即新鲜 */
    private function testD02UnchangedContentStillHitsCache()
    {
        $tplDir = $this->makeEnv();
        $cacheDir = $tplDir . 'cache/';
        $counter = $tplDir . 'compile.count';
        file_put_contents($counter, '');
        Zandy_Template::registerDirective('d02count', function ($content, $params, $ctx) use ($counter) {
            file_put_contents($counter, "1\n", FILE_APPEND | LOCK_EX);
            return '';
        });
        file_put_contents($tplDir . 'hit.htm', 'H<!--{d02count}-->={$x}');
        touch($tplDir . 'hit.htm', time() - 100);
        Zandy_Template::outString('hit.htm', $tplDir, $cacheDir, false, array('x' => '1'));
        // 内容不变，仅把模板 mtime 回拨到产物之前（不触发 mtime 失效分支）
        touch($tplDir . 'hit.htm', time() - 50);
        $out = Zandy_Template::outString('hit.htm', $tplDir, $cacheDir, false, array('x' => '1'));
        $lines = file($counter, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $this->assert(count($lines) === 1, 'D-02 内容未变时 MD5 比对命中缓存（编译计数 = 1，实际 ' . count($lines) . '）');
        $this->assert($out === 'H=1', 'D-02 缓存命中渲染正确（实际: ' . var_export($out, true) . '）');
    }
}

$test = new ConcurrencyFixTest();
exit($test->run() ? 0 : 1);
