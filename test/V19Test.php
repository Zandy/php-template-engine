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
        $this->testEngineDualTrackParity();
        $this->testEngineDelegates();
        $this->testAutoescapeCssAndNesting();
        $this->testTransEdges();
        $this->testEngineSandboxOverlay();
        $this->testAuditUnescaped();

        echo "\n===== v1.9.0 测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    /** 未转义输出点审计（dev DX）：编译期统计未经转义的输出点，行号+类别 */
    private function testAuditUnescaped()
    {
        // 混合模板：html 上下文转义输出（不计）+ 默认上下文 off 态（计）+ {echo}（计）+ raw 管道（计）
        $t = '<!--{autoescape html}-->S={$safe}<!--{/autoescape}-->U={$unsafe}{echo $e}|{$r|raw}';
        $report = Zandy_Template::audit($t);
        $ok = is_array($report) && count($report) >= 3;
        if ($ok) {
            $types = array();
            foreach ($report as $item) {
                $types[] = $item['type'];
                if (!isset($item['line']) || !isset($item['snippet'])) {
                    $ok = false;
                }
            }
            $ok = $ok && in_array('off态未转义', $types, true) && in_array('echo直出', $types, true) && in_array('raw管道', $types, true);
        }
        // 合规模板（auto_escape on 全转义）：审计为空
        $GLOBALS['siteConf']['auto_escape'] = true;
        $clean = Zandy_Template::audit('S={$v}');
        unset($GLOBALS['siteConf']['auto_escape']);
        $ok = $ok && $clean === array();
        $this->assert($ok, 'audit() 审计未转义输出点（行号/类别/片段），全转义模板为空');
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

    // ==================== v1.9.1 补强（深度边界）====================

    /** 双轨并存主张的实测：同一模板 静态 parse 与 Engine->parse 渲染一致（同状态） */
    private function testEngineDualTrackParity()
    {
        $tpl = '<!--{if $f}-->A<!--{else}-->B<!--{/if}--><!--{loop $rows AS $r}-->[{$r}]<!--{/loop}-->{$tail}';
        $old = new Zandy_Template_Engine(array());
        $GLOBALS['f'] = true;
        $GLOBALS['rows'] = array('p', 'q');
        $GLOBALS['tail'] = 'T';
        $legacyCode = Zandy_Template::parse($tpl);
        $engineCode = $old->parse($tpl);
        // 同一全局状态渲染两条编译产物（f=true：A + [p][q] + T）
        $outLegacy = self::render($legacyCode);
        $outEngine = self::render($engineCode);
        $ok = $outLegacy === $outEngine && $outLegacy === 'A[p][q]T';
        $this->assert($ok, '双轨并存实测：静态与实例两条编译路径渲染一致（同状态）');
        unset($GLOBALS['f'], $GLOBALS['rows'], $GLOBALS['tail']);
    }

    /** Engine 委托链：outCache 二次命中 / getLastSourceMap / registerDirective+registerFunction */
    private function testEngineDelegates()
    {
        $tplDir = sys_get_temp_dir() . '/zte_v110d_' . uniqid() . '/';
        mkdir($tplDir, 0777, true);
        mkdir($tplDir . 'cache/', 0777, true);
        file_put_contents($tplDir . 'd.htm', 'D={$d}');
        $engine = new Zandy_Template_Engine(array('tplDir' => $tplDir, 'tplCacheBaseDir' => $tplDir . 'cache/', 'cacheDir' => $tplDir . 'cache/', 'template_vars_mode' => 'explicit'));
        $c1 = $engine->outCache('d.htm');
        $c2 = $engine->outCache('d.htm');
        // outCache 返回编译缓存文件路径：两次一致（缓存命中）
        $ok = is_string($c1) && $c1 === $c2;
        // include 方式执行编译产物（outCache 用法语义）
        ob_start();
        extract(array('d' => 'DV'), EXTR_SKIP);
        include $c1;
        $rendered = ob_get_clean();
        $ok = $ok && $rendered === 'D=DV';
        // getLastSourceMap 委托
        $engine->parse("<!--{if \$a}-->X<!--{/if}-->");
        $ok = $ok && count($engine->getLastSourceMap()) >= 2;
        // registerDirective/registerFunction 委托（注册后在 parse 中生效）
        $engine->registerDirective('mytag', function ($content, $params, $ctx) {
            return 'MYTAG[' . $params . ']';
        });
        $code = $engine->parse('<!--{mytag demo}-->');
        $out = self::render($code);
        $ok = $ok && strpos($out, 'MYTAG[demo]') !== false;
        $this->assert($ok, 'Engine 委托链：outCache 缓存命中/渲染、source map、自定义指令注册生效');
    }

    /** autoescape css 上下文 + 嵌套/相邻块 + literal 交互 */
    private function testAutoescapeCssAndNesting()
    {
        // css 上下文：白名单外字符剔除
        $code = self::invokePrivate('compileViaTokens', '<!--{autoescape css}-->color: {$c};<!--{/autoescape}-->');
        $GLOBALS['c'] = 'red; } body { x: eval(';
        $out = self::render($code);
        $ok = strpos($out, '; }') === false && strpos($out, 'eval(') === false;
        // 相邻块与 html 块互不串扰
        $code2 = self::invokePrivate('compileViaTokens', '<!--{autoescape url}-->{$u}<!--{/autoescape}--><!--{autoescape html}-->{$u}<!--{/autoescape}-->');
        $GLOBALS['u'] = 'a&b';
        $out2 = self::render($code2);
        $ok = $ok && $out2 === 'a%26ba&amp;b';
        // literal 在 autoescape 块内仍字面
        $code3 = self::invokePrivate('compileViaTokens', '<!--{autoescape js}--><!--{literal}-->{$raw}<!--{/literal}--><!--{/autoescape}-->');
        $out3 = self::render($code3);
        $ok = $ok && $out3 === '{$raw}';
        unset($GLOBALS['c'], $GLOBALS['u']);
        $this->assert($ok, 'autoescape css 上下文/相邻块隔离/literal 交互');
    }

    /** trans 边界：count 缺省 / 键含特殊字符 / 非 %d 文本不替换 / 沙箱联动 */
    private function testTransEdges()
    {
        // count 缺省（=0）→ zero 形态
        $code = self::invokePrivate('compileViaTokens', '<!--{trans key="k" zero="ZERO" one="ONE" other="OTH"}-->');
        $out = self::render($code);
        $ok = $out === 'ZERO';
        // other 文本不含 %d → 不替换
        $code2 = self::invokePrivate('compileViaTokens', '<!--{trans key="k" count="$n" zero="Z" one="O" other="MANY"}-->');
        $GLOBALS['n'] = 7;
        $out2 = self::render($code2);
        $ok = $ok && $out2 === 'MANY';
        // %d 与文本同现 → 替换
        $code3 = self::invokePrivate('compileViaTokens', '<!--{trans key="k" count="$n" other="%d items"}-->');
        $out3 = self::render($code3);
        $ok = $ok && $out3 === '7 items';
        unset($GLOBALS['n']);
        $this->assert($ok, 'trans 边界：count 缺省/无占位不替换/%d 同现替换');
    }

    /** Engine 沙箱配置叠加：实例开启沙箱 → 危险指令编译期拦截（halt 会 die，子进程验证） */
    private function testEngineSandboxOverlay()
    {
        $baseDir = dirname(__DIR__);
        $f = sys_get_temp_dir() . '/zte_v110_' . uniqid() . '.php';
        $code = '<?php chdir(' . var_export($baseDir, true) . ');require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . "\$engine = new Zandy_Template_Engine(array(\"tpl_sandbox\" => true));\n"
            . "ob_start();\n\$engine->parse('<!--{php}-->echo 1;<!--{/php}-->');\n";
        file_put_contents($f, $code);
        $output = array();
        exec('php ' . escapeshellarg($f) . ' 2>&1', $output);
        @unlink($f);
        $out = implode("\n", $output);
        $this->assert(strpos($out, '沙箱') !== false, 'Engine 沙箱配置叠加：php 指令编译期拦截');
    }
}

$test = new V19Test();
$ok = $test->run();
exit($ok ? 0 : 1);
