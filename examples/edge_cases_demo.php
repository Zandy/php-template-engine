<?php
/**
 * 边界情况示例
 * 
 * 展示 Zandy_Template 处理各种边界情况的能力：
 * - 空数组处理
 * - null 值处理
 * - 空字符串处理
 * - 特殊字符处理
 * - 嵌套循环深度
 * - 深层嵌套
 * - 大数组处理
 * - 变量未定义
 * - 数组键不存在
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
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
echo "边界情况示例\n";
echo "========================================\n\n";

// ========================================================================
// 示例 1: 空数组处理
// ========================================================================

echo "示例 1: 空数组处理\n";
echo "----------------------------------------\n";

$GLOBALS['empty_array'] = array();

$template1 = <<<'TPL'
<!--{loop $empty_array as $item}-->
    <p>项目: {$item}</p>
<!--{loop-else}-->
    <p>数组为空</p>
<!--{/loop}-->
TPL;

$html1 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['empty_array' => $GLOBALS['empty_array']]);
echo $html1;
echo "\n\n";

// ========================================================================
// 示例 2: null 值处理
// ========================================================================

echo "示例 2: null 值处理\n";
echo "----------------------------------------\n";

$GLOBALS['null_var'] = null;

$template2 = <<<'TPL'
<!--{if isset($null_var)}-->
    <p>变量存在</p>
<!--{else}-->
    <p>变量不存在或为 null</p>
<!--{/if}-->
TPL;

$html2 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['null_var' => $GLOBALS['null_var']]);
echo $html2;
echo "\n\n";

// ========================================================================
// 示例 3: 空字符串处理
// ========================================================================

echo "示例 3: 空字符串处理\n";
echo "----------------------------------------\n";

$GLOBALS['empty_string'] = '';

$template3 = <<<'TPL'
<!--{if $empty_string}-->
    <p>字符串非空</p>
<!--{else}-->
    <p>字符串为空</p>
<!--{/if}-->
TPL;

$html3 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['empty_string' => $GLOBALS['empty_string']]);
echo $html3;
echo "\n\n";

// ========================================================================
// 示例 4: 特殊字符处理
// ========================================================================

echo "示例 4: 特殊字符处理\n";
echo "----------------------------------------\n";

$GLOBALS['special'] = '<script>alert("XSS")</script>';

$template4 = <<<'TPL'
原始输出: {$special}
转义输出: {$special|escape}
TPL;

$html4 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['special' => $GLOBALS['special']]);
echo $html4;
echo "\n\n";

// ========================================================================
// 示例 5: 嵌套循环深度
// ========================================================================

echo "示例 5: 嵌套循环深度\n";
echo "----------------------------------------\n";

$GLOBALS['categories'] = array(
    array('name' => '分类1', 'items' => array('项目1', '项目2')),
    array('name' => '分类2', 'items' => array('项目3', '项目4'))
);

$template5 = <<<'TPL'
<!--{loop $categories as $category}-->
    <h3>{$category['name']}</h3>
    <ul>
        <!--{loop $category['items'] as $item}-->
            <li>{$item}</li>
        <!--{/loop}-->
    </ul>
<!--{/loop}-->
TPL;

$html5 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['categories' => $GLOBALS['categories']]);
echo $html5;
echo "\n\n";

// ========================================================================
// 示例 6: 深层嵌套
// ========================================================================

echo "示例 6: 深层嵌套\n";
echo "----------------------------------------\n";

$GLOBALS['data'] = array(
    array(
        'level1' => array(
            'level2' => array(
                'level3' => '深度嵌套值'
            )
        )
    )
);

$template6 = <<<'TPL'
<!--{loop $data as $item}-->
    {$item['level1']['level2']['level3']}
<!--{/loop}-->
TPL;

$html6 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['data' => $GLOBALS['data']]);
echo $html6;
echo "\n\n";

// ========================================================================
// 示例 7: 大数组处理
// ========================================================================

echo "示例 7: 大数组处理（前10项）\n";
echo "----------------------------------------\n";

$largeArray = array();
for ($i = 0; $i < 1000; $i++) {
    $largeArray[] = '项目' . $i;
}

$GLOBALS['large_array'] = $largeArray;

$template7 = <<<'TPL'
数组大小: {echo count($large_array)}
前10项:
<!--{loop $large_array as $item}-->
    <!--{if $_zte_loop->index < 10}-->
        <p>{$_zte_loop->index}: {$item}</p>
    <!--{/if}-->
<!--{/loop}-->
TPL;

$html7 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['large_array' => $GLOBALS['large_array']]);
echo $html7;
echo "\n\n";

// ========================================================================
// 示例 8: 变量未定义
// ========================================================================

echo "示例 8: 变量未定义\n";
echo "----------------------------------------\n";

$template8 = <<<'TPL'
<!--{if isset($undefined_var)}-->
    <p>变量存在: {$undefined_var}</p>
<!--{else}-->
    <p>变量未定义</p>
<!--{/if}-->
TPL;

$html8 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir);
echo $html8;
echo "\n\n";

// ========================================================================
// 示例 9: 数组键不存在
// ========================================================================

echo "示例 9: 数组键不存在\n";
echo "----------------------------------------\n";

$GLOBALS['array'] = array('key1' => 'value1');

$template9 = <<<'TPL'
<!--{if isset($array['key1'])}-->
    <p>key1 存在: {$array['key1']}</p>
<!--{/if}-->
<!--{if isset($array['key2'])}-->
    <p>key2 存在: {$array['key2']}</p>
<!--{else}-->
    <p>key2 不存在</p>
<!--{/if}-->
TPL;

$html9 = Zandy_Template::outString('edge_cases_demo.htm', $tplDir, $cacheDir, false, ['array' => $GLOBALS['array']]);
echo $html9;
echo "\n\n";

echo "========================================\n";
echo "所有示例执行完成！\n";
echo "========================================\n";

// 清理全局变量
unset($GLOBALS['empty_array'], $GLOBALS['null_var'], $GLOBALS['empty_string'], 
      $GLOBALS['special'], $GLOBALS['categories'], $GLOBALS['data'], 
      $GLOBALS['large_array'], $GLOBALS['array']);
