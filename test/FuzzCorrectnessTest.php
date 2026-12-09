<?php
/**
 * fuzz 正确性修复回归测试（批次 1：F-01 ~ F-10）
 *
 * 来源：/tmp/zpte_fuzz/REPORT.md（随机化模糊测试 4071 执行发现的 10 类
 * 正确性根因）与 /tmp/zpte_fuzz/verify.php（29 条最小复现）。
 *
 * 覆盖：
 *   F-01 tplDir 无尾斜杠时 extends/include 路径拼接缺分隔符
 *   F-02 extends 首行判定正则回溯爆炸（16+ HTML 注释误判）
 *   F-03 for 自减 $i-- 被空白控制修饰符吞掉
 *   F-04 片段缓存编译产物不确定（microtime 进入 heredoc 标识符）
 *   F-05 过滤器链组合无括号嵌套三元（PHP 8 编译期致命）
 *   F-06 循环/switch 外 break/continue 无上下文校验
 *   F-07 开标签未编译但闭合标签仍编译（括号失衡）
 *   F-08 指令表达式不做语法校验（if/for/foreach/when 等）
 *   F-09 输出表达式不做语法校验（{$...}/{echo ...}）
 *   F-10 过滤器匹配面不要求 $ 前缀（CSS/JS 静态文本被误编译）
 *
 * 编写守则：halt 会 die 的用例一律子进程验证；模板片段一律单引号拼接。
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class FuzzCorrectnessTest extends TestKit
{
    private $baseDir;
    private $fixtureDir;

    public function __construct()
    {
        $this->baseDir = dirname(__DIR__);
        // F-01/F-02 夹具目录：父模板 + 原始 PHP 文件
        $this->fixtureDir = sys_get_temp_dir() . '/zpte_fuzzfix_' . uniqid() . '/';
        mkdir($this->fixtureDir, 0777, true);
        file_put_contents($this->fixtureDir . 'parent.htm',
            '<html><head><title><!--{block name="title"}-->默认<!--{/block}--></title></head>'
            . '<body><!--{block name="content"}-->父内容<!--{/block}--></body></html>');
        file_put_contents($this->fixtureDir . 'raw.php', '<?php echo "RAW_OK";');
    }

    /**
     * 子进程编译：halt 会 die(255)，必须隔离。
     * 返回 array('ok'=>bool, 'product'=>string|null, 'output'=>string)
     */
    private function compileInSubprocess($template, $tplDir = null, $siteConfExtra = array(), $cacheDir = null)
    {
        if ($tplDir === null) {
            $tplDir = $this->fixtureDir;
        }
        if ($cacheDir === null) {
            $cacheDir = sys_get_temp_dir() . '/zpte_fuzzfix_cache_' . uniqid() . '/';
        }
        $code = '<?php' . "\n"
            . 'chdir(' . var_export($this->baseDir, true) . ");\n"
            . 'require_once ' . var_export($this->baseDir . '/Template.php', true) . ";\n"
            . 'require_once ' . var_export($this->baseDir . '/plugins/builtin.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = array('
            . '"tplBaseDir" => ' . var_export(sys_get_temp_dir(), true) . ','
            . '"tplCacheBaseDir" => ' . var_export($cacheDir, true) . ','
            . '"tplDir" => ' . var_export($tplDir, true) . ','
            . '"tpl_debug" => true'
            . ');' . "\n"
            . $this->siteConfExtraCode($siteConfExtra)
            . '$tpl = ' . var_export($template, true) . ";\n"
            . 'ob_start();' . "\n"
            . '$code = Zandy_Template::parse($tpl, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK\n" . base64_encode($code) . "\n";' . "\n";
        $out = $this->runScript($code);
        if (preg_match('/PARSE_OK\n([A-Za-z0-9+\/=]+)/', $out, $m)) {
            return array('ok' => true, 'product' => base64_decode($m[1]), 'output' => $out);
        }
        return array('ok' => false, 'product' => null, 'output' => $out);
    }

    /**
     * 子进程渲染：parse + eval（变量 extract 进作用域）。
     * 返回 array('ok'=>bool, 'render'=>string|null, 'output'=>string)
     */
    private function renderInSubprocess($template, $vars = array(), $tplDir = null, $siteConfExtra = array())
    {
        if ($tplDir === null) {
            $tplDir = $this->fixtureDir;
        }
        $cacheDir = sys_get_temp_dir() . '/zpte_fuzzfix_cache_' . uniqid() . '/';
        $code = '<?php' . "\n"
            . 'chdir(' . var_export($this->baseDir, true) . ");\n"
            . 'require_once ' . var_export($this->baseDir . '/Template.php', true) . ";\n"
            . 'require_once ' . var_export($this->baseDir . '/plugins/builtin.php', true) . ";\n"
            . '$GLOBALS["siteConf"] = array('
            . '"tplBaseDir" => ' . var_export(sys_get_temp_dir(), true) . ','
            . '"tplCacheBaseDir" => ' . var_export($cacheDir, true) . ','
            . '"tplDir" => ' . var_export($tplDir, true) . ','
            . '"tpl_debug" => true'
            . ');' . "\n"
            . $this->siteConfExtraCode($siteConfExtra)
            . '$tpl = ' . var_export($template, true) . ";\n"
            . '$vars = ' . var_export($vars, true) . ";\n"
            . 'ob_start();' . "\n"
            . '$code = Zandy_Template::parse($tpl, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\n"
            . 'extract($vars);' . "\n"
            . 'eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $code : $code);' . "\n"
            . '$out = ob_get_clean();' . "\n"
            . 'echo "RENDER_OK\n" . base64_encode($out) . "\n";' . "\n";
        $out = $this->runScript($code);
        if (preg_match('/RENDER_OK\n([A-Za-z0-9+\/=]*)/', $out, $m)) {
            return array('ok' => true, 'render' => base64_decode($m[1]), 'output' => $out);
        }
        return array('ok' => false, 'render' => null, 'output' => $out);
    }

    private function siteConfExtraCode($extra)
    {
        $code = '';
        foreach ($extra as $k => $v) {
            $code .= '$GLOBALS["siteConf"][' . var_export($k, true) . '] = ' . var_export($v, true) . ";\n";
        }
        return $code;
    }

    /** 运行独立 PHP 脚本，返回全部输出 */
    private function runScript($code)
    {
        $script = sys_get_temp_dir() . '/zpte_fuzzfix_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    /** 产物 php -l（补 <?php 开标签后 lint） */
    private function lintProduct($code)
    {
        $f = sys_get_temp_dir() . '/zpte_fuzzfix_lint_' . uniqid() . '.php';
        file_put_contents($f, (Zandy_Template::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ') . $code);
        $output = array();
        $rc = 0;
        exec('php -l ' . escapeshellarg($f) . ' 2>&1', $output, $rc);
        @unlink($f);
        return $rc === 0;
    }

    /** 编译 + lint 联合断言（合法模板必须编译成功且产物语法合法） */
    private function assertCompileLintOk($template, $label, $tplDir = null)
    {
        $r = $this->compileInSubprocess($template, $tplDir);
        $this->assertTrue($r['ok'], $label . '——编译不 halt' . ($r['ok'] ? '' : '（实际: ' . mb_substr(preg_replace('/\s+/', ' ', $r['output']), 0, 160) . '）'));
        if ($r['ok']) {
            $this->assertTrue($this->lintProduct($r['product']), $label . '——产物 php -l 通过');
        }
    }

    /** 编译 halt 断言（诊断需含指定片段） */
    private function assertCompileHalts($template, $label, $needle = '', $tplDir = null)
    {
        $r = $this->compileInSubprocess($template, $tplDir);
        $ok = !$r['ok'] && ($needle === '' || strpos($r['output'], $needle) !== false);
        $this->assertTrue($ok, $label . '——编译期明确 halt' . ($needle !== '' ? '（含「' . $needle . '」）' : '')
            . ($ok ? '' : '（实际: ' . mb_substr(preg_replace('/\s+/', ' ', $r['output']), 0, 160) . '）'));
    }

    public function run()
    {
        $this->testF01TplDirNoTrailingSlash();
        $this->testF02ExtendsFirstLineBacktrack();
        $this->testF03ForDecrementWhitespaceControl();
        $this->testF04FragmentCacheDeterminism();
        $this->testF05FilterChainTernaryParens();
        $this->testF06BreakContinueContext();
        $this->testF07OpenTagNotCompiled();
        $this->testF08DirectiveExpressionSyntax();
        $this->testF09OutputExpressionSyntax();
        $this->testF10FilterRequiresDollar();
        $this->testVerifyPhpRepros();

        return $this->summary('fuzz 正确性修复测试');
    }

    // ==================== F-01 tplDir 无尾斜杠路径拼接 ====================

    private function testF01TplDirNoTrailingSlash()
    {
        $noSlash = rtrim($this->fixtureDir, '/');
        $withSlash = $this->fixtureDir;

        // extends：无尾斜杠曾拼出 tplparent.htm 报"父模板文件不存在"
        $r = $this->compileInSubprocess('<!--{extends parent.htm}--><!--{block name="title"}-->Q<!--{/block}-->', $noSlash);
        $this->assertTrue($r['ok'], 'F-01 extends：tplDir 无尾斜杠正常继承编译');
        if ($r['ok']) {
            $this->assertTrue(strpos($r['product'], 'Q') !== false, 'F-01 extends：block 覆盖内容进入产物');
        }

        // include：无尾斜杠曾拼出 tplraw.php 误判"路径越界"
        $r = $this->compileInSubprocess('<!--{include raw.php}-->', $noSlash);
        $this->assertTrue($r['ok'], 'F-01 include：tplDir 无尾斜杠不再误判越界');

        // 对照组：带尾斜杠两种形态都成功
        $r = $this->compileInSubprocess('<!--{extends parent.htm}--><!--{block name="title"}-->Q<!--{/block}-->', $withSlash);
        $this->assertTrue($r['ok'], 'F-01 对照：tplDir 带尾斜杠 extends 正常');
        $r = $this->compileInSubprocess('<!--{include raw.php}-->', $withSlash);
        $this->assertTrue($r['ok'], 'F-01 对照：tplDir 带尾斜杠 include 正常');

        // 越界防护不回归：../ 穿越仍被拒绝
        $this->assertCompileHalts('<!--{include ../outside.php}-->', 'F-01 守卫：include 路径穿越仍拒绝', '越界', $noSlash);
    }

    // ==================== F-02 extends 首行判定正则回溯 ====================

    private function testF02ExtendsFirstLineBacktrack()
    {
        // 16 个 HTML 注释即触发 PCRE 回溯爆炸（合法模板误判"不在第一行"）
        $tpl16 = '<!--{extends parent.htm}-->' . str_repeat('<!--x-->', 16);
        $r = $this->compileInSubprocess($tpl16, $this->fixtureDir);
        $this->assertTrue($r['ok'], 'F-02 extends 后跟 16 个 HTML 注释不再误判（回溯爆炸修复）');

        // 对照：15 个注释原本就正常
        $tpl15 = '<!--{extends parent.htm}-->' . str_repeat('<!--x-->', 15);
        $r = $this->compileInSubprocess($tpl15, $this->fixtureDir);
        $this->assertTrue($r['ok'], 'F-02 对照：15 个注释正常编译');

        // 更多注释（64 个）同样线性通过
        $tpl64 = '<!--{extends parent.htm}-->' . str_repeat('<!--x-->', 64);
        $r = $this->compileInSubprocess($tpl64, $this->fixtureDir);
        $this->assertTrue($r['ok'], 'F-02 extends 后跟 64 个 HTML 注释正常编译');

        // 前导空白 + 注释混合仍判定为首行
        $tplMix = "\n  <!-- c1 -->\n<!--{extends parent.htm}--><!--{block name=\"title\"}-->M<!--{/block}-->";
        $r = $this->compileInSubprocess($tplMix, $this->fixtureDir);
        $this->assertTrue($r['ok'], 'F-02 前导空白+注释混合的 extends 判定为首行');

        // extends 前出现真实文本：仍明确拒绝（不误放）
        $this->assertCompileHalts('X<!--{extends parent.htm}-->', 'F-02 extends 前有文本仍拒绝', '第一行', $this->fixtureDir);
    }

    // ==================== F-03 for 自减被空白控制吞掉 ====================

    private function testF03ForDecrementWhitespaceControl()
    {
        // $i-- 不得被当作 -}--> 修剪标记
        $tpl = '<!--{for $i = 2; $i > 0; $i--}-->x<!--{/for}-->';
        $r = $this->compileInSubprocess($tpl);
        $this->assertTrue($r['ok'], 'F-03 for 自减 $i-- 编译不 halt');
        if ($r['ok']) {
            $this->assertTrue($this->lintProduct($r['product']), 'F-03 for 自减产物 php -l 通过');
            $this->assertTrue(strpos($r['product'], '$i--)') !== false, 'F-03 产物保留完整 $i-- 增量表达式');
        }
        $r = $this->renderInSubprocess($tpl);
        $this->assertTrue($r['ok'] && $r['render'] === 'xx', 'F-03 for 自减渲染输出 xx（实际: ' . var_export($r['render'], true) . '）');

        // 文档形态空白控制不回归：<!--{if $a-}--> 右修剪
        $r = $this->renderInSubprocess('<!--{if $a-}-->   X<!--{/if}-->', array('a' => true));
        $this->assertTrue($r['ok'] && $r['render'] === 'X', 'F-03 守卫：右修剪 <!--{if $a-}--> 仍生效（实际: ' . var_export($r['render'], true) . '）');

        // 双侧修剪不回归
        $r = $this->renderInSubprocess('A <!--{if $a}-->X<!--{-/if-}--> B', array('a' => true));
        $this->assertTrue($r['ok'] && $r['render'] === 'A XB', 'F-03 守卫：闭合标签双侧修剪仍生效（实际: ' . var_export($r['render'], true) . '）');

        // 条件里的自减（$a-- 作条件表达式）不再被截断
        $r = $this->compileInSubprocess('<!--{if $a--}-->Y<!--{/if}-->');
        $this->assertTrue($r['ok'] && $this->lintProduct($r['product']), 'F-03 if 条件尾部自减 $a-- 产物合法');
    }

    // ==================== F-04 片段缓存编译不确定 ====================

    private function testF04FragmentCacheDeterminism()
    {
        require_once $this->baseDir . '/plugins/builtin.php';
        $cacheDir = sys_get_temp_dir() . '/zpte_fuzzfix_det_' . uniqid() . '/';
        mkdir($cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => sys_get_temp_dir(),
            'tplCacheBaseDir' => $cacheDir,
            'tplDir' => $this->fixtureDir,
        );

        $tpl = 'A<!--{cache key="k"}-->x<!--{/cache}-->B';
        $a = Zandy_Template::parse($tpl, $this->fixtureDir, $cacheDir);
        $b = Zandy_Template::parse($tpl, $this->fixtureDir, $cacheDir);
        $this->assertTrue($a === $b, 'F-04 片段缓存块两次编译产物逐字节一致');

        $tplEmpty = '<!--{cache key="k"}--><!--{/cache}-->';
        $a = Zandy_Template::parse($tplEmpty, $this->fixtureDir, $cacheDir);
        $b = Zandy_Template::parse($tplEmpty, $this->fixtureDir, $cacheDir);
        $this->assertTrue($a === $b, 'F-04 空片段缓存块两次编译产物逐字节一致');

        // 多次编译（microtime 必然漂移）仍一致
        $c = Zandy_Template::parse($tpl, $this->fixtureDir, $cacheDir);
        $this->assertTrue($a !== null && $c === Zandy_Template::parse($tpl, $this->fixtureDir, $cacheDir), 'F-04 第三次编译仍一致（无 microtime 成分）');

        // 嵌套片段缓存同样确定
        $nested = '<!--{cache key="o"}-->O<!--{cache key="i"}-->I<!--{/cache}-->O<!--{/cache}-->';
        $a = Zandy_Template::parse($nested, $this->fixtureDir, $cacheDir);
        $b = Zandy_Template::parse($nested, $this->fixtureDir, $cacheDir);
        $this->assertTrue($a === $b, 'F-04 嵌套片段缓存两次编译产物逐字节一致');

        // 缓存键不同的两个块不串标记
        $two = '<!--{cache key="k1"}-->x<!--{/cache}--><!--{cache key="k2"}-->y<!--{/cache}-->';
        $a = Zandy_Template::parse($two, $this->fixtureDir, $cacheDir);
        $b = Zandy_Template::parse($two, $this->fixtureDir, $cacheDir);
        $this->assertTrue($a === $b && strpos($a, 'FRAGMENT_CACHE_MARKER') === false, 'F-04 双缓存块编译确定且无标记残留');
    }

    // ==================== F-05 过滤器链嵌套三元 ====================

    private function testF05FilterChainTernaryParens()
    {
        // PHP 8 下无括号嵌套三元是编译期致命
        $tpl = '{$var|default|default:\'x\'}';
        $r = $this->compileInSubprocess($tpl);
        $this->assertTrue($r['ok'], 'F-05 default|default 链编译不 halt');
        if ($r['ok']) {
            $this->assertTrue($this->lintProduct($r['product']), 'F-05 default|default 产物 php -l 通过（嵌套三元已加括号）');
        }
        $r = $this->renderInSubprocess($tpl, array('var' => ''));
        $this->assertTrue($r['ok'] && $r['render'] === 'x', 'F-05 空值走默认（实际: ' . var_export($r['render'], true) . '）');
        $r = $this->renderInSubprocess($tpl, array('var' => 'V'));
        $this->assertTrue($r['ok'] && $r['render'] === 'V', 'F-05 非空走原值（实际: ' . var_export($r['render'], true) . '）');

        // 三层 default 链
        $r = $this->compileInSubprocess('{$var|default|default|default:\'x\'}');
        $this->assertTrue($r['ok'] && $this->lintProduct($r['product']), 'F-05 三层 default 链产物合法');

        // default 后接其他过滤器（三元结果作为函数参数）
        $r = $this->compileInSubprocess('{$var|default:\'ab\'|upper}');
        $this->assertTrue($r['ok'] && $this->lintProduct($r['product']), 'F-05 default|upper 链产物合法');
        $r = $this->renderInSubprocess('{$var|default:\'ab\'|upper}', array('var' => ''));
        $this->assertTrue($r['ok'] && $r['render'] === 'AB', 'F-05 default|upper 渲染 AB（实际: ' . var_export($r['render'], true) . '）');

        // 普通链不回归（无三元时不应多包括号改变既有产物形态）
        $r = $this->compileInSubprocess('{$var|upper|escape}');
        $this->assertTrue($r['ok'] && strpos($r['product'], 'htmlspecialchars(strtoupper($var)') !== false, 'F-05 守卫：普通链产物形态不变');
    }

    // ==================== F-06 循环外 break/continue ====================

    private function testF06BreakContinueContext()
    {
        $this->assertCompileHalts('<!--{break}-->', 'F-06 循环外 break 编译期拒绝', 'break');
        $this->assertCompileHalts('<!--{continue}-->', 'F-06 循环外 continue 编译期拒绝', 'continue');
        // if 块内（无任何循环/switch 包裹）同样拒绝
        $this->assertCompileHalts('<!--{if $x}--><!--{break}--><!--{/if}-->', 'F-06 if 块内（无循环）break 拒绝', 'break');

        // 合法上下文不回归
        $this->assertCompileLintOk('<!--{loop $a AS $v}--><!--{break}--><!--{/loop}-->', 'F-06 loop 内 break 合法');
        $this->assertCompileLintOk('<!--{foreach $a as $v}--><!--{continue}--><!--{/foreach}-->', 'F-06 foreach 内 continue 合法');
        $this->assertCompileLintOk('<!--{for $i = 0; $i < 3; $i++}--><!--{break}--><!--{/for}-->', 'F-06 for 内 break 合法');
        $this->assertCompileLintOk('<!--{switch $x}--><!--{case 1}-->a<!--{break}--><!--{/switch}-->', 'F-06 switch 内 break 合法');
        $this->assertCompileLintOk('<!--{loop $a AS $v}--><!--{if $v}--><!--{break}--><!--{/if}--><!--{/loop}-->', 'F-06 loop>if 内 break 合法');

        // validate() 一致性：结构诊断能报出（不假阴性）
        $diags = Zandy_Template::validate('<!--{break}-->');
        $this->assertTrue(!empty($diags), 'F-06 validate() 对循环外 break 给出诊断');
        $diags = Zandy_Template::validate('<!--{loop $a AS $v}--><!--{break}--><!--{/loop}-->');
        $this->assertTrue(empty($diags), 'F-06 validate() 对 loop 内 break 零诊断');
    }

    // ==================== F-07 开标签未编译闭合仍编译 ====================

    private function testF07OpenTagNotCompiled()
    {
        $this->assertCompileHalts('<!--{if}-->x<!--{/if}-->', 'F-07 空 if 开标签编译期拒绝', '第 1 行');
        $this->assertCompileHalts("a\n<!--{if}-->x<!--{/if}-->", 'F-07 空 if 开标签诊断含行号', '第 2 行');
        $this->assertCompileHalts('<!--{loop $items}-->x<!--{/loop}-->', 'F-07 loop 缺 as 部分编译期拒绝', 'loop');
        $this->assertCompileHalts('<!--{loop $items as}-->x<!--{/loop}-->', 'F-07 loop as 后缺变量编译期拒绝', 'loop');
        $this->assertCompileHalts('<!--{for}-->x<!--{/for}-->', 'F-07 空 for 开标签编译期拒绝', 'for');
        $this->assertCompileHalts('<!--{foreach}-->x<!--{/foreach}-->', 'F-07 空 foreach 开标签编译期拒绝', 'foreach');
        $this->assertCompileHalts('<!--{if $x}-->a<!--{elseif}-->b<!--{/if}-->', 'F-07 空 elseif 编译期拒绝', 'elseif');

        // validate() 一致性
        $this->assertTrue(!empty(Zandy_Template::validate('<!--{if}-->x<!--{/if}-->')), 'F-07 validate() 对空 if 给出诊断');
        $this->assertTrue(!empty(Zandy_Template::validate('<!--{loop $items}-->x<!--{/loop}-->')), 'F-07 validate() 对残缺 loop 给出诊断');
    }

    // ==================== F-08 指令表达式语法校验 ====================

    private function testF08DirectiveExpressionSyntax()
    {
        $this->assertCompileHalts('<!--{if ($n > 0}-->x<!--{/if}-->', 'F-08 if 括号不配对编译期拒绝', '第 1 行');
        $this->assertCompileHalts('<!--{if ()}-->x<!--{/if}-->', 'F-08 if 空括号编译期拒绝', '');
        $this->assertCompileHalts('<!--{for $i=0}-->x<!--{/for}-->', 'F-08 for 缺分段编译期拒绝', 'for');
        $this->assertCompileHalts('<!--{foreach $items}-->x<!--{/foreach}-->', 'F-08 foreach 缺 as 编译期拒绝', 'foreach');
        $this->assertCompileHalts('<!--{when "}-->x<!--{end-when}-->', 'F-08 when 引号不配对编译期拒绝', '');
        $this->assertCompileHalts('<!--{switch}--><!--{case 1}-->a<!--{/switch}-->', 'F-08 switch 空表达式编译期拒绝', 'switch');
        $this->assertCompileHalts('<!--{switch $x}--><!--{case }-->a<!--{/switch}-->', 'F-08 case 空表达式编译期拒绝', 'case');
        $this->assertCompileHalts('<!--{set $x = }-->a', 'F-08 set 空赋值编译期拒绝', 'set');

        // 合法表达式不回归
        $this->assertCompileLintOk('<!--{if ($n > 0)}-->x<!--{/if}-->', 'F-08 守卫：合法 if 表达式');
        $this->assertCompileLintOk('<!--{for $i=0;$i<2;$i++}-->x<!--{/for}-->', 'F-08 守卫：合法 for 表达式');
        $this->assertCompileLintOk('<!--{foreach $items as $k => $v}-->x<!--{/foreach}-->', 'F-08 守卫：合法 foreach');
        $this->assertCompileLintOk('<!--{switch $x}--><!--{case 1}-->a<!--{break}--><!--{default}-->d<!--{/switch}-->', 'F-08 守卫：合法 switch/case');
        $this->assertCompileLintOk('<!--{set $x = 5}-->{$x}', 'F-08 守卫：合法 set');
        $this->assertCompileLintOk('<!--{when $score >= 90}-->x<!--{else-when $score >= 60}-->y<!--{end-when}-->', 'F-08 守卫：合法 when 链');
        // is 测试语法（经 convertIsTests 转换后校验，不误报）
        $this->assertCompileLintOk('<!--{if $a is not empty}-->x<!--{/if}-->', 'F-08 守卫：is 测试语法不误报');

        // validate() 一致性
        $this->assertTrue(!empty(Zandy_Template::validate('<!--{if ($n > 0}-->x<!--{/if}-->')), 'F-08 validate() 对非法 if 表达式给出诊断');
        $this->assertTrue(empty(Zandy_Template::validate('<!--{if ($n > 0)}-->x<!--{/if}-->')), 'F-08 validate() 对合法 if 零诊断');
    }

    // ==================== F-09 输出表达式语法校验 ====================

    private function testF09OutputExpressionSyntax()
    {
        $this->assertCompileHalts('{$ }', 'F-09 空输出表达式编译期拒绝', '');
        $this->assertCompileHalts('{$a b}', 'F-09 非法输出表达式编译期拒绝', '');
        $this->assertCompileHalts('{$--}', 'F-09 输出 {$--} 编译期拒绝', '');
        $this->assertCompileHalts("{\$\n#x}", 'F-09 换行+注释输出编译期拒绝', '');
        $this->assertCompileHalts('{${PHP_VERSION}}', 'F-09 变量变量形态编译期拒绝', '');
        $this->assertCompileHalts('{echo $a + }', 'F-09 echo 残缺表达式编译期拒绝', '');
        $this->assertCompileHalts('{$a b|upper}', 'F-09 过滤器变量段非法编译期拒绝', '');

        // 合法输出不回归
        $this->assertCompileLintOk('{$a}', 'F-09 守卫：简单变量输出');
        $this->assertCompileLintOk('{$arr[\'k\']}', 'F-09 守卫：数组下标输出');
        $this->assertCompileLintOk('{$a + $b}', 'F-09 守卫：算术表达式输出');
        $this->assertCompileLintOk("{\$arr[\n'k'\n]}", 'F-09 守卫：多行下标表达式输出（合法换行不误报）');
        $this->assertCompileLintOk('{echo $a + 1}', 'F-09 守卫：echo 表达式输出');
        $this->assertCompileLintOk('{$obj->prop}', 'F-09 守卫：对象属性输出');

        // validate() 一致性
        $this->assertTrue(!empty(Zandy_Template::validate('{$a b}')), 'F-09 validate() 对非法输出给出诊断');
        $this->assertTrue(empty(Zandy_Template::validate('{$a + $b}')), 'F-09 validate() 对合法输出零诊断');
    }

    // ==================== F-10 过滤器匹配面要求 $ ====================

    private function testF10FilterRequiresDollar()
    {
        // CSS/JS 静态文本不得被当作过滤器表达式编译
        $r = $this->renderInSubprocess('p{color|upper}');
        $this->assertTrue($r['ok'] && $r['render'] === 'p{color|upper}', 'F-10 p{color|upper} 保留字面（实际: ' . var_export($r['render'], true) . '）');
        $r = $this->renderInSubprocess('A{a|default}B');
        $this->assertTrue($r['ok'] && $r['render'] === 'A{a|default}B', 'F-10 A{a|default}B 保留字面（实际: ' . var_export($r['render'], true) . '）');
        $r = $this->renderInSubprocess('.c{color:#fff|upper}');
        $this->assertTrue($r['ok'] && $r['render'] === '.c{color:#fff|upper}', 'F-10 CSS 规则保留字面（实际: ' . var_export($r['render'], true) . '）');

        // 真正的变量过滤器不回归
        $r = $this->renderInSubprocess('{$var|upper}', array('var' => 'abc'));
        $this->assertTrue($r['ok'] && $r['render'] === 'ABC', 'F-10 守卫：{$var|upper} 仍编译执行');
        $r = $this->renderInSubprocess('{$var|default:\'x\'}', array('var' => ''));
        $this->assertTrue($r['ok'] && $r['render'] === 'x', 'F-10 守卫：{$var|default} 仍编译执行');
    }

    // ==================== verify.php 29 条最小复现回归 ====================

    private function testVerifyPhpRepros()
    {
        $noSlash = rtrim($this->fixtureDir, '/');
        // 期望类型：lint = 编译成功且产物 php -l 通过；halt = 编译期拒绝；
        // render = 渲染输出等于期望值；deterministic = 两次编译逐字节一致
        $repros = array(
            array('v01', '<!--{for $i = 2; $i > 0; $i--}-->x<!--{/for}-->', 'lint', null, null),
            array('v02', '<!--{if}-->x<!--{/if}-->', 'halt', null, null),
            array('v03', '<!--{loop $items}-->x<!--{/loop}-->', 'halt', null, null),
            array('v04', '<!--{loop $items as}-->x<!--{/loop}-->', 'halt', null, null),
            array('v05', '<!--{if ($n > 0}-->x<!--{/if}-->', 'halt', null, null),
            array('v06', '<!--{if ()}-->x<!--{/if}-->', 'halt', null, null),
            array('v07', '<!--{for $i=0}-->x<!--{/for}-->', 'halt', null, null),
            array('v08', '<!--{foreach $items}-->x<!--{/foreach}-->', 'halt', null, null),
            array('v09', '<!--{when "}-->x<!--{end-when}-->', 'halt', null, null),
            array('v10', '{$ }', 'halt', null, null),
            array('v11', '{$a b}', 'halt', null, null),
            array('v12', '{$--}', 'halt', null, null),
            array('v13', "{\$\n#x}", 'halt', null, null),
            array('v14', '{${PHP_VERSION}}', 'halt', null, null),
            array('v15', '{$var|default|default:\'x\'}', 'lint', null, null),
            array('v16', 'p{color|upper}', 'render', 'p{color|upper}', null),
            array('v17', 'A{a|default}B', 'render', 'A{a|default}B', null),
            array('v18', '<!--{break}-->', 'halt', null, null),
            array('v19', '<!--{continue}-->', 'halt', null, null),
            array('v20', 'A<!--{cache key="k"}-->x<!--{/cache}-->B', 'deterministic', null, null),
            array('v21', '<!--{cache key="k"}--><!--{/cache}-->', 'deterministic', null, null),
            array('v22', '<!--{extends parent.htm}--><!--{block name="title"}-->Q<!--{/block}-->', 'lint', null, $noSlash),
            array('v23', '<!--{extends parent.htm}--><!--{block name="title"}-->Q<!--{/block}-->', 'lint', null, $this->fixtureDir),
            array('v24', '<!--{include raw.php}-->', 'lint', null, $noSlash),
            array('v25', '<!--{include raw.php}-->', 'lint', null, $this->fixtureDir),
            array('v26', '<!--{/if}-->', 'halt', null, null),
            array('v27', '<!--{custom-loop $items as $i}-->x', 'halt', null, null),
            array('v28', '<!--{extends parent.htm}-->' . str_repeat('<!--x-->', 16), 'lint', null, $this->fixtureDir),
            array('v29', '<!--{extends parent.htm}-->' . str_repeat('<!--x-->', 15), 'lint', null, $this->fixtureDir),
        );
        foreach ($repros as $rp) {
            list($id, $tpl, $expect, $expectValue, $tplDir) = $rp;
            if ($expect === 'lint') {
                $r = $this->compileInSubprocess($tpl, $tplDir);
                $ok = $r['ok'] && $this->lintProduct($r['product']);
                $this->assertTrue($ok, "复现 {$id}：编译 + php -l 通过");
            } elseif ($expect === 'halt') {
                $r = $this->compileInSubprocess($tpl, $tplDir);
                $this->assertTrue(!$r['ok'], "复现 {$id}：编译期明确 halt");
            } elseif ($expect === 'render') {
                $r = $this->renderInSubprocess($tpl, array(), $tplDir);
                $this->assertTrue($r['ok'] && $r['render'] === $expectValue, "复现 {$id}：渲染输出符合预期");
            } elseif ($expect === 'deterministic') {
                // 同配置两次编译（产物含片段缓存运行期路径，缓存目录必须一致）
                $sameCache = sys_get_temp_dir() . '/zpte_fuzzfix_det_' . uniqid() . '/';
                $r1 = $this->compileInSubprocess($tpl, $tplDir, array(), $sameCache);
                $r2 = $this->compileInSubprocess($tpl, $tplDir, array(), $sameCache);
                $this->assertTrue($r1['ok'] && $r2['ok'] && $r1['product'] === $r2['product'], "复现 {$id}：两次编译产物逐字节一致");
            }
        }
    }
}

$test = new FuzzCorrectnessTest();
exit($test->run() ? 0 : 1);
