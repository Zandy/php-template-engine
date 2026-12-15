<?php
/**
 * is 测试泛化回归测试（v1.17.0——表达式任意位置 + 括号包裹 + 交错链式）
 *
 * 缺陷史：is 测试转换层原有三道锚定通道（链式/双测试/单式）只覆盖
 * "测试打头"形态——比较在前（$o > 1 and $v is empty）、括号包裹
 * (($v is empty))、交错链式（显式/省略混合，台账#6）三类 halt
 * 「条件表达式不合法」（fail-noisy 但语法缺失）。
 *
 * 修复（v1.17.0）：convertIsTests 增加第 6.0.4 通用兜底通道——逐字符
 * 扫描 if/elseif 标签体，字符串字面量整段跳过（"it is empty" 不误转），
 * quote 外替换显式主语测试与省略主语续接（主语继承最近显式测试）。
 *
 * 本文件：① 三类目标形态语义正确（真值断言，非仅编译通过）
 *         ② 字符串字面量安全（含 "it is empty" 的比较不受影响）
 *         ③ 既有锚定形态回归锚（单/双/链式/省略）
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class IsTestGeneralizationTest extends TestKit
{
    /**
     * 渲染探针：返回 'T'/'F'/'HALT:...'——真值断言的载体
     */
    private static function render($tpl, $data)
    {
        $code = 'chdir(' . var_export(dirname(__DIR__), true) . '); require "Template.php";'
            . '$root = ' . var_export(sys_get_temp_dir() . '/zpte_isg_' . uniqid() . '/', true) . ';'
            . 'mkdir($root."tpl",0777,true); mkdir($root."cache",0777,true);'
            . '$GLOBALS["siteConf"] = array("tplDir" => $root."tpl/", "tplBaseDir" => $root, "tplCacheBaseDir" => $root."cache/");'
            . 'file_put_contents($root."tpl/c.htm", ' . var_export($tpl, true) . ');'
            . 'try { $html = Zpte::outString("c.htm", $root."tpl/", $root."cache/", true, ' . var_export($data, true) . ', null); echo "[" . trim($html) . "]"; }'
            . 'catch (Throwable $e) { echo "HALT[" . mb_substr($e->getMessage(), 0, 40) . "]"; }';
        // Windows 适配（CI run 2316/2318：Windows runner 16 用例渲染 NULL）：
        // cmd 的 escapeshellarg/引号规则与 POSIX 差异导致子进程命令失败
        // （shell_exec 返回 NULL）——Windows 改进程内渲染（8.x Throwable
        // 可捕获，子进程隔离的 5.6 fatal 风险不适用）；其余平台维持子进程
        if (PHP_OS_FAMILY === 'Windows') {
            $root = sys_get_temp_dir() . '/zpte_isg_' . uniqid() . '/';
            mkdir($root . 'tpl', 0777, true);
            mkdir($root . 'cache', 0777, true);
            $GLOBALS['siteConf'] = array('tplDir' => $root . 'tpl/', 'tplBaseDir' => $root, 'tplCacheBaseDir' => $root . 'cache/');
            file_put_contents($root . 'tpl/c.htm', $tpl);
            try {
                $html = Zpte::outString('c.htm', $root . 'tpl/', $root . 'cache/', true, $data, null);
                return '[' . trim($html) . ']';
            } catch (Throwable $e) {
                return 'HALT[' . mb_substr($e->getMessage(), 0, 40) . ']';
            }
        }
        $tmpScript = tempnam(sys_get_temp_dir(), 'zpte_isg_run_');
        file_put_contents($tmpScript, "<?php\n" . $code);
        $out = TestKit::runScriptFile($tmpScript);
        @unlink($tmpScript);
        return $out;
    }

    public function run()
    {
        $n = 0;

        // ── 目标形态 1：比较在前（修复前 halt）──
        $tpl = '<!--{if $o > 1 and $v is empty}-->T<!--{else}-->F<!--{/if}-->';
        $this->assertEquals('[T]', $this->render($tpl, array('o' => 2, 'v' => '')), '比较在前：真值分支');
        $this->assertEquals('[F]', $this->render($tpl, array('o' => 1, 'v' => '')), '比较在前：比较不满足');
        $this->assertEquals('[F]', $this->render($tpl, array('o' => 2, 'v' => 'x')), '比较在前：is 测试不满足');
        $n += 3;

        // ── 目标形态 2：括号包裹 ──
        $tpl = '<!--{if ($v is empty)}-->T<!--{else}-->F<!--{/if}-->';
        $this->assertEquals('[T]', $this->render($tpl, array('v' => '')), '括号包裹：真值分支');
        $this->assertEquals('[F]', $this->render($tpl, array('v' => 'x')), '括号包裹：假值分支');
        $n += 2;

        // ── 目标形态 3：交错链式（台账#6——显式/省略混合）──
        $tpl = '<!--{if $a is array and is not empty and $b is not null}-->T<!--{else}-->F<!--{/if}-->';
        $this->assertEquals('[T]', $this->render($tpl, array('a' => array(1), 'b' => 'x')), '交错链式：全满足');
        $this->assertEquals('[F]', $this->render($tpl, array('a' => array(), 'b' => 'x')), '交错链式：is not empty 不满足');
        $this->assertEquals('[F]', $this->render($tpl, array('a' => array(1), 'b' => null)), '交错链式：is not null 不满足');
        $n += 3;

        // ── 字符串字面量安全（泛化通道必须跳过 quote 内内容）──
        $tpl = '<!--{if $msg == "it is empty today"}-->T<!--{else}-->F<!--{/if}-->';
        $this->assertEquals('[T]', $this->render($tpl, array('msg' => 'it is empty today')), '字面量含 is empty：比较成立');
        $this->assertEquals('[F]', $this->render($tpl, array('msg' => 'x')), '字面量含 is empty：比较不成立');
        $n += 2;

        // ── or 形态：is 在前比较在后（既有能力回归锚）──
        $tpl = '<!--{if $v is not null or $o > 1}-->T<!--{else}-->F<!--{/if}-->';
        $this->assertEquals('[T]', $this->render($tpl, array('v' => '', 'o' => 2)), 'or 混合：比较侧满足');
        $this->assertEquals('[T]', $this->render($tpl, array('v' => '', 'o' => 1)), 'or 混合：is not null 满足（空串非 null）');
        $this->assertEquals('[F]', $this->render($tpl, array('v' => null, 'o' => 1)), 'or 混合：双不满足');
        $n += 3;

        // ── 既有锚定形态回归锚（泛化通道不得破坏）──
        $this->assertEquals('[T]', $this->render('<!--{if $v is empty}-->T<!--{else}-->F<!--{/if}-->', array('v' => '')), '锚点回归：单测试');
        $this->assertEquals('[T]', $this->render('<!--{if $a is array and $b is string}-->T<!--{else}-->F<!--{/if}-->', array('a' => array(1), 'b' => 's')), '锚点回归：双显式测试');
        $this->assertEquals('[T]', $this->render('<!--{if $a is not empty and is not null}-->T<!--{else}-->F<!--{/if}-->', array('a' => array(1))), '锚点回归：链式省略主语');
        $n += 3;

        $this->summary('IsTestGeneralizationTest（is 测试泛化 ' . $n . ' 例）');
    }
}

$test = new IsTestGeneralizationTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
