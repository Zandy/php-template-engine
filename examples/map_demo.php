<?php
/**
 * 模板使用图谱 CLI 示例（scripts/map.php）
 *
 * 演示引用图谱/孤儿模板/指令频次三种消费形态（库函数 + CLI 子进程）。
 *
 * 运行：php examples/map_demo.php
 */

define('ZPTE_MAP_LIB', true);
require_once __DIR__ . '/../scripts/map.php';

// 临时夹具：header 被 index/footer 引用，standalone 无人引用
$tplDir = sys_get_temp_dir() . '/zte_map_demo_' . uniqid() . '/';
@mkdir($tplDir, 0777, true);
file_put_contents($tplDir . 'header.zpte.htm', '<header>公共头</header>');
file_put_contents($tplDir . 'footer.zpte.htm', '<footer>公共尾</footer>');
file_put_contents($tplDir . 'index.zpte.htm', '<!--{include header.zpte.htm}-->首页<!--{include footer.zpte.htm}-->');
file_put_contents($tplDir . 'about.zpte.htm', '<!--{template header.zpte.htm}-->关于');
file_put_contents($tplDir . 'standalone.zpte.htm', '无人引用的模板（孤儿/入口候选）');

// ① 库函数：扫描 + 入边
$map = zpte_map_scan_dir($tplDir);
$in = zpte_map_incoming($map['edges']);
echo "① 扫描：模板 ", count($map['files']), " 个，引用边 ", count($map['edges']), " 条\n";
foreach ($map['files'] as $path) {
    $name = basename($path);
    $n = isset($in[$path]) ? count($in[$path]) : 0;
    echo '   ', str_pad($name, 24), $n, ' 条入边', $n === 0 ? "（孤儿/入口）" : "", "\n";
}

// ② CLI 形态：orphans / dot / json
echo "\n② CLI：--orphans 只列无人引用的模板：\n";
echo shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/map.php')
    . ' --tpl-dir ' . escapeshellarg($tplDir) . ' --orphans');

echo "\n③ CLI：--format=dot（Graphviz 引用图）：\n";
echo shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/map.php')
    . ' --tpl-dir ' . escapeshellarg($tplDir) . ' --format=dot');

// 清理夹具
foreach ((array)glob($tplDir . '*.zpte.htm') as $f) { @unlink($f); }
@rmdir($tplDir);
echo "\n提示：对你自己的项目跑 php scripts/map.php --tpl-dir ./templates --orphans 找死模板。\n";
