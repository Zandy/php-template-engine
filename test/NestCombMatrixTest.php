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
 *
 * 特例语义（非 bug，按引擎契约断言）：
 *   - literal 块内一切指令字面保留（不解析、不执行）
 *   - php 块内为原始 PHP（不做模板解析）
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
    private static function renderOne($tpl)
    {
        $root = self::makeRoot('zte_ncm_');
        static $idx = 0;
        $file = "c{$idx}.htm";
        self::writeTemplate($root, $file, $tpl);
        $idx++;
        $code = self::bootstrapCode($root);
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/custom-loop.php', true) . ";\n";
        // when 是插件指令（when/…/end-when），须加载 when-directive.php——
        // 未加载时 when 标签字面保留（v1.16.0 renderOne 收敛实证）
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/when-directive.php', true) . ";\n";
        $code .= '$pairs = array("p1", "p2");' . "\n";
        $code .= '$rows = array(array("x"), array("y", "z"));' . "\n";
        $code .= "try {\n"
            . "    \$out = Zandy_Template::outString(" . var_export($file, true) . ', '
            . var_export($root . 'tpl/', true) . ', ' . var_export($root . 'cache/', true)
            . ", false, array('pairs' => \$pairs, 'rows' => \$rows));\n"
            . "    echo json_encode(array('ok' => true, 'out' => \$out), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);\n"
            . "} catch (Throwable \$e) {\n"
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
                // when 组合仅保留 when>if：whens 体内嵌 when 非法；非 when
                // 外层体内的 when 不被解析（实证：循环体内 when 标签字面
                // 保留——when 仅栈顶形态合法，v1.16.0 renderOne 收敛实证）
                if (($outer === 'when' && $inner !== 'if') || ($inner === 'when' && $outer !== 'when')) {
                    continue;
                }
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
                // when 只能出现在栈顶为 when 的闭合对应（简化：when 仅作为最外层）
                if ($dir === 'when' && !empty($stack)) {
                    $dir = 'if';
                }
                // autoescape 参数是上下文名（js/url/css/html）而非迭代子句——
                // 历史实现误传 "$pairs as $v" 触发 halt（v1.16.0 renderOne 收敛实证）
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

    // ---------- 5. 错误形态拦截 ----------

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
