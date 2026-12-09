<?php
/**
 * 链式测试语法单元测试
 *
 * 测试模板引擎的链式测试语法功能：
 * - 显式指定变量的链式语法：$var1 is not empty and $var2 is empty
 * - 省略变量的链式语法：$var is array and is not empty
 * - 混合使用：$var1 is not empty and $var2 is empty and $var3 is not null and is not empty
 * - 不同的连接符：and, &&, or, ||
 * - 不同的测试类型：empty, null, array, object
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

// 抑制预期的 PHP Warning（未定义变量是测试的一部分）
$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class ChainedTestSyntaxTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = realpath(__DIR__ . '/../examples/templates/') . '/';
        $this->cacheDir = realpath(__DIR__ . '/../examples/cachezptec/') . '/';

        $tplBaseDir = dirname($this->tplDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    /**
     * 断言测试结果（A5 公共基建：输出与计数委托 TestKit::assertTrue，
     * 保留历史布尔返回值契约）
     */
    private function assert($condition, $message)
    {
        $this->assertTrue($condition, $message);
        return (bool)$condition;
    }

    /**
     * 测试显式指定变量的链式语法（and）
     */
    public function testExplicitVariablesWithAnd()
    {
        $tpl = '<!--{if $var1 is not empty and $var2 is empty and $var3 is not null}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        $this->assertTrue(strpos($output, 'YES') !== false, '显式指定变量的链式语法（and）：所有条件满足');

        // 测试条件不满足的情况
        $GLOBALS['var2'] = 'not empty';
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, '显式指定变量的链式语法（and）：条件不满足');

        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }

    /**
     * 测试显式指定变量的链式语法（&&）
     */
    public function testExplicitVariablesWithDoubleAnd()
    {
        $tpl = '<!--{if $var1 is not empty && $var2 is empty && $var3 is not null}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        $this->assertTrue(strpos($output, 'YES') !== false, '显式指定变量的链式语法（&&）：所有条件满足');

        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }

    /**
     * 测试显式指定变量的链式语法（or）
     */
    public function testExplicitVariablesWithOr()
    {
        $tpl = '<!--{if $var1 is empty or $var2 is not empty or $var3 is null}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        // var1 不为空，var2 为空，var3 不为 null，所以条件不满足
        $this->assertTrue(strpos($output, 'NO') !== false, '显式指定变量的链式语法（or）：所有条件都不满足');

        // 修改 var2 使其满足条件
        $GLOBALS['var2'] = 'not empty';
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'YES') !== false, '显式指定变量的链式语法（or）：至少一个条件满足');

        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }

    /**
     * 测试省略变量的链式语法（and）
     */
    public function testOmittedVariableWithAnd()
    {
        $tpl = '<!--{if $var is array and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['var'] = array(1, 2, 3);

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        $this->assertTrue(strpos($output, 'YES') !== false, '省略变量的链式语法（and）：数组且不为空');

        // 测试空数组
        $GLOBALS['var'] = array();
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, '省略变量的链式语法（and）：空数组不满足条件');

        // 测试非数组
        $GLOBALS['var'] = 'string';
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, '省略变量的链式语法（and）：非数组不满足条件');

        unset($GLOBALS['var']);
    }

    /**
     * 测试省略变量的链式语法 - 第一测试带 not（评审缺陷修复）
     *
     * 历史缺陷：组合处理器不支持第一测试带 not（is not null），
     * 该组合落入单格式处理器，后者的懒惰捕获把已转换的表达式尾巴
     * （!== null and）误当变量名包进 !empty()，生成非法 PHP。
     *
     * 语义：is not null and is not empty ≡ 值非空（不是 null 且不是空值），
     * 即 null/0/'0'/''/false 均不满足，其余满足。
     */
    public function testOmittedVariableWithNegatedFirstTest()
    {
        $tpl = '<!--{if $var is not null and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';

        // 非空值 → YES
        $GLOBALS['var'] = 'hello';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'YES') !== false && strpos($output, 'NO') === false, "非空字符串应输出 YES；实际: " . var_export($output, true));

        // null → NO（is not null 不满足）
        $GLOBALS['var'] = null;
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, 'null 应输出 NO；实际: ' . var_export($output, true));

        // '0' → NO（is not empty 不满足：empty('0') 为 true）
        $GLOBALS['var'] = '0';
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, "'0' 应输出 NO（empty('0') 为 true）；实际: " . var_export($output, true));

        // 0（整数）→ NO
        $GLOBALS['var'] = 0;
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, '整数 0 应输出 NO；实际: ' . var_export($output, true));

        // ''（空字符串）→ NO
        $GLOBALS['var'] = '';
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, '空字符串应输出 NO；实际: ' . var_export($output, true));

        unset($GLOBALS['var']);
    }

    /**
     * 测试组合表达式中第二测试（T2）带/不带 not 的语义矩阵（评审缺陷修复）
     *
     * 历史回归：组合正则的 T2 的 not 被改为可选后，callback 仍硬编码 negate2
     * （not 系恒 true / 肯定系恒 false），导致 T2 不带 not 时语义反转：
     * is empty or is null 错误编译为 empty($var) || $var !== null（应为 === null）。
     */
    public function testOmittedCombinationsT2Semantics()
    {
        // or 组合：T2 不带 not —— is empty or is null
        $tpl = '<!--{if $var is empty or is null}-->YES<!--{else}-->NO<!--{/if}-->';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        foreach (array(array('', true), array(null, true), array(0, true), array('hello', false)) as $case) {
            $GLOBALS['var'] = $case[0];
            ob_start();
            extract($GLOBALS);
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
            $output = ob_get_clean();
            $want = $case[1] ? 'YES' : 'NO';
            $this->assertTrue(strpos($output, $want) !== false, var_export($case[0], true) . " is empty or is null 应输出 {$want}；实际: " . var_export($output, true));
        }

        // and 组合：T2 不带 not —— is empty and is null（'' === null 为 false，故 '' 不满足）
        $tpl = '<!--{if $var is empty and is null}-->YES<!--{else}-->NO<!--{/if}-->';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        foreach (array(array(null, true), array('', false), array('hello', false)) as $case) {
            $GLOBALS['var'] = $case[0];
            ob_start();
            extract($GLOBALS);
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
            $output = ob_get_clean();
            $want = $case[1] ? 'YES' : 'NO';
            $this->assertTrue(strpos($output, $want) !== false, var_export($case[0], true) . " is empty and is null 应输出 {$want}；实际: " . var_export($output, true));
        }

        // or 组合：T2 带 not —— is empty or is not empty（恒真：empty 与 !empty 互补）
        $tpl = '<!--{if $var is empty or is not empty}-->YES<!--{else}-->NO<!--{/if}-->';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        foreach (array('', 'hello', null) as $val) {
            $GLOBALS['var'] = $val;
            ob_start();
            extract($GLOBALS);
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
            $output = ob_get_clean();
            $this->assertTrue(strpos($output, 'YES') !== false, var_export($val, true) . " is empty or is not empty 应恒输出 YES；实际: " . var_export($output, true));
        }

        // T1 带 not + T2 不带 not —— is not null and is empty
        $tpl = '<!--{if $var is not null and is empty}-->YES<!--{else}-->NO<!--{/if}-->';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        foreach (array(array('', true), array(null, false), array('hello', false)) as $case) {
            $GLOBALS['var'] = $case[0];
            ob_start();
            extract($GLOBALS);
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
            $output = ob_get_clean();
            $want = $case[1] ? 'YES' : 'NO';
            $this->assertTrue(strpos($output, $want) !== false, var_export($case[0], true) . " is not null and is empty 应输出 {$want}；实际: " . var_export($output, true));
        }

        unset($GLOBALS['var']);
    }

    /**
     * 测试 is 测试与普通 PHP 表达式的混合写法（评审缺陷修复）
     *
     * 历史缺陷：processSingleTestDirective 的守卫只放行文字 and/or，
     * 符号 &&/|| 连接的普通表达式被整句放弃（原样保留 → 非法 PHP，运行时才炸）。
     * 守卫应只拦"rest 中仍有 is 测试语法"（防双重转换），符号连接符应放行。
     */
    public function testMixedWithRegularExpressions()
    {
        $cases = array(
            // array(模板, var值, other值, 期望标签)
            array('<!--{if $var is empty && $other > 1}-->YES<!--{else}-->NO<!--{/if}-->', '', 5, 'YES'),
            array('<!--{if $var is empty && $other > 1}-->YES<!--{else}-->NO<!--{/if}-->', 'x', 5, 'NO'),
            array('<!--{if $var is empty && $other > 1}-->YES<!--{else}-->NO<!--{/if}-->', '', 0, 'NO'),
            array('<!--{if $var is not empty || $other > 1}-->YES<!--{else}-->NO<!--{/if}-->', 'x', 5, 'YES'),
            array('<!--{if $var is not empty || $other > 1}-->YES<!--{else}-->NO<!--{/if}-->', '', 0, 'NO'),
            array('<!--{if $var is empty and $other > 1}-->YES<!--{else}-->NO<!--{/if}-->', '', 5, 'YES'),
            array('<!--{if $var is empty or ($other > 1 and $other < 9)}-->YES<!--{else}-->NO<!--{/if}-->', '', 5, 'YES'),
            array('<!--{if $var is empty or ($other > 1 and $other < 9)}-->YES<!--{else}-->NO<!--{/if}-->', 'x', 0, 'NO'),
        );
        foreach ($cases as $idx => $case) {
            $GLOBALS['var'] = $case[1];
            $GLOBALS['other'] = $case[2];
            $result = Zandy_Template::parse($case[0], $this->tplDir, $this->cacheDir);
            ob_start();
            $output = '';
            try {
                extract($GLOBALS);
                eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
                $output = ob_get_clean();
            } catch (ParseError $e) {
                ob_end_clean();
                $output = 'PARSE ERROR: ' . $e->getMessage(); // 守卫误拦 → 产物原样保留 → 非法 PHP
            }
            $this->assertTrue(strpos($output, $case[3]) !== false, "用例{$idx}: var=" . var_export($case[1], true) . " other={$case[2]} 应输出 {$case[3]}；实际: " . var_export($output, true));
        }
        unset($GLOBALS['var'], $GLOBALS['other']);
    }

    /**
     * 测试编译产物不得残留半转换的 is 测试语法（评审缺陷修复）
     *
     * 历史缺陷："$var5 is array and is not empty and $var1 is not null"
     * （省略组合 + 显式第三测试交错）中，组合处理器接住前两个测试后，
     * rest 宽松拼接残留未转换的 "$var1 is not null"，生成半转换非法 PHP。
     * 规则：产物要么完整转换，要么整句原样保留（交编译期语法检查报错），
     * 严禁半转换残留。
     *
     * F-08 起：整句原样保留的形态在编译期即被表达式语法校验明确拒绝
     *（halt 含行号）——本测试锁定"完整转换放行 / 半转换编译期拒绝"契约。
     */
    public function testNoHalfCompiledResidue()
    {
        $cases = array(
            '<!--{if $var5 is array and is not empty and $var1 is not null}-->YES<!--{else}-->NO<!--{/if}-->',
            '<!--{if $var1 is not empty && $var2 is empty && $var3 is not null}-->YES<!--{else}-->NO<!--{/if}-->',
            '<!--{if $var5 is not null and is empty or $var1 is array}-->YES<!--{else}-->NO<!--{/if}-->',
        );
        foreach ($cases as $idx => $tpl) {
            $code = $this->parseInSubprocess($tpl);
            if ($code === null) {
                // 编译期语法检查明确拒绝（F-08：半转换/不可转换形态不得产出非法 PHP）
                $this->assertTrue(true, "用例{$idx}: 不可完整转换的 is 测试编译期明确拒绝（F-08 语法校验）");
                continue;
            }
            preg_match('/<!--\\{if (.+?)\\}-->/', $tpl, $tm); // 模板 COND 原文
            preg_match('/if \\((.*?)\\s*\\)\\s*\\{/', $code, $cm); // 产物 COND
            $condT = isset($tm[1]) ? trim($tm[1]) : '';
            $condC = isset($cm[1]) ? trim($cm[1]) : '';
            $this->assertTrue($condC !== '', "用例{$idx}: 产物中未找到 if 语句");
            if ($condC === $condT) {
                continue; // 整句原样保留 → 合法形态（编译期语法检查会明确报错）
            }
            // 已转换形态：COND 不得残留未转换的 is 测试（显式变量式或省略式）
            preg_match_all('/\\$[a-zA-Z_]\\w*(?:\\[[^\\]]*\\])?\\s+is\\s+(?:not\\s+)?(?:array|empty|null|object)\\b/i', $condC, $mm);
            $this->assertTrue(empty($mm[0]), "用例{$idx}: 半转换残留 " . var_export($mm[0], true) . "；COND: " . $condC);
        }
    }

    /**
     * 子进程执行 parse()：halt 会 die()，必须隔离验证。
     * 正常结束返回产物代码，halt 返回 null。
     */
    private function parseInSubprocess($template)
    {
        $baseDir = dirname(__DIR__);
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = ' . var_export($GLOBALS['siteConf'], true) . ";\n"
            . '$template = ' . var_export($template, true) . ";\n"
            . 'ob_start();' . "\n"
            . '$code = Zandy_Template::parse($template, ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ');' . "\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK\n" . base64_encode($code) . "\n";' . "\n";
        $testFile = sys_get_temp_dir() . '/zpte_chain_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output);
        @unlink($testFile);
        $out = implode("\n", $output);
        if (preg_match('/PARSE_OK\n([A-Za-z0-9+\/=]+)/', $out, $m)) {
            return base64_decode($m[1]);
        }
        return null;
    }

    /**
     * 测试省略变量的链式语法（or）
     */
    public function testOmittedVariableWithOr()
    {
        $tpl = '<!--{if $var is empty or is null}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['var'] = '';

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        $this->assertTrue(strpos($output, 'YES') !== false, '省略变量的链式语法（or）：空字符串满足条件');

        $GLOBALS['var'] = null;
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'YES') !== false, '省略变量的链式语法（or）：null 满足条件');

        $GLOBALS['var'] = 'hello';
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, '省略变量的链式语法（or）：非空非 null 不满足条件');

        unset($GLOBALS['var']);
    }

    /**
     * 测试混合使用（显式变量 + 省略变量）
     */
    public function testMixedSyntax()
    {
        $tpl = '<!--{if $var1 is not empty and $var2 is empty and $var3 is not null and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        $this->assertTrue(strpos($output, 'YES') !== false, '混合语法：显式变量 + 省略变量，所有条件满足');

        // 测试 var3 为空的情况
        $GLOBALS['var3'] = '';
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'NO') !== false, '混合语法：var3 为空不满足条件');

        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }

    /**
     * 测试不同的测试类型组合
     */
    public function testDifferentTestTypes()
    {
        // 测试 array 和 empty 组合
        $tpl = '<!--{if $var is array and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';
        $GLOBALS['var'] = array(1, 2, 3);
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'YES') !== false, '测试类型组合：array 和 not empty');

        // 测试 null 和 empty 组合
        $tpl = '<!--{if $var1 is null and $var2 is empty}-->YES<!--{else}-->NO<!--{/if}-->';
        $GLOBALS['var1'] = null;
        $GLOBALS['var2'] = '';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'YES') !== false, '测试类型组合：null 和 empty');

        // 测试 object 和 not null 组合
        $tpl = '<!--{if $var is object and is not null}-->YES<!--{else}-->NO<!--{/if}-->';
        $GLOBALS['var'] = new stdClass();
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'YES') !== false, '测试类型组合：object 和 not null');

        unset($GLOBALS['var'], $GLOBALS['var1'], $GLOBALS['var2']);
    }

    /**
     * 测试多个变量的复杂链式语法
     */
    public function testComplexChainedSyntax()
    {
        $tpl = '<!--{if $var1 is not empty and $var2 is empty and $var3 is array and $var4 is not null and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = array(1, 2, 3);
        $GLOBALS['var4'] = 'world';

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        $this->assertTrue(strpos($output, 'YES') !== false, '复杂链式语法：多个变量和测试类型，所有条件满足');

        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3'], $GLOBALS['var4']);
    }

    /**
     * 测试数组访问的链式语法
     */
    public function testArrayAccessChainedSyntax()
    {
        $tpl = '<!--{if $data["key1"] is not empty and $data["key2"] is empty}-->YES<!--{else}-->NO<!--{/if}-->';

        $GLOBALS['data'] = array(
            'key1' => 'value1',
            'key2' => ''
        );

        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result); // 真实执行编译产物（勿用 PHP 结束标签作前缀——产物无开标签，结束标签后全按 HTML 回显，断言会空转）
        $output = ob_get_clean();

        $this->assertTrue(strpos($output, 'YES') !== false, '数组访问的链式语法：正确解析数组键');

        unset($GLOBALS['data']);
    }

    /**
     * 运行所有测试
     */
    /** 大小写混用 NOT：否定语义不丢失（补核 Critical） */
    public function testMixedCaseNotSemantics()
    {
        // 全大写指令+全大写 NOT：v='' 时 IS NOT EMPTY 应为假 → F
        //（else 用小写——大写 ELSE 是词法层预存缺口，另行登记）
        $tpl = '<!--{IF $v IS NOT EMPTY}-->T<!--{else}-->F<!--{/IF}-->';
        $GLOBALS['v'] = '';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
        $output = ob_get_clean();
        $this->assertTrue(strpos($output, 'F') !== false, "全大写 IS NOT EMPTY + 空串应走假分支（实际 {$output}）");

        // 混合大小写 Is Not Null：v=null 时应为假（$v !== null 不成立）
        $tpl2 = '<!--{if $v Is Not Null}-->T<!--{else}-->F<!--{/if}-->';
        $GLOBALS['v'] = null;
        $result2 = Zandy_Template::parse($tpl2, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result2 : $result2);
        $output2 = ob_get_clean();
        $this->assertTrue(strpos($output2, 'F') !== false, "混合大小写 Is Not Null + null 应走假分支（实际 {$output2}）");

        // 省略主语续接的 NOT 大写：is empty AND is NOT null → 空串应走真分支
        $tpl3 = '<!--{if $v is empty AND is NOT null}-->T<!--{else}-->F<!--{/if}-->';
        $GLOBALS['v'] = '';
        $result3 = Zandy_Template::parse($tpl3, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result3 : $result3);
        $output3 = ob_get_clean();
        $this->assertTrue(strpos($output3, 'T') !== false, "省略主语 NOT 大写：空串 is empty AND is NOT null 应为真（实际 {$output3}）");

        // 大写 NOT 但条件为真形态：v='x' 时 IS NOT EMPTY 应为真 → T
        $GLOBALS['v'] = 'x';
        ob_start();
        extract($GLOBALS);
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $result : $result);
        $output4 = ob_get_clean();
        $this->assertTrue(strpos($output4, 'T') !== false, "全大写 IS NOT EMPTY + 非空应走真分支（实际 {$output4}）");

        unset($GLOBALS['v']);
    }

    public function runAll()
    {
        $this->testMixedCaseNotSemantics();
        echo "========================================\n";
        echo "链式测试语法单元测试\n";
        echo "========================================\n\n";

        $this->testExplicitVariablesWithAnd();
        $this->testExplicitVariablesWithDoubleAnd();
        $this->testExplicitVariablesWithOr();
        $this->testOmittedVariableWithAnd();
        $this->testOmittedVariableWithNegatedFirstTest();
        $this->testOmittedCombinationsT2Semantics();
        $this->testMixedWithRegularExpressions();
        $this->testNoHalfCompiledResidue();
        $this->testOmittedVariableWithOr();
        $this->testMixedSyntax();
        $this->testDifferentTestTypes();
        $this->testComplexChainedSyntax();
        $this->testArrayAccessChainedSyntax();

        echo "\n========================================\n";
        echo "测试结果汇总\n";
        echo "========================================\n";
        echo "通过: {$this->pass}\n";
        echo "失败: {$this->fail}\n";
        echo "总计: " . ($this->pass + $this->fail) . "\n";

        if ($this->fail === 0) {
            echo "\n✓ 所有测试通过！\n";
            return true;
        } else {
            echo "\n✗ 有测试失败\n";
            return false;
        }
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ChainedTestSyntaxTest();
    $result = $test->runAll();
    error_reporting($oldErrorReporting);
    exit($result ? 0 : 1);
}
