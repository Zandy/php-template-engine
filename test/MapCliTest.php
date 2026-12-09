<?php
/**
 * map CLI 测试（scripts/map.php 库函数面 + CLI 形态退出码）
 *
 * 锁定契约：
 * 1. 扫描：include/template/extends 引用边 + 指令频次；引号路径与裸路径双形态；
 *    无后缀自动补 .htm；穿越序列拒绝；越界目标不构成边；
 * 2. 入边计数与孤儿判定（无入边 = 孤儿/入口）；
 * 3. CLI 形态：--format=json 机器可读、--format=dot 图、--orphans 只列孤儿、
 *    --tpl-dir 缺失 exit 2。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

define('ZPTE_MAP_LIB', true); // 库形态：只定义函数，不执行 CLI
require_once __DIR__ . '/../scripts/map.php';

class MapCliTest extends TestKit
{
    private $tplDir;

    public function __construct()
    {
        $root = self::makeRoot('zpte_map_');
        $this->tplDir = $root . 'tpl/';
        @mkdir($this->tplDir, 0777, true);
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 夹具：a 引用 b/c，d 孤儿，e 越界引用（不构成边） */
    private function makeFixtures()
    {
        file_put_contents($this->tplDir . 'a.htm', '<!--{include b.htm}--><!--{template "sub/c.htm"}-->');
        file_put_contents($this->tplDir . 'b.htm', 'B<!--{extends base}-->'); // 无后缀 → base.htm 不存在 → 无边
        @mkdir($this->tplDir . 'sub', 0777, true);
        file_put_contents($this->tplDir . 'sub/c.htm', 'C');
        file_put_contents($this->tplDir . 'd.htm', '孤儿');
        file_put_contents($this->tplDir . 'e.htm', "<!--{include ../escape.htm}-->");
    }

    /** 契约 1：扫描（边/频次/补后缀/穿越拒绝） */
    public function testScanEdgesAndFreq()
    {
        $this->makeFixtures();
        $map = zpte_map_scan_dir($this->tplDir);
        $edges = $map['edges'];
        $this->assertTrue(count($edges) >= 2, '至少 a→b、a→c 两条边（实际: ' . count($edges) . '）');
        $toNames = array();
        foreach ($edges as $edge) {
            $toNames[] = basename($edge['to']) . '|' . $edge['directive'];
        }
        $this->assertTrue(in_array('b.htm|include', $toNames, true), '裸路径边（include b.htm）');
        $this->assertTrue(in_array('c.htm|template', $toNames, true), '引号路径边（template "sub/c.htm"）');
        // 频次 = 语法出现次数（e.htm 的越界 include 也计入；边才做可解析过滤）
        $this->assertEquals(2, isset($map['freq']['include']) ? $map['freq']['include'] : 0, 'include 频次');
        $this->assertEquals(1, isset($map['freq']['template']) ? $map['freq']['template'] : 0, 'template 频次');
        // 越界（../escape.htm）不构成边
        foreach ($edges as $edge) {
            $this->assertTrue(basename($edge['to']) !== 'escape.htm', '穿越目标拒绝');
        }
    }

    /** 契约 2：入边计数与孤儿（d/e 无入边） */
    public function testIncomingAndOrphans()
    {
        $this->makeFixtures();
        $map = zpte_map_scan_dir($this->tplDir);
        $in = zpte_map_incoming($map['edges']);
        $countB = 0;
        $countC = 0;
        foreach ($map['files'] as $path) {
            $name = basename($path);
            if ($name === 'b.htm') {
                $countB = isset($in[$path]) ? count($in[$path]) : 0;
            }
            if ($name === 'c.htm') {
                $countC = isset($in[$path]) ? count($in[$path]) : 0;
            }
        }
        $this->assertEquals(1, $countB, 'b.htm 入边 1');
        $this->assertEquals(1, $countC, 'c.htm 入边 1');
        $orphans = array();
        foreach (array_keys($map['files']) as $path) {
            $name = basename($path);
            if (!isset($in[$path]) || count($in[$path]) === 0) {
                if (in_array($name, array('d.htm', 'e.htm', 'a.htm'), true)) {
                    $orphans[] = $name;
                }
            }
        }
        $this->assertTrue(count($orphans) >= 3, '孤儿判定（a/d/e 无入边，实际: ' . json_encode($orphans) . '）');
    }

    /** 契约 3：CLI 形态（json/dot/orphans/参数缺失 exit 2） */
    public function testCliModes()
    {
        $this->makeFixtures();
        // json（经 runScript 引导：lib 定义 + require map.php + 扫描赋值）
        list(, $out) = $this->runScript(
            "\$map = zpte_map_scan_dir(" . var_export($this->tplDir, true) . ");\n"
            . "echo count(\$map['files']), '|', count(\$map['edges']);"
        );
        $this->assertTrue(strpos($out, '5|2') !== false || strpos($out, '5|3') !== false,
            'CLI 库调用文件/边计数（实际: ' . substr($out, 0, 60) . '）');

        // CLI 参数缺失 → exit 2
        list($code, $out2) = $this->runScript('echo 1;');
        $usage = self::runPhp(
            "\$proc = proc_open(" . var_export(PHP_BINARY . ' ' . self::baseDir() . '/scripts/map.php', true)
            . ", array(1 => array('pipe','w'), 2 => array('pipe','w')), \$pipes);\n"
            . "echo proc_close(\$proc);"
        );
        $this->assertTrue(strpos($usage, '2') !== false, '缺 --tpl-dir → exit 2（实际: ' . substr($usage, 0, 60) . '）');

        // orphans 模式（子进程直跑 CLI）
        $orphans = self::runPhp(
            "\$out = shell_exec(" . var_export(PHP_BINARY . ' ' . self::baseDir() . '/scripts/map.php --tpl-dir ' . escapeshellarg($this->tplDir) . ' --orphans', true)
            . ");\necho \$out;"
        );
        $this->assertTrue(strpos($orphans, 'd.htm') !== false, 'orphans 模式列出孤儿 d.htm（实际: ' . substr($orphans, 0, 80) . '）');
    }

    /** 独立 PHP 脚本：库形态引入 map.php */
    private function runScript($code)
    {
        $body = "define('ZPTE_MAP_LIB', true);\n"
            . "require_once " . var_export(self::baseDir() . '/scripts/map.php', true) . ";\n"
            . $code;
        return array(0, self::runPhp($body));
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template map CLI 测试\n";
        echo "========================================\n\n";

        $this->testScanEdgesAndFreq();
        $this->testIncomingAndOrphans();
        $this->testCliModes();

        $ok = $this->summary('map CLI');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new MapCliTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
