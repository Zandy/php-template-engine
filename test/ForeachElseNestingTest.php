<?php
/**
 * foreach-else 深嵌套归属 + 静态分支空态语义守护测试（台账 #4 销案批）
 *
 * 锁定两组契约：
 * 1. 深嵌套归属——foreach-else 各归各层（v1.17 融合后双栈机制的正确性
 *    实证固化：2/3/4 层 × if 干扰 × 跨家族）
 * 2. 静态分支（引用遍历 as &$v）空态语义与主路径统一——空 Traversable
 *    也走 foreach-else（修复前平面 }}else{ 挂守卫 if，零迭代不触发 else），
 *    且引用写回契约不破（物化会破——修复用原始表达式）
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

// 抑制预期的 PHP Warning（未定义变量是测试的一部分）
$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

/** 空 Traversable（零元素迭代器） */
class ZteEmptyTrav implements IteratorAggregate
{
    #[\ReturnTypeWillChange]
    public function getIterator()
    {
        return new ArrayIterator(array());
    }
}

class ForeachElseNestingTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $root = self::makeRoot('zpte_fe_');
        $this->tplDir = $root . 'tpl/';
        $this->cacheDir = $root . 'cache/';
    }

    public function __destruct()
    {
        self::cleanupRoots();
        error_reporting(E_ALL); // 套件级恢复（5.6 兼容——不用 ?? 语法）
    }

    /** 渲染模板源（parse+eval，返回输出；失败返回 halt 信息前缀标记） */
    private function render($template, $vars = array(), &$globalArrChanged = null)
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
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
            $out = ob_get_clean();
        } catch (ParseError $e) {
            ob_end_clean();
            $ok = false;
            $out = 'ParseError: ' . $e->getMessage();
        }
        return array($ok, $out);
    }

    /** 深嵌套归属：内层空走内层 else、外层空走外层 else */
    public function testDeepNestingOwnership()
    {
        // 2 层：外非空+内空 → 内层 else
        $tpl2 = '<!--{foreach $A as $a}-->A1<!--{foreach $B as $b}-->B1<!--{foreach-else}-->B0<!--{/foreach}-->A2<!--{foreach-else}-->A0<!--{/foreach}-->';
        list($ok, $out) = $this->render($tpl2, array('A' => array('x'), 'B' => array()));
        $this->assertTrue($ok && $out === 'A1B0A2', "2 层：外非空内空走内层 else（期望 A1B0A2，实际 {$out}）");

        // 2 层：外空 → 外层 else（内层不执行）
        list($ok2, $out2) = $this->render($tpl2, array('A' => array(), 'B' => array('y')));
        $this->assertTrue($ok2 && $out2 === 'A0', "2 层：外空走外层 else（期望 A0，实际 {$out2}）");

        // 3 层：仅最内空
        $tpl3 = '<!--{foreach $A as $a}-->A<!--{foreach $B as $b}-->B<!--{foreach $C as $c}-->C<!--{foreach-else}-->c0<!--{/foreach}--><!--{foreach-else}-->b0<!--{/foreach}--><!--{foreach-else}-->a0<!--{/foreach}-->';
        list($ok3, $out3) = $this->render($tpl3, array('A' => array(1), 'B' => array(2), 'C' => array()));
        $this->assertTrue($ok3 && $out3 === 'ABc0', "3 层：仅最内空（期望 ABc0，实际 {$out3}）");

        // 4 层：第二层空 → 第二层 else，三四层不执行
        $tpl4 = '<!--{foreach $A as $a}-->A<!--{foreach $B as $b}-->B<!--{foreach $C as $c}-->C<!--{foreach $D as $d}-->D<!--{foreach-else}-->d0<!--{/foreach}--><!--{foreach-else}-->c0<!--{/foreach}--><!--{foreach-else}-->b0<!--{/foreach}--><!--{foreach-else}-->a0<!--{/foreach}-->';
        list($ok4, $out4) = $this->render($tpl4, array('A' => array(1), 'B' => array(), 'C' => array(3), 'D' => array(4)));
        $this->assertTrue($ok4 && $out4 === 'Ab0', "4 层：第二层空（期望 Ab0，实际 {$out4}）");
    }

    /** if 干扰：if 为 foreach 的前序兄弟，不干扰后续 foreach-else 归属 */
    public function testIfInterference()
    {
        $tpl = '<!--{foreach $A as $a}--><!--{if true}-->T<!--{/if}--><!--{foreach $B as $b}-->B<!--{foreach-else}-->B0<!--{/foreach}--><!--{foreach-else}-->A0<!--{/foreach}-->';
        list($ok, $out) = $this->render($tpl, array('A' => array('x'), 'B' => array()));
        $this->assertTrue($ok && $out === 'TB0', "if 干扰：else 归内层 foreach（期望 TB0，实际 {$out}）");
        list($ok2, $out2) = $this->render($tpl, array('A' => array(), 'B' => array()));
        $this->assertTrue($ok2 && $out2 === 'A0', "if 干扰：外空走外层 else（期望 A0，实际 {$out2}）");
    }

    /** 跨家族：loop-else 体嵌 foreach-else——各归各家族 */
    public function testCrossFamily()
    {
        $tpl = '<!--{loop $L AS $k => $v}-->L1<!--{foreach $B as $b}-->FB<!--{foreach-else}-->FB0<!--{/foreach}--><!--{loop-else}-->L0<!--{/loop}-->';
        list($ok, $out) = $this->render($tpl, array('L' => array('k' => 'v'), 'B' => array()));
        $this->assertTrue($ok && $out === 'L1FB0', "跨家族：foreach-else 归 foreach（期望 L1FB0，实际 {$out}）");
        list($ok2, $out2) = $this->render($tpl, array('L' => array(), 'B' => array()));
        $this->assertTrue($ok2 && $out2 === 'L0', "跨家族：loop 空走 loop-else（期望 L0，实际 {$out2}）");
    }

    /** 引用遍历空态（RED 核心）：空 Traversable 也走 foreach-else */
    public function testRefFormEmptyTraversable()
    {
        $tpl = '<!--{foreach $t as &$v}-->R<!--{foreach-else}-->E<!--{/foreach}-->';
        list($ok, $out) = $this->render($tpl, array('t' => new ZteEmptyTrav()));
        $this->assertTrue($ok && $out === 'E', "引用遍历：空 Traversable 走 else（期望 E，实际 {$out}）");
        list($ok2, $out2) = $this->render($tpl, array('t' => array()));
        $this->assertTrue($ok2 && $out2 === 'E', "引用遍历：空数组走 else（期望 E，实际 {$out2}）");
        list($ok3, $out3) = $this->render($tpl, array('t' => array('p')));
        $this->assertTrue($ok3 && $out3 === 'R', "引用遍历：非空走循环体（期望 R，实际 {$out3}）");
    }

    /** 引用写回契约（回归守护）：循环体内改 $v 必须写回调用方数组 */
    public function testRefFormWriteback()
    {
        $tpl = '<!--{foreach $arr as &$v}--><!--{php}-->$v = $v . "!";<!--{/php}--><!--{/foreach}-->';
        $out = self::runPhp(
            "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir) . '/', true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true) . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "\$GLOBALS['arr'] = array('a', 'b');"
            . "\$code = Zandy_Template::parse(" . var_export($tpl, true) . ", \$GLOBALS['siteConf']['tplDir'], \$GLOBALS['siteConf']['tplCacheBaseDir']);"
            . "eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . \$code : \$code);"
            . "echo \$GLOBALS['arr'][0], ',', \$GLOBALS['arr'][1];"
        );
        $this->assertTrue(strpos($out, 'a!,b!') !== false, "引用写回契约：循环体内修改 \$v 写回调用方数组（实际 {$out}）");
    }

    /** 键引用形态（as $k => &$v）空态与写回（评审 Minor#3 升格修复） */
    public function testKeyedRefForm()
    {
        $tpl = '<!--{foreach $t as $k => &$v}-->R<!--{foreach-else}-->E<!--{/foreach}-->';
        list($ok, $out) = $this->render($tpl, array('t' => new ZteEmptyTrav()));
        $this->assertTrue($ok && $out === 'E', "键引用遍历：空 Traversable 走 else（期望 E，实际 {$out}）");
        $out2 = self::runPhp(
            "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir) . '/', true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true) . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "\$GLOBALS['arr'] = array('a', 'b');"
            . "\$code = Zandy_Template::parse(" . var_export('<!--{foreach $arr as $k => &$v}--><!--{php}-->$v = $v . "!";<!--{/php}--><!--{/foreach}-->', true) . ", \$GLOBALS['siteConf']['tplDir'], \$GLOBALS['siteConf']['tplCacheBaseDir']);"
            . "eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . \$code : \$code);"
            . "echo \$GLOBALS['arr'][0], ',', \$GLOBALS['arr'][1];"
        );
        $this->assertTrue(strpos($out2, 'a!,b!') !== false, "键引用写回契约（实际 {$out2}）");
    }

    /** continue/break 在循环空态分支（else）内的诊断（fuzz 2026-12 发现；子进程测 halt） */
    public function testContinueBreakInElseBranch()
    {
        $runTpl = function ($tpl) {
            $f = $this->tplDir . 'cb_' . uniqid() . '.htm';
            file_put_contents($f, $tpl);
            $script = sys_get_temp_dir() . '/zpte_cb_' . uniqid() . '.php';
            $baseDir = dirname(rtrim($this->tplDir, '/'));
            $code = '<?php require ' . var_export(__DIR__ . '/../Template.php', true) . ';'
                . 'Zandy_Template::setSiteConf(array("tplDir" => ' . var_export($this->tplDir, true)
                . ', "tplBaseDir" => ' . var_export($baseDir, true)
                . ', "tplCacheBaseDir" => ' . var_export($this->cacheDir, true) . '));'
                . 'Zandy_Template::outString(' . var_export(basename($f), true) . ', "", "", true, array("l" => array(1), "o" => array(1), "i" => array(1)));'
                . 'echo "RENDER_OK";';
            file_put_contents($script, $code);
            $out = array();
            $rc = 0;
            exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $out, $rc);
            @unlink($script);
            @unlink($f);
            return array($rc, implode("\n", $out));
        };

        // 缺陷：空态分支内精确形态 continue/break → **新诊断** halt。
        // 断言消息唯一片段「空态分支」（修复前走产物 lint 兜底 halt 不含此片段），
        // 并断言**不是**产物 lint 的 Fatal 原文——确保测试能区分修复前后
        list($rc1, $o1) = $runTpl('<!--{foreach $l as $v}-->x<!--{foreach-else}--><!--{continue}--><!--{/foreach}-->');
        $this->assertTrue($rc1 !== 0 && strpos($o1, '空态分支') !== false && stripos($o1, "not in the 'loop'") === false,
            'else 分支内 continue 应走新诊断（空态分支），而非产物 lint 兜底');
        list($rc2, $o2) = $runTpl('<!--{foreach $l as $v}-->x<!--{foreach-else}--><!--{break}--><!--{/foreach}-->');
        $this->assertTrue($rc2 !== 0 && strpos($o2, '空态分支') !== false && stripos($o2, "not in the 'loop'") === false,
            'else 分支内 break 应走新诊断（空态分支）');
        // 三家族（loop-else / for-else）空态分支同样诊断
        list($rcL, $oL) = $runTpl('<!--{loop $l as $v}-->x<!--{loop-else}--><!--{continue}--><!--{/loop}-->');
        $this->assertTrue($rcL !== 0 && strpos($oL, '空态分支') !== false, 'loop-else 分支内 continue 应诊断');
        list($rcF, $oF) = $runTpl('<!--{for $i = 0; $i < 1; $i++}-->x<!--{for-else}--><!--{break}--><!--{/for}-->');
        $this->assertTrue($rcF !== 0 && strpos($oF, '空态分支') !== false, 'for-else 分支内 break 应诊断');
        // 双层都进 else：仍无上下文 → halt
        list($rcN, $oN) = $runTpl('<!--{foreach $o as $oo}-->x<!--{foreach-else}--><!--{foreach $i as $ii}-->y<!--{foreach-else}--><!--{continue}--><!--{/foreach}--><!--{/foreach}--><!--{/foreach}-->');
        $this->assertTrue($rcN !== 0 && strpos($oN, '空态分支') !== false, '双层 else 内 continue 应诊断');

        // 合法：循环体内 / 内层 else + 外层循环 / switch 内 / continue 2（F-06 字面保留）
        list($rc3, $o3) = $runTpl('<!--{foreach $l as $v}--><!--{if $v == 1}--><!--{continue}--><!--{/if}-->X<!--{/foreach}-->');
        $this->assertTrue($rc3 === 0 && strpos($o3, 'RENDER_OK') !== false, '循环体内 continue 不误报');
        list($rc4, $o4) = $runTpl('<!--{foreach $o as $oo}--><!--{foreach $i as $ii}-->x<!--{foreach-else}--><!--{continue}--><!--{/foreach}--><!--{/foreach}-->');
        $this->assertTrue($rc4 === 0 && strpos($o4, 'RENDER_OK') !== false, '内层 else + 外层循环体 continue 不误报');
        list($rc5, $o5) = $runTpl('<!--{foreach $l as $v}--><!--{switch 1}--><!--{case 1}--><!--{break}--><!--{/switch}--><!--{/foreach}-->');
        $this->assertTrue($rc5 === 0 && strpos($o5, 'RENDER_OK') !== false, 'switch 内 break 不误报');
        list($rc6, $o6) = $runTpl('<!--{foreach $l as $v}--><!--{foreach-else}--><!--{continue 2}--><!--{/foreach}-->');
        $this->assertTrue($rc6 === 0 && strpos($o6, 'RENDER_OK') !== false, 'continue 2 字面保留不误报');
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template foreach-else 深嵌套与空态语义守护测试\n";
        echo "========================================\n\n";

        $this->testDeepNestingOwnership();
        $this->testIfInterference();
        $this->testCrossFamily();
        $this->testRefFormEmptyTraversable();
        $this->testRefFormWriteback();
        $this->testKeyedRefForm();
        $this->testContinueBreakInElseBranch();

        $ok = $this->summary('foreach-else 深嵌套与空态语义');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ForeachElseNestingTest();
    $result = $test->runAll();
    error_reporting(E_ALL);
    exit($result ? 0 : 1);
}
