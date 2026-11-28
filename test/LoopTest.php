<?php
/**
 * Loop 指令单元测试
 * 
 * 测试所有 loop 特性和格式
 */

require_once __DIR__ . '/../Template.php';

// 抑制预期的 PHP Warning（未定义变量是测试的一部分）
$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class LoopTest {
    private $tplDir;
    private $cacheDir;
    private $oldErrorReporting;
    
    public function __construct() {
        // 保存 error_reporting 设置
        $this->oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);
        $this->tplDir = __DIR__ . '/../examples/templates/';
        $this->cacheDir = __DIR__ . '/../examples/cacheztec/';
        // 缓存目录被 git 忽略：干净检出时不存在，outCache 的路径校验会 halt
        if (!is_dir($this->cacheDir)) {
            mkdir($this->cacheDir, 0777, true);
        }
        
        // 设置必要的配置
        $tplBaseDir = dirname($this->tplDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }
    
    /**
     * 测试1: 基本循环（不带键值）
     */
    public function testBasicLoop() {
        $items = array('苹果', '香蕉', '橙子');
        $GLOBALS['items'] = $items;
        
        // 创建临时模板文件
        $tempFile = $this->tplDir . 'test_basic_loop.htm';
        file_put_contents($tempFile, '<!--{loop $items AS $item}-->{$item}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_basic_loop.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, '苹果') !== false, '应该包含"苹果"');
        assert(strpos($html, '香蕉') !== false, '应该包含"香蕉"');
        assert(strpos($html, '橙子') !== false, '应该包含"橙子"');
        
        unset($GLOBALS['items']);
        echo "✓ 测试1通过：基本循环（不带键值）\n";
    }
    
    /**
     * 测试2: 带键值的循环
     */
    public function testLoopWithKey() {
        $users = array(
            'u1' => 'Alice',
            'u2' => 'Bob',
        );
        $GLOBALS['users'] = $users;
        
        $tempFile = $this->tplDir . 'test_loop_key.htm';
        file_put_contents($tempFile, '<!--{loop $users AS $key => $user}-->{$key}:{$user}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_loop_key.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, 'u1:Alice') !== false, '应该包含"u1:Alice"');
        assert(strpos($html, 'u2:Bob') !== false, '应该包含"u2:Bob"');
        
        unset($GLOBALS['users']);
        echo "✓ 测试2通过：带键值的循环\n";
    }
    
    /**
     * 测试3: $_zte_loop 对象 - index 和 iteration
     */
    public function testLoopIndex() {
        $items = array('A', 'B', 'C');
        $GLOBALS['items'] = $items;
        
        $tempFile = $this->tplDir . 'test_loop_index.htm';
        file_put_contents($tempFile, '<!--{loop $items AS $item}-->{$_zte_loop->index}:{$_zte_loop->iteration}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_loop_index.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, '0:1') !== false, '应该包含"0:1"');
        assert(strpos($html, '1:2') !== false, '应该包含"1:2"');
        assert(strpos($html, '2:3') !== false, '应该包含"2:3"');
        
        unset($GLOBALS['items']);
        echo "✓ 测试3通过：\$_zte_loop 对象 - index 和 iteration\n";
    }
    
    /**
     * 测试4: $_zte_loop 对象 - first 和 last
     */
    public function testLoopFirstLast() {
        $items = array('A', 'B', 'C');
        $GLOBALS['items'] = $items;
        
        $tempFile = $this->tplDir . 'test_loop_first_last.htm';
        file_put_contents($tempFile, '<!--{loop $items AS $item}--><!--{if $_zte_loop->first}-->FIRST<!--{/if}-->{$item}<!--{if $_zte_loop->last}-->LAST<!--{/if}--><!--{/loop}-->');
        $html = Zandy_Template::outString('test_loop_first_last.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, 'FIRST') !== false, '应该包含"FIRST"');
        assert(strpos($html, 'LAST') !== false, '应该包含"LAST"');
        
        unset($GLOBALS['items']);
        echo "✓ 测试4通过：\$_zte_loop 对象 - first 和 last\n";
    }
    
    /**
     * 测试5: $_zte_loop 对象 - even 和 odd
     */
    public function testLoopEvenOdd() {
        $items = array('A', 'B', 'C', 'D');
        $GLOBALS['items'] = $items;
        
        $tempFile = $this->tplDir . 'test_loop_even_odd.htm';
        file_put_contents($tempFile, '<!--{loop $items AS $item}--><!--{if $_zte_loop->even}-->EVEN<!--{else}-->ODD<!--{/if}--><!--{/loop}-->');
        $html = Zandy_Template::outString('test_loop_even_odd.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, 'EVEN') !== false, '应该包含"EVEN"');
        assert(strpos($html, 'ODD') !== false, '应该包含"ODD"');
        
        unset($GLOBALS['items']);
        echo "✓ 测试5通过：\$_zte_loop 对象 - even 和 odd\n";
    }
    
    /**
     * 测试6: $_zte_loop 对象 - remaining
     */
    public function testLoopRemaining() {
        $items = array('A', 'B', 'C');
        $GLOBALS['items'] = $items;
        
        $tempFile = $this->tplDir . 'test_loop_remaining.htm';
        file_put_contents($tempFile, '<!--{loop $items AS $item}-->{$_zte_loop->remaining}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_loop_remaining.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        // 第一个元素剩余2个，第二个剩余1个，第三个剩余0个
        assert(strpos($html, '2') !== false, '应该包含剩余次数"2"');
        assert(strpos($html, '1') !== false, '应该包含剩余次数"1"');
        assert(strpos($html, '0') !== false, '应该包含剩余次数"0"');
        
        unset($GLOBALS['items']);
        echo "✓ 测试6通过：\$_zte_loop 对象 - remaining\n";
    }
    
    /**
     * 测试7: loop-else 分支
     */
    public function testLoopElse() {
        $emptyArray = array();
        $GLOBALS['emptyArray'] = $emptyArray;
        
        $tempFile = $this->tplDir . 'test_loop_else.htm';
        file_put_contents($tempFile, '<!--{loop $emptyArray AS $item}-->NOT_EMPTY<!--{loop-else}-->EMPTY<!--{/loop}-->');
        $html = Zandy_Template::outString('test_loop_else.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, 'EMPTY') !== false, '应该包含"EMPTY"');
        assert(strpos($html, 'NOT_EMPTY') === false, '不应该包含"NOT_EMPTY"');
        
        unset($GLOBALS['emptyArray']);
        echo "✓ 测试7通过：loop-else 分支\n";
    }
    
    /**
     * 测试7.5: loop-else 循环栈清理
     * 
     * 历史缺陷：非空数组走 loop-else 路径后循环栈未弹出（同一模板内），
     * 后续循环的 parent 指向已结束的"幽灵"父循环（parent->index 泄漏数字）。
     */
    public function testLoopElseStackCleanup() {
        $GLOBALS['stackItems'] = array('x', 'y');
        $GLOBALS['moreItems'] = array('m');
        
        // 同一模板：loop-else 循环结束后紧跟一个新循环，其 parent 应为空（无幽灵父循环）
        $tempFile = $this->tplDir . 'test_loop_else_stack.htm';
        file_put_contents($tempFile, '<!--{loop $stackItems AS $item}-->[{$item}]<!--{loop-else}-->EMPTY<!--{/loop}--><!--{loop $moreItems AS $m2}-->N{$_zte_loop->parent->index}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_loop_else_stack.htm', $this->tplDir, $this->cacheDir, true);
        unlink($tempFile);
        
        assert(strpos($html, '[x][y]') !== false, '应该包含"[x][y]"');
        assert(preg_match('/N\d/', $html) !== 1, '后续循环的 parent 不应指向幽灵父循环（N 后无索引数字），实际: ' . var_export($html, true));
        
        unset($GLOBALS['stackItems'], $GLOBALS['moreItems']);
        echo "✓ 测试7.5通过：loop-else 循环栈清理\n";
    }
    
    /**
     * 测试8: 嵌套循环 - parent
     */
    public function testNestedLoop() {
        $categories = array(
            array('name' => 'A', 'items' => array('1', '2')),
            array('name' => 'B', 'items' => array('3')),
        );
        $GLOBALS['categories'] = $categories;
        
        $tempFile = $this->tplDir . 'test_nested_loop.htm';
        file_put_contents($tempFile, '<!--{loop $categories AS $cat}-->{$_zte_loop->index}<!--{loop $cat["items"] AS $item}-->{$_zte_loop->parent->index}<!--{/loop}--><!--{/loop}-->');
        $html = Zandy_Template::outString('test_nested_loop.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        // 应该能访问父循环的 index
        assert(strpos($html, '0') !== false, '应该包含父循环索引"0"');
        
        unset($GLOBALS['categories']);
        echo "✓ 测试8通过：嵌套循环 - parent\n";
    }
    
    /**
     * 测试8.5: 嵌套循环 - 外层循环的 $_zte_loop 元数据不被内层循环破坏
     * 
     * 历史缺陷：所有循环共享同一内部"当前循环对象"变量，内层循环初始化会覆盖它，
     * 导致外层循环后续迭代的 index/iteration 静默错乱。
     */
    public function testNestedLoopIndexMetadata() {
        $GLOBALS['outerItems'] = array('a', 'b');
        $GLOBALS['innerItems'] = array('1', '2');
        
        $tempFile = $this->tplDir . 'test_nested_idx.htm';
        file_put_contents($tempFile, '<!--{loop $outerItems AS $o}-->O{$_zte_loop->iteration}:<!--{loop $innerItems AS $i}-->{$_zte_loop->iteration}<!--{/loop}-->|<!--{/loop}-->');
        $html = Zandy_Template::outString('test_nested_idx.htm', $this->tplDir, $this->cacheDir, true);
        unlink($tempFile);
        
        assert(strpos($html, 'O1:12|') !== false, '第一轮外层应输出 O1:12|，实际: ' . var_export($html, true));
        assert(strpos($html, 'O2:12|') !== false, '第二轮外层应输出 O2:12|（外层元数据不被内层破坏），实际: ' . var_export($html, true));
        
        unset($GLOBALS['outerItems'], $GLOBALS['innerItems']);
        echo "✓ 测试8.5通过：嵌套循环外层元数据\n";
    }
    
    /**
     * 测试8.6: loop/foreach 支持 Traversable（ArrayIterator）
     * 
     * 历史缺陷：is_array 判定使 ArrayIterator/Generator 等集合对象被当成空数组，
     * 页面静默缺内容。物化后正常遍历且元数据正确。
     */
    public function testTraversableSupport() {
        $GLOBALS['travItems'] = new ArrayIterator(array('t1', 't2'));
        
        $tempFile = $this->tplDir . 'test_trav.htm';
        file_put_contents($tempFile, '<!--{loop $travItems AS $ti}-->{$_zte_loop->iteration}:{$ti};<!--{/loop}-->');
        $html = Zandy_Template::outString('test_trav.htm', $this->tplDir, $this->cacheDir, true);
        unlink($tempFile);
        
        assert(strpos($html, '1:t1;2:t2;') !== false, 'loop 应遍历 Traversable 并输出元数据，实际: ' . var_export($html, true));
        
        // 空的 Traversable 走 loop-else
        $GLOBALS['emptyTrav'] = new ArrayIterator(array());
        $tempFile2 = $this->tplDir . 'test_trav_empty.htm';
        file_put_contents($tempFile2, '<!--{loop $emptyTrav AS $ti2}-->HAS<!--{loop-else}-->NONE<!--{/loop}-->');
        $html2 = Zandy_Template::outString('test_trav_empty.htm', $this->tplDir, $this->cacheDir, true);
        unlink($tempFile2);
        
        assert(strpos($html2, 'NONE') !== false, '空 Traversable 应走 loop-else 分支');
        
        unset($GLOBALS['travItems'], $GLOBALS['emptyTrav']);
        echo "✓ 测试8.6通过：Traversable 支持\n";
    }
    
    /**
     * 测试8.7: 键/值变量名与数据源变量名前缀重合
     * 
     * 历史缺陷（评审 S5）：物化变量替换用文本 str_replace，
     * $list AS $list_key => $list_val 时键/值变量名被一并替换，输出静默为空。
     */
    public function testLoopKeyValPrefixNames() {
        $GLOBALS['list'] = array('k1' => 'v1', 'k2' => 'v2');
        
        $tempFile = $this->tplDir . 'test_prefix_keys.htm';
        file_put_contents($tempFile, '<!--{loop $list AS $list_key => $list_val}-->{$list_key}={$list_val};<!--{/loop}-->');
        $html = Zandy_Template::outString('test_prefix_keys.htm', $this->tplDir, $this->cacheDir, true);
        unlink($tempFile);
        
        assert(strpos($html, 'k1=v1;k2=v2;') !== false, '前缀重合的键/值变量名应正常输出，实际: ' . var_export($html, true));
        
        unset($GLOBALS['list']);
        echo "✓ 测试8.7通过：键/值变量名前缀重合\n";
    }
    
    /**
     * 测试9: 函数调用表达式
     */
    public function testFunctionCall() {
        $tempFile = $this->tplDir . 'test_function_call.htm';
        file_put_contents($tempFile, '<!--{loop range(1, 3) AS $i}-->{$i}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_function_call.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, '1') !== false, '应该包含"1"');
        assert(strpos($html, '2') !== false, '应该包含"2"');
        assert(strpos($html, '3') !== false, '应该包含"3"');
        
        echo "✓ 测试9通过：函数调用表达式\n";
    }
    
    /**
     * 测试10: break 控制
     */
    public function testBreak() {
        $items = array('A', 'B', 'stop', 'C', 'D');
        $GLOBALS['items'] = $items;
        
        $tempFile = $this->tplDir . 'test_break.htm';
        file_put_contents($tempFile, '<!--{loop $items AS $item}--><!--{if $item == \'stop\'}--><!--{break}--><!--{/if}-->{$item}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_break.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, 'A') !== false, '应该包含"A"');
        assert(strpos($html, 'B') !== false, '应该包含"B"');
        assert(strpos($html, 'stop') === false, '不应该包含"stop"');
        assert(strpos($html, 'C') === false, '不应该包含"C"（break后）');
        
        unset($GLOBALS['items']);
        echo "✓ 测试10通过：break 控制\n";
    }
    
    /**
     * 测试11: 三层嵌套循环
     */
    public function testThreeLevelNested() {
        $regions = array(
            array(
                'name' => 'R1',
                'cities' => array(
                    array(
                        'name' => 'C1',
                        'districts' => array(
                            array('name' => 'D1'),
                            array('name' => 'D2'),
                        ),
                    ),
                ),
            ),
        );
        $GLOBALS['regions'] = $regions;
        
        $tempFile = $this->tplDir . 'test_three_level.htm';
        file_put_contents($tempFile, '<!--{loop $regions AS $region}-->{$_zte_loop->index}<!--{loop $region[\'cities\'] AS $city}-->{$_zte_loop->parent->index}<!--{loop $city[\'districts\'] AS $district}-->{$_zte_loop->parent->parent->index}<!--{/loop}--><!--{/loop}--><!--{/loop}-->');
        $html = Zandy_Template::outString('test_three_level.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, '0') !== false, '应该包含父循环索引"0"');
        
        unset($GLOBALS['regions']);
        echo "✓ 测试11通过：三层嵌套循环\n";
    }
    
    /**
     * 测试12: 所有6种格式
     */
    public function testAllFormats() {
        $users = array('u1' => 'Alice', 'u2' => 'Bob');
        $items = array('A', 'B', 'C');
        $GLOBALS['users'] = $users;
        $GLOBALS['items'] = $items;
        
        $formats = array(
            '格式1' => '<!--{loop $users AS $key => $user}-->{$key}:{$user}<!--{/loop}-->',
            '格式2' => '<!--{loop $users AS $key $user}-->{$key}:{$user}<!--{/loop}-->',
            '格式3' => '<!--{loop $users $key => $user}-->{$key}:{$user}<!--{/loop}-->',
            '格式4' => '<!--{loop $users $key $user}-->{$key}:{$user}<!--{/loop}-->',
            '格式5' => '<!--{loop $items AS $item}-->{$item}<!--{/loop}-->',
            '格式6' => '<!--{loop $items $item}-->{$item}<!--{/loop}-->',
        );
        
        foreach ($formats as $name => $template) {
            $tempFile = $this->tplDir . 'test_format_' . str_replace('格式', '', $name) . '.htm';
            file_put_contents($tempFile, $template);
            $html = Zandy_Template::outString('test_format_' . str_replace('格式', '', $name) . '.htm', $this->tplDir, $this->cacheDir);
            unlink($tempFile);
            
            // 验证能正常输出
            assert(strlen($html) > 0, "$name 应该能正常输出");
        }
        
        unset($GLOBALS['users'], $GLOBALS['items']);
        echo "✓ 测试12通过：所有6种格式\n";
    }
    
    /**
     * 测试13: 数组访问表达式
     */
    public function testArrayAccess() {
        $categories = array(
            array('name' => 'Cat1', 'items' => array('A', 'B')),
        );
        $GLOBALS['categories'] = $categories;
        
        $tempFile = $this->tplDir . 'test_array_access.htm';
        file_put_contents($tempFile, '<!--{loop $categories AS $category}--><!--{loop $category["items"] AS $item}-->{$item}<!--{/loop}--><!--{/loop}-->');
        $html = Zandy_Template::outString('test_array_access.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, 'A') !== false, '应该包含"A"');
        assert(strpos($html, 'B') !== false, '应该包含"B"');
        
        unset($GLOBALS['categories']);
        echo "✓ 测试13通过：数组访问表达式\n";
    }
    
    /**
     * 测试14: 嵌套函数调用
     */
    public function testNestedFunctionCall() {
        $arr1 = array('a1', 'a2');
        $arr2 = array('b1', 'b2');
        $GLOBALS['arr1'] = $arr1;
        $GLOBALS['arr2'] = $arr2;
        
        $tempFile = $this->tplDir . 'test_nested_function.htm';
        file_put_contents($tempFile, '<!--{loop array_merge($arr1, $arr2, range(1, 2)) AS $item}-->{$item}<!--{/loop}-->');
        $html = Zandy_Template::outString('test_nested_function.htm', $this->tplDir, $this->cacheDir);
        unlink($tempFile);
        
        assert(strpos($html, 'a1') !== false || strpos($html, '1') !== false, '应该包含合并后的数据');
        
        unset($GLOBALS['arr1'], $GLOBALS['arr2']);
        echo "✓ 测试14通过：嵌套函数调用\n";
    }
    
    /**
     * 运行所有测试
     */
    public function runAll() {
        echo "=== Loop 指令单元测试 ===\n\n";
        
        try {
            $this->testBasicLoop();
            $this->testLoopWithKey();
            $this->testLoopIndex();
            $this->testLoopFirstLast();
            $this->testLoopEvenOdd();
            $this->testLoopRemaining();
            $this->testLoopElse();
            $this->testLoopElseStackCleanup();
            $this->testNestedLoop();
            $this->testNestedLoopIndexMetadata();
            $this->testTraversableSupport();
            $this->testLoopKeyValPrefixNames();
            $this->testFunctionCall();
            $this->testBreak();
            $this->testThreeLevelNested();
            $this->testAllFormats();
            $this->testArrayAccess();
            $this->testNestedFunctionCall();
            
            echo "\n✓ 所有测试通过！\n";
        } catch (Exception $e) {
            echo "\n✗ 测试失败: " . $e->getMessage() . "\n";
            error_reporting($this->oldErrorReporting);
            exit(1);
        } catch (AssertionError $e) {
            echo "\n✗ 断言失败: " . $e->getMessage() . "\n";
            error_reporting($this->oldErrorReporting);
            exit(1);
        }
        
        error_reporting($this->oldErrorReporting);
    }
}

// 运行测试
$test = new LoopTest();
$test->runAll();
