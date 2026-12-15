<?php
/**
 * 测试覆盖率采集（scripts/coverage.php）——零依赖 PCOV 方案
 *
 * 原理：PCOV 原生函数（pcov\start/stop/collect）产出原始行命中数据，
 * 不依赖 php-code-coverage（保持零 Composer 依赖纪律）。父进程逐个以
 * 子进程跑测试套件（auto_prepend/append 采集），聚合后对目标文件给出
 * 「可执行行近似 / 命中 / 覆盖率 / 未覆盖行区间」报告。
 *
 * 用法：
 *   php scripts/coverage.php                     # 全量 test/*Test.php
 *   php scripts/coverage.php --tests X.php,Y.php # 指定套件（相对 test/）
 *   php scripts/coverage.php --target Template.php --out /tmp/cov.txt
 *
 * 退出码：0 = 报告生成；2 = 环境不满足（pcov 缺失 / 目录不存在）。
 * 注意：报告覆盖主进程 + TestKit::runPhp / runScriptFile / spawnWorkers
 * 子进程路径；无 pcov 环境（PHP <7.1）与少量 CLI 契约子进程不在采集范围。
 */

/* ------------------------------------------------------------------ */
/* 库函数（测试可消费；条件声明需实际执行——库 guard 在函数区之后）        */
/* ------------------------------------------------------------------ */

if (!function_exists('zpte_cov_merge')) {
    /**
     * 聚合多份采集数据：同名文件同行取最大命中数（子进程间按「任一执行过」口径）
     * @param array $collects 采集数据列表，每份形如 {file: {line: hits}}
     * @return array {file: {line: hits}}
     */
    function zpte_cov_merge($collects)
    {
        $out = array();
        foreach ((array)$collects as $collect) {
            if (!is_array($collect)) {
                continue;
            }
            foreach ($collect as $file => $lines) {
                if (!is_array($lines)) {
                    continue;
                }
                if (!isset($out[$file])) {
                    $out[$file] = array();
                }
                foreach ($lines as $line => $hits) {
                    $line = (int)$line;
                    $hits = (int)$hits;
                    if ($line <= 0) {
                        continue;
                    }
                    if (!isset($out[$file][$line]) || $out[$file][$line] < $hits) {
                        $out[$file][$line] = $hits;
                    }
                }
            }
        }
        return $out;
    }
}

if (!function_exists('zpte_cov_code_lines')) {
    /**
     * 目标文件的「可执行行近似」集合：token 扫描，剔除注释/纯空白/纯 HTML 行
     * （PHP 源码全文件近似；heredoc 内文本行按 token 归属处理）
     * @param string $file 目标文件路径
     * @return array 行号集合（int[]）
     */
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
                // 注释与纯空白不构成可执行行
                if ($id === T_COMMENT || $id === T_DOC_COMMENT || $id === T_WHITESPACE) {
                    continue;
                }
                if (defined('T_INLINE_HTML') && $id === T_INLINE_HTML) {
                    continue;
                }
                $lines[(int)$line] = true;
            } else {
                // 单字符 token（括号/分号等）：无行号，跳过（同行必有数组 token）
            }
        }
        return array_map('intval', array_keys($lines));
    }
}

if (!function_exists('zpte_cov_report')) {
    /**
     * 生成文本报告
     * @param array $agg 聚合数据 {file: {line: hits}}
     * @param string $target 目标文件绝对路径
     * @param int $suiteTotal 套件数
     * @param int $suiteFailed 失败套件数
     * @param int $maxRanges 未覆盖区间展示上限
     * @return string 报告文本
     */
    function zpte_cov_report($agg, $target, $suiteTotal, $suiteFailed, $maxRanges = 40)
    {
        $fileHits = isset($agg[$target]) ? $agg[$target] : array();
        $codeLines = zpte_cov_code_lines($target);
        $covered = 0;
        foreach ($codeLines as $line) {
            if (isset($fileHits[$line]) && $fileHits[$line] > 0) {
                $covered += 1;
            }
        }
        $total = count($codeLines);
        $rate = $total > 0 ? round($covered * 100 / $total, 2) : 0.0;

        // 未覆盖行 → 连续区间
        $uncovered = array();
        foreach ($codeLines as $line) {
            if (!isset($fileHits[$line]) || $fileHits[$line] <= 0) {
                $uncovered[] = $line;
            }
        }
        $ranges = array();
        $start = null;
        $prev = null;
        foreach ($uncovered as $line) {
            if ($start === null) {
                $start = $line;
            } elseif ($line !== $prev + 1) {
                $ranges[] = array($start, $prev);
                $start = $line;
            }
            $prev = $line;
        }
        if ($start !== null) {
            $ranges[] = array($start, $prev);
        }

        $out = "==========================================\n";
        $out .= "Zpte 覆盖率报告（PCOV 零依赖采集）\n";
        $out .= "==========================================\n";
        $out .= '目标：' . $target . "\n";
        $out .= sprintf("可执行行（近似）：%d；命中：%d；覆盖率：%.2f%%\n", $total, $covered, $rate);
        $out .= '套件：' . $suiteTotal . " 个（失败 " . $suiteFailed . " 个）\n";
        $out .= '未覆盖行区间：' . count($ranges) . " 个";
        if (!empty($ranges)) {
            // PHP array_slice 长度 0 = 空数组；--max-ranges 0 语义 = 全量区间
            $limit = $maxRanges === 0 ? count($ranges) : $maxRanges;
            $out .= ($maxRanges === 0 ? "（全量）\n" : "（前 " . min($limit, count($ranges)) . " 个）\n");
            foreach (array_slice($ranges, 0, $limit) as $range) {
                $out .= $range[0] === $range[1]
                    ? '  - L' . $range[0] . "\n"
                    : '  - L' . $range[0] . '-L' . $range[1] . "\n";
            }
        } else {
            $out .= "\n";
        }
        $out .= "边界：TestKit::runPhp / runScriptFile / spawnWorkers 子进程已并入采集；无 pcov 环境（<7.1）不在采集范围；可执行行为 token 近似。\n";
        return $out;
    }
}

if (!function_exists('zpte_cov_child_collect')) {
    /**
     * 子进程 append 阶段：采集并落盘（JSON）
     * @param string $outFile 输出路径（env ZPTE_COV_OUT）
     * @return void
     */
    function zpte_cov_child_collect($outFile)
    {
        if ($outFile === '' || $outFile === null) {
            return; // 无指定输出路径时静默跳过，避免 PHP 8 file_put_contents('') 抛 ValueError
        }
        if (!function_exists('pcov\\collect')) {
            return;
        }
        $data = \pcov\collect();
        @file_put_contents((string)$outFile, json_encode($data));
    }
}

if (defined('ZPTE_COV_LIB')) {
    return; // 测试/库形态：函数已定义，不执行采集与 CLI 逻辑
}

/* ------------------------------------------------------------------ */
/* 子进程采集模式（auto_prepend / auto_append 双阶段，同文件两次包含）   */
/* ------------------------------------------------------------------ */

if (getenv('ZPTE_COV_CHILD') === '1') {
    if (!defined('ZPTE_COV_STARTED')) {
        define('ZPTE_COV_STARTED', true);
        if (function_exists('pcov\start')) {
            \pcov\start();
        }
        // 测试套件以 exit() 收尾——auto_append 不会执行，采集挂在 shutdown 上
        register_shutdown_function(function () {
            if (function_exists('pcov\stop')) {
                \pcov\stop();
            }
            zpte_cov_child_collect((string)getenv('ZPTE_COV_OUT'));
        });
        return; // prepend 阶段结束
    }
    return; // append 阶段由 shutdown 覆盖（auto_append 兜底）
}

/* ------------------------------------------------------------------ */
/* CLI 主流程                                                          */
/* ------------------------------------------------------------------ */

$args = array_slice($argv, 1);
$testsArg = null;
$targetArg = null;
$outArg = null;
$maxRangesArg = 40;
for ($i = 0; $i < count($args); $i++) {
    $a = $args[$i];
    if ($a === '--tests' && isset($args[$i + 1])) {
        $testsArg = $args[++$i];
    } elseif ($a === '--target' && isset($args[$i + 1])) {
        $targetArg = $args[++$i];
    } elseif ($a === '--out' && isset($args[$i + 1])) {
        $outArg = $args[++$i];
    } elseif ($a === '--max-ranges' && isset($args[$i + 1])) {
        $maxRangesArg = max(0, (int)$args[++$i]);
    } elseif ($a === '-h' || $a === '--help') {
        fwrite(STDERR, "用法：php scripts/coverage.php [--tests X.php,Y.php] [--target Template.php] [--out 报告.txt] [--max-ranges N（默认 40；0=全量区间）]\n");
        exit(0);
    }
}

// 父进程不装 pcov 也可运行（采集在子进程）——探测子进程能否加载
// PHP_OS_FAMILY 是 7.2+ 常量——5.6 兼容口径按 PHP_OS 前缀判定
$pcovExt = (defined('PHP_OS_FAMILY') ? PHP_OS_FAMILY : (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? 'Windows' : '')) === 'Windows' ? 'pcov.dll' : 'pcov.so';
$probe = shell_exec(escapeshellarg(PHP_BINARY) . ' -m 2>/dev/null');
if (strpos((string)$probe, 'pcov') !== false) {
    // ini 已加载 pcov——置空扩展名：禁止再传 -d extension，防「Module already loaded」污染子进程 stdout
    $pcovExt = '';
} else {
    $probe = shell_exec(escapeshellarg(PHP_BINARY) . ' -d extension=' . escapeshellarg($pcovExt) . ' -m 2>/dev/null');
}
if (strpos((string)$probe, 'pcov') === false) {
    fwrite(STDERR, "覆盖率采集需要子进程可加载 pcov 扩展（pecl install pcov，PHP 7.1+）。探测失败。\n");
    exit(2);
}

// 全量套件 + runScriptFile/runPhp 子进程 JSON 聚合远超默认 128M memory_limit
@ini_set('memory_limit', '512M');

$root = dirname(__DIR__);
$testDir = $root . '/test/';
if (!is_dir($testDir)) {
    fwrite(STDERR, "测试目录不存在：{$testDir}\n");
    exit(2);
}

if ($testsArg !== null) {
    $suites = array();
    foreach (explode(',', $testsArg) as $name) {
        $name = trim($name);
        if ($name === '') {
            continue;
        }
        $suites[] = $testDir . basename($name);
    }
} else {
    $suites = glob($testDir . '*Test.php');
    sort($suites);
}
if (empty($suites)) {
    fwrite(STDERR, "未找到任何测试套件（{$testDir}*Test.php）\n");
    exit(2);
}

$target = ($targetArg !== null && $targetArg !== '') ? $targetArg : $root . '/Template.php';
// 归一化为绝对路径——PCOV 采集键为绝对路径，相对目标会导致合并查找落空（0 命中）
$targetReal = realpath($target);
if ($targetReal !== false) {
    $target = $targetReal;
}
if (!is_file($target)) {
    fwrite(STDERR, "目标文件不存在：{$target}\n");
    exit(2);
}

$tmpDir = rtrim(sys_get_temp_dir(), '/\\') . '/zpte_cov_' . uniqid();
@mkdir($tmpDir, 0700, true);

$self = __FILE__;
$failed = 0;
$done = 0;
foreach ($suites as $suite) {
    $covOut = $tmpDir . '/' . basename($suite) . '.json';
    $cmd = escapeshellarg(PHP_BINARY)
        . ($pcovExt !== '' ? ' -d extension=' . escapeshellarg($pcovExt) : '')
        . ' -d pcov.enabled=1'
        . ' -d pcov.directory=' . escapeshellarg($root) // 采集范围：仓库根（默认 cwd 口径会漏 Template.php）
        . ' -d auto_prepend_file=' . escapeshellarg($self)
        . ' -d auto_append_file=' . escapeshellarg($self)
        . ' ' . escapeshellarg($suite);
    $env = array_merge(array_filter(array_merge($_SERVER, $_ENV), 'is_scalar'), array(
        'ZPTE_COV_CHILD' => '1',
        'ZPTE_COV_OUT' => $covOut,
        'ZPTE_COV_EXT' => $pcovExt, // ini 已加载时为空串：内层子进程不再 -d extension（防重复加载警告）
        'ZPTE_COV_DIR' => getenv('ZPTE_COV_INNER') === '0' ? '' : $tmpDir, // 内层 runPhp 子进程落盘目录（ZPTE_COV_INNER=0 可关，便于 A/B 对照）
    ));
    $proc = proc_open($cmd, array(), $pipes, $testDir, $env);
    if (!is_resource($proc)) {
        echo "✗ {$suite}（子进程启动失败）\n";
        $failed += 1;
        continue;
    }
    $code = proc_close($proc);
    if ($code !== 0) {
        echo "✗ {$suite}（exit {$code}）\n";
        $failed += 1;
    } else {
        echo "✓ {$suite}\n";
    }
    $done += 1;
}

// 聚合
$collects = array();
foreach (glob($tmpDir . '/*.json') as $jsonFile) {
    $raw = @file_get_contents($jsonFile);
    if ($raw !== false) {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            $collects[] = $data;
        }
    }
}
$agg = zpte_cov_merge($collects);

// 清理采集临时目录（报告不依赖它）
foreach ((array)glob($tmpDir . '/*.json') as $f) {
    @unlink($f);
}
@rmdir($tmpDir);

$report = zpte_cov_report($agg, $target, $done, $failed, $maxRangesArg);
if ($outArg !== null && $outArg !== '') {
    if (@file_put_contents($outArg, $report) === false) {
        fwrite(STDERR, "报告写回失败：{$outArg}\n");
        exit(2);
    }
    echo "报告已写入：{$outArg}\n";
} else {
    echo $report;
}
exit(0);
