<?php

/**
 * 渲染热路径并发压测（G1 路径串 memo + G2 tpl_freshness_mode 回归防线）
 *
 * 设计稿：docs/specs/2026-12-08-render-hotpath-perf-design.md
 *
 * 形态：6 个渲染 worker 进程（proc_open，模拟 FPM worker）+ 部署改写扰动
 * （原子 rename + mtime 保持——rsync -a/touch -r 的部署工具形态）+ 清缓存
 * 扰动（外部删除缓存树）。每 push 门禁：8s/模式 × strict+fast ≈ +20s。
 *
 * 断言（确定性，无时序误报）：
 *  1. 错字节 = 0——每次渲染输出必须逐字节等于「内容 A 的正确渲染」或
 *     「内容 B 的正确渲染」之一（期望由同引擎同数据预计算；陈旧是 fast
 *     已登记窗口，允许；错字节不允许）；
 *  2. worker 未知异常 = 0（已知响亮 halt 单独分类计数——清缓存与编译
 *     竞态的响亮失败是文档契约：宁停不错，v1.19.0 行为一致）；
 *  3. 总渲染数 ≥ 500（观测值 4 万+，60 倍裕量——防慢机误报）。
 *
 * 已知分类（不计失败）：竞态响亮 halt——清缓存与编译/锁竞态时的
 * 「宁停不错」响亮失败（编译锁降级、save 失败、validatePathInBase/
 * is_dir 路径校验 halt、D-07 重试上限），v1.19.0 对照行为一致。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class ConcurrencyStressTest extends TestKit
{
    /** 压测秒数/模式（CI 门禁口径；观测渲染 ~4000/worker/10s） */
    const SECONDS_PER_MODE = 8;
    const WORKERS = 6;
    const MIN_TOTAL_RENDERS = 500;

    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_cstress_');
        require_once __DIR__ . '/../plugins/filters.php'; // |upper 过滤器链（既有套件同款加载）
    }

    /** 独立沙箱内渲染指定内容，得到该内容的逐字节正确输出基准 */
    private function expectedOutput($content, $items)
    {
        $sandbox = $this->root . 'exp_' . md5($content) . '/';
        @mkdir($sandbox . 'tpl/', 0777, true);
        @mkdir($sandbox . 'cache/', 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $sandbox . 'tpl/',
            'tplCacheBaseDir' => $sandbox . 'cache/',
        );
        file_put_contents($sandbox . 'tpl/bench.htm', $content);
        $GLOBALS['a'] = true;
        $GLOBALS['items'] = $items;
        $out = Zandy_Template::outString('bench.htm', $sandbox . 'tpl/', $sandbox . 'cache/');
        unset($GLOBALS['a'], $GLOBALS['items']);
        return $out;
    }

    /** 部署形态原子写：临时文件 + rename + mtime 保持（rsync -a 形态） */
    private function atomicWritePreservingMtime($content)
    {
        $tplFile = $this->root . 'tpl/bench.htm';
        $oldMtime = @filemtime($tplFile);
        $tmp = $tplFile . '.tmp' . getmypid();
        file_put_contents($tmp, $content);
        if ($oldMtime !== false) {
            touch($tmp, $oldMtime);
        }
        rename($tmp, $tplFile);
    }

    /** 外部删除缓存树（部署窗口清缓存） */
    private function nukeCache()
    {
        $base = $this->root . 'cache/';
        if (!is_dir($base)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
    }

    /** 单模式压测：返回 array(总渲染, 错字节, 响亮halt, 未知异常) */
    private function stressOnce($tplA, $tplB, $items, $mode, $seconds)
    {
        // 期望输出基准（同引擎同数据预计算——确定性，无误报可能）
        $expectA = $this->expectedOutput($tplA, $items);
        $expectB = $this->expectedOutput($tplB, $items);

        // 共享根：内容 A 预热（编译产物就绪）
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tpl_freshness_mode' => $mode,
        );
        file_put_contents($this->root . 'tpl/bench.htm', $tplA);
        $GLOBALS['a'] = true;
        $GLOBALS['items'] = $items;
        Zandy_Template::outString('bench.htm', $this->root . 'tpl/', $this->root . 'cache/');

        // worker 脚本（每次运行生成——根路径随进程不同）
        $workerFile = $this->root . 'worker.php';
        $expectFileA = $this->root . 'expectA.bin';
        $expectFileB = $this->root . 'expectB.bin';
        file_put_contents($expectFileA, $expectA);
        file_put_contents($expectFileB, $expectB);
        file_put_contents($workerFile, '<?php
$root = $argv[1]; $enginePath = $argv[2]; $deadline = (int)$argv[3];
$exA = file_get_contents($argv[4]); $exB = file_get_contents($argv[5]);
$md5A = md5($exA); $md5B = md5($exB); $mode = $argv[6];
require $enginePath;
require_once dirname($enginePath) . "/plugins/filters.php"; // |upper 过滤器（独立进程需自行加载）
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => $root . "tpl/",
    "tplCacheBaseDir" => $root . "cache/",
    "tpl_freshness_mode" => $mode,
);
$GLOBALS["a"] = true;
$GLOBALS["items"] = array("甲", "乙");
$n = 0; $bad = 0; $lastWarn = "";
$report = $argv[7];
set_error_handler(function ($no, $str) { $GLOBALS["lastWarn"] = $str; return true; });
while (microtime(true) < $deadline) {
    $out = Zandy_Template::outString("bench.htm", $root . "tpl/", $root . "cache/");
    $n++;
    if (md5($out) !== $md5A && md5($out) !== $md5B) {
        $bad++;
        if ($bad <= 3) {
            // 立即落盘——后续 halt 不能吞掉证据
            file_put_contents($report, "bad#{$bad} len=" . strlen($out) . " head=" . json_encode(substr($out, 0, 120)) . "\n", FILE_APPEND);
        }
    }
    if ($n % 250 === 0) {
        // 检查点计数——清缓存竞态 halt 时累计不丢（父进程按最大检查点求和）
        file_put_contents($report, "cp {$n} {$bad}\n", FILE_APPEND);
    }
}
restore_error_handler();
file_put_contents($report, "cp {$n} {$bad}\n", FILE_APPEND);
echo json_encode(array("renders" => $n, "bad" => $bad)), "\n";
exit($bad > 0 ? 3 : 0);
');

        // 启动 worker（stdout 全捕获）
        $deadline = microtime(true) + $seconds;
        $procs = array();
        $pipes = array();
        $reportFiles = array();
        for ($i = 0; $i < self::WORKERS; $i++) {
            $reportFiles[$i] = $this->root . "report_$i.log";
            @unlink($reportFiles[$i]);
    $procs[$i] = proc_open(
        PHP_BINARY . ' -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.file_update_protection=0 '
            . escapeshellarg($workerFile) . ' ' . escapeshellarg($this->root) . ' '
            . escapeshellarg(__DIR__ . '/../Template.php') . ' '
            . escapeshellarg((string) (int) $deadline) . ' ' . escapeshellarg($expectFileA) . ' '
            . escapeshellarg($expectFileB) . ' ' . escapeshellarg($mode) . ' '
            . escapeshellarg($reportFiles[$i]) . ' 2>&1',
        array(1 => array('pipe', 'w')),
        $pipes[$i]
    );
        }

        // 扰动：部署改写（原子 + mtime 保持）+ 清缓存（生产节奏 1s/5s）
        $toggles = 0;
        $clears = 0;
        $showA = true;
        $nextToggle = microtime(true) + 1.0;
        $nextClear = microtime(true) + 5.0;
        while (microtime(true) < $deadline) {
            $now = microtime(true);
            if ($now >= $nextToggle) {
                $showA = !$showA;
                $this->atomicWritePreservingMtime($showA ? $tplA : $tplB);
                $toggles++;
                $nextToggle = $now + 1.0;
            }
            if ($now >= $nextClear) {
                $this->nukeCache();
                $clears++;
                $nextClear = $now + 5.0;
            }
            usleep(20000);
        }

        // 收割
        $renders = 0;
        $bad = 0;
        $loudHalts = 0;
        $unknown = 0;
        $haltMessages = array();
        $knownPatterns = array(
            'is not a valid cache path',
            '编译锁不可用',
            'save compiled file failed',
            '模板语法错误',
            '并发清缓存竞态',
        );
        foreach ($procs as $i => $p) {
            $out = stream_get_contents($pipes[$i][1]);
            fclose($pipes[$i][1]);
            $code = proc_close($p);
            $r = json_decode(trim((string) $out), true);
            $workerRenders = 0;
            $workerBad = 0;
            if (is_array($r) && isset($r['renders'], $r['bad'])) {
                $workerRenders = (int) $r['renders'];
                $workerBad = (int) $r['bad'];
            }
            // 检查点计数（每 250 渲染落盘）——worker 中途 halt 时 JSON 缺失，
            // 按报告文件里最大检查点计；两者取大（JSON ≥ 最后检查点）
            if (is_file($reportFiles[$i])) {
                $cpR = 0;
                $cpB = 0;
                foreach (file($reportFiles[$i]) as $line) {
                    if (preg_match('/^cp (\d+) (\d+)$/', trim($line), $m)) {
                        $cpR = max($cpR, (int) $m[1]);
                        $cpB = max($cpB, (int) $m[2]);
                    }
                }
                $workerRenders = max($workerRenders, $cpR);
                $workerBad = max($workerBad, $cpB);
            }
            $renders += $workerRenders;
            $bad += $workerBad;
            if (!is_array($r) || $code !== 0) {
            // 未打印 tally = worker 中途 halt/崩溃——分类
            $isKnown = false;
            foreach ($knownPatterns as $pat) {
                if (strpos((string) $out, $pat) !== false) {
                    $isKnown = true;
                    break;
                }
            }
            if ($isKnown) {
                $loudHalts++;
                // 去重收集 halt 首行（间歇性失败时的定位证据）
                foreach (explode("\n", (string) $out) as $line) {
                    $line = trim($line);
                    if ($line !== '' && strpos($line, 'Zandy_Template halt:') === 0 && !isset($haltMessages[$line])) {
                        $haltMessages[$line] = true;
                        break; // 每个取值取第一条 halt 即可
                    }
                }
            } else {
                $unknown++;
            }
            }
        }
        @unlink($workerFile);
        @unlink($expectFileA);
        @unlink($expectFileB);

        return array($renders, $bad, $loudHalts, $unknown, $toggles, $clears, array_keys($haltMessages));
    }

    public function runAll()
    {
        $items = array('甲', '乙');
        $tplA = '<!--{foreach $items as $it}--><div class="row"><span class="sku">{$it}</span>'
            . '<!--{if $it == "甲"}--><em>首选</em><!--{else}--><span>备选</span><!--{/if}-->'
            . '<b>{$it|upper}</b></div><!--{/foreach}--><!--{if $a}-->OK<!--{/if}-->';
        // 同 size 不同内容（同 size 巧合窗口构造——fast 模式登记窗口的应力形态）
        $tplB = str_replace('首选', '备选', str_replace('备选', '首选', $tplA)); // 交换后同长
        $tplB = str_replace('OK', 'KO', $tplB);

        $grandRenders = 0;
        $grandBad = 0;
        $grandUnknown = 0;
        $info = array();

        foreach (array('strict', 'fast') as $mode) {
            list($renders, $bad, $loudHalts, $unknown, $toggles, $clears, $haltMsgs) =
                $this->stressOnce($tplA, $tplB, $items, $mode, self::SECONDS_PER_MODE);
            $grandRenders += $renders;
            $grandBad += $bad;
            $grandUnknown += $unknown;
            $info[] = "{$mode}: 渲染 {$renders} / 错字节 {$bad} / 响亮 halt {$loudHalts}"
                . " / 改写 {$toggles} / 清缓存 {$clears}"
                . ($haltMsgs ? "\n    halt 消息: " . implode(' || ', $haltMsgs) : '');
        }

        foreach ($info as $line) {
            echo "  {$line}\n";
        }

        $this->assertTrue($grandBad === 0, "并发错字节为零（实测 {$grandBad}）——错字节即真实缺陷");
        $this->assertTrue($grandUnknown === 0, "worker 未知异常为零（实测 {$grandUnknown}；已知响亮 halt 属文档契约，单独计数）");
        $this->assertTrue($grandRenders >= self::MIN_TOTAL_RENDERS, '并发渲染总数 ≥ ' . self::MIN_TOTAL_RENDERS . "（实测 {$grandRenders}，防慢机误报下限）");

        $ok = $this->summary('渲染热路径并发压测（G1 路径 memo + G2 freshness_mode）');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ConcurrencyStressTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
