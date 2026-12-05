# API Reference

This document provides the complete API reference for the Zandy_Template template engine.

> **API shape**: three equivalent entries — ① instance API `Zpte::engine(array('tplDir' => ...))`
> (returns `Zandy_Template_Engine`, state-isolated; preferred for new code); ② static facade
> `Zpte::validate(...)` / `Zpte::registerErrorMessages(...)` (forwards to the engine static layer);
> ③ `Zandy_Template::` legacy static calls (@deprecated, removed at v2.0). Instance short
> aliases: `ZpteEngine` / `Engine` (class_alias).

> **Signature convention**: PHP signatures in this document are **typed illustrative
> forms** (documenting parameter/return contracts) — the engine's actual code uses
> untyped signatures (PHP 5.6 compatibility), so callers do not need PHP 7+. Refer
> to each method's parameter/return descriptions for the authoritative types.

## Table of Contents

- [outString()](#outstring)
- [outCache()](#outcache)
- [includeTemplate()](#includetemplate)
- [includeCompiledWithVars()](#includecompiledwithvars)
- [validate()](#validate)
- [validateDetailed()](#validatedetailed)
- [getRegisteredDirectives() / getRegisteredFunctions() / getRegisteredValidators()](#getregistereddirectives--getregisteredfunctions--getregisteredvalidators)
- [mapCompiledLine()](#mapcompiledline)
- [getTemplateVars()](#gettemplatevars)
- [out()](#out)
- [outHTML()](#outhtml)
- [outEval()](#outeval)
- [check_syntax()](#check_syntax)
- [Site Configuration Accessors](#getsiteconf)
  - [getSiteConf()](#getsiteconf)
  - [siteConfRaw()](#siteconfraw)
  - [siteConfValue()](#siteconfvalue)
  - [setSiteConfValue()](#setsiteconfvalue)
  - [setSiteConf()](#setsiteconf)
  - [onProduct()](#onproduct)
  - [serverHost()](#serverhost)
  - [globalValue()](#globalvalue)
  - [displayFenceLiteralize()](#displayfenceliteralize)
- [Output Escaping](#setdefaultescape)
  - [setDefaultEscape()](#setdefaultescape)
- [Fragment Cache Storage Delegation](#setfragmentcachestore)
  - [setFragmentCacheStore()](#setfragmentcachestore)
  - [fragmentStoreHooks()](#fragmentstorehooks)
- [trans ICU Plurals](#transpluralcategory)
  - [transPluralCategory()](#transpluralcategory)
  - [transPickVariant()](#transpickvariant)
- [Plugin System](#plugin-system)
  - [registerDirective()](#registerdirective)
  - [registerFunction()](#registerfunction)
  - [registerValidator()](#registervalidator)
  - [setValidationEnabled()](#setvalidationenabled)
  - [isValidationEnabled()](#isvalidationenabled)
  - [loadBuiltinPlugins()](#loadbuiltinplugins)
- [Cache Mode Constants](#cache-mode-constants)

## outString()

Returns the HTML string after data has been populated (recommended)

### Syntax

```php
public static function outString(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    array|null $vars = null
): string
```

### Parameters

- `$tplFileName` (string) - Template file name
- `$tplDir` (string) - Template directory (optional, defaults to `$GLOBALS['siteConf']['tplDir']`)
- `$cacheDir` (string) - Cache directory (optional, defaults to `$GLOBALS['siteConf']['tplCacheBaseDir']`)
- `$forceRefreshCache` (bool) - Whether to force a cache refresh (default false)
- `$vars` (array|null) - Explicitly passed variable array (optional; if provided, only these variables are used)

### Return Value

Returns the HTML string after data has been populated.

### Usage Example

```php
// Option 1: use global variables (backward compatible)
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
echo $html;

// Option 2: pass variables explicitly (recommended, safer)
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
echo $html;

// Option 3: configure whitelist mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

## outCache()

Returns the path of the compiled cache file, which you then include

### Syntax

```php
public static function outCache(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false
): string|false
```

### Parameters

- `$tplFileName` (string) - Template file name
- `$tplDir` (string) - Template directory (optional)
- `$cacheDir` (string) - Cache directory (optional)
- `$forceRefreshCache` (bool) - Whether to force a cache refresh (default false)

### Return Value

Returns the path of the compiled cache file, or false on failure.

### Usage Example

```php
// Option 1: use includeTemplate() (recommended, supports safe mode)
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// Option 2: include manually (variables must be handled manually)
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
extract(Zandy_Template::getTemplateVars(['user' => $user]));
include $cacheFile;

// Option 3: use global variables (backward compatible, but not recommended)
$GLOBALS['user'] = $user;
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
extract($GLOBALS);  // ⚠️ security risk
include $cacheFile;
```

## includeTemplate()

Safely includes the template file (recommended for the outCache approach)

### Syntax

```php
public static function includeTemplate(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    array|null $vars = null
): void
```

### Parameters

- `$tplFileName` (string) - Template file name
- `$tplDir` (string) - Template directory (optional)
- `$cacheDir` (string) - Cache directory (optional)
- `$forceRefreshCache` (bool) - Whether to force a cache refresh (default false)
- `$vars` (array|null) - Explicitly passed variable array (optional)

### Return Value

No return value; the template content is output directly.

### Usage Example

```php
// Option 1: use global variables (backward compatible)
$GLOBALS['user'] = $user;
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir);

// Option 2: pass variables explicitly (recommended, safer)
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// Option 3: configure whitelist mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir);
```

## includeCompiledWithVars()

Includes a compiled artifact with an explicit variable set (v1.12.0, the runtime support for passing arguments via the template with= attribute)

### Syntax

```php
public static function includeCompiledWithVars(
    string $compiledFile,
    array $vars
): mixed
```

### Parameters

- `$compiledFile` (string) - Path to the compiled artifact (usually the return value of outCache)
- `$vars` (array) - Variable set (extracted into an isolated scope before include)

### Return Value

The include return value (false on failure).

### Notes

Includes after extracting into an isolated scope (EXTR_SKIP protects this method's parameter names)—
the passed variables do not leak into the caller's scope. The template directive's with=/only is
built on top of this method; it is generally used for scenarios needing "explicit vars + isolated inclusion".


## validate()

Structural diagnostics (non-fatal): collects all template structure errors and returns an array of messages.

### Syntax

```php
public static function validate(string $template): array
```

### Parameters

- `$template` (string) - template source

### Return value

array - diagnostic messages (empty array for valid templates)

### Example

```php
$diags = Zandy_Template::validate($tpl);
foreach ($diags as $msg) {
    echo $msg, "\n";
}
```

## validateDetailed()

Structured structural diagnostics (v1.13.0): adds an error code, line number,
fix suggestion and source snippet to each diagnostic from validate() — ready
for IDE plugins and CI integration.

### Syntax

```php
public static function validateDetailed(string $template): array
```

### Parameters

- `$template` (string) - template source

### Return value

array - diagnostic entries with fields:

| Field | Type | Description |
|---|---|---|
| `code` | string | Error code (table below) |
| `level` | string | `error` |
| `line` | int | Template line number (0 when not extractable) |
| `message` | string | Original diagnostic message (same as validate()) |
| `suggestion` | string | Fix suggestion |
| `snippet` | string | Source line snippet (truncated at 160 chars + …) |

Error codes:

| Code | Meaning |
|---|---|
| ZPTE101 | Unclosed block (legacy code ZTE101, kept in the `legacy_code` field during the transition) |
| ZPTE102 | Unexpected close |
| ZPTE103 | Interleaved nesting |
| ZPTE104 | Branch placement (elseif/else/duplicate else) |
| ZPTE105 | Loop empty-state attachment |
| ZPTE106 | switch child placement |
| ZPTE107 | Duplicate default |
| ZPTE100 | Other structural error (legacy code ZTE100, kept in `legacy_code`) |

### Example

```php
foreach (Zandy_Template::validateDetailed($tpl) as $d) {
    printf("[%s] line %d: %s\n  suggestion: %s\n", $d['code'], $d['line'], $d['message'], $d['suggestion']);
}
```

## setConfig() / getConfig()

Instance config read/write (same keys as constructor options; merged into
siteConf during render callbacks):

```php
$engine->setConfig('tpl_error_lang', 'ja');   // set anytime, even after construction
$engine->setConfig('tpl_error_lang', null);   // null = remove from instance config (falls back)
$lang = $engine->getConfig('tpl_error_lang'); // read one
$all  = $engine->getConfig();                 // read all
```

## registerErrorMessages()

Register a third-party error-message language pack (plugin-style: require the
pack file then call — the engine core does zero I/O and scans no directories).

```php
Zandy_Template::registerErrorMessages('ja', array(
    'ZTE101' => 'テンプレート構文エラー：閉じられていないブロック指令があります：{parts}',
), array(
    'ZPTE101' => '対応する閉じタグを追加してください（例：<!--{/if}-->）',
));

Zandy_Template::setSiteConfValue('tpl_error_lang', 'ja'); // activate (converged setter)
// Instance API: Zpte::engine(array('tpl_error_lang' => 'ja', ...)) is equivalent (Zpte = short alias of Zandy_Template_Engine)
```

Semantics:

- Missing keys fall back to the built-in zh messages (packs need not be complete);
- Same-key overwrite — you may also rebrand the built-in `zh` / `en` wording;
- Works together with `tpl_error_lang` / `ZPTE_ERROR_LANG`; unknown language keys fall back to zh.


## getRegisteredDirectives() / getRegisteredFunctions() / getRegisteredValidators()

Extension-protocol introspection APIs (v1.11.0): read the plugin tables
registered in the current process — for plugin listings, debugging and
host integration.

### Syntax

```php
public static function getRegisteredDirectives(): array   // array('before'=>[name=>handler], 'after'=>[...])
public static function getRegisteredFunctions(): array    // same shape
public static function getRegisteredValidators(): array   // array(callable, ...)
```

### Return value

- Directives/filters: `array('before' => array(name => handler), 'after' => array(...))`
- Validators: list of callables in registration order

### Protocol version constant

```php
Zandy_Template::ZTE_EXTENSION_PROTOCOL_VERSION; // '1.0'
```

### Example

```php
foreach (array_keys(Zandy_Template::getRegisteredFunctions()['after']) as $name) {
    echo $name, "\n";   // upper / lower / escape / ...
}
```

## mapCompiledLine()

Compiled line → template line (v1.14.0 runtime error locating)

### Syntax

```php
public static function mapCompiledLine(int $compiledLine, array|null $sourceMap = null): ?int
```

### Parameters

- `$compiledLine` (int) - compiled artifact line (as found in an exception stack trace)
- `$sourceMap` (array|null) - mapping table (defaults to the latest compile's source map)

### Return value

int|null - template line; null when unmapped (falls back to the nearest earlier mapped line)

### Example

```php
try {
    Zandy_Template::outString('page.htm', $tplDir, $cacheDir);
} catch (Throwable $e) {
    $tplLine = Zandy_Template::mapCompiledLine($e->getLine());
    echo "Template line ", var_export($tplLine, true), ": ", $e->getMessage();
}
```

> **Automatic mode**: with `siteConf['tpl_error_map'] = true` (PHP 7+),
> outString performs the mapping itself and throws
> `Zandy_Template_RuntimeException` — with `templateFile` / `templateLine`
> properties and a "（template line N）" message prefix; the original
> exception stays in `getPrevious()`.

## getTemplateVars()

Safely extracts template variables (used with the outCache + include approach)

### Syntax

```php
public static function getTemplateVars(array|null $explicitVars = null): array
```

### Parameters

- `$explicitVars` (array|null) - Explicitly passed variable array (optional)

### Return Value

Returns the extracted variable array.

### Usage Example

```php
// Option 1: pass variables explicitly (recommended)
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
extract(Zandy_Template::getTemplateVars(['user' => $user]));
include $cacheFile;

// Option 2: use the configured mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
extract(Zandy_Template::getTemplateVars());  // uses the configured whitelist
include $cacheFile;
```

## out()

General-purpose output method with a selectable output mode

### Syntax

```php
public static function out(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    int $cacheMod = ZANDY_TEMPLATE_CACHE_MOD_PHPC
): string|false
```

### Parameters

- `$tplFileName` (string) - Template file name
- `$tplDir` (string) - Template directory (optional)
- `$cacheDir` (string) - Cache directory (optional)
- `$forceRefreshCache` (bool) - Whether to force a cache refresh (default false)
- `$cacheMod` (int) - Cache mode (see the constant descriptions below)

### Return Value

The return value depends on the cache mode (see the cache mode constant descriptions).

### Usage Example

```php
// Return HTML content
$html = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

// Return the cache file path
$cacheFile = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);

// Return an eval-able string
$code = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
eval($code);
```

## outHTML()

Returns the HTML file path or content

### Syntax

```php
public static function outHTML(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    int $outMod = ZANDY_TEMPLATE_CACHE_MOD_HTML, 
    array|null $vars = null
): string|false
```

### Parameters

- `$tplFileName` (string) - Template file name
- `$tplDir` (string) - Template directory (optional, falls back to `siteConf['tplDir']`; only a non-empty string counts as valid)
- `$cacheDir` (string) - Cache directory (optional; only a non-empty string counts as a valid directory, with or without a trailing slash; when omitted it falls back in order: `siteConf['cacheHTMLDir']` → `siteConf['tplCacheBaseDir']`)
- `$forceRefreshCache` (bool) - Whether to force a cache refresh (default false)
- `$outMod` (int) - Output mode (see the cache mode constants)
- `$vars` (array|null) - Explicitly passed variable array (optional)

### Return Value

Returns the HTML file path or content, depending on the output mode.

### Usage Example

```php
// Return the HTML file path
$htmlFile = Zandy_Template::outHTML('template.htm', $tplDir, $cacheDir);

// Return HTML content
$htmlContent = Zandy_Template::outHTML('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
```

## outEval()

Returns an eval-able string

### Syntax

```php
public static function outEval(string $tplFileName, string $tplDir = ''): string|false
```

### Parameters

- `$tplFileName` (string) - Template file name
- `$tplDir` (string) - Template directory (optional)

### Return Value

Returns an eval-able string, or false on failure.

### Usage Example

```php
$code = Zandy_Template::outEval('template.htm', $tplDir);
if ($code !== false) {
    ob_start();
    eval($code);
    $result = ob_get_clean();
    echo $result;
}
```

## check_syntax()

Checks whether a compiled artifact (PHP file) is syntactically valid

### Syntax

```php
public static function check_syntax(string $filename, string $tplName = '', bool $unlinkOnFailure = false): bool
```

### Parameters

- `$filename` (string) - Path of the PHP file to check
- `$tplName` (string) - Template name (optional, used in error messages)
- `$unlinkOnFailure` (bool) - Delete the checked file before halt on syntax error (used by the internal compile pipeline)

### Return Value and Failure Contract

- **Valid syntax**: returns `true`
- **Syntax error**: does NOT return an error string — follows the engine's unified
  failure contract: `halt()` (renders an error page and `exit(255)`). Callers cannot
  obtain error details via the return value; full diagnostics (path, failing line
  context) are written to error_log

### Usage Example

```php
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
$result = Zandy_Template::check_syntax($cacheFile, 'template.htm');
// Reaching this line means the syntax is valid ($result === true);
// a syntax error would have halted inside
```

### getSiteConf()

Read the site configuration array (returns an empty array when unset; reusable by the plugin ecosystem)

#### Syntax

```php
public static function getSiteConf(): array
```

#### Return Value

The site configuration array; an empty array when unset.

### siteConfRaw()

Read the site configuration in raw form (distinguishes "unset" from "empty array"; advanced — rarely needed on the ecosystem side)

#### Syntax

```php
public static function siteConfRaw(): array|null
```

#### Return Value

`null` when unset; the configuration array (possibly empty) when set. getSiteConf() folds "unset" into an empty array; this method keeps the distinction.

### siteConfValue()

Read a single site config value (unified entry for engine-internal reads; writes through the external `$GLOBALS['siteConf']` compatibility channel take effect immediately)

#### Syntax

```php
public static function siteConfValue(string $key, mixed $default = null): mixed
```

#### Parameters

- `$key` (string) - Config key (tplDir / tplCacheBaseDir / tpl_sandbox / default_escape etc.)
- `$default` (mixed) - Default when unset

#### Return Value

The config value; `$default` when unset.

### setSiteConfValue()

Write a single site config value (key-level write, no whole-array overwrite)

#### Syntax

```php
public static function setSiteConfValue(string $key, mixed $value): void
```

#### Parameters

- `$key` (string) - Config key
- `$value` (mixed) - Value

#### Return Value

No return value. Writes take effect immediately.

### setSiteConf()

Batch-write site config (key-level merge; keys not listed are left untouched)

#### Syntax

```php
public static function setSiteConf(array $conf): void
```

#### Parameters

- `$conf` (array) - Key/value pairs

#### Return Value

No return value.

#### Usage Example

```php
// Recommended entry for bridges/hosts (replaces direct $GLOBALS['siteConf'] writes)
Zandy_Template::setSiteConf(array(
    'tplDir' => '/path/views/',
    'tplCacheBaseDir' => '/path/cache/',
    'tpl_sandbox' => true,
));
```

### onProduct()

Whether the environment is production (reads the `$GLOBALS['ON_PRODUCT']` flag live)

#### Syntax

```php
public static function onProduct(): bool
```

#### Return Value

- Unset or falsy: `false`
- `true` once the host sets a truthy value (writes after engine load are still seen live)

### serverHost()

Server hostname (reads `$GLOBALS['server_host']` live)

#### Syntax

```php
public static function serverHost(): string
```

#### Return Value

The hostname string; an empty string `''` when unset. Used by error presentation for diagnostic annotations.

### globalValue()

Dynamic global variable read (whitelist mode and other by-name reads; same shape as siteConfValue)

#### Syntax

```php
public static function globalValue(string $key, mixed $default = null): mixed
```

#### Parameters

- `$key` (string) - Global variable name
- `$default` (mixed) - Default when unset

#### Return Value

The global variable value; `$default` when unset.

### displayFenceLiteralize()

Markdown code-fence display-context literalization (ecosystem-facing form; idempotent)

#### Syntax

```php
public static function displayFenceLiteralize(string $s): string
```

#### Parameters

- `$s` (string) - Template content

#### Return Value

The processed template content — directive tags inside line-leading ``` / ~~~
fences are wrapped in literal (output verbatim without executing). Already-wrapped
fences are skipped idempotently; fences inside literal blocks, template comments,
or `<!--{php}-->` bodies are not scanned. Call this after reading a template file
yourself (e.g. inheritance-chain parents) so fence examples are protected before
your own processing.

### setDefaultEscape()

Set the default output-escape context (safe default: every output form escapes unless exempted per-output via `|raw`)

#### Syntax

```php
public static function setDefaultEscape(string $ctx): void
```

#### Parameters

- `$ctx` (string) - `'html'` / `'js'` / `'url'` / `'css'`; `''` disables (default, backward compatible)

#### Return Value

No return value. Unknown contexts trigger_error and are ignored.

#### Usage Example

```php
// Strongly recommended in production (XSS backstop; see security.md)
Zandy_Template::setDefaultEscape('html');
```

### setFragmentCacheStore()

Register external fragment-cache storage hooks (data-layer delegation; the default file atomic-write semantics are unchanged)

#### Syntax

```php
public static function setFragmentCacheStore(array|null $hooks): void
```

#### Parameters

- `$hooks` (array|null) - `array{exists: callable, read: callable, write: callable}` (key = fragment cache file path; read returns false on miss); null revokes

#### Return Value

No return value. Missing/non-callable hooks trigger_error and are ignored.

#### Usage Example

```php
// See the zpte-cache-psr16 bridge for a PSR-16 adapter
Zandy_Template::setFragmentCacheStore($adapter->hooks());
```

### fragmentStoreHooks()

Read the current fragment-cache storage hooks

#### Syntax

```php
public static function fragmentStoreHooks(): array|null
```

#### Return Value

The hooks array or null (default file storage).

### transPluralCategory()

CLDR cardinal category resolution (ICU plural variant selection for the trans directive)

#### Syntax

```php
public static function transPluralCategory(string $locale, mixed $number): string
```

#### Parameters

- `$locale` (string) - Language code (case/underscore insensitive)
- `$number` (mixed) - The evaluated count (integer or decimal)

#### Return Value

`'zero'|'one'|'two'|'few'|'many'|'other'`. Rules cover common locales; unknown locales fall back to English-style (n=1 → one).

### transPickVariant()

Pick a variant by category (falls back to `other` when the category is missing; returns an empty string when `other` is missing too)

#### Syntax

```php
public static function transPickVariant(array $variants, string $category): string
```

#### Parameters

- `$variants` (array) - `array('zero'=>…,'one'=>…,'two'=>…,'few'=>…,'many'=>…,'other'=>…)`
- `$category` (string) - A category name from transPluralCategory

#### Return Value

The matching variant string; the `other` variant when the category is absent; an empty string when `other` is absent too.

## Cache Mode Constants

### ZANDY_TEMPLATE_CACHE_MOD_PHPC (1)

Returns the path of the compiled PHP file

```php
$cacheFile = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);
include $cacheFile;
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML (2)

Returns the HTML file path

```php
$htmlFile = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
```

### ZANDY_TEMPLATE_CACHE_MOD_EVAL (4)

Returns an eval-able string

```php
$code = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
eval($code);
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS (8)

Returns HTML content

```php
$html = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
echo $html;
```

## Plugin System

### registerDirective()

Registers a custom directive plugin

#### Syntax

```php
public static function registerDirective(
    string $name, 
    callable $handler, 
    string $position = 'after'
): void
```

#### Parameters

- `$name` (string) - Directive name (such as `when`, `custom-loop`); must not clash with a built-in directive (conflicting registrations are rejected with a warning)
- `$handler` (callable) - Handler function receiving: `($content, $params, $context)`—for block syntax `$content` is the block content, for single-line syntax it is an empty string; `$context` is a context array containing `tplDir` (template directory), `cacheDir` (cache directory), `EOB` (heredoc end identifier), and `tplFileName` (template file name)
- `$position` (string) - Execution position: `'before'` (before core features, operates on the template source) or `'after'` (after core features, operates on the compiled output, the default)

#### Return Value

No return value.

#### Usage Example

```php
// Register a custom directive (single-line syntax, see the `when` implementation in examples/plugin_demo.php)
Zandy_Template::registerDirective('when', function($content, $params, $context) {
    $EOB = $context['EOB'];
    // $params is the argument part of the opening tag (e.g. "$user->isAdmin()")
    // Mirrors the built-in if: close the current heredoc, then open the if block
    return "\r\n$EOB;\r\nif ($params) {echo <<<$EOB\r\n";
}, 'after');

// Use the custom directive
// Template: <!--{when $user->isAdmin()}-->
```

### registerFunction()

Registers a custom function plugin (filter)

#### Syntax

```php
public static function registerFunction(
    string $name, 
    callable $handler, 
    string $position = 'after'
): void
```

#### Parameters

- `$name` (string) - Function name (such as `upper`, `escape`, `truncate`)
- `$handler` (callable) - Handler function receiving: `($value, $params = '')` and returning a PHP code string
- `$position` (string) - Execution position: `'before'` (before core features) or `'after'` (after core features, the default)

#### Return Value

No return value.

#### Usage Example

```php
// Register a custom filter
Zandy_Template::registerFunction('upper', function($value, $params = '') {
    return "strtoupper($value)";
}, 'after');

// Use the custom filter
// Template: {$var|upper}
```

### registerValidator()

Registers a plugin validation callback (used to validate directive structural integrity)

#### Syntax

```php
public static function registerValidator(callable $validator): void
```

#### Parameters

- `$validator` (callable) - Validation function receiving: `($template, $protectedRanges = null)`; if validation fails it should call `Zandy_Template::halt()`
  - `$template` (string) - Full template source (same length as the original template)
  - `$protectedRanges` (array|null) - Protected range table (each item `[start byte offset, end byte offset)`: literal blocks + fence display context) — directive tags inside these ranges are display text (documentation examples) and should be skipped by scanners (the built-in when/custom-loop validators implement this)

#### Return Value

No return value.

#### Usage Example

```php
// Register a validation callback
Zandy_Template::registerValidator(function($template) {
    // Check the when/else-when/end-when structure
    $whenCount = preg_match_all('/<!--\{when\s+/i', $template);
    $endWhenCount = preg_match_all('/<!--\{end-when\}/i', $template);
    if ($whenCount !== $endWhenCount) {
        Zandy_Template::halt('Incomplete when directive structure: the number of when and end-when does not match', true);
    }
});
```

### setValidationEnabled()

Sets whether directive structure validation is enabled

#### Syntax

```php
public static function setValidationEnabled(bool $enable): void
```

#### Parameters

- `$enable` (bool) - Whether to enable validation (true enables, false disables)

#### Return Value

No return value.

#### Usage Example

```php
// Enable validation (default)
Zandy_Template::setValidationEnabled(true);

// Disable validation (can be turned off in production to improve performance)
Zandy_Template::setValidationEnabled(false);
```

### isValidationEnabled()

Gets the current validation state

#### Syntax

```php
public static function isValidationEnabled(): bool
```

#### Return Value

Returns whether validation is currently enabled (true enabled, false disabled).

#### Usage Example

```php
$isEnabled = Zandy_Template::isValidationEnabled();
if ($isEnabled) {
    echo "Validation is enabled";
}
```

### loadBuiltinPlugins()

Loads the built-in plugins

#### Syntax

```php
public static function loadBuiltinPlugins(): bool
```

#### Parameters

No parameters.

#### Return Value

bool—true if the plugin files exist and were loaded successfully, otherwise false.

#### Usage Example

```php
// Load all built-in plugins
require_once 'plugins/builtin.php';
// Or
Zandy_Template::loadBuiltinPlugins();
```

**Built-in plugins include**:
- `custom-loop` - Custom loop directive
- `when/else-when/end-when` - Conditional directives
- `date-format` - Date formatting filter
- `debug-info` - Debug information filter
- `filters` - Common filters (upper, lower, escape, truncate, default, nl2br, date)

## Static API Retirement Timeline (from v1.9)

| Phase | Version | Status |
|---|---|---|
| Coexistence begins | v1.9.0 | Instantiated API goes live (`Zandy_Template_Engine`), all static APIs retained |
| Deprecation marking | Landed early in v1.9.0, effective from v1.10 | Docblocks of static compile/render entry points marked `@deprecated` (visible to IDEs/static analysis, not removed, no runtime change) |
| Removal | v2.0.0 | Static entry points deleted (gated by criteria: instantiated API has run stably long enough + removal is deemed necessary) |

Marked entry points: parse / out / outCache / outString / outHTML / outEval / includeTemplate / getTemplateVars / loadBuiltinPlugins / check_syntax.
See [the instantiated API section of syntax.md](syntax.md) for migration.

## More Information

- [Usage Guide](usage.md) - Detailed usage instructions and best practices
- [Syntax Reference](syntax.md) - Complete template syntax
- [Security Guide](security.md) - Secure usage guide
- [Plugin Development Guide](../plugins/README.md) - Detailed plugin development instructions
