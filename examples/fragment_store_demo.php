<?php
/**
 * 片段缓存外部存储委托示例（v1.17.0）
 *
 * 展示 setFragmentCacheStore：把片段缓存数据层委托给自定义存储
 * （本例用进程内数组；生产可用 PSR-16 适配器——zpte-cache-psr16 桥
 * 的 FragmentStorePsr16 接 Redis/APCu/Memcached 等任意池）。
 *
 * 边界：编译产物缓存（outCache）不适用外部存储——产物必须为真实
 * 文件（include + opcache 约束）；本委托只接管片段缓存数据层。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/builtin.php'; // 片段缓存插件（fragment-cache.php）

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
);

if (!is_dir($tplDir)) {
    mkdir($tplDir, 0777, true);
}
file_put_contents($tplDir . 'frag_store_demo.htm',
    '<!--{cache key="demo1" time="60"}-->本片段生成于 {echo date("H:i:s")}（60 秒内时间戳不变）<!--{/cache}-->' . "\n"
);

/* ── 自定义存储：三个钩子（exists/read/write），键 = 片段缓存文件路径 ── */
$myStore = array('data' => array(), 'puts' => 0);
Zandy_Template::setFragmentCacheStore(array(
    'exists' => function ($file) use (&$myStore) {
        return isset($myStore['data'][$file]);
    },
    'read' => function ($file) use (&$myStore) {
        return isset($myStore['data'][$file]) ? $myStore['data'][$file] : false;
    },
    'write' => function ($file, $raw) use (&$myStore) {
        $myStore['data'][$file] = $raw;
        $myStore['puts']++;
        return true;
    },
));

/* ── 第一次渲染：miss → 渲染 → 数据写入自定义存储 ── */
$h1 = Zandy_Template::outString('frag_store_demo.htm', $tplDir, $cacheDir, true);
echo "第一次渲染: " . trim($h1) . "\n";
echo "自定义存储条目: " . count($myStore['data']) . " 条（写入 " . $myStore['puts'] . " 次）\n\n";

/* ── 第二次渲染：数据从自定义存储读取（时间戳不变 = 命中）── */
sleep(1);
$h2 = Zandy_Template::outString('frag_store_demo.htm', $tplDir, $cacheDir, false);
echo "第二次渲染: " . trim($h2) . "\n";
echo "时间戳不变 = 第二次直接从自定义存储读取\n";

/* ── 撤销委托：恢复默认文件存储 ── */
Zandy_Template::setFragmentCacheStore(null);
echo "\n已撤销委托（setFragmentCacheStore(null)），后续渲染回到默认文件存储。\n";
