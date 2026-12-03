<?php
/**
 * 展示上下文守护测试（markdown 代码栅栏，台账 #5 销案批）
 *
 * 锁定两组契约：
 * 1. 栅栏（``` / ~~~）内指令不解析——文档类模板的示例文本逐字输出，
 *    不被执行、不产生结构诊断、不触发继承/越位机制
 * 2. 自定义验证器收到受保护区间第二参（源文本不变——strlen 契约保持），
 *    单参验证器不受影响（PHP 忽略多余实参）
 *
 * 非栅栏形态（literal 包裹、模板注释）的保护为既有机制回归锁。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class DisplayContextTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $root = self::makeRoot('zte_dc_');
        $this->tplDir = $root . 'tpl/';
        $this->cacheDir = $root . 'cache/';
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir) . '/',
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
        error_reporting($oldErrorReporting ?? E_ALL);
    }

    /** 渲染模板源（parse+eval，返回输出） */
    private function render($template, $vars = array())
    {
        $code = Zandy_Template::parse($template, $this->tplDir, $this->cacheDir);
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval($code);
            return ob_get_clean();
        } catch (ParseError $e) {
            ob_end_clean();
            return 'ParseError: ' . $e->getMessage();
        }
    }

    /** 栅栏内平衡 if：逐字输出（不执行）——展示上下文核心契约 */
    public function testFencedBalancedIfVerbatim()
    {
        $tpl = "X\n```\n<!--{if \$flag}-->YES<!--{/if}-->\n```\nY";
        $out = $this->render($tpl, array('flag' => true));
        $this->assertTrue(strpos($out, '<!--{if $flag}-->') !== false,
            "栅栏内平衡指令逐字保留（实际输出: " . var_export($out, true) . "）");
        $this->assertTrue(strpos($out, '```') !== false, '栅栏标记本身逐字保留');
        // 栅栏外指令照常执行（不误伤栅栏外语法）
        $out2 = $this->render("A<!--{if \$flag}-->YES<!--{/if}-->B", array('flag' => true));
        $this->assertTrue($out2 === 'AYESB', "栅栏外指令照常执行（实际 {$out2}）");
    }

    /** 栅栏内非平衡 if：编译成功逐字输出（修复前 ZTE101 halt） */
    public function testFencedUnbalancedIfCompiles()
    {
        $tpl = "```html\n<!--{if \$x}--> 展示未闭合示例\n```\n";
        $out = self::runPhp(
            "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir) . '/', true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true) . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "\$code = Zandy_Template::parse(" . var_export($tpl, true) . ", \$GLOBALS['siteConf']['tplDir'], \$GLOBALS['siteConf']['tplCacheBaseDir']);"
            . "echo 'PARSE_OK';"
        );
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false, "栅栏内非平衡指令编译成功不 halt（实际: " . substr($out, 0, 80) . "）");
    }

    /** 栅栏打头的 extends 示例：不误判继承/越位（修复前 C2 越位 halt） */
    public function testFencedExtendsExampleNotUsurped()
    {
        $tpl = "```\n<!--{extends other.htm}--> 文档示例\n```\n<!--{block title}-->C<!--{/block}-->";
        $out = self::runPhp(
            "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir) . '/', true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true) . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "\$code = Zandy_Template::parse(" . var_export($tpl, true) . ", \$GLOBALS['siteConf']['tplDir'], \$GLOBALS['siteConf']['tplCacheBaseDir']);"
            . "echo 'PARSE_OK';"
        );
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false,
            "栅栏内 extends 示例不触发继承/越位 halt（实际: " . substr($out, 0, 100) . "）");
    }

    /** 未闭合栅栏：到 EOF 逐字（markdown 语义） */
    public function testUnclosedFenceToEof()
    {
        $tpl = "A\n```\n<!--{if \$x}--> 未闭合栅栏后的示例全保留";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, '<!--{if $x}-->') !== false, "未闭合栅栏到 EOF 逐字保留（实际: " . var_export($out, true) . "）");
    }

    /** 栅栏在模板注释内：注释整体剥离（既有机制回归锁） */
    public function testFenceInsideCommentExcised()
    {
        $tpl = "A<!--{* ```\n<!--{if \$x}--> 注释内示例\n``` *}-->B";
        $out = $this->render($tpl);
        $this->assertTrue($out === 'AB', "模板注释整体剥离含栅栏（实际 " . var_export($out, true) . "）");
    }

    /** 栅栏在 literal 内：literal 优先不双包裹，逐字输出（回归锁） */
    public function testFenceInsideLiteral()
    {
        $tpl = "<!--{literal}-->```\n<!--{if \$x}-->A<!--{/if}-->\n```<!--{/literal}-->";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, '<!--{if $x}-->') !== false, "literal 内栅栏逐字（实际 " . var_export($out, true) . "）");
    }

    /** validateDetailed 对栅栏内非平衡指令零诊断 */
    public function testValidateDetailedZeroDiagnosticsOnFence()
    {
        $tpl = "X\n```\n<!--{if \$x}--> 展示未闭合示例\n```\nY";
        $messages = Zandy_Template::validateDetailed($tpl);
        $this->assertTrue(count($messages) === 0, "栅栏内示例零诊断（实际 " . count($messages) . " 条: "
            . substr(print_r($messages, true), 0, 120) . "）");
    }

    /** 自定义验证器第二参：受保护区间传入；单参验证器不受影响 */
    public function testValidatorReceivesProtectedRanges()
    {
        $tpl = "X\n```\n<!--{if \$x}--> 示例\n```\nY";
        $captured = null;
        Zandy_Template::registerValidator(function ($s) use (&$captured) {
            $captured = func_get_args();
        });
        Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        $this->assertTrue(is_array($captured) && count($captured) >= 1, '验证器收到源文本');
        $this->assertTrue(count($captured) >= 2 && is_array($captured[1]),
            '验证器收到受保护区间第二参（实际参数数: ' . (is_array($captured) ? count($captured) : 0) . '）');
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template 展示上下文（markdown 栅栏）守护测试\n";
        echo "========================================\n\n";

        $this->testFencedBalancedIfVerbatim();
        $this->testFencedUnbalancedIfCompiles();
        $this->testFencedExtendsExampleNotUsurped();
        $this->testUnclosedFenceToEof();
        $this->testFenceInsideCommentExcised();
        $this->testFenceInsideLiteral();
        $this->testValidateDetailedZeroDiagnosticsOnFence();
        $this->testValidatorReceivesProtectedRanges();

        $ok = $this->summary('展示上下文（markdown 栅栏）');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new DisplayContextTest();
    $result = $test->runAll();
    error_reporting(E_ALL);
    exit($result ? 0 : 1);
}
