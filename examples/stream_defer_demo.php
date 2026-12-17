<?php
/**
 * 流式渲染、组件延迟交付与组件输出缓存示例
 *
 * 演示：
 *   1. Zpte::stream() 惰性生成器：首屏骨架先产出，defer 组件在阶段 2 逐块产出
 *   2. Zpte::outStream() 回调式消费分块
 *   3. 组件 cache="60" 输出缓存：首次写入，再次渲染直接命中
 *
 * 全部校验通过以退出码 0 结束，否则列出失败项并以 1 退出。
 *
 * 使用方式：
 *   php examples/stream_defer_demo.php
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/fragment-cache.php';
require_once __DIR__ . '/../plugins/component.php';
require_once __DIR__ . '/../plugins/component-defer.php';

$tplDir = __DIR__ . '/templates/';
// 缓存写入系统临时目录，示例结束自动清理，不污染源码目录
$cacheDir = rtrim(sys_get_temp_dir(), '/\\') . '/zpte_stream_demo_' . getmypid() . '/';

// stream() / outStream() 为 Zpte 静态专属入口（实例 API 不提供流式方法）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
Zpte::setSiteConf(array(
    'tplDir' => $tplDir,
    'tplBaseDir' => dirname(rtrim($tplDir, '/')) . '/',
    'tplCacheBaseDir' => $cacheDir,
    'tpl_error_mode' => 'exception',
));

$failures = array();
function stream_demo_check($name, $condition)
{
    global $failures;
    if ($condition) {
        echo "   ✅ {$name}\n";
    } else {
        echo "   ❌ {$name}\n";
        $failures[] = $name;
    }
}

function stream_demo_remove_dir($dir)
{
    if (!is_dir($dir)) {
        return;
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            stream_demo_remove_dir($path);
        } else {
            unlink($path);
        }
    }
    rmdir($dir);
}

try {
    echo "=== 1. Zpte::stream() 惰性生成器 ===\n";
    $gen = Zpte::stream('stream_page.zpte.htm');
    stream_demo_check('返回 \\Generator 实例', $gen instanceof \Generator);

    $gen->rewind();
    $head = $gen->current();
    echo "   首帧长度: " . strlen($head) . " 字节\n";
    stream_demo_check('首帧包含首屏骨架', strpos($head, '首屏骨架（立即输出）') !== false);
    stream_demo_check('首帧包含 defer 占位注释', strpos($head, '<!--zpte-defer:d') !== false);
    stream_demo_check('首帧尚未渲染慢组件内容', strpos($head, '阶段 2 才渲染的慢内容') === false);

    $rest = '';
    $chunkCount = 1;
    while ($gen->valid()) {
        $gen->next();
        if ($gen->valid()) {
            $rest .= $gen->current();
            $chunkCount++;
        }
    }
    echo "   后续分块总长度: " . strlen($rest) . " 字节\n";
    stream_demo_check('阶段 2 产出慢组件 HTML', strpos($rest, '<section class="card">') !== false);
    stream_demo_check('with 传参已进入慢组件', strpos($rest, '<h2>延迟卡片</h2>') !== false);

    echo "\n=== 2. Zpte::outStream() 回调式消费 ===\n";
    $chunks = array();
    Zpte::outStream('stream_page.zpte.htm', '', '', null, function ($chunk) use (&$chunks) {
        $chunks[] = $chunk;
    });
    stream_demo_check('回调按顺序收到至少 2 个分块', count($chunks) >= 2);
    stream_demo_check('回调首块为完整首屏骨架', strpos($chunks[0], '首屏骨架（立即输出）') !== false);
    $joined = implode('', $chunks);
    stream_demo_check('回调拼接结果包含慢组件内容', strpos($joined, '阶段 2 才渲染的慢内容') !== false);

    echo "\n=== 3. 组件输出缓存（cache=\"60\"） ===\n";
    // 通过存储委托钩子计数读写：首次渲染写入 1 次，再次渲染读命中且不再写入
    $store = array();
    $writes = 0;
    $reads = 0;
    Zpte::setFragmentCacheStore(array(
        'exists' => function ($key) use (&$store) {
            return array_key_exists($key, $store);
        },
        'read' => function ($key) use (&$store, &$reads) {
            $reads++;
            return isset($store[$key]) ? $store[$key] : false;
        },
        'write' => function ($key, $value) use (&$store, &$writes) {
            $writes++;
            $store[$key] = $value;
            return true;
        },
    ));
    $first = Zpte::outString('cached_card.zpte.htm');
    $second = Zpte::outString('cached_card.zpte.htm');
    Zpte::setFragmentCacheStore(null);
    echo "   存储写入次数: {$writes}，读取次数: {$reads}\n";
    stream_demo_check('首次渲染输出组件内容', strpos($first, '<h2>缓存卡片</h2>') !== false);
    stream_demo_check('首次写入缓存 1 次、二次读取命中且未重复写入', $writes === 1 && $reads >= 1);
    stream_demo_check('两次渲染输出逐字节一致', $first === $second && $second !== '');
} finally {
    Zpte::setFragmentCacheStore(null);
    stream_demo_remove_dir($cacheDir);
}

echo "\n";
if (!empty($failures)) {
    echo "失败项: " . implode('、', $failures) . "\n";
    exit(1);
}
echo "✓ 流式渲染与组件缓存示例全部通过\n";
exit(0);
