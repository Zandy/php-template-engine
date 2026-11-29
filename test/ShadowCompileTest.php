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
}

$test = new ShadowCompileTest();
$ok = $test->run();
exit($ok ? 0 : 1);
