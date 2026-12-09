<?php
/**
 * template with 传参诊断守护测试（静默 Undefined 消除批）
 *
 * 锁定三组契约：
 * 1. 缺等号形态（`with [...]` / `with {...}`）编译期显式 halt——历史
 *    静默丢失传参 → 渲染期 Undefined 变量（误导诊断）；对齐"错就是错"
 *    契约：不发明无等号语法糖
 * 2. with 表达式编译期语法检查（F-08 对齐）——坏表达式给指令级诊断，
 *    不再直达产物（历史产物级 parse error 行号映射差）
 * 3. 误伤豁免：字符串值内 'with'、文件名含 'with'（with.htm）不触发
 *    缺等号判定
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class WithParamDiagnosticTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $root = self::makeRoot('zpte_wp_');
        $this->tplDir = $root . 'tpl/';
        $this->cacheDir = $root . 'cache/';
    }

    public function __destruct()
    {
        self::cleanupRoots();
        error_reporting(E_ALL); // 套件级恢复（5.6 兼容——不用 ?? 语法）
    }

    /** 子进程编译模板源，返回 stdout（halt 信息在其中） */
    private function compileInSubprocess($template)
    {
        return self::runPhp(
            "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir) . '/', true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true) . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "\$code = Zandy_Template::parse(" . var_export($template, true) . ", \$GLOBALS['siteConf']['tplDir'], \$GLOBALS['siteConf']['tplCacheBaseDir']);"
            . "echo 'PARSE_OK';"
        );
    }

    /** 契约 1a：无等号空格形态（合法 PHP 方括号）→ 缺等号 halt */
    public function testMissingEqualsBracketFormHalts()
    {
        $out = $this->compileInSubprocess('<!--{template sub.htm with ["wx" => 1]}-->');
        $this->assertTrue(strpos($out, 'with 传参缺少 "="') !== false,
            "缺等号方括号形态编译期 halt（实际: " . substr($out, 0, 100) . "）");
        $this->assertTrue(strpos($out, 'PARSE_OK') === false, '不再静默编译');
    }

    /** 契约 1b：台账豁免形态（花括号数组、无等号）→ 缺等号 halt */
    public function testMissingEqualsBraceFormHalts()
    {
        $out = $this->compileInSubprocess('<!--{template sub.htm with {"wx" => 1}}-->');
        $this->assertTrue(strpos($out, 'with 传参缺少 "="') !== false,
            "缺等号花括号形态编译期 halt（实际: " . substr($out, 0, 100) . "）");
    }

    /** 契约 2：坏表达式 → 指令级诊断（不再产物级 parse error） */
    public function testBadWithExprDirectiveLevelDiagnostic()
    {
        $out = $this->compileInSubprocess('<!--{template sub.htm with={"a" => }}-->');
        $this->assertTrue(strpos($out, 'with 传参表达式不是合法的 PHP 表达式') !== false,
            "坏 with 表达式指令级诊断（实际: " . substr($out, 0, 120) . "）");
    }

    /** 契约 3a：字符串值内 'with' 不误伤 */
    public function testWithInsideStringValueSafe()
    {
        $out = $this->compileInSubprocess('<!--{template sub.htm with=["m" => "with care"]}-->');
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false,
            "字符串值内 with 不误伤（实际: " . substr($out, 0, 100) . "）");
    }

    /** 契约 3b：文件名含 with（with.htm）不误伤 */
    public function testFilenameContainingWithSafe()
    {
        $out = $this->compileInSubprocess('<!--{template with.htm}-->');
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false,
            "文件名含 with 不误伤（实际: " . substr($out, 0, 100) . "）");
        $out2 = $this->compileInSubprocess('<!--{template sub/with care.htm}-->');
        $this->assertTrue(strpos($out2, 'with 传参缺少') === false,
            "路径含 with 词形不误伤（实际: " . substr($out2, 0, 100) . "）");
    }

    /** 正形态回归锁：with= 短数组嵌套传参照常（NestComb 已有守护，此处锁编译层） */
    public function testEqualsFormStillCompiles()
    {
        $out = $this->compileInSubprocess('<!--{template sub.htm with=["wx" => 1] only}-->');
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false,
            "with= 形态照常编译（实际: " . substr($out, 0, 100) . "）");
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template with 传参诊断守护测试\n";
        echo "========================================\n\n";

        $this->testMissingEqualsBracketFormHalts();
        $this->testMissingEqualsBraceFormHalts();
        $this->testBadWithExprDirectiveLevelDiagnostic();
        $this->testWithInsideStringValueSafe();
        $this->testFilenameContainingWithSafe();
        $this->testEqualsFormStillCompiles();

        $ok = $this->summary('with 传参诊断');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new WithParamDiagnosticTest();
    $result = $test->runAll();
    error_reporting(E_ALL);
    exit($result ? 0 : 1);
}
