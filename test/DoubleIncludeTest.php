<?php
/**
 * 插件双包含守卫测试（composer files-autoload 路径代理）
 *
 * 背景：composer 的 files 自动加载用裸 require（非 require_once）——
 * 历史缺陷：files 清单单列的插件与 builtin.php 的 require_once 双重
 * 包含时，未加 function_exists 守卫的函数 redeclare 致命（该缺陷由
 * 桥集成暴露，引擎自有测试从不走 vendor autoload 所以从未触发）。
 *
 * 本测试代理 composer files 形态：按 composer 清单语义重复包含各插件
 * 文件——任何未守卫函数都会在此 fatal（redeclare），测试红即守卫缺。
 *
 * 双重包含安全性 = composer 形态的生存前提（files 列表变化时本测试
 * 自动覆盖新文件——按目录 glob 全量重复包含，不依赖手工清单）。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class DoubleIncludeTest extends TestKit
{
    public function run()
    {
        $n = 0;
        $dir = sys_get_temp_dir() . '/zpte_di_' . uniqid() . '/';
        mkdir($dir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname(__DIR__),
            'tplCacheBaseDir' => $dir,
            'tplDir' => dirname(__DIR__) . '/',
        );

        /* ── 1. 全量插件文件重复包含（files-autoload 形态代理）── */
        $pluginFiles = glob(dirname(__DIR__) . '/plugins/*.php');
        sort($pluginFiles);
        $loaded = 0;
        // 重复注册的 E_USER_WARNING 是本测试的预期输出（首次注册生效），
        // 局部静音以免污染全量日志；函数 redeclare 仍是 fatal，守卫缺失照样变红。
        $prevReporting = error_reporting();
        error_reporting($prevReporting & ~E_WARNING & ~E_USER_WARNING);
        foreach ($pluginFiles as $pf) {
            // 每个文件包含两次（裸 require 语义——composer files 即如此）
            require $pf;
            require $pf;
            $loaded++;
        }
        error_reporting($prevReporting);
        $this->assertTrue($loaded >= 5, '全量插件重复包含无 fatal（' . $loaded . ' 文件 ×2）');
        $n++;

        /* ── 2. builtin.php 汇总入口重复包含 ── */
        $prevReporting = error_reporting();
        error_reporting($prevReporting & ~E_WARNING & ~E_USER_WARNING);
        require dirname(__DIR__) . '/plugins/builtin.php';
        require dirname(__DIR__) . '/plugins/builtin.php';
        error_reporting($prevReporting);
        $this->assertTrue(true, 'builtin 汇总入口重复包含无 fatal');
        $n++;

        /* ── 3. 双包含后功能冒烟（状态迁移/委托未因重包含损坏）── */
        $tpl = '<!--{cache key="di1" time="60"}-->DI<!--{/cache}-->';
        $code = Zandy_Template::parse($tpl, dirname(__DIR__) . '/', $dir);
        $this->assertTrue(strpos($code, '__FRAGMENT_CACHE_MARKER') !== false || strpos($code, 'DI') !== false, '双包含后片段缓存编译通路');
        $n++;


        $this->summary('DoubleIncludeTest（composer files 形态代理 ' . $n . ' 例）');
    }
}

$test = new DoubleIncludeTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
