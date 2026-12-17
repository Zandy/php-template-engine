# Zpte 使用示例

> **注意**：本文档是示例目录的使用指南。完整的语法参考和 API 文档请查看根目录的 [README.md](../README.md)。

本目录包含 Zpte 模板引擎的各种使用示例和演示代码。

## 目录结构

```
examples/
├── README.md                    # 本文件
├── basic_usage.php              # 基础使用示例
├── loops_and_conditions.php     # 循环和条件语法示例
├── template_inheritance.php     # 模板包含示例
├── loop_complete_demo.php       # Loop 完整特性演示
├── switch_demo.php              # Switch 语句示例
├── switch_case_only.php         # Switch case 示例
├── switch_default_only.php      # Switch default 示例
├── lang_demo.php                # 语言包功能示例
├── include_once_demo.php        # include_once 功能示例
├── include_demo.php             # include 功能示例
├── foreach_demo.php            # foreach 循环示例
├── time_and_constants_demo.php  # 时间函数和 PHP 常量示例
├── template_comment_demo.php    # 模板注释示例
├── api_methods_demo.php         # API 方法示例
├── stream_defer_demo.php        # 流式渲染、defer 延迟组件与组件输出缓存示例
├── macros_demo.php              # 宏定义功能示例
├── fragment_cache_demo.php      # 模板片段缓存功能示例
├── debug_info_demo.php          # debug-info 调试信息插件示例
├── debug_bar_demo.php           # debug-bar 可视化调试栏示例（fail-closed 门禁）
├── dev_server_demo.php          # dev-server 本地开发服务器示例（指纹/探针/白名单）
├── map_demo.php                 # 模板使用图谱 CLI 示例（引用边/孤儿/dot 图）
├── validate_demo.php            # 结构诊断 CLI 示例（CI 门禁口径）
├── templates/                   # 模板文件目录
│   ├── basic.zpte.htm
│   ├── loops.zpte.htm
│   ├── header.zpte.htm
│   ├── footer.zpte.htm
│   ├── page.zpte.htm
│   ├── sidebar.zpte.htm
│   ├── switch_demo.zpte.htm
│   ├── switch_case_only.zpte.htm
│   ├── switch_default_only.zpte.htm
│   ├── lang_demo.zpte.htm
│   ├── include_once_demo.zpte.htm
│   ├── include_demo.zpte.htm
│   ├── foreach_demo.zpte.htm
│   ├── time_and_constants_demo.zpte.htm
│   ├── template_comment_demo.zpte.htm
│   ├── tools/                    # 模板 include 示例的辅助文件
│   │   └── helper.php            # include / include_once 目标
│   └── ...
├── tools/                       # 工具脚本
│   ├── checkzteloop.php        # 检查模板中 loop 语法的工具
│   └── helper.php              # 辅助函数示例
└── cache/                      # 缓存目录（自动生成）
```

> **模板后缀约定**：`templates/` 下示例统一使用 `.zpte.htm`（浏览器可直接以 HTML 预览 + 专属文件类型）；`.zpte` 适合纯 IDE 项目；旧 `.htm` 后缀仍完全兼容（`include` / `include_once` 的 `.php` 辅助文件保持 `.php` 后缀）。

## 关键示例索引

> 实时清单以 `ls examples/*.php` 为准；以下为新增能力对应示例。

| 示例 | 展示 |
|---|---|
| `set_default_escape_demo.php` | 全局默认转义 `setDefaultEscape('html')` / `|raw` 豁免 |
| `display_fence_demo.php` | 行首 ``` / ~~~ 展示上下文（栅栏内指令逐字输出） |
| `trans_icu_demo.php` | `trans` 的 ICU 六档复数（locale 属性） |
| `fragment_store_demo.php` | 片段缓存存储委托 `setFragmentCacheStore` |
| `template_with_demo.php` | `template ... with=[...] only` 传参与隔离 |
| `is_tests_demo.php` | is 测试 11 类型与链式组合 |
| `chained_test_syntax_demo.php` | 链式/双测试/单式语法矩阵 |
| `whitespace_control_demo.php` | `<!--{- -}-->` 空白控制 |
| `ondemand_plugins_demo.php` | 按需插件六件（pagination/asset/text/number/nav/seo） |
| `stream_defer_demo.php` | `Zpte::stream()` / `Zpte::outStream()`、`defer` 延迟组件与组件输出缓存（`cache`） |

## 快速开始

### 1. 基础使用示例

```bash
php examples/basic_usage.php
```

展示：
- 使用 `outString()` 返回 HTML 字符串
- 使用 `outCache()` 返回缓存文件路径
- 使用 `out()` 通用方法

### 2. 循环和条件语法示例

```bash
php examples/loops_and_conditions.php
```

展示：
- 各种循环语法（`loop`、`for`）
- 条件判断（`if`、`elseif`、`else`）
- 变量输出和表达式
- PHP 代码块

### 3. 模板包含示例

```bash
php examples/template_inheritance.php
```

展示：
- 使用 `<!--{template ...}-->` 包含其他模板
- 使用 `<!--{include ...}-->` 包含 PHP 文件
- 模板继承和组合

### 4. Loop 完整特性演示

```bash
php examples/loop_complete_demo.php
```

展示：
- 所有 loop 格式和特性
- 使用 `$_zpte_loop` 对象访问循环索引信息
- even/odd 交替样式
- remaining 剩余次数
- 嵌套循环和 parent 访问

### 5. Switch 语句示例

```bash
php examples/switch_demo.php
```

展示：
- 基本 switch 语句
- switch 支持表达式
- break-case 和 break-default（fall-through）
- continue 在循环中的使用

### 7. 语言包功能示例

```bash
php examples/lang_demo.php
```

展示：
- 使用 `{LANG key}` 输出语言包文本
- 语言包不存在时的处理

### 8. include_once 功能示例

```bash
php examples/include_once_demo.php
```

展示：
- 使用 `<!--{include_once ...}-->` 确保文件只被包含一次

### 9. include 功能示例

```bash
php examples/include_demo.php
```

展示：
- 使用 `<!--{include ...}-->` 包含 PHP 文件
- 与 `include_once` 的区别

### 10. foreach 循环示例

```bash
php examples/foreach_demo.php
```

展示：
- 使用 `<!--{foreach ...}-->` 循环语法
- `foreach-else` 空数组处理

### 11. 时间函数和 PHP 常量示例

```bash
php examples/time_and_constants_demo.php
```

展示：
- 使用 `{|time}` 输出时间戳（`{time}` 已弃用）
- 使用 `{|date:'Y-m-d H:i:s'}` 输出当前日期时间（`{now}` 已弃用）
- 使用 `{|date:'format'}` 输出格式化日期（`{date "format"}` 已弃用）
- 使用 `{CONSTANT_NAME}` 输出 PHP 常量

### 12. 模板注释示例

```bash
php examples/template_comment_demo.php
```

展示：
- 使用 `<!--{*...*}-->` 添加模板注释
- 模板注释在编译时会被移除，不会出现在最终输出中

### 13. API 方法示例

```bash
php examples/api_methods_demo.php
```

展示：
- `outString()` - 返回 HTML 字符串
- `outCache()` - 返回缓存文件路径
- `out()` - 通用方法，支持多种缓存模式
- `outHTML()` - 返回 HTML 文件路径或内容
- `outEval()` - 返回可 eval 的字符串

> 提示：流式入口 `Zpte::stream()` / `Zpte::outStream()`（静态专属，需加载 `component.php` 与 `component-defer.php`）的实际演示见下文第 22 节 `stream_defer_demo.php`。

### 14. 安全使用示例

```bash
php examples/security_demo.php
```

展示：
- 完全开放模式（默认，向后兼容）
- 白名单模式（推荐用于生产环境）
- 显式传递模式（最安全）
- `includeTemplate()` 方法的使用
- `getTemplateVars()` 辅助函数的使用
- 不同场景的安全建议

### 15. 函数和类方法内部使用示例

```bash
php examples/function_class_usage_demo.php
```

展示：
- 函数内部使用 `outString()`（推荐显式传递）
- 函数内部使用 `includeTemplate()`（推荐）
- 函数内部使用 `outCache()` + `getTemplateVars()`
- 类方法内部使用模板引擎
- 面向过程 vs 函数内部使用的对比
- 最佳实践建议

### 16. 宏定义功能示例

```bash
php examples/macros_demo.php
```

展示：
- 使用 `<!--{macro}-->` 定义可重复使用的代码块
- 使用 `<!--{call}-->` 调用宏定义
- 宏定义参数传递和默认值
- 宏定义在编译时处理，运行时零开销

### 17. 模板片段缓存功能示例

```bash
php examples/fragment_cache_demo.php
```

展示：
- 基本缓存功能（key, time）
- 条件缓存（if 属性）
- 缓存依赖（depends 属性）
- 缓存标签（tags 属性）
- 嵌套缓存支持
- 动态缓存键和时间
- 缓存管理 API（清除缓存、统计信息）

### 18. 模板测试（Tests）功能示例

```bash
php examples/template_tests_demo.php
```

展示：
- 使用 `is empty` / `is not empty` 检查变量是否为空
- 使用 `is null` / `is not null` 检查变量是否为 null
- 使用 `is array` / `is not array` 检查变量是否为数组
- 使用 `is object` / `is not object` 检查变量是否为对象
- 链式语法（`and`/`&&`, `or`/`||`）连接多个测试
- 与标准 PHP 表达式混合使用

### 19. 链式测试语法功能示例

```bash
php examples/chained_test_syntax_demo.php
```

展示：
- **显式指定变量的链式语法**：`$var1 is not empty and $var2 is empty and $var3 is not null`
- **省略变量的链式语法**：`$var is array and is not empty`（使用前面的变量）
- **混合使用**：`$var1 is not empty and $var2 is empty and $var3 is not null and is not empty`
- 支持 `and`/`&&` 和 `or`/`||` 连接符
- 支持数组访问：`$user["name"] is not empty and $user["email"] is empty`

### 20. debug-info 调试信息插件示例

```bash
php examples/debug_info_demo.php
```

展示：
- 基础调试信息（模板文件、目录、时间等）
- 完整调试信息（包括错误堆栈、变量、内存使用）
- 只显示变量信息
- 只显示错误堆栈
- 配置选项（tpl_debug, tpl_debug_full）
- 敏感变量自动过滤
- 数据长度自动截断

### 21. 自动 HTML 转义功能示例

```bash
php examples/auto_escape_demo.php
```

展示：
- `auto_escape` 配置的三种状态（true、false、不设置）
- 无过滤器变量输出（`{$var}`）
- 带过滤器变量输出（`{$var|upper}`）
- `raw` 过滤器禁用自动转义（`{$var|raw}`）
- 过滤器链与自动转义（`{$var|upper|escape}`、`{$var|upper|raw}`）

### 22. 流式渲染与组件延迟交付示例

```bash
php examples/stream_defer_demo.php
```

展示：
- `Zpte::stream()` 惰性生成器：首帧产出首屏骨架（含 `<!--zpte-defer:d...-->` 占位），后续帧产出 `defer` 组件 HTML
- `Zpte::outStream()` 回调式消费分块（`$onChunk` 为第 5 个参数）
- `component` 的 `cache="60"` 输出缓存：通过存储委托读写计数验证首次写入 1 次、再次渲染读命中且不再写入

> 注意：`stream()` / `outStream()` 为 `Zpte::` 静态专属方法（`ZpteEngine` 实例不提供），且需显式加载 `plugins/component.php` 与 `plugins/component-defer.php`。

## 主要 API

### outString()
返回填充数据后的 HTML 字符串（推荐）

```php
$engine = Zpte::engine(array('tplDir' => $tplDir, 'cacheDir' => $cacheDir));
$html = $engine->outString('template.zpte.htm', array('name' => 'World')); // 显式变量
echo $html;
```

### outCache()
返回编译后的缓存文件路径，然后 include

```php
$engine = Zpte::engine(array('tplDir' => $tplDir, 'cacheDir' => $cacheDir));
$cacheFile = $engine->outCache('template.zpte.htm');
include $cacheFile;
```

### stream() / outStream()
流式输出首屏骨架与 `defer` 组件分块（静态专属，需加载 `plugins/component.php` 与 `plugins/component-defer.php`）

```php
require_once 'plugins/component.php';
require_once 'plugins/component-defer.php';

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
Zpte::setSiteConf(array('tplDir' => $tplDir, 'tplBaseDir' => dirname(rtrim($tplDir, '/')) . '/', 'tplCacheBaseDir' => $cacheDir));
foreach (Zpte::stream('page.zpte.htm') as $chunk) {
    echo $chunk;
    flush();
}
```

### out()
通用输出方法，可指定输出模式

```php
$engine = Zpte::engine(array('tplDir' => $tplDir, 'cacheDir' => $cacheDir));
// 返回 HTML 内容
$html = $engine->out('template.zpte.htm', null, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

// 返回缓存文件路径
$cacheFile = $engine->out('template.zpte.htm', null, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);
```

## 模板语法

### 变量输出
```html
{$variable}
{$array['key']}
{$object->property}
```

### 循环
```html
<!--{loop $items as $item}-->
    <li>{$item}</li>
<!--{/loop}-->

<!--{loop $items $k $v}-->
    <p>{$k}: {$v}</p>
<!--{/loop}-->

<!--{loop $items AS $key => $value}-->
    <p>{$key}: {$value}</p>
<!--{/loop}-->

<!--{for $i = 0; $i < 10; $i++}-->
    <span>{$i}</span>
<!--{/for}-->

<!--{foreach $items as $item}-->
    <li>{$item}</li>
<!--{/foreach}-->
```

### 条件判断
```html
<!--{if $condition}-->
    <p>条件为真</p>
<!--{elseif $other}-->
    <p>其他条件</p>
<!--{else}-->
    <p>默认</p>
<!--{/if}-->
```

### 模板包含
```html
<!--{template header.zpte.htm}-->
<!--{include helper.php}-->
<!--{include_once helper.php}-->
```

### 表达式和 PHP 代码
```html
{echo date('Y-m-d H:i:s')}
<!--{php}-->
    // PHP 代码
<!--{/php}-->
<!--{set $var = 'value'}-->
```

### 时间函数
```html
{|time}             <!-- 输出当前时间戳（{time} 已弃用） -->
{|date:'Y-m-d H:i:s'}  <!-- 输出当前日期时间（{now} 已弃用） -->
{|date:'Y-m-d'}      <!-- 输出格式化日期（{date "Y-m-d"} 已弃用） -->
```

### PHP 常量
```html
{PHP_VERSION}       <!-- 输出 PHP 版本 -->
{CONSTANT_NAME}     <!-- 输出任何 PHP 常量（全大写+下划线） -->
```

### 语言包
```html
{LANG welcome}      <!-- 输出语言包中的文本 -->
```

### Switch 语句
```html
<!--{switch $value}-->
    <!--{case 1}-->
        <p>值为 1</p>
    <!--{break-case 2}-->
        <p>值为 2</p>
    <!--{break-default}-->
        <p>默认值</p>
    <!--{default}-->
        <p>其他默认值</p>
<!--{/switch}-->
```

**说明**：
- `switch` 和 `case` 支持表达式，如 `<!--{switch $x + 1}-->`、`<!--{case $y * 2}-->`
- `break-case` 用于 fall-through：break 后继续执行下一个 case
- `break-default` 用于 fall-through：break 后继续执行 default

### 循环的 else 分支
```html
<!--{loop $items as $item}-->
    <li>{$item}</li>
<!--{loop-else}-->
    <p>没有数据</p>
<!--{/loop}-->

<!--{foreach $items as $item}-->
    <li>{$item}</li>
<!--{foreach-else}-->
    <p>没有数据</p>
<!--{/foreach}-->

<!--{for $i = 0; $i < 10; $i++}-->
    <span>{$i}</span>
<!--{for-else}-->
    <p>没有数据</p>
<!--{/for}-->
```

## 工具脚本

### checkzteloop.php
检查模板目录中所有模板文件的 loop 语法使用情况。

**使用方法：**
1. 修改脚本中的 `$tplDir` 变量为你的模板目录
2. 运行脚本：`php examples/tools/checkzteloop.php`
3. 查看输出的 HTML 表格，了解各模板中 loop 语法的使用情况

## 注意事项

1. **缓存目录**：首次运行会自动创建 `cache/` 目录
2. **模板路径**：模板文件路径相对于 `$tplDir` 参数
3. **包含路径**：`<!--{template ...}-->` 和 `<!--{include ...}-->` 的路径相对于当前模板文件
4. **变量作用域**：模板中可以直接使用全局变量，或通过 `extract()` 传入变量
5. **分隔符规范**：
   - 逻辑控制语句（if, for, loop, template, include, php, set 等）使用 `<!--{ }-->`
   - 变量输出（变量、表达式、时间、常量等）使用 `{ }`
6. **安全提示**：`<!--{php}-->` 允许执行任意 PHP 代码，`<!--{set ...}-->` 是语法糖用于简化变量赋值（如 `<!--{set $var = 'value'}-->` 替代 `<!--{php}-->$var = 'value';<!--{/php}-->`），请确保模板来源可信

## 测试

运行单元测试：

```bash
# 基本功能测试
php test/BasicFeaturesTest.php

# Loop 功能测试
php test/LoopTest.php

# 语法检查测试
php test/CheckSyntaxTest.php

# 运行所有测试
php test/run_tests.sh
```

详细说明请参考 [test/README.md](../test/README.md)

## 更多信息

### v1.17.0 新增示例

```
├── trans_icu_demo.php           # trans ICU 完整复数示例（locale + CLDR 六档：ru）
├── set_default_escape_demo.php  # 默认输出转义开关示例（XSS 对比 + |raw 豁免）
├── fragment_store_demo.php      # 片段缓存存储委托示例（自定义存储三钩子）
├── display_fence_demo.php       # 展示上下文示例（栅栏内指令逐字/栅栏外照常执行）
```

```bash
php examples/trans_icu_demo.php          # ru 复数档位 n=1..6 实跑矩阵
php examples/set_default_escape_demo.php # XSS 载荷三态对比（关闭/开启/|raw）
php examples/fragment_store_demo.php     # 自定义存储两渲染（命中时间戳不变）
php examples/display_fence_demo.php      # 栅栏内逐字/栅栏外照常执行自检
```

- **完整语法参考**：查看根目录的 [README.md](../README.md) 了解所有语法和功能
- **API 文档**：根目录 README.md 包含完整的 API 参考
- **项目主页**：查看根目录 README.md 了解项目特性和快速开始
- **测试文档**：查看 [test/README.md](../test/README.md) 了解测试说明

