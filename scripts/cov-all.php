<?php
/**
 * 全量覆盖率驱动（PHP 8.6 无 pcov 方案，phpdbg oplog 采集）
 *
 * 用法：
 *   phpdbg -qrr scripts/cov-all.php [--out 报告路径]
 *
 * 流程：遍历 test/*Test.php → 逐个 phpdbg 子进程采集（cov-one.php）→
 * 聚合（同行取最大命中）→ 输出报告（总可执行行/命中/覆盖率/未覆盖区间）。
 * 注意：套件内子进程（runPhp 编译验证类）的执行不在采集范围——报告为
 * 「主进程内执行路径」的覆盖，属已知边界。
 */
if (PHP_SAPI !== 'phpdbg') {
    fwrite(STDERR, "cov-all: 需在 phpdbg 下运行（phpdbg -qrr scripts/cov-all.php）\n");
    exit(2);
}
$root = dirname(__DIR__);
$outPath = $root . '/coverage-report.txt';
for ($i = 1; $i < $argc; $i++) {
    if ($argv[$i] === '--out' && isset($argv[$i + 1])) {
        $outPath = $argv[$i + 1];
    }
}

$suites = glob($root . '/test/*Test.php');
sort($suites);
$tmpDir = sys_get_temp_dir() . '/zpte_cov_' . getmypid() . '/';
mkdir($tmpDir, 0700, true);

// 逐套件采集（子进程）
$pass = 0;
$fail = 0;
foreach ($suites as $k => $suite) {
    $json = $tmpDir . basename($suite, '.php') . '.json';
    $cmd = escapeshellarg(PHP_BINARY) . ' -qrr ' . escapeshellarg($root . '/scripts/cov-one.php')
        . ' ' . escapeshellarg($suite) . ' ' . escapeshellarg($json) . ' 2>&1';
    $output = shell_exec($cmd);
    $last = trim((string)substr(trim((string)$output), strrpos(trim((string)$output), "\n") + 1));
    if (is_file($json)) {
        $pass += 1;
    } else {
        $fail += 1;
        echo "采集失败：", basename($suite), "（尾行：", $last, "）", PHP_EOL;
    }
    echo "\r进度：", ($k + 1), '/', count($suites);
}
echo PHP_EOL;

// 静态「可执行行近似」全集（与 scripts/coverage.php 的
// zpte_cov_code_lines 同口径：token 扫描，剔除注释/空白/内联 HTML）
function zpte_cov_code_lines($file)
{
    $src = @file_get_contents($file);
    if ($src === false) {
        return array();
    }
    $tokens = @token_get_all($src);
    $lines = array();
    foreach ($tokens as $token) {
        if (is_array($token)) {
            list($id, $text, $line) = $token;
            if ($id === T_COMMENT || $id === T_DOC_COMMENT || $id === T_WHITESPACE) {
                continue;
            }
            if (defined('T_INLINE_HTML') && $id === T_INLINE_HTML) {
                continue;
            }
            $lines[(int)$line] = true;
        }
    }
    return array_map('intval', array_keys($lines));
}

// 聚合执行行（oplog 只记录「执行过的行」——全集取静态近似做差）
$agg = array();
$engineFile = $root . '/Template.php';
foreach (glob($tmpDir . '*.json') as $json) {
    $d = json_decode(file_get_contents($json), true);
    foreach ((array)$d as $file => $lines) {
        if ($file !== $engineFile || !is_array($lines)) {
            continue;
        }
        foreach ($lines as $line => $hits) {
            $line = (int)$line;
            if (!isset($agg[$line]) || $hits > $agg[$line]) {
                $agg[$line] = $hits;
            }
        }
    }
}

// 全集 = 静态近似；未覆盖 = 全集 - 执行过的行
$allLines = zpte_cov_code_lines($engineFile);
$total = count($allLines);
$hit = 0;
$missLines = array();
foreach ($allLines as $line) {
    if (isset($agg[$line]) && $agg[$line] > 0) {
        $hit += 1;
    } else {
        $missLines[] = $line;
    }
}
$pct = $total > 0 ? sprintf('%.2f', $hit / $total * 100) : '0.00';

// 未覆盖行压缩为区间
$ranges = array();
foreach ($missLines as $line) {
    if ($ranges && $line === $ranges[count($ranges) - 1][1] + 1) {
        $ranges[count($ranges) - 1][1] = $line;
    } else {
        $ranges[] = array($line, $line);
    }
}
$rangesText = array();
foreach ($ranges as $r) {
    $rangesText[] = $r[0] === $r[1] ? ('L' . $r[0]) : ('L' . $r[0] . '-L' . $r[1]);
}

$lines = array();
$lines[] = '==========================================';
$lines[] = 'Zandy_Template 覆盖率报告（phpdbg oplog 采集，PHP ' . PHP_VERSION . '）';
$lines[] = '==========================================';
$lines[] = '目标：Template.php';
$lines[] = '可执行行：' . $total . '；命中：' . $hit . '；覆盖率：' . $pct . '%';
$lines[] = '套件：' . count($suites) . ' 个（采集成功 ' . $pass . ' / 失败 ' . $fail . '）';
$lines[] = '未覆盖行区间：' . count($ranges) . ' 个';
$lines[] = '边界：套件内子进程（runPhp 类）不在采集范围——主进程内执行路径口径';
$lines[] = '';
foreach ($rangesText as $r) {
    $lines[] = '  - ' . $r;
}
file_put_contents($outPath, implode("\n", $lines) . "\n");
echo '报告已写入：', $outPath, PHP_EOL;
echo '覆盖率：', $pct, '%（', $hit, '/', $total, ' 行）', PHP_EOL;

// 清理
foreach (glob($tmpDir . '*') as $f) {
    @unlink($f);
}
@rmdir($tmpDir);
