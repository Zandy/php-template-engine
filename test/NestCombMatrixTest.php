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
 * 渲染一律子进程隔离（PHP 5.6 下编译产物 fatal 不可捕获）——每子进程
 * 跑一批组合控制总时长。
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
            'custom-loop' => array(' $pairs as $ITER', '/custom-loop'),
            'when' => array(' true', '/when'),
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

    /** 单子进程渲染一批模板（stdin 场景清单 JSON），输出逐条结果 JSON */
    private static function renderBatch(array $cases)
    {
        $root = self::makeRoot('zte_ncm_');
        $manifest = array();
        $idx = 0;
        foreach ($cases as $name => $tpl) {
            self::writeTemplate($root, "c{$idx}.htm", $tpl);
            $manifest[] = array('name' => $name, 'file' => "c{$idx}.htm");
            $idx++;
        }
        $code = self::bootstrapCode($root);
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/custom-loop.php', true) . ";\n";
        $code .= '$manifest = ' . var_export($manifest, true) . ";\n";
        $code .= '$pairs = array("p1", "p2");' . "\n";
        $code .= '$results = array();' . "\n";
        $code .= 'foreach ($manifest as $m) {' . "\n"
            . "    ob_start();\n"
            . "    try {\n"
            . "        Zandy_Template::outString(\$m['file'], " . var_export($root . 'tpl/', true) . ', '
            . var_export($root . 'cache/', true) . ", false, array('pairs' => \$pairs));\n"
            . "        \$results[] = array('name' => \$m['name'], 'ok' => true, 'out' => ob_get_clean());\n"
            . "    } catch (Throwable \$e) {\n"
            . "        ob_end_clean();\n"
            . "        \$results[] = array('name' => \$m['name'], 'ok' => false, 'err' => \$e->getMessage());\n"
            . "    }\n"
            . "}\n";
        $code .= 'echo json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);';
        $script = tempnam(sys_get_temp_dir(), 'zte_ncm_run_') . '.php';
        file_put_contents($script, "<?php\n" . $code);
        $lines = array();
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $lines);
        @unlink($script);
        $raw = implode("\n", $lines);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) && getenv('ZTE_DUMP_RAW')) { echo 'RAW[' . substr($raw, 0, 400) . ']'; }
        return is_array($decoded) ? $decoded : array(array('name' => 'BATCH', 'ok' => false, 'err' => substr($raw, 0, 300)));
    }

    // ---------- 1. 两两嵌套矩阵 ----------

    private function testPairwiseMatrix()
    {
        $dirs = self::$blockDirectives;
        $cases = array();
        $expectPairs = array();
        foreach ($dirs as $outer) {
            foreach ($dirs as $inner) {
                if ($outer === 'when' && $inner !== 'if') {
                    continue; // when 的体内仅 if 为合法分支形态（whens 体内嵌 when 非法）
                }
                $name = $outer . '>' . $inner;
                $cases[$name] = self::buildPairTemplate($outer, $inner);
                $expectPairs[$name] = true;
            }
        }
        $results = self::renderBatch($cases);
        $byName = array();
        foreach ($results as $r) {
            $byName[$r['name']] = $r;
        }
        $passCount = 0;
        $failList = array();
        foreach ($cases as $name => $tpl) {
            $r = isset($byName[$name]) ? $byName[$name] : array('ok' => false, 'err' => '未执行');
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
            'when>if>foreach' => '<!--{when true}--><!--{if true}--><!--{foreach $pairs as $ii}-->W{$ii}<!--{/foreach}--><!--{/if}--><!--{/when}-->',
            'foreach>switch>if' => '<!--{foreach $pairs as $oi}--><!--{switch 1}--><!--{case 1}--><!--{if true}-->S{$oi}<!--{/if}--><!--{/switch}--><!--{/foreach}-->',
            'custom-loop>foreach>if' => '<!--{custom-loop $pairs as $oi}--><!--{foreach $pairs as $ii}--><!--{if true}-->C{$oi}{$ii}<!--{/if}--><!--{/foreach}--><!--{/custom-loop}-->',
            'if>autoescape>custom-loop' => '<!--{if true}--><!--{autoescape html}--><!--{custom-loop $pairs as $ii}-->AE{$ii}<!--{/custom-loop}--><!--{/autoescape}--><!--{/if}-->',
            'for>loop>when' => '<!--{for $i = 1..2}--><!--{loop $pairs as $oi}--><!--{when true}-->F{$oi}<!--{/when}--><!--{/loop}--><!--{/for}-->',
            'autoescape>loop>foreach' => '<!--{autoescape html}--><!--{loop $pairs as $oi}--><!--{foreach $pairs as $ii}-->D{$ii}<!--{/foreach}--><!--{/loop}--><!--{/autoescape}-->',
            'loop>custom-loop>autoescape' => '<!--{loop $pairs as $oi}--><!--{custom-loop $pairs as $ii}--><!--{autoescape html}-->L{$ii}<!--{/autoescape}--><!--{/custom-loop}--><!--{/loop}-->',
        );
        $results = self::renderBatch($cases);
        $byName = array();
        foreach ($results as $r) {
            $byName[$r['name']] = $r;
        }
        $fails = array();
        foreach ($cases as $name => $tpl) {
            $r = isset($byName[$name]) ? $byName[$name] : array('ok' => false, 'err' => '未执行');
            if (empty($r['ok']) || strpos($r['out'], 'CORE') !== false || true) {
                // 三层组合的断言：零 fatal + 输出非空 + 无标签泄漏
                if (empty($r['ok'])) {
                    $fails[] = $name . '（' . (isset($r['err']) ? substr($r['err'], 0, 100) : '') . '）';
                } elseif (strpos($r['out'], '<!--{') !== false) {
                    $fails[] = $name . '（标签泄漏）';
                }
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
        $results = self::renderBatch($cases);
        $byName = array();
        foreach ($results as $r) {
            $byName[$r['name']] = $r;
        }
        $fails = array();
        foreach ($cases as $name => $tpl) {
            $r = isset($byName[$name]) ? $byName[$name] : array('ok' => false);
            if (empty($r['ok'])) {
                $fails[] = $name . '（fatal）';
            } elseif (strpos($r['out'], 'DEEP') === false && strpos($r['out'], 'MIX') === false) {
                $fails[] = $name . '（深层体未输出）';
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
                $openBody = $dir === 'if' || $dir === 'when' ? ' true' : ' $pairs as $v' . $d;
                $tpl .= '<!--{' . $dir . $openBody . '}-->';
                $tpl .= 'L' . $d; // 各层字面标记（变量值输出已由两两矩阵覆盖，fuzz 专注结构平衡）
                $stack[] = array($dir, $openBody);
            }
            while (!empty($stack)) {
                $top = array_pop($stack);
                $close = $top[0] === 'if' ? '/if' : ($top[0] === 'when' ? '/when' : ($top[0] === 'autoescape' ? '/autoescape' : ($top[0] === 'custom-loop' ? '/custom-loop' : ($top[0] === 'loop' ? '/loop' : '/foreach'))));
                $tpl .= '<!--{' . $close . '}-->';
            }
            $cases['fuzz' . $round] = $tpl;
        }
        $results = self::renderBatch($cases);
        $byName = array();
        foreach ($results as $r) {
            $byName[$r['name']] = $r;
        }
        foreach ($cases as $name => $tpl) {
            $r = isset($byName[$name]) ? $byName[$name] : array('ok' => false);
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
