# Security Guide

This document provides a secure usage guide for the Zandy_Template template engine.

## Table of Contents

- [Variable Access Security](#variable-access-security)
- [Code Execution Security](#code-execution-security)
- [Path Security](#path-security)
- [HTML Escaping and XSS Protection](#html-escaping-and-xss-protection)
- [Best Practices](#best-practices)

## Variable Access Security

### Problem Description

⚠️ **Important**: By default, templates can access all global variables, including system variables and configuration information.

### Security Risks

- **Variable leakage**: templates can access all global variables
- **Sensitive information leakage**: database connection details, API keys and the like may be exposed
- **Variable overriding**: variables may be overridden, affecting program logic

### Solutions

#### Solution 1: Whitelist mode (recommended for production)

```php
// Configure a whitelist so only the specified variables can be accessed by the template
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];

// Usage stays the same
$GLOBALS['user'] = $user;
$GLOBALS['data'] = $data;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

**Advantages**:
- Balances security and ease of use
- Only the specified variables can be accessed by the template
- Recommended for production

#### Solution 2: Explicit passing mode (most secure)

```php
// Pass variables explicitly for full control over variable access
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

**Advantages**:
- Most secure, with full control over variable access
- Does not rely on global variables
- Suited to scenarios with high security requirements

### Security Recommendations

1. **Development environment**: the fully open mode (default) may be used for convenient debugging
2. **Production environment**: whitelist mode or explicit passing mode is recommended
3. **High security requirements**: use explicit passing mode for full control over variable access
4. **Untrusted template sources**: explicit passing mode must be used, and PHP code blocks must be disabled

## Code Execution Security

### Problem Description

⚠️ **Important**: the following syntax allows arbitrary PHP code to be executed, so make sure the template source is trusted:

- `<!--{php}-->...<!--{/php}-->` - executes arbitrary PHP code
- `<!--{set ...}-->` - sets variables, and can execute code
- `<!--{include ...}-->` - includes PHP files
- `{echo expression}` / `{|func:args}` (v1.19.0) - call any PHP function / static method and echo its return value
- `{CONST_NAME}` (deprecated) / `{'NAME'|constant}` / `{echo constant('NAME')}` - read PHP constants

### Security Risks

- **Arbitrary code execution**: templates can execute arbitrary PHP code
- **System access**: can access the file system, the database and more
- **Data leakage**: sensitive files can be read

### Security Recommendations

1. **Trusted template source**:
   - If the templates are written by developers, these features may be used
   - Make sure template file permissions are correct

2. **Untrusted template source**:
   - PHP code blocks must be disabled (where possible)
   - Use a whitelist mechanism to restrict which files may be included
   - Strictly validate template paths

3. **Production environment**:
   - If the template source is untrusted, these features should be disabled
   - Consider filtering this syntax during the template parsing stage

### Sandbox Mode and Policy Object (v1.11.0)

**Compile-time sandbox** (`tpl_sandbox`): once enabled, the compile stage rejects `php` blocks, the `include`
family of directives, and superglobal access:

```php
$GLOBALS['siteConf']['tpl_sandbox'] = true;
```

**Sandbox policy object** (`tpl_sandbox_policy`): a fine-grained whitelist applied while the sandbox is on—
`Zandy_Template_SandboxPolicy` provides four levels of control: functions/methods/properties/static calls,
with string-aware call-surface extraction (string literal contents are not misread as calls):

```php
$policy = new Zandy_Template_SandboxPolicy();
$policy->allowFunction('strtoupper')->allowFunction('date');
$policy->allowMethod('getName');        // object method whitelist
$policy->allowProperty('name');         // object property whitelist
$policy->allowStatic('MyClass::fmt');   // static call whitelist
$GLOBALS['siteConf']['tpl_sandbox'] = true;
$GLOBALS['siteConf']['tpl_sandbox_policy'] = $policy;
```

Call surfaces not on the whitelist are rejected at **compile time** (with a diagnostic carrying the template line number)
and never make it into the artifact.

**Sandbox semantics of `{| function output}`** (v1.19.0): the call expression (function name + arguments) goes
through the same security gate as `{echo}` (superglobals / dangerous constructs / policy whitelist); on top of that
it is **fail-closed** — with the sandbox on but no `tpl_sandbox_policy` configured, every function / static call in
`{|…}` is rejected (`{echo}` is a general expression form, and letting function calls through under the boolean
sandbox is its historical behavior, left unchanged; `{|}` is a pure call surface with no legacy, so the new syntax
does not inherit the loose side). To use it in sandboxed templates, whitelist the functions / static calls:

```php
$policy->allowFunction('date')->allowStatic('Helper::shout');
```

The runtime forms of constant output — `{|constant:'NAME'}`, and the filter channel `{'NAME'|constant}` with a
dynamic name or a literal undefined at compile time — also introduce a `constant()` call surface and need
`allowFunction('constant')` under a policy (a defined literal in `{'NAME'|constant}` is inlined at compile time and
has no call surface).
**The boolean sandbox is not a function sandbox**: with only `tpl_sandbox` on and no `tpl_sandbox_policy`
configured, the engine rejects just the `php` / `include` directives, superglobal access and dangerous language
constructs (backticks / include / require / eval) — **function calls such as** `{echo any_function()}` or
`{$rows|map:'func_name'}` **still pass** (historical behavior; `{|…}` is the fail-closed exception).
Untrusted templates always require a `tpl_sandbox_policy` whitelist.

**String / variable callbacks of the collection pipeline filters (v1.19.0 known limitation)**: the callback
argument of `map` / `filter` / `reduce` / `sort` may be a **function-name string** (`{$rows|map:'strtoupper'}`)
or a **variable** (`{$rows|map:$cb}`). Neither is a call surface the compiler can decide statically — the policy
whitelist only checks **expression-form** calls (functions inside an `fn(...) => …` callback body, `func(...)`
arguments), not the function a string / variable resolves to at runtime. In other words, under a policy sandbox
these two callback forms bypass the function whitelist: **for untrusted templates allow only arrow-function
callbacks** — a `registerValidator()` callback can intercept non-`fn(…)` callback arguments at compile time
(validators receive the source template; call `halt()` on a match).


### Sandbox and Plugin Boundary (v1.14.x)

**The sandbox audits template source text only, never code generated by plugins.**
The compile-time sandbox (`tpl_sandbox`) and policy whitelist inspect expressions/call
surfaces in the host template. Plugins (directive handlers, filters, validators,
before/after hooks) emit PHP code directly during the compile pipeline; that generated
code is not audited again by the sandbox. Therefore:

- **Enabling a plugin means trusting its code**: only load plugins from trusted sources;
  never load plugin files uploaded by users or writable by low-privilege roles.
- **Plugins must not splice template arguments into PHP expressions raw**: when a filter
  or directive handler treats an attribute value/argument as an expression, it must call
  `Zandy_Template::checkExpressionAllowed($expr, $line)` first to reuse the core
  superglobal / dangerous-construct / policy checks, then splice.
- Dynamic file paths produced by plugins need the same boundary checks
  (`isTemplatePathInTplDir()` / `isCachePathSafe()`); do not assume the sandbox covers them.

```php
// Correct way to use an attribute value as an expression in a directive plugin
if (strpos($value, '$') !== false || preg_match('/[A-Za-z_]/', $value)) {
    Zandy_Template::checkExpressionAllowed($value, $line); // halts if sandbox/policy rejects
}
```

**Tighter variable injection in the sandbox (V2-09)**: with `tpl_sandbox` enabled,
`extractTemplateVars()` injects only the variables explicitly passed via `$vars`; it no
longer injects `siteConf` or any global variables. Configuration needed by sandboxed
templates (such as `auto_escape`) should be prepared by the caller and passed explicitly.
Non-sandbox modes keep their historical semantics (open/whitelist/explicit unchanged).

### eval Syntax Fallback Switch (v1.11.0)

Compiled artifacts are by default include-executed after validation via a temporary file + `php -l`; when the environment lacks
both exec and opcache, the engine falls back to executing the compiled artifact through eval. eval will **fully execute**
the artifact once (equivalent in side effects to include)—if a template contains side-effecting operations (such as a php block
that writes to the database), take care in dual-execution environments. It can be explicitly disabled:

```php
$GLOBALS['siteConf']['tpl_eval_fallback'] = false;
// Once disabled, a dual-lacking environment (no exec and no opcache) degrades to unvalidated + an error_log notice
```

## Path Security

### Protection Mechanism

The template engine automatically validates:

- ✅ The template directory must be inside `tplBaseDir`
- ✅ The cache directory must be inside `tplCacheBaseDir`
- ✅ Path traversal attacks are prevented (checked with `realpath()`)

### Path Validation Code

```php
// Template path validation (validatePathInBase: boundary prefix comparison after realpath resolution)
$resolvedPath = realpath($path); // resolves ../, symbolic links and redundant separators
if ($resolvedPath === false) {
    self::halt('$tplDir is not a valid tpl path', true);
}
// Boundary check: the path equals the base directory (trailing separator stripped) or
// lives inside it ("base directory + directory separator" prefix). Never use a plain
// containment test such as stripos: the base string appearing mid-path can be
// constructed to bypass it, and trailing-separator differences would falsely reject
// "template directory == base directory".
$base = rtrim($tplBaseDir, '/\\');
if ($resolvedPath !== $base && 0 !== strpos($resolvedPath, $base . DIRECTORY_SEPARATOR)) {
    self::halt('$tplDir is not a valid tpl path', true);
}

// Cache path validation shares the same boundary semantics (realpath + prefix comparison);
// cache file writes additionally go through isCachePathSafe(): inside the cache
// directory (realpath boundary) and not a symbolic link.
// For targets that "do not exist yet but would exist after escaping", a lexical path
// check (resolving . and .. per segment, then prefix comparison) serves as the second boundary.
```

### Security Recommendations

1. **Configure the correct paths**:
   - Make sure `tplBaseDir` and `tplCacheBaseDir` are configured correctly
   - Use absolute paths to avoid relative path problems

### Boundary contract differences between entry points (clarified in v1.15.0)

| Entry point | When `tplBaseDir` is not configured | When configured |
|------|--------------------|--------|
| `outCache` / instance API | **Required** (missing → explicit error and halt) | Path boundary validation active |
| `outHTML` / `outEval` | Historical pass-through (fail-open) + **daily-deduplicated error_log notice** (since v1.15.0) | Path boundary validation active |

Without `tplBaseDir`, outHTML/outEval have no boundary baseline (validation is
skipped and the template directory may point anywhere). Since v1.15.0 this state
emits a daily-deduplicated error_log notice; once deployment is ready, set
`$GLOBALS['siteConf']['tplRequireBaseDir'] = true` to enforce it (missing →
refuse to render, fully aligning with the outCache contract). Configure
`tplBaseDir` in all production environments and enable `tplRequireBaseDir`
after upgrade verification.

2. **File permissions**:
   - Template files: read-only permission
   - Cache directory: writable permission, but restrict access

3. **Path validation**:
   - The engine already validates paths automatically, so no extra handling is needed
   - Just make sure the configured paths are correct

## HTML Escaping and XSS Protection

### Escape Policy

Zandy_Template uses **manual escaping** with a **default-escape switch**
since v1.17.0:

- **Default behavior**: no escaping (backward compatible)
- **Manual**: `{$var|escape}` / `{$var|raw}` per output

### Default Escape Switch (v1.17.0)

**Strongly recommended in production** — an XSS backstop when template
authors forget `|escape` (the escape-by-default equivalent):

```php
Zandy_Template::setDefaultEscape('html');
// or: $GLOBALS['siteConf']['tpl_default_escape'] = 'html';
```

| Item | Notes |
|---|---|
| Contexts | `html` / `js` / `url` / `css`; `''` off (default) |
| Coverage | All output forms (`{$var}` / `{echo}` / `{|func}` / filter chains / `{LANG}` / trans placeholders / the ICU plural `#`). Exceptions: `{CONST_NAME}` (deprecated form) and the compile-time-inlined form of `{'NAME'|constant}` are not escaped (the constant value is emitted as-is) — append `\|escape` explicitly when needed |
| Per-output opt-out | `{$var|raw}` (requires plugins/filters.php) |
| Block override | `<!--{autoescape js}-->` etc. override the base context |
| Raw regions | `<!--{php}-->` / `<!--{literal}-->` blocks untouched |
| Robustness | Array/null outputs render as warnings, not fatal errors |

With the switch off, products are byte-identical to historical behavior.

> ⚠️ **When to enable it**: set it **before the first template is compiled**. `tpl_default_escape` is not part of the
> compile cache-key signature — enabling it after products already exist (including the
> "deploy-time precompile → production with default escaping on" combination: `scripts/precompile.php`
> does not know the application's siteConf) reuses the old **unescaped products** until the template changes /
> the compiled cache is cleared / `forceRefreshCache=true`. The `auto_escape` key is part of the signature and
> is not affected.

### Unescaped-Output Audit (validate CLI `--audit`)

Escaping-intent audit for a template directory (informational report,
CI-friendly):

```bash
php scripts/validate.php ./templates --audit
php scripts/validate.php ./templates --audit --json   # for CI/tooling
```

Each variable output point is classified three ways:

| Class | Meaning |
|---|---|
| `escaped` | Explicit `|escape` in the chain, or inside an `<!--{autoescape ctx}-->` block |
| `raw` | Explicit `|raw` opt-out (an intentional trusted-content declaration) |
| `unannotated` | No escaping annotation — output is verbatim when `auto_escape` is off |

- Exclusion zones mirror engine semantics: `<!--{literal}-->` blocks,
  `<!--{* template comments *}-->`, and markdown code fences (display
  contexts are not executed) are not scanned;
- The audit is a **source-level static heuristic** — it reports escaping
  intent, not data safety (trusted content without escape is a legitimate
  engineering decision);
- The exit code is unaffected by audit findings (structural errors still
  exit 1); JSON mode emits per-point `files[].audit` arrays plus
  `audit_totals`.

**Recommended posture**: enable `tpl_default_escape` for new projects
(escape-by-default) and inventory existing projects with `--audit`, adding
`|escape` or marking `|raw` point by point according to data trust.

**Coverage**: the CLI audit classifies only `{$…}` variable / pipe output points (same rule as the engine's F-10:
starting with `$` / a quote / a digit); the `{echo …}` and `{|…}` direct-output forms are not part of the
three-way classification — to inventory those two direct-output forms use the API
`Zandy_Template::audit()` (classes `echo直出` / `函数直出` / `raw管道`, see api.en.md).
With `tpl_default_escape` enabled, `unannotated` points are in fact escaped at runtime — the audit classes
reflect **source intent**, not the effective configuration.


### Escaping Strategy

Zandy_Template adopts a **manual escaping** strategy:

- **Default behavior**: no escaping (keeps backward compatibility)
- **Escaping method**: add the `|escape` modifier manually when escaping is needed
- **Syntax**:
  - Escaped: `{$var|escape}` → `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`
  - Not escaped: `{$var}` → `$var`

### Usage Scenarios

#### Scenario 1: User input (must be escaped)

```html
<!-- User input must be escaped to prevent XSS attacks -->
Username: {$username|escape}
Comment: {$comment|escape}
Search keyword: {$keyword|escape}
```

**Why escaping is required**:
- User input may contain malicious scripts (such as `<script>alert('XSS')</script>`)
- Without escaping this leads to XSS attacks
- After escaping: `&lt;script&gt;alert(&#039;XSS&#039;)&lt;/script&gt;` (safe)

#### Scenario 2: Trusted content (may be left unescaped)

```html
<!-- Content generated by the system from a trusted source may be left unescaped -->
Title: {$title}
Description: {$description}
```

**When it is safe to skip escaping**:
- The content is generated by the system and does not come from user input
- The content has already been validated and sanitized
- The content source is fully trusted

#### Scenario 3: HTML content (needs special handling)

```html
<!-- If the variable contains HTML content, handle it according to the situation -->
<!-- Case 1: the HTML comes from user input, so it must be escaped -->
HTML submitted by the user: {$userHtml|escape}

<!-- Case 2: the HTML is system generated and needs to be rendered -->
System-generated HTML: {$systemHtml}
<!-- Note: make sure the content of $systemHtml is safe -->
```

**Best practices**:
- If the HTML comes from user input, it **must be escaped** (shown as plain text)
- If the HTML is system generated and needs to be rendered, it **may be left unescaped** (but the content must be safe)
- If users are allowed to submit HTML, process it with an HTML sanitizing library (such as HTMLPurifier) before output

### Escaping Implementation

The escaping feature is provided by the `filters` plugin:

```php
// Load the filters plugin
require_once 'plugins/filters.php';

// Or load it through the builtin plugin
require_once 'plugins/builtin.php';
```

**How escaping is implemented**:
```php
// Internal implementation
htmlspecialchars($var, ENT_QUOTES, 'UTF-8')
```

### Security Recommendations

1. **User input must be escaped**:
   ```html
   <!-- ✅ Correct: escape user input -->
   {$userInput|escape}
   
   <!-- ❌ Wrong: do not leave user input unescaped -->
   {$userInput}
   ```

2. **System content may be left unescaped**:
   ```html
   <!-- ✅ Acceptable: system-generated content -->
   {$systemTitle}
   {$systemDescription}
   ```

3. **Handle HTML content with care**:
   ```html
   <!-- ✅ Recommended: escape user HTML into plain text -->
   {$userHtml|escape}
   
   <!-- ⚠️ Careful: system HTML left unescaped (must be safe) -->
   {$systemHtml}
   ```

4. **Use filter chains**:
   ```html
   <!-- Multiple filters can be combined -->
   {$username|upper|escape}  <!-- uppercase first, then escape -->
   {$description|truncate:50|escape}  <!-- truncate first, then escape -->
   ```

### Common Mistakes

#### ❌ Wrong example 1: forgetting to escape user input

```html
<!-- Dangerous: user input left unescaped -->
Username: {$username}
Comment: {$comment}
```

**Risk**: if a user enters `<script>alert('XSS')</script>`, this leads to an XSS attack.

#### ✅ Correct example 1: escaping user input

```html
<!-- Safe: user input escaped -->
Username: {$username|escape}
Comment: {$comment|escape}
```

#### ❌ Wrong example 2: over-escaping system content

```html
<!-- Unnecessary: system content does not need escaping -->
Title: {$systemTitle|escape}
```

**Explanation**: although it causes no security problem, HTML entities (such as `&lt;`) will be displayed, affecting the visual result.

#### ✅ Correct example 2: leaving system content unescaped

```html
<!-- Correct: system content left unescaped -->
Title: {$systemTitle}
```

### Security Checklist

- [ ] Is all user input escaped with `|escape`?
- [ ] Is all data submitted through forms escaped?
- [ ] Are URL parameters and cookie data escaped?
- [ ] Is user data stored in the database escaped when output?
- [ ] Is HTML content handled according to its source (user input escaped, system generated may be left unescaped)?
- [ ] Is default escaping enabled (`tpl_default_escape` / `setDefaultEscape('html')`), or has `--audit` inventoried the unescaped output points of existing templates?
- [ ] If default escaping was enabled later, was the compiled cache regenerated under the enabled configuration (the key is not part of the cache-key signature)?

## Best Practices

### Development Environment

```php
// The fully open mode (default) may be used for convenient debugging
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

### Production Environment

```php
// Recommended: whitelist mode
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

### High Security Requirements

```php
// Recommended: explicit passing mode
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### Untrusted Template Source

If the template source is untrusted, you must:

1. **Use explicit passing mode**:
   ```php
   $html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
       'user' => $user
   ]);
   ```

2. **Disable PHP code blocks** (where possible):
   - Filter the `<!--{php}-->` syntax during template parsing
   - Or use the template validation mechanism

3. **Strictly validate template paths**:
   - Make sure template files are inside the allowed directories
   - Use a whitelist mechanism to restrict which files may be included

## Security Checklist

- [ ] Does production use whitelist mode or explicit passing mode?
- [ ] Are template file permissions correct (read-only)?
- [ ] Are cache directory permissions correct (writable but access restricted)?
- [ ] Is the template path configuration correct?
- [ ] Are PHP code blocks disabled if the template source is untrusted?
- [ ] Are `includeTemplate()` or `getTemplateVars()` used instead of a direct `extract($GLOBALS)`?

## Output Escaping and Static Text

### What auto_escape Covers

When `$GLOBALS['siteConf']['auto_escape'] = true`:

- **Automatically escaped**: variable output syntax such as `{$var}` and `{$var|upper}` (only braces starting with `{$`)
- **Not escaped**: `{echo ...}`, chain-less `{|func}` (v1.19.0, same tier as `{echo}`), `{LANG key}`, `{CONSTANT}` (deprecated form), `<!--{php}-->` blocks, and sub-template output from include
  (the `autoescape` context block is the exception: `{LANG}` and `trans` output inside it are context-escaped,
  and an explicit `|escape` is not escaped a second time)
- **Unaffected**: ordinary curly braces in CSS/JS (`.a{color:red}`, `{a:1}`)—auto_escape only recognizes the `{$` prefix

### Static Text Preserved Verbatim

Static text in a template is output literally: `$total`, `\n`, `\t`, `${user}` and the like are not subject to PHP interpolation or escaping
(historical versions handed such text to heredoc interpolation, silently corrupting the content).

Note the exception: the `{$var}` form is the template variable output syntax (it is interpolated); if you need to output
the literal `{$` characters in text, use the `{echo '{'}` combination or reword the copy.

### Template Path and Cache Path

- Template names undergo traversal validation (components such as `../` are rejected), but a whitelist routing map is still recommended
  rather than concatenating request parameters directly into the template file name
- Before any filesystem call, template names reject NUL bytes and names longer than 4096 bytes (PHP 8 throws `ValueError` for paths
  containing NUL); directory/cache paths are subject to the same limits
- HTTP_HOST is sanitized against a whitelist before being joined into the compiled cache subdirectory; in production it is recommended to also
  pin the Host at the web server layer (such as an Nginx `server_name` check) or define a `PROJECT_NAME` constant
- A `$cacheDir` passed explicitly must be inside the `tplCacheBaseDir` configuration directory (the boundary check is enforced)
- Engine-created cache directories are 0755 and cache files 0644 (earlier versions used 0777); temporary files use `tempnam()` random
  names inside the target directory and are re-checked to not be symlinks before writing

### Error Pages (V2-10)

With `tpl_debug` off (production default), fatal error pages for missing templates / syntax errors show only the template name and a
generic notice — **no deployment absolute paths or compiled-artifact line contents**. Full diagnostics go to `error_log` for operators.
For development, enable:

```php
$GLOBALS['siteConf']['tpl_debug'] = true; // error pages keep paths/artifact lines/details
// or define the TPL_DEBUG constant
```

## More Information

- [Usage Guide](usage.md) - Detailed usage instructions
- [API Reference](api.md) - Complete API documentation
- [Syntax Reference](syntax.md) - Complete template syntax
- [Performance Optimization Guide](performance.md) - Performance optimization tips and best practices
