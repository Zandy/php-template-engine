<?php
/**
 * dev-server 本地开发服务器示例（scripts/dev-server.php）
 *
 * dev-server 是交互式 CLI（php -S 热刷新服务器），无法在示例里长驻——
 * 本示例演示其库函数面（模板树指纹 / 渲染 + 热刷新探针注入 / 白名单），
 * 并给出真实启动命令。
 *
 * 运行：php examples/dev_server_demo.php
 */

define('ZPTE_DEVSERVER_LIB', true); // 库形态：只定义函数，不执行 CLI/router
require_once __DIR__ . '/../scripts/dev-server.php';

// 临时夹具
$tplDir = sys_get_temp_dir() . '/zte_dsv_demo_' . uniqid() . '/tpl/';
@mkdir($tplDir, 0777, true);
@mkdir($tplDir . 'partials', 0777, true);
file_put_contents($tplDir . 'index.zpte.htm', '<html><body><h1>DevServer Demo</h1><!--{include partials/nav.zpte.htm}--><p><!--{$name|default:"dev"}--></p></body></html>');
file_put_contents($tplDir . 'partials/nav.zpte.htm', 'NAV');

// ① 模板树指纹（热刷新依据：内容/mtime 变化 → 指纹变化）
$h1 = zpte_devserver_tpl_hash($tplDir);
sleep(1);
file_put_contents($tplDir . 'partials/nav.zpte.htm', 'NAV-V2'); // 新增模板文件
$h2 = zpte_devserver_tpl_hash($tplDir);
echo "① 模板树指纹：", $h1 === $h2 ? "未变（异常）" : "已变化（触发浏览器自动 reload）", "\n";

// ② 渲染 + 热刷新探针注入（</body> 前 data-zpte-hot 轮询脚本）
$conf = array('tplDir' => $tplDir, 'docRoot' => $tplDir, 'entry' => 'index.zpte.htm');
$out = zpte_devserver_render($conf, 'index.zpte.htm');
echo "② 渲染 index.zpte.htm：HTTP ", $out['status'], "，探针注入：", (strpos($out['body'], 'data-zpte-hot') !== false ? '是' : '否'), "\n";
echo "   include 链：", (strpos($out['body'], 'NAV-V2') !== false ? 'partials/nav.zpte.htm 已生效' : '未生效'), "\n";

// ③ 模板名白名单（穿越拒绝 / 404）
echo "③ 白名单：../ 穿越返回 ", zpte_devserver_render($conf, '../x.zpte.htm')['status'],
    "；不存在模板返回 ", zpte_devserver_render($conf, 'nope.zpte.htm')['status'], "\n";

// 清理
foreach ((array)glob($tplDir . '*.zpte.htm') as $f) { @unlink($f); }
@unlink($tplDir . 'partials/nav.zpte.htm');
@rmdir($tplDir . 'partials');
@rmdir(dirname($tplDir));

echo <<<TIP

真实启动（交互式，Ctrl-C 停止）：
  php scripts/dev-server.php --tpl-dir ./templates --doc-root ./public
  浏览器打开 http://127.0.0.1:8080/ ——保存模板后页面自动 reload。
  ?tpl=<模板名> 临时切换渲染目标；静态文件由内置服务器直出。

TIP;
