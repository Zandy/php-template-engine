<?php
/**
 * 弃用通知系统测试（业界通行 deprecation 通道）
 *
 * 锁定契约：
 * 1. 注册级：registerDirective/registerFunction 第 4 参 options['deprecated']
 *    → 编译使用时触发 E_USER_DEPRECATED + 计入 getDeprecations()；
 * 2. 核心级：for-else（历史语义=循环结束标记）→ 编译使用即通知；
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
        $root = self::makeRoot('zte_dep_');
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
     * （E_USER_DEPRECATED 经引擎 zte_error_handler 叠加日志通道，静默设计） */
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

    /** 契约 2：核心 for-else 弃用（历史语义=循环结束标记） */
    public function testCoreForElseDeprecation()
    {
        Zandy_Template::clearDeprecations();
        file_put_contents($this->tplDir . 'fe.htm', '<!--{for $i = 0; $i < 1; $i++}-->X<!--{for-else}-->尾<!--{/for}-->');
        ob_start();
        Zandy_Template::outString('fe.htm', $this->tplDir, $this->cacheDir);
        ob_end_clean();
        $deps = Zandy_Template::getDeprecations();
        $found = false;
        foreach ($deps as $dep) {
            if ($dep['key'] === 'directive:for-else') {
                $found = true;
            }
        }
        $this->assertTrue($found, '核心弃用 key（directive:for-else）');
        foreach ($deps as $dep) {
            if ($dep['key'] === 'directive:for-else') {
                $this->assertTrue(strpos($dep['message'], '循环结束标记') !== false, '弃用消息含语义说明');
            }
        }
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
        $this->testCoreForElseDeprecation();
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
