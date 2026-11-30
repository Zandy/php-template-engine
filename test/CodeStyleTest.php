<?php
/**
 * 代码格式合规测试（v1.14.0）
 *
 * 把 PhpStorm 默认风格的关键规则固化为 CI 守卫，防止风格再次漂移：
 *   - 无 tab 缩进（行首）
 *   - 无行尾空白
 *   - 文件末尾换行
 *   - 行首缩进为 4 的倍数（docblock 的 " * " 行除外）
 *   - 无单行内联块（if/foreach/... { ... } 一行写完）
 *
 * 范围：自写 PHP 文件（排除缓存/生成目录）。
 */

class CodeStyleTest
{
    private $pass = 0;
    private $fail = 0;

    private function assert($cond, $msg)
    {
        if ($cond) {
            $this->pass++;
            echo "✓ PASS: {$msg}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$msg}\n";
        }
    }

    /** 自写 PHP 文件清单（排除缓存/生成目录） */
    private function files()
    {
        $root = dirname(__DIR__);
        $out = array();
        $globs = array(
            $root . '/Template*.php',
            $root . '/plugins/*.php',
            $root . '/examples/*.php',
            $root . '/examples/tools/*.php',
            $root . '/scripts/*.php',
            $root . '/test/*.php',
        );
        foreach ($globs as $g) {
            foreach (glob($g) ?: array() as $f) {
                $out[] = $f;
            }
        }
        sort($out);
        return $out;
    }

    private function scan($file)
    {
        $problems = array();
        $raw = file_get_contents($file);
        if ($raw === false) {
            return array('无法读取');
        }
        if (substr($raw, -1) !== "\n") {
            $problems[] = '缺少文件末尾换行';
        }
        $lines = explode("\n", rtrim($raw, "\n"));
        $heredocEnd = null; // heredoc/nowdoc 内容不是代码，跳过格式检查
        foreach ($lines as $i => $line) {
            $no = $i + 1;
            if ($heredocEnd !== null) {
                if (preg_match('/^\s*' . preg_quote($heredocEnd, '/') . ';?\s*$/', $line)) {
                    $heredocEnd = null;
                }
                continue;
            }
            if (preg_match('/<<<[\'"]?(\w+)[\'"]?/', $line, $hm)) {
                $heredocEnd = $hm[1];
            }
            // 行尾空白
            if ($line !== rtrim($line)) {
                $problems[] = "第 {$no} 行：行尾空白";
            }
            // 行首 tab
            if (preg_match('/^\t/', $line)) {
                $problems[] = "第 {$no} 行：行首 tab";
            }
            // 缩进 4 倍数（docblock " * " 行与续行豁免）
            if (preg_match('/^( +)\S/', $line, $m)) {
                $indent = strlen($m[1]);
                $isDocCont = (bool)preg_match('/^\s*\*/', $line);
                if ($indent % 4 !== 0 && !$isDocCont) {
                    $problems[] = "第 {$no} 行：缩进 {$indent} 非 4 的倍数";
                }
            }
            // 单行内联块（排除含注释的误报）
            if (preg_match('/^\s*(if|elseif|else|foreach|for|while|switch|catch)\s*\([^)]*\)\s*\{ [^{}]+ \}\s*$/', $line)) {
                $problems[] = "第 {$no} 行：单行内联块";
            }
        }
        return $problems;
    }

    public function run()
    {
        $files = $this->files();
        $this->assert(!empty($files), '找到自写 PHP 文件（' . count($files) . ' 个）');

        $bad = array();
        foreach ($files as $f) {
            $probs = $this->scan($f);
            if (!empty($probs)) {
                $bad[basename($f)] = $probs;
            }
        }
        $this->assert(empty($bad), '全部自写 PHP 文件格式合规（违规文件 ' . count($bad) . ' 个）');
        if (!empty($bad)) {
            $shown = 0;
            foreach ($bad as $name => $probs) {
                echo "  - {$name}: " . implode('；', array_slice($probs, 0, 3)) . "\n";
                if (++$shown >= 8) {
                    echo "  ...（仅显示前 8 个违规文件）\n";
                    break;
                }
            }
        }

        echo "\n===== 格式合规测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }
}

$test = new CodeStyleTest();
exit($test->run() ? 0 : 1);
