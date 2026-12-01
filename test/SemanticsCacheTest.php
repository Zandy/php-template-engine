<?php
/**
 * 缓存与异常路径语义测试（正确性阶段 4：M7/M8/M16/M17）
 *
 * 覆盖：
 *   M7  嵌套产物损坏自愈 + 异常路径不泄漏输出缓冲
 *   M8  outCache 异常路径恢复 error handler
 *   M16 同一秒内模板写入后不重复编译，且内容变化仍能失效
 *   M17 outHTML 同一秒内模板修改后的失效判定
 */

require_once __DIR__ . '/../Template.php';

class SemanticsCacheTest
{
    private $pass = 0;
    private $fail = 0;
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = sys_get_temp_dir() . '/zte_semcache_' . uniqid() . '/';
        $this->cacheDir = $this->tplDir . 'cache/';
        mkdir($this->tplDir, 0777, true);
        mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
    }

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

    /** 运行独立 PHP 脚本，返回输出 */
    private function runScript($code)
    {
        $script = sys_get_temp_dir() . '/zte_semcache_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    public function run()
    {
        // ── M7：嵌套子模板产物损坏 → 自愈，且输出缓冲不泄漏 ──
        file_put_contents($this->tplDir . 'm7_child.htm', 'CHILD');
        touch($this->tplDir . 'm7_child.htm', time() - 3600);
        file_put_contents($this->tplDir . 'm7_parent.htm', 'P[<!--{template m7_child.htm}-->]P');
        touch($this->tplDir . 'm7_parent.htm', time() - 3600);
        $childArtifact = Zandy_Template::outCache('m7_child.htm', $this->tplDir, $this->cacheDir, true);
        $this->assert(is_string($childArtifact) && is_file($childArtifact), 'M7 子模板产物已生成');
        // 人为截断子模板产物（模拟外部篡改/不完整写入）
        // PHP 5.6 无 ParseError（损坏产物为不可捕获 fatal），自愈路径仅 7+ 可测
        if (PHP_VERSION_ID < 70000) {
            echo "  [跳过] M7 嵌套产物损坏自愈 / 连续失败缓冲（PHP 5.6 无 ParseError）\n";
            $levelBefore = ob_get_level();
        } else {
        file_put_contents($childArtifact, '<?php if (');
        $levelBefore = ob_get_level();
        $out = Zandy_Template::outString('m7_parent.htm', $this->tplDir, $this->cacheDir, false, array());
        $this->assert($out === 'P[CHILD]P', 'M7 嵌套产物损坏后自愈重编译（实际: ' . var_export($out, true) . '）');
        $this->assert(ob_get_level() === $levelBefore, 'M7 自愈后输出缓冲级别不增长（实际 ' . ob_get_level() . ' vs ' . $levelBefore . '）');

        // 再次损坏 + 连续失败不泄漏缓冲（父级也被破坏的极端情形）
        file_put_contents($childArtifact, '<?php if (');
        for ($i = 0; $i < 3; $i++) {
            try {
                Zandy_Template::outString('m7_parent.htm', $this->tplDir, $this->cacheDir, false, array());
            } catch (Exception $e) {
                // 允许抛出，但缓冲级别必须稳定
            }
        }
        $this->assert(ob_get_level() === $levelBefore, 'M7 连续异常后输出缓冲级别不增长（实际 ' . ob_get_level() . ' vs ' . $levelBefore . '）');
        }

        // ── M7b：outHTML eval 异常不泄漏输出缓冲 ──
        file_put_contents($this->tplDir . 'm7_html.htm', '<!--{php}-->throw new Exception("boom");<!--{/php}-->');
        touch($this->tplDir . 'm7_html.htm', time() - 3600);
        $htmlLevel = ob_get_level();
        for ($i = 0; $i < 3; $i++) {
            try {
                Zandy_Template::outHTML('m7_html.htm', $this->tplDir, $this->cacheDir, true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
            } catch (Exception $e) {
                // 预期
            }
        }
        $this->assert(ob_get_level() === $htmlLevel, 'M7 outHTML eval 异常后输出缓冲级别不增长（实际 ' . ob_get_level() . ' vs ' . $htmlLevel . '）');

        // ── M8：outCache 异常路径恢复 error handler ──
        $code = "<?php\n";
        $code .= 'require_once ' . var_export(dirname(__DIR__) . '/Template.php', true) . ";\n";
        $code .= '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n";
        $code .= "\$called = 0;\n";
        $code .= "\$user = function (\$errno, \$errstr) use (&\$called) { \$called++; return true; };\n";
        $code .= "set_error_handler(\$user);\n";
        $code .= "Zandy_Template::registerValidator(function (\$s) { throw new RuntimeException('validator-boom'); });\n";
        $code .= "try {\n";
        $code .= '    Zandy_Template::outString(' . var_export('m8.htm', true) . ', ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ", true);\n";
        $code .= "} catch (Exception \$e) {\n";
        $code .= "}\n";
        $code .= "trigger_error('probe', E_USER_WARNING);\n";
        $code .= "restore_error_handler();\n";
        $code .= "echo 'HANDLER_CALLED=' . \$called;\n";
        file_put_contents($this->tplDir . 'm8.htm', 'M8');
        touch($this->tplDir . 'm8.htm', time() - 3600);
        $out = $this->runScript($code);
        $this->assert(strpos($out, 'HANDLER_CALLED=1') !== false, 'M8 异常路径恢复用户 error handler（实际: ' . substr($out, 0, 200) . '）');

        // ── M16：同一秒内连续渲染只编译一次 ──
        $code = "<?php\n";
        $code .= 'require_once ' . var_export(dirname(__DIR__) . '/Template.php', true) . ";\n";
        $code .= '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n";
        $code .= '$GLOBALS["__zte_compiles"] = 0;' . "\n";
        $code .= "Zandy_Template::registerValidator(function (\$s) { \$GLOBALS['__zte_compiles']++; });\n";
        $code .= 'file_put_contents(' . var_export($this->tplDir . 'm16.htm', true) . ", 'M16');\n";
        $code .= 'Zandy_Template::outString(' . var_export('m16.htm', true) . ', ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ");\n";
        $code .= 'Zandy_Template::outString(' . var_export('m16.htm', true) . ', ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ");\n";
        $code .= "echo 'COMPILES=' . \$GLOBALS['__zte_compiles'];\n";
        $out = $this->runScript($code);
        $this->assert(strpos($out, 'COMPILES=1') !== false, 'M16 同一秒两次渲染只编译一次（实际: ' . substr($out, 0, 200) . '）');

        // M16：同秒内容变化仍应失效（mtime 相等时按内容指纹判定）
        file_put_contents($this->tplDir . 'm16b.htm', 'V1');
        touch($this->tplDir . 'm16b.htm', time() - 3600);
        $out = Zandy_Template::outString('m16b.htm', $this->tplDir, $this->cacheDir, true, array());
        $this->assert($out === 'V1', 'M16 同秒失效测试：首渲染 V1');
        $artifact = Zandy_Template::outCache('m16b.htm', $this->tplDir, $this->cacheDir, false);
        $sameSecond = time();
        touch($this->tplDir . 'm16b.htm', $sameSecond);
        touch($artifact, $sameSecond);
        clearstatcache();
        file_put_contents($this->tplDir . 'm16b.htm', 'V2');
        touch($this->tplDir . 'm16b.htm', $sameSecond);
        touch($artifact, $sameSecond);
        clearstatcache();
        $out = Zandy_Template::outString('m16b.htm', $this->tplDir, $this->cacheDir, false, array());
        $this->assert($out === 'V2', 'M16 同秒内容修改仍能失效（实际: ' . var_export($out, true) . '）');

        // ── M17：outHTML 同一秒修改后失效 ──
        file_put_contents($this->tplDir . 'm17.htm', 'H1');
        touch($this->tplDir . 'm17.htm', time() - 3600);
        $out = Zandy_Template::outHTML('m17.htm', $this->tplDir, $this->cacheDir, true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
        $this->assert($out === 'H1', 'M17 outHTML 同秒失效测试：首渲染 H1');
        $htmlCache = Zandy_Template::outHTML('m17.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
        $sameSecond = time();
        touch($this->tplDir . 'm17.htm', $sameSecond);
        touch($htmlCache, $sameSecond);
        file_put_contents($this->tplDir . 'm17.htm', 'H2');
        touch($this->tplDir . 'm17.htm', $sameSecond);
        touch($htmlCache, $sameSecond);
        clearstatcache();
        $out = Zandy_Template::outHTML('m17.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
        $this->assert($out === 'H2', 'M17 outHTML 同秒内容修改后失效（实际: ' . var_export($out, true) . '）');

        $this->rmdir($this->tplDir);
        echo "\n===== 缓存语义测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    private function rmdir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}

$test = new SemanticsCacheTest();
exit($test->run() ? 0 : 1);
