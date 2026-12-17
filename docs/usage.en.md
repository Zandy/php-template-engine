# Usage Guide

This document provides a detailed usage guide for the Zpte template engine.

## Table of Contents

- [Installation and Configuration](#installation-and-configuration)
- [Quick Start](#quick-start)
- [Variable Passing Methods](#variable-passing-methods)
- [Usage Scenarios](#usage-scenarios)
- [Best Practices](#best-practices)

## Installation and Configuration

### Installation

#### Option 1: Using Composer (recommended)

```bash
composer require zandy/php-template-engine
```

**Note**:
- Composer 2.x itself requires PHP 7.2.5+; if your project uses PHP 5.6 - 7.2.4, use Composer 1.x or the manual installation method
- The template engine itself supports PHP 5.6 - 8.6

#### Option 2: Manual installation

1. Download the `Template.php` file
2. `require_once 'Template.php'` in your code
3. To use plugins, `require_once` the corresponding plugin files manually

### Basic Configuration
### Delimiter Configuration

> The 4 delimiter constants (`ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT/RIGHT`,
> `VAR_LEFT/RIGHT`) can be pre-defined before requiring the engine — square
> brackets, braces, `[% %]`, any reasonable combination with automatic
> lexical disambiguation. See "Delimiter Configuration" in syntax.en.md.
> Defaults require no configuration.


The `$GLOBALS['siteConf']` configuration must be set:

```php
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => '/path/to/templates/base',      // template base directory
    'tplCacheBaseDir' => '/path/to/cache',          // cache base directory (HTML cache is also written here by default; with or without a trailing slash)
    'cacheHTMLDir' => '/path/to/cache/html',        // optional: dedicated directory for HTML cache, falls back to tplCacheBaseDir when unset
    'tplDir' => '/path/to/templates',               // current template directory
);
```

### Configuration Reference

- `tplBaseDir` - Template base directory, used for path validation
- `tplCacheBaseDir` - Cache base directory, used for path validation (HTML cache is also written here by default; with or without a trailing slash)
- `cacheHTMLDir` - Optional, dedicated directory for HTML cache (only a non-empty string counts as a valid setting; falls back to `tplCacheBaseDir` when unset)
- `tplDir` - Current template directory, the lookup path for template files
- `tplCacheMaxTime` - Cache expiry time (seconds), 3 hours by default
- `tpl_lock_timeout` - Optional, total wait timeout for the compile lock (seconds), 30 by default.
  When the lock holder is stuck (debugger freeze, `php -l` hang, NFS stall), waiters degrade to
  lock-free compilation after the timeout and emit an `error_log` warning instead of queueing forever
- `tpl_product_syntax` - optional, product static-block syntax in four forms: `'quote'` (default since v1.20.0 — pure-PHP artifact, zero mode switches; artifact -32%, compile 2.1×), `'heredoc'` (`echo <<<EOB` form, byte-identical to historical versions, kept as an option), `'nowdoc'` (`echo <<<'EOB'` literal form, zero escaping of static text) and `'native'` (PHP-native inline HTML + `<?php ?>` islands). All four forms render **byte-identical output**; they differ in product shape — render performance: **in steady state (opcache on) the four forms are on par** (100KB single-worker 24.7-26.7K, 6-worker 64-67K renders/s, ±6%; 200KB text-page 0.06–0.08ms), **while opcache-off or the 2s post-deploy window still shows per-form gaps** (CLI 200KB text-page: opcache-off quote 0.46 / heredoc 0.84 / nowdoc 0.67 / native 0.39ms, native -54% vs heredoc; prot2 0.46 / 0.92 / 0.65 / 0.35, -62%; FPM agrees, prot2 native 0.72 is an outlier) — real recompile cost inside the deploy window, not a probe artifact. With `$` in static text, nowdoc/quote/native are all escape-free and readable; with `<?` in content, native splits it out into a fallback echo island automatically. The switch is isolated in the cache key via the compile config signature — old-shape products are never reused.
- Component cache & streaming defer options (v1.22.0):
  - `cache="seconds"` / `cache-key` / `cache-tags` on `component`/`embed` enable component output caching (static bodies only; keys cover skeleton/dependency chain/engine config/side-effect-free attrs digest, TTL, and normalized tags; flat `cache/fragments/*.cache` compatible with `zpte_clear_cache_by_tag` and `setFragmentCacheStore` PSR-16 hooks). Non-positive/non-expression `cache` and `defer` values outside `append/script/event/esi` remain legacy component attributes; component caching is disabled when attrs contain objects (including closures), resources, or excessively deep arrays, preventing cross-process object-ID collisions
  - `append` child defers inside component caches and `<!--{cache}-->` fragments are inlined before writing; non-`append` children (`script`/`event`) cannot produce request-independent cache entries and halt explicitly, preventing request-scoped placeholders or incomplete HTML from being cached. Signed `defer="esi"` includes are likewise refused to prevent `exp` expiry, and `defer="esi"` cannot be combined with `cache`. Long-lived workers (Swoole/RoadRunner) should call `zpte_defer_reset()` at request boundaries to clear manual queues and render state
  - `tpl_defer_allow_script` - allow `defer="script"` replacement scripts (**strict `true`** only; default false; both cache misses and hits suppress script content while disabled, and existing artifacts enforce it at runtime)
  - `tpl_defer_csp_nonce` - CSP nonce for `defer="script"` (required under strict CSP, escaped with `ENT_QUOTES`; send the same nonce in your CSP header)
  - `tpl_defer_secret` - HMAC-SHA256 secret for `defer="esi"` (halts explicitly when missing)
  - `tpl_defer_esi_base` / `tpl_defer_esi_ttl` - ESI origin path prefix (default `/_zpte/esi`) and signature TTL in seconds (default 60); emits a signed include comment; sign/verify via `zpte_defer_sign_esi_params` / `zpte_defer_verify_esi_params` (the edge side owns parsing/routing; no built-in router)
  - `tpl_defer_event_format` - `defer="event"` frame format (default SSE; `'jsonl'` for fetch streams, not EventSource)
  - Streaming entry points `Zpte::stream()` / `Zpte::outStream()`: real FPM streaming requires setting headers before any output and avoiding full framework output capture, `zlib.output_compression`, and Nginx `fastcgi_buffering` (send `X-Accel-Buffering: no`); prefer `tpl_error_mode='exception'` so deferred failures never mix error pages into the stream
- `tpl_freshness_mode` - freshness scope (v1.20.0): `'strict'` (default, fingerprint 1s TTL window + metadata fast-path) / `'fast'` (skips the non-tie fingerprint; aged deployments −27%) — neither mode reopens the CI-2317 collision window;
- `tpl_include_max_depth` - Optional, maximum nesting depth of `template` directive includes, 32 by default.
  Exceeding the limit or detecting an include cycle (the same template reappearing in the include stack)
  halts with a clear diagnostic instead of recursing until memory is exhausted
- `contentIntegrityCheck` - Optional, compiled cache content integrity check (off by default).
  Once enabled, the md5 of the template content (ZPTE-TPL-MD5) and the static dependency-chain fingerprint (ZPTE-DEPS-MD5, written by default since v1.21.2 covering literal extends/embed/component/template targets) are embedded in the artifact header, and on a hit a content
  comparison replaces the mtime comparison: scenarios such as a rolled-back/lost template mtime or same-second precision boundaries are all immune,
  any content change always triggers recompilation and unchanged content is never falsely invalidated.
  Overhead is about 34µs per request (measured with a 15KB template); once enabled, old-format cache entries (without a check header) are
  automatically invalidated and recompiled to fill the gap. The constant `define('TPL_CONTENT_INTEGRITY_CHECK', true)` can also be used
- `alarmEmailThrottle` - Optional, throttle window for alarm emails (seconds), 300 by default, set to 0 to
  disable throttling (introduced in v1.10.0). When a severe error triggers an alarm email, only one email is sent per error signature
  (md5 of the message body) within the window, preventing alarm-channel bombardment during bulk
  upgrades or broken-template incidents; the severity gating (only severe errors send mail) is unaffected by this key
- `tpl_debug_full` - Optional, capability gate for the `full`/`all` arguments of the
  `<!--{debug-info}-->` directive (boolean, off by default, introduced in v1.7.1). `tpl_debug` must also be enabled for any
  output; when this key is off, full/all degrade to basic info (variable dumps and call stacks
  are not emitted)
- `tpl_cache_host_whitelist` - Optional, host segment whitelist for compiled cache directories (array of
  strings, introduced in v1.14.0). When configured, compiled artifacts for hosts in the list (case-insensitive) are stored in their own
  `<tplCacheBaseDir>/zptec/<host>/` segment, everything else goes to
  `zptec/default/`; when unset, `zptec/default/` is used as well. **Since v1.19.0 the
  cache directory prefix is `zptec/` (was `ztec/`)** — after upgrading, old artifacts are
  simply not read and the first render recompiles everything; the old `ztec/` directory can
  be deleted once no rollback is planned. (host isolation is handled by the
  md5 salt of the cache key — random Host headers no longer create new directories). When the `PROJECT_NAME` constant is defined,
  segmentation follows the project name and takes precedence over this key
- `tplRequireBaseDir` - Optional, path-boundary strictness switch (boolean, off by
  default, introduced in v1.15.0). When true, outHTML/outEval refuse to render if
  `tplBaseDir` is not configured (fail-closed, aligning with the outCache
  contract); when off, the historical pass-through is kept with a daily-deduplicated
  error_log notice. Recommended once your deployment is ready. See
  "Template root boundary" in security.en.md
- `forceRefreshCache` - Optional, global force-refresh switch (boolean, off by
  default, present since the first engine release). When true, all outCache/outHTML
  calls behave as force-refresh (equivalent to passing forceRefreshCache=true on
  every call, no per-call-site changes); the constant `TPL_FORCE_CACHE` enables it
  equivalently. Typical use: CI warm-up verification, full recompilation during
  release windows; merged under the concurrent compile lock when actually waited
  (v1.14.0)
- `tpl_default_escape` - optional, default output-escape context (introduced in v1.17.0).
  With `'html'` (recommended) every output form (`{$var}` / echo / `{|func}` / filter chains / trans
  placeholders / the ICU `#`) escapes by default (XSS backstop) and `|raw` exempts per output;
  unset keeps the historical non-escaping behavior. Equivalent API: `Zpte::setDefaultEscape('html')`
  (the static setting takes precedence over this key). See security.en.md. This key is part of the compile
  cache-key signature (since v1.19.0) — toggling it invalidates existing products automatically; no manual
  cache clearing is needed
- `tpl_default_locale` - optional, locale used for the CLDR category decision of ICU plural blocks (introduced in
  v1.19.0, e.g. `'ru'` / `'zh'` / `'en'`): `{$n, plural, …}` picks its zero/one/two/few/many/other category by
  this locale; unset falls back to English-style rules (n=1 → one). Read at render time — switching needs no recompile
- `tpl_error_lang` / `tpl_error_mode` - optional, language of structural diagnostic messages (`'zh'` default /
  `'en'`; third-party packs register via `registerErrorMessages()`) and failure mode (`'halt'` default /
  `'exception'`, v1.18.0) — see "Error message language & exception mode" below
- `tpl_sandbox_policy` - optional, sandbox policy config array (takes effect with `tpl_sandbox` on).
  The array form is converted automatically into a `ZpteSandboxPolicy` object
- `setFragmentCacheStore` - optional, external storage hooks for the fragment cache (introduced in v1.17.0;
  an API call, not a config key). After registering the exists/read/write hooks the fragment data layer is
  delegated to external storage (for a PSR-16 adapter see the zpte-cache-psr16 bridge); without registration
  file storage is kept. Note: it does not apply to the compiled-product cache (outCache) — products must be
  real files (include + opcache constraint)

## Quick Start

### Basic Usage

```php
// If using Composer
require_once 'vendor/autoload.php';

// If installed manually
require_once 'Template.php';

// Configuration
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => '/path/to/templates/base',
    'tplCacheBaseDir' => '/path/to/cache',
    'tplDir' => '/path/to/templates',
);

// Option 1: return an HTML string (recommended)
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
echo $html;

// Option 2: include directly (displays the result immediately)
include Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
```

## Variable Passing Methods

The template engine supports three variable passing methods, which you can choose from according to your security needs:

### Method 1: Fully open mode (default, backward compatible)

```php
// Use global variables (simplest, backward compatible)
$GLOBALS['user'] = $user;
$GLOBALS['data'] = $data;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
```

**Characteristics**:
- ✅ Zero learning curve, simple to use
- ⚠️ Templates can access all global variables (including system variables)
- ⚠️ Suited to development environments or scenarios where the template source is trusted

### Method 2: Whitelist mode (recommended for production)

```php
// Configure a whitelist so only the specified variables can be accessed by the template
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];

// Usage stays the same
$GLOBALS['user'] = $user;
$GLOBALS['data'] = $data;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
```

**Characteristics**:
- ✅ Balances security and ease of use
- ✅ Only the specified variables can be accessed by the template
- ✅ Recommended for production

### Method 3: Explicit passing mode (most secure)

> **Passing arguments between templates (v1.12.0)**: the template directive supports with= argument passing and only isolation—
> `<!--{template child.zpte.htm with=["k"=>$v]}-->` (inherited context + with overrides),
> `<!--{template child.zpte.htm with=[...] only}-->` (pass only with, no inheritance),
> `<!--{template child.zpte.htm only}-->` (empty-context isolated inclusion).
> See "template argument passing" in syntax.md.

### Method 3.1: On-demand plugins (v1.12.0)

The six feature plugins are **not** part of the builtin auto-load chain; include them explicitly on demand:

```php
require_once 'plugins/pagination.php';  // pagination page_links
require_once 'plugins/asset.php';       // asset versioning asset
require_once 'plugins/text.php';        // slug/excerpt/mask
require_once 'plugins/number.php';      // filesize/money/percent
require_once 'plugins/nav.php';         // nav_active/query_merge
require_once 'plugins/seo.php';         // seo_meta/seo_og/seo_jsonld
```



```php
// Pass variables explicitly for full control over variable access
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data,
    'items' => $items
]);
```

**Characteristics**:
- ✅ Most secure, with full control over variable access
- ✅ Does not rely on global variables
- ✅ Suited to scenarios with high security requirements

### Configuration Reference

The variable extraction mode is configured through `$GLOBALS['siteConf']['template_vars_mode']`:

- `'open'` (default): fully open mode, extracts all global variables
- `'whitelist'`: whitelist mode, extracts only the specified variables
- `'explicit'`: explicit mode, uses only explicitly passed variables

**Note**:
- If variables are passed explicitly through the API (the `$vars` parameter of `outString()`), the configuration is ignored and the explicit variables are used directly
- The `siteConf` variable is always included (the template engine needs it)

## Usage Scenarios

### Scenario 1: Procedural usage (file top level)

```php
<?php
// index.php - file top level
require_once 'Template.php';

$tplDir = '/path/to/templates/';
$cacheDir = '/path/to/cache/';

// Option 1: use global variables (backward compatible)
$GLOBALS['user'] = $user;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);

// Option 2: pass explicitly (recommended, safer)
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);
```

### Scenario 2: Usage inside a function

```php
<?php
// functions.php
function renderUserProfile($userId) {
    $tplDir = '/path/to/templates/';
    $cacheDir = '/path/to/cache/';
    
    // Fetch data (local variables)
    $user = getUserById($userId);
    $posts = getUserPosts($userId);
    $stats = getUserStats($userId);
    
    // Recommended: pass explicitly (avoids polluting global variables)
    return Zpte::outString('user_profile.zpte.htm', $tplDir, $cacheDir, false, [
        'user' => $user,
        'posts' => $posts,
        'stats' => $stats
    ]);
}
```

### Scenario 3: Usage inside a class method

```php
<?php
// Controller.php
class UserController {
    private $tplDir = '/path/to/templates/';
    private $cacheDir = '/path/to/cache/';
    
    public function showProfile($userId) {
        // Fetch data (local variables)
        $user = $this->getUserById($userId);
        $posts = $this->getUserPosts($userId);
        
        // Recommended: pass explicitly
        return Zpte::outString('user_profile.zpte.htm', $this->tplDir, $this->cacheDir, false, [
            'user' => $user,
            'posts' => $posts
        ]);
    }
    
    public function renderProfile($userId) {
        // Use includeTemplate() (suited to direct output)
        $user = $this->getUserById($userId);
        $posts = $this->getUserPosts($userId);
        
        Zpte::includeTemplate('user_profile.zpte.htm', $this->tplDir, $this->cacheDir, false, [
            'user' => $user,
            'posts' => $posts
        ]);
    }
}
```

### Scenario 4: Using outCache() + include

```php
<?php
// Procedural usage
$GLOBALS['user'] = $user;
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars());  // uses the configured mode
include $cacheFile;

// Usage inside a function (recommended)
function renderPage() {
    $user = getUser();
    
    // Option 1: use includeTemplate() (most recommended)
    Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, [
        'user' => $user
    ]);
    
    // Option 2: use the getTemplateVars() helper
    $cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
    extract(Zpte::getTemplateVars(['user' => $user]));
    include $cacheFile;
}
```

### Scenario 5: Using template test (Tests) syntax

```html
<!-- user_list.zpte.htm -->
<!--{if $users is array and is not empty}-->
    <ul>
        <!--{loop $users as $user}-->
            <li>
                <!--{if $user is not null}-->
                    <strong>{$user['name']}</strong>
                    <!--{if $user['email'] is not empty}-->
                        <span>{$user['email']}</span>
                    <!--{/if}-->
                <!--{else}-->
                    <em>User does not exist</em>
                <!--{/if}-->
            </li>
        <!--{/loop}-->
    </ul>
<!--{elseif $users is null}-->
    <p>Failed to load data</p>
<!--{else}-->
    <p>No users yet</p>
<!--{/if}-->
```

**Explanation**:
- Use `is array` to check whether a variable is an array
- Use `is not empty` to check whether a variable is not empty
- Use the chained syntax `and` or `&&` to join multiple tests
- Improves code readability and reduces errors

### Scenario 6: Using macro definitions (Macros)

```html
<!-- Define a macro: format a date -->
<!--{macro name="formatDate" date="" format="Y-m-d"}-->
    <span class="date">{echo date($format, strtotime($date))}</span>
<!--{/macro}-->

<!-- Define a macro: show a user information card -->
<!--{macro name="userCard" user="" showEmail="true"}-->
    <div class="user-card">
        <h3>{$user['name']}</h3>
        <!--{if $showEmail == "true"}-->
            <p>{$user['email']}</p>
        <!--{/if}-->
    </div>
<!--{/macro}-->

<!-- Call a macro: using string arguments -->
<p>Publish date: <!--{call name="formatDate" date="2026-01-15" format="Y-m-d H:i:s"}--></p>

<!-- Call a macro: using variable arguments -->
<p>Publish date: <!--{call name="formatDate" date="$postDate" format="Y-m-d"}--></p>

<!-- Call a macro: multiple arguments -->
<!--{call name="userCard" user="$currentUser" showEmail="false"}-->

<!-- Use a macro inside a loop -->
<!--{loop $users as $user}-->
    <!--{call name="userCard" user="$user" showEmail="true"}-->
<!--{/loop}-->
```

**The plugin must be loaded before use**:
```php
require_once 'plugins/macros.php';
```

**Explanation**:
- Macro definitions let you define reusable code blocks, similar to functions
- Argument passing is supported; arguments may be string literals or variables
- Default argument values are supported and can be overridden at call time
- Macros are processed at compile time, with zero runtime overhead
- Suited to repeated UI components (such as user cards, date formatting and so on)

### Scenario 7: Function output and constants ({|…}, v1.19.0)

```html
{|date:'Y-m-d H:i:s'}                    <!-- function output: echo date('Y-m-d H:i:s'); -->
{|strtoupper:$title|escape}              <!-- colon arguments + filter chain (isomorphic to {$var|filter}) -->
{|round($price, 2)}                      <!-- parenthesis arguments: native parentheses kept as-is -->
{|App\Support\Str::upper:'hi'}           <!-- static method (class name may contain a namespace) -->
{'PHP_VERSION'|constant}                 <!-- constant filter: defined literals are inlined at compile time -->
{$name|constant}                         <!-- dynamic constant name: resolved by constant() at runtime -->
```

**Explanation**:
- `{|` is a zero-ambiguity marker (mutually exclusive with the existing output-form prefixes); the tag body
  is scanned "quote-aware + bracket-balanced" — a `}` or `|` inside an argument literal never truncates the tag
- Escaping and security match `{echo}`: no chain = direct output (context-escaped inside autoescape blocks / the
  default escape context); with a chain = pipe semantics. The whole call expression goes through the sandbox /
  policy whitelist — **fail-closed under the sandbox**
- Replaces the deprecated `{time}` / `{now}` / `{date "format"}` / `{CONST_NAME}` (compile-time deprecation
  notice collected by `getDeprecations()`; the current version keeps them working, removal in the next MINOR)
- To print `{|` literally, put it inside a `<!--{literal}-->` block
- See "Function Output" and "PHP Constants" in syntax.en.md

### Scenario 8: Components and slots (component / slot / embed, v1.19.0)

```html
<!-- page (caller) -->
<!--{component name="alert.zpte.htm" type="danger"}-->
    Disk space is running low!
    <!--{slot name="footer"}-->Please clean the temp directory<!--{/slot}-->
<!--{/component}-->
```

The component template `alert.zpte.htm`:

```html
<div class="alert-{$type}">
    <!--{slot}-->(no content)<!--{/slot}-->
    <footer><!--{slot name="footer"}-->(no footer)<!--{/slot}--></footer>
</div>
```

**The plugin must be loaded before use** (a Composer install loads it automatically via `autoload.files`):
```php
require_once 'plugins/component.php';
```

**Explanation**:
- `name` is the component template path (tplDir-relative, same rule as the `template` directive); every other
  `k="v"` attribute becomes a component variable (**string scalars only**, never evaluated)
- A `<!--{slot}-->` inside the component template is the slot outlet: it emits the content injected by the caller,
  or the slot tag's own content when nothing was injected (the default); body content outside slot tags = default slot
- Slot content is rendered first **in the caller's scope** and then injected; the component template reads attribute
  variables such as `$type`
- `embed` is a synonym directive for `component`; components nest arbitrarily (runtime nesting depth is capped
  at 64 levels — beyond that the render is halted as a suspected self-referencing component recursion)
- After an exception during the capture phase, a long-running process may call `zpte_component_stack_reset()` to reset the stack explicitly
- See "Components and Slots" in syntax.en.md

### Scenario 9: Collection pipeline, plural blocks and loop empty states (v1.19.0)

```html
<!-- collection pipeline filters: column / filter / map / reduce / sort -->
{$rows|column:'name'|json}
{$rows|filter:fn($r) => $r['score'] >= 60|map:fn($r) => $r['name']|json}
{$nums|reduce:fn($c, $x) => $c + $x, 0}
{$rows|sort:fn($a, $b) => $b['score'] <=> $a['score']}
{$names|map:'strtoupper'}                <!-- function-name string callback (PHP 5.6 compatible) -->

<!-- ICU plural / select blocks: data-driven inline message formatting (complements the trans directive) -->
{$n, plural, =0 {no comments} one {1 comment} other {# comments}}
{$gender, select, male {Mr} female {Ms} other {Mx}}
{$count} {$noun|plural}                  <!-- plural filter (English rules only) -->

<!-- the three loop empty-state siblings: loop-else / foreach-else / for-else (run on zero iterations) -->
<!--{loop $rows AS $r}-->…<!--{loop-else}-->no data<!--{/loop}-->
<!--{for $i = 0; $i < count($rows); $i++}-->…<!--{for-else}-->no data<!--{/for}-->
```

**Explanation**:
- Callbacks are arrow functions (PHP 7.4+) or function-name strings; a brace-bodied closure collides with the
  `}` delimiter and fails at compile time
- The CLDR category of ICU plural blocks follows the siteConf `tpl_default_locale` (read at render time);
  `#` is the count placeholder; branch text compiles as plain text
- The else semantics of all three loops are unified — breaking out early is not an empty state and skips the else body
- See "Collection pipeline filters", "ICU MessageFormat Plural Block / Select Block" and "Loop else Semantics" in syntax.en.md

## Best Practices

### 1. Variable Passing

**Recommended**:
- **Inside functions/class methods**: pass variables explicitly to avoid polluting global variables
- **Procedural usage**: `$GLOBALS` or explicit passing may be used
- **Production environment**: use whitelist mode or explicit passing mode

**Not recommended**:
- Using `$GLOBALS` inside functions (pollutes global variables)
- Using fully open mode in production (security risk)

### 1.1 Plugin Loading Notes

- **Filters** (`|escape`, `|upper`, `|truncate` and so on) are provided by `plugins/filters.php`:
  with a Composer installation they are loaded automatically via `autoload.files`; **a manual installation requires you to `require_once` them yourself**,
  otherwise `{$var|escape}` reports an "unregistered filter" error at compile time
- **Composer full-load note**: `autoload.files` loads all built-in plugins
  (including template inheritance, fragment cache, debug-info and so on). In templates that do not use inheritance,
  `<!--{block}-->` tags are processed by the inheritance plugin according to standard semantics;
  if you need strictly on-demand loading, switch to a manual installation and include only the plugins you need

### 1.2 Debugging and PHP Capability Syntax

- The `<!--{debug-info}-->` family of directives is gated at runtime by `tpl_debug`: no output when disabled (production safe)
- `{echo ...}`, `{|func}` (v1.19.0), `<!--{php}-->` and `{CONSTANT}` are PHP capability syntax: the template source must be trusted;
  with the sandbox on (`tpl_sandbox` + `tpl_sandbox_policy`) every call surface in `{|…}` goes through the whitelist (fail-closed)
- `{CONSTANT}` referencing an undefined constant degrades safely to empty output (PHP 8 compatible) — this form is
  **deprecated since v1.19.0** (compile-time deprecation notice, removed in the next MINOR); use `{|constant:'NAME'}` /
  `{'NAME'|constant}` / `{echo constant('NAME')}` instead (an undefined constant then follows PHP semantics instead of printing an empty string);
  `{time}` / `{now}` / `{date "format"}` are deprecated at the same time — use `{|time}` / `{|date:'Y-m-d H:i:s'}` / `{|date:'format'}`
- `$`, `\n` and `${...}` in static text are output verbatim, without PHP interpolation

### 2. outCache Scenarios

**Recommended**:
- Use the `includeTemplate()` method (most recommended)
- Use the `getTemplateVars()` helper

**Not recommended**:
- Using `extract($GLOBALS)` directly (security risk)

### 3. Template Test (Tests) Syntax

**Recommended**:
- Use test syntax such as `is empty`, `is null` and `is array` to improve code readability
- Use the chained syntax `and`/`&&` or `or`/`||` to join multiple tests
- When checking arrays, use `is array and is not empty` to ensure the array exists and is not empty

**Example**:
```html
<!-- ✅ Recommended: use template test syntax -->
<!--{if $items is array and is not empty}-->
    <!-- process the array -->
<!--{/if}-->

<!-- ❌ Not recommended: mixed style (unsupported) -->
<!--{if $items is array && !empty($items)}-->
    <!-- this style causes a syntax error -->
<!--{/if}-->
```

**Not recommended**:
- Calling PHP functions directly inside `is` test syntax (such as `&& !empty($var)`)
- Use the chained syntax `and is not empty` instead

### 4. Macro Definitions (Macros)

**Recommended**:
- Use macro definitions to encapsulate repeated UI components (such as user cards, date formatting and so on)
- Set reasonable default values for macro arguments to improve ease of use
- Use macros inside loops to reduce duplicated code

**Example**:
```html
<!-- ✅ Recommended: define a reusable macro -->
<!--{macro name="userCard" user="" showEmail="true"}-->
    <div class="user-card">
        <h3>{$user['name']}</h3>
        <!--{if $showEmail == "true"}-->
            <p>{$user['email']}</p>
        <!--{/if}-->
    </div>
<!--{/macro}-->

<!-- Use the macro inside a loop -->
<!--{loop $users as $user}-->
    <!--{call name="userCard" user="$user"}-->
<!--{/loop}-->
```

**Not recommended**:
- Hard-coding values inside macro definitions (arguments should be used)
- Defining overly complex macros (they should be split into several simple macros)

### 4. Security Configuration

**Development environment**:
```php
// The fully open mode (default) may be used for convenient debugging
// No extra configuration needed
```

**Production environment**:
```php
// Whitelist mode is recommended
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];
```

**High security requirements**:
```php
// Use explicit passing mode
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### 4. HTML Escaping and XSS Protection

**Escaping strategy**:
- **Default behavior**: no escaping (keeps backward compatibility)
- **Escaping method 1**: enable `$GLOBALS['siteConf']['auto_escape'] = true` globally—`{$var}` output is escaped automatically (only affects the `{$...}` output syntax; `{...}` in CSS/JS is unaffected)
- **Escaping method 2**: add the `|escape` modifier manually when escaping is needed (⚠️ filters are provided by `plugins/filters.php`, which must be loaded before use, otherwise `{$var|escape}` fails to compile)
- **Escaping method 3** (recommended): the default-escape switch `tpl_default_escape = 'html'` (v1.17.0) —
  every output form escapes unless exempted, `|raw` exempts per output; for existing templates run
  `php scripts/validate.php <dir> --audit` to inventory unescaped output points (v1.19.0)

**Usage scenarios**:

1. **User input (must be escaped)**:
   ```html
   <!-- ✅ Correct: escape user input to prevent XSS attacks -->
   Username: {$username|escape}
   Comment: {$comment|escape}
   Search keyword: {$keyword|escape}
   ```

2. **System content (may be left unescaped)**:
   ```html
   <!-- ✅ Acceptable: system-generated content -->
   Title: {$title}
   Description: {$description}
   ```

3. **Filter chains**:
   ```html
   <!-- Multiple filters can be combined -->
   {$username|upper|escape}              <!-- uppercase first, then escape -->
   {$description|truncate:50|escape}    <!-- truncate first, then escape -->
   ```

**Security tips**:
- ⚠️ **User input must be escaped** to prevent XSS attacks
- ✅ **System content may be left unescaped**, but the content must be safe
- 📖 For more security advice please refer to the [Security Guide](security.md#html-escaping-and-xss-protection)

### 5. Untrusted Template Source

If the template source is untrusted, you must:
1. Use explicit passing mode
2. Disable PHP code blocks (where possible)
3. Strictly validate template paths
4. **All user input must be escaped** (using `|escape`)

## Local Development Workflow

### Dev server (scripts/dev-server.php)

Template development without an IDE — static files + template rendering + hot reload:

```bash
php scripts/dev-server.php --tpl-dir ./templates --doc-root ./public --entry index.zpte.htm
```

- Template pages get a hot-reload probe injected automatically: the browser reloads
  when templates change (template-tree fingerprint polling);
- `?tpl=<name>` switches the rendered template ad hoc; files in the static dir are
  served directly by the built-in server;
- Render errors get a dedicated error page (dev diagnostics); binds `127.0.0.1:8080` by default.

### Structure diagnostics CLI (scripts/validate.php)

```bash
php scripts/validate.php ./templates --quiet   # batch structure check (non-zero exit = defects)
php scripts/validate.php ./templates --audit            # unescaped-output audit (v1.19.0)
php scripts/validate.php ./templates --audit --json     # JSON: per-point files[].audit + audit_totals
```

### Test coverage (scripts/coverage.php, zero-dependency PCOV)

```bash
php scripts/coverage.php --tests TransIcuTest.php --out /tmp/cov.txt
# Requires pcov loadable in child processes (pecl install pcov); the report
# gives executable-line approximation / hits / coverage rate / uncovered ranges.
# Subprocess cases (runPhp compile checks) are outside the collection scope.
```

### Template usage graph (scripts/map.php)

```bash
php scripts/map.php --tpl-dir ./templates                 # incoming counts / orphans / freq
php scripts/map.php --tpl-dir ./templates --orphans       # list unreferenced templates only
php scripts/map.php --tpl-dir ./templates --format=dot    # Graphviz reference graph
```

### Error message language & exception mode (error-system modernization)

```php
// Language: 'zh' default | 'en'; third-party packs via registerErrorMessages(), activated by key
Zpte::setSiteConfValue('tpl_error_lang', 'en');
// Mode: 'halt' default | 'exception' (compile diagnostics throw ZpteError, catchable in-process)
Zpte::setSiteConfValue('tpl_error_mode', 'exception');
// Restore default
Zpte::clearSiteConfValue('tpl_error_lang');

// Instance API: constructor options are equivalent; set anytime afterwards
$engine = Zpte::engine(array('tpl_error_lang' => 'ja', 'tpl_error_mode' => 'exception'));
$engine->setConfig('tpl_error_lang', 'en'); // runtime switch (null = fall back)
```

- Diagnostic codes: `ZPTE101-107` canonical;
- Deployment-fixed language: `define('ZPTE_ERROR_LANG', 'en')`;
- Language-pack registration & full semantics: [api.en.md](api.en.md#registererrormessages).

### Version matrix check (scripts/check-versions.php)

```bash
php scripts/check-versions.php            # report mode (docs/versions.md vs local tags)
php scripts/check-versions.php --strict   # release gate (exit 1 on mismatch)
```

## More Information

- [API Reference](api.md) - Complete API documentation
- [Syntax Reference](syntax.md) - Complete template syntax
- [Security Guide](security.md) - Secure usage guide
- [Performance Optimization Guide](performance.md) - Performance optimization tips and best practices
- [Plugin Development Guide](../plugins/README.md) - Detailed plugin development instructions
- [Example Code](../examples/README.md) - Usage examples
