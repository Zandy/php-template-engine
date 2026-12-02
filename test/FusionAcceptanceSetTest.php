<?php
/**
 * 融合接受集测试（v1.17.0 诊断融合前置——阶段 3 特征测试组 2）
 *
 * 目的：固化「接受/拒绝集合」——合法模板集合必须全部编译通过、
 * 非法模板集合必须全部编译期拦截。诊断单遍融合改变的是多错误模板的
 * 「首错选择」（设计文档行为契约第 2 条），但**接受/拒绝集合必须不变**
 * ——这是比消息对照更根本的回归保护（消息逐字由金样测试组 1 守护）。
 *
 * 非法集合仅收录「现行 halt」形态——注意两个设计内放行形态不收录：
 *   - <!--{break 2}--> 块外：body !== 指令名，F-06 按字面保留（设计内）
 *   - 重复 case：源码只查重复 default/break-default（设计内，非缺陷）
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class FusionAcceptanceSetTest extends TestKit
{
    /** 子进程 parse：halt 隔离。返回 true=编译通过。$off=true 时子进程内关闭校验 */
    private static function parses($template, $off = false)
    {
        $baseDir = dirname(__DIR__);
        $offCode = $off ? 'Zandy_Template::setValidationEnabled(false);' . "\n" : '';
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            // 开关必须在子进程内设置——父进程状态不跨进程传递（v1.17 off 路径测试）
            . $offCode
            . 'ob_start();' . "\n"
            . 'Zandy_Template::parse(' . var_export($template, true) . ");\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK";' . "\n";
        $testFile = sys_get_temp_dir() . '/zte_acc_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output, $rc);
        @unlink($testFile);
        return $rc === 0 && in_array('PARSE_OK', $output, true);
    }

    public function run()
    {
        $n = 0;

        // ---------- 合法集合：全部必须编译通过 ----------
        $valid = array(
            'if 独立' => '<!--{if $a}-->X<!--{/if}-->',
            'if-elseif-else 链' => '<!--{if $a}-->X<!--{elseif $b}-->Y<!--{else}-->Z<!--{/if}-->',
            'loop 含 break/continue' => '<!--{loop $items AS $it}--><!--{if $it}--><!--{continue}--><!--{/if}--><!--{break}--><!--{/loop}-->',
            'foreach 独立' => '<!--{foreach $items AS $it}-->X<!--{/foreach}-->',
            'for 独立' => '<!--{for $ix = 0; $ix < 2; $ix++}-->X<!--{/for}-->',
            'switch break-default 链（规范形态，BasicFeaturesTest:504 同款）' => '<!--{switch $a}--><!--{case 1}-->X<!--{break-case 1}--><!--{case 2}-->Y<!--{break-case 2}--><!--{break-default}-->默认<!--{/switch}-->',
            'switch 独立 default 收尾' => '<!--{switch $a}--><!--{case 1}-->X<!--{break-case 1}--><!--{default}-->Z<!--{/switch}-->',
            'switch 裸 break-case（=break-default 语义，单次合法）' => '<!--{switch $a}--><!--{case 1}-->X<!--{break-case}--><!--{/switch}-->',
            'loop-else 规范' => '<!--{loop $items AS $it}-->X<!--{loop-else}-->空<!--{/loop}-->',
            'foreach-else 规范' => '<!--{foreach $items AS $it}-->X<!--{foreach-else}-->空<!--{/foreach}-->',
            'for-else 规范' => '<!--{for $ix = 0; $ix < 2; $ix++}-->X<!--{for-else}-->完<!--{/for}-->',
            'if 嵌 loop 嵌 if（后开先闭）' => '<!--{if $a}--><!--{loop $items AS $it}--><!--{if $it}-->X<!--{/if}--><!--{/loop}--><!--{/if}-->',
            'php 块' => '<!--{php}-->echo 1;<!--{/php}-->',
            'literal 块' => '<!--{literal}--><!--{if $a}--><!--{/literal}-->',
            'autoescape js 块' => '<!--{autoescape js}-->{$v}<!--{/autoescape}-->',
            'autoescape html 块' => '<!--{autoescape html}-->{$v}<!--{/autoescape}-->',
            'break 2 形态（F-06 字面保留，设计内放行）' => '<!--{loop $items AS $it}--><!--{break 2}--><!--{/loop}-->',
            '跨家族三层规范嵌套' => '<!--{loop $items AS $it}--><!--{if $a}--><!--{switch $b}--><!--{case 1}-->X<!--{break-case}--><!--{/switch}--><!--{/if}--><!--{/loop}-->',
            'trans count 合法表达式' => '<!--{trans key="k" count="n-1"}-->X<!--{/trans}-->',
            // Kimi 复核补录高危形态（两审建议）
            '嵌套 switch 帧隔离（defaultSeen 不跨帧）' => '<!--{switch $a}--><!--{case 1}--><!--{switch $b}--><!--{default}-->Y<!--{/switch}--><!--{default}-->Z<!--{/switch}-->',
            'php 块内伪闭合（原始文本不参与校验）' => '<!--{php}--><!--{/if}--><!--{/php}-->',
            'autoescape 嵌套' => '<!--{autoescape js}--><!--{autoescape html}-->{$v}<!--{/autoescape}--><!--{/autoescape}-->',
            '保留名前缀指令（breakfast 非保留名）' => '<!--{breakfast}-->X',
        );
        foreach ($valid as $name => $tpl) {
            $this->assertTrue($this->parses($tpl), '合法集必须通过：' . $name);
            $n++;
        }

        // ---------- 非法集合：全部必须编译期拦截 ----------
        $invalid = array(
            '多余闭合' => '<!--{/if}-->',
            '交错 if-loop' => '<!--{if $a}--><!--{/loop}-->',
            '交错 autoescape-if' => '<!--{autoescape js}--><!--{/if}-->',
            '交错 php（php 块闭合后再交错）' => '<!--{if $a}--><!--{php}-->echo 1;<!--{/php}--><!--{/loop}-->',
            '裸 else' => '<!--{else}-->',
            '裸 elseif' => '<!--{elseif $b}-->',
            '循环内裸 else' => '<!--{loop $items AS $it}--><!--{else}--><!--{/loop}-->',
            'switch 内裸 else' => '<!--{switch $a}--><!--{else}--><!--{/switch}-->',
            '重复 else' => '<!--{if $a}--><!--{else}--><!--{else}--><!--{/if}-->',
            'elseif 在 else 后' => '<!--{if $a}--><!--{else}--><!--{elseif $b}--><!--{/if}-->',
            '裸 case' => '<!--{case 1}-->',
            'if 内裸 case' => '<!--{if $a}--><!--{case 1}--><!--{/if}-->',
            'loop 内裸 case' => '<!--{loop $items AS $it}--><!--{case 1}--><!--{/loop}-->',
            '重复 default' => '<!--{switch $a}--><!--{default}--><!--{default}--><!--{/switch}-->',
            '裸 break' => '<!--{break}-->',
            '裸 continue' => '<!--{continue}-->',
            'if 内裸 break' => '<!--{if $a}--><!--{break}--><!--{/if}-->',
            '裸 loop-else' => '<!--{loop-else}-->',
            'if 内 loop-else' => '<!--{if $a}--><!--{loop-else}--><!--{/if}-->',
            'loop 内 foreach-else' => '<!--{loop $items AS $it}--><!--{foreach-else}--><!--{/loop}-->',
            '重复 loop-else' => '<!--{loop $items AS $it}--><!--{loop-else}--><!--{loop-else}--><!--{/loop}-->',
            'EOF 未闭合 if' => '<!--{if $a}-->',
            'EOF 未闭合嵌套两块' => '<!--{if $a}--><!--{loop $items AS $it}-->',
            'EOF 未闭合 literal' => '<!--{literal}-->',
            'EOF 未闭合 autoescape' => '<!--{autoescape js}-->',
            'trans count 空串' => '<!--{trans key="k" count=""}-->X<!--{/trans}-->',
            // Kimi 复核补录：switchAwaiting 翻转形态（首错=内核，锁定于金样）
            'switch 内首输出前嵌 if（switchAwaiting 规则）' => '<!--{switch $a}--><!--{if $b}--><!--{break-case}--><!--{/if}--><!--{/switch}-->',
        );
        foreach ($invalid as $name => $tpl) {
            $this->assertFalse($this->parses($tpl), '非法集必须拦截：' . $name);
            $n++;
        }

        $this->summary('FusionAcceptanceSetTest（接受集 ' . $n . ' 例：合法 ' . count($valid) . ' + 非法 ' . count($invalid) . '）');
    }

    /**
     * enableValidation=false 路径显式测试（DeepSeek 复核 Minor-3 补录）
     *
     * 关闭校验 = 跳过循环顶内联结构检查与 EOF 检查（v1.17 融合的两处
     * 门控）——结构非法模板放行（产物运行期才暴露）。运行中切换的
     * 时序语义一并锁定（跨调用生效，M1 快照互不影响）。
     */
    public function runValidationOffPath()
    {
        $n = 0;
        $illegal = array(
            '多余闭合 off 放行' => '<!--{/if}-->',
            'EOF 未闭合 off 放行' => '<!--{if $a}-->',
            '交错嵌套 off 放行' => '<!--{if $a}--><!--{/loop}-->',
        );
        Zandy_Template::setValidationEnabled(false);
        foreach ($illegal as $name => $tpl) {
            $this->assertTrue($this->parses($tpl, true), '关闭校验必须放行：' . $name);
            $n++;
        }
        Zandy_Template::setValidationEnabled(true);
        foreach ($illegal as $name => $tpl) {
            $this->assertFalse($this->parses($tpl), '恢复校验必须拦截：' . $name);
            $n++;
        }
        $this->summary('FusionAcceptanceSetTest::runValidationOffPath（off 路径 ' . $n . ' 例）');
    }
}

$test = new FusionAcceptanceSetTest();
$test->run();
$test->runValidationOffPath();
TestKit::cleanupRoots();
exit(0);
