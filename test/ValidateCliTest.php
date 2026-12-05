<?php
/**
 * validate CLI 测试（v1.14.0）
 *
 * 覆盖：合法模板目录退出码 0 / 有结构错误退出码 1 / --json 输出结构 /
 * --quiet 只输出问题 / 用法错误退出码 2。
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class ValidateCliTest extends TestKit
{
    private $script;

    public function __construct()
    {
        $this->script = dirname(__DIR__) . '/scripts/validate.php';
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
        $this->assertTrue($code === 0, '合法目录退出码 0');
        $this->assertTrue(strpos($out, '2 个模板') !== false && strpos($out, '0 个有结构错误') !== false, '汇总正确（2 个模板 0 错误）');

        // 2. 有结构错误 → 退出码 1 + 错误码输出
        $badDir = $this->makeTplDir('bad', array(
            'broken.htm' => "line1\n<!--{if \$x}-->no close",
            'ok.htm' => '<p>fine</p>',
        ));
        list($code, $out) = $this->execCli(escapeshellarg($badDir));
        $this->assertTrue($code === 1, '有结构错误退出码 1');
        $this->assertTrue(strpos($out, '✗ broken.htm') !== false, '列出出错文件');
        $this->assertTrue(strpos($out, 'ZPTE101') !== false, '输出错误码 ZPTE101');

        $this->assertTrue(strpos($out, '第 2 行') !== false, '输出模板行号');
        $this->assertTrue(strpos($out, '建议：') !== false, '输出修复建议');

        // 3. --json → 合法 JSON 且含诊断字段
        list($code, $out) = $this->execCli(escapeshellarg($badDir) . ' --json');
        $decoded = json_decode($out, true);
        $this->assertTrue($code === 1 && is_array($decoded), '--json 输出可解析数组');
        $this->assertTrue(isset($decoded[0]['file']) && isset($decoded[0]['diagnostics'][0]['code']), '--json 含 file/diagnostics/code 字段');
        $this->assertTrue($decoded[0]['diagnostics'][0]['code'] === 'ZPTE101', '--json 错误码正确');
        $this->assertTrue($decoded[0]['diagnostics'][0]['legacy_code'] === 'ZTE101', '--json legacy_code 正确');

        // 4. --quiet → 只输出问题文件
        list($code, $out) = $this->execCli(escapeshellarg($badDir) . ' --quiet');
        $this->assertTrue($code === 1 && strpos($out, '✓ ok.htm') === false, '--quiet 不输出通过文件');
        $this->assertTrue(strpos($out, '✗ broken.htm') !== false, '--quiet 仍输出问题文件');

        // 5. 用法错误 → 退出码 2
        list($code, $out) = $this->execCli('');
        $this->assertTrue($code === 2, '无参数退出码 2');
        list($code, $out) = $this->execCli(escapeshellarg('/no/such/dir'));
        $this->assertTrue($code === 2, '不存在的目录退出码 2');

        // 6. 递归子目录
        $nestedDir = $this->makeTplDir('nested', array('sub/deep.htm' => '<!--{/if}-->'));
        list($code, $out) = $this->execCli(escapeshellarg($nestedDir));
        $this->assertTrue($code === 1 && strpos($out, 'sub/deep.htm') !== false, '递归扫描子目录');

        // 7. --audit 转义审计：三分类 + 排除区 + 行号 + 退出码不受审计影响
        $auditDir = $this->makeTplDir('audit', array(
            'a.htm' => '<h1>{$t|escape}</h1>{$risky}' . "\n"
                . '<!--{autoescape html}-->{$h}<!--{/autoescape}-->' . "\n"
                . '<!--{literal}-->{$skip}<!--{/literal}-->' . "\n"
                . '<!--{* {$note} *}-->' . "\n"
                . "```\n{\$fence}\n```\n"
                . '<i>{$x|raw}</i>',
        ));
        list($code, $out) = $this->execCli(escapeshellarg($auditDir) . ' --audit');
        $this->assertTrue($code === 0, '--audit 退出码不受审计点影响（信息性报告）');
        $this->assertTrue(strpos($out, '[escaped] {{$t|escape}}') !== false, '审计 escaped 分类（显式 |escape）');
        $this->assertTrue(strpos($out, '[escaped] {{$h}}') !== false, '审计 escaped 分类（autoescape 块内）');
        $this->assertTrue(strpos($out, '[raw] {{$x|raw}}') !== false, '审计 raw 分类（显式豁免）');
        $this->assertTrue(strpos($out, '[unannotated] {{$risky}}') !== false, '审计 unannotated 分类（无转义声明）');
        $this->assertTrue(strpos($out, '{$skip}') === false, 'literal 块内不扫描');
        $this->assertTrue(strpos($out, '{$note}') === false, '模板注释内不扫描');
        $this->assertTrue(strpos($out, '{$fence}') === false, '代码栅栏内不扫描');
        $this->assertTrue(strpos($out, '第 1 行 [escaped] {{$t|escape}}') !== false && strpos($out, '第 2 行 [escaped] {{$h}}') !== false, '审计行号正确');
        $this->assertTrue(strpos($out, 'escaped 2 / raw 1 / unannotated 1') !== false, '审计统计汇总');

        // 8. --audit --json：files[].audit + audit_totals 结构
        list($code, $out) = $this->execCli(escapeshellarg($auditDir) . ' --audit --json');
        $decoded = json_decode($out, true);
        $this->assertTrue($code === 0 && is_array($decoded) && isset($decoded['files']) && isset($decoded['audit_totals']), '--audit --json 输出 files+audit_totals 结构');
        $this->assertTrue(
            isset($decoded['audit_totals']['escaped'], $decoded['audit_totals']['raw'], $decoded['audit_totals']['unannotated'])
            && $decoded['audit_totals']['escaped'] === 2 && $decoded['audit_totals']['raw'] === 1,
            '--audit --json 统计正确'
        );
        $this->assertTrue(isset($decoded['files'][0]['audit']) && count($decoded['files'][0]['audit']) === 4, '--audit --json 逐点审计数组');

        // 清理
        foreach (array($okDir, $badDir, $nestedDir, $auditDir) as $d) {
            $this->rmdir($d);
        }

        return $this->summary('validate CLI 测试');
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
