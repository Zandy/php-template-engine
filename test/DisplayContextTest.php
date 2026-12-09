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
        $root = self::makeRoot('zpte_dc_');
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
        error_reporting(E_ALL); // 套件级恢复（5.6 兼容——不用 ?? 语法）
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
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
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

    /** validate() 断言（数组契约）+ CRLF + php 块/嵌套/父模板/内置插件锁定 */
    public function testValidateZeroDiagnosticsOnFence()
    {
        $tpl = "X\n```\n<!--{if \$x}--> 展示未闭合示例\n```\nY";
        $messages = Zandy_Template::validate($tpl);
        $this->assertTrue($messages === array(), "validate() 栅栏内示例零诊断（实际: " . substr(print_r($messages, true), 0, 120) . "）");
    }

    /** CRLF 行尾栅栏照常识别（Windows/autocrlf 来源文档模板） */
    public function testCrlfFenceRecognized()
    {
        $tpl = "X\r\n```\r\n<!--{if \$x}--> 展示未闭合示例\r\n```\r\nY";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, '<!--{if $x}-->') !== false,
            "CRLF 栅栏内示例逐字保留（实际: " . var_export($out, true) . "）");
    }

    /** php 代码块内的行首 ``` 是代码原文——不包裹不污染（BC 回归锁） */
    public function testPhpBlockFenceUntouched()
    {
        $tpl = "<!--{php}--> echo \"```\nCODE\"; <!--{/php}-->";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, 'literal') === false, "php 块内栅栏标记不被注入 literal 标签（实际: " . var_export($out, true) . "）");
        $this->assertTrue(strpos($out, '```') !== false && strpos($out, 'CODE') !== false,
            "php 块输出原样（实际: " . var_export($out, true) . "）");
    }

    /** 栅栏内含模板注释示例：注释作为字面文本保留（不被词法剥离） */
    public function testFenceContainingCommentExample()
    {
        $tpl = "A\n```\n<!--{* 注释示例 *}-->\n```\nB";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, '<!--{* 注释示例 *}-->') !== false,
            "栅栏内注释示例逐字保留（实际: " . var_export($out, true) . "）");
    }

    /** ```` 包 ``` 展示栅栏语法本身：长度≥开启才闭合（CommonMark 规则） */
    public function testNestedBacktickFence()
    {
        $tpl = "A\n````\n```\n<!--{if \$x}--> 示例\n```\n````\nB";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, '<!--{if $x}-->') !== false,
            "四反引号栅栏内三反引号示例逐字（实际: " . var_export($out, true) . "）");
        $this->assertTrue(strpos($out, '````') !== false, "外层栅栏标记保留");
    }

    /** 父模板内栅栏示例：继承合并后同样受保护（二道栅栏化） */
    public function testParentTemplateFenceProtected()
    {
        // 规范属性形态 block name="title"（引擎/文档要求形态），
        // 断言含继承覆盖输出——不仅 PARSE_OK
        file_put_contents($this->tplDir . 'dc_parent.htm', "P\n```\n<!--{if \$x}--> 父模板示例未闭合\n```\n<!--{block name=\"title\"}-->BASE<!--{/block}-->");
        file_put_contents($this->tplDir . 'dc_child.htm', "<!--{extends dc_parent.htm}--><!--{block name=\"title\"}-->C<!--{/block}-->");
        $out = self::runPhp(
            "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "require_once " . var_export(self::baseDir() . '/plugins/template-inheritance.php', true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir) . '/', true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true) . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "\$GLOBALS['x'] = 1;\n"
            . "\$tpl = Zandy_Template::outCache('dc_child.htm', \$GLOBALS['siteConf']['tplDir'], \$GLOBALS['siteConf']['tplCacheBaseDir'], true);"
            . "if (\$tpl === false) { echo 'COMPILE_FAIL'; exit; }"
            . "ob_start(); extract(\$GLOBALS, EXTR_SKIP); include \$tpl; echo 'RENDER:' . ob_get_clean();"
        );
        $this->assertTrue(strpos($out, 'COMPILE_FAIL') === false,
            "父模板栅栏示例不阻断子模板编译（实际: " . substr($out, 0, 100) . "）");
        $this->assertTrue(strpos($out, 'RENDER:') !== false && strpos($out, '父模板示例未闭合') !== false,
            "父模板栅栏示例逐字进入最终输出（实际: " . substr($out, 0, 120) . "）");
        $this->assertTrue(strpos($out, '<!--{if $x}-->') !== false, "栅栏内指令逐字保留");
        $this->assertTrue(strpos($out, 'C') !== false && strpos($out, 'BASE') === false,
            "子块覆盖生效（父默认 BASE 被替换，实际: " . substr($out, 0, 120) . "）");
    }

    /** 内置插件 validator（when/custom-loop）对栅栏内示例零误报 */
    public function testBuiltinValidatorsFencedExample()
    {
        $tpl = "X\n```\n<!--{when \$x}-->W<!--{else-when}-->E2<!--{end-when}-->\n```\nY";
        $out = self::runPhp(
            "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "require_once " . var_export(self::baseDir() . '/plugins/when-directive.php', true) . ";\n"
            . "require_once " . var_export(self::baseDir() . '/plugins/custom-loop.php', true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir) . '/', true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true) . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "\$code = Zandy_Template::parse(" . var_export($tpl, true) . ", \$GLOBALS['siteConf']['tplDir'], \$GLOBALS['siteConf']['tplCacheBaseDir']);"
            . "echo 'PARSE_OK';"
        );
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false,
            "内置插件 validator 不误报栅栏内示例（实际: " . substr($out, 0, 100) . "）");
    }

    /** 栅栏内含 /literal 示例：保持原行为不包裹（literal 自嵌套同源限制） */
    public function testFenceContainingLiteralCloseSkipped()
    {
        $tpl = "A\n```\n<!--{literal}-->LX<!--{/literal}-->\n```\nB";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, 'LX') !== false,
            "含 /literal 的栅栏保持原行为（literal 正常工作，实际: " . var_export($out, true) . "）");
        $this->assertTrue(strpos($out, 'literal') === false, "不产生孤立 literal 标签泄漏");
    }

    /** 混合栅栏字符：``` 栅栏内的 ~~~ 行是内容（补核 Important） */
    public function testMixedFenceChars()
    {
        $tpl = "A\n```\nMarkdown 里也可以用\n~~~\n作为围栏\n```\nB";
        $out = $this->render($tpl);
        $this->assertTrue(strpos($out, '作为围栏') !== false && substr_count($out, '作为围栏') === 1,
            "异种栅栏标记行作为内容（不重复不粘连，实际: " . var_export($out, true) . "）");
        $this->assertTrue(strpos($out, '~~~') !== false, "内容行 ~~~ 逐字保留");
        $this->assertTrue(strpos($out, '```~~~') === false, "无标记粘连产物");
    }

    /** audit 对栅栏内输出标签零计数（展示上下文与 validate 同契约） */
    public function testAuditIgnoresFenceContent()
    {
        $tpl = "A\n```\n{\$user}\n{echo \$x}\n```\n{\$user}";
        $report = Zandy_Template::audit($tpl);
        $this->assertTrue(count($report) === 1,
            "audit 只计栅栏外输出点（期望 1 条，实际 " . count($report) . ": " . substr(print_r($report, true), 0, 150) . "）");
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
        $this->testValidateZeroDiagnosticsOnFence();
        $this->testCrlfFenceRecognized();
        $this->testPhpBlockFenceUntouched();
        $this->testFenceContainingCommentExample();
        $this->testNestedBacktickFence();
        $this->testParentTemplateFenceProtected();
        $this->testBuiltinValidatorsFencedExample();
        $this->testFenceContainingLiteralCloseSkipped();
        $this->testMixedFenceChars();
        $this->testAuditIgnoresFenceContent();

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
