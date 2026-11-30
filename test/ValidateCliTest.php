<?php
/**
 * validate CLI 测试（v1.14.0）
 *
 * 覆盖：合法模板目录退出码 0 / 有结构错误退出码 1 / --json 输出结构 /
 * --quiet 只输出问题 / 用法错误退出码 2。
 */

require_once __DIR__ . '/../Template.php';

class ValidateCliTest
{
    private $pass = 0;
    private $fail = 0;
    private $script;

    public function __construct()
    {
        $this->script = dirname(__DIR__) . '/scripts/validate.php';
    }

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

    /** 运行 CLI，返回 array(退出码, stdout) */
    private function execCli($args)
    {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->script) . ' ' . $args . ' 2>&1';
        $out = array();
        $code = 0;
        exec($cmd, $out, $code);
        return array($code, implode("\n", $out));
    }

    private function makeTplDir($name, array $tpls)
    {
        $base = sys_get_temp_dir() . '/zte_vcli_' . $name . '_' . uniqid();
        mkdir($base, 0777, true);
        foreach ($tpls as $file => $content) {
            if (!is_dir(dirname($base . '/' . $file))) {
                mkdir(dirname($base . '/' . $file), 0777, true);
            }
            file_put_contents($base . '/' . $file, $content);
        }
        return $base;
    }

    public function run()
    {
        // 1. 合法目录 → 退出码 0
        $okDir = $this->makeTplDir('ok', array(
            'a.htm' => '<h1>{$title}</h1><!--{if $x}-->Y<!--{/if}-->',
            'b.htm' => '<!--{loop $a as $i}-->{$i}<!--{/loop}-->',
        ));
        list($code, $out) = $this->execCli(escapeshellarg($okDir));
        $this->assert($code === 0, '合法目录退出码 0');
        $this->assert(strpos($out, '2 个模板') !== false && strpos($out, '0 个有结构错误') !== false, '汇总正确（2 个模板 0 错误）');

        // 2. 有结构错误 → 退出码 1 + 错误码输出
        $badDir = $this->makeTplDir('bad', array(
            'broken.htm' => "line1\n<!--{if \$x}-->no close",
            'ok.htm' => '<p>fine</p>',
        ));
        list($code, $out) = $this->execCli(escapeshellarg($badDir));
        $this->assert($code === 1, '有结构错误退出码 1');
        $this->assert(strpos($out, '✗ broken.htm') !== false, '列出出错文件');
        $this->assert(strpos($out, 'ZTE101') !== false, '输出错误码 ZTE101');
        $this->assert(strpos($out, '第 2 行') !== false, '输出模板行号');
        $this->assert(strpos($out, '建议：') !== false, '输出修复建议');

        // 3. --json → 合法 JSON 且含诊断字段
        list($code, $out) = $this->execCli(escapeshellarg($badDir) . ' --json');
        $decoded = json_decode($out, true);
        $this->assert($code === 1 && is_array($decoded), '--json 输出可解析数组');
        $this->assert(isset($decoded[0]['file']) && isset($decoded[0]['diagnostics'][0]['code']), '--json 含 file/diagnostics/code 字段');
        $this->assert($decoded[0]['diagnostics'][0]['code'] === 'ZTE101', '--json 错误码正确');

        // 4. --quiet → 只输出问题文件
        list($code, $out) = $this->execCli(escapeshellarg($badDir) . ' --quiet');
        $this->assert($code === 1 && strpos($out, '✓ ok.htm') === false, '--quiet 不输出通过文件');
        $this->assert(strpos($out, '✗ broken.htm') !== false, '--quiet 仍输出问题文件');

        // 5. 用法错误 → 退出码 2
        list($code, $out) = $this->execCli('');
        $this->assert($code === 2, '无参数退出码 2');
        list($code, $out) = $this->execCli(escapeshellarg('/no/such/dir'));
        $this->assert($code === 2, '不存在的目录退出码 2');

        // 6. 递归子目录
        $nestedDir = $this->makeTplDir('nested', array('sub/deep.htm' => '<!--{/if}-->'));
        list($code, $out) = $this->execCli(escapeshellarg($nestedDir));
        $this->assert($code === 1 && strpos($out, 'sub/deep.htm') !== false, '递归扫描子目录');

        // 清理
        foreach (array($okDir, $badDir, $nestedDir) as $d) {
            $this->rmdir($d);
        }

        echo "\n===== validate CLI 测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    private function rmdir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}

$test = new ValidateCliTest();
exit($test->run() ? 0 : 1);
