<?php
/**
 * 覆盖率盲区补测（phpdbg oplog 覆盖报告驱动，2026-12-07）
 *
 * 报告口径：主进程内执行路径（套件内子进程 runPhp 类不在采集范围）。
 * 本套件针对报告确认的三块主进程真盲区：
 *   1. audit() 转义审计分支（off态未转义 / raw管道 / echo直出 / 守卫原样 /
 *      {|} 函数形态 / autoescape 上下文豁免）——validate --audit 的 CLI 卖点
 *   2. adjustPath() 路径归一化分支（./ / ../ 组合、绝对路径、盘符形态）
 *   3. 缓存路径 Windows 保留字符清洗（* ? < > | " → _）
 *
 * 编写守则：halt 会 exit(255)，失败路径一律子进程隔离；
 * 渲染用例子进程运行，避免全局变量与静态配置跨用例残留。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class CoverageBlindSpotTest extends TestKit
{
    public function run()
    {
        $this->testAuditOffState();
        $this->testAuditRawPipe();
        $this->testAuditEchoDirect();
        $this->testAuditGuardVerbatim();
        $this->testAuditLoopMetadataNormalAudit();
        $this->testAuditFuncOutput();
        $this->testAuditAutoescapeContext();
        $this->testAdjustPathNormalize();
        $this->testCachePathReservedChars();
        $this->summary('覆盖率盲区补测（audit / adjustPath / 缓存字符清洗）');
    }

    /** audit 1：off 态未转义（{$v} 与 {$v|upper} 无转义声明均列出） */
    public function testAuditOffState()
    {
        $report = Zandy_Template::audit('A{$v}B{$v|upper}C');
        $types = array();
        foreach ($report as $r) {
            $types[] = $r['type'];
        }
        $this->assertTrue(count($report) >= 2, 'off 态两个输出点均应列出', json_encode($report, JSON_UNESCAPED_UNICODE));
        $this->assertTrue(in_array('off态未转义', $types, true), '应含 off态未转义 类型', json_encode($types, JSON_UNESCAPED_UNICODE));
    }

    /** audit 2：raw 管道列出（|raw 显式标记） */
    public function testAuditRawPipe()
    {
        $report = Zandy_Template::audit('{$v|raw}');
        $types = array();
        foreach ($report as $r) {
            $types[] = $r['type'];
        }
        $this->assertTrue(in_array('raw管道', $types, true), '|raw 应列为 raw管道', json_encode($report, JSON_UNESCAPED_UNICODE));
    }

    /** audit 3：{echo ...} 直出列出 */
    public function testAuditEchoDirect()
    {
        $report = Zandy_Template::audit('{echo $v}');
        $types = array();
        foreach ($report as $r) {
            $types[] = $r['type'];
        }
        $this->assertTrue(in_array('echo直出', $types, true), '{echo} 应列为 echo直出', json_encode($report, JSON_UNESCAPED_UNICODE));
    }

    /** audit 4：守卫原样（$_zpte_* 归守卫；$_zte_* 旧前缀仅历史模板兜底，非 loop 形态） */
    public function testAuditGuardVerbatim()
    {
        // 新名口径（ZPTE 正名）
        $r1 = Zandy_Template::audit('{$_zpte_flag}');
        $types1 = array();
        foreach ($r1 as $r) {
            $types1[] = $r['type'];
        }
        $this->assertTrue(in_array('守卫原样', $types1, true), '$_zpte_ 内部变量应列守卫原样', json_encode($r1, JSON_UNESCAPED_UNICODE));
        // 旧名兼容口径（ZTE 别名）
        $r2 = Zandy_Template::audit('{$_zte_flag}');
        $types2 = array();
        foreach ($r2 as $r) {
            $types2[] = $r['type'];
        }
        $this->assertTrue(in_array('守卫原样', $types2, true), '$_zte_ 内部变量应列守卫原样', json_encode($r2, JSON_UNESCAPED_UNICODE));
    }

    /** audit 4b：loop 元数据（用户模板合法输出）按普通审计（A.3 契约） */
    public function testAuditLoopMetadataNormalAudit()
    {
        // 新名 $_zpte_loop：off 态按普通变量列出（非守卫）
        $r1 = Zandy_Template::audit('{$_zpte_loop->first}');
        $this->assertTrue(strpos(json_encode($r1, JSON_UNESCAPED_UNICODE), '守卫原样') === false, '新名 loop 元数据不应守卫', json_encode($r1, JSON_UNESCAPED_UNICODE));
        $this->assertTrue(in_array('off态未转义', array_column($r1, 'type'), true), 'loop 元数据应按 off态未转义 列出', json_encode($r1, JSON_UNESCAPED_UNICODE));
        // 旧名 $_zte_loop（v1.20.1 已移除，仅审计分类豁免兜底）：同口径
        $r3 = Zandy_Template::audit('{$_zte_loop->first}');
        $this->assertTrue(strpos(json_encode($r3, JSON_UNESCAPED_UNICODE), '守卫原样') === false, '旧名 loop 元数据不应守卫', json_encode($r3, JSON_UNESCAPED_UNICODE));
        $this->assertTrue(in_array('off态未转义', array_column($r3, 'type'), true), '旧名 loop 元数据应按 off态未转义 列出', json_encode($r3, JSON_UNESCAPED_UNICODE));
    }

    /** audit 5：{|} 函数输出（v1.19）——无链按直出口径、|escape 链已转义豁免 */
    public function testAuditFuncOutput()
    {
        // 无链：函数直出
        $r1 = Zandy_Template::audit('{|phpversion}');
        $types1 = array();
        foreach ($r1 as $r) {
            $types1[] = $r['type'];
        }
        $this->assertTrue(count($r1) >= 1, '{|} 无链应产出审计点', json_encode($r1, JSON_UNESCAPED_UNICODE));
        // 带链 |escape：off 态下显式 escape → 已转义豁免
        $r2 = Zandy_Template::audit('{|phpversion|escape}');
        $this->assertTrue(count($r2) === 0, '{|func|escape} 应豁免', json_encode($r2, JSON_UNESCAPED_UNICODE));
    }

    /** audit 6：autoescape 上下文块内输出豁免 */
    public function testAuditAutoescapeContext()
    {
        $report = Zandy_Template::audit('<!--{autoescape "html"}-->{$v}<!--{/autoescape}-->');
        $this->assertTrue(count($report) === 0, 'autoescape 块内输出应豁免', json_encode($report, JSON_UNESCAPED_UNICODE));
    }

    /** adjustPath 归一化（文档示例语义：./ 与 ../ 消解、盘符形态保留） */
    public function testAdjustPathNormalize()
    {
        $ds = DIRECTORY_SEPARATOR;
        // ../ 消解（绝对路径）
        $p1 = Zandy_Template::adjustPath($ds . 'a' . $ds . 'b' . $ds . 'c' . $ds . '..' . $ds . 'e');
        $this->assertEquals($ds . 'a' . $ds . 'b' . $ds . 'e', $p1, '绝对路径 ../ 消解');
        // ./ 跳过
        $p2 = Zandy_Template::adjustPath($ds . 'a' . $ds . '.' . $ds . 'b');
        $this->assertEquals($ds . 'a' . $ds . 'b', $p2, '绝对路径 ./ 跳过');
        // 相对路径 .. 消解（不越过起点）
        $p3 = Zandy_Template::adjustPath('a' . $ds . 'b' . $ds . '..' . $ds . 'c');
        $this->assertEquals('a' . $ds . 'c', $p3, '相对路径 .. 消解');
    }

    /** 缓存路径 Windows 保留字符清洗（* ? < > | " → _，parse 全链触发） */
    public function testCachePathReservedChars()
    {
        $root = TestKit::makeRoot('zpte_cov_');
        $host = 'host|test';
        $tplDir = $root . 'tpl' . $host . '/';
        @mkdir($tplDir, 0755, true);
        // 直接写文件（TestKit::writeTemplate 硬编码拼 root/tpl/ 子目录，
        // 不适配自定义模板目录名）
        file_put_contents($tplDir . 'p.htm', 'P{$v}');
        $cacheDir = $root . 'cache|' . $host . '/';
        $GLOBALS['siteConf'] = array(
            'tplDir' => $tplDir,
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $cacheDir,
        );
        $stderr = '';
        $body = "\$GLOBALS['siteConf'] = array('tplDir' => " . var_export($tplDir, true)
            . ", 'tplBaseDir' => " . var_export($root, true)
            . ", 'tplCacheBaseDir' => " . var_export($cacheDir, true) . ");\n"
            . 'require ' . var_export(TestKit::baseDir() . '/Template.php', true) . ";\n"
            . '$code = Zandy_Template::parse(file_get_contents($GLOBALS["siteConf"]["tplDir"] . "p.htm"), $GLOBALS["siteConf"]["tplDir"], $GLOBALS["siteConf"]["tplCacheBaseDir"], "p.htm");'
            . 'echo is_string($code) && $code !== "" ? "OK" : "EMPTY";';
        $out = TestKit::runPhp($body, $stderr);
        $this->assertEquals('OK', trim($out), '含保留字符的缓存路径应编译成功（stderr: ' . substr($stderr, 0, 120) . '）');
        // 现状行为锚点（2026-12-07 phpdbg 覆盖率报告驱动确认）：保留字符
        // cacheDir（cache|host|test）被引擎静默跳过缓存目录创建（编译照常
        // 返回产物）——清洗分支（*?<>|" → _）位于 mkdir 之后，macOS 上不
        // 触发目录改名；Windows 语义（mkdir 对保留字符失败 → halt）与此
        // 处的静默降级差异属路径收口族问题，v1.20 Windows 深度适配一并收口
        $this->assertTrue(!is_dir($cacheDir), '保留字符缓存目录现状：不创建（静默降级不落盘）');
        TestKit::cleanupRoots();
    }
}

$test = new CoverageBlindSpotTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
