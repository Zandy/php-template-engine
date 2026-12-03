# Zandy PHP Template Engine (Zandy_Template)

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

// Configuration
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => '/path/to/templates/base',
    'tplCacheBaseDir' => '/path/to/cache',           // cache base dir (HTML cache also writes here by default; trailing slash optional)
    'cacheHTMLDir' => '/path/to/cache/html',         // optional: dedicated HTML cache dir, falls back to tplCacheBaseDir
    'tplDir' => '/path/to/templates',
);

// Return rendered HTML as a string (recommended)
echo Zandy_Template::outString('goods.htm', $siteConf['tplDir'], $siteConf['tplCacheBaseDir']);

// Output directly
include Zandy_Template::outCache('goods.htm', $siteConf['tplDir'], $siteConf['tplCacheBaseDir']);
```

### Configuration

Set `$GLOBALS['siteConf']`:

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
- ✅ **is-test syntax** (11 types: empty/null/array/object/int/string/bool/float/numeric/callable/scalar) and 22 built-in filters, with and/or chains and interleaved combinations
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
- [Security Guide](docs/security.md) — secure usage
- [Editor Support](docs/editor.md) — LSP-hub IDE ecosystem (VSCode/JetBrains/Neovim/Zed)
- [Extension Protocol](docs/extensions.md) — plugin development contract
- [Examples](examples/README.md) — usage examples

> 📖 Documentation is currently primarily in Chinese; the extension protocol has an [English version](docs/extensions.en.md), and more translations are on the way.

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

**Full example list**: see [examples/README.md](examples/README.md)

## Testing

Run the test suite:

```bash
# Full suite (Unix/Linux/macOS)
./test/run_tests.sh
```

See [test/README.md](test/README.md) for details.

## License

See the [Licence](Licence) file.
