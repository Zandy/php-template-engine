<?php
/**
 * 结构诊断 CLI 示例（scripts/validate.php）
 *
 * 演示批量结构诊断：缺陷模板逐条给码/行号/建议，退出码可作 CI 门禁。
 *
 * 运行：php examples/validate_demo.php
 */

// 夹具：validate.php 接收目录——好/坏分放两个目录
$goodDir = sys_get_temp_dir() . '/zte_validate_good_' . uniqid() . '/';
$badDir = sys_get_temp_dir() . '/zte_validate_bad_' . uniqid() . '/';
@mkdir($goodDir, 0777, true);
@mkdir($badDir, 0777, true);
file_put_contents($goodDir . 'good.zpte.htm', '<!--{if $ok}-->OK<!--{/if}-->');
file_put_contents($badDir . 'broken.zpte.htm', "<!--{if \$x}-->未闭合的块");
file_put_contents($badDir . 'inter.zpte.htm', "<!--{if \$a}--><!--{loop \$b}--><!--{/if}--><!--{/loop}-->");

// ① 结构正确：安静通过（exit 0）
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/validate.php')
    . ' ' . escapeshellarg($goodDir), $o1, $c1);
echo "① 结构正确：exit={$c1}（0 = 无缺陷）\n";

// ② 缺陷目录：逐条码/行号/建议
echo "② 结构缺陷（未闭合 + 交错嵌套）：\n";
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/validate.php')
    . ' ' . escapeshellarg($badDir), $o2, $c2);
echo implode("\n", array_slice($o2, 0, 6)), "\n";
echo "   exit={$c2}（非零 = 有缺陷，CI 可作门禁）\n";

// ③ 目录批量 --quiet
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../scripts/validate.php')
    . ' ' . escapeshellarg($badDir) . ' --quiet', $o3, $c3);
echo "③ --quiet：exit={$c3}（quiet 只出缺陷行，配 CI 供机器消费）\n";

// 清理
foreach ((array)glob($goodDir . '*.zpte.htm') as $f) { @unlink($f); }
foreach ((array)glob($badDir . '*.zpte.htm') as $f) { @unlink($f); }
@rmdir($goodDir);
@rmdir($badDir);
