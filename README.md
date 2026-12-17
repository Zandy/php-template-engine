English | [中文](#zpte--zandy-php-template-engine-1)

# ZPTE — Zandy PHP Template Engine

[![CI](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml/badge.svg)](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/zandy/php-template-engine.svg)](https://packagist.org/packages/zandy/php-template-engine)
[![PHP 5.6 to 8.6](https://img.shields.io/badge/PHP-5.6%20to%208.6-blue.svg)](#)


Zandy PHP Template Engine is a compiled PHP template engine (single file, zero dependencies, PHP 5.6-8.6): variables are native PHP variables with zero learning cost; templates are a pure HTML superset (logic delimited by HTML comments), so uncompiled templates preview directly in the browser; fast at runtime, efficient to develop with.

## Contents

- [Quick Start](#quick-start)
- [Key Features](#key-features)
- [Basic Usage](#basic-usage)
- [Main API](#main-api)
- [Security Notes](#security-notes)
- [Documentation](#documentation)
- [Examples](#examples)
- [Testing](#testing)
- [License](#license)

## Quick Start

### Installation

#### Option 1: Composer (recommended)

> **Packagist**: published — `composer require zandy/php-template-engine`.

```bash
composer require zandy/php-template-engine
```

**Note**:
- Composer 2.x itself requires PHP 7.2.5+. For projects on PHP 5.6 - 7.2.4, use Composer 1.x or install manually
- The engine itself supports PHP 5.6 - 8.6
- **Plugin loading difference**: with Composer, `autoload.files` loads all bundled
  plugins (template inheritance, macros, fragment cache, filters, debug-info, etc.) —
  they are **always enabled**; a manual install loads only `Template.php` and you must
  `require_once` the plugin files you need. The same template may behave differently
  under the two installation methods (e.g. `<!--{extends}-->` is processed by the
  inheritance plugin under Composer, but preserved verbatim as an unknown directive
  when the plugin is not loaded manually)

#### Option 2: Manual

1. Download `Template.php`
2. `require_once 'Template.php'` in your code
3. To use plugins, `require_once` the corresponding plugin files

### Basic Usage

```php
// With Composer
require_once 'vendor/autoload.php';

// Manual installation
require_once 'Template.php';

// Instance API (recommended; `Zpte` is the engine's static facade — single entry, no $GLOBALS)
$engine = Zpte::engine(array(
    'tplBaseDir' => '/path/to/templates/base',
    'tplCacheBaseDir' => '/path/to/cache',           // cache base dir (HTML cache also writes here by default; trailing slash optional)
    'cacheHTMLDir' => '/path/to/cache/html',         // optional: dedicated HTML cache dir, falls back to tplCacheBaseDir
    'tplDir' => '/path/to/templates',
));

// Return rendered HTML as a string
echo $engine->outString('goods.zpte.htm', array('name' => 'ZPTE'));

// Runtime adjustments (e.g. error language, exception mode)
$engine->setConfig('tpl_error_lang', 'en');
```

> **Template suffix**: New templates and examples recommend `.zpte.htm` (direct browser HTML preview + dedicated editor file type); `.zpte` suits IDE-only projects. Legacy `.htm` remains fully compatible. Native pure-`.zpte` rendering and CLI scanning are supported since v1.22.1 — on earlier versions use `.zpte.htm` or `.htm`. See [Editor Support](docs/editor.md).

### Configuration

The instance API just needs `tplDir` / `tplCacheBaseDir` in the constructor options (as
above) — zero `$GLOBALS`. The static API (`Zpte::outString` +
`$GLOBALS['siteConf']`) remains dual-tracked (removal timing TBA); migration-period usage is
documented in [docs/usage.md](docs/usage.md).

```php
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => '/path/to/templates/base',      // template base directory
    'tplCacheBaseDir' => '/path/to/cache',          // cache base directory
    'tplDir' => '/path/to/templates',               // current template directory
);
```

## Key Features

- ✅ **Compiled templates** — high performance (concurrent compile lock + deploy-time precompile CLI)
- ✅ **Native PHP variables** — zero learning cost (expressions are pass-through PHP)
- ✅ **Full PHP syntax support**
- ✅ **Automatic cache management**
- ✅ **Path safety validation**
- ✅ **Automatic loop metadata** via the `$_zpte_loop` object
- ✅ **Variable scope isolation** (template with=/only parameter passing)
- ✅ **Plugin system** — custom directives and function plugins (Extension Protocol v1.0 + six on-demand plugins)
- ✅ **Template inheritance** — extends / block / parent
- ✅ **Macros** — reusable template blocks
- ✅ **Fragment cache** — per-block caching for performance (storage delegable via `setFragmentCacheStore` to any backend)
- ✅ **Component output cache** — `cache` / `cache-key` / `cache-tags` on `component` / `embed` (pure static component bodies, multi-dimensional keys, cache hits skip skeleton execution)
- ✅ **Streaming & deferred rendering** — `Zpte::stream()` / `Zpte::outStream()` yield the first-screen skeleton before streaming `defer` component chunks via the opt-in `plugins/component-defer.php` (`append` / `script` / `event` SSE / `esi`)
- ✅ **is-test syntax** (11 types: empty/null/array/object/int/string/bool/float/numeric/callable/scalar) and 29 built-in filters, with and/or chains and interleaved combinations
- ✅ **Display context** (line-leading ``` / ~~~ code fences: directives inside fences are output verbatim without executing — embed syntax examples in documentation-style templates without literal wrapping)
- ✅ **i18n pluralization** (trans directive + named placeholders; the `locale` attribute switches to ICU six-category plurals zero/one/two/few/many/other)
- ✅ **Default output escaping** (`setDefaultEscape('html')` — every output form escapes by default, `|raw` exempts per output)
- ✅ **Whitespace control modifiers** (`<!--{- -}-->`)
- ✅ **Fully configurable delimiters** (pre-define 4 constants before requiring the engine — square brackets, braces, `[% %]`, any reasonable combination with automatic lexical disambiguation; see "Delimiter Configuration" in docs/syntax.en.md)
- ✅ **Runtime sandbox policy** (four-level whitelists: functions/methods/properties/static calls)
- ✅ **Line-level structural diagnostics** (validateDetailed: error codes + fix suggestions + source snippets)
- ✅ **Runtime error → template line mapping** (tpl_error_map) + **batch diagnostics CLI** (scripts/validate.php, CI gate)
- ✅ **Instantiated API** (`ZpteEngine`, alongside the static API)
- ✅ **AI-friendly**: llms.txt / llms-full.txt / executable syntax spec (DocAsTest)
- ✅ **PHP 5.6 - 8.6 compatible**

## Basic Usage

### Variable Output

```html
{$variable}
{$array['key']}
{$object->property}
```

### Loops

```html
<!--{loop $items as $item}-->
    <li>{$item}</li>
<!--{/loop}-->

<!--{for $i = 0; $i < 10; $i++}-->
    <span>{$i}</span>
<!--{/for}-->
```

### Conditionals

```html
<!--{if $condition}-->
    <p>condition true</p>
<!--{elseif $other > 100}-->
    <p>other condition</p>
<!--{else}-->
    <p>default</p>
<!--{/if}-->
```

### Template Inclusion

```html
<!--{template header.zpte.htm}-->
<!--{template ../common/footer.zpte.htm}-->
```

**Full syntax**: see the [Syntax Reference](docs/syntax.md)

## Main API

### outString()

Return the rendered HTML string (recommended)

```php
// Basic
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
echo $html;

// Explicit variables (safer)
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### includeTemplate()

Safely include a template file (recommended with outCache)

```php
// Explicit variables (recommended)
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);
```

### outCache()

Return the compiled cache file path

```php
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
include $cacheFile;
```

### stream() / outStream()

Stream first-screen HTML immediately, then emit `defer` component chunks (requires `plugins/component.php` and `plugins/component-defer.php`; static-only API):

```php
require_once 'plugins/component.php';
require_once 'plugins/component-defer.php';

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
Zpte::setSiteConf([
    'tplDir' => $tplDir,
    'tplBaseDir' => dirname(rtrim($tplDir, '/')) . '/',
    'tplCacheBaseDir' => $cacheDir,
]);

// Lazy Generator: first yield is the skeleton, later yields are deferred chunks
foreach (Zpte::stream('page.zpte.htm', $tplDir, $cacheDir) as $chunk) {
    echo $chunk;
    flush();
}

// Or consume via callback ($onChunk is the 5th parameter)
Zpte::outStream('page.zpte.htm', $tplDir, $cacheDir, null, function ($chunk) {
    echo $chunk;
    flush();
});
```

**Full API documentation**: see the [API Reference](docs/api.md)

## Security Notes

### Variable Access

⚠️ **Important**: by default templates can access all global variables, including system and configuration data.

**Recommendations**:
- **Development**: fully-open mode (default) is convenient for debugging
- **Production**: use whitelist mode or explicit-passing mode
- **High-security requirements**: explicit-passing mode for full control

**Example configuration**:
```php
// Recommended for production
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];
```

### Code Execution

⚠️ **Important**: the following syntax executes PHP code — ensure templates come from trusted sources:

- `<!--{php}-->...<!--{/php}-->` — executes arbitrary PHP code
- `<!--{set ...}-->` — sets variables (syntactic sugar, e.g. `<!--{set $var = 'value'}-->` instead of `<!--{php}-->$var = 'value';<!--{/php}-->`)
- `<!--{include ...}-->` — includes PHP files

**Full security guide**: see the [Security Guide](docs/security.md)

## Documentation

- [Usage Guide](docs/usage.md) — detailed usage and best practices
- [API Reference](docs/api.md) — complete API documentation
- [Syntax Reference](docs/syntax.md) — complete template syntax
- [Cheatsheet](docs/cheatsheet.en.md) — one-page syntax reference
- [Loop Directive](docs/loop.md) — six formats, metadata and edge cases
- [Extension Protocol](docs/extensions.md) — plugin development contract
- [Security Guide](docs/security.md) — secure usage
- [Performance Guide](docs/performance.md) — caching, precompile and compile lock
- [Performance Benchmarks](https://github.com/Zandy/php-template-engine-bench) — reproducible cross-engine harness and release-grade results
- [Editor Support](docs/editor.md) — LSP-hub IDE ecosystem (VSCode/JetBrains/Neovim/Zed)
- [Version Matrix](docs/versions.en.md) — engine / LSP / editor / cache adapter versions
- [AI assistant skill](skills/zpte-templates.en.md) — install into your AI coding assistant
- [Examples](examples/README.md) — usage examples

> 📖 User documentation ships in paired English files (`*.en.md`); the Chinese originals live next to them.

## Ecosystem

| Integration | Repository |
|---|---|
| Framework bridges (PHP framework view/render integration) | See [GitHub organization](https://github.com/Zandy) (`zpte-*` bridge repos) |
| PSR-16 render/fragment cache | [zpte-cache-psr16](https://github.com/Zandy/zpte-cache-psr16) |
| Semantic backend (LSP) | [zpte-language-server](https://github.com/Zandy/zpte-language-server) |
| VSCode | [zpte-vscode](https://github.com/Zandy/zpte-vscode) |
| JetBrains | [zpte-jetbrains](https://github.com/Zandy/zpte-jetbrains) |
| Zed | [zpte-zed](https://github.com/Zandy/zpte-zed) |
| Vim / Neovim | [zpte-vim](https://github.com/Zandy/zpte-vim) |
| OpenIDEA | [zpte-openidea](https://github.com/Zandy/zpte-openidea) |

## Examples

See the `examples/` directory:

- `examples/basic_usage.php` — basic usage
- `examples/security_demo.php` — secure usage (variable passing modes)
- `examples/function_class_usage_demo.php` — usage inside functions and class methods
- `examples/loops_and_conditions.php` — loops and conditionals
- `examples/loop_complete_demo.php` — complete loop feature tour
- `examples/switch_demo.php` — switch statements
- `examples/whitespace_control_demo.php` — whitespace control modifiers
- `examples/template_with_demo.php` — template with=/only parameter passing
- `examples/is_tests_demo.php` — is-test syntax (11 types)
- `examples/ondemand_plugins_demo.php` — six on-demand plugins
- `examples/set_default_escape_demo.php` — global default escaping (`setDefaultEscape`)
- `examples/display_fence_demo.php` — display-context code fences
- `examples/trans_icu_demo.php` — ICU six-category pluralization
- `examples/fragment_store_demo.php` — fragment cache storage delegation
- `examples/stream_defer_demo.php` — `Zpte::stream()` / `Zpte::outStream()`, `defer` components and component output cache

**Full example list**: see [examples/README.md](examples/README.md)

## Testing

```bash
# Full suite (57 suites / 1,500+ assertions; aggregates exit codes)
bash test/run_tests.sh

# Single suite
php test/BasicFeaturesTest.php

# Pre-release exhaustive gate (7 nestable directives × depth 1–5, 19,607 templates)
# The release workflow runs this gate automatically on tag pushes
php scripts/exhaustive-gate.php 8
```

See [test/README.md](test/README.md) for details.

## License

Released under the [MIT License](LICENSE).

---

[English](#zpte--zandy-php-template-engine) | 中文

# ZPTE — Zandy PHP Template Engine

[![CI](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml/badge.svg)](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/zandy/php-template-engine.svg)](https://packagist.org/packages/zandy/php-template-engine)
[![PHP 5.6 to 8.6](https://img.shields.io/badge/PHP-5.6%20to%208.6-blue.svg)](#)

Zandy PHP Template Engine 是编译型 PHP 模板引擎（PHP 5.6-8.6 单文件零依赖）：变量直接使用原生 PHP 变量，毫无学习成本；模板是纯 HTML 超集（HTML 注释定界逻辑），浏览器可直接预览未编译模板；运行速度快，开发效率高。

## 目录

- [快速开始](#快速开始)
- [主要特性](#主要特性)
- [基本使用](#基本使用)
- [主要 API](#主要-api)
- [安全提示](#安全提示)
- [从 v1.19 升级到 v1.20](#从-v119-升级到-v120)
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

// 实例化 API（推荐；`Zpte` 为引擎静态门面短入口，全局唯一入口、无 $GLOBALS）
$engine = Zpte::engine(array(
    'tplBaseDir' => '/path/to/templates/base',
    'tplCacheBaseDir' => '/path/to/cache',           // 缓存基础目录（HTML 缓存缺省也写入此目录；带不带尾斜杠均可）
    'cacheHTMLDir' => '/path/to/cache/html',         // 可选：HTML 缓存专用目录，未配置时回退到 tplCacheBaseDir
    'tplDir' => '/path/to/templates',
));

// 返回填充数据后的纯 HTML 字符串
echo $engine->outString('goods.zpte.htm', array('name' => 'ZPTE'));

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

> **模板后缀**：新增模板与示例推荐 `.zpte.htm`（浏览器可直接以 HTML 预览 + 专属文件类型）；`.zpte` 适合纯 IDE 项目；旧 `.htm` 后缀仍完全兼容。纯 `.zpte` 原生渲染与 CLI 扫描自 v1.22.1 起支持（更早版本请使用 `.zpte.htm` 或 `.htm`）。详见[编辑器支持](docs/editor.md)。

### 配置要求

实例 API 在构造参数里给全 `tplDir` / `tplCacheBaseDir` 即可（如上）——
零 `$GLOBALS`。静态 API（`Zpte::outString` + `$GLOBALS['siteConf']`）
保留双轨（移除时机另行公告），迁移期写法见 [docs/usage.md](docs/usage.md)「变量传递方式」。

## 主要特性

- ✅ **编译型模板**，性能优异（并发编译锁 + 部署期预编译 CLI）
- ✅ **使用原生 PHP 变量**，零学习成本（表达式直通 PHP）
- ✅ **支持完整的 PHP 语法**
- ✅ **自动缓存管理**
- ✅ **路径安全验证**
- ✅ **自动循环信息对象**，通过 `$_zpte_loop` 对象访问循环索引信息
- ✅ **变量作用域隔离**，避免变量污染（template with=/only 传参）
- ✅ **插件系统**，支持自定义指令和函数插件（扩展协议 v1.0 + 按需插件六件）
- ✅ **模板继承**，支持 extends、block、parent 等语法
- ✅ **宏定义**，支持定义可重复使用的代码块
- ✅ **片段缓存**，支持模板片段缓存，提高性能（存储可外置委托：`setFragmentCacheStore` 接任意后端）
- ✅ **组件级输出缓存**，`component` / `embed` 支持 `cache` / `cache-key` / `cache-tags`（纯静态组件体约束，多维缓存键，命中零骨架执行）
- ✅ **流式渲染与延迟交付**，`Zpte::stream()` / `Zpte::outStream()` 先产出首屏骨架，再按序产出 `defer` 组件分块（按需加载 `plugins/component-defer.php`，支持 `append` / `script` / `event` SSE / `esi`）
- ✅ **is 测试语法**（11 类型：empty/null/array/object/int/string/bool/float/numeric/callable/scalar）与 29 个内置过滤器，支持 and/or 链式与交错组合
- ✅ **展示上下文**（行首 ``` / ~~~ 代码栅栏：栅栏内指令逐字输出不执行——文档类模板内嵌语法示例免 literal 包裹）
- ✅ **i18n 复数化**（trans 指令 + 命名占位符；`locale` 属性启用 ICU 六档复数 zero/one/two/few/many/other）
- ✅ **空白控制修饰符**（`<!--{- -}-->`）
- ✅ **定界符任意可配置**（4 个常量 require 前预定义覆盖——方括号/花括号/`[% %]` 等任意合理组合，词法自动消歧，见 docs/syntax.md「定界符配置」）
- ✅ **运行时沙箱策略**（函数/方法/属性/静态四级白名单）
- ✅ **默认转义开关**（`setDefaultEscape`——站点级输出转义策略）
- ✅ **行号级结构诊断**（编译期拦截嵌套错误；validateDetailed 结构化诊断带错误码/建议/片段）
- ✅ **错误体系现代化**：诊断码 ZPTE101-107 / 错误文案中英双语（`tpl_error_lang`）/ 异常模式（`tpl_error_mode` → `ZpteError` 进程内可捕获）
- ✅ **运行时错误模板行映射**（tpl_error_map）+ **批量诊断 CLI**（scripts/validate.php，CI 闸门）
- ✅ **实例化 API**（`ZpteEngine`，与静态 API 双轨）——品牌门面 **`Zpte::engine(...)`** 创建实例，**`Zpte::validate(...)`** 等静态诊断直达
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
<!--{template header.zpte.htm}-->
<!--{template ../common/footer.zpte.htm}-->
```

**更多语法**：查看 [完整语法参考](docs/syntax.md)

## 主要 API

### outString()

返回填充数据后的 HTML 字符串（推荐）

```php
// 基本用法
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
echo $html;

// 显式传递变量（更安全）
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### includeTemplate()

安全地 include 模板文件（推荐用于 outCache 方式）

```php
// 显式传递变量（推荐）
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);
```

### outCache()

返回编译后的缓存文件路径

```php
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
include $cacheFile;
```

### stream() / outStream()

流式输出：先产出首屏骨架，再按序产出 `defer` 组件分块（需加载 `plugins/component.php` 与 `plugins/component-defer.php`；静态专属 API）：

```php
require_once 'plugins/component.php';
require_once 'plugins/component-defer.php';

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}
Zpte::setSiteConf([
    'tplDir' => $tplDir,
    'tplBaseDir' => dirname(rtrim($tplDir, '/')) . '/',
    'tplCacheBaseDir' => $cacheDir,
]);

// 惰性生成器：首帧为首屏骨架，后续帧为延迟组件分块
foreach (Zpte::stream('page.zpte.htm', $tplDir, $cacheDir) as $chunk) {
    echo $chunk;
    flush();
}

// 或回调式消费（$onChunk 为第 5 个参数）
Zpte::outStream('page.zpte.htm', $tplDir, $cacheDir, null, function ($chunk) {
    echo $chunk;
    flush();
});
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

## 从 v1.19 升级到 v1.20

v1.20 引入一处**默认行为变更**与一处**编译期新诊断**（其余为性能优化与新增功能，向后兼容）：

### 1. 默认产物形态 heredoc → quote

v1.20 起默认编译产物从 heredoc 岛形态切换为**单引号 echo 合并形态**（quote）：
静态文本以单引号串发射进 echo 参数累加器，指令 PHP 代码岛直发——产物体积
约 -44%，渲染更快（bench 实测 text-page 渲染较 heredoc -50%，并发吞吐 +96%）。

- **升级影响**：升级后全站缓存首次访问重编译一次（世代戳变更 + 默认形态
  变更的预期语义，非回归）；四形态渲染输出**逐字节一致**，无功能差异。
- **回退**：如需保持 heredoc 产物，`siteConf['tpl_product_syntax'] = 'heredoc'`
  显式指定即可（四形态随时可切，输出一致）。
- 详见 [性能文档](docs/performance.md) 四形态节。

### 2. 点语法编译期诊断：{$x.y} 形态 halt

v1.20 起 `{$item.name}` / `{$item.5}`（$变量.裸键名）在**编译期报错**并给出
迁移写法——历史行为是运行时 Fatal（PHP 8 Undefined constant）或静默垃圾
输出（PHP 7.x Warning + assumed 'name'）：

```html
<!--  v1.19 及以前：运行时炸 / 静默垃圾 -->
{$item.name}

<!--  v1.20 迁移写法 -->
{$item['name']}     <!-- 数组键 -->
{$item->name}       <!-- 对象属性 -->
{$item . 5}         <!-- 字符串拼接（带空格）或 {$item}5（静态文本） -->
{$item[5]}          <!-- 数字索引 -->
```

- **不受影响**：`$a . $b`（带空格连接）、`$a.$b`（变量连接）、`1.5`（浮点）、
  `$item['k']` / `$obj->p`（下标/箭头）全部照常。
- 详见 [语法文档](docs/syntax.md) 点语法节。

### 3. 新增功能（增量，无需迁移）

- **ICU plural `offset:N` 子句**（TR35）：`{$n, plural, offset:1 =0 {…} one {…} other {…}}`
  ——类别判定与 =N 精确档先减 offset，`#` 显示原始值（"算上说话者"场景）
- **G2 `tpl_freshness_mode=fast`**（opt-in）：渲染热路径指纹校验提速（默认 strict 不变）
- **debug-bar 变量快照排除超全局**：`$_SERVER`/`$_ENV` 等不再进入快照（环境泄露面治理）
- **fuzz 抽样 CI 门禁**：每次 push 自动 500 样本稳健性验证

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
- [性能基准仓](https://github.com/Zandy/php-template-engine-bench) - 可复现的跨引擎基准与发布级实测结果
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
- `examples/stream_defer_demo.php` - `Zpte::stream()` / `Zpte::outStream()` 流式渲染、`defer` 延迟组件与组件输出缓存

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
