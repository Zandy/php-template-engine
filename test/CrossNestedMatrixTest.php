<?php
/**
 * 交叉嵌套矩阵测试（评审批次 Phase 0）
 *
 * 背景：DeepSeek Flash 评审实测发现——现有测试"按格式分片"，恰好绕开了
 * 正则流水线架构的盲区：格式间交互（嵌套、else 体内容、表达式两态）。
 * 本文件用交叉矩阵用例覆盖这些盲区，先红后修：
 *   N1 嵌套 loop（格式1/3/4/6）外层指令吞并内层（/siU 修饰符贪婪捕获跨越边界）
 *   N2 loop-else 的 else 体含 if 被验证器误拦（验证器不认识 loop-else）
 *   N3 {$expr} 表达式在 auto_escape 两态下行为不一致（off 态依赖 heredoc 插值，
 *      而插值复杂语法不支持算术/函数调用——ParseError 或字面原样输出）
 *   N4 htmlspecialchars 缺 ENT_SUBSTITUTE（非法 UTF-8 吞成空串）
 *
 * 编写守则：所有模板片段一律单引号拼接，杜绝 PHP 双引号插值吃掉变量名 $ 前缀。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/builtin.php'; // escape 等过滤器在 filters 插件中

class CrossNestedMatrixTest
{
    private $tplDir;
    private $cacheDir;
    private $pass = 0;
    private $fail = 0;

    public function __construct()
    {
        $this->tplDir = realpath(__DIR__ . '/templates') . '/';
        $this->cacheDir = sys_get_temp_dir() . '/zte_matrix_cache_' . uniqid() . '/';
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0777, true);
        }
    }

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

    /** 编译模板并执行，返回 array(ok, output, code, err) */
    private function render($template, $vars = array())
    {
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        $code = Zandy_Template::parse($template, $this->tplDir, $this->cacheDir);
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        ob_start();
        $ok = true;
        $err = '';
        try {
            // 模板变量三模式的基础：编译产物引用全局变量，extract 使其在 eval 作用域可见
            extract($GLOBALS, EXTR_SKIP);
            // parse() 的产物无 <?php 开标签（与 outCache 编译产物不同），须直接 eval 进 PHP 模式
            eval($code);
            $GLOBALS['_matrix_out'] = ob_get_clean();
        } catch (ParseError $e) {
            ob_end_clean();
            $ok = false;
            $err = 'ParseError@line' . $e->getLine() . ': ' . substr($e->getMessage(), 0, 80);
            $GLOBALS['_matrix_out'] = $err;
        }
        foreach ($vars as $k => $v) {
            unset($GLOBALS[$k]);
        }
        $out = $GLOBALS['_matrix_out'];
        unset($GLOBALS['_matrix_out']);
        return array($ok, $out, $code, $err);
    }

    /** 6 种 loop 格式的开始标记（参数为含 $ 的变量名字符串） */
    private function loopOpen($format, $arrVar, $keyVar, $valVar = '')
    {
        // 一律单引号拼接：双引号里 PHP 会插值 {$var} 吃掉变量名的 $ 前缀（本文件的历史教训）
        if ($format === 1) {
            return '<!--{loop ' . $arrVar . ' AS ' . $keyVar . ' => ' . $valVar . '}-->';
        }
        if ($format === 2) {
            return '<!--{loop ' . $arrVar . ' AS ' . $valVar . '}-->';
        }
        if ($format === 3) {
            return '<!--{loop ' . $arrVar . ' AS ' . $keyVar . ' ' . $valVar . '}-->';
        }
        if ($format === 4) {
            return '<!--{loop ' . $arrVar . ' ' . $keyVar . ' => ' . $valVar . '}-->';
        }
        if ($format === 5) {
            return '<!--{loop ' . $arrVar . ' ' . $keyVar . ' ' . $valVar . '}-->';
        }
        return '<!--{loop ' . $arrVar . ' ' . $valVar . '}-->';
    }

    /**
     * N2：loop-else（专用标记）的 else 体含嵌套指令应正常渲染
     *
     * 历史教训：初版测试误用 <!--{else}-->（if 的语法），验证器拦截是正确行为；
     * loop 的 else 专用标记为 <!--{loop-else}-->（见 syntax.md 循环 else 语义）。
     * 已知限制：else 体内暂不支持嵌套 loop（正则平面对配的边界，Phase 2 结构
     * 扫描器根治）；if 等非括号引入型构造应正常工作（本用例锁定）。
     */
    public function testLoopElseWithNestedIf()
    {
        $tpl = '<!--{loop $empty AS $k => $v}-->X<!--{loop-else}--><!--{if true}-->Y<!--{/if}--><!--{/loop}-->';
        $vars = array('empty' => array());
        list($ok, $out, $code, $err) = $this->render($tpl, $vars);
        $this->assert($ok && strpos($out, 'Y') !== false,
            'loop-else（专用标记）的 else 体含 if 应正常渲染' . ($ok ? '（输出: ' . substr($out, 0, 60) . '）' : "（{$err}）"));

        // 对照：foreach-else 的 else 体含 if（既有能力，不得回归）
        $tpl2 = '<!--{foreach $empty2 as $k => $v}-->X<!--{foreach-else}--><!--{if true}-->Z<!--{/if}--><!--{/foreach}-->';
        $vars2 = array('empty2' => array());
        list($ok2, $out2, $code2, $err2) = $this->render($tpl2, $vars2);
        $this->assert($ok2 && strpos($out2, 'Z') !== false,
            'foreach-else 的 else 体含 if 应正常渲染（对照基线）' . ($ok2 ? '（输出: ' . substr($out2, 0, 60) . '）' : "（{$err2}）"));
    }

    public function runAll()
    {
        $this->testSingleLayerBaseline();
        $this->testNestedLoopMatrix();
        $this->testExprConsistency();
        $this->testEntSubstitute();
        // loop-else 放最后：其缺陷的 halt(die) 会中断进程，不得影响其他用例
        $this->testLoopElseWithNestedIf();
    }

    /** 单层基线：6 种格式全部正常渲染（修复不破坏既有能力） */
    public function testSingleLayerBaseline()
    {
        $arr = array('p' => 1, 'q' => 2);
        for ($f = 1; $f <= 6; $f++) {
            $keyVar = '$k' . $f;
            $valVar = '$v' . $f;
            $open = $this->loopOpen($f, '$arr', $keyVar, $valVar);
            $tpl = $open . 'X={' . $valVar . '}<!--{/loop}-->';
            list($ok, $out, $code, $err) = $this->render($tpl, array('arr' => $arr));
            $this->assert($ok && strpos($out, 'X=1') !== false && strpos($out, 'X=2') !== false,
                "单层格式{$f} 基线渲染" . ($ok ? '（输出: ' . substr($out, 0, 50) . '）' : "（{$err}）"));
        }
    }

    /** N1：嵌套 loop 矩阵（外层格式 × 内层格式，重点覆盖曾吞并的 1/3/4/6） */
    public function testNestedLoopMatrix()
    {
        $arrA = array('x' => 1, 'y' => 2);
        $arrB = array('p' => 10, 'q' => 20);
        $pairs = array(
            array(1, 1), array(1, 6), array(6, 6), array(6, 1),
            array(3, 3), array(4, 4), array(2, 2), array(5, 5),
            array(1, 2), array(2, 1), array(6, 5),
        );
        foreach ($pairs as $pair) {
            list($fo, $fi) = $pair;
            $ko = '$kA' . $fo;
            $vo = '$vA' . $fo;
            $ki = '$kB' . $fi;
            $vi = '$vB' . $fi;
            $outer = $this->loopOpen($fo, '$arrA', $ko, $vo);
            $inner = $this->loopOpen($fi, '$arrB', $ki, $vi);
            // 内层体输出 ($kB{n}=$vB{n})，渲染时 $vB{n}=10/20
            $tpl = $outer . '[B:' . $inner . '{' . $vi . '}<!--{/loop}-->]<!--{/loop}-->';
            $vars = array('arrA' => $arrA, 'arrB' => $arrB);
            list($ok, $out, $code, $err) = $this->render($tpl, $vars);
            // heredoc 插值输出值本身（不带花括号）：正确输出形如 [B:1020][B:1020]
            $good = $ok
                && strpos($out, 'B:10') !== false
                && strpos($out, '20]') !== false;
            $this->assert($good, "嵌套矩阵 外层格式{$fo}×内层格式{$fi}"
                . ($ok ? '（输出不含预期内容: ' . substr($out, 0, 60) . '）' : "（{$err}）"));
        }
    }

    /** N3：{$expr} 表达式在 auto_escape 两态下行为一致且正确 */
    public function testExprConsistency()
    {
        $cases = array(
            array('N={$a+1}', 'N=3'),        // 算术：off 态曾因 heredoc 插值 ParseError
            array('N={$a*2}', 'N=4'),        // 乘法（$a=2 → 2*2=4）
            array('N={echo strtoupper($s)}', 'N=AB'), // echo 表达式（off 态曾字面原样输出）
        );
        foreach ($cases as $case) {
            list($tpl, $want) = $case;
            foreach (array(false, true) as $esc) {
                $GLOBALS['siteConf']['auto_escape'] = $esc;
                $vars = array('a' => 2, 's' => 'ab');
                list($ok, $out, $code, $err) = $this->render($tpl, $vars);
                $this->assert($ok && strpos($out, $want) !== false,
                    "表达式 {$tpl} auto_escape=" . var_export($esc, true)
                    . " 应输出 {$want}" . ($ok ? '；实际: ' . substr($out, 0, 50) : "（{$err}）"));
            }
        }
        unset($GLOBALS['siteConf']['auto_escape']);
    }

    /** N4：escape 过滤器对非法 UTF-8 不得吞字符（ENT_SUBSTITUTE） */
    public function testEntSubstitute()
    {
        $GLOBALS['siteConf']['auto_escape'] = true;
        $bad = "a\xB1b";
        list($ok, $out, $code, $err) = $this->render('S={$bad|escape}', array('bad' => $bad));
        $this->assert($ok && strpos($out, 'a') !== false && strpos($out, 'b') !== false,
            'escape 非法 UTF-8 应保留可读字符（ENT_SUBSTITUTE）而非吞空；实际: ' . var_export(substr($out, 0, 40), true));
        unset($GLOBALS['siteConf']['auto_escape']);
    }

    public function __destruct()
    {
        foreach (glob($this->cacheDir . '*') as $f) {
            @unlink($f);
        }
        @rmdir($this->cacheDir);
        echo "\n通过: {$this->pass}\n失败: {$this->fail}\n";
        if ($this->fail > 0) {
            exit(1);
        }
    }
}

$test = new CrossNestedMatrixTest();
$test->runAll();
