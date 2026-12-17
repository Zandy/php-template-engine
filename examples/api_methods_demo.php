<?php
/**
 * API 方法示例
 *
 * 展示基础渲染 API 方法的使用：outString(), outCache(), out(), outHTML(), outEval()
 * （流式入口 Zpte::stream() / Zpte::outStream() 与 defer 组件见 stream_defer_demo.php）
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

// 实例化引擎（tplDir/cacheDir 便捷键——自动联动路径校验基准目录）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$engine = Zpte::engine(array(
    'tplDir' => $tplDir,
    'cacheDir' => $cacheDir,
));

// 准备数据
$data = array(
    'title' => 'API 方法示例',
    'content' => '这是主要内容。',
    'user' => array('name' => '张三', 'email' => 'zhangsan@example.com', 'age' => 28),
    'items' => array('商品A', '商品B', '商品C'),
);

foreach ($data as $key => $value) {
    $GLOBALS[$key] = $value;
}

echo "=== 方式1: outString() - 返回 HTML 字符串（推荐）===\n";
$html = $engine->outString('basic.zpte.htm');
echo $html;
echo "\n\n";

echo "=== 方式2: outCache() - 返回缓存文件路径，然后 include ===\n";
$cacheFile = $engine->outCache('basic.zpte.htm');
include $cacheFile;
echo "\n\n";

echo "=== 方式3: out() - 通用方法，指定缓存模式 ===\n";
// 返回 HTML 内容
$html = $engine->out('basic.zpte.htm', null, false, ZPTE_CACHE_MOD_HTML_CONTENTS);
echo $html;
echo "\n\n";

echo "=== 方式4: outHTML() - 返回 HTML 文件路径或内容 ===\n";
$htmlFile = $engine->outHTML('basic.zpte.htm', null, false);
echo "HTML 文件路径: $htmlFile\n";
echo "\n";

// 返回 HTML 内容
$htmlContent = $engine->outHTML('basic.zpte.htm', null, false, ZPTE_CACHE_MOD_HTML_CONTENTS);
echo "HTML 内容:\n";
echo $htmlContent;
echo "\n\n";

echo "=== 方式5: outEval() - 返回可 eval 的字符串 ===\n";
$code = $engine->outEval('basic.zpte.htm');
echo "生成的代码长度: " . strlen($code) . " 字节\n";
echo "代码预览（前200字符）:\n";
echo substr($code, 0, 200) . "...\n";
echo "\n";

// 执行 eval
ob_start();
eval($code);
$result = ob_get_clean();
echo "执行结果:\n";
echo $result;
echo "\n";
echo "提示：流式入口 Zpte::stream() / Zpte::outStream() 与 defer 组件见 stream_defer_demo.php\n";
