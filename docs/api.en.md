# API Reference

This document provides the complete API reference for ZPTE, the Zandy PHP Template Engine.

> **API shape**: two canonical entries plus a set of compat aliases (v1.21.0
> inversion batch) - ① instance API `Zpte::engine(array('tplDir' => ...))`
> (returns `ZpteEngine`, state-isolated; preferred for new code); ② static
> entries `Zpte::validate(...)` etc. (`Zpte` is the real implementation since
> v1.21.0, not a forwarder). **Compat aliases**: the legacy names `Zandy_Template`,
> `Zandy_Template_Engine`, `Zandy_Template_Error`, `Zandy_Template_RuntimeException`,
> `Zandy_Template_SandboxPolicy` are class_alias-equivalent to the new names
> (first-class citizens, no deprecation notices; removal timing TBA).

> **Signature convention**: PHP signatures in this document are **typed illustrative
> forms** (documenting parameter/return contracts) — the engine's actual code uses
> untyped signatures (PHP 5.6 compatibility), so callers do not need PHP 7+. Refer
> to each method's parameter/return descriptions for the authoritative types.

## Table of Contents

- [outString()](#outstring)
- [stream()](#stream)
- [outStream()](#outstream)
- [getCompileConfigSignature() / getTemplateDepsSignature()](#getcompileconfigsignature--gettemplatedepssignature)
- [outCache()](#outcache)
- [includeTemplate()](#includetemplate)
- [includeCompiledWithVars()](#includecompiledwithvars)
- [validate()](#validate)
- [validateDetailed()](#validatedetailed)
- [audit()](#audit)
- [getLastSourceMap()](#getlastsourcemap)
- [Deprecation Channel (getDeprecations)](#deprecation-channel-getdeprecations)
- [ZpteError (exception mode)](#zpteerror-exception-mode)
- [checkExpressionAllowed()](#checkexpressionallowed)
- [getHeredocStart() / getHeredocEnd()](#getheredocstart--getheredocend)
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
  - [clearSiteConfValue()](#clearsiteconfvalue)
  - [setSiteConf()](#setsiteconf)
  - [onProduct()](#onproduct)
  - [serverHost()](#serverhost)
  - [globalValue()](#globalvalue)
  - [displayFenceLiteralize()](#displayfenceliteralize)
- [Output Escaping](#setdefaultescape)
  - [setDefaultEscape()](#setdefaultescape)
  - [getDefaultEscape()](#getdefaultescape)
- [Fragment Cache Storage Delegation](#setfragmentcachestore)
  - [setFragmentCacheStore()](#setfragmentcachestore)
  - [fragmentStoreHooks()](#fragmentstorehooks)
- [trans ICU Plurals](#transpluralcategory)
  - [transPluralCategory()](#transpluralcategory)
  - [transPickVariant()](#transpickvariant)
- [Fragment Runtime State](#fragmentruntimeget)
  - [fragmentRuntimeGet() / fragmentRuntimeSet() / fragmentRuntimeUnset()](#fragmentruntimeget--fragmentruntimeset--fragmentruntimeunset)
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
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
echo $html;

// Option 2: pass variables explicitly (recommended, safer)
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
echo $html;

// Option 3: configure whitelist mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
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
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// Option 2: include manually (variables must be handled manually)
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars(['user' => $user]));
include $cacheFile;

// Option 3: use global variables (backward compatible, but not recommended)
$GLOBALS['user'] = $user;
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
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
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir);

// Option 2: pass variables explicitly (recommended, safer)
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// Option 3: configure whitelist mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir);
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
$diags = Zpte::validate($tpl);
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
| `code` | string | Error code (table below; canonical ZPTE1xx) |
| `level` | string | `error` |
| `line` | int | Template line number (0 when not extractable) |
| `message` | string | Original diagnostic message (same as validate(); language follows `tpl_error_lang`, zh by default) |
| `suggestion` | string | Fix suggestion |
| `snippet` | string | Source line snippet (truncated at 160 chars + …) |

> Since v1.20.1 the `legacy_code` field is no longer returned (legacy ZTE1xx codes removed) — consumers should read `code` (ZPTE1xx) only.

Error codes:

| Code | Meaning |
|---|---|
| ZPTE101 | Unclosed block |
| ZPTE102 | Unexpected close |
| ZPTE103 | Interleaved nesting |
| ZPTE104 | Branch placement (elseif/else/duplicate else) |
| ZPTE105 | Loop empty-state attachment (loop-else / foreach-else / for-else not directly inside its loop, or duplicated within one block) |
| ZPTE106 | switch child placement |
| ZPTE107 | Duplicate default |
| ZPTE110 | Unclosed ICU plural/select block branch body (v1.19.0; validate and compile-time fail-fast share the same source) |
| ZPTE100 | Other structural error |

### Example

```php
foreach (Zpte::validateDetailed($tpl) as $d) {
    printf("[%s] line %d: %s\n  suggestion: %s\n", $d['code'], $d['line'], $d['message'], $d['suggestion']);
}
```

## audit()

Unescaped-output audit (development-time tool): lexes the template and lists the output
points where data is emitted without escaping, to locate the XSS surface. It complements the
three-way classification of the CLI `validate --audit` (the CLI classifies statically by
source across a template directory; this API works on a single template and additionally
covers the `{echo}` / `{|…}` direct-output forms).

### Syntax

```php
public static function audit(string $template): array
```

### Parameters

- `$template` (string) - template source

### Return value

Audit list; each item is `array('line' => int, 'type' => string, 'snippet' => string)`:

| type | Meaning |
|---|---|
| `off态未转义` | `{$var}`, or a pipe with no escaping annotation (such as `{$v\|upper}`), with `auto_escape` off, `tpl_default_escape` unset and outside an autoescape block — emitted verbatim |
| `echo直出` | `{echo expression}` |
| `函数直出` | `{\|func}` with no chain, or a chain without `escape` / `raw` (category added in v1.19.0) |
| `raw管道` | Explicit `\|raw` in the chain (including `{\|func\|raw}`) |
| `守卫原样` | Output whose tag body contains `=` / `;` (really kept verbatim, uncompiled) or a `$_zpte_*` engine-internal variable (loop metadata `$_zpte_loop` and the historical `$_zte_loop` — removed in v1.20.1, exempt only in audit classification, no longer emitted at runtime — audited as normal user output; the old `$_zte_*` prefix only covers historical templates) |

Not counted: output inside autoescape blocks, with `auto_escape` on, with `tpl_default_escape` set, or with
`|escape` in the chain; display context (markdown code fences) is literalized first, same contract as validate.

### Usage Example

```php
foreach (Zpte::audit($tpl) as $p) {
    printf("line %d [%s] %s\n", $p['line'], $p['type'], $p['snippet']);
}
```

## getLastSourceMap()

Reads the source map of the most recent compile (product line → template line; the default
data source when `mapCompiledLine()` is called without its second argument).

### Syntax

```php
public static function getLastSourceMap(): array
```

### Return value

`array(product line => template line)`; an empty array when nothing has been compiled in this process yet.

## Deprecation Channel (getDeprecations)

The engine's built-in deprecation channel (v1.19.0). It fires at compile time when deprecated syntax is used —
currently the four output forms `{time}` / `{now}` / `{date "format"}` / `{CONST_NAME}`, or plugin
directives / filters marked through `$options['deprecated']`. Two channels run in parallel:
① `E_USER_DEPRECATED` (raised with `@`, silent by default; an application-installed error handler can still
collect it); ② an in-process collector (the APIs in this section) for programmatic consumption by debug-bar / CI.
Each key fires once per process.

### Syntax

```php
public static function getDeprecations(): array
public static function addDeprecation(string $key, string $message): void
public static function clearDeprecations(): void
```

- `getDeprecations()` - collected notices: `array(0 => array('key' => string, 'message' => string), ...)`
- `addDeprecation($key, $message)` - record a deprecation notice (plugin authors may reuse the same channel; `$key` is the dedup key)
- `clearDeprecations()` - clear the collector and the dedup set (tests / segmented consumption in long-running processes)

### Deprecation keys

| Key | Deprecated form | Replacement |
|---|---|---|
| `output:time` | `{time}` | `{\|time}` |
| `output:now` | `{now}` | `{\|date:'Y-m-d H:i:s'}` |
| `output:date` | `{date "format"}` | `{\|date:'format'}` |
| `output:const` | `{CONST_NAME}` | `{\|constant:'NAME'}` / `{'NAME'\|constant}` / `{echo constant('NAME')}` |
| `directive:<name>` | plugin directive (`options['deprecated']` of `registerDirective()`) | the marker's `use` field |
| `function:<name>` | plugin filter (`options['deprecated']` of `registerFunction()`) | the marker's `use` field |

In the current version the deprecated forms **keep working**; they are removed in the next MINOR.
`{echo}` / `{LANG key}` are not deprecated.

### Usage Example

```php
Zpte::clearDeprecations();
$html = Zpte::outString('page.zpte.htm', $tplDir, $cacheDir);
foreach (Zpte::getDeprecations() as $d) {
    error_log('[deprecated] ' . $d['key'] . ': ' . $d['message']);   // in CI: non-empty means warn
}
```

## ZpteError (exception mode)

Structural diagnostics go through `halt()` by default (error page + `exit(255)`). With exception
mode on (v1.18.0), compile-time **structural diagnostics** (ZPTE1xx) throw `ZpteError`
(an `Exception` subclass; legacy name `Zandy_Template_Error` remains equivalent) and can be caught in-process:

```php
Zpte::setSiteConfValue('tpl_error_mode', 'exception');   // or define('ZPTE_ERROR_MODE', 'exception')
try {
    Zpte::outString('page.zpte.htm', $tplDir, $cacheDir);
} catch (ZpteError $e) {
    // $e->zpteCode      canonical diagnostic code (ZPTE1xx)
    // $e->legacyCode    legacy code (ZTE1xx; exception payload only — removed from validateDetailed output)
    // $e->templateLine  template line (0 = unknown)
    // $e->suggestion    fix suggestion (current language)
    // $e->snippet       source snippet of the offending line
}
```

- The default `'halt'` behavior is unchanged word for word; the instance API equivalent is
  `Zpte::engine(array('tpl_error_mode' => 'exception'))` or `$engine->setConfig('tpl_error_mode', 'exception')`
  after construction
- Only the structural family throws; parameter-level diagnostics (the ZPTE100 family) and other halt messages still halt
- Message language follows `tpl_error_lang` (`'zh'` default / `'en'`; constant `ZPTE_ERROR_LANG`);
  third-party packs see [registerErrorMessages()](#registererrormessages)

## checkExpressionAllowed()

Unified expression security check (sandbox / policy; reused by plugin authors — see "Sandbox and
Plugin Boundary" in security.en.md and section 9 of extensions.en.md).

### Syntax

```php
public static function checkExpressionAllowed(string $expr, int $line = 0): bool
```

### Evaluation order

1. Superglobals (`$GLOBALS` and the `$_*` family) — rejected as soon as the sandbox is on
2. Dangerous language constructs (backticks / include / require / eval) — rejected as soon as the sandbox is on
3. Policy whitelist (only when `tpl_sandbox_policy` is configured): functions / methods / properties /
   static calls are checked one by one; dynamic call surfaces that cannot be decided statically are rejected

Without the sandbox the check passes immediately (non-sandbox behavior unchanged). A failed check calls
`halt()` (diagnostic includes the template line; omitted when `$line` is 0); on success it returns `true`.

### Usage Example

```php
// Re-check before a plugin splices a template attribute into an expression
Zpte::checkExpressionAllowed($expr, $line);
$code = 'my_func(' . $expr . ')';   // reaching this line means the check passed
```

## getHeredocStart() / getHeredocEnd()

Emission helpers for static product blocks (v1.19.0, introduced with the `tpl_product_syntax`
switch; for directive-plugin authors).

### Syntax

```php
public static function getHeredocStart(string $EOB): string
public static function getHeredocEnd(string $EOB): string
```

- `getHeredocStart()` - opening marker of a static text block: `echo <<<EOB\r\n` (heredoc) or
  `echo <<<'EOB'\r\n` (nowdoc); **returns an empty string under the quote / native forms** (those
  forms have no heredoc island — plugin product replacement must not use this method, see the
  warning below)
- `getHeredocEnd()` - closing marker of a static text block: `\r\nEOB;` (heredoc / nowdoc);
  **returns an empty string under the quote / native forms**

### Notes

- `$EOB` comes from `$context['EOB']` (the heredoc identifier of this compile);
- ⚠️ **Plugin authors should use [staticIslandClose() / staticIslandOpen()](#staticislandclose--staticislandopen)
  instead**: this pair serves the compiler core (returns an empty string under the quote form) — a
  plugin product replacement using it under quote drops PHP into a single-quoted string literal and
  breaks the artifact;
- For the emission shape see [registerDirective()](#registerdirective).

## staticIslandClose() / staticIslandOpen()

Open / close markers of the static context for plugin product replacement (v1.19.0, adaptive across
all four product forms; for directive-plugin authors).

### Syntax

```php
public static function staticIslandClose(string $EOB): string
public static function staticIslandOpen(string $EOB): string
```

### Notes

When a handler replaces a tag in the product, the tag sits in a static context — the replacement
contract is `staticIslandClose` + PHP code + `staticIslandOpen`:

| Product form | Close (leave static context) | Open (re-enter static context) |
|---|---|---|
| heredoc / nowdoc | `\r\nEOB;` (island end) | `echo <<<'EOB'` (island restart) |
| quote | `';` (close single-quoted run) | `echo '` (reopen single-quoted run) |
| native | `<?php ` (enter PHP island) | `?>` (leave PHP island) |

- `$EOB` comes from `$context['EOB']`; emission examples see
  [registerDirective()](#registerdirective) and "Emission Form" in [extensions.en.md](extensions.en.md).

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
Zpte::registerErrorMessages('ja', array(
    // catalog key = diagnostic catalog code (with variant suffix; catalog code != diagnostic code)
    'ZTE101' => 'テンプレート構文エラー：閉じられていないブロック指令があります：{parts}',
), array(
    'ZPTE101' => '対応する閉じタグを追加してください（例：<!--{/if}-->）',
));

Zpte::setSiteConfValue('tpl_error_lang', 'ja'); // activate (converged setter)
// Instance API: Zpte::engine(array('tpl_error_lang' => 'ja', ...)) is equivalent (Zpte is the engine's static facade entry)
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
Zpte::ZPTE_EXTENSION_PROTOCOL_VERSION; // '1.0' (canonical name, v1.18.0)
```

### Example

```php
foreach (array_keys(Zpte::getRegisteredFunctions()['after']) as $name) {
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
    Zpte::outString('page.zpte.htm', $tplDir, $cacheDir);
} catch (Throwable $e) {
    $tplLine = Zpte::mapCompiledLine($e->getLine());
    echo "Template line ", var_export($tplLine, true), ": ", $e->getMessage();
}
```

> **Automatic mode**: with `siteConf['tpl_error_map'] = true` (PHP 7+),
> outString performs the mapping itself and throws
> `ZpteRuntimeException` — with `templateFile` / `templateLine`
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
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars(['user' => $user]));
include $cacheFile;

// Option 2: use the configured mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars());  // uses the configured whitelist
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
$html = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

// Return the cache file path
$cacheFile = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);

// Return an eval-able string
$code = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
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
$htmlFile = Zpte::outHTML('template.zpte.htm', $tplDir, $cacheDir);

// Return HTML content
$htmlContent = Zpte::outHTML('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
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
$code = Zpte::outEval('template.zpte.htm', $tplDir);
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
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
$result = Zpte::check_syntax($cacheFile, 'template.zpte.htm');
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
### clearSiteConfValue()

Clear a single site config value (restore-default semantics — the key is removed, clearer than "writing null"; v1.18.0)

#### Syntax

```php
public static function clearSiteConfValue(string $key): void
```

#### Parameters

- `$key` (string) - Config key

#### Return Value

No return value. A missing key is ignored silently; reads fall back to the engine default.

#### Usage Example

```php
Zpte::setSiteConfValue('tpl_error_lang', 'en');
Zpte::clearSiteConfValue('tpl_error_lang');   // back to the default (zh)
```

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
Zpte::setSiteConf(array(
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
Zpte::setDefaultEscape('html');
```
### getDefaultEscape()

Read the default output-escape context (v1.17.0)

#### Syntax

```php
public static function getDefaultEscape(): string
```

#### Return Value

`''` (off) or `html` / `js` / `url` / `css`. It reflects only the `setDefaultEscape()` value;
the **effective context** resolves as follows: a non-empty context set through `setDefaultEscape()` wins,
otherwise the siteConf key `tpl_default_escape` applies, and when neither exists escaping is off
(see "Default Escape Switch" in security.en.md).

#### Usage Example

```php
if (Zpte::getDefaultEscape() === '') {
    error_log('Hint: setDefaultEscape(\'html\') is recommended in production');
}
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
Zpte::setFragmentCacheStore($adapter->hooks());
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

### fragmentRuntimeGet() / fragmentRuntimeSet() / fragmentRuntimeUnset()

Fragment-cache runtime-state accessors (consumed internally by the fragment-cache plugin — do not depend on them externally)

#### Syntax

```php
public static function fragmentRuntimeGet(string $key, mixed $default = null): mixed
public static function fragmentRuntimeSet(string $key, mixed $value): void
public static function fragmentRuntimeUnset(string $key): void
```
## Cache Mode Constants

### ZANDY_TEMPLATE_CACHE_MOD_PHPC (1)

Returns the path of the compiled PHP file

```php
$cacheFile = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);
include $cacheFile;
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML (2)

Returns the HTML file path

```php
$htmlFile = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
```

### ZANDY_TEMPLATE_CACHE_MOD_EVAL (4)

Returns an eval-able string

```php
$code = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
eval($code);
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS (8)

Returns HTML content

```php
$html = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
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
    string $position = 'after',
    array $options = array()
): void
```

#### Parameters

- `$name` (string) - Directive name (such as `when`, `custom-loop`); must not clash with a built-in directive (conflicting registrations are rejected with a warning)
- `$handler` (callable) - Handler function receiving: `($content, $params, $context)`—for block syntax `$content` is the block content, for single-line syntax it is an empty string; `$context` is the context array with `tplDir` (template directory), `cacheDir` (cache directory), `EOB` (the heredoc identifier of this compile) and `tplFileName` (template file name)
- `$position` (string) - Execution position: `'before'` (before core features, operates on the template source) or `'after'` (after core features, operates on the compiled output, the default)
- `$options` (array) - Optional (deprecation marker, v1.19.0): `array('deprecated' => array('since' => '1.9.0',
  'use' => 'replacement', 'message' => 'extra note'))` — when a template uses the directive, `E_USER_DEPRECATED`
  is raised at compile time and the notice is collected by `getDeprecations()` (key `directive:<name>`).
  The `contract` option was removed in v1.16.0; passing it triggers a warning.
  The instance API (`$engine->registerDirective()`) and the `Zpte` facade methods accept `$options` as well

#### Return Value

No return value. An invalid name, a clash with a built-in directive or a duplicate registration triggers
`E_USER_WARNING` and the registration is ignored (same name: first registration wins).

#### Usage Example

```php
// Single-line form (the reference `when` implementation): close the current static block → PHP code → reopen the static block
// Take the markers from staticIslandClose/Open (adaptive across all four product forms) — never hard-code echo <<<EOB
Zpte::registerDirective('when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // $params is the argument part of the opening tag (e.g. "$user->isAdmin()")
    return Zpte::staticIslandClose($EOB) . "\r\nif ($params) { " . Zpte::staticIslandOpen($EOB);
}, 'after');

// Block form (same shape as custom-loop): $content is the whole paired block body, wrapped by this one handler
Zpte::registerDirective('my-list', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    if ($content === '') {
        return '<!-- my-list: block syntax required -->';   // single-line form has no body
    }
    return Zpte::staticIslandClose($EOB) . "\r\nforeach ((array)(" . $params . ") as \$item) { "
         . Zpte::staticIslandOpen($EOB) . $content . Zpte::staticIslandClose($EOB)
         . "\r\n} " . Zpte::staticIslandOpen($EOB);
});
// Template: <!--{my-list $items}--><li>{$item}</li><!--{/my-list}-->

// Deprecation marker (v1.19.0): compile-time notice when a template uses my-old-tag; the feature keeps working
Zpte::registerDirective('my-old-tag', $handler, 'after', array(
    'deprecated' => array('since' => '1.9.0', 'use' => 'my-tag', 'message' => 'removed in the next MINOR'),
));
```

### registerFunction()

Registers a custom function plugin (filter)

#### Syntax

```php
public static function registerFunction(
    string $name,
    callable $handler,
    string $position = 'after',
    array $options = array()
): void
```

#### Parameters

- `$name` (string) - Function name (such as `upper`, `escape`, `truncate`)
- `$handler` (callable) - Handler function receiving: `($value, $params = '')` and returning a PHP code string
- `$position` (string) - Execution position: `'before'` (before core features) or `'after'` (after core features, the default)
- `$options` (array) - Optional (deprecation marker, v1.19.0): `array('deprecated' => array('since' => …,
  'use' => …, 'message' => …))` — when a template uses the filter, `E_USER_DEPRECATED` is raised at
  compile time and the notice is collected by `getDeprecations()` (key `function:<name>`)

#### Return Value

No return value. An invalid name or a duplicate registration triggers `E_USER_WARNING` and the registration is ignored (first registration wins).

#### Notes

- A filter handler is **compile-time codegen**: it returns a PHP expression string (the engine wraps it as `echo <return>;`),
  not a runtime value callback; the full contract is in the [Extension Protocol](extensions.en.md)
- Filter arguments (`$params`) are re-checked against the sandbox / policy at compile time and embedded into the product —
  plugins that use arguments as expressions must follow "Sandbox and Plugin Boundary" in extensions.en.md
- The `{|func|filter}` function-output syntax accepts every registered filter (v1.19.0)

#### Usage Example

```php
// Register a custom filter
Zpte::registerFunction('upper', function ($value, $params = '') {
    return "strtoupper($value)";
}, 'after');

// Deprecation marker (v1.19.0)
Zpte::registerFunction('shout', $handler, 'after', array(
    'deprecated' => array('since' => '1.9.0', 'use' => 'upper', 'message' => 'removed in the next MINOR'),
));

// Use the custom filter
// Template: {$var|upper}    function-output chain: {|getcwd|upper}
```

### registerValidator()

Registers a plugin validation callback (used to validate directive structural integrity)

#### Syntax

```php
public static function registerValidator(callable $validator): void
```

#### Parameters

- `$validator` (callable) - Validation function receiving: `($template, $protectedRanges = null)`; if validation fails it should call `Zpte::halt()`
  - `$template` (string) - Full template source (same length as the original template)
  - `$protectedRanges` (array|null) - Protected range table (each item `[start byte offset, end byte offset)`: literal blocks + fence display context) — directive tags inside these ranges are display text (documentation examples) and should be skipped by scanners (the built-in when/custom-loop validators implement this)

#### Return Value

No return value.

#### Usage Example

```php
// Register a validation callback
Zpte::registerValidator(function($template) {
    // Check the when/else-when/end-when structure
    $whenCount = preg_match_all('/<!--\{when\s+/i', $template);
    $endWhenCount = preg_match_all('/<!--\{end-when\}/i', $template);
    if ($whenCount !== $endWhenCount) {
        Zpte::halt('Incomplete when directive structure: the number of when and end-when does not match', true);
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
Zpte::setValidationEnabled(true);

// Disable validation (can be turned off in production to improve performance)
Zpte::setValidationEnabled(false);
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
$isEnabled = Zpte::isValidationEnabled();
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
Zpte::loadBuiltinPlugins();
```

**Built-in plugins include** (the `plugins/builtin.php` load chain; a Composer install loads it automatically via `autoload.files`):
- `custom-loop` - Custom loop directive
- `when/else-when/end-when` - Conditional directives
- `date-format` - Date formatting filter
- `debug-info` - Debug information filter
- `filters` - Built-in filter set (29 filters; list in syntax.en.md "Plugin System")
- `template-inheritance` (extends/block/parent) / `macros` (macro/call) / `fragment-cache` (cache) /
  `component` (component/slot/embed, v1.19.0; since v1.21.1 supports `with=[...]` expression attrs and `embed`/`component` can directly override `block` tags in skeletons without `extends`, while standalone rendering keeps blocks empty as before; `block` written inside the consumer registers slots just like `slot`, and `<!--{parent}-->` inside injected content expands to the skeleton default, which stays lazily skipped when unused; since v1.22.0 supports `cache`/`cache-key`/`cache-tags` output caching and `defer` streaming delivery)
- **Streaming entry points (v1.22.0)**: `Zpte::stream($tplFileName, $tplDir = '', $cacheDir = '', $vars = null, array $options = array())` returns a `\Generator` (head skeleton first, then deferred components chunk by chunk); `Zpte::outStream($tplFileName, $tplDir = '', $cacheDir = '', $vars = null, $onChunk = null, array $options = array())` streams via callback

On demand (not in the builtin chain): `debug-bar` (`require_once 'plugins/debug-bar.php'`) and the
pagination / asset / text / number / nav / seo plugins.

## stream()

Returns a lazy `\Generator` that yields the head skeleton first, then deferred components in queue order (v1.22.0).

### Syntax

```php
public static function stream(
    string $tplFileName,
    string $tplDir = '',
    string $cacheDir = '',
    array|null $vars = null,
    array $options = []
): \Generator
```

### Parameters and frame protocol

- The first three parameters match `outString()`; `$vars` corresponds to `outString()`'s fifth parameter (`$forceRefreshCache`, its fourth, is not exposed by the streaming entry point). Nothing renders until iteration starts.
- Default `emitHead => true`: the first chunk is the full head HTML (`append` components keep comment placeholders and yield raw HTML later; `script` components yield replacement scripts).
- `options['emitHead'] => false` is only valid for a **pure `defer="event"` template**: the head must be empty and at least one event component must exist, otherwise the call halts explicitly. Without `component-defer.php` it also halts instead of silently dropping the head.
- Pure event streams emit SSE `id`/`data` frames followed by `event: zpte-done`. With `tpl_defer_event_format='jsonl'`, they emit JSON lines and a final `{"done":true}` line. Event frames never mix into an HTML stream, including nested events discovered in stage 2.
- The stream context is suspended before every `yield`, so host rendering between iterations or inside an `outStream` callback cannot leak into the active queue. Early `break` or exceptions only discard this stream's unconsumed items; shutdown never flushes the tail.
- `outString()` still returns a complete HTML string and does not provide network streaming. Prefer `tpl_error_mode='exception'` for streams. On FPM, avoid framework-wide output capture, `zlib.output_compression`, and Nginx `fastcgi_buffering` (send `X-Accel-Buffering: no`).

## outStream()

Consumes `stream()` via `$onChunk` (`function (string $chunk)`). When `$onChunk` is `null`, each chunk is echoed, followed by `ob_flush()` on the current top-level buffer and `flush()`.

```php
public static function outStream(
    string $tplFileName,
    string $tplDir = '',
    string $cacheDir = '',
    array|null $vars = null,
    callable|null $onChunk = null,
    array $options = []
): void
```

A non-null, non-callable `$onChunk` halts explicitly; `$options` are identical to `stream()`.

## getCompileConfigSignature() / getTemplateDepsSignature()

Read-only signatures for plugin/cache invalidation keys (v1.22.0).

```php
public static function getCompileConfigSignature(): string
public static function getTemplateDepsSignature(string $f, string $tplDir = ''): string
```

- The first returns the current engine compile-configuration signature (including escape/sandbox settings that affect artifacts).
- The second returns the static dependency-chain statistical signature for `$f`; `$tplDir` is the template root.
- Both return **opaque strings**: callers must only compare equality or feed them into hashes, never parse their format. Neither mutates render state.

## Static API Retirement Timeline (from v1.9)

| Phase | Version | Status |
|---|---|---|
| Coexistence begins | v1.9.0 | Instantiated API goes live (`ZpteEngine`), all static APIs retained |
| Deprecation marking | Landed early in v1.9.0, effective from v1.10 | Docblocks of static compile/render entry points marked `@deprecated` (visible to IDEs/static analysis, not removed, no runtime change) |
| Removal | unscheduled | Static entry points retirement TBA (dual-tracked; see usage.md for migration-period usage) |

Marked entry points: parse / out / outCache / outString / outHTML / outEval / includeTemplate / getTemplateVars / loadBuiltinPlugins / check_syntax.
See [the instantiated API section of syntax.md](syntax.md) for migration.

## More Information

- [Usage Guide](usage.md) - Detailed usage instructions and best practices
- [Syntax Reference](syntax.md) - Complete template syntax
- [Security Guide](security.md) - Secure usage guide
- [Plugin Development Guide](../plugins/README.md) - Detailed plugin development instructions
