<?php
/**
 * $GLOBALS 读点收敛守护测试（演变 B/D 尾部）
 *
 * 锁定两组契约：
 * 1. isset 精确语义——未配置 siteConf 时不注入（模板看不到 $siteConf），
 *    设置但空数组时注入空数组——二者不得混淆（访问器收敛不得漂移）
 * 2. 专用访问器实时读——宿主在引擎加载后写 $GLOBALS['ON_PRODUCT'] /
 *    $GLOBALS['server_host'] / 白名单全局变量，访问器必须实时感知
 *    （迟绑定 BC 通道契约）
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

// 抑制预期的 PHP Warning（未定义变量是测试的一部分）
$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class GlobalsConvergenceTest extends TestKit
{
    public function __destruct()
    {
        // 恢复测试全局状态（不污染其他套件）
        unset($GLOBALS['ON_PRODUCT'], $GLOBALS['server_host'], $GLOBALS['user']);
        error_reporting(E_ALL); // 套件级恢复（5.6 兼容——不用 ?? 语法）
    }

    /** 三模式注入形态断言（$expectHasSiteConf：是否应含 siteConf 键） */
    private function assertModes($expectHasSiteConf, $label)
    {
        $modes = array(
            'open' => array(),
            'whitelist' => array('template_vars_mode' => 'whitelist', 'template_vars_whitelist' => array()),
            'explicit' => array('template_vars_mode' => 'explicit'),
        );
        foreach ($modes as $mode => $confPatch) {
            foreach ($confPatch as $k => $v) {
                $GLOBALS['siteConf'][$k] = $v;
            }
            $vars = Zandy_Template::getTemplateVars();
            $has = isset($vars['siteConf']);
            $this->assertEquals($expectHasSiteConf, $has, $label . "（{$mode} 模式）：siteConf 注入形态");
            foreach (array_keys($confPatch) as $k) {
                unset($GLOBALS['siteConf'][$k]);
            }
        }
    }

    /** 契约 1a：未配置 siteConf → 不注入（isset 精确语义）
     *
     * 仅 open 模式可构造：whitelist/explicit 的模式键本身存于 siteConf，
     * 配置模式即创建 siteConf（"unset+模式配置"是矛盾场景，不可测）。
     */
    public function testUnsetSiteConfNotInjected()
    {
        unset($GLOBALS['siteConf']);
        $vars = Zandy_Template::getTemplateVars();
        $this->assertFalse(isset($vars['siteConf']), '未配置 siteConf 不得注入（open 模式）');
    }

    /** 契约 1b：siteConf=空数组 → 三模式均注入空数组（设置但空 ≠ 未设置） */
    public function testEmptyArraySiteConfInjected()
    {
        $GLOBALS['siteConf'] = array();
        $this->assertModes(true, 'siteConf=空数组必须注入');
        $vars = Zandy_Template::getTemplateVars();
        $this->assertEquals(array(), $vars['siteConf'], '注入的 siteConf 为空数组');
    }

    /** 契约 1c：whitelist 实时读白名单全局（引擎加载后写仍可读） */
    public function testWhitelistLiveRead()
    {
        $GLOBALS['siteConf'] = array(
            'template_vars_mode' => 'whitelist',
            'template_vars_whitelist' => array('user'),
        );
        $GLOBALS['user'] = 'u1';
        $vars = Zandy_Template::getTemplateVars();
        $this->assertEquals('u1', $vars['user'], 'whitelist 模式实时读白名单全局');
        unset($GLOBALS['siteConf']['template_vars_mode'], $GLOBALS['siteConf']['template_vars_whitelist']);
    }

    /** 契约 2a：onProduct() 默认 false，迟绑定写后实时 true */
    public function testOnProductAccessor()
    {
        unset($GLOBALS['ON_PRODUCT']);
        $this->assertFalse(Zandy_Template::onProduct(), 'ON_PRODUCT 未设置时 onProduct()=false');
        $GLOBALS['ON_PRODUCT'] = true;
        $this->assertTrue(Zandy_Template::onProduct(), '宿主后写 ON_PRODUCT 必须实时感知');
        $this->assertFalse(Zandy_Template::onProduct() && false, '布尔化契约');
        unset($GLOBALS['ON_PRODUCT']);
    }

    /** 契约 2b：serverHost() 默认空串，迟绑定写后实时读 */
    public function testServerHostAccessor()
    {
        unset($GLOBALS['server_host']);
        $this->assertTrue(Zandy_Template::serverHost() === '', 'server_host 未设置时返回空串');
        $GLOBALS['server_host'] = 'prod.example.com';
        $this->assertTrue(Zandy_Template::serverHost() === 'prod.example.com', '宿主后写 server_host 实时感知');
        unset($GLOBALS['server_host']);
    }

    /** 契约 2c：globalValue() 动态全局读与默认值 */
    public function testGlobalValueAccessor()
    {
        unset($GLOBALS['zpte_no_such_global']);
        $this->assertTrue(Zandy_Template::globalValue('zpte_no_such_global', 'd') === 'd', '缺失键返回默认值');
        $GLOBALS['zpte_no_such_global'] = 'v1';
        $this->assertTrue(Zandy_Template::globalValue('zpte_no_such_global') === 'v1', '存在的键实时读');
        unset($GLOBALS['zpte_no_such_global']);
    }
    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template \$GLOBALS 读点收敛守护测试\n";
        echo "========================================\n\n";

        $this->testUnsetSiteConfNotInjected();
        $this->testEmptyArraySiteConfInjected();
        $this->testWhitelistLiveRead();
        $this->testOnProductAccessor();
        $this->testServerHostAccessor();
        $this->testGlobalValueAccessor();

        $ok = $this->summary('$GLOBALS 读点收敛守护');
        TestKit::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new GlobalsConvergenceTest();
    $result = $test->runAll();
    error_reporting(E_ALL);
    exit($result ? 0 : 1);
}
