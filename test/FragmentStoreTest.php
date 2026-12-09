<?php
/**
 * 片段缓存存储委托测试（v1.17.0 存储委托）
 *
 * 契约：setFragmentCacheStore 注册 array{exists,read,write} 三钩子后，
 * 片段缓存数据层委托外部存储——
 *   1. 池回填：首次渲染经 store_write 回填
 *   2. 文件缺失仍服务：池存在 + 文件删除 → 存储独占服务（输出正确）
 *   3. 失效重渲染：池条目过期 → 重渲染并回填
 *   4. 默认回归：未注册钩子 → 文件形态照常（fragments/*.cache 生成）
 *   5. 非法钩子拒绝：缺 write → warning + 回落文件形态
 *
 * 默认（未注册）模式行为逐字等价：委托默认实现 = V2-11 文件原子写
 * 语义逐字保留（is_link 复核 + tempnam + 0644 + rename）。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/fragment-cache.php';
require_once __DIR__ . '/lib/TestKit.php';

class FragmentStoreTest extends TestKit
{
    public function run()
    {
        $n = 0;
        $cacheDir = sys_get_temp_dir() . '/zpte_fsto_' . uniqid() . '/';
        mkdir($cacheDir, 0777, true);
        $origConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname(__DIR__),
            'tplCacheBaseDir' => $cacheDir,
            'tplDir' => dirname(__DIR__) . '/',
        );

        $template = '<!--{cache key="store1" time="60"}-->S1<!--{/cache}-->';

        /* ── 外部存储模式 ── */
        $store = array('data' => array(), 'puts' => 0);
        Zandy_Template::setFragmentCacheStore(array(
            'exists' => function ($file) use (&$store) {
                return isset($store['data'][$file]);
            },
            'read' => function ($file) use (&$store) {
                return isset($store['data'][$file]) ? $store['data'][$file] : false;
            },
            'write' => function ($file, $raw) use (&$store) {
                $store['data'][$file] = $raw;
                $store['puts']++;
                return true;
            },
        ));

        $code = Zandy_Template::parse($template, dirname(__DIR__) . '/', $cacheDir);

        /* 1. 首次渲染：miss → 渲染 → store_write 回填 */
        ob_start();
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $out1 = ob_get_clean();
        $this->assertTrue(strpos($out1, 'S1') !== false, '首次渲染输出正确');
        $this->assertTrue($store['puts'] >= 1 && count($store['data']) >= 1, 'store_write 回填发生');
        $n += 2;

        /* 2. 文件缺失仍服务（存储独占——删除文件后池命中） */
        $fragFiles = glob($cacheDir . 'fragments/*');
        foreach ($fragFiles as $f) {
            @unlink($f);
        }
        ob_start();
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $out2 = ob_get_clean();
        $this->assertTrue(strpos($out2, 'S1') !== false, '文件缺失后存储独占服务');
        $n++;

        /* 3. 池条目过期 → 失效重渲染回填 */
        $keys = array_keys($store['data']);
        $data = unserialize($store['data'][$keys[0]]);
        $data['expire'] = time() - 1;
        $store['data'][$keys[0]] = serialize($data);
        ob_start();
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $out3 = ob_get_clean();
        $this->assertTrue(strpos($out3, 'S1') !== false, '过期后失效重渲染输出正确');
        $fresh = unserialize($store['data'][$keys[0]]);
        $this->assertTrue(is_array($fresh) && $fresh['expire'] > time(), '过期条目被重渲染回填');
        $n += 2;

        /* ── 默认回归：撤销钩子 → 文件形态 ── */
        Zandy_Template::setFragmentCacheStore(null);
        $code2 = Zandy_Template::parse($template, dirname(__DIR__) . '/', $cacheDir);
        ob_start();
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code2 : $code2);
        ob_get_clean();
        $fragFiles2 = glob($cacheDir . 'fragments/*.cache');
        $this->assertTrue(!empty($fragFiles2), '默认文件形态回归：fragments/*.cache 生成');
        $n++;

        /* ── 非法钩子拒绝 ── */
        set_error_handler(function () {
            return true;
        });
        Zandy_Template::setFragmentCacheStore(array('exists' => 'not-callable'));
        restore_error_handler();
        $this->assertTrue(Zandy_Template::fragmentStoreHooks() === null, '非法钩子被拒（保持文件形态）');
        $n++;

        /* 恢复外部 siteConf */
        if ($origConf === null) {
            unset($GLOBALS['siteConf']);
        } else {
            $GLOBALS['siteConf'] = $origConf;
        }
        Zandy_Template::setFragmentCacheStore(null);

        $this->summary('FragmentStoreTest（存储委托 ' . $n . ' 例）');
    }
}

$test = new FragmentStoreTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
