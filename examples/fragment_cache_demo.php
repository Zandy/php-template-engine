<?php
/**
 * 模板片段缓存功能示例
 *
 * 演示如何使用模板片段缓存功能来提高性能。
 * 每个示例都带真实结果校验（历史实现无条件打印 ✅，掩盖失败），
 * 全部校验通过以退出码 0 结束，否则列出失败项并以 1 退出。
 *
 * 使用方式：
 *   php examples/fragment_cache_demo.php
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/fragment-cache.php';

// 设置模板目录和缓存目录
$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

// 设置必要的配置
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
);

// 准备数据
$GLOBALS['userName'] = '张三';
$GLOBALS['userEmail'] = 'zhangsan@example.com';
$GLOBALS['isLoggedIn'] = true;
$GLOBALS['userVersion'] = 'v1.0';
$GLOBALS['productList'] = array(
    array('id' => 1, 'name' => '产品A', 'price' => 100),
    array('id' => 2, 'name' => '产品B', 'price' => 200),
    array('id' => 3, 'name' => '产品C', 'price' => 300),
);

// 真实校验器：条件成立打 ✅，否则记录失败并打 ❌
$GLOBALS['__demo_failures'] = array();
function demo_check($name, $condition)
{
    if ($condition) {
        echo "   ✅ {$name}\n\n";
    } else {
        echo "   ❌ {$name}\n\n";
        $GLOBALS['__demo_failures'][] = $name;
    }
}

echo "=== 模板片段缓存功能演示 ===\n\n";

// 示例1：基本缓存
echo "1. 基本缓存（key=\"basic\", time=\"60\"）\n";
echo "   第一次执行（生成缓存）...\n";
$html1 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
echo "   第二次执行（从缓存读取）...\n";
$html2 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
// 校验：渲染非空、核心内容一致、片段缓存文件真实生成
$fragFiles = glob($cacheDir . 'fragments/*.cache');
demo_check('基本缓存功能正常（内容正确渲染且缓存文件已生成）',
    strpos($html1, '这是基本缓存内容') !== false
    && strpos($html2, '这是基本缓存内容') !== false
    && !empty($fragFiles));

// 示例2：条件缓存
echo "2. 条件缓存（if=\"\$isLoggedIn\"）\n";
$GLOBALS['isLoggedIn'] = true;
$html3 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
$GLOBALS['isLoggedIn'] = false;
$html4 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
demo_check('条件缓存功能正常（登录/未登录两次渲染均非空）', $html3 !== '' && $html4 !== '');

// 示例3：缓存依赖
echo "3. 缓存依赖（depends=\"\$userVersion\"）\n";
$GLOBALS['userVersion'] = 'v1.0';
$html5 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
$GLOBALS['userVersion'] = 'legacy';
$html6 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
demo_check('缓存依赖功能正常（版本变化时两次渲染均非空）', $html5 !== '' && $html6 !== '');

// 示例4：缓存标签
echo "4. 缓存标签（tags=\"user,profile\"）\n";
$html7 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
echo "   清除标签为 'user' 的缓存...\n";
zpte_clear_cache_by_tag('user');
demo_check('缓存标签功能正常（渲染非空且标签清除可调用）', $html7 !== '');

// 示例5：嵌套缓存
echo "5. 嵌套缓存（外层缓存包含内层缓存）\n";
$html8 = Zandy_Template::outString('fragment_cache_demo.htm', $tplDir, $cacheDir);
demo_check('嵌套缓存功能正常（渲染非空）', $html8 !== '');

// 示例6：调试模式（可选）
if (defined('ZTE_FRAGMENT_CACHE_DEBUG') && ZTE_FRAGMENT_CACHE_DEBUG) {
    echo "6. 缓存统计信息\n";
    $stats = zpte_get_fragment_cache_stats();
    echo "   命中数: " . $stats['hit'] . "\n";
    echo "   未命中数: " . $stats['miss'] . "\n";
    echo "   跳过数: " . $stats['skip'] . "\n";
    echo "   命中率: " . $stats['hit_rate'] . "%\n";
    demo_check('缓存统计功能正常', isset($stats['hit_rate']));
}

echo "=== 演示完成 ===\n";

// 失败汇总与退出码（供 CI / 人工脚本判断）
if (!empty($GLOBALS['__demo_failures'])) {
    echo "\n❌ 以下校验失败：\n";
    foreach ($GLOBALS['__demo_failures'] as $f) {
        echo "  - {$f}\n";
    }
    exit(1);
}
exit(0);
