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

        // ================================================================
        // 6~11. 其余内置块级/单行指令插件的契约 v2 全量核实（v1.16.0 迁移任务）
        //
        // 逐插件核实结论（探针实验 + 实现走读，全部固化为本组断言）：
        //   - when/else-when/end-when：单行"边界重写型"指令（handler 只返回
        //     heredoc 开/闭边界，第一参恒为空——不消费 content），块内内容由
        //     heredoc 接管契约 + 单行后置替换天然完整可用 → 迁移无收益，跳过
        //   - fragment-cache（cache）：无 registerDirective——预处理/后处理
        //     函数钩子（zte_preprocess_fragment_cache / zte_postprocess_
        //     fragment_cache），契约 v2 机制（registerDirective 第四参）不适用 → 跳过
        //   - debug-info / date-format / seo_meta / seo_og / seo_jsonld：
        //     单行指令，handler 均不消费 content → 迁移无收益，跳过
        //   - template-inheritance（block/parent）：before 位置（引擎强制
        //     降级 v1）且 handler 不消费 content → 跳过
        // 本组断言锁定上述插件的"嵌套 + 输出指令完整可用"行为基线——
        // 证明跳过决策的依据（行为本已完整，迁移只会引入无收益的边界改造风险）
        // ================================================================

        // 6. when 嵌套在 custom-loop（契约 v2 块级插件）内 + 循环体内输出指令：
        //    正/反两态数据——when 的边界重写发生在 v2 分段直出的产物上，
        //    变量值必须完整输出（handler 不消费 content 的天然可用性）
        $r = $this->renderWithPlugins(array(
            __DIR__ . '/../plugins/custom-loop.php',
            __DIR__ . '/../plugins/when-directive.php',
        ), 'cv2_w6.htm',
            'A[<!--{custom-loop $rows as $r}-->W[<!--{when $r["ok"]}-->YES:{$r["name"]}<!--{end-when}-->]<!--{/custom-loop}-->]',
            array('rows' => array(
                array('ok' => true, 'name' => 'n1'),
                array('ok' => false, 'name' => 'n2'),
                array('ok' => true, 'name' => 'n3'),
            )));
        $this->assertTrue($r['exit'] === 0, 'when 嵌套 custom-loop（v2）内零 fatal', 'stderr: ' . substr($r['err'], 0, 200));
        $this->assertTrue(strpos($r['out'], 'YES:n1') !== false && strpos($r['out'], 'YES:n3') !== false,
            'when 块内输出指令变量值完整输出（on 态两行）', '实际: ' . substr($r['out'], 0, 250));
        $this->assertTrue(strpos($r['out'], 'YES:n2') === false,
            'when 块 off 态零输出（条件语义保持）', '实际: ' . substr($r['out'], 0, 250));
        $this->assertTrue(strpos($r['out'], '<!--{when') === false && strpos($r['out'], '<!--{custom-loop') === false
            && strpos($r['out'], 'end-when') === false,
            'when 嵌套形态无标签字面泄漏', '实际: ' . substr($r['out'], 0, 250));

        // 7. when 嵌套 when（语义允许：单行边界重写天然支持嵌套 if 结构）两态
        $tplW7 = 'X[<!--{when $a}-->a-on<!--{when $b}-->b-on<!--{end-when}-->a-tail<!--{end-when}-->]';
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w7a.htm', $tplW7, array('a' => true, 'b' => true));
        $this->assertTrue($r['exit'] === 0 && strpos($r['out'], 'X[a-onb-ona-tail]') !== false,
            'when 嵌套 when 双开态完整输出', '实际: exit=' . $r['exit'] . ' out: ' . substr($r['out'], 0, 200));
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w7b.htm', $tplW7, array('a' => true, 'b' => false));
        $this->assertTrue(strpos($r['out'], 'X[a-ona-tail]') !== false,
            'when 嵌套 when 内层 off 态（外层保持）', '实际: ' . substr($r['out'], 0, 200));
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w7c.htm', $tplW7, array('a' => false, 'b' => true));
        $this->assertTrue(strpos($r['out'], 'X[]') !== false,
            'when 嵌套 when 外层 off 态（整块零输出）', '实际: ' . substr($r['out'], 0, 200));

        // 8. when 与内置 if 交叉（双向）——边界重写与核心编译产物的 heredoc 接管平衡
        $tplW8a = 'X[<!--{when $a}-->won<!--{if $b}-->ifon<!--{else}-->ifoff<!--{/if}-->wtail<!--{end-when}-->]';
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8a.htm', $tplW8a, array('a' => true, 'b' => true));
        $this->assertTrue($r['exit'] === 0 && strpos($r['out'], 'X[wonifonwtail]') !== false,
            'when>内置 if 交叉（双开）产物语法与语义正确', '实际: exit=' . $r['exit'] . ' out: ' . substr($r['out'], 0, 200));
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8b.htm', $tplW8a, array('a' => true, 'b' => false));
        $this->assertTrue(strpos($r['out'], 'X[wonifoffwtail]') !== false,
            'when>内置 if 交叉（内层 else 分支）', '实际: ' . substr($r['out'], 0, 200));
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8c.htm', $tplW8a, array('a' => false, 'b' => true));
        $this->assertTrue(strpos($r['out'], 'X[]') !== false,
            'when>内置 if 交叉（when off 整块零输出）', '实际: ' . substr($r['out'], 0, 200));
        $tplW8b = 'Y[<!--{if $a}-->ion<!--{when $b}-->won<!--{end-when}-->itail<!--{else}-->ioff<!--{/if}-->]';
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8d.htm', $tplW8b, array('a' => true, 'b' => false));
        $this->assertTrue($r['exit'] === 0 && strpos($r['out'], 'Y[ionitail]') !== false,
            '内置 if>when 交叉（when off，if 主体保持）', '实际: exit=' . $r['exit'] . ' out: ' . substr($r['out'], 0, 200));
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8e.htm', $tplW8b, array('a' => false, 'b' => true));
        $this->assertTrue(strpos($r['out'], 'Y[ioff]') !== false,
            '内置 if>when 交叉（if else 分支）', '实际: ' . substr($r['out'], 0, 200));

        // 8b. else-when 分支链 + 块内输出指令（三态覆盖 when/else-when/end-when 全家族）
        $tplW8f = 'G[<!--{when $s >= 90}-->A{$g}<!--{else-when $s >= 60}-->B{$g}<!--{else-when}-->C{$g}<!--{end-when}-->]';
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8f.htm', $tplW8f, array('s' => 95, 'g' => 'G1'));
        $this->assertTrue($r['exit'] === 0 && strpos($r['out'], 'G[AG1]') !== false,
            'else-when 链首态（when 命中）+ 块内输出指令', '实际: exit=' . $r['exit'] . ' out: ' . substr($r['out'], 0, 200));
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8g.htm', $tplW8f, array('s' => 70, 'g' => 'G2'));
        $this->assertTrue(strpos($r['out'], 'G[BG2]') !== false,
            'else-when 链中态（else-when 命中）+ 块内输出指令', '实际: ' . substr($r['out'], 0, 200));
        $r = $this->renderWithPlugins(array(__DIR__ . '/../plugins/when-directive.php'),
            'cv2_w8h.htm', $tplW8f, array('s' => 30, 'g' => 'G3'));
        $this->assertTrue(strpos($r['out'], 'G[CG3]') !== false,
            'else-when 链尾态（裸 else-when 命中）+ 块内输出指令', '实际: ' . substr($r['out'], 0, 200));

        // 9. 插件加载顺序反置（when 先于 custom-loop 注册 → when 先处理）：
        //    when 的边界重写先撕开产物，custom-loop（v2）后处理时 content
        //    分段解析（segmentArtifactContent）正确切分已重写的 PHP 段——
        //    v1 直拼契约下此顺序会文本化失效，v2 分段天然健壮
        $r = $this->renderWithPlugins(array(
            __DIR__ . '/../plugins/when-directive.php',
            __DIR__ . '/../plugins/custom-loop.php',
        ), 'cv2_w9.htm',
            'A[<!--{custom-loop $rows as $r}-->W[<!--{when $r["ok"]}-->YES:{$r["name"]}<!--{end-when}-->]<!--{/custom-loop}-->]',
            array('rows' => array(
                array('ok' => true, 'name' => 'n1'),
                array('ok' => false, 'name' => 'n2'),
            )));
        $this->assertTrue($r['exit'] === 0, '反置加载顺序零 fatal', 'stderr: ' . substr($r['err'], 0, 200));
        $this->assertTrue(strpos($r['out'], 'YES:n1') !== false && strpos($r['out'], 'YES:n2') === false,
            '反置加载顺序（when 先处理）嵌套输出指令依然完整（v2 分段健壮性）', '实际: ' . substr($r['out'], 0, 250));

        // 10. fragment-cache（cache）与契约 v2 共存：cache 块内嵌 custom-loop（v2）
        //     + 输出指令——cache 是预处理/后处理函数钩子（机制外），块内容经
        //     递归 parse 完整编译，miss（回源渲染）与 hit（缓存回放）两态输出一致
        $tplW10 = 'C[<!--{cache key="cv2_co" time="3600"}--><!--{custom-loop $rows as $r}--><i>{$r}</i><!--{/custom-loop}--><!--{/cache}-->]';
        $varsW10 = array('rows' => array('r1', 'r2'));
        $r = $this->renderWithPlugins(array(
            __DIR__ . '/../plugins/custom-loop.php',
            __DIR__ . '/../plugins/fragment-cache.php',
        ), 'cv2_w10.htm', $tplW10, $varsW10, 2);
        $this->assertTrue($r['exit'] === 0, 'cache 内嵌 custom-loop（v2）零 fatal', 'stderr: ' . substr($r['err'], 0, 300));
        $this->assertTrue(strpos($r['out'], 'C[<i>r1</i><i>r2</i>]') !== false
            && substr_count($r['out'], 'C[<i>r1</i><i>r2</i>]') === 2,
            'cache 内嵌 v2 循环 + 输出指令：miss/hit 两态输出一致且完整', '实际: ' . substr($r['out'], 0, 300));

        // 10b. cache 内嵌 when + 输出指令（机制外插件与单行指令共存，两态一致）
        $tplW10b = 'D[<!--{cache key="cv2_co2" time="3600"}--><!--{when $flag}-->F{$n}<!--{end-when}--><!--{/cache}-->]';
        $r = $this->renderWithPlugins(array(
            __DIR__ . '/../plugins/when-directive.php',
            __DIR__ . '/../plugins/fragment-cache.php',
        ), 'cv2_w10b.htm', $tplW10b, array('flag' => true, 'n' => 'NN'), 2);
        $this->assertTrue($r['exit'] === 0 && substr_count($r['out'], 'D[FNN]') === 2,
            'cache 内嵌 when + 输出指令：miss/hit 两态输出一致', '实际: exit=' . $r['exit'] . ' out: ' . substr($r['out'], 0, 300));

        return $this->summary('块级插件契约 v2 测试');
    }

    /**
     * 子进程渲染模板（可控插件加载顺序与渲染次数）
     *
     * 契约 v2 全量核实用（用例 6~10）：子进程隔离（产物语法错误在 PHP 5.6
     * 下是不可捕获的 fatal，进程内渲染会终止套件）；插件按 $requires 顺序
     * require——注册顺序即 parsePlugins 的指令处理顺序，用例 9 依赖反置。
     * 同一子进程内连渲 $renders 次（各自 echo 输出）——cache 命中/未命中
     * 两态对照（miss 渲染写缓存 → hit 回放缓存）。
     *
     * @param array $requires 依次 require 的插件文件绝对路径列表
     * @param string $tplName 模板文件名
     * @param string $tplContent 模板内容
     * @param array $vars 模板变量
     * @param int $renders 渲染次数（默认 1；cache 两态对照传 2）
     * @return array array('out' => stdout, 'err' => stderr, 'exit' => 退出码)
     */
    private function renderWithPlugins(array $requires, $tplName, $tplContent, array $vars = array(), $renders = 1)
    {
        $root = self::makeRoot('zte_cv2w_');
        self::writeTemplate($root, $tplName, $tplContent);
        $code = self::bootstrapCode($root);
        foreach ($requires as $pluginFile) {
            $code .= "require_once " . var_export($pluginFile, true) . ";\n";
        }
        $outCall = '$out = Zandy_Template::outString(' . var_export($tplName, true)
            . ', ' . var_export($root . 'tpl/', true) . ', ' . var_export($root . 'cache/', true)
            . ", false, " . var_export($vars, true) . ");\necho \$out;";
        // 连渲 $renders 次：每次独立渲染（第二次起走片段缓存命中路径）
        $code .= str_repeat($outCall . "\n", max(1, (int)$renders));
        $script = tempnam(sys_get_temp_dir(), 'zte_cv2w_run_') . '.php';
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
        return array('out' => $stdout, 'err' => $stderr, 'exit' => $exit);
    }
}

$t = new ContractV2Test();
$ok = $t->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
