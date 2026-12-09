<?php
/**
 * 弃用通知系统测试（业界通行 deprecation 通道）
 *
 * 锁定契约：
 * 1. 注册级：registerDirective/registerFunction 第 4 参 options['deprecated']
 *    → 编译使用时触发 E_USER_DEPRECATED + 计入 getDeprecations()；
 * 2. 核心级：{time}/{now}/{date}/{CONST_NAME} 输出形态（v1.19 由 {| 函数输出}
 *    取代）→ 编译使用即通知；for-else 语义已修正为空态分支，不弃用；
 * 3. 去重：同键每进程只触发一次；
 * 4. 清理：clearDeprecations() 后归零；
 * 5. 静默：渲染产物不受弃用影响（通知零副作用）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class DeprecationSystemTest extends TestKit
{
    private $tplDir;
    private $cacheDir;
    private $notices = array();

    public function __construct()
    {
        $root = self::makeRoot('zpte_dep_');
        $this->tplDir = $root . 'tpl/';
        $this->cacheDir = $root . 'cache/';
        @mkdir($this->tplDir, 0777, true);
        @mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        // E_USER_DEPRECATED 捕获（不动其余级别）
        set_error_handler(function ($no, $msg) {
            if ($no === E_USER_DEPRECATED) {
                $this->notices[] = $msg;
                return true;
            }
            return false; // 走默认
        });
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 契约 1a：注册级指令弃用——收集器记录 + 渲染零副作用
     * （E_USER_DEPRECATED 经引擎 zpte_error_handler 叠加日志通道，静默设计） */
    public function testDirectiveDeprecation()
    {
        Zandy_Template::clearDeprecations();
        Zandy_Template::registerDirective('dep-widget-test', function ($content, $params, $context) {
            return '<w>' . $content . '</w>';
        }, 'after', array('deprecated' => array(
            'since' => '1.18',
            'use' => 'component 指令',
            'message' => 'dep-widget-test 已由 component 取代',
        )));
        file_put_contents($this->tplDir . 'dep.htm', 'A<!--{dep-widget-test}-->内<!--{/dep-widget-test}-->B');
        ob_start();
        $out = Zandy_Template::outString('dep.htm', $this->tplDir, $this->cacheDir);
        ob_end_clean();
        $this->assertTrue(strpos($out, '<w>内</w>') !== false, '渲染产物不受弃用影响');
        $deps = Zandy_Template::getDeprecations();
        $this->assertTrue(count($deps) === 1 && $deps[0]['key'] === 'directive:dep-widget-test', 'getDeprecations 收集');
        // 去重：二次编译不再新增
        ob_start();
        Zandy_Template::outString('dep.htm', $this->tplDir, $this->cacheDir);
        ob_end_clean();
        $this->assertTrue(count(Zandy_Template::getDeprecations()) === 1, '同键去重（第二次编译不再触发）');
    }

    /** 契约 1b：注册级过滤器弃用 */
    public function testFunctionDeprecation()
    {
        Zandy_Template::clearDeprecations();
        $this->notices = array();
        Zandy_Template::registerFunction('dep_upper_test', function ($value, $params = '') {
            return "strtoupper($value)"; // codegen 范式：返回 PHP 表达式串
        }, 'after', array(
            'deprecated' => array('since' => '1.18', 'use' => 'upper'),
        ));
        file_put_contents($this->tplDir . 'f.htm', '{$t|dep_upper_test}');
        ob_start();
        $out = Zandy_Template::outString('f.htm', $this->tplDir, $this->cacheDir, false, array('t' => 'abc'));
        ob_end_clean();
        $this->assertTrue(strpos($out, 'ABC') !== false, '过滤器产物正常');
        $deps = Zandy_Template::getDeprecations();
        $found = false;
        foreach ($deps as $dep) {
            if ($dep['key'] === 'function:dep_upper_test') {
                $found = true;
            }
        }
        $this->assertTrue($found, '过滤器弃用收集（function:dep_upper_test）');
    }

    /** 契约 2：核心级弃用——{time}/{now}/{date}/{CONST_NAME} 输出形态（v1.19 由 {| 函数输出} 取代）→ 编译使用即通知 */
    public function testCoreOutputDeprecation()
    {
        Zandy_Template::clearDeprecations();
        file_put_contents($this->tplDir . 'od.htm', '{time}{now}{date "Y-m-d"}{PHP_EOL}');
        ob_start();
        Zandy_Template::outString('od.htm', $this->tplDir, $this->cacheDir);
        ob_end_clean();
        $deps = Zandy_Template::getDeprecations();
        $keys = array();
        foreach ($deps as $dep) {
            $keys[] = $dep['key'];
        }
        $this->assertTrue(in_array('output:time', $keys, true) && in_array('output:now', $keys, true)
            && in_array('output:date', $keys, true) && in_array('output:const', $keys, true),
            '核心弃用 key（output:time / output:now / output:date / output:const）', var_export($keys, true));
        foreach ($deps as $dep) {
            if ($dep['key'] === 'output:time') {
                $this->assertTrue(strpos($dep['message'], '{|time}') !== false, '弃用消息含替代写法');
            }
        }

        // for-else：v1.19.0 语义修正为空态分支（与 loop-else / foreach-else 统一），
        // 不再是误导形态——不触发弃用；渲染按空态分支语义输出
        //（断言"不含 for-else 键"而非列表为空：上一用例注册的弃用插件在每次
        // 编译都会重新触发自身通知——注册级弃用的既有语义）
        Zandy_Template::clearDeprecations();
        file_put_contents($this->tplDir . 'fe.htm', '<!--{for $i = 0; $i < 0; $i++}-->X<!--{for-else}-->尾<!--{/for}-->');
        ob_start();
        $out = Zandy_Template::outString('fe.htm', $this->tplDir, $this->cacheDir);
        ob_end_clean();
        $keys = array();
        foreach (Zandy_Template::getDeprecations() as $dep) {
            $keys[] = $dep['key'];
        }
        $this->assertTrue(!in_array('directive:for-else', $keys, true), 'for-else 语义已修正：不再触发 directive:for-else 弃用',
            '实际 ' . var_export($keys, true));
        $this->assertTrue($out === '尾', 'for-else 空态分支：零次迭代输出 else 体', var_export($out, true));
    }

    /** 契约 4：clearDeprecations 归零 */
    public function testClearDeprecations()
    {
        Zandy_Template::clearDeprecations();
        $this->assertTrue(Zandy_Template::getDeprecations() === array(), '清空后归零');
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template 弃用通知系统测试\n";
        echo "========================================\n\n";

        $this->testDirectiveDeprecation();
        $this->testFunctionDeprecation();
        $this->testCoreOutputDeprecation();
        $this->testClearDeprecations();

        $ok = $this->summary('弃用通知系统');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new DeprecationSystemTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
