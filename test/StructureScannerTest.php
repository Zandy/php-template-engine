<?php
/**
 * 结构扫描器测试（解析现代化批次）
 *
 * 背景：旧结构校验用三个相互独立的栈分家族校验（if 家族 / loop 家族 /
 * switch 家族各扫一遍），跨家族交错结构（如 if→loop→/if→/loop）两边都判
 * "配对成功"，模板放行后产物 PHP 损坏。本文件先红后绿锁定结构扫描器的
 * 行为契约：
 *   1. 未闭合指令（<!--{ 后无 }-->）编译期 halt 且带模板行号
 *   2. 跨家族交错嵌套编译期拦截（双行号诊断）
 *   3. 顺序规则：elseif-after-else / loop 内裸 else / case 层级 / default 唯一
 *   4. 循环 else 挂靠：家族匹配与唯一定位
 *
 * 编写守则：模板片段一律单引号拼接（双引号插值吃掉变量名 $ 前缀）；
 * halt 会 die 的用例一律子进程验证。
 */
require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class StructureScannerTest extends TestKit
{
    /**
     * 子进程执行 parse()：halt 会 die()，必须隔离验证。
     * 返回子进程完整输出；parse 正常结束时输出以 PARSE_OK: 开头。
     */
    private static function parseInSubprocess($template)
    {
        $baseDir = dirname(__DIR__);
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$template = ' . var_export($template, true) . ";\n"
            . 'ob_start();' . "\n"
            . '$code = Zandy_Template::parse($template);' . "\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK:" . strlen($code);' . "\n";
        $testFile = sys_get_temp_dir() . '/zpte_scan_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        $returnCode = 0;
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output, $returnCode);
        @unlink($testFile);
        return implode("\n", $output);
    }

    /** 是否正常编译（未 halt） */
    private static function parsedOk($subprocessOutput)
    {
        return strpos($subprocessOutput, 'PARSE_OK:') !== false;
    }

    public function run()
    {
        $this->testValidMixedTemplateParses();
        $this->testUnterminatedDirectiveHalts();
        $this->testUnterminatedDirectiveLineAccuracy();
        $this->testCrossFamilyInterleavingHalts();
        $this->testProperNestingStillParses();
        $this->testLoneCloserHalts();
        $this->testUnclosedBlockAtEofHalts();
        $this->testFamilyMismatchPopHalts();
        $this->testElseifAfterElseHalts();
        $this->testBareElseInLoopTargetsLoopElse();
        $this->testCaseMustBeDirectChildOfSwitch();
        $this->testDuplicateDefaultHalts();
        $this->testLoopElseWrongFamilyHalts();
        $this->testLoopElseMustBeDirectChild();
        $this->testDuplicateLoopElseHalts();
        $this->testLoopElseWithNestedIfStillParses();
        $this->testForeachForElseGuards();
        $this->testValidationToggleBypassesScanner();
        $this->testCommentedOutDirectiveBlockParses();
        $this->testMultilineTagLineAccuracy();
        $this->testUppercaseInterleavingHalts();

        return $this->summary('结构扫描器测试');
    }

    /** 配对正确的混合模板（含全部块家族）必须照常编译 */
    private function testValidMixedTemplateParses()
    {
        $t = ''
            . '<!--{if $ok}-->A<!--{/if}-->'
            . '<!--{loop $items AS $k => $v}--><!--{if $v}-->B<!--{/if}--><!--{/loop}-->'
            . '<!--{foreach $items as $item}-->C<!--{/foreach}-->'
            . '<!--{for $i = 0; $i < 3; $i++}-->D<!--{/for}-->'
            . '<!--{switch $x}--><!--{case 1}-->E<!--{break-case 2}-->F<!--{default}-->G<!--{/switch}-->'
            . '<!--{php}-->echo 1;<!--{/php}-->';
        $out = self::parseInSubprocess($t);
        $this->assertTrue(self::parsedOk($out), '配对正确的混合模板（if/loop/foreach/for/switch/php）照常编译');
    }

    /** 未闭合指令：今天按字面渲染静默通过，应改为编译期 halt */
    private function testUnterminatedDirectiveHalts()
    {
        $t = '<!--{if $a';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '未闭合') !== false;
        $this->assertTrue($ok, '未闭合指令编译期 halt 且提示"未闭合"（旧行为：字面渲染静默通过）');
    }

    /** 诊断必须精确到模板行号 */
    private function testUnterminatedDirectiveLineAccuracy()
    {
        $t = '<div>第一行</div>' . "\n" . '<div>第二行</div>' . "\n" . '<!--{loop $items AS $v';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '第 3 行') !== false;
        $this->assertTrue($ok, '未闭合指令的诊断报出模板行号（第 3 行）');
    }

    /** 跨家族交错：/if 落在未闭合的 loop 之上——旧三栈校验两边都判配对成功，产物 PHP 损坏 */
    private function testCrossFamilyInterleavingHalts()
    {
        $t = '<!--{if $a}-->' . "\n" . '<!--{loop $b AS $v}-->' . "\n" . '<!--{/if}-->' . "\n" . '<!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '交错') !== false
            && strpos($out, '第 2 行') !== false && strpos($out, '第 3 行') !== false;
        $this->assertTrue($ok, '跨家族交错嵌套编译期拦截，诊断含开闭标签双行号（旧行为：放行后产物损坏）');
    }

    /** 红线守卫：先开后闭的正确嵌套必须照常编译 */
    private function testProperNestingStillParses()
    {
        $t = '<!--{if $a}-->' . "\n" . '<!--{loop $b AS $v}-->' . "\n" . '<!--{/loop}-->' . "\n" . '<!--{/if}-->';
        $out = self::parseInSubprocess($t);
        $this->assertTrue(self::parsedOk($out), '先开后闭的正确跨家族嵌套照常编译');
    }

    /** 多余的闭合标签（无可配对的开标签） */
    private function testLoneCloserHalts()
    {
        $t = '<p>正文</p><!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '多余的') !== false;
        $this->assertTrue($ok, '多余的闭合标签编译期 halt');
    }

    /** EOF 仍有未闭合的块指令 */
    private function testUnclosedBlockAtEofHalts()
    {
        $t = '<!--{if $a}-->内容到此结束';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '/if') !== false;
        $this->assertTrue($ok, 'EOF 未闭合的块指令 halt 并指出缺失的闭合标签');
    }

    /** 闭合标签与栈顶开标签家族不匹配 */
    private function testFamilyMismatchPopHalts()
    {
        $t = '<!--{loop $a AS $v}--><!--{/foreach}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '不匹配') !== false;
        $this->assertTrue($ok, '闭合标签与最近未闭合的开标签家族不匹配时 halt');
    }

    /** elseif 出现在 else 之后——旧校验放行，产物 if 链语义错乱 */
    private function testElseifAfterElseHalts()
    {
        $t = '<!--{if $a}-->A<!--{else}-->B<!--{elseif $c}-->C<!--{/if}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, 'elseif') !== false;
        $this->assertTrue($ok, 'else 之后的 elseif 编译期 halt（旧行为：放行）');
    }

    /** loop 内的裸 else——定向诊断：应使用 loop-else 专用标记 */
    private function testBareElseInLoopTargetsLoopElse()
    {
        $t = '<!--{loop $items AS $v}-->X<!--{else}-->E<!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, 'loop-else') !== false;
        $this->assertTrue($ok, 'loop 内的裸 else halt 并定向提示 loop-else（旧行为：产物乱嵌 if 链）');
    }

    /** case 必须是 switch 的直接子块（嵌在 if 里时产物是非法 PHP） */
    private function testCaseMustBeDirectChildOfSwitch()
    {
        $t = '<!--{switch $x}--><!--{if $y}--><!--{case 1}-->A<!--{/if}--><!--{/switch}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, 'case') !== false;
        $this->assertTrue($ok, 'case 脱离 switch 直接子块位置时编译期 halt');
    }

    /** 同一 switch 内重复 default */
    private function testDuplicateDefaultHalts()
    {
        $t = '<!--{switch $x}--><!--{default}-->A<!--{default}-->B<!--{/switch}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '重复') !== false;
        $this->assertTrue($ok, '同一 switch 内重复 default 编译期 halt');
    }

    /** 循环 else 家族不匹配：foreach-else 出现在 loop 内 */
    private function testLoopElseWrongFamilyHalts()
    {
        $t = '<!--{loop $a AS $v}-->X<!--{foreach-else}-->E<!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, 'foreach-else') !== false;
        $this->assertTrue($ok, '循环 else 家族不匹配（foreach-else 挂在 loop 上）编译期 halt');
    }

    /** loop-else 被块隔开（不是 loop 的直接子块） */
    private function testLoopElseMustBeDirectChild()
    {
        $t = '<!--{loop $a AS $v}--><!--{if $x}-->Y<!--{loop-else}-->E<!--{/if}--><!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '直接位于') !== false;
        $this->assertTrue($ok, 'loop-else 被 if 隔开（非直接子块）编译期 halt');
    }

    /** 同一 loop 内重复 loop-else */
    private function testDuplicateLoopElseHalts()
    {
        $t = '<!--{loop $a AS $v}-->A<!--{loop-else}-->E<!--{loop-else}-->F<!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '重复') !== false;
        $this->assertTrue($ok, '同一 loop 内重复 loop-else 编译期 halt');
    }

    /** 红线守卫（交叉矩阵契约）：loop-else 体含嵌套 if 必须照常编译 */
    private function testLoopElseWithNestedIfStillParses()
    {
        $t = '<!--{loop $empty AS $k => $v}-->X<!--{loop-else}--><!--{if true}-->Y<!--{/if}--><!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $this->assertTrue(self::parsedOk($out), 'loop-else 体含嵌套 if 结构合法、照常编译（交叉矩阵红线）');
    }

    /** 守卫：foreach-else / for-else 挂靠正确时照常编译 */
    private function testForeachForElseGuards()
    {
        $t1 = '<!--{foreach $items as $item}-->A<!--{foreach-else}-->E<!--{/foreach}-->';
        $t2 = '<!--{for $i = 0; $i < 3; $i++}-->B<!--{for-else}-->Z<!--{/for}-->';
        $ok = self::parsedOk(self::parseInSubprocess($t1)) && self::parsedOk(self::parseInSubprocess($t2));
        $this->assertTrue($ok, 'foreach-else / for-else 挂靠正确时照常编译');
    }

    /**
     * 守卫（行为契约）：setValidationEnabled(false) 必须完全绕过结构扫描
     * ——性能开关语义，扫描器挂在该开关之下
     */
    private function testValidationToggleBypassesScanner()
    {
        $baseDir = dirname(__DIR__);
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . 'Zandy_Template::setValidationEnabled(false);' . "\n"
            . '$template = ' . var_export('<!--{if $a', true) . ";\n"
            . 'ob_start();' . "\n"
            . '$code = Zandy_Template::parse($template);' . "\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK:" . strlen($code);' . "\n";
        $testFile = sys_get_temp_dir() . '/zpte_scan_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output);
        @unlink($testFile);
        $out = implode("\n", $output);
        $this->assertTrue(strpos($out, 'PARSE_OK:') !== false, 'setValidationEnabled(false) 完全绕过结构扫描（验证开关语义不变）');
    }

    /** 终审 Critical 修复回归：模板注释内配对完整的指令块必须照常编译（v1.7.2 合法模板类） */
    private function testCommentedOutDirectiveBlockParses()
    {
        $t = '<!--{* <!--{if $a}--> hi <!--{/if}--> *}-->OK';
        $out = self::parseInSubprocess($t);
        $this->assertTrue(self::parsedOk($out), '模板注释内注释掉的指令块照常编译（注释体对结构扫描不可见）');
    }

    /** 终审 Important 修复回归：多行指令标签体内的换行必须计入行号 */
    private function testMultilineTagLineAccuracy()
    {
        $t = '<!--{if $a' . "\n" . '&& $b}-->' . "\n" . 'X<!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '第 3 行') !== false;
        $this->assertTrue($ok, '多行指令标签之后的诊断行号精确（孤儿 /loop 在第 3 行）');
    }

    /**
     * 终审 Important 修复回归：大写指令名与流水线 /si 语义一致，纳入结构校验。
     *
     * 行为演进史（三层，测试随之演进）：
     *   融合前——诊断遍整流先跑，本模板首错=交错（大写开指令在内核
     *   因 body 前缀大小写敏感被误判缺条件，但诊断遍抢先）
     *   v1.17 融合后——首错翻转为内核「缺少条件表达式」（契约第 2 条）
     *   2026-12-03 body 前缀 /i 修复后——大写 IF 真正可用，内核假警报
     *   消失，本模板回归结构首错=交错（终态：大小写平权 + 结构校验照常）
     */
    private function testUppercaseInterleavingHalts()
    {
        // 大写闭指令：结构校验首错交错（融合前后一致）
        $t = '<!--{if $a}--><!--{loop $b AS $v}--><!--{/IF}--><!--{/loop}-->';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '不匹配') !== false;
        $this->assertTrue($ok, '大写闭指令（/IF）纳入块栈校验（流水线 /si 大小写不敏感）');

        // 大写开指令终态：缺条件假警报消失（body 前缀 /i 修复），
        // 模板结构本身交错 → 结构首错照常（大小写平权 + 结构校验并存）
        $t2 = '<!--{IF $a}--><!--{loop $b AS $v}--><!--{/IF}--><!--{/loop}-->';
        $out2 = self::parseInSubprocess($t2);
        $ok2 = !self::parsedOk($out2) && strpos($out2, '不匹配') !== false;
        $this->assertTrue($ok2, '大写开指令（IF）可用后，交错结构照常拦截（终态契约）');
    }
}

$test = new StructureScannerTest();
$ok = $test->run();
exit($ok ? 0 : 1);
