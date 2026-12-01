<?php
/**
 * 块级插件契约 v2 测试（v1.15.0，混合体分段形态）
 *
 * 背景：heredoc 接管契约（v1）下 handler 收"产物子串"——嵌套形态中内层
 * PHP 段被外层包裹文本化（循环结构正确但变量值不输出——见
 * NestedBlockPluginTest 用例 9 的锁定）。
 *
 * 契约 v2（本套件）：registerDirective 第四参 $options['contract'] = 2——
 * handler 第一参改收**分段数组**（[kind, content] 列表，kind ∈ {'t','p'}：
 * 't' 为文本段、'p' 为产物 PHP 段），由 handler 用
 * Zandy_Template::mixSegmentsToPhp() 拼接——文本段包 heredoc、PHP 段直出。
 * 嵌套 + 循环体内 {$var} 输出指令从此完全可用。
 *
 * 兼容性：contract 缺省 = v1（收字符串）——旧 handler/旧插件零破坏。
 */

require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/custom-loop.php';

class ContractV2Test extends TestKit
{
    public function run()
    {
        echo "=== 块级插件契约 v2（混合体分段） ===\n";

        // 1. mixSegmentsToPhp 辅助：text/php 交替拼接
        // p 段自带完整边界（End 前导 "\r\n" + PHP + Start 后缀）——解析器形态
        $mixed = array(
            array('t', "A"),
            array('p', "\r\nEOB; echo \$x; echo <<<EOB\r\n"),
            array('t', "B"),
        );
        $out = Zandy_Template::mixSegmentsToPhp($mixed, 'EOBX');
        $expect = "echo <<<EOBX\r\nA" . "\r\nEOB; echo \$x; echo <<<EOB\r\n" . "B" . "\r\nEOBX;";
        $this->assertEquals($expect, $out, 'mixSegmentsToPhp：首文本段补 Start、p 段直出、末文本段补 End');

        // 1b. 纯文本单段：Start + text + End
        $out1 = Zandy_Template::mixSegmentsToPhp(array(array('t', "X")), 'EOBX');
        $this->assertEquals("echo <<<EOBX\r\nX\r\nEOBX;", $out1, 'mixSegmentsToPhp 纯文本单段');

        // 1c. 空分段 → 空串
        $this->assertEquals('', Zandy_Template::mixSegmentsToPhp(array(), 'EOBX'), 'mixSegmentsToPhp 空分段');

        // 3. 契约 v2 handler 收分段数组（嵌套+输出指令场景正向断言）
        // 注册在子进程内执行；handler 将首次分段序列化到渲染输出供父进程断言
        $root = self::makeRoot('zte_cv2_');
        self::writeTemplate($root, 'v2.htm', 'OUT[<!--{v2-block}--><r>{$row["label"]}</r><!--{custom-loop $row as $cell}--><c>{$cell}</c><!--{/custom-loop}--><!--{/v2-block}-->]');
        $code = self::bootstrapCode($root);
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/custom-loop.php', true) . ";\n";
        $code .= "Zandy_Template::registerDirective('v2-block', function (\$segments, \$params, \$context) {\n"
            . "    \$body = Zandy_Template::mixSegmentsToPhp(\$segments, \$context['EOB']);\n"
            . "    \$arr = '\$rows';\n"
            . "    \$item = '\$row';\n"
            . "    return \"\\r\\n{\$context['EOB']};\\r\\nif (is_array({\$arr}) && count({\$arr}) > 0) { foreach({\$arr} as {\$item}) { \"\n"
            . "        . \$body . \"\\r\\n{\$context['EOB']};\\r\\n} } echo <<<{\$context['EOB']}\\r\\n\";\n"
            . "}, 'after', array('contract' => 2));\n";
        $code .= '$out = Zandy_Template::outString(' . var_export('v2.htm', true)
            . ', ' . var_export($root . 'tpl/', true) . ', ' . var_export($root . 'cache/', true)
            . ", false, " . var_export(array('rows' => array(array('label' => 'L1', 'c' => 'x1'), array('label' => 'L2', 'c' => 'y1'))), true) . ");\n";
        $code .= 'echo "OUT[" . $out . "]";';
        $script = tempnam(sys_get_temp_dir(), 'zte_cv2_run_') . '.php';
        file_put_contents($script, "<?php\n" . $code);
        $descriptors = array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
        $proc = proc_open('php ' . escapeshellarg($script), $descriptors, $pipes);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        @unlink($script);

        // 正向断言：外层与内层的输出指令全部生效（变量值出现）
        $this->assertTrue($exit === 0, '契约 v2 嵌套+输出指令子进程零 fatal', 'stderr: ' . substr($stderr, 0, 200));
        $this->assertTrue(strpos($stdout, 'L1') !== false && strpos($stdout, 'L2') !== false,
            '外层循环体 {$row["label"]} 变量值输出（heredoc 文本化已解）', '实际: ' . substr($stdout, 0, 200));
        $this->assertTrue(strpos($stdout, 'x1') !== false && strpos($stdout, 'y1') !== false,
            '内层嵌套循环体 {$cell} 变量值输出', '实际: ' . substr($stdout, 0, 300));
        $this->assertTrue(strpos($stdout, 'Array to string') === false,
            '测试数据全标量（无 Array 转换噪声）');
        $this->assertTrue(strpos($stdout, '<!--{v2-block}-->') === false && strpos($stdout, '<!--{custom-loop') === false,
            '契约 v2 嵌套无标签字面泄漏', '实际: ' . substr($stdout, 0, 300));

        // 3b. 分段结构断言：子进程形态（与用例 3 同构——SIG 经 handler 返回值
        // 嵌入渲染输出，跨进程回传分段数据）
        $root3 = self::makeRoot('zte_cv2s_');
        self::writeTemplate($root3, 'sig.htm', '<!--{v2-sig}-->T1<!--{/v2-sig}-->');
        $code3 = self::bootstrapCode($root3);
        $code3 .= "Zandy_Template::registerDirective('v2-sig', function (\$segments, \$params, \$context) {\n"
            . "    return 'SIG' . json_encode(\$segments) . 'SIGEND';\n"
            . "}, 'after', array('contract' => 2));\n";
        $code3 .= '$out = Zandy_Template::outString(' . var_export('sig.htm', true)
            . ', ' . var_export($root3 . 'tpl/', true) . ', ' . var_export($root3 . 'cache/', true) . ");\n";
        $code3 .= 'echo "OUT[" . $out . "]";';
        $script3 = tempnam(sys_get_temp_dir(), 'zte_cv2s_run_') . '.php';
        file_put_contents($script3, "<?php\n" . $code3);
        $lines3 = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script3) . ' 2>&1', $lines3);
        @unlink($script3);
        $out3 = implode("\n", $lines3);
        $sigPos = strpos($out3, 'SIG');
        $sigEnd = strpos($out3, 'SIGEND');
        $this->assertTrue($sigPos !== false && $sigEnd !== false && $sigEnd > $sigPos,
            '契约 v2 handler 被调用（SIG 标记存在）', '实际: ' . substr($out3, 0, 200));
        $seenSegments = ($sigPos !== false && $sigEnd !== false)
            ? json_decode(substr($out3, $sigPos + 3, $sigEnd - $sigPos - 3), true) : null;
        $this->assertTrue(is_array($seenSegments) && count($seenSegments) >= 1,
            '契约 v2 handler 收分段数组（非空）', '实际: ' . var_export($seenSegments, true));
        $kinds = array();
        foreach ((array)$seenSegments as $seg) {
            $kinds[] = $seg[0];
        }
        $this->assertTrue(in_array('t', $kinds, true),
            '分段含文本段(t)', 'kinds: ' . implode(',', $kinds));
        $this->assertTrue(strpos($out3, 'T1') !== false, '渲染输出含模板文本 T1');

        // 4. 旧契约回归：contract 缺省 handler 仍收字符串（子进程形态）
        $root2 = self::makeRoot('zte_cv2b_');
        self::writeTemplate($root2, 'v1.htm', '<!--{v1-contract}-->BODY<!--{/v1-contract}-->');
        $code2 = self::bootstrapCode($root2);
        $code2 .= "Zandy_Template::registerDirective('v1-contract', function (\$content, \$params, \$context) {\n"
            . "    return 'V1TYPE[' . gettype(\$content) . ']VAL[' . \$content . ']';\n"
            . "}, 'after');\n";
        $code2 .= '$out = Zandy_Template::outString(' . var_export('v1.htm', true)
            . ', ' . var_export($root2 . 'tpl/', true) . ', ' . var_export($root2 . 'cache/', true) . ");\n";
        $code2 .= 'echo "OUT[" . $out . "]";';
        $script2 = tempnam(sys_get_temp_dir(), 'zte_cv2b_run_') . '.php';
        file_put_contents($script2, "<?php\n" . $code2);
        $lines2 = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script2) . ' 2>&1', $lines2);
        @unlink($script2);
        $out2 = implode("\n", $lines2);
        $this->assertTrue(strpos($out2, 'V1TYPE[string]') !== false && strpos($out2, 'VAL[BODY]') !== false,
            '旧契约（无 contract 选项）handler 仍收字符串——零破坏', '实际: ' . substr($out2, 0, 250));

        // 5. contract=2 + before 位置：降级 v1 并告警（before 的 content 是源模板文本无 PHP 段，v2 无意义）
        $warned = false;
        set_error_handler(function ($no, $str) use (&$warned) {
            if (strpos($str, 'contract=2') !== false) {
                $warned = true;
            }
            return false;
        });
        Zandy_Template::registerDirective('v2-before', function ($content) {
            return '';
        }, 'before', array('contract' => 2));
        restore_error_handler();
        $this->assertTrue($warned, 'contract=2 + before 位置触发告警并降级 v1');

        return $this->summary('块级插件契约 v2 测试');
    }
}

$t = new ContractV2Test();
$ok = $t->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
