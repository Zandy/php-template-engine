<?php
/**
 * 点语法形态编译期诊断测试（2026-12-08）
 *
 * PHP 词法事实（php -r 实证）：
 *   $item.5   → Parse error（.5 被词法器解析为浮点字面量 0.5）
 *   $item.name → 连接裸常量（PHP 8 Fatal / 7.x 静默垃圾输出）
 *   $item . 5 → 合法连接（带空格）
 *   $a.$b     → 合法连接（变量）
 *
 * 引擎行为：上述前两种（$变量.裸键名链）编译期 halt + 迁移写法指引
 * （拼接 $item . 5 / 静态文本 {$item}5 / 数组键 $item['k'] / 对象
 * 属性 $obj->p）；后两种保持 PHP 原生连接语义零破坏。validate 双
 * 路径同步（同一 detectDotSyntax 判定）。
 *
 * 编写守则：halt 会 exit(255)，拦截用例一律子进程隔离（runPhp）。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class DotSyntaxDiagTest extends TestKit
{
    public function run()
    {
        $this->testCompileBlocked();
        $this->testCompileAllowed();
        $this->testValidateSync();
        $this->summary('点语法形态编译期诊断（词法陷阱两类 + 合法连接零破坏）');
    }

    /** 编译期拦截：点后字母键（裸常量连接）与点后数字（浮点字面量陷阱）——进程内 detectDotSyntax 断言 */
    public function testCompileBlocked()
    {
        foreach (array(
            array('输出 {$item.name}', '{$item.name}'),
            array('输出 {$item.5}', '{$item.5}'),
            array('多级 {$a.b.c}', '{$a.b.c}'),
            array('if 条件 {$a.b}', '<!--{if $a.b}-->X<!--{/if}-->'),
            array('set 赋值 {$a.b}', '<!--{set $s = $a.b}-->'),
            array('ICU 表达式 {$cfg.a}', '{$cfg.a, plural, offset:0 other {Y}}'),
        ) as $case) {
            $root = self::makeRoot('zpte_dot_');
            @mkdir($root . 'tpl', 0777, true);
            @mkdir($root . 'cache', 0777, true);
            $body = TestKit::bootstrapCode($root)
                . '$GLOBALS["siteConf"]["tplDir"] = ' . var_export($root . 'tpl/', true) . ';'
                . 'file_put_contents($GLOBALS["siteConf"]["tplDir"] . "c.htm", ' . var_export($case[1], true) . ');'
                . 'try { ob_start(); Zandy_Template::outString("c.htm", $GLOBALS["siteConf"]["tplDir"], $GLOBALS["siteConf"]["tplCacheBaseDir"], false, array("_n" => 1)); ob_end_clean(); echo "NO-HALT"; }'
                . ' catch (Throwable $e) { echo "THROWN:" . $e->getMessage(); }';
            $stderr = null;
            $out = self::runPhp($body, $stderr);
            $all = $out . (string)$stderr;
            $this->assertTrue(strpos($all, 'NO-HALT') === false && strpos($all, '检测到点语法') !== false,
                $case[0] . ' 应编译期拦截（' . $case[2] . '）', '实际: ' . substr($all, 0, 120));
        }
    }

    /** 编译期放行：合法 PHP 连接语义零破坏 */
    public function testCompileAllowed()
    {
        foreach (array(
            array('带空格连接 {$a . $b}', '{$a . $b}', 'AB'),
            array('变量连接 {$a.$b}', '{$a.$b}', 'AB'),
            array('浮点 {$x + 1.5}', '{$x + 1.5}', '2.5'),
            array('箭头链 {$obj->name}', '{$obj->name}', '对象值'),
            array('下标 {$item["name"]}', '{$item["name"]}', '数组值'),
        ) as $idx => $case) {
            $root = self::makeRoot('zpte_dot_');
            @mkdir($root . 'tpl', 0777, true);
            @mkdir($root . 'cache', 0777, true);
            $body = TestKit::bootstrapCode($root)
                . '$GLOBALS["siteConf"]["tplDir"] = ' . var_export($root . 'tpl/', true) . ';'
                . '$GLOBALS["siteConf"]["tplBaseDir"] = ' . var_export($root, true) . ';'
                . '$GLOBALS["siteConf"]["tplCacheBaseDir"] = ' . var_export($root . 'cache/', true) . ';'
                . '$GLOBALS["a"] = "A"; $GLOBALS["b"] = "B"; $GLOBALS["x"] = 1;'
                . '$GLOBALS["obj"] = new class { public $name = "对象值"; };'
                . '$GLOBALS["item"] = array("name" => "数组值");'
                . 'file_put_contents($GLOBALS["siteConf"]["tplDir"] . "b' . $idx . '.htm", ' . var_export($case[1], true) . ');'
                . 'echo Zandy_Template::outString("b' . $idx . '.htm", $GLOBALS["siteConf"]["tplDir"], $GLOBALS["siteConf"]["tplCacheBaseDir"]);';
            $stderr = null;
            $out = self::runPhp($body, $stderr);
            $this->assertEquals($case[2], trim($out), $case[0] . ' 合法形态零破坏（输出 ' . $case[2] . '）');
        }
    }

    /** validate 双路径同步：点语法出诊断（字母键/数字键）、合法形态零误报 */
    public function testValidateSync()
    {
        // validate 消息为 validate 语境文案（判定与编译期同一 detectDotSyntax）
        $d1 = Zandy_Template::validateDetailed('{$item.name}');
        $this->assertTrue(count($d1) > 0 && strpos($d1[0]['message'], '检测到点语法') !== false,
            'validate 对字母键出诊断（检测到点语法）');
        $d2 = Zandy_Template::validateDetailed('{$item.5}');
        $this->assertTrue(count($d2) > 0 && strpos($d2[0]['message'], '检测到点语法') !== false,
            'validate 对数字键出诊断（检测到点语法）');
        $d3 = Zandy_Template::validateDetailed('{$a.$b}');
        $this->assertTrue(count($d3) === 0, '变量连接 $a.$b 零误报（保持 PHP 连接语义）');
        $d4 = Zandy_Template::validateDetailed('{$x + 1.5}');
        $this->assertTrue(count($d4) === 0, '浮点字面量零误报');

        // 指令参数全段 validate 同步（L5：validate 覆盖对齐编译期，双路径不漂移）
        $directiveCases = array(
            array('if', '<!--{if $a.b}-->X<!--{/if}-->'),
            array('for', '<!--{for $i = $a.b; $i < 3; $i++}-->X<!--{/for}-->'),
            array('foreach', '<!--{foreach $a.b as $k => $v}-->X<!--{/foreach}-->'),
            array('switch', '<!--{switch $a.5}--><!--{case 1}-->X<!--{/switch}-->'),
            array('case', '<!--{switch $k}--><!--{case $a.name}-->X<!--{/switch}-->'),
            array('set', '<!--{set $s = $a.b}-->'),
        );
        foreach ($directiveCases as $case) {
            $d = Zandy_Template::validateDetailed($case[1]);
            $hasDot = false;
            foreach ($d as $item) {
                if (strpos($item['message'], '检测到点语法') !== false) {
                    $hasDot = true;
                    break;
                }
            }
            $this->assertTrue($hasDot, $case[0] . ' 指令参数点语法 validate 同步诊断');
        }
        // 合法连接零误报（指令参数）
        $ok1 = Zandy_Template::validateDetailed('<!--{if $a . $b}-->X<!--{/if}-->');
        $this->assertTrue(count($ok1) === 0, 'if 合法连接零误报');
        $ok2 = Zandy_Template::validateDetailed('<!--{set $s = $a . 5}-->');
        $this->assertTrue(count($ok2) === 0, 'set 合法连接零误报');
    }
}

$test = new DotSyntaxDiagTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
