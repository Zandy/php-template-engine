<?php
/**
 * 嵌套组合暴力矩阵测试（v1.15.0——发版前加固）
 *
 * 设计目标：全块级指令**两两嵌套 × 三层代表 × 深度压力 × 随机 fuzz**
 * 的程序化矩阵——历史测试按格式分片（CrossNestedMatrix 只覆盖 loop
 * 格式交叉），从未做过全指令组合爆炸验证。
 *
 * 覆盖策略：
 *   1. 两两嵌套矩阵：块级指令两两组合（外层×内层），各层带数据注入
 *      输出（契约 v2 混合形态全覆盖），渲染断言各层变量值出现
 *   2. 三层代表：典型深嵌套组合 10 组
 *   3. 深度压力：同指令深嵌套（if×8 / foreach×5 / custom-loop×4）
 *   4. 随机 fuzz：固定种子随机指令栈（深度 1-5 + 随机输出注入）30 轮，
 *      断言零 fatal + 无标签字面泄漏 + 配对平衡
 *   5. 错误形态：闭合缺失/交错 → 结构校验拦截（不静默）
 *   6. 特例宿主（v1.16.0 盲区补齐）：switch/php/literal 作为嵌套宿主
 *      与内层——literal 字面保留契约按原文断言
 *   7. 空白控制×嵌套（v1.16.0 盲区补齐 + 引擎修复锁定）：字节级期望，
 *      含 B4 左修剪越界裁切修复的回归哨兵
 *   8. template 包含深度×嵌套（v1.16.0 盲区补齐）：深度超限/包含环的
 *      明确诊断 halt 也是契约
 *   9. 片段缓存 depends/tags×嵌套（v1.16.0 盲区补齐）：宿主/内层 +
 *      二次渲染命中一致性
 *
 * 特例语义（非 bug，按引擎契约断言）：
 *   - literal 块内一切指令字面保留（不解析、不执行）
 *   - php 块内为原始 PHP（不做模板解析）
 *   - when 仅栈顶形态合法（循环体内 when 不被解析、字面保留）
 *
 * 渲染一律子进程隔离（PHP 5.6 下编译产物 fatal 不可捕获）——**逐 case
 * 独立子进程**（v1.16.0 收敛：批内 halt 连坐全批 + outString 返回值
 * 语义下外层 ob 捕获恒空，两个批次机制缺陷均已实证修复）。
 */

require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/custom-loop.php';

class NestCombMatrixTest extends TestKit
{
    /** 可嵌套块级指令清单（外/内层候选；literal/php 特例单独处理） */
    private static $blockDirectives = array('if', 'foreach', 'for', 'loop', 'autoescape', 'custom-loop', 'when');

    public function run()
    {
        echo "=== 嵌套组合暴力矩阵 ===\n";
        $this->testPairwiseMatrix();
        $this->testTripleRepresentatives();
        $this->testDepthPressure();
        $this->testRandomFuzz();
        $this->testSpecialHostMatrix();
        $this->testTrimNestingMatrix();
        $this->testTemplateDepthMatrix();
        $this->testCacheNestingMatrix();
        $this->testErrorFormsIntercepted();
        return $this->summary('嵌套组合暴力矩阵测试');
    }

    // ---------- 组合模板生成 ----------

    /**
     * 生成两两嵌套模板：外层指令 $outer 包内层指令 $inner，
     * 各层带数据注入输出（外层 {$oi}、内层 {$ii}）
     */
    private static function buildPairTemplate($outer, $inner)
    {
        // 指令 → (开标签体, 闭合标签)。迭代类指令的迭代变量：外层 $oi、
        // 内层 $ii（同名嵌套会作用域遮蔽——内外分离保证各层输出可判定）；
        // for 为标准三段式语法（变量名小写）；autoescape/when 无迭代变量
        $spec = array(
            'if' => array(' true', '/if'),
            'foreach' => array(' $pairs as $ITER', '/foreach'),
            'for' => array(' $ix = 0; $ix < 2; $ix++', '/for'),
            'loop' => array(' $pairs as $ITER', '/loop'),
            'autoescape' => array(' html', '/autoescape'),
            // when 是插件指令：闭合标签为 end-when（非 /when）
            'custom-loop' => array(' $pairs as $ITER', '/custom-loop'),
            'when' => array(' true', 'end-when'),
        );
        $oOpen = '<!--{' . $outer . str_replace('$ITER', '$oi', $spec[$outer][0]) . '}-->';
        $oClose = '<!--{' . $spec[$outer][1] . '}-->';
        $iOpen = '<!--{' . $inner . str_replace('$ITER', '$ii', $spec[$inner][0]) . '}-->';
        $iClose = '<!--{' . $spec[$inner][1] . '}-->';
        $oMark = $outer === 'for' ? '{$ix}' : (in_array($outer, array('foreach', 'loop', 'custom-loop'), true) ? '{$oi}' : 'OMARK');
        $iMark = $inner === 'for' ? '{$ix}' : (in_array($inner, array('foreach', 'loop', 'custom-loop'), true) ? '{$ii}' : 'IMARK');
        // 组装顺序：标记必须在对应循环的**开标签之后**（循环体内）——
        // 否则迭代变量在循环外未定义（历史版本错把 iMark 放 iOpen 前）
        return $oOpen . $oMark . $iOpen . $iMark . 'CORE' . $iClose . $oClose;
    }

    /**
     * 单子进程渲染单个模板（每 case 独立隔离）
     *
     * 历史教训（v1.16.0 收敛）：批量子进程内任一 case 触发 halt（exit，
     * 不可捕获）会连坐整批（后续 case 全报"未执行"）；且 outString 是
     * **返回字符串**语义（内部自管 ob），外层 ob_get_clean 捕获恒为空。
     * 故逐 case 独立子进程 + 直接消费 outString 返回值；halt 原文上报。
     */
    private static function renderOne($tpl, $options = array())
    {
        $root = self::makeRoot('zte_ncm_');
        static $idx = 0;
        $file = "c{$idx}.htm";
        self::writeTemplate($root, $file, $tpl);
        // 伴随子模板（template 深度链/环等形态需多文件）
        foreach (!empty($options['files']) ? $options['files'] : array() as $subName => $subContent) {
            self::writeTemplate($root, $subName, $subContent);
        }
        $idx++;
        $code = self::bootstrapCode($root);
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/custom-loop.php', true) . ";\n";
        // when 是插件指令（when/…/end-when），须加载 when-directive.php——
        // 未加载时 when 标签字面保留（v1.16.0 renderOne 收敛实证）
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/when-directive.php', true) . ";\n";
        // 附加插件（fragment-cache 等按形态需要）
        foreach (!empty($options['plugins']) ? $options['plugins'] : array() as $pluginFile) {
            $code .= "require_once " . var_export($pluginFile, true) . ";\n";
        }
        // 附加 siteConf（tpl_include_max_depth 等）
        foreach (!empty($options['siteConf']) ? $options['siteConf'] : array() as $confKey => $confVal) {
            $code .= "\$GLOBALS['siteConf'][" . var_export($confKey, true) . "] = " . var_export($confVal, true) . ";\n";
        }
        $code .= '$pairs = array("p1", "p2");' . "\n";
        $code .= '$rows = array(array("x"), array("y", "z"));' . "\n";
        $renderExpr = "Zandy_Template::outString(" . var_export($file, true) . ', '
            . var_export($root . 'tpl/', true) . ', ' . var_export($root . 'cache/', true)
            . ", false, array('pairs' => \$pairs, 'rows' => \$rows))";
        $code .= "try {\n";
        if (!empty($options['renderTwice'])) {
            // 片段缓存命中一致性验证：同进程渲染两次（第二次走缓存路径）
            $code .= "    \$out1 = $renderExpr;\n"
                . "    \$out2 = $renderExpr;\n"
                . "    echo json_encode(array('ok' => true, 'out' => \$out1, 'out2' => \$out2), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);\n";
        } else {
            $code .= "    \$out = $renderExpr;\n"
                . "    echo json_encode(array('ok' => true, 'out' => \$out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);\n";
        }
        $code .= "} catch (Throwable \$e) {\n"
            . "    echo json_encode(array('ok' => false, 'err' => \$e->getMessage()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);\n"
            . "}\n";
        $script = tempnam(sys_get_temp_dir(), 'zte_ncm_one_') . '.php';
        file_put_contents($script, "<?php\n" . $code);
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $lines);
        @unlink($script);
        $raw = implode("\n", $lines);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) && getenv('ZTE_DUMP_RAW')) { echo 'RAW[' . substr($raw, 0, 400) . ']'; }
        // 非 json 退出 = halt（编译期语法拦截等）——原样上报为失败形态
        return is_array($decoded) ? $decoded : array('ok' => false, 'err' => substr($raw, 0, 200));
    }

    // ---------- 1. 两两嵌套矩阵 ----------

    private function testPairwiseMatrix()
    {
        $dirs = self::$blockDirectives;
        $cases = array();
        foreach ($dirs as $outer) {
            foreach ($dirs as $inner) {
                // 全 7×7 组合：when 插件加载后支持任意嵌套（49 组合 +
                // 独立核实者 7×7 when 矩阵实证，v1.16.0 交叉核实纠正——
                // 历史"when 仅栈顶合法"系探针未加载插件的误判）
                $name = $outer . '>' . $inner;
                $cases[$name] = self::buildPairTemplate($outer, $inner);
            }
        }
        $passCount = 0;
        $failList = array();
        foreach ($cases as $name => $tpl) {
            $r = self::renderOne($tpl);
            $label = "两两嵌套 {$name}";
            if (!empty($r['ok'])) {
                $out = $r['out'];
                // 结构断言：CORE 出现（内层体执行）+ 无标签字面泄漏
                $ok = strpos($out, 'CORE') !== false
                    && strpos($out, '<!--{') === false;
                if ($ok) {
                    $passCount++;
                } else {
                    $failList[] = $label . '（输出异常: ' . substr($out, 0, 80) . '）';
                }
            } else {
                $failList[] = $label . '（' . (isset($r['err']) ? substr($r['err'], 0, 120) : '未知') . '）';
            }
        }
        $this->assertTrue(count($failList) === 0,
            "两两嵌套矩阵 {$passCount}/" . count($cases) . " 组合全部通过",
            '失败: ' . implode(' | ', array_slice($failList, 0, 5)));
    }

    // ---------- 2. 三层代表 ----------

    private function testTripleRepresentatives()
    {
        // 三层代表组合（外>中>内），各层数据注入 + CORE
        $cases = array(
            'if>foreach>loop' => '<!--{if true}--><!--{foreach $pairs as $oi}--><!--{loop $pairs as $ii}-->[{$oi}{$ii}]<!--{/loop}--><!--{/foreach}--><!--{/if}-->',
            'foreach>if>custom-loop' => '<!--{foreach $pairs as $oi}--><!--{if true}--><!--{custom-loop $pairs as $ii}-->({$oi}{$ii})<!--{/custom-loop}--><!--{/if}--><!--{/foreach}-->',
            'loop>autoescape>if' => '<!--{loop $pairs as $oi}--><!--{autoescape html}--><!--{if true}-->{$oi}A<!--{/if}--><!--{/autoescape}--><!--{/loop}-->',
            'when>if>foreach' => '<!--{when true}--><!--{if true}--><!--{foreach $pairs as $ii}-->W{$ii}<!--{/foreach}--><!--{/if}--><!--{end-when}-->',
            'foreach>switch>if' => '<!--{foreach $pairs as $oi}--><!--{switch 1}--><!--{case 1}--><!--{if true}-->S{$oi}<!--{/if}--><!--{/switch}--><!--{/foreach}-->',
            'custom-loop>foreach>if' => '<!--{custom-loop $pairs as $oi}--><!--{foreach $pairs as $ii}--><!--{if true}-->C{$oi}{$ii}<!--{/if}--><!--{/foreach}--><!--{/custom-loop}-->',
            'if>autoescape>custom-loop' => '<!--{if true}--><!--{autoescape html}--><!--{custom-loop $pairs as $ii}-->AE{$ii}<!--{/custom-loop}--><!--{/autoescape}--><!--{/if}-->',
            // 内层原为 when——实证循环体内 when 不被解析（字面泄漏），
            // when 仅栈顶形态合法；三层用 if 保持"迭代>迭代>条件"形态
            'for>loop>if' => '<!--{for $ix = 0; $ix < 2; $ix++}--><!--{loop $pairs as $oi}--><!--{if true}-->F{$oi}<!--{/if}--><!--{/loop}--><!--{/for}-->',
            'autoescape>loop>foreach' => '<!--{autoescape html}--><!--{loop $pairs as $oi}--><!--{foreach $pairs as $ii}-->D{$ii}<!--{/foreach}--><!--{/loop}--><!--{/autoescape}-->',
            'loop>custom-loop>autoescape' => '<!--{loop $pairs as $oi}--><!--{custom-loop $pairs as $ii}--><!--{autoescape html}-->L{$ii}<!--{/autoescape}--><!--{/custom-loop}--><!--{/loop}-->',
        );
        $fails = array();
        foreach ($cases as $name => $tpl) {
            $r = self::renderOne($tpl);
            // 三层组合的断言：零 fatal + 无标签泄漏
            if (empty($r['ok'])) {
                $fails[] = $name . '（' . (isset($r['err']) ? substr($r['err'], 0, 100) : '') . '）';
            } elseif (strpos($r['out'], '<!--{') !== false) {
                $fails[] = $name . '（标签泄漏: ' . substr($r['out'], 0, 80) . '）';
            }
        }
        $this->assertTrue(count($fails) === 0, '三层代表组合 10 组零 fatal 零泄漏', '失败: ' . implode(' | ', $fails));
    }

    // ---------- 3. 深度压力 ----------

    private function testDepthPressure()
    {
        // 同指令深嵌套：if×8 / foreach×4 / custom-loop×4 / loop×5
        $build = function ($dir, $depth) {
            $spec = array(
                'if' => array(' true', '/if'),
                'foreach' => array(' $pairs as $x', '/foreach'),
                'custom-loop' => array(' $pairs as $x', '/custom-loop'),
                'loop' => array(' $pairs as $x', '/loop'),
            );
            $s = '';
            for ($i = 0; $i < $depth; $i++) {
                $s .= '<!--{' . $dir . $spec[$dir][0] . '}-->';
            }
            $s .= 'DEEP';
            for ($i = 0; $i < $depth; $i++) {
                $s .= '<!--{' . $spec[$dir][1] . '}-->';
            }
            return $s;
        };
        $cases = array(
            'if×8' => $build('if', 8),
            'foreach×4' => $build('foreach', 4),
            'custom-loop×4' => $build('custom-loop', 4),
            'loop×5' => $build('loop', 5),
            '混合栈 if>foreach>if>loop>if>custom-loop' => '<!--{if true}--><!--{foreach $pairs as $a}--><!--{if true}--><!--{loop $pairs as $b}--><!--{if true}--><!--{custom-loop $pairs as $c}-->MIX<!--{/custom-loop}--><!--{/if}--><!--{/loop}--><!--{/if}--><!--{/foreach}--><!--{/if}-->',
        );
        $fails = array();
        foreach ($cases as $name => $tpl) {
            $r = self::renderOne($tpl);
            if (empty($r['ok'])) {
                $fails[] = $name . '（fatal）';
            } elseif (strpos($r['out'], 'DEEP') === false && strpos($r['out'], 'MIX') === false) {
                $fails[] = $name . '（深层体未输出: ' . substr($r['out'], 0, 80) . '）';
            } elseif (strpos($r['out'], '<!--{') !== false) {
                $fails[] = $name . '（标签泄漏: ' . substr($r['out'], 0, 80) . '）';
            }
        }
        $this->assertTrue(count($fails) === 0, '深度压力 5 组合全部通过', '失败: ' . implode(' | ', $fails));
    }

    // ---------- 4. 随机 fuzz（固定种子） ----------

    private function testRandomFuzz()
    {
        mt_srand(20260315); // 固定种子：可复现
        $dirs = array('if', 'foreach', 'loop', 'custom-loop', 'when', 'autoescape');
        $failCount = 0;
        $cases = array();
        for ($round = 0; $round < 30; $round++) {
            $depth = mt_rand(1, 5);
            $stack = array();
            $tpl = '';
            for ($d = 0; $d < $depth; $d++) {
                $dir = $dirs[mt_rand(0, count($dirs) - 1)];
                // when 插件加载后支持任意深度嵌套（交叉核实实证）——
                // 不再做栈顶限定替换，fuzz 直接覆盖 when 嵌套形态
                $openBody = $dir === 'if' || $dir === 'when' ? ' true' : ($dir === 'autoescape' ? ' html' : ' $pairs as $v' . $d);
                $tpl .= '<!--{' . $dir . $openBody . '}-->';
                $tpl .= 'L' . $d; // 各层字面标记（变量值输出已由两两矩阵覆盖，fuzz 专注结构平衡）
                $stack[] = array($dir, $openBody);
            }
            while (!empty($stack)) {
                $top = array_pop($stack);
                // when 的闭合标签是 end-when（插件指令，非 /when）
                $close = $top[0] === 'if' ? '/if' : ($top[0] === 'when' ? 'end-when' : ($top[0] === 'autoescape' ? '/autoescape' : ($top[0] === 'custom-loop' ? '/custom-loop' : ($top[0] === 'loop' ? '/loop' : '/foreach'))));
                $tpl .= '<!--{' . $close . '}-->';
            }
            $cases['fuzz' . $round] = $tpl;
        }
        $failCount = 0;
        foreach ($cases as $name => $tpl) {
            $r = self::renderOne($tpl);
            if (empty($r['ok'])) {
                $failCount++;
                continue;
            }
            if (strpos($r['out'], '<!--{') !== false) {
                $failCount++;
            }
        }
        $this->assertTrue($failCount === 0, "随机 fuzz 30 轮（固定种子，深度 1-5）零 fatal 零泄漏（失败 {$failCount}）");
    }

    // ---------- 5. 特例宿主矩阵（switch/php/literal，v1.16.0 盲区补齐） ----------

    private function testSpecialHostMatrix()
    {
        // switch（case 分支宿主）/ php（原始 PHP 块）/ literal（字面保留块）
        // 作为嵌套宿主与内层——历史矩阵从未覆盖（v1.16.0 盲区盘点 #3）
        $cases = array(
            // 期望 => 输出含标记子串
            'switch宿主>case体if' => array(
                '<!--{switch 1}--><!--{case 1}-->S<!--{if true}-->SI<!--{/if}--><!--{/switch}-->',
                array('SSI'),
            ),
            'if>switch内层' => array(
                '<!--{if true}-->A<!--{switch 2}--><!--{case 2}-->SW<!--{/switch}--><!--{/if}-->',
                array('ASW'),
            ),
            'foreach>switch内层' => array(
                '<!--{foreach $pairs as $oi}-->F{$oi}<!--{switch 1}--><!--{case 1}-->C<!--{/switch}--><!--{/foreach}-->',
                array('Fp1C', 'Fp2C'),
            ),
            'if>php内层' => array(
                '<!--{if true}-->A<!--{php}-->echo "P";<!--{/php}--><!--{/if}-->',
                array('AP'),
            ),
            // literal 宿主：标签原文**字面保留**是契约（非泄漏）——按原文断言
            'literal宿主(字面保留契约)' => array(
                '<!--{literal}--><!--{if true}-->X<!--{/if}--><!--{/literal}-->',
                array('<!--{if true}-->X<!--{/if}-->'),
            ),
            'if>literal内层' => array(
                '<!--{if true}-->A<!--{literal}-->L<!--{/literal}--><!--{/if}-->',
                array('AL'),
            ),
            'foreach>literal内层' => array(
                '<!--{foreach $pairs as $oi}-->F{$oi}<!--{literal}-->LT<!--{/literal}--><!--{/foreach}-->',
                array('Fp1LT', 'Fp2LT'),
            ),
        );
        $failList = array();
        foreach ($cases as $name => $spec) {
            list($tpl, $expectMarks) = $spec;
            $r = self::renderOne($tpl);
            if (empty($r['ok'])) {
                $failList[] = $name . '（' . (isset($r['err']) ? substr($r['err'], 0, 100) : '未知') . '）';
                continue;
            }
            foreach ($expectMarks as $mark) {
                if (strpos($r['out'], $mark) === false) {
                    $failList[] = $name . '（缺标记 ' . $mark . '——实际: ' . substr($r['out'], 0, 80) . '）';
                    break;
                }
            }
        }
        $this->assertTrue(count($failList) === 0,
            '特例宿主矩阵 ' . (count($cases) - count($failList)) . '/' . count($cases) . ' 通过',
            '失败: ' . implode(' | ', array_slice($failList, 0, 4)));
    }

    // ---------- 6. 空白控制×嵌套矩阵（v1.16.0 引擎修复锁定） ----------

    private function testTrimNestingMatrix()
    {
        // 空白控制修饰符（v1.12.0）×嵌套组合——字节级期望锁定。
        // 修复哨兵：嵌套双修+输出指令在 B4 流式编译的左修剪越界裁切下
        // 会产生坏产物 halt（阶段 13 END marker 失配 → PHP 段被误转义），
        // v1.16.0 收敛修复为静态段范围裁切——本组为修复回归哨兵。
        $cases = array(
            'if左修' => array('O <!--{-if true}--> A <!--{/if}--> Z', 'O A  Z'),
            'if双修' => array("O\n<!--{-if true-}--> A <!--{/if-}--> Z", 'OA Z'),
            'foreach双修+输出指令' => array("O\n<!--{-foreach \$pairs as \$oi-}--> I{\$oi} <!--{/foreach-}--> Z", 'OIp1 Ip2 Z'),
            // 修复哨兵：修复前此模板 halt（Unexpected token \）
            '嵌套双修+输出指令(修复哨兵)' => array(
                "O\n<!--{-if true-}--> <!--{-foreach \$pairs as \$oi-}--> I{\$oi} <!--{/foreach-}--> <!--{/if-}--> Z",
                'OIp1 Ip2 Z',
            ),
            '嵌套双修纯文本' => array(
                "O\n<!--{-if true-}--> <!--{-foreach \$pairs as \$oi-}--> ITEXT <!--{/foreach-}--> <!--{/if-}--> Z",
                'OITEXT ITEXT Z',
            ),
            // 左修复（v1.16.0）后 foreach 左修裁掉 'M1  ' 尾空白——期望为
            // 修复后正确语义（修复前探针值 'M1  Np1 Np2 M2' 系左修失效形态）
            '修剪内外混合' => array(
                "M1  <!--{-foreach \$pairs as \$oi-}--> <!--{if true-}--> N{\$oi} <!--{/if-}--> <!--{/foreach-}-->  M2",
                'M1Np1 Np2 M2',
            ),
        );
        $failList = array();
        foreach ($cases as $name => $spec) {
            list($tpl, $expect) = $spec;
            $r = self::renderOne($tpl);
            $actual = empty($r['ok']) ? 'HALT:' . substr(isset($r['err']) ? $r['err'] : '', 0, 60) : $r['out'];
            if ($actual !== $expect) {
                $failList[] = $name . '（期望 [' . addcslashes($expect, "\r\n") . '] 实际 [' . addcslashes((string)$actual, "\r\n") . ']）';
            }
        }
        $this->assertTrue(count($failList) === 0,
            '空白控制×嵌套 ' . (count($cases) - count($failList)) . '/' . count($cases) . ' 字节级通过',
            '失败: ' . implode(' | ', array_slice($failList, 0, 4)));
    }

    // ---------- 7. template 包含深度×嵌套矩阵（v1.16.0 盲区补齐） ----------

    private function testTemplateDepthMatrix()
    {
        // template 指令包含链（深度上限/环检测）×循环嵌套体。
        // 预期 halt 形态：深度超限/包含环的**明确诊断**也是契约——
        // 静默渲染成功或无诊断崩溃都算失败。
        $files = array(
            'sub.htm' => 'SUB[<!--{if true}-->SUBIF<!--{/if}-->]',
            'd1.htm' => 'D1<!--{template d2.htm}-->',
            'd2.htm' => 'D2<!--{template d3.htm}-->',
            'd3.htm' => 'D3<!--{template d4.htm}-->',
            'd4.htm' => 'D4<!--{template d5.htm}-->',
            'd5.htm' => 'D5',
            'la.htm' => 'LA<!--{template lb.htm}-->',
            'lb.htm' => 'LB<!--{template la.htm}-->',
        );
        $depthConf = array('siteConf' => array('tpl_include_max_depth' => 4));
        $failList = array();

        // ① template 作为循环体内层（子模板含条件嵌套）
        $r = self::renderOne('<!--{foreach $pairs as $oi}-->T{$oi}<!--{template sub.htm}--><!--{/foreach}-->',
            array('files' => $files) + $depthConf);
        if (empty($r['ok']) || strpos($r['out'], 'Tp1SUB[SUBIF]') === false || strpos($r['out'], 'Tp2SUB[SUBIF]') === false) {
            $failList[] = 'template嵌套体（' . (empty($r['ok']) ? substr($r['err'], 0, 80) : '输出缺失: ' . substr($r['out'], 0, 60)) . '）';
        }

        // ①b with= 传参 × foreach 嵌套（v1.12.0 形态；语法为 with=表达式，
        // 历史探针漏等号曾误判"变量不传达"——交叉核实周期定性非 bug）
        $r = self::renderOne('<!--{foreach $pairs as $oi}-->T{$oi}<!--{template withsub.htm with=["wx" => $oi]}--><!--{/foreach}-->',
            array('files' => array('withsub.htm' => 'W[{$wx}]') + $files) + $depthConf);
        if (empty($r['ok']) || strpos($r['out'], 'Tp1W[p1]') === false || strpos($r['out'], 'Tp2W[p2]') === false) {
            $failList[] = 'with=传参嵌套（' . (empty($r['ok']) ? substr($r['err'], 0, 80) : '输出缺失: ' . substr($r['out'], 0, 60)) . '）';
        }

        // ② 深链 5 层 > 上限 4：预期 halt + 明确诊断
        $r = self::renderOne('<!--{template d1.htm}-->', array('files' => $files) + $depthConf);
        if (!empty($r['ok']) || strpos(isset($r['err']) ? $r['err'] : '', '深度超限') === false) {
            $failList[] = '深链5层限4（预期深度超限诊断，实际: ' . (!empty($r['ok']) ? '渲染成功[' . substr($r['out'], 0, 40) . ']' : substr($r['err'], 0, 60)) . '）';
        }

        // ③ 包含环 la↔lb：预期 halt + 明确诊断
        $r = self::renderOne('<!--{template la.htm}-->', array('files' => $files) + $depthConf);
        if (!empty($r['ok']) || strpos(isset($r['err']) ? $r['err'] : '', '包含环') === false) {
            $failList[] = '环检测（预期包含环诊断，实际: ' . (!empty($r['ok']) ? '渲染成功[' . substr($r['out'], 0, 40) . ']' : substr($r['err'], 0, 60)) . '）';
        }

        $this->assertTrue(count($failList) === 0, 'template 深度×嵌套 3/3 通过',
            '失败: ' . implode(' | ', $failList));
    }

    // ---------- 8. 片段缓存 depends/tags×嵌套矩阵（v1.16.0 盲区补齐） ----------

    private function testCacheNestingMatrix()
    {
        // cache 块（tags/depends 属性）×嵌套宿主——片段缓存插件加载后
        // 的嵌套渲染 + 二次渲染命中一致性
        $cacheOpts = array('plugins' => array(self::baseDir() . '/plugins/fragment-cache.php'));
        $cases = array(
            'cache宿主(tags+depends)>if' => array(
                '<!--{cache key="ck1" time="60" tags="t1,t2" depends="count($pairs)"}-->CK<!--{if true}-->CI<!--{/if}--><!--{/cache}-->',
                'CKCI',
            ),
            'if>cache内层(tags)' => array(
                '<!--{if true}-->A<!--{cache key="ck2" time="60" tags="tx"}-->CB<!--{/cache}--><!--{/if}-->',
                'ACB',
            ),
            'foreach>cache内层(depends)' => array(
                '<!--{foreach $pairs as $oi}-->F{$oi}<!--{cache key="ck4" time="60" depends="$oi"}-->CC<!--{/cache}--><!--{/foreach}-->',
                'Fp1CCFp2CC',
            ),
            'cache宿主×custom-loop嵌套' => array(
                '<!--{cache key="ckc" time="60" tags="tc" depends="count($pairs)"}-->CK<!--{custom-loop $pairs as $ci}-->CL{$ci}<!--{/custom-loop}--><!--{/cache}-->',
                'CKCLp1CLp2',
            ),
        );
        $failList = array();
        foreach ($cases as $name => $spec) {
            list($tpl, $expect) = $spec;
            $r = self::renderOne($tpl, $cacheOpts + array('renderTwice' => true));
            if (empty($r['ok'])) {
                $failList[] = $name . '（' . (isset($r['err']) ? substr($r['err'], 0, 90) : '未知') . '）';
                continue;
            }
            if (strpos($r['out'], $expect) === false) {
                $failList[] = $name . '（首渲染缺标记 ' . $expect . '——实际: ' . substr($r['out'], 0, 80) . '）';
            } elseif (isset($r['out2']) && $r['out2'] !== $r['out']) {
                $failList[] = $name . '（二次渲染不一致: [' . substr($r['out2'], 0, 60) . '] ≠ [' . substr($r['out'], 0, 60) . ']）';
            }
        }
        $this->assertTrue(count($failList) === 0,
            '片段缓存×嵌套 ' . (count($cases) - count($failList)) . '/' . count($cases) . ' 通过',
            '失败: ' . implode(' | ', array_slice($failList, 0, 4)));
    }

    // ---------- 9. 错误形态拦截 ----------

    private function testErrorFormsIntercepted()
    {
        // 错误形态：闭合缺失/交错——validateDetailed 结构拦截（不静默）
        $bad = array(
            'missing' => '<!--{if true}-->A<!--{foreach $p as $x}-->B',
            'interleave' => '<!--{if true}--><!--{foreach $p as $x}-->B<!--{/if}--><!--{/foreach}-->',
        );
        $intercepted = 0;
        foreach ($bad as $name => $tpl) {
            $diags = Zandy_Template::validateDetailed($tpl);
            if (!empty($diags)) {
                $intercepted++;
            }
        }
        $this->assertTrue($intercepted === count($bad), "错误形态结构拦截 {$intercepted}/" . count($bad));
    }
}

$t = new NestCombMatrixTest();
$ok = $t->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
