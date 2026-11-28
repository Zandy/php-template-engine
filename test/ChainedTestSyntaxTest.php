<?php
/**
 * 链式测试语法单元测试
 * 
 * 测试模板引擎的链式测试语法功能：
 * - 显式指定变量的链式语法：$var1 is not empty and $var2 is empty
 * - 省略变量的链式语法：$var is array and is not empty
 * - 混合使用：$var1 is not empty and $var2 is empty and $var3 is not null and is not empty
 * - 不同的连接符：and, &&, or, ||
 * - 不同的测试类型：empty, null, array, object
 */

require_once __DIR__ . '/../Template.php';

// 抑制预期的 PHP Warning（未定义变量是测试的一部分）
$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class ChainedTestSyntaxTest {
    private $tplDir;
    private $cacheDir;
    private $passed = 0;
    private $failed = 0;
    
    public function __construct() {
        $this->tplDir = realpath(__DIR__ . '/../examples/templates/') . '/';
        $this->cacheDir = realpath(__DIR__ . '/../examples/cacheztec/') . '/';
        
        $tplBaseDir = dirname($this->tplDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }
    
    /**
     * 断言测试结果
     */
    private function assert($condition, $message) {
        if ($condition) {
            $this->passed++;
            echo "✓ PASS: {$message}\n";
            return true;
        } else {
            $this->failed++;
            echo "✗ FAIL: {$message}\n";
            return false;
        }
    }
    
    /**
     * 测试显式指定变量的链式语法（and）
     */
    public function testExplicitVariablesWithAnd() {
        $tpl = '<!--{if $var1 is not empty and $var2 is empty and $var3 is not null}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        $this->assert(strpos($output, 'YES') !== false, '显式指定变量的链式语法（and）：所有条件满足');
        
        // 测试条件不满足的情况
        $GLOBALS['var2'] = 'not empty';
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, '显式指定变量的链式语法（and）：条件不满足');
        
        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }
    
    /**
     * 测试显式指定变量的链式语法（&&）
     */
    public function testExplicitVariablesWithDoubleAnd() {
        $tpl = '<!--{if $var1 is not empty && $var2 is empty && $var3 is not null}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        $this->assert(strpos($output, 'YES') !== false, '显式指定变量的链式语法（&&）：所有条件满足');
        
        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }
    
    /**
     * 测试显式指定变量的链式语法（or）
     */
    public function testExplicitVariablesWithOr() {
        $tpl = '<!--{if $var1 is empty or $var2 is not empty or $var3 is null}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        // var1 不为空，var2 为空，var3 不为 null，所以条件不满足
        $this->assert(strpos($output, 'NO') !== false, '显式指定变量的链式语法（or）：所有条件都不满足');
        
        // 修改 var2 使其满足条件
        $GLOBALS['var2'] = 'not empty';
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'YES') !== false, '显式指定变量的链式语法（or）：至少一个条件满足');
        
        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }
    
    /**
     * 测试省略变量的链式语法（and）
     */
    public function testOmittedVariableWithAnd() {
        $tpl = '<!--{if $var is array and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['var'] = array(1, 2, 3);
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        $this->assert(strpos($output, 'YES') !== false, '省略变量的链式语法（and）：数组且不为空');
        
        // 测试空数组
        $GLOBALS['var'] = array();
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, '省略变量的链式语法（and）：空数组不满足条件');
        
        // 测试非数组
        $GLOBALS['var'] = 'string';
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, '省略变量的链式语法（and）：非数组不满足条件');
        
        unset($GLOBALS['var']);
    }
    
    /**
     * 测试省略变量的链式语法 - 第一测试带 not（评审缺陷修复）
     * 
     * 历史缺陷：组合处理器不支持第一测试带 not（is not null），
     * 该组合落入单格式处理器，后者的懒惰捕获把已转换的表达式尾巴
     * （!== null and）误当变量名包进 !empty()，生成非法 PHP。
     * 
     * 语义：is not null and is not empty ≡ 值非空（不是 null 且不是空值），
     * 即 null/0/'0'/''/false 均不满足，其余满足。
     */
    public function testOmittedVariableWithNegatedFirstTest() {
        $tpl = '<!--{if $var is not null and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';
        
        // 非空值 → YES
        $GLOBALS['var'] = 'hello';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        extract($GLOBALS); // 编译产物引用全局变量（如 $var），extract 使其在 eval 作用域可见
        eval($result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'YES') !== false && strpos($output, 'NO') === false, "非空字符串应输出 YES；实际: " . var_export($output, true));
        
        // null → NO（is not null 不满足）
        $GLOBALS['var'] = null;
        ob_start();
        extract($GLOBALS);
        eval($result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, 'null 应输出 NO；实际: ' . var_export($output, true));
        
        // '0' → NO（is not empty 不满足：empty('0') 为 true）
        $GLOBALS['var'] = '0';
        ob_start();
        extract($GLOBALS);
        eval($result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, "'0' 应输出 NO（empty('0') 为 true）；实际: " . var_export($output, true));
        
        // 0（整数）→ NO
        $GLOBALS['var'] = 0;
        ob_start();
        extract($GLOBALS);
        eval($result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, '整数 0 应输出 NO；实际: ' . var_export($output, true));
        
        // ''（空字符串）→ NO
        $GLOBALS['var'] = '';
        ob_start();
        extract($GLOBALS);
        eval($result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, '空字符串应输出 NO；实际: ' . var_export($output, true));
        
        unset($GLOBALS['var']);
    }
    
    /**
     * 测试省略变量的链式语法（or）
     */
    public function testOmittedVariableWithOr() {
        $tpl = '<!--{if $var is empty or is null}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['var'] = '';
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        $this->assert(strpos($output, 'YES') !== false, '省略变量的链式语法（or）：空字符串满足条件');
        
        $GLOBALS['var'] = null;
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'YES') !== false, '省略变量的链式语法（or）：null 满足条件');
        
        $GLOBALS['var'] = 'hello';
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, '省略变量的链式语法（or）：非空非 null 不满足条件');
        
        unset($GLOBALS['var']);
    }
    
    /**
     * 测试混合使用（显式变量 + 省略变量）
     */
    public function testMixedSyntax() {
        $tpl = '<!--{if $var1 is not empty and $var2 is empty and $var3 is not null and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = 'world';
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        $this->assert(strpos($output, 'YES') !== false, '混合语法：显式变量 + 省略变量，所有条件满足');
        
        // 测试 var3 为空的情况
        $GLOBALS['var3'] = '';
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'NO') !== false, '混合语法：var3 为空不满足条件');
        
        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3']);
    }
    
    /**
     * 测试不同的测试类型组合
     */
    public function testDifferentTestTypes() {
        // 测试 array 和 empty 组合
        $tpl = '<!--{if $var is array and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';
        $GLOBALS['var'] = array(1, 2, 3);
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'YES') !== false, '测试类型组合：array 和 not empty');
        
        // 测试 null 和 empty 组合
        $tpl = '<!--{if $var1 is null and $var2 is empty}-->YES<!--{else}-->NO<!--{/if}-->';
        $GLOBALS['var1'] = null;
        $GLOBALS['var2'] = '';
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'YES') !== false, '测试类型组合：null 和 empty');
        
        // 测试 object 和 not null 组合
        $tpl = '<!--{if $var is object and is not null}-->YES<!--{else}-->NO<!--{/if}-->';
        $GLOBALS['var'] = new stdClass();
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        $this->assert(strpos($output, 'YES') !== false, '测试类型组合：object 和 not null');
        
        unset($GLOBALS['var'], $GLOBALS['var1'], $GLOBALS['var2']);
    }
    
    /**
     * 测试多个变量的复杂链式语法
     */
    public function testComplexChainedSyntax() {
        $tpl = '<!--{if $var1 is not empty and $var2 is empty and $var3 is array and $var4 is not null and is not empty}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['var1'] = 'hello';
        $GLOBALS['var2'] = '';
        $GLOBALS['var3'] = array(1, 2, 3);
        $GLOBALS['var4'] = 'world';
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        $this->assert(strpos($output, 'YES') !== false, '复杂链式语法：多个变量和测试类型，所有条件满足');
        
        unset($GLOBALS['var1'], $GLOBALS['var2'], $GLOBALS['var3'], $GLOBALS['var4']);
    }
    
    /**
     * 测试数组访问的链式语法
     */
    public function testArrayAccessChainedSyntax() {
        $tpl = '<!--{if $data["key1"] is not empty and $data["key2"] is empty}-->YES<!--{else}-->NO<!--{/if}-->';
        
        $GLOBALS['data'] = array(
            'key1' => 'value1',
            'key2' => ''
        );
        
        $result = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        ob_start();
        eval('?>' . $result);
        $output = ob_get_clean();
        
        $this->assert(strpos($output, 'YES') !== false, '数组访问的链式语法：正确解析数组键');
        
        unset($GLOBALS['data']);
    }
    
    /**
     * 运行所有测试
     */
    public function runAll() {
        echo "========================================\n";
        echo "链式测试语法单元测试\n";
        echo "========================================\n\n";
        
        $this->testExplicitVariablesWithAnd();
        $this->testExplicitVariablesWithDoubleAnd();
        $this->testExplicitVariablesWithOr();
        $this->testOmittedVariableWithAnd();
        $this->testOmittedVariableWithNegatedFirstTest();
        $this->testOmittedVariableWithOr();
        $this->testMixedSyntax();
        $this->testDifferentTestTypes();
        $this->testComplexChainedSyntax();
        $this->testArrayAccessChainedSyntax();
        
        echo "\n========================================\n";
        echo "测试结果汇总\n";
        echo "========================================\n";
        echo "通过: {$this->passed}\n";
        echo "失败: {$this->failed}\n";
        echo "总计: " . ($this->passed + $this->failed) . "\n";
        
        if ($this->failed === 0) {
            echo "\n✓ 所有测试通过！\n";
            return true;
        } else {
            echo "\n✗ 有测试失败\n";
            return false;
        }
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ChainedTestSyntaxTest();
    $result = $test->runAll();
    error_reporting($oldErrorReporting);
    exit($result ? 0 : 1);
}
