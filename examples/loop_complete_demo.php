<?php
/**
 * Loop 指令完整特性演示
 *
 * 展示所有支持的 loop 特性和格式
 */

require_once __DIR__ . '/../Template.php';

$tplDir = __DIR__ . '/templates/';
$cacheDir = __DIR__ . '/cachezptec/';

// 实例化引擎（tplDir/cacheDir 便捷键——自动联动路径校验基准目录）
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
$engine = Zpte::engine(array(
    'tplDir' => $tplDir,
    'cacheDir' => $cacheDir,
));

// 清除编译产物缓存（clearCache，v1.20.2 起双门面可用）
if (method_exists('Zpte', 'clearCache')) {
    Zpte::clearCache($cacheDir);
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
class MockDataObject
{
    public $items = array('obj_item1', 'obj_item2', 'obj_item3');

    public function getItems()
    {
        return array('method_item1', 'method_item2');
    }

    public function getCategories()
    {
        return new MockCategoryObject();
    }

    public function getData()
    {
        $obj = new MockDataObject();
        // 为链式方法调用提供正确的数据结构（包含 'active' 和 'name' 键）
        $obj->items = array(
            array('name' => 'Item1', 'active' => true),
            array('name' => 'Item2', 'active' => false),
            array('name' => 'Item3', 'active' => true),
        );
        return $obj;
    }

    public function filter($callback)
    {
        $filtered = array_filter($this->items, $callback);
        $obj = new MockDataObject();
        $obj->items = $filtered;
        return $obj;
    }

    public function map($callback)
    {
        $mapped = array_map($callback, $this->items);
        $obj = new MockDataObject();
        $obj->items = $mapped;
        return $obj;
    }

    public function toArray()
    {
        return $this->items;
    }
}

class MockCategoryObject implements ArrayAccess
{
    public $items = array();

    public function __construct($skipInit = false)
    {
        // 为链式方法调用提供正确的数据结构（包含 'active' 键）
        if (!$skipInit) {
            $this->items = array(
                array('name' => 'Category1', 'active' => true),
                array('name' => 'Category2', 'active' => false),
                array('name' => 'Category3', 'active' => true),
            );
        }
    }

    public function getItems()
    {
        return array(
            array('name' => 'cat_item1'),
            array('name' => 'cat_item2'),
        );
    }

    public function filter($callback)
    {
        $filtered = array_filter($this->items, $callback);
        // 创建新对象时跳过初始化，避免覆盖过滤后的结果
        $obj = new MockCategoryObject(true);
        $obj->items = array_values($filtered); // 重新索引数组
        return $obj;
    }

    public function toArray()
    {
        return $this->items;
    }

    // 实现 ArrayAccess 接口以支持数组访问语法：$obj->getCategories()['items']
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        if ($offset === 'items') {
            return $this->items;
        }
        return null;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return $offset === 'items';
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        if ($offset === 'items') {
            $this->items = $value;
        }
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        if ($offset === 'items') {
            $this->items = array();
        }
    }
}

$obj = new MockDataObject();
// 为 $data['items'] 数组访问提供数据
// 注意：PHP 中对象和数组不能同时使用，所以需要根据模板使用情况选择
// 模板中同时使用了 $data->getCategories() 和 $data['items']
// 我们创建一个支持数组访问的对象（实现 ArrayAccess 接口）
class DataArrayAccess implements ArrayAccess
{
    public $items = array();

    public function __construct()
    {
        $this->items = array(
            array('name' => 'DataItem1'),
            array('name' => 'DataItem2'),
            array('name' => 'DataItem3'),
        );
    }

    public function getCategories()
    {
        return new MockCategoryObject();
    }

    // 实现 ArrayAccess 接口以支持数组访问语法
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        if ($offset === 'items') {
            return $this->items;
        }
        if ($offset === 'categories') {
            return array(array('items' => array('cat_item1', 'cat_item2')));
        }
        return null;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists($offset)
    {
        return $offset === 'items' || $offset === 'categories';
    }

    #[\ReturnTypeWillChange]
    public function offsetSet($offset, $value)
    {
        if ($offset === 'items') {
            $this->items = $value;
        }
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset($offset)
    {
        if ($offset === 'items') {
            $this->items = array();
        }
    }
}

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
$GLOBALS['items'] = array('苹果', '香蕉', '橙子', '葡萄', '西瓜'); // 标量列表（基础循环演示）
$GLOBALS['users'] = $users;
$GLOBALS['categories'] = $categories;
$GLOBALS['emptyArray'] = $emptyArray;
$GLOBALS['regions'] = $regions;
$GLOBALS['obj'] = $obj;
$data = new DataArrayAccess(); // 支持对象方法和数组访问
$GLOBALS['data'] = $data;
$GLOBALS['arr1'] = $arr1;
$GLOBALS['arr2'] = $arr2;
$GLOBALS['category'] = $category;
$GLOBALS['itemsWithBrackets'] = $itemsWithBrackets;
$GLOBALS['paths'] = $paths;
$GLOBALS['itemsWithStatus'] = $itemsWithStatus;

echo "=== Loop 完整特性演示 ===\n\n";

// 输出模板
$html = $engine->outString('loop_complete_demo.zpte.htm');
echo $html;
