<?php
/**
 * 版本矩阵核对（scripts/check-versions.php）
 *
 * docs/versions.md「生态组件版本矩阵」与本机各仓 tag 的一致性核对——
 * 防「文档写了 A 版本、tag 打在 B 版本」的版本漂移。
 *
 * 用法：
 *   php scripts/check-versions.php            报告模式：只打印差异，恒 exit 0
 *   php scripts/check-versions.php --strict   门禁模式：有差异 exit 1（发版前用）
 *
 * 口径：
 *   - 解析 docs/versions.md 表格行「| 组件 | **x.y.z**… |」中的首个版本号；
 *   - 各仓期望 tag = v<版本>（站点/桥接等无版本行自动跳过）；
 *   - 仓定位：引擎仓的同级目录（../<repo>）；
 *   - 「待 tag」标注（如 v1.17.1（待 tag））按已填版本核对本地 tag 是否存在。
 */

$repoRoot = dirname(__DIR__);
$docsFile = $repoRoot . '/docs/versions.md';
$strict = in_array('--strict', $GLOBALS['argv'], true);

if (!is_file($docsFile)) {
    fwrite(STDERR, "找不到版本矩阵文档：{$docsFile}\n");
    exit(2);
}

/* 组件名 → 仓库目录（同级布局；不在表中的行自动跳过） */
$repoMap = array(
    'PHP 模板引擎' => 'php-template-engine',
    '语义后端（LSP）' => 'zpte-language-server',
    'VSCode 扩展' => 'zpte-vscode',
    'JetBrains 插件' => 'zpte-jetbrains',
    'Zed 扩展' => 'zpte-zed',
    'Vim 语法' => 'zpte-vim',
    'OpenIDEA 插件' => 'zpte-openidea',
);

$lines = file($docsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$rows = array();
foreach ($lines as $line) {
    $line = trim($line);
    if (strpos($line, '|') !== 0) {
        continue;
    }
    $cells = array_map('trim', explode('|', trim($line, '|')));
    if (count($cells) < 2 || $cells[0] === '组件' || strpos($cells[0], '---') === 0) {
        continue;
    }
    $component = $cells[0];
    if (!isset($repoMap[$component])) {
        continue;
    }
    // 「无独立版本号」行（如 Vim：源码随引擎走）跳过核对（标注可能在任一列）
    if (strpos($line, '无独立版本号') !== false) {
        continue;
    }
    // 迁移中行（如「v1.17.0（tag）→ v1.17.1（待 tag）」）收集全部版本号：
    // 本机 tag 命中其中任一即视为一致
    if (preg_match_all('/(\d+\.\d+(?:\.\d+)?)/', $cells[1], $ms)) {
        $rows[$component] = $ms[1]; // 版本号数组
    }
}

if (empty($rows)) {
    fwrite(STDERR, "docs/versions.md 中未解析到任何组件版本行（表格格式变动？）\n");
    exit(2);
}

$mismatch = 0;
$missing = 0;
printf("%-22s %-10s %-14s %s\n", '组件', '文档版本', '本机 tag', '状态');
printf("%s\n", str_repeat('-', 64));
foreach ($rows as $component => $docVersions) {
    $dir = dirname($repoRoot) . '/' . $repoMap[$component];
    $docLabel = implode(' / ', (array)$docVersions);
    if (!is_dir($dir)) {
        printf("%-22s %-10s %-14s %s\n", $component, $docLabel, '—', '✗ 仓库不存在（' . $dir . '）');
        $missing += 1;
        continue;
    }
    // 期望 tag：v 前缀（文档行的每个版本号都是候选——迁移中行命中任一即一致）
    $expectedList = array();
    foreach ((array)$docVersions as $v) {
        $expectedList[] = 'v' . ltrim($v, 'v');
    }
    $actual = trim((string)shell_exec(
        'cd ' . escapeshellarg($dir) . ' && git describe --tags --match "v*" --abbrev=0 2>/dev/null'
    ));
    if ($actual === '') {
        printf("%-22s %-10s %-14s %s\n", $component, $docLabel, '—', '△ 无 tag（待打/待推）');
        $missing += 1;
        continue;
    }
    if (in_array($actual, $expectedList, true)) {
        printf("%-22s %-10s %-14s %s\n", $component, $docLabel, $actual, '✓ 一致');
        continue;
    }
    printf("%-22s %-10s %-14s %s\n", $component, $docLabel, $actual, '✗ 不一致');
    $mismatch += 1;
}

echo "\n";
// 引擎版本常量核对（ZPTE_VERSION ≥ 矩阵最新已发布版本——防发版忘 bump：
// 常量进缓存键盐，落后于已发布版本会导致版本盐倒退、缓存键错乱）
preg_match('/const ZPTE_VERSION = \'([^\']+)\'/', (string)file_get_contents($repoRoot . '/Template.php'), $engineConstM);
if (isset($rows['PHP 模板引擎']) && $engineConstM) {
    $docLatest = '';
    foreach ($rows['PHP 模板引擎'] as $v) {
        if ($docLatest === '' || version_compare($v, $docLatest, '>')) {
            $docLatest = $v;
        }
    }
    $constV = $engineConstM[1];
    $state = version_compare($constV, $docLatest, '>=') ? '一致（含开发版领先）' : '落后于已发布版本';
    printf("%-22s %-10s %-14s %s\n", '引擎版本常量', $docLatest, $constV, $state);
    if (version_compare($constV, $docLatest, '<')) {
        $mismatch += 1;
    }
}

if ($mismatch > 0 || $missing > 0) {
    echo "汇总：{$mismatch} 处不一致 / {$missing} 处缺 tag（本地 tag 未打或未推送均计缺）\n";
} else {
    echo "汇总：全部一致\n";
}
if ($strict && ($mismatch > 0 || $missing > 0)) {
    exit(1);
}
exit(0);
