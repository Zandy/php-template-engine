# Zandy PHP Template Engine（Zandy_Template）

[![CI](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml/badge.svg)](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/zandy/php-template-engine.svg)](https://packagist.org/packages/zandy/php-template-engine)
[![PHP 5.6 to 8.6](https://img.shields.io/badge/PHP-5.6%20to%208.6-blue.svg)](#)


[English](README.en.md) | 中文

Zandy PHP Template Engine 是编译型 PHP 模板引擎（PHP 5.6-8.6 单文件零依赖）：变量直接使用原生 PHP 变量，毫无学习成本；模板是纯 HTML 超集（HTML 注释定界逻辑），浏览器可直接预览未编译模板；运行速度快，开发效率高。

## 目录

- [快速开始](#快速开始)
- [主要特性](#主要特性)
- [基本使用](#基本使用)
- [主要 API](#主要-api)
- [安全提示](#安全提示)
- [从 v1.18 升级到 v1.19](#从-v118-升级到-v119)
- [文档](#文档)
- [示例代码](#示例代码)
- [测试](#测试)
- [许可证](#许可证)

## 快速开始

### 安装

> **Packagist**：已发布——`composer require zandy/php-template-engine` 即可。
> 需要未发布的最新提交时，可临时用 VCS 仓库直装：
>
> ```json
> {
>   "repositories": [{ "type": "vcs", "url": "https://github.com/Zandy/php-template-engine" }],
>   "require": { "zandy/php-template-engine": "^v1.17" }
> }
> ```

#### 方式1：使用 Composer（推荐）

```bash
composer require zandy/php-template-engine
```

**注意**：
- Composer 2.x 本身要求 PHP 7.2.5+，如果您的项目使用 PHP 5.6 - 7.2.4，请使用 Composer 1.x 或手动安装方式
- 模板引擎本身支持 PHP 5.6 - 8.6
- **插件加载差异**：Composer 安装时，`autoload.files` 会自动加载全部内置插件
  （模板继承、宏、片段缓存、filters、debug-info 等）——这些插件**总是启用**；
  手动安装只加载 `Template.php`，需自行 `require_once` 所需插件文件。
  同一模板在两种安装方式下行为可能不同（如 `<!--{extends}-->` 在 Composer
  安装下被继承插件处理，手动安装未加载继承插件时按未知指令原样保留）

#### 方式2：手动安装

1. 下载 `Template.php` 文件
2. 在代码中 `require_once 'Template.php'`
3. 如需使用插件，手动 `require_once` 相应的插件文件

### 基本使用

```php
// 如果使用 Composer
require_once 'vendor/autoload.php';

// 如果手动安装
require_once 'Template.php';

// 实例化 API（推荐；短别名 Zpte = Zandy_Template_Engine，全局唯一入口、无 $GLOBALS）
$engine = Zpte::engine(array(
    'tplBaseDir' => '/path/to/templates/base',
    'tplCacheBaseDir' => '/path/to/cache',           // 缓存基础目录（HTML 缓存缺省也写入此目录；带不带尾斜杠均可）
    'cacheHTMLDir' => '/path/to/cache/html',         // 可选：HTML 缓存专用目录，未配置时回退到 tplCacheBaseDir
    'tplDir' => '/path/to/templates',
));

// 返回填充数据后的纯 HTML 字符串
echo $engine->outString('goods.htm', array('name' => 'ZPTE'));

// 运行中调整（如错误文案语言、异常模式）
$engine->setConfig('tpl_error_lang', 'en');

// 安全默认（生产推荐）：全部输出点默认 HTML 转义，模板忘写 |escape 时兜底防 XSS
// （需显式原样输出的点用 {$var|raw} 显式豁免；存量模板可用转义审计盘点）
$engine->setConfig('tpl_default_escape', 'html');
```

```bash
# 转义审计：盘点模板中无转义声明的输出点（信息性报告，CI 可集成）
php scripts/validate.php ./templates --audit
```

### 配置要求

实例 API 在构造参数里给全 `tplDir` / `tplCacheBaseDir` 即可（如上）——
零 `$GLOBALS`。静态 API（`Zandy_Template::outString` + `$GLOBALS['siteConf']`）
保留双轨（移除时机另行公告），迁移期写法见 [docs/usage.md](docs/usage.md)「变量传递方式」。

## 主要特性

- ✅ **编译型模板**，性能优异（并发编译锁 + 部署期预编译 CLI）
- ✅ **使用原生 PHP 变量**，零学习成本（表达式直通 PHP）
- ✅ **支持完整的 PHP 语法**
- ✅ **自动缓存管理**
- ✅ **路径安全验证**
- ✅ **自动循环信息对象**，通过 `$_zte_loop` 对象访问循环索引信息
- ✅ **变量作用域隔离**，避免变量污染（template with=/only 传参）
- ✅ **插件系统**，支持自定义指令和函数插件（扩展协议 v1.0 + 按需插件六件）
- ✅ **模板继承**，支持 extends、block、parent 等语法
- ✅ **宏定义**，支持定义可重复使用的代码块
- ✅ **片段缓存**，支持模板片段缓存，提高性能（存储可外置委托：`setFragmentCacheStore` 接任意后端）
- ✅ **is 测试语法**（11 类型：empty/null/array/object/int/string/bool/float/numeric/callable/scalar）与 29 个内置过滤器，支持 and/or 链式与交错组合
- ✅ **展示上下文**（行首 ``` / ~~~ 代码栅栏：栅栏内指令逐字输出不执行——文档类模板内嵌语法示例免 literal 包裹）
- ✅ **i18n 复数化**（trans 指令 + 命名占位符；`locale` 属性启用 ICU 六档复数 zero/one/two/few/many/other）
- ✅ **空白控制修饰符**（`<!--{- -}-->`）
- ✅ **定界符任意可配置**（4 个常量 require 前预定义覆盖——方括号/花括号/`[% %]` 等任意合理组合，词法自动消歧，见 docs/syntax.md「定界符配置」）
- ✅ **运行时沙箱策略**（函数/方法/属性/静态四级白名单）
- ✅ **默认转义开关**（`setDefaultEscape`——站点级输出转义策略）
- ✅ **行号级结构诊断**（编译期拦截嵌套错误；validateDetailed 结构化诊断带错误码/建议/片段）
- ✅ **错误体系现代化**：诊断码 ZPTE101-107（legacy_code 过渡）/ 错误文案中英双语（`tpl_error_lang`）/ 异常模式（`tpl_error_mode` → `Zandy_Template_Error` 进程内可捕获）
- ✅ **运行时错误模板行映射**（tpl_error_map）+ **批量诊断 CLI**（scripts/validate.php，CI 闸门）
- ✅ **实例化 API**（`Zandy_Template_Engine`，与静态 API 双轨）——品牌门面 **`Zpte::engine(...)`** 创建实例，**`Zpte::validate(...)`** 等静态诊断直达
- ✅ **AI 友好**：llms.txt / llms-full.txt / 可执行语法表（DocAsTest）
- ✅ **兼容 PHP 5.6 - PHP 8.6**

## 基本使用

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

<!--{for $i = 0; $i < 10; $i++}-->
    <span>{$i}</span>
<!--{/for}-->
```

### 条件判断

```html
<!--{if $condition}-->
    <p>条件为真</p>
<!--{elseif $other > 100}-->
    <p>其他条件</p>
<!--{else}-->
    <p>默认</p>
<!--{/if}-->
```

### 模板包含

```html
<!--{template header.htm}-->
<!--{template ../common/footer.htm}-->
```

**更多语法**：查看 [完整语法参考](docs/syntax.md)

## 主要 API

### outString()

返回填充数据后的 HTML 字符串（推荐）

```php
// 基本用法
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
echo $html;

// 显式传递变量（更安全）
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### includeTemplate()

安全地 include 模板文件（推荐用于 outCache 方式）

```php
// 显式传递变量（推荐）
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);
```

### outCache()

返回编译后的缓存文件路径

```php
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
include $cacheFile;
```

**完整 API 文档**：查看 [API 参考](docs/api.md)

## 安全提示

### 变量访问安全

⚠️ **重要**：默认情况下，模板可以访问所有全局变量，包括系统变量和配置信息。

**安全建议**：
- **开发环境**：可以使用完全开放模式（默认），方便调试
- **生产环境**：推荐使用白名单模式或显式传递模式
- **高安全要求**：使用显式传递模式，完全控制变量访问

**配置示例**：
```php
// 生产环境推荐配置
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];
```

### 代码执行安全

⚠️ **重要**：以下语法允许执行 PHP 代码，请确保模板来源可信：

- `<!--{php}-->...<!--{/php}-->` - 执行任意 PHP 代码
- `<!--{set ...}-->` - 设置变量（语法糖，用于简化变量赋值，如 `<!--{set $var = 'value'}-->` 替代 `<!--{php}-->$var = 'value';<!--{/php}-->`）
- `<!--{include ...}-->` - 包含 PHP 文件

**详细安全指南**：查看 [安全指南](docs/security.md)

## 从 v1.18 升级到 v1.19

v1.19 引入两处**行为变更**（其余新语法均为增量、向后兼容）：

### 1. for-else 语义修正：循环结束标记 → 空态分支

v1.18 及以前 `<!--{for-else}-->` 是「循环结束标记」（循环跑完输出一次）；
v1.19 起修正为**空态分支**（仅循环零次迭代时输出），与
`loop-else` / `foreach-else` 统一。

```html
<!--  v1.18 写法：汇总/收尾文案放在 for-else  -->
<!--{for $i = 0; $i < count($list); $i++}-->{$list[$i]}<!--{for-else}-->共 N 条<!--{/for}-->

<!--  v1.19 迁移：收尾文案移到 /for 之后；for-else 只留空态 -->
<!--{for $i = 0; $i < count($list); $i++}-->{$list[$i]}<!--{for-else}-->暂无数据<!--{/for}-->共 N 条
```

- 提前跳出（`<!--{break}-->`）在 v1.19 不走 else 体（已迭代即非空态）；
  v1.18 的「循环结束标记」语义依赖者请把内容移到 `<!--{/for}-->` 之后。
- 详见 [Loop 指令](docs/loop.md)。

### 2. `{|` 成为语法标记：字面 `{|` 需包 literal

v1.19 新增 `{|函数[:参数]|过滤器}` 函数输出语法——`{` 后紧跟 `|` 被识别为
语法标记。模板里**字面**的 `{|`（MediaWiki 表格、JS/CSS 片段等）升级后
会编译报错，需包 `literal`：

```html
<!--  v1.18：原样输出 -->
{| class="wikitable"

<!--  v1.19：字面 {| 包 literal -->
<!--{literal}-->{| class="wikitable"<!--{/literal}-->
```

- 代码栅栏（行首 ``` / ~~~）内的 `{|` 与编译口径一致，原样输出无需处理。
- `scripts/validate.php --audit` 可批量盘点模板输出点；`validate` 结构
  诊断会指出每一处字面 `{|` 的编译错误位置。

### 弃用（本版本仍可用，下个大版本移除）

`{time}` / `{now}` / `{date "格式"}` / `{CONST_NAME}` 四个输出形态标记弃用，
编译期经 `getDeprecations()` 通道通知——请迁移到 `{|time}` / `{|date:'格式'}`
/ `{|constant:'NAME'}` 函数输出形态（详见 [语法参考](docs/syntax.md)）。

## 文档

- [使用指南](docs/usage.md) - 详细的使用说明和最佳实践
- [API 参考](docs/api.md) - 完整的 API 文档
- [语法参考](docs/syntax.md) - 完整的模板语法
- [语法速查表](docs/cheatsheet.md) - 一页速查（[English](docs/cheatsheet.en.md)）
- [Loop 指令](docs/loop.md) - 六种格式、元数据与边界
- [扩展协议](docs/extensions.md) - 插件开发契约 v1.0
- [安全指南](docs/security.md) - 安全使用指南
- [性能优化](docs/performance.md) - 缓存、预编译与编译锁
- [编辑器支持](docs/editor.md) - LSP 中心架构的 IDE 生态（VSCode/JetBrains/Neovim/Zed）
- [版本矩阵](docs/versions.md) - 引擎 / LSP / 各编辑器 / 缓存适配版本对照
- [AI 助手 skill](skills/zpte-templates.md) - 安装到 AI 编码助手（[English](skills/zpte-templates.en.md)）
- [示例代码](examples/README.md) - 使用示例

## 生态集成

| 集成 | 仓库 |
|---|---|
| 框架桥（PHP 框架的视图/渲染接入） | 见 [GitHub 组织仓库](https://github.com/Zandy)（`zpte-*` 桥接仓） |
| PSR-16 渲染/片段缓存 | [zpte-cache-psr16](https://github.com/Zandy/zpte-cache-psr16) |
| 语义后端（LSP） | [zpte-language-server](https://github.com/Zandy/zpte-language-server) |
| VSCode | [zpte-vscode](https://github.com/Zandy/zpte-vscode) |
| JetBrains | [zpte-jetbrains](https://github.com/Zandy/zpte-jetbrains) |
| Zed | [zpte-zed](https://github.com/Zandy/zpte-zed) |
| Vim / Neovim | [zpte-vim](https://github.com/Zandy/zpte-vim) |
| OpenIDEA | [zpte-openidea](https://github.com/Zandy/zpte-openidea) |

## 示例代码

查看 `examples/` 目录获取更多使用示例：

- `examples/basic_usage.php` - 基础使用示例
- `examples/security_demo.php` - 安全使用示例（变量传递方式）
- `examples/function_class_usage_demo.php` - 函数和类方法内部使用示例
- `examples/loops_and_conditions.php` - 循环和条件语法示例
- `examples/loop_complete_demo.php` - Loop 完整特性演示（包含所有格式和特性）
- `examples/switch_demo.php` - Switch 语句示例

**完整示例列表**：查看 [examples/README.md](examples/README.md)

## 测试

```bash
# 全量套件（57 个套件 / 1,500+ 断言；逐套件聚合退出码）
bash test/run_tests.sh

# 单个套件
php test/BasicFeaturesTest.php

# 发布前穷举门（7 类可嵌套指令 × 深度 1–5，19,607 模板）
# tag 推送时 release workflow 自动跑该门禁
php scripts/exhaustive-gate.php 8
```

详细说明请参考 [test/README.md](test/README.md)

## 许可证

本引擎采用 [MIT License](LICENSE) 发布。
