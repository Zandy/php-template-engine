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

class StructureScannerTest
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
        $testFile = sys_get_temp_dir() . '/zte_scan_' . uniqid() . '.php';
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

        echo "\n===== 结构扫描器测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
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
        $this->assert(self::parsedOk($out), '配对正确的混合模板（if/loop/foreach/for/switch/php）照常编译');
    }

    /** 未闭合指令：今天按字面渲染静默通过，应改为编译期 halt */
    private function testUnterminatedDirectiveHalts()
    {
        $t = '<!--{if $a';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '未闭合') !== false;
        $this->assert($ok, '未闭合指令编译期 halt 且提示"未闭合"（旧行为：字面渲染静默通过）');
    }

    /** 诊断必须精确到模板行号 */
    private function testUnterminatedDirectiveLineAccuracy()
    {
        $t = '<div>第一行</div>' . "\n" . '<div>第二行</div>' . "\n" . '<!--{loop $items AS $v';
        $out = self::parseInSubprocess($t);
        $ok = !self::parsedOk($out) && strpos($out, '第 3 行') !== false;
        $this->assert($ok, '未闭合指令的诊断报出模板行号（第 3 行）');
    }
}

$test = new StructureScannerTest();
$ok = $test->run();
exit($ok ? 0 : 1);
