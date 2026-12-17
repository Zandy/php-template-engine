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
$cacheDir = __DIR__ . '/cachezptec/';

// 实例化引擎（tplDir/cacheDir 便捷键——自动联动路径校验基准目录）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$engine = Zpte::engine(array(
    'tplDir' => $tplDir,
    'cacheDir' => $cacheDir,
));

echo "========================================\n";
echo "模板继承示例\n";
echo "========================================\n\n";

// 示例 1: 基础继承
echo "示例 1: 基础继承\n";
echo "----------------------------------------\n";
echo "说明：子模板继承父模板，覆盖 title 和 content block\n\n";

$html1 = $engine->outString('page.zpte.htm');
echo $html1;
echo "\n\n";

// 示例 2: append 追加
echo "示例 2: append 追加（在父模板内容后追加）\n";
echo "----------------------------------------\n";
echo "说明：使用 append 模式，在父模板的 header block 后追加导航菜单\n\n";

$html2 = $engine->outString('page_append.zpte.htm');
echo $html2;
echo "\n\n";

// 示例 3: prepend 前置
echo "示例 3: prepend 前置（在父模板内容前追加）\n";
echo "----------------------------------------\n";
echo "说明：使用 prepend 模式，在父模板的 header block 前追加导航菜单\n\n";

$html3 = $engine->outString('page_prepend.zpte.htm');
echo $html3;
echo "\n\n";

// 示例 4: 多层继承
echo "示例 4: 多层继承（layout -> base2 -> page2）\n";
echo "----------------------------------------\n";
echo "说明：page2 继承 base2，base2 继承 layout，形成三层继承结构\n\n";

$html4 = $engine->outString('page2.zpte.htm');
echo $html4;
echo "\n\n";

// 示例 5: parent 调用（如果有对应的模板）
if (file_exists($tplDir . 'page_parent.zpte.htm')) {
    echo "示例 5: parent 调用\n";
    echo "----------------------------------------\n";
    echo "说明：在子模板的 block 中使用 <!--{parent}--> 调用父模板的 block 内容\n\n";

    $html5 = $engine->outString('page_parent.zpte.htm');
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
