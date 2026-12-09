<?php
/**
 * 结构消息金样测试（v1.17.0 诊断融合前置——阶段 3 特征测试组 1）
 *
 * 目的：把 validateBlockStack 全部 15 条消息构造逐字固化（源码实测口径：
 * 8 块家族 / 11 类检查 / 15 条消息构造 / 8 个错误码）。诊断单遍融合把
 * 这些检查移植进编译循环——金样保证移植后报错文本逐字不变（比
 * StructureScannerTest 的 strpos 子串断言更强：这里精确匹配整行）。
 *
 * 覆盖：
 *   1. 15 条消息 × 精确触发模板 × 整行逐字匹配（halt 为 exit，走子进程）
 *   2. 行号准确性：多行模板 / CRLF 行尾 / 多行指令标签
 *   3. EOF 未闭合聚合消息：8 家族逐一 + 多块组合列出
 *   4. halt 退出码 255（告警链路守护）+ 首错翻转锁定（契约第 2 条）
 *
 * 编写守则：模板片段一律单引号拼接（双引号插值吃掉变量名 $ 前缀）。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class StructureMessageGoldenTest extends TestKit
{
    /**
     * 子进程执行 parse()（halt 会 exit(255)，必须隔离）。
     * 提取 echo 行（stdout）——error_log 行带「Zandy_Template halt: 」前缀，
     * 2>&1 合并后按行首「模板语法错误：」过滤即得产物诊断行。
     */
    private static function parseDiag($template)
    {
        $baseDir = dirname(__DIR__);
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . 'ob_start();' . "\n"
            . 'Zandy_Template::parse(' . var_export($template, true) . ");\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK";' . "\n";
        $testFile = sys_get_temp_dir() . '/zpte_gold_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output);
        @unlink($testFile);
        foreach ($output as $line) {
            if (strpos($line, '模板语法错误：') === 0) {
                return $line;
            }
            if ($line === 'PARSE_OK') {
                return 'PARSE_OK';
            }
        }
        return 'NO_DIAG: ' . implode(' | ', array_slice($output, 0, 3));
    }

    public function run()
    {
        $n = 0;
        // ---------- 15 条消息金样（顺序 = validateBlockStack 源码顺序） ----------
        $golden = array(
            // 1. 多余闭合（ZPTE102）
            array('<!--{/if}-->',
                "模板语法错误：多余的 '/if' 指令（第 1 行），没有对应的开启指令"),
            // 2. 交错嵌套（ZPTE103）
            array('<!--{if $a}--><!--{/loop}-->',
                "模板语法错误：交错嵌套——'/loop'（第 1 行）与最近未闭合的 'if'（第 1 行）不匹配，块嵌套必须后开先闭"),
            // 3. elseif/else 空栈（ZPTE104 系）
            array('<!--{else}-->',
                "模板语法错误：'else' 指令（第 1 行）必须在 'if' 块内"),
            // 4. else 落在循环栈顶（ZPTE105）
            array('<!--{loop $a AS $b}--><!--{else}--><!--{/loop}-->',
                "模板语法错误：'else' 指令（第 1 行）位于 'loop'（第 1 行）内——循环的空态分支应使用专用标记 loop-else/foreach-else/for-else；条件分支必须放在 'if' 块内"),
            // 5. else 挂非循环非 if 栈顶（ZPTE104 系）
            array('<!--{switch $a}--><!--{else}--><!--{/switch}-->',
                "模板语法错误：'else' 指令（第 1 行）必须在 'if' 块内（最近未闭合的是 'switch'，第 1 行）"),
            // 6. 同一 if 块重复 else（ZPTE104 系）
            array('<!--{if $a}--><!--{else}--><!--{else}--><!--{/if}-->',
                "模板语法错误：同一 if 块内重复的 'else'（第 1 行）"),
            // 7. elseif 在 else 之后（ZPTE104 系）
            array('<!--{if $a}--><!--{else}--><!--{elseif $b}--><!--{/if}-->',
                "模板语法错误：'elseif'（第 1 行）不得出现在 'else' 之后"),
            // 8. switch 中间指令空栈（ZPTE106 系）
            array('<!--{case 1}-->',
                "模板语法错误：'case' 指令（第 1 行）必须直接位于 'switch' 块内"),
            // 9. switch 中间指令非直接子块（ZPTE106 系）
            array('<!--{if $a}--><!--{case 1}--><!--{/if}-->',
                "模板语法错误：'case' 指令（第 1 行）必须是 'switch' 的直接子块（最近未闭合的是 'if'，第 1 行）"),
            // 10. 重复 default（ZPTE107）
            array('<!--{switch $a}--><!--{default}--><!--{default}--><!--{/switch}-->',
                "模板语法错误：同一 switch 块内重复的 'default'（第 1 行）"),
            // 11. break/continue 块外（ZPTE106 承载——F-06 仅校验 body===name 形态）
            array('<!--{break}-->',
                "模板语法错误：'break' 指令（第 1 行）必须位于 loop/foreach/for/switch 块内"),
            array('<!--{continue}-->',
                "模板语法错误：'continue' 指令（第 1 行）必须位于 loop/foreach/for/switch 块内"),
            // 12. 循环空态标记空栈（ZPTE100 系）
            array('<!--{loop-else}-->',
                "模板语法错误：'loop-else' 指令（第 1 行）必须直接位于 'loop' 块内"),
            // 13. 循环空态标记家族错（ZPTE100 系）
            array('<!--{if $a}--><!--{loop-else}--><!--{/if}-->',
                "模板语法错误：'loop-else' 指令（第 1 行）必须直接位于 'loop' 块内（最近未闭合的是 'if'，第 1 行）"),
            // 14. 同块重复 loop-else（ZPTE100 真身）
            array('<!--{loop $a AS $b}--><!--{loop-else}--><!--{loop-else}--><!--{/loop}-->',
                "模板语法错误：同一 'loop' 块内重复的 'loop-else'（第 1 行）"),
            // 15. EOF 未闭合（ZPTE101）单块
            array('<!--{if $a}-->',
                "模板语法错误：以下块指令未闭合（缺少对应的闭合标签）：'if'（第 1 行，缺少 /if）"),
            // 15b. EOF 未闭合多块聚合（列序 = 开启序）
            array('<!--{if $a}--><!--{loop $x AS $y}-->',
                "模板语法错误：以下块指令未闭合（缺少对应的闭合标签）：'if'（第 1 行，缺少 /if）、'loop'（第 1 行，缺少 /loop）"),
        );
        foreach ($golden as $i => $case) {
            $got = $this->parseDiag($case[0]);
            $this->assertEquals($case[1], $got, '金样 #' . ($i + 1) . ' 消息逐字：' . $case[0]);
            $n++;
        }

        // ---------- 行号准确性（LF 多行 / CRLF / 多行指令标签） ----------
        $lineCases = array(
            // LF 多行：违规指令在第 3 行
            array("X\nY\n<!--{/if}-->",
                "模板语法错误：多余的 '/if' 指令（第 3 行），没有对应的开启指令"),
            // CRLF 行尾：行号同样准确
            array("X\r\nY\r\n<!--{/if}-->",
                "模板语法错误：多余的 '/if' 指令（第 3 行），没有对应的开启指令"),
            // EOF 未闭合行号：开标签在第 3 行（\$a 转义——保持单一错误：
            // 未插值会让内核缺条件检查抢先，属行为契约第 2 条首错翻转类）
            array("X\nY\n<!--{if \$a}-->",
                "模板语法错误：以下块指令未闭合（缺少对应的闭合标签）：'if'（第 3 行，缺少 /if）"),
        );
        foreach ($lineCases as $i => $case) {
            $got = $this->parseDiag($case[0]);
            $this->assertEquals($case[1], $got, '行号金样 #' . ($i + 1));
            $n++;
        }

        // ---------- EOF 未闭合：8 家族逐一（openFamilies 全覆盖） ----------
        $families = array(
            array('if', '<!--{if $a}-->'),
            array('loop', '<!--{loop $a AS $b}-->'),
            array('foreach', '<!--{foreach $a AS $b}-->'),
            array('for', '<!--{for $ix = 0; $ix < 2; $ix++}-->'),
            array('switch', '<!--{switch $a}-->'),
            array('php', '<!--{php}-->'),
            array('literal', '<!--{literal}-->'),
            array('autoescape', '<!--{autoescape js}-->'),
        );
        foreach ($families as $f) {
            $got = $this->parseDiag($f[1]);
            $this->assertEquals(
                "模板语法错误：以下块指令未闭合（缺少对应的闭合标签）：'{$f[0]}'（第 1 行，缺少 /{$f[0]}）",
                $got,
                'EOF 未闭合家族：' . $f[0]
            );
            $n++;
        }

        // ---------- 多行指令标签行号（复核 Minor-1 补录） ----------
        // 违规闭合标签自身跨两行——行号归属第 2 行（标签收尾行）
        $got = $this->parseDiag("X\n<!--{/if\n}-->");
        $this->assertEquals("模板语法错误：多余的 '/if' 指令（第 2 行），没有对应的开启指令", $got, '多行指令标签行号归属');
        $n++;

        // ---------- halt 退出码锁定（复核 Minor-2 补录） ----------
        // halt($msg, true) = 告警邮件 + 503 + exit(255)——退出码回归即告警链路断裂
        $rcFile = sys_get_temp_dir() . '/zpte_gold_rc_' . uniqid() . '.php';
        file_put_contents($rcFile, '<?php chdir(' . var_export(dirname(__DIR__), true) . '); require ' . var_export(dirname(__DIR__) . '/Template.php', true) . '; Zandy_Template::parse(' . var_export('<!--{/if}-->', true) . ');');
        $junk = array();
        exec('php ' . escapeshellarg($rcFile) . ' 2>/dev/null', $junk, $haltRc);
        @unlink($rcFile);
        // Windows 适配（CI run 2316）：PHP Windows 的 exit(255) 经 cmd/shell
        // 语义映射为 1（POSIX 为 255）——告警链路守护的实质是「非 0 退出」，
        // 断言按平台分支（Windows: >=1 且非 0；POSIX: === 255）
        if (PHP_OS_FAMILY === 'Windows') {
            $this->assertTrue($haltRc >= 1, 'halt 退出码非 0（Windows 语义），实际 ' . $haltRc);
        } else {
            $this->assertTrue($haltRc === 255, 'halt 退出码 255（告警链路守护），实际 ' . $haltRc);
        }
        $n++;

        // ---------- 首错翻转锁定（v1.17 融合契约第 2 条——两审共同建议） ----------
        // I1：switchAwaiting 内核检查 vs 交错结构——融合后内核先触发
        //（锁定翻转后首错，防止未来检查重排无回归保护）
        $raw = $this->parseRaw('<!--{switch $a}--><!--{if $b}--><!--{break-case}--><!--{/if}--><!--{/switch}-->');
        $this->assertTrue(strpos($raw, 'switch 的第一个 case 之前不允许出现指令 if') !== false, '翻转锁定 I1：switchAwaiting 内核先触发');
        $n++;
        // L1：词法错误 vs 内核检查——融合后更早 token 的内核错误先触发
        //（旧架构词法 halt 压过一切；此为契约第三类翻转的固化证据）
        $got = $this->parseDiag("<!--{loop \$a}-->X<!--{/loop}-->\n<!--{if \$b");
        $this->assertTrue(strpos($got, "'loop' 指令参数无法解析") !== false, '翻转锁定 L1：内核参数检查先于词法未闭合');
        $n++;

        $this->summary('StructureMessageGoldenTest（结构消息金样 ' . $n . ' 例）');
    }

    /**
     * 子进程完整输出（无行过滤）——首错翻转锁定用（内核消息无
     * 「模板语法错误：」前缀，parseDiag 的行首过滤会漏）
     */
    private static function parseRaw($template)
    {
        $baseDir = dirname(__DIR__);
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . 'ob_start();' . "\n"
            . 'Zandy_Template::parse(' . var_export($template, true) . ");\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK";' . "\n";
        $testFile = sys_get_temp_dir() . '/zpte_goldraw_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output);
        @unlink($testFile);
        return implode("\n", $output);
    }
}

$test = new StructureMessageGoldenTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
