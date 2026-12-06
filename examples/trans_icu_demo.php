<?php
/**
 * trans ICU 完整复数示例（v1.17.0）
 *
 * 展示 trans 指令的 locale 属性：
 * - locale="ru" 启用 CLDR 基数类别选形（zero/one/two/few/many/other 六档）
 * - 俄语复数四档：1/21/31→one；2-4→few；5-20→many；小数→other
 * - 类别变体缺失回退 other；无 locale 属性保持传统三档
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => dirname($tplDir),
    'tplCacheBaseDir' => $cacheDir,
    'tplDir' => $tplDir,
);

if (!is_dir($tplDir)) {
    mkdir($tplDir, 0777, true);
}
file_put_contents($tplDir . 'trans_icu_demo.htm',
    '<!--{trans key="apples" locale="ru" count="$n" one="1 яблоко" few="2-4 яблока" many="5+ яблок" other="%d яблок"}-->' . "\n" .
    '<!--{trans key="apples" count="$n" zero="无苹果" one="1 apple" other="%d apples"}-->' . "\n"
);

/* 同一模板，count 从 1 到 6：俄语档位按 CLDR 规则自动切换 */
foreach (array(1, 2, 3, 5, 11, 21) as $n) {
    $html = Zandy_Template::outString('trans_icu_demo.htm', $tplDir, $cacheDir, true, array('n' => $n));
    echo "n={$n} → " . trim($html) . "\n";
}

/* 对照：不写 locale 属性（传统三档 zero/one/other，count=2 走 other） */
file_put_contents($tplDir . 'classic.htm',
    '<!--{trans key="apples" count="$n" zero="无苹果" one="1 apple" other="%d apples"}-->' . "\n"
);
$html = Zandy_Template::outString('classic.htm', $tplDir, $cacheDir, true, array('n' => 2));
echo "传统三档 n=2 → " . trim($html) . "（zero/one/other，与语言无关）\n";
