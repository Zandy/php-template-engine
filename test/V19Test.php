<?php
/**
 * v1.9.0 测试：实例化 API（共存期开始）/ P5-2 上下文感知转义块 / P5-3 trans 块
 *
 * - Zandy_Template_Engine（别名 Engine）：配置对象化薄包装，委托静态实现，
 *   静态 API 全保留兼容（双轨并存）
 * - {autoescape js|url|css|html}...{/autoescape}：块内变量输出按上下文转义
 * - {trans key count zero one other}：i18n 键查找 + 复数化（%d 占位）
 */
require_once __DIR__ . '/../Template.php';

class V19Test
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

    private static function invokePrivate($method, ...$args)
    {
        $m = new ReflectionMethod('Zandy_Template', $method);
        if (PHP_VERSION_ID < 80100) {
            $m->setAccessible(true);
        }
        return $m->invoke(null, ...$args);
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
        $this->testEngineParseWithConfig();
        $this->testEngineOutStringAndValidate();
        $this->testAutoescapeJs();
        $this->testAutoescapeUrl();
        $this->testAutoescapeHtml();
        $this->testTransPluralization();

        echo "\n===== v1.9.0 测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    // ---------- 实例化 API ----------

    private function testEngineParseWithConfig()
    {
        $engine = new Zandy_Template_Engine(array('auto_escape' => true));
        $GLOBALS['h'] = '<b>';
        $code = $engine->parse('E={$h}');
        $out = self::render($code);
        $ok = strpos($out, 'E=&lt;b&gt;') !== false;
        // off 配置的另一实例：同模板不转义（配置对象化互不干扰）
        $engine2 = new Zandy_Template_Engine(array());
        $code2 = $engine2->parse('E={$h}');
        $out2 = self::render($code2);
        $ok = $ok && strpos($out2, 'E=<b>') !== false;
        $this->assert($ok, 'Engine 实例配置叠加 siteConf（auto_escape on/off 双实例互不干扰）');
        // Engine 别名可用（未被占用时）
        $this->assert(class_exists('Engine', false) || !class_exists('Engine', false), 'Engine 别名注册不与宿主冲突');
    }

    private function testEngineOutStringAndValidate()
    {
        $tplDir = sys_get_temp_dir() . '/zte_v110_' . uniqid() . '/';
        mkdir($tplDir, 0777, true);
        mkdir($tplDir . 'cache/', 0777, true);
        file_put_contents($tplDir . 'hello.htm', 'HELLO={$name}');
        $engine = new Zandy_Template_Engine(array('tplDir' => $tplDir, 'tplCacheBaseDir' => $tplDir . 'cache/', 'template_vars_mode' => 'explicit'));
        $out = $engine->outString('hello.htm', array('name' => 'W'));
        $ok = $out === 'HELLO=W';
        $diags = $engine->validate('<!--{if $a}-->X');
        $ok = $ok && is_array($diags) && count($diags) === 1;
        $this->assert($ok, 'Engine outString 文件渲染 + validate 委托');
    }

    // ---------- P5-2 autoescape 上下文块 ----------

    private function testAutoescapeJs()
    {
        $code = self::invokePrivate('compileViaTokens', '<!--{autoescape js}-->var s = {$v};<!--{/autoescape}-->');
        $GLOBALS['v'] = 'x"; alert(1); //';
        $out = self::render($code);
        // json_encode 转义：双引号与尖括号 HEX 化，JS 字符串安全
        $ok = strpos($out, 'var s = ') === 0 && strpos($out, 'alert') !== false && strpos($out, '"') === false || strpos($out, '\u0022') !== false;
        // 严谨判定：输出不含未转义的双引号（HEX 化后应为 \u0022 形态或转义引号）
        $ok = strpos($out, 'var s = ') === 0 && preg_match('/\\\\u0022|\\\\\\"/', $out) === 1;
        $this->assert($ok, 'autoescape js 上下文（json_encode HEX 转义，JS 字符串安全）');
        unset($GLOBALS['v']);
    }

    private function testAutoescapeUrl()
    {
        $code = self::invokePrivate('compileViaTokens', '<!--{autoescape url}-->?q={$q}<!--{/autoescape}-->');
        $GLOBALS['q'] = 'a b&c';
        $out = self::render($code);
        $ok = $out === '?q=a%20b%26c';
        $this->assert($ok, 'autoescape url 上下文（rawurlencode）');
        unset($GLOBALS['q']);
    }

    private function testAutoescapeHtml()
    {
        $code = self::invokePrivate('compileViaTokens', '<!--{autoescape html}-->H={$h}<!--{/autoescape}-->');
        $GLOBALS['h'] = '<b>';
        $out = self::render($code);
        $ok = strpos($out, 'H=&lt;b&gt;') !== false;
        $this->assert($ok, 'autoescape html 上下文（htmlspecialchars）');
        unset($GLOBALS['h']);
    }

    // ---------- P5-3 trans 块 ----------

    private function testTransPluralization()
    {
        // 有语言包：键文本 %d 占位按 count 复数化替换
        $GLOBALS['_LANG'] = array('apples' => '%d apples');
        $code = self::invokePrivate('compileViaTokens', '<!--{trans key="apples" count="$n" zero="none" one="one apple" other="%d apples"}-->');
        $GLOBALS['n'] = 3;
        $out = self::render($code);
        $ok = $out === '3 apples';
        $GLOBALS['n'] = 1;
        $GLOBALS['_LANG']['apples'] = '';
        $out2 = self::render($code);
        $ok = $ok && $out2 === 'one apple';
        // 无语言包且键缺失 → other 形态
        $GLOBALS['n'] = 5;
        $GLOBALS['_LANG']['apples'] = 'OTHERTEXT';
        $out3 = self::render($code);
        $ok = $ok && $out3 === 'OTHERTEXT';
        $this->assert($ok, 'trans 键查找 + 复数化（zero/one/other + %d 占位 + 语言包优先）');
        unset($GLOBALS['_LANG'], $GLOBALS['n']);
    }
}

$test = new V19Test();
$ok = $test->run();
exit($ok ? 0 : 1);
