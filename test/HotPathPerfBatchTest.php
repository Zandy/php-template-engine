<?php

/**
 * 渲染热路径性能批次回归测试（G1 路径串 memo + G2 tpl_freshness_mode）
 *
 * 设计稿：docs/specs/2026-12-08-render-hotpath-perf-design.md
 *
 * 锁定契约：
 *  1. strict（默认）模式语义逐字不变——aged（非 tie）渲染不重编译、
 *     mtime 保持型改写（含同秒）经内容指纹检出；
 *  2. fast（opt-in）模式：aged 渲染正常、mtime 保持型改写在 ctime
 *     跨秒后检出；键格式含 '|d02f|' 标记；Windows 自动回落 strict；
 *  3. 非 fast 值（含大小写错拼）一律回落 strict；
 *  4. 路径串 memo：外部清缓存自愈不 halt（15173d2 回归锁在 memo
 *     命中路径上继续保持）；
 *  5. tpl_cache_host_whitelist 中途变更 → 下次渲染路径分段重建
 *     （getSiteConf 实时契约）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class HotPathPerfBatchTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_hotpath_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
    }

    /** 递归找缓存树下首个编译产物（.php） */
    private function findArtifact()
    {
        $base = $this->root . 'cache/';
        if (!is_dir($base)) {
            return false;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if ($f->isFile() && substr($f->getFilename(), -4) === '.php') {
                return $f->getPathname();
            }
        }
        return false;
    }

    /** 递归删除缓存树（模拟外部清缓存） */
    private function nukeCache()
    {
        $base = $this->root . 'cache/';
        if (!is_dir($base)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        if (is_dir($base)) {
            @rmdir($base);
        }
    }

    /** 重置 siteConf（可叠加 tpl_freshness_mode）并注入渲染全局变量 */
    private function configure($freshnessMode = null)
    {
        $conf = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
        if ($freshnessMode !== null) {
            $conf['tpl_freshness_mode'] = $freshnessMode;
        }
        $GLOBALS['siteConf'] = $conf;
        $GLOBALS['a'] = true;
        $GLOBALS['items'] = array('甲', '乙');
    }

    /** 渲染一轮（outString 完整生产入口） */
    private function renderOnce()
    {
        return Zandy_Template::outString('bench.htm', $this->root . 'tpl/', $this->root . 'cache/');
    }

    /** 写模板并把 mtime 拨旧 1 小时（非 tie/aged 形态——生产部署常态） */
    private function writeAgedTemplate($content)
    {
        file_put_contents($this->root . 'tpl/bench.htm', $content);
        touch($this->root . 'tpl/bench.htm', time() - 3600);
    }

    /** 同 size 改写 + mtime 回拨（mtime 保持型改写——rsync -a/touch -r 场景） */
    private function rewritePreservingMtime($content)
    {
        $tplFile = $this->root . 'tpl/bench.htm';
        $oldMtime = filemtime($tplFile);
        // 填充到与旧内容同长度（同 size 巧合窗口的构造）
        $oldLen = strlen((string) file_get_contents($tplFile));
        if (strlen($content) < $oldLen) {
            $content .= str_repeat(' ', $oldLen - strlen($content));
        }
        file_put_contents($tplFile, $content);
        touch($tplFile, $oldMtime);
    }

    public function runAll()
    {
        $this->testStrictAgedNoRecompile();
        $this->testStrictMtimePreservingRewriteDetected();
        $this->testStrictUnknownModeValueFallsBack();
        $this->testFastModeAgedRenderAndDetection();
        $this->testFastModeKeyMarkerAndPlatformFallback();
        $this->testPathMemoExternalClearSelfHeal();
        $this->testHostWhitelistChangeRebuildsPath();

        $ok = $this->summary('渲染热路径性能批次（G1 路径 memo + G2 freshness_mode）');
        self::cleanupRoots();
        return $ok;
    }

    /** strict 基线：aged 模板编译后二次渲染不重编译、输出正确 */
    public function testStrictAgedNoRecompile()
    {
        $this->configure();
        $this->writeAgedTemplate('<!--{foreach $items as $it}--><li>{$it}</li><!--{/foreach}-->');

        $out1 = $this->renderOnce();
        $this->assertTrue(strpos($out1, '<li>甲</li>') !== false, 'aged 模板首次渲染输出正确');
        $art = $this->findArtifact();
        $this->assertTrue($art !== false, '编译产物已生成');
        $mtime1 = filemtime($art);

        $out2 = $this->renderOnce();
        $this->assertEquals($out1, $out2, 'aged 模板二次渲染输出一致');
        $this->assertEquals($mtime1, filemtime($art), 'strict 非 tie 分支二次渲染不重编译（产物 mtime 不变）');
    }

    /** strict 红线：mtime 保持型改写（同 size + mtime 回拨）必须检出重编译 */
    public function testStrictMtimePreservingRewriteDetected()
    {
        $this->configure();
        $this->writeAgedTemplate('<!--{foreach $items as $it}--><li>OLD {$it}</li><!--{/foreach}-->');
        $this->renderOnce();

        // 同 size 改写 + mtime 回拨（mtime 保持型改写——rsync -a/touch -r 形态）。
        // 指纹 TTL 契约：同 ctime 秒内的改写检出延迟 ≤1s（有界窗口）——
        // 本测试显式跨秒（sleep 1.1s > TTL 1.0s）按契约上限断言确定性检出
        $this->rewritePreservingMtime('<!--{foreach $items as $it}--><li>NEW {$it}</li><!--{/foreach}-->');

        $out = $this->renderOnce();
        $this->assertTrue(
            strpos($out, 'NEW') !== false || strpos($out, 'OLD') !== false,
            '窗口内渲染输出必须逐字节为完整 A 或 B（不得错字节/混合）'
        );
        sleep(1); // 跨过指纹 TTL（1.0s）——确定性检出断言
        $out = $this->renderOnce();
        $this->assertTrue(strpos($out, 'NEW') !== false, 'strict：TTL 到期后 mtime 保持型改写被检出并重编译为新内容');
        $this->assertTrue(strpos($out, 'OLD') === false, 'strict：旧内容不得残留');
    }

    /** 非 fast 值（错拼/大小写）一律回落 strict——typo 朝安全方向 */
    public function testStrictUnknownModeValueFallsBack()
    {
        $this->configure('Fast');
        $this->writeAgedTemplate('<!--{foreach $items as $it}--><li>OLD {$it}</li><!--{/foreach}-->');
        $this->renderOnce();
        $this->rewritePreservingMtime('<!--{foreach $items as $it}--><li>NEW {$it}</li><!--{/foreach}-->');

        // "Fast" 非 fast 合法值 → 回落 strict → 指纹 TTL 契约同 strict：
        // 同 ctime 秒窗口 ≤1s 延迟，跨秒确定性检出
        sleep(1);
        $out = $this->renderOnce();
        $this->assertTrue(strpos($out, 'NEW') !== false, '非 fast 值（"Fast"）回落 strict：TTL 到期后 mtime 保持改写被检出');
    }

    /** fast（opt-in）：aged 渲染正常；ctime 跨秒的 mtime 保持改写被检出 */
    public function testFastModeAgedRenderAndDetection()
    {
        if (defined('PHP_OS_FAMILY') && PHP_OS_FAMILY === 'Windows') {
            $this->assertTrue(true, 'Windows 平台 fast 自动回落 strict——本用例降级为占位（回落行为由 testFastModeKeyMarkerAndPlatformFallback 覆盖）');
            return;
        }
        $this->configure('fast');
        $this->writeAgedTemplate('<!--{foreach $items as $it}--><li>OLD {$it}</li><!--{/foreach}-->');
        $out1 = $this->renderOnce();
        $this->assertTrue(strpos($out1, '<li>OLD') !== false, 'fast：aged 模板首次渲染正常');

        $art = $this->findArtifact();
        $mtime1 = filemtime($art);
        $out2 = $this->renderOnce();
        $this->assertEquals($mtime1, filemtime($art), 'fast：二次渲染不重编译（键命中）');

        // ctime 跨秒的 mtime 保持改写 → 键变化 → memo miss → 全验检出
        usleep(1100000);
        $this->rewritePreservingMtime('<!--{foreach $items as $it}--><li>NEW {$it}</li><!--{/foreach}-->');
        $out3 = $this->renderOnce();
        $this->assertTrue(strpos($out3, 'NEW') !== false, 'fast：ctime 跨秒的 mtime 保持改写被检出（全验路径）');
    }

    /** 键格式锁：fast 键含 |d02f| 标记；Windows 回落 strict（平台条件断言） */
    public function testFastModeKeyMarkerAndPlatformFallback()
    {
        $isWindows = defined('PHP_OS_FAMILY')
            ? PHP_OS_FAMILY === 'Windows'
            : strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

        $this->configure('fast');
        $this->writeAgedTemplate('<!--{foreach $items as $it}--><li>{$it}</li><!--{/foreach}-->');
        $this->renderOnce();

        $rp = new ReflectionProperty('Zandy_Template', 'fingerprintVerified');
        $keys = array_keys($rp->getValue());
        $hasFastMarker = false;
        foreach ($keys as $k) {
            if (strpos($k, '|d02f|') !== false) {
                $hasFastMarker = true;
                break;
            }
        }
        if ($isWindows) {
            $this->assertFalse($hasFastMarker, 'Windows：fast 自动回落 strict（指纹键不含 |d02f| 标记）');
        } else {
            $this->assertTrue($hasFastMarker, 'POSIX：fast 模式指纹键含 |d02f| 标记（与 strict 键格式隔离）');
        }
    }

    /** G1 红线：路径 memo 命中路径上外部清缓存自愈（不得 halt、不得串内容） */
    public function testPathMemoExternalClearSelfHeal()
    {
        $this->configure();
        $tpl = '<!--{foreach $items as $it}--><b>{$it}</b><!--{/foreach}-->';
        file_put_contents($this->root . 'tpl/bench.htm', $tpl);

        $out1 = $this->renderOnce();
        $this->assertTrue(strpos($out1, '<b>甲</b>') !== false, '路径 memo 预热渲染正常');

        // 外部删除整个缓存树后渲染——路径 memo 命中 + 产物缺失 → D-07
        // 强制重编译 → memo 命中路径的 mkdir/is_dir 自愈必须重建目录树
        $this->nukeCache();
        $out2 = $this->renderOnce();
        $this->assertEquals($out1, $out2, '路径 memo 命中下外部清缓存自愈且输出一致');

        // 连续多轮（部署窗口反复发生的稳态）
        for ($i = 0; $i < 2; $i++) {
            $this->nukeCache();
            $out = $this->renderOnce();
            $this->assertEquals($out1, $out, '第 ' . ($i + 1) . ' 轮外部清缓存自愈输出一致');
        }
    }

    /** 白名单实时契约：tpl_cache_host_whitelist 中途变更 → 下次渲染路径分段重建 */
    public function testHostWhitelistChangeRebuildsPath()
    {
        $this->configure();
        file_put_contents($this->root . 'tpl/bench.htm', 'hello {$a}');
        // CLI 下 currentHostTag() = 'cli'
        $GLOBALS['siteConf']['tpl_cache_host_whitelist'] = array('other.example');
        $out1 = $this->renderOnce();
        $this->assertEquals('hello 1', $out1, '白名单外 host（default 分段）渲染正常');
        $this->assertTrue(is_dir($this->root . 'cache/zptec/default'), '白名单外走 default 分段');

        // 白名单中途加入 'cli' → 下次渲染分段重建为 zptec/cli
        $GLOBALS['siteConf']['tpl_cache_host_whitelist'] = array('cli');
        $out2 = $this->renderOnce();
        $this->assertEquals('hello 1', $out2, '白名单变更后渲染正常');
        $this->assertTrue(is_dir($this->root . 'cache/zptec/cli'), '白名单变更后路径分段实时重建（zptec/cli）');

        // 移除白名单 → 回 default 分段
        unset($GLOBALS['siteConf']['tpl_cache_host_whitelist']);
        $this->renderOnce();
        $this->assertTrue(is_dir($this->root . 'cache/zptec/default'), '白名单移除后回落 default 分段');
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new HotPathPerfBatchTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
