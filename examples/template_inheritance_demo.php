<?php
/**
 * 模板继承示例
 * 
 * 展示如何使用模板继承功能，包括：
 * - 基础继承
 * - block 默认内容
 * - parent 调用
 * - append/prepend 功能
 * - 多层继承
 * - 嵌套 block
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/template-inheritance.php';

$tplDir = __DIR__ . '/templates/inheritance/';
$cacheDir = __DIR__ . '/cacheztec/';

// 设置站点配置（tplBaseDir/tplCacheBaseDir/tplDir 供路径校验使用；
// 历史实现缺失此配置会静默回退 CWD，现会明确报错）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
);

echo "========================================\n";
echo "模板继承示例\n";
echo "========================================\n\n";

// 示例 1: 基础继承
echo "示例 1: 基础继承\n";
echo "----------------------------------------\n";
echo "说明：子模板继承父模板，覆盖 title 和 content block\n\n";

$html1 = Zandy_Template::outString('page.htm', $tplDir, $cacheDir);
echo $html1;
echo "\n\n";

// 示例 2: append 追加
echo "示例 2: append 追加（在父模板内容后追加）\n";
echo "----------------------------------------\n";
echo "说明：使用 append 模式，在父模板的 header block 后追加导航菜单\n\n";

$html2 = Zandy_Template::outString('page_append.htm', $tplDir, $cacheDir);
echo $html2;
echo "\n\n";

// 示例 3: prepend 前置
echo "示例 3: prepend 前置（在父模板内容前追加）\n";
echo "----------------------------------------\n";
echo "说明：使用 prepend 模式，在父模板的 header block 前追加导航菜单\n\n";

$html3 = Zandy_Template::outString('page_prepend.htm', $tplDir, $cacheDir);
echo $html3;
echo "\n\n";

// 示例 4: 多层继承
echo "示例 4: 多层继承（layout -> base2 -> page2）\n";
echo "----------------------------------------\n";
echo "说明：page2 继承 base2，base2 继承 layout，形成三层继承结构\n\n";

$html4 = Zandy_Template::outString('page2.htm', $tplDir, $cacheDir);
echo $html4;
echo "\n\n";

// 示例 5: parent 调用（如果有对应的模板）
if (file_exists($tplDir . 'page_parent.htm')) {
    echo "示例 5: parent 调用\n";
    echo "----------------------------------------\n";
    echo "说明：在子模板的 block 中使用 <!--{parent}--> 调用父模板的 block 内容\n\n";
    
    $html5 = Zandy_Template::outString('page_parent.htm', $tplDir, $cacheDir);
    echo $html5;
    echo "\n\n";
}

echo "========================================\n";
echo "所有示例执行完成！\n";
echo "========================================\n";
echo "\n";
echo "更多示例请参考：\n";
echo "- examples/templates/inheritance/ 目录下的模板文件\n";
echo "- test/TemplateInheritanceTest.php 单元测试文件\n";
echo "========================================\n";