<?php
/**
 * for-else 空态分支语义测试（v1.19.0 语义修正）
 *
 * 锁定契约：
 * 1. for-else = 循环空态分支：for 条件初始不满足（零次迭代）时执行 else 体
 *    ——与 loop-else / foreach-else 三兄弟统一（空态判定 = 零次迭代）；
 * 2. 循环至少迭代一次（含首迭代即 {break}）不走 else 体——提前跳出有专门
 *    方式（{break} 指令），for-else 不再承担"循环结束标记"；
 * 3. 迭代标志机制与 foreach-else 同款：
 *    $__has=false; for(...){ $__has=true; 循环体 } if(!$__has){ else 体 }
 * 4. 取消弃用：编译不再触发 directive:for-else 弃用通知；
 * 5. 挂靠规则不变（for-else 必须直接位于 for 内；重复/错位仍 ZPTE105）；
 * 6. 不带 for-else 的 for 循环渲染语义不变；产物 php -l 通过、5.6 兼容形态。
 *
 * 编写守则：渲染/halt 用例一律子进程隔离；纯编译/校验用例进程内完成。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class ForElseSemanticsTest extends TestKit
{
    private $root;
    private $tplDir;
    private $cacheDir;
    private $seq = 0;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_forelse_');
        $this->tplDir = $this->root . 'tpl/';
        $this->cacheDir = $this->root . 'cache/';
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    // ==================== 基建 ====================

    /** 子进程渲染：返回 array(ok, out, raw, stderr)——ok=false 表示编译 halt / 运行期致命错 */
    private function render($tpl, $vars = array(), $siteConf = array())
    {
        $name = 'fe_' . ($this->seq++) . '.htm';
        self::writeTemplate($this->root, $name, $tpl);
        $conf = array(
            'tplBaseDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
            'tpl_debug' => true,
        );
        foreach ($siteConf as $k => $v) {
            $conf[$k] = $v;
        }
        $varsCode = '';
        foreach ($vars as $k => $v) {
            $varsCode .= '$GLOBALS[' . var_export($k, true) . '] = ' . var_export($v, true) . ";\n";
        }
        $body = self::bootstrapCode($this->root)
            . '$GLOBALS[\'siteConf\'] = ' . var_export($conf, true) . ";\n"
            . $varsCode
            . 'echo "\\x01" . Zandy_Template::outString(' . var_export($name, true) . ', '
            . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ") . \"\\x02\";\n";
        $stderr = '';
        $raw = self::runPhp($body, $stderr);
        $start = strpos($raw, "\x01");
        $end = strpos($raw, "\x02");
        if ($start === false || $end === false || $end < $start) {
            return array('ok' => false, 'out' => null, 'raw' => $raw, 'stderr' => $stderr);
        }
        return array(
            'ok' => true,
            'out' => substr($raw, $start + 1, $end - $start - 1),
            'raw' => $raw,
            'stderr' => $stderr,
        );
    }

    /** 子进程渲染后回传弃用键列表（逗号分隔） */
    private function renderDumpDeprecationKeys($tpl)
    {
        $name = 'fe_' . ($this->seq++) . '.htm';
        self::writeTemplate($this->root, $name, $tpl);
        $conf = array(
            'tplBaseDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        $body = self::bootstrapCode($this->root)
            . '$GLOBALS[\'siteConf\'] = ' . var_export($conf, true) . ";\n"
            . 'Zandy_Template::outString(' . var_export($name, true) . ', '
            . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ");\n"
            . '$__keys = array();' . "\n"
            . 'foreach (Zandy_Template::getDeprecations() as $__d) { $__keys[] = $__d[\'key\']; }' . "\n"
            . 'echo implode(\',\', $__keys);' . "\n";
        return self::runPhp($body);
    }

    /** 失败摘要（断言 detail 用） */
    private function brief($r)
    {
        $text = $r['raw'] !== '' ? $r['raw'] : $r['stderr'];
        return '子进程输出：' . var_export(substr((string)$text, 0, 400), true);
    }

    /** 断言渲染逐字节一致 */
    private function expectOutput($tpl, $expected, $message, $vars = array(), $siteConf = array())
    {
        $r = $this->render($tpl, $vars, $siteConf);
        $this->assertTrue($r['ok'] && $r['out'] === $expected, $message,
            '期望 ' . var_export($expected, true) . '，实际 ' . ($r['ok'] ? var_export($r['out'], true) : $this->brief($r)));
    }

    /** 断言渲染未完成且输出含指定诊断片段 */
    private function expectHalt($tpl, $needle, $message, $vars = array())
    {
        $r = $this->render($tpl, $vars);
        $all = $r['raw'] . "\n" . $r['stderr'];
        $this->assertTrue(!$r['ok'] && strpos($all, $needle) !== false, $message, $this->brief($r));
    }

    /** 进程内编译（返回产物） */
    private function compile($tpl)
    {
        return Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
    }

    // ==================== 用例 ====================

    /** 契约 1：for 条件初始不满足（零次迭代）→ 执行 else 体 */
    public function testEmptyState()
    {
        $this->expectOutput('<!--{for $i = 0; $i < 0; $i++}-->B{$i}<!--{for-else}-->EMPTY<!--{/for}-->', 'EMPTY',
            '零次迭代 → 输出 else 体（循环体不输出）');
        $this->expectOutput('<!--{for $i = 0; $i < 0; $i++}-->B<!--{for-else}-->E<!--{/for}-->A', 'EA',
            'else 体之后的内容照常输出');
        $this->expectOutput('X<!--{for $i = 5; $i < 5; $i++}-->B<!--{for-else}-->E<!--{/for}-->Y', 'XEY',
            '边界相等（初值 = 上界）即零次迭代');
        $this->expectOutput('<!--{for $i = 0; $i < $n; $i++}-->B{$i}<!--{for-else}-->E<!--{/for}-->', 'E',
            '变量上界为 0 → else 体', array('n' => 0));
        $this->expectOutput('<!--{for $i = 10; $i > 10; $i--}-->B<!--{for-else}-->E<!--{/for}-->', 'E',
            '递减型零次迭代');
        $this->expectOutput('<!--{for $i = 0; $i < 0; $i++}-->B<!--{for-else}--><!--{if $n == 0}-->Z<!--{else}-->N<!--{/if}-->{$t}<!--{/for}-->',
            'Zx', 'else 体内含 if/else 指令与变量输出', array('n' => 0, 't' => 'x'));
    }

    /** 契约 2：循环至少迭代一次 → else 体不输出 */
    public function testNonEmptyState()
    {
        $this->expectOutput('<!--{for $i = 0; $i < 3; $i++}-->{$i}<!--{for-else}-->EMPTY<!--{/for}-->', '012',
            '三次迭代 → 循环体输出，else 体不输出');
        $this->expectOutput('<!--{for $i = 0; $i < 3; $i++}-->{$i}<!--{for-else}-->EMPTY<!--{/for}-->A', '012A',
            '循环之后的内容照常输出');
        $this->expectOutput('<!--{for $i = 0; $i < 1; $i++}-->{$i}<!--{for-else}-->EMPTY<!--{/for}-->', '0',
            '单次迭代不走 else 体');
        $tpl = '<!--{for $i = 0; $i < $n; $i++}-->{$i}<!--{for-else}-->EMPTY<!--{/for}-->';
        $this->expectOutput($tpl, '012', '同一模板：上界 3 → 循环体', array('n' => 3));
        $this->expectOutput($tpl, 'EMPTY', '同一模板：上界 0 → else 体', array('n' => 0));
    }

    /** 契约 1b：与 loop-else / foreach-else 行为一致（空态判定同为零次迭代） */
    public function testSiblingConsistency()
    {
        $tpl = '<!--{loop $rows AS $v}-->L{$v}<!--{loop-else}-->LE<!--{/loop}-->'
            . '|<!--{foreach $rows as $v}-->F{$v}<!--{foreach-else}-->FE<!--{/foreach}-->'
            . '|<!--{for $i = 0; $i < count($rows); $i++}-->O<!--{for-else}-->OE<!--{/for}-->';
        $this->expectOutput($tpl, 'LE|FE|OE', '空数据源：三种循环的 else 体全部执行', array('rows' => array()));
        $this->expectOutput($tpl, 'LaLb|FaFb|OO', '非空数据源：三种循环均走循环体，else 体均不输出',
            array('rows' => array('a', 'b')));
    }

    /** 契约 2b：提前跳出（{break}/{continue}）不属于空态——不走 else 体 */
    public function testBreakContinueNotEmpty()
    {
        $this->expectOutput(
            '<!--{for $i = 0; $i < 5; $i++}-->{$i}<!--{if $i == 1}--><!--{break}--><!--{/if}-->x<!--{for-else}-->EMPTY<!--{/for}-->',
            '0x1',
            '首迭代后 {break}：已迭代过，不走 else 体'
        );
        $this->expectOutput(
            '<!--{for $i = 0; $i < 3; $i++}--><!--{if $i == 1}--><!--{continue}--><!--{/if}-->{$i}<!--{for-else}-->EMPTY<!--{/for}-->',
            '02',
            '{continue}：已迭代过，不走 else 体'
        );
        $this->expectOutput(
            '<!--{for $i = 0; $i < 1; $i++}--><!--{break}--><!--{for-else}-->EMPTY<!--{/for}-->T',
            'T',
            '首迭代即 {break} 且循环体无输出：不走 else 体，循环后内容照常'
        );
    }

    /** 契约 1c：嵌套——for-else 归属最近未闭合的 for */
    public function testNesting()
    {
        $this->expectOutput(
            '<!--{for $i = 0; $i < 2; $i++}--><!--{for $j = 0; $j < $i; $j++}-->J<!--{for-else}-->e<!--{/for}--><!--{/for}-->',
            'eJ',
            '内层 for-else：外层第 1 轮内层零次迭代走 else，第 2 轮走循环体'
        );
        $this->expectOutput(
            '<!--{for $i = 0; $i < 2; $i++}--><!--{for $j = 0; $j < 0; $j++}-->J<!--{for-else}-->e{$i}<!--{/for}--><!--{/for}-->',
            'e0e1',
            '内层 for-else 每轮独立判定空态'
        );
        $this->expectOutput(
            '<!--{for $i = 0; $i < 0; $i++}-->B<!--{for-else}--><!--{loop $rows AS $v}-->[{$v}]<!--{/loop}-->E<!--{/for}-->',
            '[a][b]E',
            'for-else 体内含 loop 循环', array('rows' => array('a', 'b'))
        );
        $this->expectOutput(
            '<!--{for $i = 0; $i < 0; $i++}-->B<!--{for-else}--><!--{for $j = 0; $j < 2; $j++}-->{$j}<!--{/for}-->E<!--{/for}-->',
            '01E',
            'for-else 体内含 for 循环'
        );
        $this->expectOutput(
            '<!--{loop $rows AS $v}--><!--{for $i = 0; $i < 0; $i++}-->B<!--{for-else}-->[{$v}]<!--{/for}--><!--{/loop}-->',
            '[a][b]',
            'loop 循环体内的 for-else 逐轮走 else 体', array('rows' => array('a', 'b'))
        );
    }

    /** 契约 4：取消弃用——for-else 不再触发 directive:for-else 弃用通知 */
    public function testDeprecationRemoved()
    {
        Zandy_Template::clearDeprecations();
        $this->compile('<!--{for $i = 0; $i < 1; $i++}-->X<!--{for-else}-->尾<!--{/for}-->');
        $this->assertTrue(Zandy_Template::getDeprecations() === array(),
            'for-else 编译不触发弃用通知（语义已修正为空态分支）',
            '实际 ' . var_export(Zandy_Template::getDeprecations(), true));
        Zandy_Template::clearDeprecations();

        $keys = $this->renderDumpDeprecationKeys('<!--{for $i = 0; $i < 0; $i++}-->X<!--{for-else}-->尾<!--{/for}-->');
        $this->assertTrue($keys === '', '渲染进程编译 for-else 零弃用通知', '实际 ' . var_export($keys, true));
    }

    /** 契约 3+6：产物形态（迭代标志与 foreach-else 同款）、php -l、确定性、5.6 兼容形态 */
    public function testProductShape()
    {
        $code = $this->compile('<!--{for $i = 0; $i < 0; $i++}-->B<!--{for-else}-->E<!--{/for}-->');
        $this->assertTrue(preg_match('/\$(__zpte_for_had_\w+)=false;for\(\$i = 0; \$i < 0; \$i\+\+\)\{\$\1=true;/', $code, $m) === 1,
            '产物形态：$had=false; for(表达式){ $had=true;', var_export($code, true));
        $this->assertTrue(isset($m[1]) && strpos($code, '}if(!$' . $m[1] . '){') !== false,
            '产物形态：}if(!$had){ else 体 }', var_export($code, true));
        $this->assertTrue($this->compile('<!--{for $i = 0; $i < 0; $i++}-->B<!--{for-else}-->E<!--{/for}-->') === $code,
            '产物确定性：同模板两次编译逐字节一致');

        $tmp = tempnam(sys_get_temp_dir(), 'zpte_fe_prod_') . '.php';
        file_put_contents($tmp, (Zandy_Template::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ') . $code);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $o, $c);
        @unlink($tmp);
        $this->assertTrue($c === 0, 'for-else 产物 php -l 通过', implode("\n", $o));
        $this->assertTrue(strpos($code, '??') === false && strpos($code, '?->') === false
            && preg_match('/\bfn\s*\(/', $code) === 0, '产物无 5.6 后新语法');
    }

    /** 契约 5：挂靠规则不变（必须直接位于 for 内、至多一个） */
    public function testValidationUnchanged()
    {
        $this->assertTrue(Zandy_Template::validateDetailed('<!--{for $i = 0; $i < 2; $i++}-->X<!--{for-else}-->Y<!--{/for}-->') === array(),
            'validateDetailed：规范 for-else 零诊断');
        $diags = Zandy_Template::validateDetailed('X<!--{for-else}-->Y');
        $this->assertTrue(count($diags) === 1 && $diags[0]['code'] === 'ZPTE105',
            'validateDetailed：循环外的 for-else → ZPTE105', var_export($diags, true));
        $diags = Zandy_Template::validateDetailed('<!--{for $i = 0; $i < 2; $i++}-->X<!--{for-else}-->A<!--{for-else}-->B<!--{/for}-->');
        $this->assertTrue(count($diags) === 1 && $diags[0]['code'] === 'ZPTE105',
            'validateDetailed：同一 for 内重复 for-else → ZPTE105', var_export($diags, true));
        $diags = Zandy_Template::validateDetailed('<!--{foreach $rows as $v}-->X<!--{for-else}-->Y<!--{/foreach}-->');
        $this->assertTrue(count($diags) === 1 && $diags[0]['code'] === 'ZPTE105',
            'validateDetailed：for-else 挂在 foreach 上 → ZPTE105', var_export($diags, true));
        $diags = Zandy_Template::validateDetailed('<!--{for $i = 0; $i < 2; $i++}--><!--{if true}--><!--{for-else}-->Y<!--{/if}--><!--{/for}-->');
        $this->assertTrue(count($diags) >= 1 && $diags[0]['code'] === 'ZPTE105',
            'validateDetailed：被 if 隔开的 for-else → ZPTE105', var_export($diags, true));
        $this->expectHalt('X<!--{for-else}-->Y', 'for-else', '循环外的 for-else → 编译期 halt');
    }

    /** 契约 6：不带 for-else 的 for 循环语义不变 */
    public function testPlainForUnchanged()
    {
        $this->expectOutput('<!--{for $i = 0; $i < 3; $i++}-->{$i}<!--{/for}-->', '012', '普通 for 循环输出不变');
        $this->expectOutput('<!--{for $i = 0; $i < 0; $i++}-->B<!--{/for}-->A', 'A', '普通 for 零次迭代输出不变');
        $this->expectOutput('<!--{for $i = 0; $i < 5; $i++}--><!--{if $i == 2}--><!--{break}--><!--{/if}-->{$i}<!--{/for}-->', '01',
            '普通 for + {break} 输出不变');
        $this->expectOutput(
            '<!--{for $i = 0; $i < 2; $i++}--><!--{for $j = 0; $j < 2; $j++}-->{$i}{$j}<!--{/for}--><!--{/for}-->',
            '00011011',
            '普通嵌套 for 输出不变'
        );
        $this->expectOutput('<!--{for $i = 0; $i < 3; $i++}-->{$i}<!--{/for}-->', '012', 'nowdoc 产物模式下 for 输出一致',
            array(), array('tpl_product_syntax' => 'nowdoc'));
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template for-else 空态分支语义测试\n";
        echo "========================================\n\n";

        $this->testEmptyState();
        $this->testNonEmptyState();
        $this->testSiblingConsistency();
        $this->testBreakContinueNotEmpty();
        $this->testNesting();
        $this->testDeprecationRemoved();
        $this->testProductShape();
        $this->testValidationUnchanged();
        $this->testPlainForUnchanged();

        $ok = $this->summary('for-else 空态分支语义');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ForElseSemanticsTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
