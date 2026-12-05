<?php
/**
 * debug-bar 插件使用示例（可视化调试栏）
 *
 * 演示 debug-bar 指令与 fail-closed 门禁：tpl_debug 关闭零输出、
 * 开启输出悬浮栏（引擎/请求/模板/片段缓存/变量快照段）。
 *
 * 运行：php examples/debug_bar_demo.php
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/debug-bar.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cacheztec/';
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array_merge(isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array(), array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
));

// ① tpl_debug 关闭：零输出（fail-closed，生产安全默认）
$out = Zandy_Template::outString('debug_bar.htm', $tplDir, $cacheDir, false, array('name' => 'ZPTE'));
echo "① tpl_debug 关闭（fail-closed）：输出长度 ", strlen($out), "（应为正文长度，无调试栏）\n\n";

// ② 开启调试：悬浮栏输出（无 JS，details 折叠，严格 CSP 页面可用）
Zandy_Template::setSiteConfValue('tpl_debug', true); // 收敛写入口（替代直写 $GLOBALS['siteConf']）
$out = Zandy_Template::outString('debug_bar.htm', $tplDir, $cacheDir, false, array('name' => 'ZPTE'));
echo "② tpl_debug 开启：输出含调试栏（", (strpos($out, 'zpte-debug-bar') !== false ? '是' : '否'), "）\n";
echo "   模板形态：A + debug-bar + B —— 正文与调试栏共存\n\n";
echo substr($out, 0, 420), "...\n\n";
echo "（浏览器里该栏固定悬浮在页面底部，四段 details 折叠：引擎/请求/模板[/片段缓存/变量快照]）\n";
echo "   变量快照段需 tpl_debug_full=true；敏感键（password 等）自动掩码。\n";
echo "   片段缓存段在加载 plugins/fragment-cache.php 且产生命中后展示命中率。\n\n";

// ③ full 形态（tpl_debug_full 门控；变量快照口径 = getTemplateVars，open 模式 = 全局变量顶层键）
Zandy_Template::setSiteConfValue('tpl_debug_full', true);
$GLOBALS['app'] = 'demo';
$GLOBALS['password'] = 'S3cret';
$out = Zandy_Template::outString('debug_bar_full.htm', $tplDir, $cacheDir);
echo "③ full 形态（tpl_debug_full）：变量快照段输出（", (strpos($out, '变量快照') !== false ? '是' : '否'), "），password 值被掩码（", (strpos($out, 'S3cret') === false ? '是' : '否'), "）\n";
unset($GLOBALS['app'], $GLOBALS['password']);

Zandy_Template::setSiteConfValue('tpl_debug', null);
Zandy_Template::setSiteConfValue('tpl_debug_full', null);
echo "\n注意：生产环境保持 tpl_debug 关闭（调试栏 fail-closed 设计为零泄露面）。\n";
