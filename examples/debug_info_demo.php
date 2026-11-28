<?php
/**
 * debug-info 插件使用示例
 * 
 * 演示 debug-info 插件的各种用法和功能。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/debug-info.php';

// 配置模板目录和缓存目录
$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cacheztec/';

// 路径配置（tplBaseDir/tplCacheBaseDir/tplDir 供路径校验使用；
// 历史实现缺失此配置会静默回退 CWD，现会明确报错）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array_merge(isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array(), array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
));

// 确保缓存目录存在
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}

// 设置一些测试变量
$GLOBALS['user'] = [
    'name' => '张三',
    'email' => 'zhangsan@example.com',
    'age' => 25
];

$GLOBALS['items'] = ['苹果', '香蕉', '橙子'];
$GLOBALS['count'] = 3;

// 配置调试模式（可选）
$GLOBALS['siteConf']['tpl_debug'] = true;
$GLOBALS['siteConf']['tpl_debug_full'] = false; // 设置为 true 会显示完整调试信息

echo "=== debug-info 插件使用示例 ===\n\n";

// 示例 1: 基础调试信息
echo "1. 基础调试信息（<!--{debug-info}-->）\n";
echo "----------------------------------------\n";
$html1 = Zandy_Template::outString('debug_info_demo.htm', $tplDir, $cacheDir, true);
echo $html1;
echo "\n\n";

// 示例 2: 完整调试信息
echo "2. 完整调试信息（<!--{debug-info full}-->）\n";
echo "----------------------------------------\n";
$GLOBALS['siteConf']['tpl_debug_full'] = true;
$html2 = Zandy_Template::outString('debug_info_demo_full.htm', $tplDir, $cacheDir, true);
echo $html2;
echo "\n\n";

// 示例 3: 只显示变量信息
echo "3. 只显示变量信息（<!--{debug-info vars}-->）\n";
echo "----------------------------------------\n";
$html3 = Zandy_Template::outString('debug_info_demo_vars.htm', $tplDir, $cacheDir, true);
echo $html3;
echo "\n\n";

// 示例 4: 只显示错误堆栈
echo "4. 只显示错误堆栈（<!--{debug-info stack}-->）\n";
echo "----------------------------------------\n";
$html4 = Zandy_Template::outString('debug_info_demo_stack.htm', $tplDir, $cacheDir, true);
echo $html4;
echo "\n\n";

echo "=== 示例完成 ===\n";
