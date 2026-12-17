# Zpte 插件目录

本目录包含 Zpte 的内置插件和用户自定义插件。

## 目录结构

```
plugins/
├── README.md              # 本文件
├── builtin.php            # 内置插件集合（require 即全量加载）
├── filters.php            # 过滤器集合（29 个）
├── template-inheritance.php  # 模板继承（extends/block/parent）
├── macros.php             # 宏定义（macro/call）
├── fragment-cache.php     # 片段缓存（cache）
├── component.php          # 组件与槽（component/slot/embed，含组件输出缓存 cache/cache-key/cache-tags）
├── custom-loop.php        # 自定义循环指令插件示例
├── when-directive.php     # when/else-when/end-when 指令插件示例
├── date-format.php        # 日期格式化指令插件示例
├── debug-info.php         # 调试信息指令插件
├── skeleton.php           # 插件开发骨架（三扩展点示例）
│
│   ── 按需插件（不进 builtin 自动加载链，
│      需显式 require_once 'plugins/<名>.php'）──
├── component-defer.php    # 组件延迟交付（defer，配合 Zpte::stream / outStream）
├── debug-bar.php          # 可视化调试栏插件（fail-closed 门禁）
├── pagination.php         # 分页链接 HTML（page_links 过滤器）
├── asset.php              # 资源版本号指纹（asset 过滤器）
├── text.php               # 文本增强（slug/excerpt/mask 过滤器）
├── number.php             # 数字人性化（filesize/money/percent 过滤器）
├── nav.php                # 导航/URL（nav_active/query_merge 过滤器）
└── seo.php                # SEO（seo_meta/seo_og/seo_jsonld 指令）
```

## 使用方式

### 方式 1：自动加载内置插件（推荐）

```php
require_once 'Template.php';
require_once 'plugins/builtin.php';  // 加载所有内置插件
```

### 方式 2：选择性加载插件

```php
require_once 'Template.php';
require_once 'plugins/custom-loop.php';  // 只加载 custom-loop 插件
require_once 'plugins/when-directive.php';  // 只加载 when 指令插件
```

### 方式 3：在应用初始化时加载

```php
// 在应用的 bootstrap 文件中
require_once 'Template.php';
Zpte::loadBuiltinPlugins();  // 自动加载内置插件
```

## 内置插件说明

内置插件位于 `builtin.php`，包含以下插件：

### 指令插件

1. **custom-loop** - 自定义循环指令（示例）
2. **when/else-when/end-when** - 自定义条件指令（示例）
3. **date-format** - 日期格式化指令（示例）
4. **template-inheritance** - 模板继承功能
   - `extends` - 声明继承关系
   - `block` - 定义可覆盖的内容块
   - `parent` - 调用父模板的块内容
   - 支持 `append` 和 `prepend` 模式
   - 支持多层继承和嵌套 block
5. **macros** - 宏定义功能
   - `macro` - 定义可重复使用的代码块
   - `call` - 调用宏
   - 支持参数传递（字符串字面量和变量）
   - 支持默认参数值
6. **debug-info** - 调试信息指令（示例）
7. **component** - 组件与槽（`component` / `slot` / `embed`）
   - `props` 契约：默认值、类型白名单、必填校验
   - `with=[...]` 表达式传参；组件输出缓存 `cache="秒数"` / `cache-key` / `cache-tags`（纯静态组件体约束）

### 函数插件（过滤器）

5. **filters** - 常用过滤器集合，包含：
   - `upper` - 转换为大写：`{$var|upper}`
   - `lower` - 转换为小写：`{$var|lower}`
   - `escape` - HTML 转义：`{$var|escape}`（**推荐用于用户输入，防止 XSS 攻击**）
   - `truncate` - 截断字符串：`{$var|truncate:50}`
   - `default` - 默认值：`{$var|default:'N/A'}`
   - `nl2br` - 换行符转换为 `<br>`：`{$var|nl2br}`
   - `date` - 日期格式化：`{$timestamp|date:'Y-m-d'}`

**转义策略说明**：
- **默认行为**：不转义（保持向后兼容）
- **转义方式**：需要转义时手动添加 `|escape` 修饰符
- **使用场景**：
  - ✅ **用户输入必须转义**：`{$userInput|escape}`
  - ✅ **系统内容可不转义**：`{$systemContent}`
- 📖 更多安全建议请参考 [安全指南](../docs/security.md#html-转义和-xss-防护)

## 按需插件

以下插件不进入 `builtin.php` 自动加载链，需显式 `require_once 'plugins/<名>.php'`：

- **component-defer** - 组件延迟交付（`defer` / `defer="append|script|event|esi"`），配合静态入口 `Zpte::stream()` / `Zpte::outStream()` 先产出首屏骨架、再按序产出分块
- **debug-bar** - 可视化调试栏（fail-closed 门禁）
- **pagination / asset / text / number / nav / seo** - 六件按需功能插件（见 [按需插件示例](../examples/ondemand_plugins_demo.php)）

## 开发自定义插件

参考 `examples/plugin_demo.php` 和 `examples/plugin_advanced_demo.php` 中的示例。

### 指令插件

插件文件应该：
1. 检查 `Zpte` 类是否已加载
2. 使用 `Zpte::registerDirective()` 注册插件
3. 包含详细的注释说明

示例：

```php
<?php
/**
 * 自定义指令插件示例
 */

if (!class_exists('Zpte')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册指令插件
Zpte::registerDirective('my-directive', function($content, $params, $context) {
    $EOB = $context['EOB'];
    // 插件实现；发射段须经 staticIslandClose/staticIslandOpen（四产物形态
    // 自适应：heredoc/nowdoc=岛终止重开，quote=闭合/重开单引号串，
    // native=进入/退出 PHP 岛）——禁止用 getHeredocStart/getHeredocEnd
    //（quote 形态返回空串，替换的 PHP 会落进字符串字面量损坏产物）
    return Zpte::staticIslandClose($EOB)
        . "// 自定义逻辑\r\n"
        . Zpte::staticIslandOpen($EOB) . $content . Zpte::staticIslandClose($EOB)
        . Zpte::staticIslandOpen($EOB);
}, 'after');
```

### 函数插件（过滤器）

函数插件用于处理变量输出，语法：`{$var|function}` 或 `{$var|function:param}`

示例：

```php
<?php
/**
 * 自定义函数插件示例
 */

if (!class_exists('Zpte')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册函数插件
Zpte::registerFunction('upper', function($value, $params = '') {
    // $value: 变量表达式，如 '$var' 或 '$arr[\"key\"]'
    // $params: 函数参数，如 '50'
    return "strtoupper($value)"; // 返回 PHP 表达式
}, 'after');
```

使用：
```html
<!-- 模板中 -->
{$name|upper}                    <!-- 单个过滤器 -->
{$text|truncate:50}             <!-- 带参数的过滤器 -->
{$var|upper|escape}                <!-- 过滤器链（两个过滤器） -->
{$var|truncate:10|upper|escape}    <!-- 过滤器链（带参数） -->
{$var|truncate:"10|20"|escape}     <!-- 过滤器链（引号参数，参数包含 |） -->
{$var|truncate:'10|20'|escape}     <!-- 过滤器链（单引号参数） -->
```

会被转换为：
```php
echo strtoupper($name);
echo substr($text, 0, 50);
echo htmlspecialchars(strtoupper($var), ENT_QUOTES, 'UTF-8');
echo htmlspecialchars(strtoupper(substr($var, 0, 10)), ENT_QUOTES, 'UTF-8');
```

**过滤器链说明**：
- 支持多个过滤器串联：`{$var|filter1|filter2|filter3}`
- 过滤器从左到右依次执行
- 每个过滤器的输出作为下一个过滤器的输入
- 支持带参数的过滤器：`{$var|truncate:50|escape}`
- 支持引号参数（参数中包含 `|` 字符时使用）：
  ```html
  {$var|truncate:"10|20"|escape}    <!-- 双引号：参数为 "10|20" -->
  {$var|truncate:'10|20'|escape}    <!-- 单引号：参数为 '10|20' -->
  {$var|truncate:10|escape}         <!-- 无引号：参数为 10（向后兼容） -->
  ```
  
  **说明**：
  - 当过滤器参数中包含 `|` 字符时，必须使用引号包裹参数
  - 支持单引号和双引号
  - 引号会自动移除，参数值传递给过滤器处理器
  - 支持转义的引号：`{$var|filter:"param\"value"|escape}`