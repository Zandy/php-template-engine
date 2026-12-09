<?php
/**
 * debug-bar 插件守护测试（可视化调试栏）
 *
 * 锁定契约：
 * 1. fail-closed：tpl_debug 未开启时零输出（生产信息泄露面为零）；
 * 2. 开启后输出可视化栏（#zpte-debug-bar + 引擎/请求/模板段），无脚本（CSP 友好）；
 * 3. 变量快照段：tpl_debug_full 门控（未开 = 降级隐藏文案；开启 = 展示且敏感键掩码）；
 * 4. 内部变量不污染模板变量（与 debug-info B-10 同口径：__zpte_db_ 前缀用后即清）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class DebugBarPluginTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $root = self::makeRoot('zpte_dbar_');
        $this->tplDir = $root . 'tpl/';
        $this->cacheDir = $root . 'cache/';
        @mkdir($this->tplDir, 0777, true);
        @mkdir($this->cacheDir, 0777, true);
        // 静态 outString 管线需要 siteConf 环境（与 ConcurrencyP1Test makeEnv 同款）
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 渲染含 debug-bar 指令的模板（静态 outString 管线） */
    private function renderBar($tplSource, $vars = array())
    {
        require_once __DIR__ . '/../plugins/debug-bar.php';
        file_put_contents($this->tplDir . 'bar.htm', $tplSource);
        ob_start();
        $out = Zandy_Template::outString('bar.htm', $this->tplDir, $this->cacheDir, false, $vars);
        ob_end_clean();
        return $out;
    }

    /** 契约 1：tpl_debug 未开启 → 零输出 */
    public function testFailClosedWithoutTplDebug()
    {
        $out = $this->renderBar('A<!--{debug-bar}-->B');
        $this->assertTrue(strpos($out, 'zpte-debug-bar') === false,
            "tpl_debug 未开启时零输出（实际: " . substr($out, 0, 120) . "）");
        $this->assertTrue(strpos($out, 'AB') !== false, '指令本体不残留输出');
    }

    /** 契约 2：开启后输出可视化栏 + 三基础段 + 无脚本 */
    public function testBarRenderedWhenEnabled()
    {
        $GLOBALS['siteConf']['tpl_debug'] = true;
        $out = $this->renderBar('A<!--{debug-bar}-->B');
        $this->assertTrue(strpos($out, 'id="zpte-debug-bar"') !== false, '可视化栏容器输出');
        $this->assertTrue(strpos($out, '引擎') !== false && strpos($out, '请求') !== false
            && strpos($out, '模板') !== false, '引擎/请求/模板三基础段齐备');
        $this->assertTrue(strpos($out, '<script') === false, '栏内无任何脚本（details 原生折叠，CSP 友好）');
        $this->assertTrue(strpos($out, 'A') !== false && strpos($out, 'B') !== false, '不吞模板正文');
        $this->assertTrue(strpos($out, '变量快照') === false, '默认形态不含变量快照段');
        unset($GLOBALS['siteConf']['tpl_debug']);
    }

    /** 契约 3a：full 参数 + tpl_debug_full 未开 → 变量快照降级隐藏 */
    public function testVarsSectionDegradedWithoutFullGate()
    {
        $GLOBALS['siteConf']['tpl_debug'] = true;
        $out = $this->renderBar('<!--{debug-bar full}-->', array('name' => 'DEGRADE_SECRET_XYZ'));
        $this->assertTrue(strpos($out, '变量快照') !== false, 'full 参数声明变量快照段');
        $this->assertTrue(strpos($out, 'tpl_debug_full 未开启') !== false, '完整门禁未开 → 降级隐藏文案');
        $this->assertTrue(strpos($out, 'DEGRADE_SECRET_XYZ') === false, '降级时不泄露变量值');
        unset($GLOBALS['siteConf']['tpl_debug']);
    }

    /** 契约 3b：full 门禁开启 → 变量展示 + 敏感键掩码 */
    public function testVarsSectionMaskedSensitiveKeys()
    {
        $GLOBALS['siteConf']['tpl_debug'] = true;
        $GLOBALS['siteConf']['tpl_debug_full'] = true;
        // 快照口径 = getTemplateVars()（open 模式 = $GLOBALS 顶层键）——与 debug-info 一致；
        // <!--{set}--> 是模板局部作用域，不进快照（历史口径）
        $GLOBALS['app'] = 'demo';
        $GLOBALS['password'] = 'S3cret';
        $GLOBALS['api_key'] = 'ZXQ9';
        $out = $this->renderBar('<!--{debug-bar full}-->');
        $this->assertTrue(strpos($out, '&#039;demo&#039;') !== false, '普通变量快照展示（app=demo，var_export 引号经 HTML 转义）');
        $this->assertTrue(strpos($out, '***隐藏***') !== false, '敏感键掩码输出');
        // 值断言用 var_export 引号形态（'ZXQ9'）：裸子串断言会被环境巧合
        // 命中（CI 容器 HOSTNAME=runner 任务名含断言子串——docker 7 版全红实测）
        $this->assertTrue(strpos($out, '\'S3cret\'') === false, '敏感值不泄露（password）');
        $this->assertTrue(strpos($out, '\'ZXQ9\'') === false, '敏感值不泄露（api_key）');
        // 超全局排除：$_SERVER（含 HOSTNAME 等环境）不进变量快照（V2-09 同族）
        $this->assertTrue(strpos($out, '[HOSTNAME]') === false && strpos($out, '[_SERVER]') === false, '超全局不进变量快照（环境泄露面治理）');
        unset($GLOBALS['siteConf']['tpl_debug'], $GLOBALS['siteConf']['tpl_debug_full'],
            $GLOBALS['app'], $GLOBALS['password'], $GLOBALS['api_key']);
    }

    /** 契约 4：内部变量不污染模板变量（__zpte_db_ 前缀用后即清） */
    public function testInternalVarsNotPollutingTemplateVars()
    {
        $GLOBALS['siteConf']['tpl_debug'] = true;
        $out = $this->renderBar('<!--{set $full = "USER_KEEP"}-->A<!--{debug-bar full}-->B[{$full}]', array());
        $this->assertTrue(strpos($out, 'B[USER_KEEP]') !== false,
            "内部变量不覆盖模板变量 \$full（实际: " . substr($out, 0, 200) . "）");
        unset($GLOBALS['siteConf']['tpl_debug']);
    }

    /** 契约 5b（先于 5a）：fragment-cache 未加载 → 不展示该段（零告警降级） */
    public function testFragmentCacheSectionAbsentWithoutPlugin()
    {
        $GLOBALS['siteConf']['tpl_debug'] = true;
        $out = $this->renderBar('<!--{debug-bar}-->');
        $this->assertTrue(strpos($out, '片段缓存') === false, '插件未加载时零输出该段');
        unset($GLOBALS['siteConf']['tpl_debug']);
    }

    /** 契约 5a：fragment-cache 插件就绪时展示片段缓存段（命中率/热点键） */
    public function testFragmentCacheSectionShown()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';
        $GLOBALS['siteConf']['tpl_debug'] = true;
        Zandy_Template::fragmentRuntimeSet('__zpte_fragment_cache_stats', array(
            'hit' => 7, 'miss' => 3, 'skip' => 1,
            'keys' => array('k1' => array('hit' => 5, 'miss' => 1, 'skip' => 0)),
            'hit_rate' => 70.0,
        ));
        $out = $this->renderBar('<!--{debug-bar}-->');
        $this->assertTrue(strpos($out, '片段缓存') !== false, '片段缓存段展示');
        $this->assertTrue(strpos($out, '70%') !== false, '命中率展示（hit_rate 70.0 → 70%）');
        $this->assertTrue(strpos($out, 'k1(h5/m1)') !== false, '热点键计数展示');
        unset($GLOBALS['siteConf']['tpl_debug']);
        Zandy_Template::fragmentRuntimeSet('__zpte_fragment_cache_stats', array());
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template debug-bar 插件守护测试\n";
        echo "========================================\n\n";

        $this->testFailClosedWithoutTplDebug();
        $this->testBarRenderedWhenEnabled();
        $this->testVarsSectionDegradedWithoutFullGate();
        $this->testVarsSectionMaskedSensitiveKeys();
        $this->testInternalVarsNotPollutingTemplateVars();
        $this->testFragmentCacheSectionAbsentWithoutPlugin();
        $this->testFragmentCacheSectionShown();

        $ok = $this->summary('debug-bar 插件');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new DebugBarPluginTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
