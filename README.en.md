# Zandy PHP Template Engine (Zandy_Template)

[![CI](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml/badge.svg)](https://github.com/Zandy/php-template-engine/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/zandy/php-template-engine.svg)](https://packagist.org/packages/zandy/php-template-engine)
[![PHP 5.6 to 8.6](https://img.shields.io/badge/PHP-5.6%20to%208.6-blue.svg)](#)


English | [中文](README.md)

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

// Instance API (recommended; short alias Zpte = Zandy_Template_Engine — single entry, no $GLOBALS)
$engine = Zpte::engine(array(
    'tplBaseDir' => '/path/to/templates/base',
    'tplCacheBaseDir' => '/path/to/cache',           // cache base dir (HTML cache also writes here by default; trailing slash optional)
    'cacheHTMLDir' => '/path/to/cache/html',         // optional: dedicated HTML cache dir, falls back to tplCacheBaseDir
    'tplDir' => '/path/to/templates',
));

// Return rendered HTML as a string
echo $engine->outString('goods.htm', array('name' => 'ZPTE'));

// Runtime adjustments (e.g. error language, exception mode)
$engine->setConfig('tpl_error_lang', 'en');
```

### Configuration

The instance API just needs `tplDir` / `tplCacheBaseDir` in the constructor options (as
above) — zero `$GLOBALS`. The static API (`Zandy_Template::outString` +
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
- ✅ **Automatic loop metadata** via the `$_zte_loop` object
- ✅ **Variable scope isolation** (template with=/only parameter passing)
- ✅ **Plugin system** — custom directives and function plugins (Extension Protocol v1.0 + six on-demand plugins)
- ✅ **Template inheritance** — extends / block / parent
- ✅ **Macros** — reusable template blocks
- ✅ **Fragment cache** — per-block caching for performance (storage delegable via `setFragmentCacheStore` to any backend)
- ✅ **is-test syntax** (11 types: empty/null/array/object/int/string/bool/float/numeric/callable/scalar) and 29 built-in filters, with and/or chains and interleaved combinations
- ✅ **Display context** (line-leading ``` / ~~~ code fences: directives inside fences are output verbatim without executing — embed syntax examples in documentation-style templates without literal wrapping)
- ✅ **i18n pluralization** (trans directive + named placeholders; the `locale` attribute switches to ICU six-category plurals zero/one/two/few/many/other)
- ✅ **Default output escaping** (`setDefaultEscape('html')` — every output form escapes by default, `|raw` exempts per output)
- ✅ **Whitespace control modifiers** (`<!--{- -}-->`)
- ✅ **Fully configurable delimiters** (pre-define 4 constants before requiring the engine — square brackets, braces, `[% %]`, any reasonable combination with automatic lexical disambiguation; see "Delimiter Configuration" in docs/syntax.en.md)
- ✅ **Runtime sandbox policy** (four-level whitelists: functions/methods/properties/static calls)
- ✅ **Line-level structural diagnostics** (validateDetailed: error codes + fix suggestions + source snippets)
- ✅ **Runtime error → template line mapping** (tpl_error_map) + **batch diagnostics CLI** (scripts/validate.php, CI gate)
- ✅ **Instantiated API** (`Zandy_Template_Engine`, alongside the static API)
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
<!--{template header.htm}-->
<!--{template ../common/footer.htm}-->
```

**Full syntax**: see the [Syntax Reference](docs/syntax.md)

## Main API

### outString()

Return the rendered HTML string (recommended)

```php
// Basic
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
echo $html;

// Explicit variables (safer)
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### includeTemplate()

Safely include a template file (recommended with outCache)

```php
// Explicit variables (recommended)
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);
```

### outCache()

Return the compiled cache file path

```php
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
include $cacheFile;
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
