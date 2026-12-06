<?php
/**
 * 默认输出转义开关示例（v1.17.0）
 *
 * 展示 setDefaultEscape('html') 的安全默认值：
 * 1. 关闭（默认，向后兼容）：{$html} 原样输出——恶意内容直达浏览器
 * 2. 开启（生产推荐）：{$html} 自动转义（XSS 兜底）
 * 3. {$html|raw}：逐输出豁免（确信可信的内容显式放行）
 *
 * 对比输出即可理解转义行为差异（查看页面源代码更直观）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/builtin.php'; // |raw 过滤器需要 filters.php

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
file_put_contents($tplDir . 'esc_demo.htm',
    '默认转义开启：{$v}' . "\n" .
    '逐输出豁免：{$v|raw}' . "\n"
);
file_put_contents($tplDir . 'esc_off.htm',
    '默认转义关闭：{$v}' . "\n"
);

$payload = '<script>alert("XSS")</script>';

/* ── 1. 关闭（历史默认行为）── */
Zandy_Template::setDefaultEscape('');
$html = Zandy_Template::outString('esc_off.htm', $tplDir, $cacheDir, true, array('v' => $payload));
echo "=== 转义关闭（历史行为）===\n" . trim($html) . "\n";
echo "↑ 恶意内容原样直达浏览器（页面会执行脚本）\n\n";

/* ── 2. 开启 html 默认转义（生产推荐）── */
Zandy_Template::setDefaultEscape('html');
$html = Zandy_Template::outString('esc_demo.htm', $tplDir, $cacheDir, true, array('v' => $payload));
echo "=== 默认转义 html ===\n" . trim($html) . "\n";
echo "↑ 转义行安全展示；raw 行显式豁免\n\n";

/* ── 3. 关闭恢复（BC 演示完毕）── */
Zandy_Template::setDefaultEscape('');
echo "补充：转义上下文还有 js/url/css（autoescape 块与 setDefaultEscape 均可选），详见 security.md\n";
