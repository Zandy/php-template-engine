<?php
/**
 * 插件缺陷回归测试
 *
 * 覆盖 bug 猎手确认可复现的两项插件缺陷：
 *
 * 1.9 三级及以上模板继承 leaf 的 block 覆盖失效
 *     - 每层递归先把父模板 block 替换掉，返回给上层的父内容已无 block 标记，
 *       上层（尤其 leaf）无法再覆盖 → 修复后逐层收集继承链再自底向上合并
 *     - {parent} 链同理需要保留每一层的父内容
 *
 * 1.12 片段缓存块首节点为指令时 503（编译产物语法错误）或静默空输出
 *     - 块内容以 loop/foreach/if 等指令开头 → 编译产物 Parse error
 *     - 块内容以 {$var} 等输出节点开头 → 空串被写入缓存
 *     - 缓存未命中与命中两条路径都必须输出完整块渲染结果
 *
 * 渲染用例一律子进程隔离：编译产物语法错误在 PHP 5.6 下是不可捕获的
 * fatal error，进程内 eval 会直接终止套件（掩盖真实断言）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/template-inheritance.php';
require_once __DIR__ . '/../plugins/fragment-cache.php';

class PluginDefectsTest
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

    /**
     * 在子进程中执行场景脚本
     *
     * @param string $code 完整 PHP 代码（不含 <?php）
     * @return array status / output
     */
    private static function runScenario($code)
    {
        $script = sys_get_temp_dir() . '/zte_pd_run_' . uniqid() . '.php';
        file_put_contents($script, "<?php\nerror_reporting(E_ALL);\n" . $code);
        $lines = array();
        $status = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $lines, $status);
        @unlink($script);
        return array('status' => $status, 'output' => implode("\n", $lines));
    }

    /** 子进程公共前置：加载引擎 + 插件 + 站点配置 */
    private static function bootstrapCode($root)
    {
        $siteConf = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'cache/',
            'tplDir' => $root . 'tpl/',
        );
        $code = 'require_once ' . var_export(dirname(__DIR__) . '/Template.php', true) . ";\n";
        $code .= 'require_once ' . var_export(dirname(__DIR__) . '/plugins/template-inheritance.php', true) . ";\n";
        $code .= 'require_once ' . var_export(dirname(__DIR__) . '/plugins/fragment-cache.php', true) . ";\n";
        $code .= '$GLOBALS["siteConf"] = ' . var_export($siteConf, true) . ";\n";
        return $code;
    }

    /** 继承场景：渲染入口模板，返回子进程输出 */
    private static function renderInheritance(array $files, $entry)
    {
        $root = self::makeRoot('zte_pd_inh_');
        foreach ($files as $name => $content) {
            self::writeTemplate($root, $name, $content);
        }
        $code = self::bootstrapCode($root);
        $code .= 'echo "OUT[" . Zandy_Template::outString(' . var_export($entry, true)
            . ', ' . var_export($root . 'tpl/', true)
            . ', ' . var_export($root . 'cache/', true)
            . ', true) . "]";' . "\n";
        return self::runScenario($code);
    }

    /** 片段缓存场景：同一编译产物连续渲染两次（miss + hit），同时回读缓存内容 */
    private static function renderFragment($template, array $vars)
    {
        $root = self::makeRoot('zte_pd_frag_');
        $code = self::bootstrapCode($root);
        $code .= '$tpl = ' . var_export($template, true) . ";\n";
        $code .= '$_cacheDir = ' . var_export($root . 'cache/', true) . ";\n";
        $code .= '$_compiled = Zandy_Template::parse($tpl, ' . var_export($root . 'tpl/', true) . ', $_cacheDir);' . "\n";
        $code .= 'extract(' . var_export($vars, true) . ", EXTR_SKIP);\n";
        $code .= "ob_start();\neval(\$_compiled);\n\$o1 = ob_get_clean();\n";
        $code .= "ob_start();\neval(\$_compiled);\n\$o2 = ob_get_clean();\n";
        $code .= 'echo "OUT1[" . $o1 . "]OUT2[" . $o2 . "]";' . "\n";
        $result = self::runScenario($code);
        $result['cacheFiles'] = glob($root . 'cache/fragments/*.cache');
        $result['root'] = $root;
        return $result;
    }

    /** 递归删除临时目录 */
    private static function rmrf($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '*') as $f) {
            is_dir($f) ? self::rmrf(rtrim($f, '/') . '/') : @unlink($f);
        }
        @rmdir($dir);
    }

    public function run()
    {
        echo "========================================\n";
        echo "插件缺陷回归测试（1.9 / 1.12）\n";
        echo "========================================\n\n";

        $this->testInheritanceLeafOverride();
        $this->testInheritanceParentChain();
        $this->testInheritanceAppendPrependChain();
        $this->testInheritanceNestedBlockStillWorks();

        $this->testFragmentCacheDirectiveFirst();
        $this->testFragmentCacheVariableFirst();

        foreach (self::$roots as $root) {
            self::rmrf($root);
        }

        echo "\n===== 插件缺陷测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    // ---------- 1.9 模板继承 ----------

    /**
     * bug 报告原始复现：L1 定义 a/b，L2 覆盖 a，L3 覆盖 b，leaf 覆盖 b
     * 预期 A=[MA] B=[CHILD-B]（历史实现 B=[PB]，leaf 覆盖被丢弃）
     */
    private function testInheritanceLeafOverride()
    {
        $files = array(
            'L1.htm' => 'A=[<!--{block name="a"}-->PA<!--{/block}-->] B=[<!--{block name="b"}-->PB<!--{/block}-->]',
            'L2.htm' => '<!--{extends L1.htm}--><!--{block name="a"}-->MA<!--{/block}-->',
            'L3.htm' => '<!--{extends L2.htm}--><!--{block name="b"}-->CB<!--{/block}-->',
            'child.htm' => '<!--{extends L3.htm}--><!--{block name="b"}-->CHILD-B<!--{/block}-->',
        );
        $r = self::renderInheritance($files, 'child.htm');
        $this->assertTrue(
            strpos($r['output'], 'A=[MA] B=[CHILD-B]') !== false,
            '1.9 四级继承：leaf 的 block 覆盖最终生效',
            '实际: ' . $r['output']
        );
    }

    /** {parent} 链跨越多层时，每一层父内容都必须保留 */
    private function testInheritanceParentChain()
    {
        $files = array(
            'B1.htm' => '[<!--{block name="a"}-->A1<!--{/block}-->]',
            'B2.htm' => '<!--{extends B1.htm}--><!--{block name="a"}-->A2(<!--{parent}-->)<!--{/block}-->',
            'B3.htm' => '<!--{extends B2.htm}--><!--{block name="a"}-->A3(<!--{parent}-->)<!--{/block}-->',
            // leaf1 不再覆盖 a：应输出 A3(A2(A1))
            'leaf1.htm' => '<!--{extends B3.htm}-->',
            // leaf2 覆盖 a 并调用 parent：应拿到整条父链 A3(A2(A1))
            'leaf2.htm' => '<!--{extends B3.htm}--><!--{block name="a"}-->C(<!--{parent}-->)<!--{/block}-->',
        );
        $r1 = self::renderInheritance($files, 'leaf1.htm');
        $this->assertTrue(
            strpos($r1['output'], 'A3(A2(A1))') !== false,
            '1.9 {parent} 链：无 leaf 覆盖时三层父内容完整',
            '实际: ' . $r1['output']
        );
        $r2 = self::renderInheritance($files, 'leaf2.htm');
        $this->assertTrue(
            strpos($r2['output'], 'C(A3(A2(A1)))') !== false,
            '1.9 {parent} 链：leaf 覆盖后仍能取到整条父链',
            '实际: ' . $r2['output']
        );
    }

    /** append/prepend 跨越三级继承时按层累加 */
    private function testInheritanceAppendPrependChain()
    {
        $files = array(
            'C1.htm' => '[<!--{block name="a"}-->BASE<!--{/block}-->]',
            'C2.htm' => '<!--{extends C1.htm}--><!--{block name="a" append}-->+L2<!--{/block}-->',
            'C3.htm' => '<!--{extends C2.htm}--><!--{block name="a" append}-->+L3<!--{/block}-->',
            'cleaf.htm' => '<!--{extends C3.htm}--><!--{block name="a" prepend}-->CHILD-<!--{/block}-->',
        );
        $r = self::renderInheritance($files, 'cleaf.htm');
        $this->assertTrue(
            strpos($r['output'], 'CHILD-BASE+L2+L3') !== false,
            '1.9 append/prepend 跨多级继承按层累加',
            '实际: ' . $r['output']
        );
    }

    /** 既有能力回归：三层继承 + 嵌套 block 覆盖 */
    private function testInheritanceNestedBlockStillWorks()
    {
        $files = array(
            'layout.htm' => '<head><!--{block name="head"}--><!--{/block}--></head>',
            'base.htm' => '<!--{extends layout.htm}--><!--{block name="head"}--><title><!--{block name="title"}-->默认标题<!--{/block}--></title><!--{/block}-->',
            'page.htm' => '<!--{extends base.htm}--><!--{block name="title"}-->页面标题<!--{/block}-->',
        );
        $r = self::renderInheritance($files, 'page.htm');
        $this->assertTrue(
            strpos($r['output'], '<title>页面标题</title>') !== false
                && strpos($r['output'], '默认标题') === false,
            '1.9 回归：三层继承中的嵌套 block 覆盖保持正常',
            '实际: ' . $r['output']
        );
    }

    // ---------- 1.12 片段缓存 ----------

    /**
     * 块内容首 token 为指令（loop/foreach/if）时：
     * - 编译产物必须语法合法
     * - miss 与 hit 都输出完整渲染结果
     * - 缓存内容等于渲染结果
     */
    private function testFragmentCacheDirectiveFirst()
    {
        $cases = array(
            array(
                'label' => 'loop',
                'tpl' => '<!--{cache key="pf_loop" time="60"}--><!--{loop $a as $x}-->[{$x}]<!--{/loop}--><!--{/cache}-->',
                'vars' => array('a' => array(1, 2)),
                'expect' => '[1][2]',
            ),
            array(
                'label' => 'foreach',
                'tpl' => '<!--{cache key="pf_foreach" time="60"}--><!--{foreach $a as $x}-->{$x};<!--{/foreach}--><!--{/cache}-->',
                'vars' => array('a' => array('U', 'V')),
                'expect' => 'U;V;',
            ),
            array(
                'label' => 'if',
                'tpl' => '<!--{cache key="pf_if" time="60"}--><!--{if $v}-->YES<!--{/if}--><!--{/cache}-->',
                'vars' => array('v' => true),
                'expect' => 'YES',
            ),
            array(
                'label' => '静态文本+loop',
                'tpl' => '<!--{cache key="pf_space" time="60"}--> <!--{loop $a as $x}-->[{$x}]<!--{/loop}--><!--{/cache}-->',
                'vars' => array('a' => array(1, 2)),
                'expect' => ' [1][2]',
            ),
        );

        foreach ($cases as $case) {
            $r = self::renderFragment($case['tpl'], $case['vars']);
            $expectedMarker = 'OUT1[' . $case['expect'] . ']OUT2[' . $case['expect'] . ']';
            $this->assertTrue(
                strpos($r['output'], $expectedMarker) !== false,
                '1.12 缓存块首节点为指令（' . $case['label'] . '）：miss/hit 均完整渲染',
                '实际: ' . substr($r['output'], 0, 300)
            );
            $cached = '';
            if (!empty($r['cacheFiles'])) {
                $data = zte_fragment_unserialize(file_get_contents($r['cacheFiles'][0]));
                $cached = is_array($data) && isset($data['content']) ? $data['content'] : '';
            }
            $this->assertTrue(
                $cached === $case['expect'],
                '1.12 缓存块首节点为指令（' . $case['label'] . '）：缓存内容为完整渲染结果',
                '实际缓存: ' . var_export($cached, true)
            );
        }
    }

    /** 块内容首 token 为 {$var} 等输出节点时不能静默丢内容 */
    private function testFragmentCacheVariableFirst()
    {
        $cases = array(
            array(
                'label' => '{$var}',
                'tpl' => '<!--{cache key="pf_var" time="60"}-->{$v}<!--{/cache}-->',
                'vars' => array('v' => 'V1'),
                'expect' => 'V1',
            ),
            array(
                'label' => '{$var}+静态文本',
                'tpl' => '<!--{cache key="pf_var2" time="60"}-->{$v}-TAIL<!--{/cache}-->',
                'vars' => array('v' => 'V1'),
                'expect' => 'V1-TAIL',
            ),
        );
        foreach ($cases as $case) {
            $r = self::renderFragment($case['tpl'], $case['vars']);
            $expectedMarker = 'OUT1[' . $case['expect'] . ']OUT2[' . $case['expect'] . ']';
            $this->assertTrue(
                strpos($r['output'], $expectedMarker) !== false,
                '1.12 缓存块首节点为输出节点（' . $case['label'] . '）：miss/hit 均完整渲染',
                '实际: ' . substr($r['output'], 0, 300)
            );
            $cached = '';
            if (!empty($r['cacheFiles'])) {
                $data = zte_fragment_unserialize(file_get_contents($r['cacheFiles'][0]));
                $cached = is_array($data) && isset($data['content']) ? $data['content'] : '';
            }
            $this->assertTrue(
                $cached === $case['expect'],
                '1.12 缓存块首节点为输出节点（' . $case['label'] . '）：缓存内容非空且正确',
                '实际缓存: ' . var_export($cached, true)
            );
        }
    }
}

// 直接运行此文件时执行测试
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['PHP_SELF'])) {
    $test = new PluginDefectsTest();
    exit($test->run() ? 0 : 1);
}
