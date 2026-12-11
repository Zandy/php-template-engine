# Loop 指令完整特性文档

> [English](loop.en.md) | 中文

## 一、基本语法格式（6种）

### 1. 带键值的格式（4种）

#### 格式1: `<!--{loop $arr AS $key => $value}-->`
```html
<!--{loop $users AS $key => $user}-->
    <p>键: {$key}, 值: {$user['name']}</p>
<!--{/loop}-->
```

#### 格式2: `<!--{loop $arr AS $key $value}-->`
```html
<!--{loop $users AS $key $user}-->
    <p>键: {$key}, 值: {$user['name']}</p>
<!--{/loop}-->
```

#### 格式3: `<!--{loop $arr $key => $value}-->`
```html
<!--{loop $users $key => $user}-->
    <p>键: {$key}, 值: {$user['name']}</p>
<!--{/loop}-->
```

#### 格式4: `<!--{loop $arr $key $value}-->`
```html
<!--{loop $users $key $user}-->
    <p>键: {$key}, 值: {$user['name']}</p>
<!--{/loop}-->
```

### 2. 不带键值的格式（2种）

#### 格式5: `<!--{loop $arr AS $value}-->`
```html
<!--{loop $items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

#### 格式6: `<!--{loop $arr $value}-->`
```html
<!--{loop $items $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

## 二、核心特性

### 1. 自动数组检查
- 数据源表达式只求值一次，随后物化为「键值对列表」：数组原样使用；Traversable 转为对列表（重复键的 Generator 不丢元素）
- 非数组且非 Traversable 的值（标量 / null）物化为空数组——不报错、不执行循环体，走 loop-else 分支
- 空集合时不执行循环体

### 2. 自动循环信息对象（$_zpte_loop）
- **自动提供**：无需手动指定 name 参数
- **统一接口**：所有循环都使用 `$_zpte_loop` 对象
- **嵌套支持**：通过 `$_zpte_loop->parent` 访问父循环
- **命名说明**：循环元数据变量名为 `$_zpte_loop`（旧名 `$_zte_loop` 已于
  v1.20.1 移除——既有模板请改用规范名）

### 3. 循环索引信息
- `$_zpte_loop->index` - 当前索引（从0开始）
- `$_zpte_loop->iteration` - 当前迭代次数（从1开始）
- `$_zpte_loop->length` - 数组总长度
- `$_zpte_loop->first` - 是否为第一个元素（布尔值）
- `$_zpte_loop->last` - 是否为最后一个元素（布尔值）
- `$_zpte_loop->even` - 是否为偶数索引（布尔值，用于交替样式）
- `$_zpte_loop->odd` - 是否为奇数索引（布尔值，用于交替样式）
- `$_zpte_loop->remaining` - 剩余迭代次数
- `$_zpte_loop->parent` - 父循环对象（嵌套循环时，最外层为 null）

### 4. 嵌套循环支持
- 支持多层嵌套循环
- 使用对象栈结构管理嵌套循环
- 每个循环层级有独立的循环对象
- 通过 `$_zpte_loop->parent` 访问外层循环信息

### 5. loop-else 分支
- 当数组为空时执行 else 分支
- 语法：`<!--{loop-else}-->`
- 必须在 `<!--{/loop}-->` 之前
- **限制**：else 分支在循环外执行，无法作用于本循环的 `continue`/`break`（精确形态
  `<!--{continue}-->`/`<!--{break}-->`——带层数写法按字面保留不诊断；无外层可继续的
  循环或 switch 时编译期诊断；作用于外层循环的 `continue`/`break`、外层 switch 的
  `break` 不受限）；插件或 `<!--{php}-->` 块发射的循环或 switch 不参与此判定——这类
  上下文内请改用原生 PHP 语句（如在 php 块内写 `break;`）
- 空态判定按**零次迭代**：空数组与空 Traversable（迭代器零元素）均走 else
- 深嵌套时 else 归属最近未闭合的同家族循环（错误挂靠编译期 ZPTE105 拦截）；
  引用遍历形态（`as &$v` / `as $k => &$v`）空态语义与常规一致——详见
  docs/syntax.md「循环 else 语义说明」
- **循环空态三兄弟**（v1.19.0 起三者语义统一）：`<!--{loop-else}-->` /
  `<!--{foreach-else}-->` / `<!--{for-else}-->` 都是「循环空态分支」——
  `for` 的空态即循环条件初始不满足（循环体一次都没执行）。`for-else` 的
  历史实现曾把它当「循环结束标记」在循环后无条件输出，属实现偏差，已修正

  ```html
  <!--{loop $rows AS $r}-->L<!--{loop-else}-->空<!--{/loop}-->
  <!--{foreach $rows as $r}-->F<!--{foreach-else}-->空<!--{/foreach}-->
  <!--{for $i = 0; $i < count($rows); $i++}-->O<!--{for-else}-->空<!--{/for}-->
  <!-- $rows 为空时三者均输出「空」；非空时不输出 else 体 -->
  ```
- **提前跳出不属于空态**：循环体执行过（含首迭代即 `<!--{break}-->`）不走
  else 体——提前跳出用 `<!--{break}-->` / `<!--{continue}-->` 指令或 php 块 `break;`
- **裸形态对非可迭代源的告警（v1.19.0 P3 行为变化）**：无 `foreach-else` /
  `for-else` 的循环编译为裸形态（跳过空态簿记）——数据源为 null / 标量时
  按 PHP 原生行为产生 `foreach() argument must be of type array|object`
  警告（有 else 的循环走守卫形态，静默走 else 不告警）。数据源可能为
  null / 标量时请加 `foreach-else`（空态语义）或对表达式 `(array)` 强转

### 6. continue 控制
- 跳过当前迭代，继续下一次循环
- 语法：`<!--{continue}-->`
- 只能在循环内使用（跳过迭代不改变空态判定——循环体已执行即非空态）

### 7. break 控制
- 跳出当前循环
- 语法：`<!--{break}-->`
- 只能在循环内使用（提前跳出不属于空态，不走 loop-else 分支）

### 8. 表达式支持
- **支持所有有效的 PHP 表达式**：只要表达式返回可遍历的数组或实现了 Traversable 接口的对象（Iterator / IteratorAggregate / Generator），都可以使用
- **函数调用**：`<!--{loop range(1, 10) AS $i}-->`
- **对象方法调用**：`<!--{loop $obj->getItems() AS $item}-->`
- **链式对象方法调用**：`<!--{loop $obj->$category->getItems() AS $item}-->`
- **数组访问**：`<!--{loop $category['items'] AS $item}-->`
- **对象属性访问**：`<!--{loop $obj->items AS $item}-->`
- **嵌套函数调用**：`<!--{loop array_merge($arr1, $arr2, range(1, 10)) AS $item}-->`
- **复杂表达式组合**：支持任意组合的 PHP 表达式

**重要说明**：模板引擎使用 `extractLoopExpression()` 方法提取表达式部分，然后原样传递给 PHP 的 `foreach` 语句。因此，**任何有效的 PHP 表达式都可以使用**，只要它返回可遍历的数组或实现了 Traversable 接口的对象。

## 三、使用示例

### 示例1: 基本循环
```html
<!--{loop $items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### 示例2: 带键值的循环
```html
<!--{loop $users $key => $user}-->
    <p>ID: {$key}, 姓名: {$user['name']}</p>
<!--{/loop}-->
```

### 示例3: 访问循环索引信息
```html
<!--{loop $items AS $item}-->
    <p>
        索引: {$_zpte_loop->index},
        迭代: {$_zpte_loop->iteration},
        总数: {$_zpte_loop->length},
        <!--{if $_zpte_loop->first}-->[第一个]<!--{/if}-->
        <!--{if $_zpte_loop->last}-->[最后一个]<!--{/if}-->
        {$item}
    </p>
<!--{/loop}-->
```

### 示例4: 交替样式（even/odd）
```html
<!--{loop $items AS $item}-->
    <div class="<!--{if $_zpte_loop->even}-->even<!--{else}-->odd<!--{/if}-->">
        {$_zpte_loop->iteration}. {$item}
    </div>
<!--{/loop}-->
```

### 示例5: 剩余次数
```html
<!--{loop $items AS $item}-->
    <p>
        {$item} (还剩 {$_zpte_loop->remaining} 项)
    </p>
<!--{/loop}-->
```

### 示例6: loop-else 分支
```html
<!--{loop $emptyArray AS $item}-->
    <p>{$item}</p>
<!--{loop-else}-->
    <p>数组为空</p>
<!--{/loop}-->
```

### 示例7: continue 控制
```html
<!--{loop $items AS $item}-->
    <!--{if $item == 'skip'}-->
        <!--{continue}-->
    <!--{/if}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### 示例8: 嵌套循环
```html
<!--{loop $categories AS $category}-->
    <h3>{$category['name']} (外层索引: {$_zpte_loop->index})</h3>
    <ul>
        <!--{loop $category['items'] AS $item}-->
            <li>
                外层索引: {$_zpte_loop->parent->index},
                内层索引: {$_zpte_loop->index},
                {$item['name']}
            </li>
        <!--{/loop}-->
    </ul>
<!--{/loop}-->
```

### 示例9: 函数调用
```html
<!--{loop range(1, 10) AS $i}-->
    <p>{$i}</p>
<!--{/loop}-->
```

### 示例10: break 控制
```html
<!--{loop $items AS $item}-->
    <!--{if $item == 'stop'}-->
        <!--{break}-->
    <!--{/if}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### 示例11: 多层嵌套（3层）
```html
<!--{loop $regions AS $region}-->
    <h2>{$region['name']} (第1层索引: {$_zpte_loop->index})</h2>
    <!--{loop $region['cities'] AS $city}-->
        <h3>{$city['name']} (第2层索引: {$_zpte_loop->index}, 父索引: {$_zpte_loop->parent->index})</h3>
        <ul>
            <!--{loop $city['districts'] AS $district}-->
                <li>
                    第1层: {$_zpte_loop->parent->parent->index},
                    第2层: {$_zpte_loop->parent->index},
                    第3层: {$_zpte_loop->index},
                    {$district['name']}
                </li>
            <!--{/loop}-->
        </ul>
    <!--{/loop}-->
<!--{/loop}-->
```

### 示例12: 循环中使用其他指令（if、switch）
```html
<!--{loop $items AS $item}-->
    <!--{if $_zpte_loop->first}-->
        <div class="first-item">第一个: {$item}</div>
    <!--{elseif $_zpte_loop->last}-->
        <div class="last-item">最后一个: {$item}</div>
    <!--{else}-->
        <div class="normal-item">{$item}</div>
    <!--{/if}-->
    
    <!--{switch $_zpte_loop->index}-->
        <!--{case 0}-->
            <span>索引为0</span>
        <!--{case 1}-->
            <span>索引为1</span>
        <!--{default}-->
            <span>其他索引</span>
    <!--{/switch}-->
<!--{/loop}-->
```

### 示例13: 数组访问表达式
```html
<!--{loop $categories AS $category}-->
    <h3>{$category['name']}</h3>
    <!--{loop $category['items'] AS $item}-->
        <p>{$item}</p>
    <!--{/loop}-->
<!--{/loop}-->
```

### 示例14: 对象属性访问和方法调用
```html
<!--{loop $obj->items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $obj->getItems() AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### 示例15: 复杂表达式
```html
<!--{loop array_merge($arr1, $arr2) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop array_filter($items, function($item) { return $item['active']; }) AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```

### 示例16: 链式对象方法调用
```html
<!--{loop $obj->$category->getItems() AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $data->getCategories()->getItems() AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```

### 示例17: 嵌套函数调用
```html
<!--{loop array_merge($arr1, $arr2, range(1, 10)) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop array_slice(array_filter($items, function($i) { return $i > 0; }), 0, 10) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```

### 示例18: 混合复杂表达式
```html
<!--{loop array_merge($obj->getItems(), $category['items'], range(1, 5)) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $obj->getData()->filter(function($item) { return $item['active']; })->toArray() AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```

### 示例19-25: 复杂表达式边界测试用例

以下测试用例用于验证模板引擎对复杂表达式的处理能力，包括各种边界情况：

#### 示例19: 深层嵌套函数调用
```html
<!--{loop array_slice(array_filter(array_map(function($x) { return $x * 2; }, range(1, 100)), function($x) { return $x > 10; }), 0, 10) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**说明**：测试多层嵌套的函数调用和匿名函数。

#### 示例20: 链式对象方法（多层）
```html
<!--{loop $obj->getData()->filter(function($item) { return $item['active']; })->map(function($item) { return $item['name']; })->toArray() AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**说明**：测试多层链式对象方法调用，包含匿名函数。

#### 示例21: 数组访问与对象方法混合
```html
<!--{loop $data['categories'][0]['items'] AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $obj->getCategories()['items'] AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->

<!--{loop $data[$key]['items'] AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**说明**：测试数组访问与对象方法、动态键名的混合使用。

#### 示例22: 字符串参数中包含括号
```html
<!--{loop array_filter($items, function($item) { return strpos($item['name'], '(') !== false; }) AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```
**说明**：测试字符串参数中包含括号的情况，确保括号匹配算法不会误判。

#### 示例23: 转义字符处理
```html
<!--{loop array_map(function($x) { return str_replace('\\', '/', $x); }, $paths) AS $path}-->
    <p>{$path}</p>
<!--{/loop}-->
```
**说明**：测试转义字符的处理，确保转义字符不会影响表达式提取。

#### 示例24: 复杂条件表达式
```html
<!--{loop array_filter($items, function($item) { return $item['status'] == 'active' && $item['count'] > 0 && !empty($item['tags']); }) AS $item}-->
    <p>{$item['name']}</p>
<!--{/loop}-->
```
**说明**：测试包含复杂条件判断的表达式。

#### 示例25: 混合所有复杂特性
```html
<!--{loop array_merge(
    $obj->getCategories()->filter(function($cat) { return $cat['active']; })->toArray(),
    array_map(function($item) { return $item['name']; }, $data['items']),
    range(1, 10)
) AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
```
**说明**：测试混合使用所有复杂特性（链式调用、匿名函数、数组访问、函数调用、多行格式）。

## 四、技术实现细节

### 1. 栈结构
- `$__zpte_loop_stack` - 循环对象栈（用于管理嵌套循环）

### 2. 代码生成结构
```php
// 数据源只求值一次并物化：数组原样；Traversable 转为键值对列表（对列表保序、重复键不丢）；
// 标量 / null 物化为空数组
$src = (<表达式>);
if (sizeof($pairs) > 0) {
    // 栈初始化（栈空时快照进入本编译单元时的 $_zpte_loop）
    // 创建循环对象并入栈
    foreach ($pairs as $k => $v) {
        // 还原真实键 / 值（数组直接取键值；Traversable 取对列表元素）
        // 更新循环信息
        // 设置全局 $_zpte_loop 变量
        // 循环体内容
    }
    // 出栈并恢复父循环
} else {
    // loop-else 分支体（未写 loop-else 时此分支为空）
}
```

> 实际产物的变量名带编译序列前缀（`$__zteL_src_<seq>__` 等），每个循环
> 实例独立——嵌套循环互不覆盖；上图为结构示意。

### 3. 循环对象结构
```php
$_zpte_loop = (object) array(
    'index' => 0,           // 当前索引（从0开始）
    'iteration' => 1,       // 当前迭代次数（从1开始）
    'length' => count($arr), // 数组总长度
    'first' => true,        // 是否为第一个元素
    'last' => false,        // 是否为最后一个元素
    'even' => true,         // 是否为偶数索引
    'odd' => false,         // 是否为奇数索引
    'remaining' => 9,        // 剩余迭代次数
    'parent' => $parentLoop, // 父循环对象（嵌套循环时）
);
```

## 五、变量作用域

### 1. 循环变量作用域
- 循环变量（如 `$item`、`$key`、`$value`）在循环体内有效
- 循环结束后，循环变量仍然保留最后一次迭代的值
- 嵌套循环中，内层循环可以访问外层循环的变量

### 2. $_zpte_loop 对象作用域
- `$_zpte_loop` 在循环体内有效
- 循环结束后，`$_zpte_loop` 会被清除或恢复为父循环对象
- 嵌套循环中，`$_zpte_loop` 始终指向当前循环对象

### 3. 示例
```html
<!--{loop $items AS $item}-->
    <p>{$item}</p>
<!--{/loop}-->
<!-- 循环结束后，$item 仍然可以访问，值为最后一次迭代的值 -->
<p>最后一项: {$item}</p>
```

## 六、已知问题和限制

### 1. 限制
- 循环数据源须为数组或实现了 Traversable 接口的对象；非数组且非 Traversable 的值（标量 / null）按空集合处理——不执行循环体，走 loop-else 分支
- `continue` 和 `break` 只能在循环内使用
- 表达式必须返回可遍历的数组或实现了 Traversable 接口的对象
- 表达式必须是有效的 PHP 语法，模板引擎会原样传递给 PHP 的 `foreach` 语句

### 2. 注意事项
- 循环变量在循环结束后仍然保留，注意避免变量污染
- 嵌套循环时，内层循环会覆盖外层循环的 `$_zpte_loop`，通过 `parent` 访问外层循环
- 使用 `break` 时，只会跳出当前循环，不会跳出外层循环
- 复杂表达式每次循环都会重新计算，如果计算成本高，建议在 PHP 代码中预先计算

### 3. 表达式边界情况处理
模板引擎的 `extractLoopExpression()` 方法使用括号匹配算法，能够正确处理以下边界情况：
- ✅ **嵌套括号**：支持任意深度的嵌套括号（圆括号和方括号）
- ✅ **字符串字面量**：正确处理字符串中的括号、引号等特殊字符
- ✅ **转义字符**：正确处理转义字符，不会影响表达式提取
- ✅ **多行表达式**：支持多行格式的表达式（如示例25）
- ✅ **动态属性**：支持 `$obj->$variable` 这种动态属性访问
- ✅ **混合语法**：支持数组访问、对象方法、函数调用的任意组合

**已知限制**：
- 表达式必须是有效的 PHP 语法
- 表达式必须返回可遍历的数组或实现了 Traversable 接口的对象
- 表达式语法错误（括号未闭合、非法记号等）在编译期即报「'loop' 指令参数无法解析」（六种格式均不匹配，含模板行号），不会等到运行时
