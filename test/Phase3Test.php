<?php
/**
 * Phase 3 测试（v1.8.0：DX 与安全）
 *
 * 覆盖：
 *   1. literal/verbatim 块——模板语法字面输出的唯一手段（nowdoc 隔离，零转义损耗）
 *   2. source map——编译期收集 产物行 → 模板行 映射
 *   3. validate() 诊断数组——结构错误收集模式（不 halt，返回全部诊断）
 *   4. 沙箱模式——编译期禁用 php/include 与超全局（allowlist 为空 = 全禁）
 *   5. strict_variables——未定义变量运行期告警（P5-1）
 *
 * 编写守则：模板片段一律单引号拼接；halt 用例子进程隔离。
 */
require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class Phase3Test extends TestKit
{
    private static function invokePrivate($method, ...$args)
    {
        $m = new ReflectionMethod('Zandy_Template', $method);
        if (PHP_VERSION_ID < 80100) {
            $m->setAccessible(true);
        }
        return $m->invoke(null, ...$args);
    }

    /** 渲染编译产物（压制 warning——告警类断言用独立 error handler 通道） */
    private static function renderProduct($code, &$warnings = array())
    {
        $level = error_reporting();
        error_reporting($level & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
            $out = ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            error_reporting($level);
            return get_class($e) . ': ' . $e->getMessage();
        }
        error_reporting($level);
        return $out;
    }

    public function run()
    {
        $this->testLiteralBlock();
        $this->testLiteralBlockPairing();
        $this->testSourceMap();
        $this->testValidateCollectsAll();
        $this->testValidateValidEmpty();
        $this->testSandboxGuards();
        $this->testStrictVariables();
        $this->testAlarmEmailThrottle();
        $this->testEvalFallbackSwitch();

        return $this->summary('Phase 3 测试');
    }

    // ---------- 1. literal 块 ----------

    private function testLiteralBlock()
    {
        // 字面输出：模板语法在 literal 内不解析、不插值、逐字呈现
        $t = 'A<!--{literal}-->{$var} <!--{if $x}--> {$a|f} <!--{/literal}-->B';
        $code = self::invokePrivate('compileViaTokens', $t);
        $GLOBALS['var'] = '值';
        $GLOBALS['x'] = true;
        $GLOBALS['a'] = 'z';
        $out = self::renderProduct($code);
        $this->assertTrue($out === 'A{$var} <!--{if $x}--> {$a|f} B', 'literal 块字面输出（模板语法不解析不插值）');
        unset($GLOBALS['var'], $GLOBALS['x'], $GLOBALS['a']);
    }

    private function testLiteralBlockPairing()
    {
        // 配对校验纳入块栈（子进程：halt 会 die）
        $baseDir = dirname(__DIR__);
        $f = sys_get_temp_dir() . '/zpte_p3_' . uniqid() . '.php';
        file_put_contents($f, '<?php chdir(' . var_export($baseDir, true) . ');require_once ' . var_export($baseDir . '/Template.php', true) . ";ob_start();Zandy_Template::parse('<!--{literal}-->X');");
        $output = array();
        exec('php ' . escapeshellarg($f) . ' 2>&1', $output);
        @unlink($f);
        $out = implode("\n", $output);
        $this->assertTrue(strpos($out, '/literal') !== false, 'literal 闭合缺失由块栈拦截（诊断点名 /literal）');
    }

    // ---------- 2. source map ----------

    private function testSourceMap()
    {
        $t = '<!--{if $a}-->X<!--{/if}-->' . "\n" . '<!--{if $b}-->Y<!--{/if}-->';
        self::invokePrivate('compileViaTokens', $t);
        $map = Zandy_Template::getLastSourceMap();
        // native 产物行紧凑（多指令共享产物行，映射首中即记）——计数阈值
        // 按形态调整；heredoc/nowdoc/quote 每指令独立产物行（>=4）
        $min = Zandy_Template::productSyntaxMode() === 'native' ? 2 : 4;
        $ok = is_array($map) && count($map) >= $min;
        // 四个指令 token（2 if + 2 /if）都应登记映射
        $this->assertTrue($ok, 'source map 收集指令 token 的 产物行→模板行 映射');
    }

    // ---------- 3. validate() 诊断数组 ----------

    private function testValidateCollectsAll()
    {
        // 多错误一次收集：多余闭合 + 交错嵌套
        $t = '<!--{/loop}--><!--{if $a}--><!--{loop $b AS $v}--><!--{/if}-->';
        $diags = Zandy_Template::validate($t);
        $text = implode("\n", $diags);
        $ok = is_array($diags) && count($diags) >= 2 && strpos($text, '/loop') !== false && strpos($text, '交错') !== false;
        $this->assertTrue($ok, 'validate() 一次收集全部结构诊断（不 halt）');
    }

    private function testValidateValidEmpty()
    {
        $t = '<!--{if $a}--><!--{loop $b AS $v}--><!--{/loop}--><!--{/if}-->';
        $diags = Zandy_Template::validate($t);
        $this->assertTrue($diags === array(), '合法模板 validate() 返回空数组');
    }

    // ---------- 4. 沙箱模式 ----------

    private function testSandboxGuards()
    {
        $baseDir = dirname(__DIR__);
        $cases = array(
            array('php 指令', '<!--{php}-->echo 1;<!--{/php}-->'),
            array('include 指令', '<!--{include inc.php}-->'),
            array('include_once 指令', '<!--{include_once inc.php}-->'),
            array('超全局输出', '{$_GET["x"]}'),
            array('超全局条件', '<!--{if $_SERVER["x"]}-->A<!--{/if}-->'),
        );
        $allOk = true;
        foreach ($cases as $c) {
            $f = sys_get_temp_dir() . '/zpte_p3_' . uniqid() . '.php';
            $code = '<?php chdir(' . var_export($baseDir, true) . ');require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
                . '$GLOBALS["siteConf"]["tpl_sandbox"] = true;' . "\n"
                . 'ob_start();Zandy_Template::parse(' . var_export($c[1], true) . ");\n";
            file_put_contents($f, $code);
            $output = array();
            exec('php ' . escapeshellarg($f) . ' 2>&1', $output);
            @unlink($f);
            $out = implode("\n", $output);
            if (strpos($out, '沙箱') === false) {
                $allOk = false;
                echo "  [沙箱缺失] {$c[0]}: " . substr($out, 0, 100) . "\n";
            }
        }
        $this->assertTrue($allOk, '沙箱模式编译期拦截 php/include/超全局（诊断含"沙箱"）');
    }

    // ---------- 5. strict_variables（P5-1） ----------

    private function testStrictVariables()
    {
        $GLOBALS['siteConf']['tpl_strict_variables'] = true;
        $code = self::invokePrivate('compileViaTokens', 'V={$maybe};');
        unset($GLOBALS['siteConf']['tpl_strict_variables']);
        $hasCheck = strpos($code, 'isset($maybe)') !== false && strpos($code, 'strict_variables') !== false;
        $this->assertTrue($hasCheck, 'strict_variables 开启时简单变量输出编译 isset 检查与告警');
        // 运行期：未定义 → 告警；已定义 → 正常输出
        $warnings = array();
        set_error_handler(function ($no, $msg) use (&$warnings) {
            $warnings[] = $msg;
            return true;
        });
        $GLOBALS['siteConf']['tpl_strict_variables'] = true;
        $out = self::renderProduct($code);
        restore_error_handler();
        unset($GLOBALS['siteConf']['tpl_strict_variables']);
        $this->assertTrue(strpos($out, 'V=') === 0 && count($warnings) >= 1 && strpos($warnings[0], '$maybe') !== false, 'strict_variables 未定义变量运行期告警且不中断渲染');
    }

    // ---------- 7. eval 兜底开关（v1.11.0） ----------

    private function testEvalFallbackSwitch()
    {
        // 副作用探针模板：php 块写标记文件——eval 兜底执行产物时标记出现
        $marker = sys_get_temp_dir() . '/zpte_eval_marker_' . uniqid();
        $tplDir = sys_get_temp_dir() . '/zpte_eval_' . uniqid() . '/';
        @mkdir($tplDir, 0777, true);
        @mkdir($tplDir . 'cache/', 0777, true);
        file_put_contents($tplDir . 'side.htm', '<!--{php}-->file_put_contents(' . var_export($marker, true) . ", 'x')<!--{/php}-->OK");
        $baseDir = dirname(__DIR__);
        $runCase = function ($switchOff) use ($baseDir, $tplDir, $marker) {
            @unlink($marker);
            $code = "<?php chdir(" . var_export($baseDir, true) . ");\n"
                . "require_once " . var_export($baseDir . '/Template.php', true) . ";\n"
                . "\$GLOBALS[\"siteConf\"] = array(\"tplDir\" => " . var_export($tplDir, true)
                . ", \"tplBaseDir\" => " . var_export(dirname($tplDir), true)
                . ", \"tplCacheBaseDir\" => " . var_export($tplDir . 'cache/', true)
                . ($switchOff ? ", \"tpl_eval_fallback\" => false" : "") . ");\n"
                . "ob_start();\n"
                . "Zandy_Template::outCache('side.htm', " . var_export($tplDir, true) . ", " . var_export($tplDir . 'cache/', true) . ");\n"
                . "ob_end_clean();\n"
                . "echo file_exists(" . var_export($marker, true) . ") ? 'MARKER_YES' : 'MARKER_NO';\n";
            $f = sys_get_temp_dir() . '/zpte_eval_' . uniqid() . '.php';
            file_put_contents($f, $code);
            $output = array();
            exec('php -d opcache.enable=0 -d disable_functions=exec,shell_exec,proc_open,popen ' . escapeshellarg($f) . ' 2>&1', $output);
            @unlink($f);
            return implode("\n", $output);
        };
        $on = $runCase(false);
        $off = $runCase(true);
        @unlink($marker);
        $ok = strpos($on, 'MARKER_YES') !== false && strpos($off, 'MARKER_NO') !== false;
        $this->assertTrue($ok, 'eval 兜底开关：默认开（副作用探针执行）/ tpl_eval_fallback=false（跳过执行）');
    }

    // ---------- 6. 告警邮件频控去重（v1.10.0，终审 deferred minor） ----------

    private function testAlarmEmailThrottle()
    {
        // send_mail 计数桩（sendAlarmEmail 仅在 send_mail 存在时发信）
        $GLOBALS['__alarm_count'] = 0;
        if (!function_exists('send_mail')) {
            eval('function send_mail($to, $msg, $a = "", $cc = "", $from = "", $b = "") { $GLOBALS["__alarm_count"]++; }');
        }
        $GLOBALS['siteConf'] = array('alarmEmailThrottle' => 300);
        Zandy_Template::sendAlarmEmail('模板语法错误：测试告警X', E_USER_ERROR);
        Zandy_Template::sendAlarmEmail('模板语法错误：测试告警X', E_USER_ERROR);
        $ok = $GLOBALS['__alarm_count'] === 1;
        // 不同签名 → 各发一封
        Zandy_Template::sendAlarmEmail('模板语法错误：测试告警Y', E_USER_ERROR);
        $ok = $ok && $GLOBALS['__alarm_count'] === 2;
        // 频控关闭（0）→ 同签名也发
        $GLOBALS['siteConf']['alarmEmailThrottle'] = 0;
        Zandy_Template::sendAlarmEmail('模板语法错误：测试告警Y', E_USER_ERROR);
        $ok = $ok && $GLOBALS['__alarm_count'] === 3;
        unset($GLOBALS['siteConf']);
        $this->assertTrue($ok, '告警邮件频控去重（同签名窗口去重/异签名各发/0 关闭频控）');
    }
}

$test = new Phase3Test();
$ok = $test->run();
exit($ok ? 0 : 1);
