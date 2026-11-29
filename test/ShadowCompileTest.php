<?php
/**
 * 影子编译测试（解析现代化 2b：token 编译器）
 *
 * 裁决⑦离线影子模式：token 编译器 compileViaTokens 与旧正则流水线并行，
 * 对 fixture 语料做「渲染输出逐字节一致 + 双方产物 php -l 通过」比对，
 * 差异清零后才切换默认路径。已知差异白名单类（循环 else 体嵌套 loop——
 * 旧产物捕获错位损坏）单独断言"新输出正确渲染"。
 *
 * 本文件前半部分锁定三态词法（lexTokenStream）的分类契约：
 *   static / directive / output（var|pipe|time|now|date|echo|const|lang）
 *
 * 编写守则：模板片段一律单引号拼接；token 断言用反射调用私有词法器。
 */
require_once __DIR__ . '/../Template.php';

class ShadowCompileTest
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

    /** 反射调用私有方法（词法器/编译器在翻转前保持私有） */
    private static function invokePrivate($method, ...$args)
    {
        $m = new ReflectionMethod('Zandy_Template', $method);
        if (PHP_VERSION_ID < 80100) {
            // PHP 8.1 起反射默认可访问私有成员，setAccessible 已弃用（8.5 噪音）
            $m->setAccessible(true);
        }
        return $m->invoke(null, ...$args);
    }

    /** 提取 token 流里指定类型的简表（type/name/kind/text）便于断言 */
    private static function tokenSummary($tokens)
    {
        $out = array();
        foreach ($tokens as $t) {
            if ($t['type'] === 'static') {
                $out[] = array('static', $t['text']);
            } elseif ($t['type'] === 'directive') {
                $out[] = array('directive', $t['name']);
            } else {
                $out[] = array('output', $t['kind'], isset($t['raw']) ? $t['raw'] : '');
            }
        }
        return $out;
    }

    public function run()
    {
        $this->testLexTokenClassification();
        $this->testCommentMergesStatic();
        $this->testPhpBlockRawCapture();
        $this->testPipeOutputVerbatim();
        $this->testConstAndLang();
        $this->testMultilineTagLineNumbers();
        $this->runShadowComparison();

        echo "\n===== 影子编译测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    private function testLexTokenClassification()
    {
        $t = 'AB<!--{if $a}-->C{$v}D{time}E<!--{* cmt *}-->F{echo strtoupper($x)}G<!--{/if}-->';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $sum = self::tokenSummary($tokens);
        $expect = array(
            array('static', 'AB'),
            array('directive', 'if'),
            array('static', 'C'),
            array('output', 'var', '{$v}'),
            array('static', 'D'),
            array('output', 'time', '{time}'),
            // 注释透明：E 与 F 合并为单一静态段
            array('static', 'EF'),
            array('output', 'echo', '{echo strtoupper($x)}'),
            array('static', 'G'),
            array('directive', '/if'),
        );
        $this->assert($sum === $expect, '三态词法分类：static/directive/output(var/time/echo) 全序列');
    }

    private function testCommentMergesStatic()
    {
        // 注释透明合并（复刻阶段 3 先剥离语义）：相邻静态不被注释劈开
        $t = 'A<!--{* x *}-->B';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $sum = self::tokenSummary($tokens);
        $this->assert($sum === array(array('static', 'AB')), '注释透明合并相邻静态段');
    }

    private function testPhpBlockRawCapture()
    {
        // php 块体原始捕获：内部的 if/输出语法不得被 token 化；
        // 块栈配对需要成对 token（php 开 + /php 闭），原始体挂在开 token 上
        $t = '<!--{php}--> if($x){echo 1;} <!--{/php}-->';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $ok = count($tokens) === 2
            && $tokens[0]['type'] === 'directive'
            && $tokens[0]['name'] === 'php'
            && $tokens[0]['body'] === ' if($x){echo 1;} '
            && $tokens[1]['type'] === 'directive'
            && $tokens[1]['name'] === '/php';
        $this->assert($ok, 'php 块体原始捕获（内部语法不 token 化，成对 token 供块栈配对）');
    }

    private function testPipeOutputVerbatim()
    {
        // 过滤器管道形态：单独分类（本轮原样静态保留，编译器复刻阶段 13 halt）
        $t = '{$a|escape}';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $ok = count($tokens) === 1 && $tokens[0]['type'] === 'output' && $tokens[0]['kind'] === 'pipe';
        $this->assert($ok, '{$a|filter} 分类为 pipe（本轮原样保留）');
    }

    private function testConstAndLang()
    {
        $t = '{SITE_NAME}{LANG hello_world}';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $sum = self::tokenSummary($tokens);
        $expect = array(
            array('output', 'const', '{SITE_NAME}'),
            array('output', 'lang', '{LANG hello_world}'),
        );
        $this->assert($sum === $expect, '{CONSTANT} 与 {LANG key} 分类');
    }

    private function testMultilineTagLineNumbers()
    {
        // 多行指令标签体内的换行必须计入后续 token 行号（终审修复语义在词法流上保持）
        $t = '<!--{if $a' . "\n" . '&& $b}-->' . "\n" . 'X<!--{/loop}-->';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $last = $tokens[count($tokens) - 1];
        $ok = $last['type'] === 'directive' && $last['name'] === '/loop' && $last['line'] === 3;
        $this->assert($ok, '多行标签体内换行计入行号（孤儿 /loop 在第 3 行）');
    }

    // ==================== 影子比对（compileViaTokens vs 旧流水线）====================

    /**
     * 影子渲染：旧流水线（parse）与 token 编译器（compileViaTokens）各渲染一次，
     * 断言输出逐字节一致 + 双方产物 php -l 通过（$expectLint=false 的故意损坏
     * fixture 改为断言"双方 lint 结论一致"——裁决⑥错误分类一致）
     */
    private function shadowCase($label, $template, $vars = array(), $autoEscape = null, $expectLint = true)
    {
        $tplDir = realpath(__DIR__ . '/templates') . '/';
        $cacheDir = sys_get_temp_dir() . '/zte_shadow_' . uniqid() . '/';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0777, true);
        }
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tplDir),
            'tplCacheBaseDir' => $cacheDir,
            'tplDir' => $tplDir,
        );
        if ($autoEscape !== null) {
            $GLOBALS['siteConf']['auto_escape'] = $autoEscape;
        } else {
            unset($GLOBALS['siteConf']['auto_escape']);
        }
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        $oldCode = Zandy_Template::parse($template, $tplDir, $cacheDir);
        $newCode = self::invokePrivate('compileViaTokens', $template, $tplDir, $cacheDir);

        $oldOut = self::renderProduct($oldCode);
        $newOut = self::renderProduct($newCode);
        $same = $oldOut === $newOut;
        $lintOld = self::lintProduct($oldCode);
        $lintNew = self::lintProduct($newCode);
        $lintOk = $expectLint ? ($lintOld && $lintNew) : ($lintOld === $lintNew);
        $ok = $same && $lintOk;
        if (!$ok) {
            echo "  [调试] {$label}\n    旧输出: " . var_export($oldOut, true) . "\n    新输出: " . var_export($newOut, true) . "\n    lint旧: " . var_export($lintOld, true) . " lint新: " . var_export($lintNew, true) . "\n";
        }
        $this->assert($ok, $label . '（影子逐字节 + 双产物 php -l）');
        foreach ($vars as $k => $v) {
            unset($GLOBALS[$k]);
        }
    }

    /** 渲染编译产物（与交叉矩阵同款：无开标签，直接 eval 进 PHP 模式） */
    private static function renderProduct($code)
    {
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval($code);
            $out = ob_get_clean();
        } catch (ParseError $e) {
            ob_end_clean();
            return 'ParseError: ' . $e->getMessage();
        }
        return $out;
    }

    /** 产物 php -l（补 <?php 开标签后 lint） */
    private static function lintProduct($code)
    {
        $f = sys_get_temp_dir() . '/zte_shadow_lint_' . uniqid() . '.php';
        file_put_contents($f, '<?php ' . $code);
        $output = array();
        $rc = 0;
        exec('php -l ' . escapeshellarg($f) . ' 2>&1', $output, $rc);
        @unlink($f);
        return $rc === 0;
    }

    private function shadowCorpusA()
    {
        // corpus A：静态 / if 家族 / 变量输出 / 时间常量 echo / set / php / 注释 / 未知指令 / CSS 花括号
        $this->shadowCase('纯静态文本', 'Hello <b>World</b> 123');
        $this->shadowCase('if 真分支', '<!--{if $flag}-->YES<!--{/if}-->', array('flag' => true));
        $this->shadowCase('if 假分支', '<!--{if $flag}-->YES<!--{/if}-->', array('flag' => false));
        $this->shadowCase('if/elseif/else 链', '<!--{if $n > 10}-->BIG<!--{elseif $n > 5}-->MID<!--{else}-->SMALL<!--{/if}-->', array('n' => 7));
        $this->shadowCase('变量输出 off 态', 'V={$v};', array('v' => 'plain'));
        $this->shadowCase('变量表达式 off 态', 'R={$a+1};', array('a' => 41));
        $this->shadowCase('变量下标', 'K={$arr["key"]};', array('arr' => array('key' => 'kv')));
        $this->shadowCase('变量输出 on 态转义', 'H={$html};', array('html' => '<b>&"\'</b>'), true);
        $this->shadowCase('on 态表达式', 'E={$s . "!"};', array('s' => 'x'), true);
        $this->shadowCase('互污染守卫形态原样', 'G={$a=b};', array('a' => 1), null, false);
        $this->shadowCase('互污染守卫 $_zte 形态', 'Z={$_zte_x};');
        $this->shadowCase('date 输出', 'Y={date "Y"};');
        $this->shadowCase('常量输出', 'C={ZTE_SHADOW_CONST};');
        $this->shadowCase('echo 表达式', 'E={echo strtoupper($w)};', array('w' => 'up'));
        $this->shadowCase('set 赋值后输出', '<!--{set $sv = "SETV"}-->[{$sv}]');
        $this->shadowCase('php 块', '<!--{php}-->$ppv = 9<!--{/php}-->p={$ppv}');
        $this->shadowCase('注释剥离与相邻静态合并', 'A<!--{* 注释 <!--{if $x}--> *}-->B');
        $this->shadowCase('未知指令原样保留', 'X<!--{custom-thing a=1}-->Y');
        $this->shadowCase('CSS 花括号不误吞', '<style>.a{color:red}</style>{GRID}');
        $this->shadowCase('多行指令标签', '<!--{if $a' . "\n" . '&& $b}-->ML<!--{/if}-->', array('a' => true, 'b' => true));
        $this->shadowCase('LANG 存在键', '{LANG hi}', array('_LANG' => array('hi' => '你好')));
        $this->shadowCase('LANG 缺失键默认输出键名', '{LANG no_such_key}');
    }

    public function runShadowComparison()
    {
        if (!defined('ZTE_SHADOW_CONST')) {
            define('ZTE_SHADOW_CONST', 'CV77');
        }
        $this->shadowCorpusA();
    }
}

$test = new ShadowCompileTest();
$ok = $test->run();
exit($ok ? 0 : 1);
