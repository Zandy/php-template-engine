<?php
/**
 * 块级插件指令嵌套回归测试（v1.15.0 C1）
 *
 * 修复缺陷：parsePlugins 块级匹配用非贪婪 (.*?)，嵌套同名块时：
 *   ① 外层块在第一个闭合标签提前消费——content 错位截断；
 *   ② 孤立闭合标签残留进产物（浏览器当 HTML 注释静默吞掉）。
 *
 * 修复：栈式配对 + 迭代分层替换（replaceBlockDirectivesBalanced）——
 * 由内向外逐层替换，heredoc 接管契约（EOB 终止/重开）数量守恒，
 * 插件 handler 契约零变化。
 *
 * RED 基线（修复前）：AXYXYZ<!--{/custom-loop}-->B（错位 + 残留）
 * GREEN（修复后）：  AXYYZXYYZB（完整嵌套循环）
 *
 * 渲染用例一律子进程隔离：编译产物语法错误在 PHP 5.6 下是不可捕获的
 * fatal error，进程内 eval 会直接终止套件（掩盖真实断言）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/custom-loop.php';

class NestedBlockPluginTest
{
    private $pass = 0;
    private $fail = 0;
    /** @var array 本套件创建的临时根目录（run 结束时递归清理） */
    private static $roots = array();

    private function assertTrue($condition, $message, $detail = '')
    {
        if ($condition) {
            $this->pass++;
            echo "✓ PASS: {$message}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$message}" . ($detail !== '' ? ' —— ' . $detail : '') . "\n";
        }
    }

    /** 创建隔离临时根目录：root/tpl/ 模板目录，root/cache/ 缓存目录 */
    private static function makeRoot($prefix)
    {
        $root = sys_get_temp_dir() . '/' . $prefix . uniqid() . '/';
        @mkdir($root . 'tpl/', 0777, true);
        @mkdir($root . 'cache/', 0777, true);
        self::$roots[] = $root;
        return $root;
    }

    private static function writeTemplate($root, $name, $content)
    {
        file_put_contents($root . 'tpl/' . $name, $content);
    }

    /** 在子进程中执行场景脚本（隔离 fatal error） */
    private static function runScenario($code)
    {
        $script = tempnam(sys_get_temp_dir(), 'zte_nb_') . '.php';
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

    /** 子进程引导（siteConf + 引擎 + custom-loop 插件） */
    private static function bootstrapCode($root)
    {
        return "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export($root . 'tpl/', true)
            . ", 'tplCacheBaseDir' => " . var_export($root . 'cache/', true) . ");\n"
            . "require_once " . var_export(__DIR__ . '/../Template.php', true) . ";\n"
            . "require_once " . var_export(__DIR__ . '/../plugins/custom-loop.php', true) . ";\n";
    }

    /** 渲染模板文件（子进程 outString） */
    private static function renderFile(array $files, $name, array $vars)
    {
        $root = self::makeRoot('zte_nb_');
        foreach ($files as $fn => $content) {
            self::writeTemplate($root, $fn, $content);
        }
        $code = self::bootstrapCode($root);
        $code .= '$out = Zandy_Template::outString(' . var_export($name, true)
            . ', ' . var_export($root . 'tpl/', true) . ', ' . var_export($root . 'cache/', true)
            . ", false, " . var_export($vars, true) . ");\n";
        $code .= 'echo "OUT[" . $out . "]";';
        $result = self::runScenario($code);
        $result['root'] = $root;
        return $result;
    }

    public function run()
    {
        echo "=== 块级插件指令嵌套回归（C1） ===\n";

        // 1. 嵌套 custom-loop：完整配对 + 内外循环语义正确（RED→GREEN 主用例）
        $r = self::renderFile(array(
            'nested.htm' => 'A<!--{custom-loop $rows as $row}-->X<!--{custom-loop $cells as $cell}-->Y<!--{/custom-loop}-->Z<!--{/custom-loop}-->B',
        ), 'nested.htm', array('rows' => array(1, 2), 'cells' => array('c1', 'c2')));
        $this->assertTrue($r['out'] === "OUT[AXYYZXYYZB]\n" || strpos($r['out'], 'OUT[AXYYZXYYZB]') !== false,
            '嵌套 custom-loop 完整配对渲染（2 外层 × 2 内层，X/Y/Z 位置正确）',
            '实际: ' . $r['out']);
        $this->assertTrue(strpos($r['out'], '<!--{/custom-loop}-->') === false,
            '无孤立闭合标签残留', '实际: ' . $r['out']);
        $this->assertTrue($r['exit'] === 0, '嵌套场景子进程零 fatal', 'stderr: ' . substr($r['err'], 0, 200));

        // 2. 三层嵌套
        $r = self::renderFile(array(
            'deep.htm' => 'S<!--{custom-loop $a as $x}-->a<!--{custom-loop $b as $y}-->b<!--{custom-loop $c as $z}-->c<!--{/custom-loop}-->d<!--{/custom-loop}-->e<!--{/custom-loop}-->T',
        ), 'deep.htm', array('a' => array(1), 'b' => array(2), 'c' => array(3)));
        $this->assertTrue(strpos($r['out'], 'OUT[SabcdeT]') !== false,
            '三层嵌套逐层展开', '实际: ' . $r['out']);
        $this->assertTrue(strpos($r['out'], '<!--{/custom-loop}-->') === false,
            '三层嵌套无残留闭合标签');

        // 3. 内层循环次数独立（外层 2 行 × 内层行内 1/2 个 cell 不同）
        $r = self::renderFile(array(
            'mixed.htm' => '<!--{custom-loop $rows as $row}--><<!--{custom-loop $row as $cell}-->·<!--{/custom-loop}-->><!--{/custom-loop}-->',
        ), 'mixed.htm', array('rows' => array(array(1), array(1, 2), array(1, 2, 3))));
        $this->assertTrue(strpos($r['out'], 'OUT[<·><··><···>]') !== false,
            '内层循环次数随外层数据独立（1/2/3 个 ·）', '实际: ' . $r['out']);

        // 4. 多个互不嵌套块一轮处理（单轮语义与历史一致）
        // $a=array(1,2) → 体 "1" 输出两次 = "11"；$b=array(3) → "2" 一次
        $r = self::renderFile(array(
            'multi.htm' => '<!--{custom-loop $a as $x}-->1<!--{/custom-loop}-->MID<!--{custom-loop $b as $y}-->2<!--{/custom-loop}-->',
        ), 'multi.htm', array('a' => array(1, 2), 'b' => array(3)));
        $this->assertTrue(strpos($r['out'], 'OUT[11MID2]') !== false,
            '两个独立块各就各位（不互相干扰）', '实际: ' . $r['out']);

        // 5. 单层行为零变化（修复前基线 START[R][R]END）
        $r = self::renderFile(array(
            'single.htm' => 'START<!--{custom-loop $rows as $row}-->[R]<!--{/custom-loop}-->END',
        ), 'single.htm', array('rows' => array(1, 2)));
        $this->assertTrue(strpos($r['out'], 'OUT[START[R][R]END]') !== false,
            '单层 custom-loop 行为零变化', '实际: ' . $r['out']);

        // 6. 无参块指令（v1.14.0 参数可选形态）在栈式配对下同样工作
        $r = self::renderFile(array(
            'noparam.htm' => 'P<!--{custom-loop $items}-->i<!--{/custom-loop}-->Q',
        ), 'noparam.htm', array('items' => array(1, 2, 3)));
        $this->assertTrue(strpos($r['out'], 'OUT[PiiiQ]') !== false,
            '无参块指令栈式配对正常', '实际: ' . $r['out']);

        // 7. 未闭合块：结构校验明确拦截（halt），不静默渲染错位内容
        $r = self::renderFile(array(
            'unclosed.htm' => 'A<!--{custom-loop $rows as $row}-->X',
        ), 'unclosed.htm', array('rows' => array(1)));
        $this->assertTrue($r['exit'] !== 0 && strpos($r['err'], '不配对') !== false,
            '未闭合块被结构校验明确拦截（halt 报配对错误）', '实际: exit=' . $r['exit'] . ' err: ' . substr($r['err'], 0, 200));

        // 8. 孤立闭合标签（模板语法错误）：结构校验明确拦截，不静默错位
        $r = self::renderFile(array(
            'orphan.htm' => 'A<!--{/custom-loop}-->B<!--{custom-loop $a as $x}-->C<!--{/custom-loop}-->D',
        ), 'orphan.htm', array('a' => array(1)));
        $this->assertTrue($r['exit'] !== 0 && strpos($r['err'], "多余的 '/custom-loop'") !== false,
            '孤立闭合被结构校验明确拦截（halt 报多余闭合）', '实际: exit=' . $r['exit'] . ' err: ' . substr($r['err'], 0, 200));

        echo "\n结果: {$this->pass} 通过 / {$this->fail} 失败\n";
        return $this->fail === 0;
    }

    /** 套件结束时清理临时根目录 */
    public static function tearDown()
    {
        foreach (self::$roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            foreach (glob($root . '*', GLOB_MARK) as $item) {
                is_dir($item) ? self::rmrf($item) : @unlink($item);
            }
            @rmdir($root);
        }
    }

    private static function rmrf($dir)
    {
        foreach (glob($dir . '*', GLOB_MARK) as $item) {
            is_dir($item) ? self::rmrf($item) : @unlink($item);
        }
        @rmdir($dir);
    }
}

$t = new NestedBlockPluginTest();
$ok = $t->run();
NestedBlockPluginTest::tearDown();
exit($ok ? 0 : 1);
