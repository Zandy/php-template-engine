<?php
/**
 * 扩展协议符合性测试（v1.11.0，P5-6/T2）
 *
 * 测的是协议本身（不是某个插件）：注册→编译→生效全链路、内省 API、
 * 协议版本常量、重复注册防护、保留名拒绝、before/after 挂点、
 * context 字段完整性、过滤器契约、校验器契约。
 */
require_once __DIR__ . '/../Template.php';

class ExtensionProtocolTest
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

    private static function render($code)
    {
        $level = error_reporting();
        error_reporting($level & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval($code);
            $out = ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            error_reporting($level);
            return get_class($e) . ': ' . $e->getMessage();
        } catch (Exception $e) {
            ob_end_clean();
            error_reporting($level);
            return get_class($e) . ': ' . $e->getMessage();
        }
        error_reporting($level);
        return $out;
    }

    public function run()
    {
        $this->testProtocolVersionConstant();
        $this->testIntrospectionAPIs();
        $this->testRegistrationToCompileLifecycle();
        $this->testDuplicateRegistrationGuard();
        $this->testReservedNameRejection();
        $this->testContextFields();
        $this->testFilterContract();
        $this->testValidatorContract();

        echo "\n===== 扩展协议符合性测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    /** 协议版本常量存在且形如 X.Y */
    private function testProtocolVersionConstant()
    {
        $ok = defined('Zandy_Template::ZTE_EXTENSION_PROTOCOL_VERSION')
            && preg_match('/^\d+\.\d+$/', Zandy_Template::ZTE_EXTENSION_PROTOCOL_VERSION) === 1;
        $this->assert($ok, '协议版本常量 ZTE_EXTENSION_PROTOCOL_VERSION 存在且形如 X.Y');
    }

    /** 内省 API：注册后可在对应桶中查到 */
    private function testIntrospectionAPIs()
    {
        $h = function ($c, $p, $ctx) {
            return $c;
        };
        Zandy_Template::registerDirective('proto-dir-after', $h, 'after');
        Zandy_Template::registerDirective('proto-dir-before', $h, 'before');
        Zandy_Template::registerFunction('proto-fn', function ($v, $p) {
            return $v;
        });
        $dirs = Zandy_Template::getRegisteredDirectives();
        $fns = Zandy_Template::getRegisteredFunctions();
        $vals = Zandy_Template::getRegisteredValidators();
        $ok = isset($dirs['after']['proto-dir-after']) && isset($dirs['before']['proto-dir-before']);
        $ok = $ok && isset($fns['after']['proto-fn']);
        $ok = $ok && is_array($vals);
        $this->assert($ok, '内省 API：getRegisteredDirectives/Functions/Validators 按桶返回注册表');
    }

    /** 注册→编译→生效全链路 */
    private function testRegistrationToCompileLifecycle()
    {
        Zandy_Template::registerDirective('proto-hello', function ($content, $params, $ctx) {
            return '<b>HELLO:' . $params . '</b>' . $content;
        });
        $code = Zandy_Template::parse('<!--{proto-hello world}-->');
        $out = self::render($code);
        $this->assert(strpos($out, '<b>HELLO:world</b>') !== false, '协议全链路：注册指令→编译→handler 生效');
    }

    /** 重复注册防护：同名第二次注册被忽略（先到先得） */
    private function testDuplicateRegistrationGuard()
    {
        Zandy_Template::registerDirective('proto-dup', function ($c, $p, $ctx) {
            return 'FIRST';
        });
        Zandy_Template::registerDirective('proto-dup', function ($c, $p, $ctx) {
            return 'SECOND';
        });
        $code = Zandy_Template::parse('<!--{proto-dup}-->');
        $out = self::render($code);
        $this->assert(strpos($out, 'FIRST') !== false && strpos($out, 'SECOND') === false, '重复注册防护：先到先得，第二个 handler 被忽略');
    }

    /** 保留名拒绝：内置指令名不可注册 */
    private function testReservedNameRejection()
    {
        $warned = false;
        set_error_handler(function ($no, $msg) use (&$warned) {
            $warned = strpos($msg, 'conflicts with a built-in') !== false;
            return true;
        });
        Zandy_Template::registerDirective('if', function ($c, $p, $ctx) {
            return 'HIJACK';
        });
        restore_error_handler();
        $dirs = Zandy_Template::getRegisteredDirectives();
        $notRegistered = !isset($dirs['after']['if']) && !isset($dirs['before']['if']);
        $this->assert($warned && $notRegistered, '保留名拒绝：内置指令名注册被拒并告警，注册表无污染');
    }

    /** context 字段完整性：tplDir/cacheDir/EOB/tplFileName */
    private function testContextFields()
    {
        $captured = null;
        Zandy_Template::registerDirective('proto-ctx', function ($content, $params, $ctx) use (&$captured) {
            $captured = $ctx;
            return '';
        });
        Zandy_Template::parse('<!--{proto-ctx}-->', '/tmp/tpl/', '/tmp/cache/', 'demo.htm');
        $ok = is_array($captured)
            && array_key_exists('tplDir', $captured)
            && array_key_exists('cacheDir', $captured)
            && array_key_exists('EOB', $captured)
            && array_key_exists('tplFileName', $captured)
            && $captured['tplFileName'] === 'demo.htm';
        $this->assert($ok, 'context 字段完整：tplDir/cacheDir/EOB/tplFileName（tplFileName 透传）');
    }

    /** 过滤器契约：handler 收 ($value, $params)，返回变换后表达式 */
    private function testFilterContract()
    {
        $received = array();
        Zandy_Template::registerFunction('proto-wrap', function ($value, $params) use (&$received) {
            $received = array($value, $params);
            return 'strtoupper(' . $value . ')';
        });
        $GLOBALS['pv'] = 'abc';
        $code = Zandy_Template::parse('{$pv|proto-wrap:7}');
        $out = self::render($code);
        $ok = $out === 'ABC' && $received[0] === '$pv' && $received[1] === '7';
        $this->assert($ok, '过滤器契约：handler 收表达式串与参数，返回变换后表达式（渲染 ABC）');
        unset($GLOBALS['pv']);
    }

    /** 校验器契约：编译期运行，可 halt（子进程验证） */
    private function testValidatorContract()
    {
        $baseDir = dirname(__DIR__);
        $code = "<?php chdir(" . var_export($baseDir, true) . ");\n"
            . "require_once " . var_export($baseDir . '/Template.php', true) . ";\n"
            . "Zandy_Template::registerValidator(function (\$tpl) {\n"
            . "    if (strpos(\$tpl, 'FORBIDDEN') !== false) {\n"
            . "        Zandy_Template::halt('校验器拦截：模板含 FORBIDDEN', true);\n"
            . "    }\n"
            . "});\n"
            . "ob_start();\n"
            . "Zandy_Template::parse('X<!--{if \$a}-->FORBIDDEN<!--{/if}-->');\n"
            . "ob_end_clean();\n"
            . "echo 'PARSE_OK';\n";
        $f = sys_get_temp_dir() . '/zte_proto_' . uniqid() . '.php';
        file_put_contents($f, $code);
        $output = array();
        exec('php ' . escapeshellarg($f) . ' 2>&1', $output);
        @unlink($f);
        $out = implode("\n", $output);
        $ok = strpos($out, 'PARSE_OK') === false && strpos($out, '校验器拦截') !== false;
        $this->assert($ok, '校验器契约：编译期运行，halt 拦截生效（子进程验证）');
    }
}

$test = new ExtensionProtocolTest();
$ok = $test->run();
exit($ok ? 0 : 1);
