<?php
/**
 * Loop 指令完整特性演示
 * 
 * 展示所有支持的 loop 特性和格式
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cacheztec/';

// 清除缓存（如果方法存在）
if (method_exists('Zandy_Template', 'clearCache')) {
    Zandy_Template::clearCache($cacheDir);
}

// 准备测试数据
$items = array('苹果', '香蕉', '橙子', '葡萄', '西瓜');
$users = array(
    'u1' => array('name' => 'Alice', 'age' => 25),
    'u2' => array('name' => 'Bob', 'age' => 30),
    'u3' => array('name' => 'Charlie', 'age' => 35),
);
$categories = array(
    array(
        'name' => '水果',
        'items' => array('苹果', '香蕉', '橙子'),
    ),
    array(
        'name' => '蔬菜',
        'items' => array('胡萝卜', '白菜'),
    ),
    array(
        'name' => '空分类',
        'items' => array(),
    ),
);
$emptyArray = array();

// 三层嵌套数据
$regions = array(
    array(
        'name' => '华东',
        'cities' => array(
            array(
                'name' => '上海',
                'districts' => array(
                    array('name' => '黄浦区'),
                    array('name' => '徐汇区'),
                ),
            ),
            array(
                'name' => '杭州',
                'districts' => array(
                    array('name' => '西湖区'),
                ),
            ),
        ),
    ),
    array(
        'name' => '华南',
        'cities' => array(
            array(
                'name' => '广州',
                'districts' => array(
                    array('name' => '天河区'),
                ),
            ),
        ),
    ),
);

// 对象模拟数据（用于对象方法调用测试）
class MockDataObject {
    public $items = array('obj_item1', 'obj_item2', 'obj_item3');
    
    public function getItems() {
        return array('method_item1', 'method_item2');
    }
    
    public function getCategories() {
        return new MockCategoryObject();
    }
    
    public function getData() {
        return new MockDataObject();
    }
    
    public function filter($callback) {
        $filtered = array_filter($this->items, $callback);
        $obj = new MockDataObject();
        $obj->items = $filtered;
        return $obj;
    }
    
    public function map($callback) {
        $mapped = array_map($callback, $this->items);
        $obj = new MockDataObject();
        $obj->items = $mapped;
        return $obj;
    }
    
    public function toArray() {
        return $this->items;
    }
}

class MockCategoryObject {
    public function getItems() {
        return array(
            array('name' => 'cat_item1'),
            array('name' => 'cat_item2'),
        );
    }
}

$obj = new MockDataObject();
$data = new MockDataObject();

// 复杂表达式测试数据
$arr1 = array('a1', 'a2');
$arr2 = array('b1', 'b2');
$category = array('items' => array('c1', 'c2'));

// 字符串包含括号的测试数据
$itemsWithBrackets = array(
    array('name' => 'Item (A)'),
    array('name' => 'Item B'),
    array('name' => 'Item (C)'),
);

// 路径数据（用于转义字符测试）
$paths = array('path\\to\\file1', 'path\\to\\file2');

// 复杂条件测试数据
$itemsWithStatus = array(
    array('name' => 'Item1', 'status' => 'active', 'count' => 5, 'tags' => array('tag1')),
    array('name' => 'Item2', 'status' => 'inactive', 'count' => 3, 'tags' => array()),
    array('name' => 'Item3', 'status' => 'active', 'count' => 0, 'tags' => array('tag2')),
    array('name' => 'Item4', 'status' => 'active', 'count' => 10, 'tags' => array('tag3')),
);

// 将数据放入全局变量
$GLOBALS['items'] = $items;
$GLOBALS['users'] = $users;
$GLOBALS['categories'] = $categories;
$GLOBALS['emptyArray'] = $emptyArray;
$GLOBALS['regions'] = $regions;
$GLOBALS['obj'] = $obj;
$GLOBALS['data'] = $data;
$GLOBALS['arr1'] = $arr1;
$GLOBALS['arr2'] = $arr2;
$GLOBALS['category'] = $category;
$GLOBALS['itemsWithBrackets'] = $itemsWithBrackets;
$GLOBALS['paths'] = $paths;
$GLOBALS['itemsWithStatus'] = $itemsWithStatus;

echo "=== Loop 完整特性演示 ===\n\n";

// 输出模板
$html = Zandy_Template::outString('loop_complete_demo.htm', $tplDir, $cacheDir);
echo $html;
