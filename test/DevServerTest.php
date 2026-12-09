<?php
/**
 * dev-server 开发服务器测试（scripts/dev-server.php 库函数面）
 *
 * 锁定契约：
 * 1. 模板树指纹：内容/mtime 变化 → 指纹变化；目录缺失 → 空串；
 * 2. 环境配置解析：缺目录/坏 JSON → null；合法配置通过（entry 穿越序列拒绝）；
 * 3. 渲染 + 热刷新探针注入：合法模板渲染出内容且 </body> 前带 data-zpte-hot 探针；
 * 4. 模板名白名单：目录穿越（..）拒绝；tplDir 外的模板 404；
 * 5. 引擎 halt（结构错误模板）→ 消息可见（子进程，halt 直通输出）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

define('ZPTE_DEVSERVER_LIB', true); // 库形态：只定义函数，不执行 CLI/router 入口
require_once __DIR__ . '/../scripts/dev-server.php';

class DevServerTest extends TestKit
{
    private $tplDir;

    public function __construct()
    {
        $root = self::makeRoot('zpte_dsv_');
        $this->tplDir = $root . 'tpl/';
        @mkdir($this->tplDir, 0777, true);
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    private function conf()
    {
        return array('tplDir' => $this->tplDir, 'docRoot' => $this->tplDir, 'entry' => 'index.htm');
    }

    /** 契约 1a：模板内容变化 → 指纹变化 */
    public function testTplHashChangesOnContent()
    {
        file_put_contents($this->tplDir . 'a.htm', 'one');
        $h1 = zpte_devserver_tpl_hash($this->tplDir);
        $this->assertTrue($h1 !== '' && strlen($h1) === 32, '指纹为 32 位 md5');
        file_put_contents($this->tplDir . 'a.htm', 'two-changed');
        $h2 = zpte_devserver_tpl_hash($this->tplDir);
        $this->assertTrue($h1 !== $h2, '内容变化 → 指纹变化');
        file_put_contents($this->tplDir . 'b.htm', 'new');
        $h3 = zpte_devserver_tpl_hash($this->tplDir);
        $this->assertTrue($h2 !== $h3, '新增模板 → 指纹变化');
    }

    /** 契约 1b：目录缺失 → 空指纹；非模板扩展名不参与 */
    public function testTplHashEdgeCases()
    {
        $this->assertEquals('', zpte_devserver_tpl_hash($this->tplDir . 'no-such-dir/'), '目录缺失 → 空串');
        file_put_contents($this->tplDir . 'ignore.txt', 'x');
        file_put_contents($this->tplDir . 'seen.htm', 'y');
        $h1 = zpte_devserver_tpl_hash($this->tplDir);
        touch($this->tplDir . 'ignore.txt', time() + 10); // 非模板文件变更不影响
        $this->assertEquals($h1, zpte_devserver_tpl_hash($this->tplDir), '非模板扩展名不参与指纹');
    }

    /** 契约 2：环境配置解析（坏配置 null / 好配置通过 / 穿越 entry 拒绝） */
    public function testConfFromEnv()
    {
        putenv('ZPTE_DEVSERVER_CONF=not-json');
        $this->assertTrue(zpte_devserver_conf_from_env() === null, '非 JSON → null');
        putenv('ZPTE_DEVSERVER_CONF={"tplDir":"/no/such/dir"}');
        $this->assertTrue(zpte_devserver_conf_from_env() === null, '目录不存在 → null');
        putenv('ZPTE_DEVSERVER_CONF=' . json_encode(array(
            'tplDir' => $this->tplDir, 'docRoot' => $this->tplDir, 'entry' => '../escape.htm',
        )));
        $this->assertTrue(zpte_devserver_conf_from_env() === null, 'entry 含穿越序列 → null');
        putenv('ZPTE_DEVSERVER_CONF=' . json_encode(array(
            'tplDir' => $this->tplDir, 'docRoot' => $this->tplDir, 'entry' => 'index.htm',
        )));
        $conf = zpte_devserver_conf_from_env();
        $this->assertTrue(is_array($conf) && $conf['entry'] === 'index.htm', '合法配置通过');
        putenv('ZPTE_DEVSERVER_CONF'); // 清理环境
    }

    /** 契约 3：合法模板渲染 + 热刷新探针注入 </body> 前 */
    public function testRenderInjectsHotProbe()
    {
        file_put_contents($this->tplDir . 'index.htm', '<html><body><h1>Hi</h1></body></html>');
        $out = zpte_devserver_render($this->conf(), 'index.htm');
        $this->assertEquals(200, $out['status'], '合法模板渲染 200');
        $this->assertTrue(strpos($out['body'], '<h1>Hi</h1>') !== false, '模板正文输出');
        $this->assertTrue(strpos($out['body'], 'data-zpte-hot') !== false, '热刷新探针注入');
        $this->assertTrue(strpos($out['body'], '</script></body>') !== false, '探针位于 </body> 之前');
    }

    /** 契约 4：模板名白名单（穿越拒绝 / tplDir 外 404） */
    public function testTemplateNameWhitelist()
    {
        file_put_contents($this->tplDir . 'ok.htm', 'OK');
        $out = zpte_devserver_render($this->conf(), '../outside.htm');
        $this->assertEquals(403, $out['status'], '目录穿越 → 403');
        $out2 = zpte_devserver_render($this->conf(), 'missing.htm');
        $this->assertEquals(404, $out2['status'], 'tplDir 内不存在 → 404');
        $out3 = zpte_devserver_render($this->conf(), 'ok.htm');
        $this->assertEquals(200, $out3['status'], 'tplDir 内合法名 → 200');
    }

    /** 契约 5：结构错误模板 → halt 消息可见（子进程：halt 直通输出 + 非零退出） */
    public function testBrokenTemplateHaltsWithMessage()
    {
        file_put_contents($this->tplDir . 'broken.htm', '<!--{if $x}-->未闭合');
        $out = self::runPhp(
            "define('ZPTE_DEVSERVER_LIB', true);\n"
            . "require_once " . var_export(self::baseDir() . '/scripts/dev-server.php', true) . ";\n"
            . "\$conf = array('tplDir' => " . var_export($this->tplDir, true)
            . ", 'docRoot' => " . var_export($this->tplDir, true) . ", 'entry' => 'index.htm');\n"
            . "\$out = zpte_devserver_render(\$conf, 'broken.htm');\n"
            . "echo 'STATUS=', \$out['status'];"
        );
        // 引擎 halt 在渲染中途直接 exit（消息直通输出，STATUS 不再回显）——锁定消息可见性
        $this->assertTrue(strpos($out, '未闭合') !== false || strpos($out, '错误') !== false,
            '结构错误信息可见（halt 直通或错误页）');
        $this->assertTrue(strpos($out, 'STATUS=') === false,
            'halt 中止渲染流程（不产生正常状态回显）');
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template dev-server 开发服务器测试\n";
        echo "========================================\n\n";

        $this->testTplHashChangesOnContent();
        $this->testTplHashEdgeCases();
        $this->testConfFromEnv();
        $this->testRenderInjectsHotProbe();
        $this->testTemplateNameWhitelist();
        $this->testBrokenTemplateHaltsWithMessage();

        $ok = $this->summary('dev-server');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new DevServerTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
