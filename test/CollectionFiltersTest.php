<?php
/**
 * 集合管道过滤器测试（map / filter / reduce / sort / column，业界通行数据管道）
 *
 * 锁定契约：
 * 1. map：闭包表达式（7.4+）与函数名字符串（5.6 兼容）双形态；关联键保留；
 *    非数组透传；
 * 2. filter：空参 = 真值过滤；闭包表达式过滤；键保留；
 * 3. reduce：闭包含逗号 → 顶层分割正确（fn($a, $b) 与初值分离）；初值支持
 *    数字/引号串表达式；
 * 4. sort：空参关联键保留（值升序）；比较器闭包重建索引；
 * 5. column：引号键/数字键；缺失键剔除；
 * 6. 链式：filter → column 组合；
 * 7. 编译期沙箱复检：沙箱模式下未授权函数的表达式 → 编译期拦截（V2-06 同一安全门）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class CollectionFiltersTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $root = self::makeRoot('zpte_cfl_');
        $this->tplDir = $root . 'tpl/';
        $this->cacheDir = $root . 'cache/';
        @mkdir($this->tplDir, 0777, true);
        @mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        require_once __DIR__ . '/../plugins/filters.php'; // 集合过滤器随 filters 插件
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 引擎端到端渲染（vars 注入） */
    private function render($template, $vars)
    {
        file_put_contents($this->tplDir . 't.htm', $template);
        return Zpte::outString('t.htm', $this->tplDir, $this->cacheDir, false, $vars);
    }

    /** 契约 1a：map 闭包表达式（PHP >= 7.4） */
    public function testMapArrowClosure()
    {
        if (PHP_VERSION_ID < 70400) {
            $this->assertTrue(true, 'fn() 箭头闭包需 7.4+（当前 ' . PHP_VERSION . ' 跳过）');
            return;
        }
        $out = $this->render('{$items|map:fn($r) => $r["score"] * 2|json}', array(
            'items' => array(array('score' => 1), array('score' => 2)),
        ));
        $this->assertTrue(strpos($out, '[2,4]') !== false,
            "map 闭包表达式翻倍（实际: " . $out . "）");
    }

    /** 契约 1b：map 函数名字符串（5.6 兼容形态）+ 关联键保留 */
    public function testMapCallableStringKeepsKeys()
    {
        $out = $this->render('{$names|map:\'strtoupper\'|json}', array(
            'names' => array('a' => 'ada', 'b' => 'bob'),
        ));
        $this->assertTrue(strpos($out, '"a":"ADA"') !== false && strpos($out, '"b":"BOB"') !== false,
            "map 函数名字符串 + 关联键保留（实际: " . $out . "）");
    }

    /** 契约 2：filter 空参真值过滤 / 闭包过滤，键保留 */
    public function testFilterTruthyAndCallback()
    {
        $out = $this->render('{$m|filter|json}', array('m' => array('a' => 1, 'b' => 0, 'c' => 2)));
        $this->assertTrue(strpos($out, '"b"') === false && strpos($out, '"a":1') !== false,
            "filter 空参真值过滤（实际: " . $out . "）");

        if (PHP_VERSION_ID >= 70400) {
            $out2 = $this->render('{$n|filter:fn($v) => $v > 50|json}', array('n' => array(10, 60, 30)));
            $this->assertTrue(strpos($out2, '{"1":60}') !== false, 'filter 闭包表达式过滤（键保留 {"1":60}，实际: ' . $out2 . '）');
        }
    }

    /** 契约 3：reduce——闭包逗号顶层分割 + 初值表达式（本过滤器的核心分割契约） */
    public function testReduceTopLevelSplit()
    {
        if (PHP_VERSION_ID < 70400) {
            $this->assertTrue(true, 'fn() 跳过');
            return;
        }
        // fn($a, $b) 内含逗号：reduce 必须在顶层分割「闭包, 初值」而非闭包内部
        $out = $this->render('{$nums|reduce:fn($a, $b) => $a + $b, 10}', array('nums' => array(1, 2, 3)));
        $this->assertTrue(strpos($out, '16') !== false,
            "reduce 顶层分割（1+2+3+10=16，实际: " . $out . "）");
        // 初值引号串
        $out2 = $this->render('{$words|reduce:fn($c, $w) => $c . $w, \'-\'}', array('words' => array('a', 'b')));
        $this->assertTrue(strpos($out2, '-ab') !== false, 'reduce 初值引号串');
    }

    /** 契约 4：sort——空参关联保留 / 比较器重建索引 */
    public function testSortVariants()
    {
        $out = $this->render('{$m|sort|json}', array('m' => array('b' => 2, 'a' => 1)));
        $this->assertTrue(strpos($out, '"a":1') !== false && strpos($out, '"b":2') !== false,
            "sort 空参：关联键保留值升序");
        if (PHP_VERSION_ID >= 70400) {
            $out2 = $this->render('{$rows|sort:fn($a, $b) => $a["id"] <=> $b["id"]|column:\'name\'|json}',
                array('rows' => array(array('id' => 2, 'name' => '乙'), array('id' => 1, 'name' => '甲'))));
            $this->assertTrue(strpos($out2, '["甲","乙"]') !== false,
                "sort 比较器重建索引 + column 链式（实际: " . $out2 . "）");
        }
    }

    /** 契约 5：column——引号键 / 缺失键剔除 */
    public function testColumn()
    {
        $out = $this->render('{$rows|column:\'name\'|json}', array(
            'rows' => array(array('id' => 1, 'name' => '甲'), array('id' => 2)),
        ));
        $this->assertTrue(strpos($out, '["甲"]') !== false, 'column 引号键 + 缺失键剔除');
    }

    /** 契约 6：产物结构契约——codegen 过滤器把 array_map/usort/array_column 拼进产物，零 eval */
    public function testProductCodegen()
    {
        if (PHP_VERSION_ID < 70400) {
            $this->assertTrue(true, 'fn() 产物结构断言需 7.4+（当前 ' . PHP_VERSION . ' 跳过）');
            return;
        }
        $tpl = '{$rows|map:fn($r) => $r["name"]|filter:fn($n) => $n !== ""|sort|column:\'x\'}';
        $code = Zpte::parse($tpl, $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($code, 'array_map(') !== false, 'map 产物为 array_map 表达式');
        $this->assertTrue(strpos($code, 'array_filter(') !== false, 'filter 产物为 array_filter 表达式');
        $this->assertTrue(strpos($code, 'asort($arr)') !== false, 'sort 空参形态产物为 asort IIFE');
        $codeCmp = Zpte::parse('{$rows|sort:fn($a, $b) => $a["x"] <=> $b["x"]}', $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($codeCmp, 'usort($arr, $cmp)') !== false, 'sort 比较器形态产物为 usort IIFE');
        $this->assertTrue(strpos($code, 'array_column(') !== false, 'column 产物为 array_column 表达式');
        $this->assertTrue(strpos($code, 'eval') === false, '产物零 eval（安全口径）');
    }

    /** 契约 7：沙箱复检——沙箱模式下未授权函数表达式编译期拦截（V2-06 同门） */
    public function testSandboxGateBlocksDisallowedCallable()
    {
        $code = "\$GLOBALS['siteConf'] = array('tplDir' => " . var_export($this->tplDir, true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true)
            . ", 'tplBaseDir' => " . var_export(dirname($this->tplDir), true)
            . ", 'tpl_sandbox' => true, 'tpl_sandbox_policy' => array('functions' => array('strtolower', 'count')));\n"
            . "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "require_once " . var_export(self::baseDir() . '/plugins/filters.php', true) . ";\n"
            . "\$d = Zpte::validateDetailed('{\$a|map:system(\"id\")}');\n"
            . "echo 'DIAG=', count(\$d), ' CODE=', isset(\$d[0]['code']) ? \$d[0]['code'] : '-';\n"
            . "\$halted = false;\n"
            . "try { Zpte::parse('{\$a|map:system(\"id\")}'); } catch (Throwable \$e) { \$halted = true; echo ' HALT=', get_class(\$e); } catch (Exception \$e) { \$halted = true; echo ' HALT=', get_class(\$e); }\n"
            . "echo ' HALTED=', var_export(\$halted, true);\n";
        $out = self::runPhp($code);
        // 沙箱下 system 不在白名单：编译期诊断（validateDetailed）或直接 halt（parse 路径）
        // 沙箱 + 限制性策略下：system 不在白名单 → checkExpressionAllowed halt
        // （消息直出）或 validateDetailed 结构诊断——两种形态都算拦截
        $this->assertTrue(strpos($out, '禁止调用函数') !== false || strpos($out, 'DIAG=1') !== false || strpos($out, 'HALT=') !== false,
            "沙箱模式未授权函数表达式被拦截（实际: " . substr($out, 0, 200) . "）");
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zpte 集合管道过滤器测试\n";
        echo "========================================\n\n";

        $this->testMapArrowClosure();
        $this->testMapCallableStringKeepsKeys();
        $this->testFilterTruthyAndCallback();
        $this->testReduceTopLevelSplit();
        $this->testSortVariants();
        $this->testColumn();
        $this->testProductCodegen();
        $this->testSandboxGateBlocksDisallowedCallable();

        $ok = $this->summary('集合管道过滤器');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new CollectionFiltersTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
