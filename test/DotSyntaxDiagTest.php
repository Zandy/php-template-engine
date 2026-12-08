<?php
/**
 * 点语法迁移引导诊断测试（2026-12-08）
 *
 * `{$item.name}` / `{$item.5}`（$变量.裸键名）在 PHP 词法上是「连接
 * 裸常量」——PHP 8 产物 Fatal、PHP 7.x/5.6 静默垃圾输出（Warning +
 * assumed 'name'）。ZPTE 不支持点访问：编译期与 validate 双路径统一
 * 诊断，消息带迁移写法指引（数组键 $x['k'] / 对象属性 $obj->prop）。
 *
 * 覆盖矩阵：
 *   拦（子进程隔离——halt 是 exit(255)）：输出/多级/if 条件/set 赋值/
 *   ICU 表达式
 *   放（合法形态零误伤）：下标/箭头/浮点/带空格连接/变量连接 $a.$b
 *   validate 同步：validateDetailed 对点语法出诊断、对合法形态零误报
 *
 * 编写守则：halt 会 exit(255)，失败路径一律子进程隔离。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class DotSyntaxDiagTest extends TestKit
{
    /** 隔离临时根（tpl/ + cache/ 预建——bootstrapCode 的 siteConf 用） */
    private $root = '';

    public function run()
    {
        $this->root = self::makeRoot('zte_dot_');
        @mkdir($this->root . 'tpl', 0777, true);
        @mkdir($this->root . 'cache', 0777, true);
        $this->testCompileBlocked();
        $this->testCompileAllowed();
        $this->testValidateSync();
        $this->summary('点语法迁移引导诊断（编译期/validate 双路径）');
    }

    /** 编译期拦截：点语法形态（子进程隔离——halt 是 exit） */
    public function testCompileBlocked()
    {
        $cases = array(
            array('输出 {$item.name}', '{$item.name}'),
            array('输出 {$item.5}', '{$item.5}'),
            array('多级 {$a.b.c}', '{$a.b.c}'),
            array('if 条件 {$a.b}', '<!--{if $a.b}-->X<!--{/if}-->'),
            array('set 赋值 {$a.b}', '<!--{set $s = $a.b}-->'),
            array('ICU 表达式 {$cfg.a}', '{$cfg.a, plural, offset:0 other {Y}}'),
        );
        foreach ($cases as $case) {
            $body = TestKit::bootstrapCode($this->root)
                . '$GLOBALS["siteConf"]["tplDir"] = ' . var_export($this->root . 'tpl/', true) . ';'
                . '$GLOBALS["siteConf"]["tplBaseDir"] = ' . var_export($this->root, true) . ';'
                . '$GLOBALS["siteConf"]["tplCacheBaseDir"] = ' . var_export($this->root . 'cache/', true) . ';'
                . 'file_put_contents($GLOBALS["siteConf"]["tplDir"] . "c.htm", ' . var_export($case[1], true) . ');'
                . 'try { ob_start(); Zandy_Template::outString("c.htm", $GLOBALS["siteConf"]["tplDir"], $GLOBALS["siteConf"]["tplCacheBaseDir"], false, array("_n" => 1)); ob_end_clean(); echo "NO-HALT"; }'
                . ' catch (Throwable $e) { echo "THROWN"; }';
            $stderr = null;
            $out = self::runPhp($body, $stderr);
            // halt 消息走 stderr（exit 255 前输出）——stdout/stderr 合并断言
            $all = $out . (string)$stderr;
            $this->assertTrue(strpos($all, 'NO-HALT') === false && strpos($all, '检测到点语法') !== false,
                $case[0] . ' 应编译期拦截（诊断消息含迁移指引）', '实际: ' . substr($all, 0, 120));
        }
    }

    /** 编译期放行：合法形态零误伤 */
    public function testCompileAllowed()
    {
        $cases = array(
            array('下标 {$item["name"]}', '{$item["name"]}', '数组值'),
            array('箭头 {$obj->name}', '{$obj->name}', '对象值'),
            array('浮点 {$x + 1.5}', '{$x + 1.5}', '2.5'),
            array('带空格连接 {$a . $b}', '{$a . $b}', 'AB'),
            array('变量连接 {$a.$b}', '{$a.$b}', 'AB'),
        );
        foreach ($cases as $idx => $case) {
            $body = TestKit::bootstrapCode($this->root)
                . '$GLOBALS["item"] = array("name" => "数组值", 5 => "数5");'
                . '$GLOBALS["obj"] = new ArrayObject(array("name" => "对象值"));'
                . '$GLOBALS["x"] = 1; $GLOBALS["a"] = "A"; $GLOBALS["b"] = "B";'
                . 'file_put_contents($GLOBALS["siteConf"]["tplDir"] . "a' . $idx . '.htm", ' . var_export($case[1], true) . ');'
                . 'try { echo Zandy_Template::outString("a' . $idx . '.htm", $GLOBALS["siteConf"]["tplDir"], $GLOBALS["siteConf"]["tplCacheBaseDir"], false, get_object_vars($this) === array() ? array() : array()); }'
                . ' catch (Throwable $e) { echo "ERR:" . $e->getMessage(); }';
            // outString 需要 vars——改为直接取 GLOBALS 的 open 模式（不传 vars）
            $body = TestKit::bootstrapCode($this->root)
                . '$GLOBALS["siteConf"]["tplDir"] = ' . var_export($this->root . 'tpl/', true) . ';'
                . '$GLOBALS["siteConf"]["tplBaseDir"] = ' . var_export($this->root, true) . ';'
                . '$GLOBALS["siteConf"]["tplCacheBaseDir"] = ' . var_export($this->root . 'cache/', true) . ';'
                . '$GLOBALS["item"] = array("name" => "数组值", 5 => "数5");'
                . '$GLOBALS["x"] = 1; $GLOBALS["a"] = "A"; $GLOBALS["b"] = "B";'
                . '$GLOBALS["obj"] = new class { public $name = "对象值"; };'
                . '@mkdir($GLOBALS["siteConf"]["tplDir"], 0777, true);'
                . 'file_put_contents($GLOBALS["siteConf"]["tplDir"] . "a' . $idx . '.htm", ' . var_export($case[1], true) . ');'
                . 'echo Zandy_Template::outString("a' . $idx . '.htm", $GLOBALS["siteConf"]["tplDir"], $GLOBALS["siteConf"]["tplCacheBaseDir"]);';
            $stderr = null;
            $out = self::runPhp($body, $stderr);
            $this->assertEquals($case[2], trim($out), $case[0] . ' 合法形态零误伤（输出 ' . $case[2] . '）');
        }
    }

    /** validate 双路径同步：点语法出诊断、合法形态零误报 */
    public function testValidateSync()
    {
        $d1 = Zandy_Template::validateDetailed('{$item.name}');
        $this->assertTrue(count($d1) > 0 && strpos($d1[0]['message'], '检测到点语法') !== false,
            'validate 对点语法出诊断（对齐编译期）');
        $this->assertTrue(strpos($d1[0]['message'], "\$item['name']") !== false,
            '诊断消息含迁移写法指引');

        $d2 = Zandy_Template::validateDetailed('{$item["name"]}');
        $this->assertTrue(count($d2) === 0, '下标形态 validate 零误报');

        $d3 = Zandy_Template::validateDetailed('{$a.$b}');
        $this->assertTrue(count($d3) === 0, '变量连接 $a.$b 零误报（保持 PHP 连接语义）');
    }
}

$test = new DotSyntaxDiagTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
