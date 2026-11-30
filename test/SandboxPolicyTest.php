<?php
/**
 * 沙箱策略对象测试（v1.11.0，P5-4/T1）
 *
 * 编译期沙箱从布尔开关升级为策略对象：函数/方法/属性/静态调用四级
 * 白名单，表达式调用面提取字符串感知（引号内的 name( 不误报），
 * PHP 语言构造（isset/empty/array/list/unset）永远放行。
 * 未配置策略对象时保持 v1.8.0 行为（超全局 + php/include 拦截）。
 */
require_once __DIR__ . '/../Template.php';

class SandboxPolicyTest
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

    /** 子进程编译（halt 会 die）；策略配置用数组形态（var_export 安全） */
    private static function compileInSubprocess($template, $policyConfig)
    {
        $baseDir = dirname(__DIR__);
        $policyCode = var_export($policyConfig, true);
        $code = "<?php chdir(" . var_export($baseDir, true) . ");\n"
            . "require_once " . var_export($baseDir . '/Template.php', true) . ";\n"
            . "\$GLOBALS[\"siteConf\"] = array(\"tpl_sandbox\" => true, \"tpl_sandbox_policy\" => " . $policyCode . ");\n"
            . "\$tplDir = sys_get_temp_dir() . \"/zte_sp_\" . uniqid() . \"/\";\n"
            . "@mkdir(\$tplDir, 0777, true);\n"
            . "\$GLOBALS[\"siteConf\"][\"tplDir\"] = \$tplDir;\n"
            . "\$GLOBALS[\"siteConf\"][\"tplBaseDir\"] = dirname(\$tplDir);\n"
            . "\$GLOBALS[\"siteConf\"][\"tplCacheBaseDir\"] = \$tplDir . \"cache/\";\n"
            . "@mkdir(\$tplDir . \"cache/\", 0777, true);\n"
            . "ob_start();\n"
            . "Zandy_Template::parse(" . var_export($template, true) . ");\n"
            . "ob_end_clean();\n"
            . "echo \"PARSE_OK\";\n";
        $f = sys_get_temp_dir() . '/zte_sp_' . uniqid() . '.php';
        file_put_contents($f, $code);
        $output = array();
        exec('php ' . escapeshellarg($f) . ' 2>&1', $output);
        @unlink($f);
        return implode("\n", $output);
    }

    /** 进程内编译（放行用例：halt 不会发生） */
    private static function compileInProcess($template, $policy)
    {
        $tplDir = sys_get_temp_dir() . '/zte_sp_' . uniqid() . '/';
        @mkdir($tplDir, 0777, true);
        @mkdir($tplDir . 'cache/', 0777, true);
        $GLOBALS['siteConf'] = array(
            'tpl_sandbox' => true,
            'tpl_sandbox_policy' => $policy,
            'tplDir' => $tplDir,
            'tplBaseDir' => dirname($tplDir),
            'tplCacheBaseDir' => $tplDir . 'cache/',
        );
        ob_start();
        Zandy_Template::parse($template, $tplDir, $tplDir . 'cache/');
        ob_end_clean();
        unset($GLOBALS['siteConf']);
        return true;
    }

    public function run()
    {
        $this->testFunctionAllowlist();
        $this->testMethodAllowlist();
        $this->testPropertyAllowlist();
        $this->testStringLiteralNoFalsePositive();
        $this->testBuiltinConstructsAlwaysAllowed();
        $this->testArrayConfigForm();
        $this->testNoPolicyKeepsV8Behavior();

        echo "\n===== 沙箱策略对象测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    /** 函数白名单：允许的放行，未列出的拦截 */
    private function testFunctionAllowlist()
    {
        $policy = new Zandy_Template_SandboxPolicy();
        $policy->allowFunction('strtoupper');
        $ok = self::compileInProcess('{echo strtoupper($s)}', $policy);
        $out2 = self::compileInSubprocess('{echo system($c)}', array('functions' => array('strtoupper')));
        $ok = $ok && strpos($out2, 'PARSE_OK') === false && strpos($out2, '沙箱') !== false;
        $this->assert($ok, '函数白名单：strtoupper 放行 / system 拦截（策略对象配置）');
    }

    /** 方法白名单 */
    private function testMethodAllowlist()
    {
        $policy = new Zandy_Template_SandboxPolicy();
        $policy->allowMethod('getName');
        $ok = self::compileInProcess('{$obj->getName()}', $policy);
        $out2 = self::compileInSubprocess('{$obj->delete()}', array('methods' => array('getName')));
        $ok = $ok && strpos($out2, 'PARSE_OK') === false && strpos($out2, '沙箱') !== false;
        $this->assert($ok, '方法白名单：getName 放行 / delete 拦截');
    }

    /** 属性白名单 */
    private function testPropertyAllowlist()
    {
        $policy = new Zandy_Template_SandboxPolicy();
        $policy->allowProperty('name');
        $ok = self::compileInProcess('{$obj->name}', $policy);
        $out2 = self::compileInSubprocess('{$obj->secret}', array('properties' => array('name')));
        $ok = $ok && strpos($out2, 'PARSE_OK') === false && strpos($out2, '沙箱') !== false;
        $this->assert($ok, '属性白名单：name 放行 / secret 拦截');
    }

    /** 字符串字面量不误报：引号内的 name( 不提取 */
    private function testStringLiteralNoFalsePositive()
    {
        $policy = new Zandy_Template_SandboxPolicy(); // 空白名单
        $ok = self::compileInProcess('{echo "call foo() bar("}', $policy);
        $this->assert($ok, '字符串字面量内的 name( 不误报（字符串感知提取）');
    }

    /** PHP 语言构造永远放行（isset/empty/array/list/unset 是语法非函数） */
    private function testBuiltinConstructsAlwaysAllowed()
    {
        $policy = new Zandy_Template_SandboxPolicy(); // 空白名单
        $ok = self::compileInProcess('{echo isset($x) ? "y" : "n"}', $policy);
        $ok = $ok && self::compileInProcess('<!--{if empty($x)}-->E<!--{/if}-->', $policy);
        $this->assert($ok, 'PHP 语言构造（isset/empty）空白名单下放行');
    }

    /** 数组配置形态（Engine 配置友好） */
    private function testArrayConfigForm()
    {
        $config = array('functions' => array('strtoupper'), 'methods' => array('getName'));
        $out1 = self::compileInSubprocess('{echo strtoupper($s)}', $config);
        $ok = strpos($out1, 'PARSE_OK') !== false;
        $out2 = self::compileInSubprocess('{echo system($c)}', $config);
        $ok = $ok && strpos($out2, 'PARSE_OK') === false;
        $this->assert($ok, '数组配置形态：functions/methods 键等效策略对象');
    }

    /** 无策略对象（仅 tpl_sandbox=true）：保持 v1.8.0 行为 */
    private function testNoPolicyKeepsV8Behavior()
    {
        $out1 = self::compileInSubprocess('<!--{php}-->echo 1;<!--{/php}-->', null);
        $ok = strpos($out1, '沙箱') !== false;
        $out2 = self::compileInSubprocess('{$_GET["x"]}', null);
        $ok = $ok && strpos($out2, '沙箱') !== false;
        $out3 = self::compileInSubprocess('{echo strtoupper($s)}', null);
        $ok = $ok && strpos($out3, 'PARSE_OK') !== false;
        $this->assert($ok, '无策略对象：php/超全局仍拦截，普通函数不受限（v1.8.0 行为保持）');
    }
}

$test = new SandboxPolicyTest();
$ok = $test->run();
exit($ok ? 0 : 1);
