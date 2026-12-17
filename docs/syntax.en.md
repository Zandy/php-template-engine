# Template Syntax Reference

This document is the complete syntax reference for the Zpte template engine.

## Contents

- [Delimiter Rules](#delimiter-rules)
- [Variable Output](#variable-output)
- [Loops](#loops)
- [Conditionals](#conditionals)
- [Switch Statement](#switch-statement)
- [Template Inheritance](#template-inheritance)
- [Macro Definitions](#macro-definitions)
- [Template Inclusion](#template-inclusion)
- [Components and Slots (component / slot / embed)](#components-and-slots-component--slot--embed)
- [File Inclusion](#file-inclusion)
- [Expressions and PHP Code](#expressions-and-php-code)
- [Function Output ({|func})](#function-output-func)
- [Time Functions](#time-functions)
- [PHP Constants](#php-constants)
- [Language Packs](#language-packs)
- [ICU MessageFormat Plural Block / Select Block](#icu-messageformat-plural-block--select-block)
- [Template Comments](#template-comments)

## Delimiter Rules

### Logic Control Statements

Use `<!--{ }-->` (wrapped in an HTML comment, so browser previews keep the page structure intact)

**Applies to**:
- `if`, `for`, `foreach`, `loop`, `switch`
- `template`, `include`, `include_once`
- `php`, `set`

**Example**:
```html
<!--{if $condition}-->
<!--{loop $items as $item}-->
<!--{template header.zpte.htm}-->
```

### Variable Output

Use `{ }` (concise, does not break the structure)

**Applies to**:
- `{$var}`, `{$array['key']}`
- `{|func}`, `{|func:'arg'}`, `{|Class::method}` (function output, v1.19.0)
- `{time}`, `{now}`, `{date}` (deprecated since v1.19.0 — use `{|func}`)
- `{echo}`, `{LANG}`

**Example**:
```html
{$user['name']}
{echo date('Y-m-d')}
{|date:'Y-m-d'}
{time}
```

### Delimiter Configuration (Fully Combinable)

The 4 delimiter constants can be pre-defined before requiring the engine (defaults above apply when not defined):

```php
<?php
// Must be defined BEFORE requiring Template.php (the engine guards with defined()
// and never overwrites externally pre-defined values)
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '[%');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', '%]');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '{$');
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '$}');

require_once 'Template.php';
```

**Combination rules and automatic disambiguation** — the LOGIC and VAR left delimiters fall into three relationships; the lexer disambiguates automatically:

| Relationship | Shape | Example | Disambiguation |
|------|------|------|----------|
| Separate | No overlap | `<!--{ }-->` + `{ }` | Pure position: earliest candidate wins |
| Same-position | Identical, or one is a prefix of the other | `{ }` + `{ }`, `[[ ]]` + `[[ ]]` | **Output form first**: `{$v}` / `{time}` / `{CONST}` / `{echo ...}` / `{LANG ...}` / `{|func}` / pipe recognized → output; otherwise → logic tag (`{if $x}` is logic, CSS `{color:red}` is static text) |
| Containment | LOGIC_LEFT ends with VAR_LEFT | `<!--{ }-->` + `{ }`, `[[{ }]]` + `{ }` | **LOGIC first**: complete pairing AND first word is a known directive name → logic tag; else if an output form is recognized → treated as VAR (`[[{$v}]]` → `[[` static + output + `]]` static); otherwise → directive kept verbatim |

**Compile-time validation** (on first use): any delimiter that is an empty string or contains a NUL byte → clear error and halt. Containment/same-position shapes are allowed (fallback disambiguation above).

**Examples** (common combos; the full syntax surface works identically):

```php
// Default: HTML-comment-wrapped logic + brace output
// <!--{if $x}-->...<!--{/if}--> and {$v}

// Square brackets (same shape for logic and output)
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '[[');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', ']]');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '[[');
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', ']]');
// [[if $x]]...[[/if]] and [[$v]]

// Mainstream brace style (same shape for logic and output)
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '{');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', '}');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '{');
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '}');
// {if $x}...{/if} and {$v}; CSS {color:red} stays static

// Percent tags + delimited variable output
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '[%');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', '%]');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '{$');
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '$}');
// [%if $x%]...[%/if%] and {$$v$}
```

Template comments, whitespace control modifiers and literal blocks all follow the LOGIC delimiters: `[%* note *%]`, `[%if $x-%]`, `[%literal%]...[%/literal%]`.

**Known limitations**:
- When LOGIC and VAR share the same shape (e.g. both `{ }`), braces in static text must be balanced (an unbalanced `{` is treated as a broken tag; balanced braces that are neither a directive name nor an output form — CSS/JS — stay static and are unaffected)
- When a logic tag body's first word looks exactly like an output form (starts with `$`, `|` right after the left delimiter, `time`/`now`/`date`/`echo`/`LANG`, or an ALL-UPPERCASE constant), it takes effect as output — avoid these shapes when naming plugin directives
- The chained expression / trailing condition of the `is` test syntax must not contain the first character of the right delimiter (default `}` — same as the historical behavior of the default combo)

## Variable Output

### Basic Syntax

```html
{$variable}                    <!-- simple variable -->
{$array['key']}               <!-- array access -->
{$object->property}           <!-- object property -->
{$array['key1']['key2']}      <!-- multi-dimensional array -->
{$object->method()->property} <!-- method chain -->
```

### Example

```html
<!-- output user information -->
<h1>{$user['name']}</h1>
<p>邮箱: {$user['email']}</p>
<p>年龄: {$user['profile']['age']}</p>
```

### HTML Escaping (Preventing XSS Attacks)

**Escaping strategies**:
- **Default behavior**: no escaping (kept backward compatible)
- **Automatic escaping**: enabled with the config `$GLOBALS['siteConf']['auto_escape'] = true`
- **Manual escaping**: add the `|escape` modifier by hand wherever escaping is needed
- **Disabling escaping**: the `|raw` filter turns automatic escaping off

**Syntax**:
```html
<!-- escaping: prevents XSS attacks -->
{$userInput|escape}

<!-- no escaping: system-generated content -->
{$systemContent}

<!-- automatic escaping (when auto_escape=true) -->
{$userInput}  <!-- escaped automatically -->

<!-- disable automatic escaping (when auto_escape=true) -->
{$systemContent|raw}  <!-- not escaped -->
```

**Usage scenarios**:

1. **User input (must be escaped)**:
   ```html
   <!-- ✅ correct: escape user input -->
   用户名：{$username|escape}
   评论：{$comment|escape}
   搜索关键词：{$keyword|escape}
   ```

2. **System content (may stay unescaped)**:
   ```html
   <!-- ✅ acceptable: system-generated content -->
   标题：{$title}
   描述：{$description}
   ```

3. **Filter chains** (multiple filters may be chained):
   ```html
   <!-- several filters can be combined; they run left to right -->
   {$username|upper|escape}              <!-- uppercase first, then escape -->
   {$description|truncate:50|escape}    <!-- truncate first, then escape -->
   {$text|lower|truncate:15|escape}     <!-- lowercase, then truncate, then escape -->
   ```
   
   **Filter chain execution order**:
   - filters run left to right
   - each filter's output becomes the input of the next filter
   - for example, `{$var|upper|escape}` produces `htmlspecialchars(strtoupper($var), ENT_QUOTES, 'UTF-8')`
   
   **Quoted parameter support** (use it when a parameter contains the `|` character):
   ```html
   {$var|truncate:"10|20"|escape}    <!-- double quotes: the parameter is "10|20" -->
   {$var|truncate:'10|20'|escape}    <!-- single quotes: the parameter is '10|20' -->
   {$var|truncate:10|escape}         <!-- no quotes: the parameter is 10 (backward compatible) -->
   ```
   
   **Notes**:
   - when a filter parameter contains the `|` character, the parameter must be wrapped in quotes
   - both single and double quotes are supported
   - the quotes are stripped automatically and the value is handed to the filter handler
   - escaped quotes are supported: `{$var|filter:"param\"value"|escape}`
   - multiple parameters are split at **top-level commas** — commas inside quotes / brackets are kept: in `{$n|number_format:2,".",","}` the thousands-separator argument `","` is passed intact (`1,234.57`); in `{$n|number_format:0}` the `0` is a valid argument (zero decimals, `1,235`)

4. **Collection pipeline filters** (data-transformation pipeline, returns new collections, v1.19.0):
   ```html
   {$rows|column:'name'}                                <!-- column extraction (array_column) -->
   {$rows|filter:fn($r) => $r['score'] > 60}            <!-- filter (closure, PHP 7.4+) -->
   {$rows|map:fn($r) => $r['name']}                     <!-- map (transform each item) -->
   {$nums|reduce:fn($a, $b) => $a + $b, 0}              <!-- aggregate reduce (closure, initial) -->
   {$items|sort:fn($a, $b) => $a['id'] <=> $b['id']}    <!-- sort (comparator closure) -->
   {$names|map:'strtoupper'}                            <!-- function-name string callback (PHP 5.6 compatible) -->
   ```
   
   **Notes**:
   - arguments are PHP expressions, compile-time sandbox-checked (same gate as the
     expression passthrough) and embedded into the product — zero eval;
   - two callback forms: **arrow functions** `fn($x) => …` (PHP 7.4+) or a **function-name
     string** `'strtoupper'` / bare name `map:strtoupper` (PHP 5.6 compatible). A brace-bodied
     `function ($x) { return …; }` collides with the right delimiter `}` — the compile fails
     with "filter chain expression is not valid PHP";
   - `map`/`filter` preserve association keys; `filter` without arguments keeps truthy values;
     `sort` without a comparator sorts values ascending keeping keys, with a comparator it rebuilds the index;
   - `reduce` splits "callback, initial" at the top-level comma (the initial value defaults to
     `0` when omitted; the bracket-aware splitter handles commas inside the callback);
   - `|` inside callback expressions: bitwise-or / nested calls **inside parentheses are not split** (e.g. `map:fn($x) => ($x | 2)`); an **unparenthesized bitwise-or is a syntax ambiguity** — `|` doubles as the filter-chain separator, so `fn($x) => $x | 2` is cut into two segments and fails with "unregistered filter: 2". Always write the parenthesized form `($x | 2)`;
   - `column` treats bare-word keys as string keys (identifier convention);
   - sandbox semantics (including the whitelist boundary for string callbacks) — see the
     [Security Guide](security.en.md#sandbox-mode-and-policy-object-v1110).

5. **json filter** (data → JSON, safe for JS context):
   ```html
   {$data|json}    <!-- arrays/objects/scalars → JSON literal, embeddable in <script> -->
   ```
   
   **Notes**:
   - compiles to `json_encode(…, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)`:
     Unicode stays intact while `< > & ' "` are all HEX-escaped — including `</script>` escape
     protection, so the output can be safely placed inside `<script>` blocks or HTML attributes;
   - works on arrays / objects / scalars; typical uses: handing backend data to front-end JS,
     dumping complex structures for debugging;
   - source: `plugins/filters.php` (filters ship as a plugin; see the "Filters" section in usage.md).

**Automatic escaping configuration**:

1. **Enabling automatic escaping**:
   ```php
   $GLOBALS['siteConf']['auto_escape'] = true;
   ```
   - once enabled, every `{$var}` (no filter) is escaped automatically
   - every `{$var|filter}` (has filters but neither `escape` nor `raw`) gets escaping added automatically
   - `{$var|raw}` disables automatic escaping

2. **Explicitly disabling automatic escaping**:
   ```php
   $GLOBALS['siteConf']['auto_escape'] = false;
   ```
   - turns automatic escaping off explicitly; the behavior is the same as not setting it

3. **Not set (default)**:
   - when `auto_escape` is not set, automatic escaping is off by default (backward compatible)

**Automatic escaping logic**:

| Syntax | auto_escape=true | auto_escape=false | auto_escape unset |
|------|-----------------|------------------|------------------|
| `{$var}` | escaped automatically | not escaped | not escaped |
| `{$var\|escape}` | escaped | escaped | escaped |
| `{$var\|raw}` | not escaped | not escaped | not escaped |
| `{$var\|upper}` | escaped automatically | not escaped | not escaped |
| `{$var\|upper\|escape}` | escaped | escaped | escaped |
| `{$var\|upper\|raw}` | not escaped | not escaped | not escaped |

**Escaping implementation**:
- provided by the `filters` plugin
- implementation: `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`
- the `raw` filter disables automatic escaping

**Security notes**:
- ⚠️ **user input must always be escaped** to prevent XSS attacks
- ✅ **system content may stay unescaped**, but make sure the content itself is safe
- 🔒 **enabling automatic escaping is recommended**: `$GLOBALS['siteConf']['auto_escape'] = true`
- 📖 for more security advice see the [Security Guide](security.md)

## Dot-syntax Diagnostics (v1.20+)

The `{$x.y}` form (`$variable.bareword`) **fails at compile time since v1.20**
with a migration hint — previously it was a runtime Fatal (PHP 8
`Undefined constant`) or silent garbage output (PHP 7.x Warning + assumed 'y'):

```html
<!--  v1.19 and earlier: runtime failure / silent garbage -->
{$item.name}
{$item.5}

<!--  v1.20 migration -->
{$item['name']}     <!-- array key -->
{$item->name}       <!-- object property -->
{$item[5]}          <!-- numeric index -->
{$item . 5}         <!-- string concat (with space) or {$item}5 (static text) -->
```

- **Unaffected**: `$a . $b` (spaced concat), `$a.$b` (variable concat), `1.5`
  (float), `$item['k']` / `$obj->p` (subscript/arrow) all keep working.
- `Zpte::validate($tpl)` also reports dot-syntax diagnostics (non-fatal) — usable as a CI gate.

## literal Block

### Syntax

```html
<!--{literal}-->
    此处内容逐字呈现：{$var}、<!--{if $x}-->、{$a|filter} 等模板语法
    一律不解析、不插值，适合展示模板语法本身或嵌入 JS 模板字符串。
<!--{/literal}-->
```

### Description

- literal content is emitted through nowdoc isolation with zero escaping loss (`$`, backslashes and `{` are rendered as-is)
- block-stack pairing validation covers literal//literal (a missing closing tag reports the template line number at compile time)
- sandbox mode and compile switches such as strict_variables are covered in "Compile Switches" below

## Compile Switches

| Switch | Config (siteConf / Engine config) | Description |
|---|---|---|
| Sandbox mode | `tpl_sandbox => true` | Disables the `php`/`include`/`include_once` directives and superglobal access ($_GET/$_POST/$_REQUEST/$_SERVER/$_COOKIE/$_FILES/$_ENV/$_SESSION) at compile time; diagnostics include the template line number |
| Strict variables | `tpl_strict_variables => true` | Simple variable output compiles an isset check; undefined variables raise a runtime warning (rendering is not interrupted); off by default (silently outputs empty) |
| Structural diagnostics | `Zpte::validate($tpl)` | Collects every structural error and returns a diagnostics array (no halt); batch pre-check for existing templates before an upgrade |
| Structured diagnostics | `Zpte::validateDetailed($tpl)` | Each diagnostic carries an error code (ZPTE100-107 / ZPTE110) / line / fix suggestion / source snippet — ready for IDE and CI consumption |
| Runtime error mapping | `tpl_error_map => true` | PHP 7+: wraps runtime exceptions from outString into ZpteRuntimeException carrying the template name and template line (source-map lookup; off by default) |
| Compile lock timeout | `tpl_lock_timeout => 30` | Total lock-wait timeout in seconds (default 30); degrades to unlocked compile with an error_log notice |
| Include depth limit | `tpl_include_max_depth => 32` | template nesting depth limit (default 32); over-limit halts with an explicit message, cycles are detected |
| Product syntax | `tpl_product_syntax => 'quote'` (default since v1.20.0) / 'heredoc' / 'nowdoc' / 'native' | Static-block form of the compiled artifact (all four forms render byte-identical output) — quote is the single-quoted merged-echo form (pure-PHP artifact, zero mode switches, default since v1.20.0); heredoc matches the historical product form (kept as an option); nowdoc is the literal form (escape-free); native is the PHP-native inline HTML + `<?php ?>` island form (escape-free). Render performance: **in steady state (opcache on) the four forms are on par** (100KB single-worker 24.7-26.7K, 6-worker 64-67K renders/s, ±6%; 200KB text-page 0.06–0.08ms); opcache-off or the 2s post-deploy window still shows per-form gaps (CLI 200KB text-page: opcache-off quote 0.46 / heredoc 0.84 / nowdoc 0.67 / native 0.39, native -54% vs heredoc; prot2 0.46/0.92/0.65/0.35, -62%; FPM agrees; prot2 native 0.72 is an outlier) — real recompile cost inside the deploy window, not a probe artifact; artifact size and compile speed do differ (quote 103KB/219µs vs heredoc 151KB/466µs)
| Freshness scope | `tpl_freshness_mode => 'strict'` (default) / `'fast'` | v1.20.0: rewrite-detection scope of the 4KB head fingerprint — strict (default) carries a 1s fixed-window TTL + metadata fast-path (rewrites preserving mtime within the same ctime second are detected within ≤1s, bounded); fast skips the fingerprint on the non-tie branch (aged deployments: single-worker −27%) — CI-2317-class cross-template collisions stay closed in both modes (keys carry the artifact path prefix). Non-fast values fall back to strict |
| Error language / error mode | `tpl_error_lang => 'zh'` (default) / `'en'`; `tpl_error_mode => 'halt'` (default) / `'exception'` | v1.18.0: language of structural diagnostic messages (third-party packs register via `registerErrorMessages()`); in exception mode structural diagnostics throw `ZpteError` (catchable in-process) while the default halt behavior is unchanged |
| ICU plural locale | `tpl_default_locale => 'ru'` | v1.19.0: language used for the CLDR category decision of ICU plural blocks (`{$n, plural, …}`), read at render time; unset falls back to English-style rules (n=1 → one) |
| Escape audit | `php scripts/validate.php <dir> --audit [--json]` | v1.19.0: informational three-way classification (`escaped` / `raw` / `unannotated`) of `{$…}` output points; the exit code is unaffected by audit findings. The `Zpte::audit()` API additionally covers the `{echo}` / `{\|…}` direct-output forms — see security.en.md |
| eval fallback | `tpl_eval_fallback` (set `false` to disable) | On by default: when both exec and opcache are missing, eval provides the syntax fallback (**it executes the compiled artifact once in full**, equivalent to include side effects — templates with write operations fire twice per compile cycle); when disabled, environments missing both degrade to "cannot validate" plus an error_log warning |
| Skip exec-tier lint | `tpl_skip_exec_lint` (set `true` to declare) | Off by default: when declared, `check_syntax` skips the `php -l` (exec) tier and falls straight to the eval fallback after the opcache tier. For restricted runtimes such as php-wasm — where the exec function exists but calling it throws a popen/proc_open unsupported error (breaking out of the runtime and hanging the request) — it must never be called at the source; the official playground declares it |

## Instantiation API (v1.9+, static entry points @deprecated since v1.10)

```php
$engine = Zpte::engine(array(
    'tplDir' => './templates/',
    'cacheDir' => './cache/',
    'auto_escape' => true,
    'tpl_sandbox' => true,
));
echo $engine->outString('hello.zpte.htm', array('name' => 'W'));  // render (vars passed explicitly)
$code = $engine->parse('{$x}');                              // compile
$diags = $engine->validate($tpl);                            // structural diagnostics
```

- `tplDir` / `cacheDir` are instance convenience keys: `cacheDir` maps to siteConf's `tplCacheBaseDir` (when `tplCacheBaseDir` is not explicitly configured, `rtrim(cacheDir, '/') . '/'` is used; an empty string counts as unconfigured and falls back to the existing siteConf), and `tplDir` maps to `tplBaseDir` (its parent directory) — there is no `cacheDir` key at the siteConf level; the native cache-side key is `tplCacheBaseDir` (outHTML additionally falls back to `cacheHTMLDir`)
- the remaining config keys match siteConf (auto_escape/tpl_sandbox/tpl_strict_variables/template_vars_mode, etc.)
- the real instance class `ZpteEngine`: use `new ZpteEngine([...])` directly, or the `Zpte::engine([...])` factory (since v1.21.0 the `Engine` convenience alias is removed — use `ZpteEngine`)
- **the whole static API stays available and compatible (both tracks coexist)**; instance config is layered over siteConf at runtime and restored automatically on exit
- **since v1.10 the static compile/render entry points (parse/out/outCache/outString, etc.) are marked @deprecated**: annotation only (visible to IDEs and static analyzers), nothing removed and no runtime behavior change; removal timing TBA

## autoescape Context Escaping Block

> v1.17.0: global default-escape switch `setDefaultEscape('html')` /
> siteConf `tpl_default_escape` — `{$var}` escaped by default, `|raw`
> opts out. See security.en.md "Default Escape Switch".

```html
<script>var s = <!--{autoescape js}-->{$userInput}<!--{/autoescape}-->;</script>
<a href="?q=<!--{autoescape url}-->{$q}<!--{/autoescape}-->">
```

- contexts: `js` (the full json_encode HEX set) / `url` (rawurlencode) / `css` (allowlist character filtering) / `html` (htmlspecialchars)
- variable output inside the block is escaped for the context and takes precedence over auto_escape/strict_variables; the context must be one of the four (otherwise the template line number is reported at compile time, and `validate()` reports it too)
- `{LANG}` and `<!--{trans}-->` output inside the block (including trans placeholder values) is context-escaped as well
- when the filter chain already contains an explicit `|escape` or `|raw`, context escaping is not applied again (`{$v|escape}` is not escaped twice)

## trans i18n Pluralization Block

```html
<!--{trans key="apples" count="$n" zero="无苹果" one="1 apple" other="%d apples"}-->
```

### ICU Full Pluralization (locale attribute)

Add the optional `locale` attribute to enable CLDR cardinal-category
selection — variant attributes extend to `two` / `few` / `many`
(six categories: zero/one/two/few/many/other):

```html
<!--{trans key="apples" locale="ru" count="$n" one="1 статья" few="2-4 статьи" many="5+ статей" other="%d статей"}-->
```

- Rule coverage for common language families: no-plural family
  (zh/ja/ko/th/vi/id/ms) always `other`; Arabic six categories;
  Slavic (ru/uk/pl) categories; French `one` includes 0; Portuguese
  0-1; en/de/es/it use `one` for n=1; unknown locales fall back to
  the English-style rule
- A missing category variant falls back to `other`; a missing
  `other` falls back to the language-pack string (language-pack
  priority unchanged); `%d` and named placeholders are replaced as
  usual
- Without the `locale` attribute the classic three-form
  (zero/one/other) behavior applies, byte-identical to previous
  versions

- the language pack ($_LANG) key is looked up first; on a hit the `%d` placeholders are replaced with count; on a miss it falls back to the zero/one/other forms (the count expression can be any PHP expression)

## ICU MessageFormat Plural Block / Select Block

> Data-driven inline message formatting (output expression form) — text
> lives inline in the template and is not looked up in language packs.
> Coexists with `<!--{trans}-->` (translation workflow via language-pack
> keys); the two are complementary and not merged. CLDR category rules
> reuse the kernel implementation (zero external dependencies — no
> intl/MessageFormatter).

### plural Block

```html
{$count, plural, =0 {No comments} one {1 comment} other {# comments}}
```

- `count`: a legal PHP expression starting with `$` (variable / array
  subscript / function call; filter-pipe form is a non-goal — `count` in
  `$list|count` resolves to a bare constant; use `count($list)` instead)
- selectors: `=N` exact matches (numeric, take priority over categories)
  plus the CLDR six categories `zero` / `one` / `two` / `few` / `many` /
  `other`
- `#` placeholder: compiled to the count expression (`offset:` is a v2
  non-goal, `#` is the raw value; may appear multiple times)
- Branch text compiles as **plain text** (same treatment as template
  static text); nested template expressions `{$var}` inside branches are
  a non-goal (ICU semantics: plain text + `#`)
- locale: read at runtime from siteConf `tpl_default_locale` (English-style
  fallback by default; unknown locales fall back the same way)

```html
<!-- inside an autoescape block, # output goes through context escaping -->
<!--{autoescape html}-->{$h, plural, =0 {empty} other {#}}<!--{/autoescape}-->
```

### select Block

Exact word matching with an `other` fallback (not CLDR categories; branch
text has no `#` semantics):

```html
{$gender, select, male {Mr.} female {Ms.} other {Hidden}}
```

### Structure Validation

An unclosed branch body (balance scan reaches EOF) yields the `ZPTE110`
structural diagnostic; `validate()` reports it from
the same source as compile-time fail-fast.

**The `other` branch is mandatory** (ICU MessageFormat spec — same as
Java ICU / formatjs): a block without it fails at compile time and in
validate with a "missing required other branch" syntax error (an
unmatched count/value would have no branch to take; `=N` exact matches
do not substitute for `other`).
### Non-goals (v2 memo)

- `offset:` (# offset)
- Nested template expressions inside branches (`{$var}` outputs literally)
- intl/MessageFormatter or other external dependencies

## Loops

> 📖 **Detailed documentation**: see the [Loop Directive full feature documentation](loop.md) for the complete feature description, 25 usage examples and edge-case test cases.

### Basic Loop Syntax

Zpte supports several loop formats, matched in the following order (from most specific to most abstract):

**Supported formats (6 in total):**

1. `<!--{loop $arr AS $key => $value}-->` - with AS and =>
2. `<!--{loop $arr AS $key $value}-->` - with AS plus key and value
3. `<!--{loop $arr AS $value}-->` - with AS and value
4. `<!--{loop $arr $key => $value}-->` - with =>
5. `<!--{loop $arr $key $value}-->` - with key and value
6. `<!--{loop $arr $value}-->` - value only

**Note**: every format provides the `$_zpte_loop` object automatically; no parameters need to be specified manually.

### Basic Examples

```html
<!-- loop iteration -->
<!--{loop $items as $item}-->
    <li>{$item}</li>
<!--{/loop}-->

<!-- loop iteration (with key/value) -->
<!--{loop $items $k $v}-->
    <p>{$k}: {$v}</p>
<!--{/loop}-->

<!-- loop iteration (AS syntax) -->
<!--{loop $items AS $key => $value}-->
    <p>{$key}: {$value}</p>
<!--{/loop}-->

<!-- loop-else (empty array handling) -->
<!--{loop array() as $v}-->
    <li>{$v}</li>
<!--{loop-else}-->
    <p>没有数据</p>
<!--{/loop}-->

<!-- for loop -->
<!--{for $i = 0; $i < 100; $i++}-->
    <span>{$i}</span>
<!--{/for}-->

<!-- for-else (runs on zero iterations — unified with loop-else / foreach-else, v1.19.0) -->
<!--{for $i = 0; $i < count($items); $i++}-->
    <span>{$items[$i]}</span>
<!--{for-else}-->
    <p>No data</p>
<!--{/for}-->

<!-- nested loop -->
<!--{loop $categories as $category}-->
    <h3>{$category['name']}</h3>
    <ul>
        <!--{loop $category['items'] as $item}-->
            <li>{$item['name']} - {$item['price']}</li>
        <!--{/loop}-->
    </ul>
<!--{/loop}-->

<!-- foreach loop -->
<!--{foreach $items as $item}-->
    <li>{$item}</li>
<!--{/foreach}-->
```

### Loop Index Information (the $_zpte_loop Object)

Every `loop` iteration provides a `$_zpte_loop` object automatically, carrying the loop index information.

**Basic usage:**

```html
<!--{loop $items AS $item}-->
    <!-- the $_zpte_loop object is provided automatically -->
    索引: {$_zpte_loop->index}        <!-- starts at 0 -->
    迭代: {$_zpte_loop->iteration}   <!-- starts at 1 -->
    第一个: {$_zpte_loop->first}      <!-- true/false -->
    最后一个: {$_zpte_loop->last}    <!-- true/false -->
    总数: {$_zpte_loop->length}       <!-- array length -->
    偶数: {$_zpte_loop->even}         <!-- true/false -->
    奇数: {$_zpte_loop->odd}          <!-- true/false -->
    剩余: {$_zpte_loop->remaining}    <!-- iterations remaining -->
    
    <div class="item-{$_zpte_loop->index}">
        {$item}
        <!--{if $_zpte_loop->first}-->(第一个)<!--{/if}-->
        <!--{if $_zpte_loop->last}-->(最后一个)<!--{/if}-->
    </div>
<!--{/loop}-->
```

**Loop information properties:**

- `$_zpte_loop->index` - current index (starts at 0)
- `$_zpte_loop->iteration` - current iteration number (starts at 1)
- `$_zpte_loop->first` - whether this is the first iteration (boolean)
- `$_zpte_loop->last` - whether this is the last iteration (boolean)
- `$_zpte_loop->length` - total array length
- `$_zpte_loop->even` - whether the index is even (boolean, for alternating styles)
- `$_zpte_loop->odd` - whether the index is odd (boolean, for alternating styles)
- `$_zpte_loop->remaining` - iterations remaining
- `$_zpte_loop->parent` - parent loop object (in nested loops; null for the outermost level)

**Nested loop example:**

```html
<!--{loop $users AS $user}-->
    <div class="user-{$_zpte_loop->index}">
        <h3>{$user['name']}</h3>
        
        <!--{loop $user['posts'] AS $post}-->
            <div class="post-{$_zpte_loop->index}">
                用户索引: {$_zpte_loop->parent->index}  <!-- access the outer loop -->
                文章索引: {$_zpte_loop->index}          <!-- access the inner loop -->
                {$post['title']}
            </div>
        <!--{/loop}-->
    </div>
<!--{/loop}-->
```

**Backward compatibility:**

The `name` parameter is deprecated but still supported (backward compatible). Using the `$_zpte_loop` object is recommended:

```html
<!--{loop $items AS $item}-->
    <!-- iterate the data only, without generating loop information variables -->
    <div>{$item}</div>
<!--{/loop}-->
```

## Conditionals

### if/elseif/else

```html
<!--{if $condition}-->
    <p>条件为真</p>
<!--{elseif $other > 100}-->
    <p>其他条件</p>
<!--{else}-->
    <p>默认</p>
<!--{/if}-->
```

### Supported Expressions

Conditionals accept full PHP expressions:

```html
<!--{if $user['age'] >= 18 && $user['status'] == 'active'}-->
    <p>成年活跃用户</p>
<!--{/if}-->
```

### Template Tests Syntax

A convenient variable test syntax is provided for more readable code:

#### Basic Syntax

```html
<!--{if $var is empty}-->        <!-- check whether the variable is empty -->
<!--{if $var is not empty}-->   <!-- check whether the variable is not empty -->
<!--{if $var is null}-->        <!-- check whether the variable is null -->
<!--{if $var is not null}-->    <!-- check whether the variable is not null -->
<!--{if $var is array}-->       <!-- check whether the variable is an array -->
<!--{if $var is not array}-->   <!-- check whether the variable is not an array -->
<!--{if $var is object}-->      <!-- check whether the variable is an object -->
<!--{if $var is not object}-->  <!-- check whether the variable is not an object -->
```

#### Supported Test Types

| Syntax | PHP translation | Description |
|------|---------|------|
| `$var is empty` | `empty($var)` | check whether the variable is empty |
| `$var is not empty` | `!empty($var)` | check whether the variable is not empty |
| `$var is null` | `$var === null` | check whether the variable is null |
| `$var is not null` | `$var !== null` | check whether the variable is not null |
| `$var is array` | `is_array($var)` | check whether the variable is an array |
| `$var is not array` | `!is_array($var)` | check whether the variable is not an array |
| `$var is object` | `is_object($var)` | check whether the variable is an object |
| `$var is not object` | `!is_object($var)` | check whether the variable is not an object |
| `$var is int` | `is_int($var)` | check whether the variable is an integer |
| `$var is not int` | `!is_int($var)` | check whether the variable is not an integer |
| `$var is string` | `is_string($var)` | check whether the variable is a string |
| `$var is not string` | `!is_string($var)` | check whether the variable is not a string |
| `$var is bool` | `is_bool($var)` | check whether the variable is a boolean |
| `$var is not bool` | `!is_bool($var)` | check whether the variable is not a boolean |
| `$var is float` | `is_float($var)` | check whether the variable is a float |
| `$var is not float` | `!is_float($var)` | check whether the variable is not a float |
| `$var is numeric` | `is_numeric($var)` | check whether the variable is numeric (numeric strings included) |
| `$var is not numeric` | `!is_numeric($var)` | check whether the variable is not numeric |
| `$var is callable` | `is_callable($var)` | Checks whether the variable is callable (function name / closure / callable array) |
| `$var is not callable` | `!is_callable($var)` | Checks whether the variable is not callable |
| `$var is scalar` | `is_scalar($var)` | Checks whether the variable is scalar (int/float/string/bool) |
| `$var is not scalar` | `!is_scalar($var)` | Checks whether the variable is not scalar |

> `is` tests are compile-time syntactic sugar — the equivalent native PHP form (right column) always
> works in expressions and either may be used; chaining (`$a is int and $b is string`) and
> subject-omitted combinations (`$a is int and is not string`) work for both new and old types.

#### Chaining Syntax

Multiple tests can be joined with `and`/`&&` or `or`/`||`:

```html
<!-- using the and operator -->
<!--{if $var is array and is not empty}-->
    <p>数组且不为空</p>
<!--{/if}-->

<!-- using the && operator (same as and) -->
<!--{if $var is array && is not empty}-->
    <p>数组且不为空</p>
<!--{/if}-->

<!-- using the or operator -->
<!--{if $var is null or is empty}-->
    <p>为 null 或为空</p>
<!--{/if}-->

<!-- using the || operator (same as or) -->
<!--{if $var is null || is empty}-->
    <p>为 null 或为空</p>
<!--{/if}-->
```

**Chaining notes:**
- `and` is the same as `&&`, `or` is the same as `||`
- the second test may omit the variable and reuses the variable of the first test automatically
- the `is not` negative form is supported

#### Usage Examples

```html
<!-- check whether the user exists -->
<!--{if $user is not null}-->
    <h1>欢迎，{$user['name']}！</h1>
<!--{else}-->
    <p>请先登录</p>
<!--{/if}-->

<!-- check whether the array exists and is not empty -->
<!--{if $items is array and is not empty}-->
    <ul>
        <!--{loop $items as $item}-->
            <li>{$item}</li>
        <!--{/loop}-->
    </ul>
<!--{else}-->
    <p>暂无数据</p>
<!--{/if}-->

<!-- check the variable type -->
<!--{if $data is array}-->
    <p>数据是数组</p>
<!--{elseif $data is object}-->
    <p>数据是对象</p>
<!--{else}-->
    <p>数据是其他类型</p>
<!--{/if}-->
```

#### Notes

1. **An ordinary PHP expression (including function calls) may follow an `is` test directly**
   ```html
   <!-- ✅ correct: the is test comes first, any expression may follow verbatim -->
   <!--{if $var is array && !empty($var)}-->
   <!--{if $var is empty or ($other > 1 and $other < 9)}-->
   ```

2. **Compile-time translation**: `is` test syntax is translated into a standard PHP expression at compile time, with zero runtime overhead

3. **Mixing with standard PHP expressions**: an `is` test must sit at the start of the statement; after it, any ordinary expression may follow, joined with `and`/`or`/`&&`/`||` (parenthesized groups included)
4. **Parentheses are not supported around is-tests** (`($a is empty)`, `!($a is empty)`) — the converter only recognizes bare forms at the start of the statement; use the native PHP equivalent (`empty($a)` / `!empty($a)`) when parentheses are needed.
5. **is-tests only accept simple variables and array subscripts** (`$a`, `$a['k']`) — for property access (`$obj->prop is empty`) use the native form (`empty($obj->prop)`).
   ```html
   <!-- ✅ correct: is test first + any operator -->
   <!--{if $var is empty or $other > 1}-->
   <!--{if $var is array && count($var) > 0}-->
   <!--{if $var is not empty or ($status == 1 and $level < 9)}-->
   
   <!-- ❌ wrong: the is test is not at the start of the statement (an ordinary condition comes first) — unsupported;
        the whole statement is kept verbatim and the compile-time syntax check reports it explicitly -->
   <!--{if $other > 1 and $var is empty}-->
   <!-- ✅ correct: rewrite it so the is test comes first -->
   <!--{if $var is empty and $other > 1}-->
   ```

## Switch Statement

### Basic Syntax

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

### Features

- `switch` and `case` accept expressions, e.g. `<!--{switch $x + 1}-->`, `<!--{case $y * 2}-->`
- the `switch` expression supports one level of nested parentheses (e.g. `<!--{switch strtolower($x)}-->`);
  two or more levels of nesting are not supported yet
- `break-case` provides fall-through: after the break, execution continues with the next case
- `break-default` provides fall-through: after the break, execution continues with default
- `break` exits the current case
- `continue` has no effect inside switch; it is meant for loops only
- before the first `case`/`default` only whitespace is allowed (it is ignored automatically);
  output content or other directives there are reported at compile time (no illegal PHP is generated),
  and `validate()` reports the structural problem as well
- an empty switch (no case at all) is legal and simply outputs the surrounding content
- a `break-case`/`break-default` written as the first branch of a switch degrades to a normal
  `case`/`default` (there is no preceding branch to break out of)

### Example

```html
<!--{switch $status}-->
    <!--{case 'active'}-->
        <span class="active">活跃</span>
    <!--{break-case 'pending'}-->
        <span class="pending">待审核</span>
    <!--{break-default}-->
        <span class="inactive">未激活</span>
    <!--{default}-->
        <span>未知状态</span>
<!--{/switch}-->
```

## Template Inheritance

Template inheritance lets a child template inherit from a parent template and override or extend the parent's content blocks, cutting duplication and making templates easier to maintain.

**A plugin must be loaded before use**:
```php
require_once 'plugins/template-inheritance.php';
```

### extends Directive

Declares the inheritance relationship; it must be on the first line of the template (whitespace and comments are ignored):

```html
<!--{extends base.zpte.htm}-->
```

**Notes**:
- the `extends` directive must be on the first line of the template (a UTF-8 BOM is stripped automatically and does not break this check)
- text content before `extends` is reported at compile time (the legacy implementation silently ignored inheritance and dropped block content)
- relative and absolute paths are supported
- string literals are supported: `<!--{extends 'base.zpte.htm'}-->` or `<!--{extends "base.zpte.htm"}-->`

### block Directive

Defines an overridable content block:

```html
<!--{block name="content"}-->
    默认内容
<!--{/block}-->
```

**Notes**:
- the `name` attribute sets the block name
- a block may carry default content (used when the child template does not override it)
- `append` and `prepend` modes are supported

### parent Call

Calls the parent template's block content from inside a child template's block:

```html
<!--{block name="content"}-->
    <p>子模板内容</p>
    <!--{parent}-->  <!-- call the parent template's block content -->
<!--{/block}-->
```

### append and prepend Modes

**append mode**: append after the parent content:

```html
<!--{block name="header" append}-->
    <nav>导航菜单</nav>
<!--{/block}-->
```

**prepend mode**: prepend before the parent content:

```html
<!--{block name="header" prepend}-->
    <nav>导航菜单</nav>
<!--{/block}-->
```

### Complete Example

**Parent template base.zpte.htm**:
```html
<!DOCTYPE html>
<html>
<head>
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
</head>
<body>
    <header><!--{block name="header"}-->默认头部<!--{/block}--></header>
    <main><!--{block name="content"}-->默认内容<!--{/block}--></main>
    <footer><!--{block name="footer"}-->默认底部<!--{/block}--></footer>
</body>
</html>
```

**Child template page.zpte.htm**:
```html
<!--{extends base.zpte.htm}-->

<!--{block name="title"}-->页面标题<!--{/block}-->

<!--{block name="content"}-->
    <p>页面内容</p>
    <!--{parent}-->  <!-- call the parent template's block content -->
<!--{/block}-->
```

### Multi-Level Inheritance

Multi-level inheritance is supported (A extends B, B extends C):

```html
<!-- layout.zpte.htm -->
<!DOCTYPE html>
<html>
<head><!--{block name="head"}--><!--{/block}--></head>
<body><!--{block name="body"}--><!--{/block}--></body>
</html>

<!-- base.zpte.htm -->
<!--{extends layout.zpte.htm}-->
<!--{block name="head"}-->
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
<!--{/block}-->

<!-- page.zpte.htm -->
<!--{extends base.zpte.htm}-->
<!--{block name="title"}-->页面标题<!--{/block}-->
```

### Notes

1. **extends position**: the `extends` directive must be on the first line of the template (whitespace and comments are ignored)
2. **block names**: block names must be unique within a template
3. **parent call**: only valid inside a block, never outside one
4. **performance**: multi-level inheritance increases parse time; no more than 3 levels is recommended
5. **cyclic inheritance detection**: cycles are detected and blocked automatically

**More information**:
- example code: `examples/template_inheritance_demo.php`
- unit tests: `test/TemplateInheritanceTest.php`

## Template Fragment Cache

### Basic Syntax

```html
<!--{cache key="缓存键" time="缓存时间（秒）"}-->
    要缓存的内容
<!--{/cache}-->
```

### Full Syntax (all attributes supported)

```html
<!--{cache key="缓存键" time="缓存时间（秒）" if="条件表达式" tags="标签1,标签2" depends="依赖版本"}-->
    要缓存的内容
<!--{/cache}-->
```

**Parameter notes**:
- `key`: cache key (required); a string literal or a variable (e.g. `$cacheKey`)
- `time`: cache lifetime (optional), in seconds, 3600 seconds (1 hour) by default; a number or a variable (e.g. `$cacheTime`)
- `if`: condition expression (optional); the content is cached only when the condition is true, otherwise it runs directly
- `tags`: cache tags (optional), comma-separated, used for bulk cache clearing (e.g. `"user,profile"`)
- `depends`: cache dependency (optional); when the dependency value changes the cache is invalidated automatically (e.g. `$userVersion`)

### Usage Examples

**Basic usage**:
```html
<!--{cache key="user_list" time="3600"}-->
    <div>用户列表内容</div>
<!--{/cache}-->
```

**Dynamic cache key and lifetime**:
```html
<!--{cache key="$dynamicKey" time="$cacheTime"}-->
    <div>动态缓存键和时间</div>
<!--{/cache}-->
```

**Conditional caching**:
```html
<!--{cache key="user_profile" time="7200" if="$isLoggedIn"}-->
    <div>只有登录用户才缓存</div>
<!--{/cache}-->
```

**Cache tags (bulk clearing)**:
```html
<!--{cache key="product_list" time="3600" tags="product,catalog"}-->
    <div>产品列表（可批量清除）</div>
<!--{/cache}-->
```

**Cache dependency (automatic invalidation)**:
```html
<!--{cache key="user_data" time="3600" depends="$userVersion"}-->
    <div>用户数据（依赖版本号，版本变化时自动失效）</div>
<!--{/cache}-->
```

**Nested caching**:
```html
<!--{cache key="outer" time="3600"}-->
    <div>外层缓存
        <!--{cache key="inner" time="1800"}-->
            <div>内层缓存</div>
        <!--{/cache}-->
    </div>
<!--{/cache}-->
```

### Advanced Configuration

**Enable cache compression** (optional, off by default):
```php
// define it in PHP code
define('ZTE_FRAGMENT_CACHE_COMPRESS', true);
define('ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD', 10240); // only compress content larger than 10KB
```

**Enable helper-function mode** (optional, off by default):
```php
// define it in PHP code
define('ZTE_FRAGMENT_CACHE_USE_HELPER', true);
```

**Enable debug mode** (optional, off by default; since v1.18.0 the canonical gate name is `ZPTE_FRAGMENT_CACHE_DEBUG` — the legacy `ZTE_FRAGMENT_CACHE_DEBUG` also enables it):
```php
// define it in PHP code
define('ZPTE_FRAGMENT_CACHE_DEBUG', true);
```

### Cache Management API

**Clear the cache by tag**:
```php
require_once 'plugins/fragment-cache.php';
zpte_clear_cache_by_tag('product'); // clear every cache entry tagged 'product'
```

**Clear all fragment caches**:
```php
zpte_clear_all_fragment_cache();
```

**Get cache statistics** (debug mode required; `zpte_get_fragment_cache_stats()` is the v1.18.0 canonical name — the legacy `zte_get_fragment_cache_stats()` is an @deprecated compatibility wrapper):
```php
$stats = zpte_get_fragment_cache_stats();
// returns: ['hit' => 10, 'miss' => 5, 'skip' => 2, 'keys' => [...], 'hit_rate' => 58.82]
```

**Reset the statistics**:
```php
zpte_reset_fragment_cache_stats();
```

### Notes

1. **cache directory**: cache files are stored in "<cache base directory>/fragments/" — the base directory is the explicitly passed `$cacheDir` argument, falling back to siteConf's `tplCacheBaseDir` when empty (the `cacheDir` convenience key on an Engine instance maps to the same key)
2. **cache key uniqueness**: make sure different templates use different cache keys to avoid collisions
3. **dependency changes**: when the `depends` attribute value changes, the cache is invalidated automatically
4. **conditional caching**: when the `if` condition is false, the content still runs but is not cached
5. **nested caching**: multiple levels are supported; inner caches are independent of outer ones
6. **performance**: cache key computation is already optimized — the fixed part is computed at compile time

**More information**:

## Template Inclusion

### Basic Syntax

```html
<!--{template header.zpte.htm}-->
<!--{template ../common/footer.zpte.htm}-->
```

### Path Rules

**Note**: child template paths are resolved relative to the parent template.

For example, with this directory layout:
```
common/
  ├── header.zpte.htm
  └── footer.zpte.htm
index/
  ├── index.zpte.htm
  └── menu.zpte.htm
```

Inside `index/index.zpte.htm`:
```html
<!--{template ../common/header.zpte.htm}-->
<!--{template menu.zpte.htm}-->
<!--{template ../common/footer.zpte.htm}-->
```

## Components and Slots (component / slot / embed)

> A component = a reusable template unit (component template + caller side);
> a slot = a content injection point of a component. Semantics follow the
> industry-standard component model: attrs are injected into the component
> template scope, slot content is rendered in the caller scope first and
> injected afterwards, and components nest arbitrarily.

### Caller Syntax

```html
<!--{component name="alert.zpte.htm" type="danger"}-->
    Disk space low!
    <!--{slot name="footer"}-->Please clean the temp directory<!--{/slot}-->
<!--{/component}-->
```

- `name`: component template path (relative to tplDir, same rules as the
  `template` directive);
- remaining `k="v"` attributes: component variables (**string scalars only**,
  available in the component template scope — no expression evaluation,
  zero sandbox bypass surface);
- body content outside slot tags = the default slot (`_`);
  `<!--{slot name="x"}-->` defines a named slot;
- `embed` is a synonym of `component` (closing tag likewise `<!--{/embed}-->`).

### Component Template Syntax

File `alert.zpte.htm` (the component template):

```html
<div class="alert-{$type}">
    <!--{slot}-->（无内容）<!--{/slot}-->
    <footer><!--{slot name="footer"}-->（无页脚）<!--{/slot}--></footer>
</div>
```

A `<!--{slot}-->` inside the component template is an **outlet**: at render
time it outputs the slot content injected by the caller; when not injected,
it outputs its own content (the default fallback).

### Rendering Semantics

| Behavior | Rule |
|----------|------|
| Slot content evaluation | Rendered in the **caller scope** first, injected afterwards (`{$var}` reads caller variables) |
| Attrs scope | `{$type}` etc. inside the component template read caller-passed attributes (same variable isolation as `include`) |
| Uninjected outlet | Outputs its own content (default fallback) |
| Injection without outlet | Silently dropped (forwarding chains require an explicit outlet in the component template) |
| slot outside a component | Content passes through (misuse degrades, no error) |
| Missing `name` | Emits the `<!-- ZPTE component: 缺少 name 属性 -->` diagnostic comment |
| Exception recovery | A capture-phase exception may leave a stale component stack and leaked ob layers — after catching, call `zpte_component_stack_reset()` explicitly (same for long-running-process request boundaries); regular per-request processes need no call |

### Nesting

Components nest arbitrarily (use `component` inside slot content, inside
component templates, anywhere). Runtime pairing uses a single typed stack:
begin captures → render pops and converts to a rendering frame; slots are
routed by the top frame type — inner component outlets read inner injections,
and outer slots never cross frames.

```html
<!--{component name="outer.zpte.htm"}-->Page main content
    <!--{slot name="footer"}-->Page footer<!--{/slot}-->
<!--{/component}-->
```

### Notes

- Slot names are case-sensitive; repeated captures of the same slot are
  appended in order of appearance;
- Component template paths are resolved with the same engine semantics as
  `includeTemplate` (base directory and relative rules follow the
  include/includeTemplate documentation);
- Slot content and attrs are output through the default escaping rules
  (consistent with the rest of the page);
- Rendering runs through an isolated engine instance `includeTemplate`
  (variable isolation; path guarding and sandbox follow the engine's
  existing include channel).

## File Inclusion

### include/include_once

```html
<!--{include helper.php}-->
<!--{include_once helper.php}-->
```

**Note**: the included file must be a PHP file and is executed directly.

## Expressions and PHP Code

### echo Expression

```html
{echo date('Y-m-d H:i:s')}
{echo $a ? 'a' : 'b'}
{echo xxx($aaa, $bbb)}
```

> A pure function call can be rewritten with [Function Output ({|func})](#function-output-func) (v1.19.0):
> `{echo date('Y-m-d H:i:s')}` ≡ `{|date:'Y-m-d H:i:s'}` — `{|…}` chains filters directly and is
> fail-closed under the sandbox; `{echo}` is kept and not deprecated.

### PHP Code Block

```html
<!--{php}-->
    if ($a) { 
        echo 'a'; 
    }
<!--{/php}-->
```

### set Variable

```html
<!--{set $var = 'value'}-->
<!--{set $count = count($items)}-->
```

## Function Output ({|func})

> New in v1.19.0. Outputs the return value of a PHP function / static method directly — `|`
> right after `{` is a zero-ambiguity marker (disjoint from every existing output-form
> prefix), and the call can head a filter chain.

### Syntax

```html
{|func[:arg|(args)]|filter[:arg]...}
```

- **No-argument function**: `{|getcwd}` → `echo getcwd();`
- **Colon arguments**: `{|date:'Y-m-d'}` → `echo date('Y-m-d');`
- **Parenthesized arguments**: `{|trim("  abc  ")}` → `echo trim("  abc  ");`
- **Static method**: `{|Helper::shout:'hi'|upper}` → `echo strtoupper(Helper::shout('hi'));`
- **Filter chain**: `{|getcwd|upper|lower}` → `echo strtolower(strtoupper(getcwd()));`

**Callable forms**: a function name (`getcwd` / `time` / `date` / `memory_get_usage` …) or a
static method `Class::method` — the class name may be namespaced (`App\Support\Str::upper`)
and may carry a leading `\`.

**Two argument forms** (the products are equivalent: `{|date:'Y-m-d'}` ≡ `{|date('Y-m-d')}`):

- Colon arguments: the filter-argument syntax; the arguments are a native PHP argument list —
  literals / expressions / comma-separated multiple arguments, e.g. `{|date:'Y-m-d', $ts}`,
  `{|round:3.14159, 2}`
- Parenthesized arguments: the function's native parentheses, kept verbatim —
  `{|trim("  abc  ")}`, `{|round(sqrt(16), 1)}`

**Filter chain**: `{|getcwd|upper|lower}` is fully isomorphic to `{$var|filter}` — built-in
filters and filters registered with `registerFunction` both work, with the same argument
syntax (`{|str_repeat:'a', 5|truncate:3}`). Leading/trailing whitespace inside the tag and
around chain segments is tolerated: `{| getcwd | upper }`.

### Tag-body boundary (balanced scan)

The tag body is scanned up to the right delimiter with quote awareness and bracket
balancing, so a `}` or `|` **inside an argument literal never truncates the tag**:

```html
{|str_replace('}', '', $s)}      <!-- } inside a literal does not truncate -->
{|str_replace('|', '-', $s)}     <!-- | inside a literal does not split the chain -->
{|round($x|1, 2)}                <!-- bitwise | inside parentheses does not split -->
```

Only a **top-level** `|` (outside quotes and brackets) separates filter-chain segments.
An unclosed tag (scan reaches end of file) or mismatched brackets → compile-time halt (with
line number); `validate()` / `validateDetailed()` report the same diagnostics (`ZPTE100`
family).

> Known boundary (shared with `set`/`if` directive bodies): a string literal argument that
> itself contains a complete template tag shape (e.g. `{|str_replace('{$v|upper}', '', $src)}`)
> is re-matched by the product-level plugin regexes and corrupts the product — use a
> `<!--{literal}-->` block or string concatenation instead.

### Escaping semantics

`{|func}` is on exactly the same level as `{echo func();}`; with a filter chain it is
isomorphic to `{$var|filter}`:

- **No chain**: raw output; inside an `autoescape` block / the default escaping context
  (`setDefaultEscape`) it is escaped per context (same as `{echo}`; the legacy
  `auto_escape` does not apply to the chain-less form — consistent with `{echo}`)
- **With a chain**: `auto_escape` appends escaping, `|raw` exempts per output, `|escape`
  escapes explicitly, `autoescape` contexts apply — identical to the pipe form item by item

Escape user data explicitly with `|escape`, or output it inside an escaping context.

### Security

- The whole call expression (function name + arguments) goes through
  `checkExpressionAllowed()` — the same security gate as `{echo}`: superglobals / dangerous
  language constructs (rejected whenever the sandbox is on) and the policy whitelist
  (`tpl_sandbox_policy`: every function / static call is checked; anything not listed is
  rejected at compile time)
- **Sandbox fail-closed**: with `tpl_sandbox=true` but no `tpl_sandbox_policy` configured,
  every function / static call in `{|…}` is rejected (`{|}` is a pure call surface;
  configure a whitelist when you need it)
- The engine does **not** pre-check whether the function / class / method exists: anything
  syntactically valid compiles, and runtime errors belong to the user (same philosophy as
  `{echo}`)
- An unregistered filter in the chain → compile-time halt (same diagnostic as
  `{$var|filter}`)

### Relation to existing forms (deprecation migration)

| Old form | Status (v1.19.0) | Replacement |
|---|---|---|
| `{time}` | Deprecated (policy ②: compile-time notice + feature kept for now, removed next MINOR) | `{`\|time}` |
| `{now}` | Deprecated | `{`\|date:'Y-m-d H:i:s'}` |
| `{date "Y-m-d"}` | Deprecated | `{`\|date:'Y-m-d'}` |
| `{CONST_NAME}` | Deprecated | `{`\|constant:'CONST_NAME'}` / `{'CONST_NAME'\|constant}` / `{echo constant('CONST_NAME')}` |
| `{echo expr}` | Kept | — |
| `{LANG key}` | Kept | — |

Compiling a deprecated form calls `addDeprecation()`, which raises `E_USER_DEPRECATED`
(suppressed with `@`, silent by default) and records it in `Zpte::getDeprecations()`
(keys `output:time` / `output:now` / `output:date` / `output:const`, once per key per
process) — consumable programmatically by the debug bar and CI.

> **Compatibility note**: `{|` used to be plain text and becomes a syntax marker after the
> upgrade — to output `{|…}` literally, put it inside a `<!--{literal}-->` block or a code
> fence, or switch to custom delimiters.

## Time Functions

> ⚠️ **Deprecated since v1.19.0** (compile-time deprecation notice; the feature is kept for
> now and removed in the next MINOR): `{time}` / `{now}` / `{date "format"}` are replaced by
> [Function Output ({|func})](#function-output-func) — `{`|time}`, `{`|date:'Y-m-d H:i:s'}`,
> `{`|date:'format'}`.

### time

Outputs the current timestamp (deprecated, use `{|time}`):

```html
{time}
{|time}                 <!-- v1.19.0 replacement -->
```

### now

Outputs the current date and time (format: Y-m-d H:i:s; deprecated, use `{|date:'Y-m-d H:i:s'}`):

```html
{now}
{|date:'Y-m-d H:i:s'}   <!-- v1.19.0 replacement -->
```

### date

Outputs a formatted date (deprecated, use `{|date:'format'}`):

```html
{date "Y-m-d"}
{date 'Y-m-d H:i:s'}    <!-- single quotes supported -->
{|date:'Y-m-d'}         <!-- v1.19.0 replacement -->
```

## PHP Constants

Outputs PHP constants (all caps with underscores) — **deprecated since v1.19.0**
(compile-time deprecation notice; the feature is kept for now and removed in the next MINOR):

```html
{PHP_VERSION}       <!-- outputs the PHP version -->
{CONSTANT_NAME}     <!-- outputs any PHP constant -->
```

**Replacements** (all three coexist and output the same value):

```html
{|constant:'PHP_VERSION'}         <!-- function channel: see "Function Output ({|func})" -->
{'PHP_VERSION'|constant}          <!-- filter channel: constant filter -->
{echo constant('PHP_VERSION')}    <!-- expression form -->
```

> Undefined constants differ: `{CONST_NAME}` outputs an empty string (guarded by
> `defined()`); the three replacements follow PHP semantics (an undefined constant throws
> on PHP 8+; a warning and empty output on PHP 7.x and below).

### constant filter

`{'NAME'|constant}` — constant output through the filter channel (v1.19.0, built-in filters
28 → 29). The syntax already fits the existing pipe rules (quote-initial pipe form, the
`{"path"|asset}` precedent) and takes a filter chain (`{'PHP_VERSION'|constant|upper}`).
Compile-time codegen with two layers:

- **String literal + defined at compile time** (`defined()` is true) → **inline the constant
  value** (`var_export`): known at compile time, PHP constants cannot be redefined, zero
  runtime calls (fastest) — `{'PHP_VERSION'|constant}` → `echo '8.x.x';`
- **String literal undefined at compile time** → resolved at runtime by `constant('NAME')`:
  the constant may only be `define()`d before rendering (app bootstrap / deploy-time
  precompile); if it is still undefined at runtime PHP semantics apply (Error on PHP 8+;
  a warning and empty output on PHP 7.x and below), not intercepted at compile time
- **Dynamic constant name** (`{$name|constant}`) → resolved at runtime by `constant($name)`
- Object constants are not inlined (`var_export` depends on the class implementing
  `__set_state`) → resolved at runtime as well
- Sandbox: the runtime forms introduce a `constant()` call surface; the policy whitelist
  treats it exactly like `{echo constant(…)}` (needs `allowFunction('constant')`); the
  inlined form has no call surface

> The inlined value is taken **at compile time**. If deploy-time precompilation
> (`scripts/precompile.php`) and the runtime environment disagree on a constant's value
> (environment-dependent constants), use the dynamic form `{$name|constant}` or
> `{echo constant('NAME')}`; constants that are undefined at precompile time fall back to
> runtime resolution automatically and are unaffected.

## Language Packs

### Standard Form

```html
{$_LANG['title']}
```

### Shorthand Form

```html
{LANG title}
```

**Notes**:
- if `$_LANG['title']` exists, its value is output
- if it does not exist and debug mode is on, `#title#` is output
- otherwise `title` is output

## Template Comments

Template comments are removed at compile time and never appear in the final output:

```html
<!--{*这是注释内容*}-->
```

## Plugin System

Zpte has a plugin system that lets users extend template functionality.

### Built-in Plugins

Load the built-in plugins through `plugins/builtin.php`:

```php
require_once 'plugins/builtin.php';
```

**The built-in plugins include** (auto-loaded through `plugins/builtin.php`; a Composer install loads the same chain via `autoload.files`):
- `custom-loop` - custom loop directives
- `when/else-when/end-when` - conditional directives
- `date-format` - date formatting filter
- `debug-info` - debug information filter
- `filters` - built-in filter set (**29 filters**: upper / lower / escape / truncate / default / nl2br / date / raw / capitalize / title / trim / length / number_format / json / slice / first / last / reverse / merge / round / abs / url_encode + the v1.19.0 additions map / filter / reduce / sort / column / plural / constant)
- `template-inheritance` (extends/block/parent) / `macros` (macro/call) / `fragment-cache` (cache) / `component` (component/slot/embed, v1.19.0)

**On demand** (not in the builtin auto-load chain): `debug-bar` (visual debug bar, `require_once 'plugins/debug-bar.php'` — floating sections: engine/request/template/vars, fail-closed gated) and the pagination / asset / text / number / nav / seo plugins in the "On-Demand Plugins" table below.

### Block-plugin nesting and capability boundary (v1.15.0)

Since v1.15.0, block plugin directives support **same-name nesting** (e.g.
`custom-loop` inside `custom-loop`): balanced pair extraction captures the
full nested block and replaces layer by layer from the inside out — nested
loop structure and inner data-source independence are correct (the legacy
greedy truncation + orphan close-tag leak is fixed).

**Capability forms** (byte-level verified in v1.16.0 + cross-verified by
an independent model):

- Loop bodies containing `{$var}` output directives and nested core block
  directives (if/foreach/loop/for/autoescape/when): **fully supported**,
  variable values emitted completely (49 pairwise combinations verified in
  `test/NestCombMatrixTest.php`)
- **Plugin-in-plugin** (custom-loop inside custom-loop): **fully supported**
  — the inner loop executes and evaluates variables with no tag/fragment
  leakage (NestedBlockPluginTest case 9; the historical "`-->` fragment"
  boundary was a misdiagnosis — the original case template carried a
  literal `-->` text in its inner body, cross-verified as clean once
  removed)
- `when` (a plugin directive; requires `plugins/when-directive.php`)
  nests at any depth; without the plugin the when tags stay literal

### Custom Plugins

Custom directive and function plugins can be registered; see the [Plugin development guide](../plugins/README.md) and the [API reference](api.md#插件系统).

## More Information

- [Usage guide](usage.md) - detailed usage instructions and best practices
- [API reference](api.md) - complete API documentation
- [Security guide](security.md) - secure usage guide
- [Performance guide](performance.md) - performance recommendations and best practices

## Loop else Semantics

- `<!--{loop-else}-->` / `<!--{foreach-else}-->` / `<!--{for-else}-->`: the loop empty-state branch
  — the else body runs when the array is empty / there are zero iterations (classic semantics, unified across the three).
  The empty state is judged by **zero iterations**: both empty arrays and empty Traversables (iterators with zero
  elements) take the else branch; for a `for` loop it means the loop condition is false from the start
  (the body never executes).
  In deep nesting, each else belongs to the nearest unclosed loop of the same family
  (stack pairing; wrong attachment is rejected at compile time as ZPTE105). The by-reference form `as &$v` shares the
  same empty-state semantics as the regular form.
- **Breaking out early is not an empty state**: once the body has executed (even if the first iteration ends with
  `<!--{break}-->`) the else body is skipped; early exit has dedicated forms — the `<!--{break}-->` /
  `<!--{continue}-->` directives, or `break;` inside a php block.
- **Jump restriction in the else branch**: the else body runs outside the loop and cannot
  use `<!--{break}-->`/`<!--{continue}-->` to leave the loop itself (exact forms only —
  `continue N`/`break N` are kept literally without a diagnostic; compile-time diagnostic
  when no outer loop/switch is available; jumping an outer loop/switch is unaffected);
  loops or switches emitted by plugins or `<!--{php}-->` blocks are not covered by this
  check — use native PHP statements there.
- `<!--{for-else}-->` uses the same iteration flag as foreach-else to detect the empty state:
  `$had=false; for(…){ $had=true; …body… } if(!$had){ …else body… }`
  (v1.19.0 semantic fix: the historical implementation treated the tag as an "end-of-loop marker" —
  the else body was output unconditionally after the loop, contradicting its two siblings; that was an
  implementation defect and has been corrected)

## Display Context (Markdown Code Fences)

- Everything inside line-leading ``` or ~~~ fences (markdown code blocks) is treated as **display text**:
  directive tags are output verbatim — not executed, no structure diagnostics, and invisible to the
  inheritance/usurpation machinery; CRLF line endings are recognized; content merged from parent templates
  receives the same protection
- Use cases: documentation-style templates embedding syntax examples, README-shaped templates
- An unclosed fence extends to the end of the file (markdown semantics)
- Closing rule: same character, length ≥ opening, whitespace-only after the fence marker on the line —
  a ```` fence wrapping a ``` example pairs correctly
- Relation to explicit protection: fences act as automatic literal; fences inside `<!--{literal}-->` blocks,
  template comments `<!--{* ... *}-->`, or `<!--{php}-->` code blocks are not scanned (literal wins / comments
  are stripped lexically / php bodies are raw code)
- Directives outside fences parse and execute as usual
- **Counter-example (fool-proofing)**: example text outside a fence is still parsed and executed — put
  display-purpose syntax examples inside a fence, or wrap them in `<!--{literal}-->`
- **Known boundaries**: a fence whose body contains `<!--{/literal}-->` is not wrapped (literal cannot nest
  its own closing tag — original behavior is kept); custom validators can sense protected ranges via the
  second `$protectedRanges` parameter (audit static scans do not distinguish display context)



## template Parameters (with=)

```html
<!--{template child.zpte.htm}-->                            <!-- classic include: the child template inherits every variable in the current scope -->
<!--{template child.zpte.htm with=["k"=>"v"]}-->            <!-- with parameters: an array expression whose key/value pairs are injected into the child -->
<!--{template child.zpte.htm with=$data}-->                 <!-- expression: an array returned by a variable/function works too -->
```

- **context inheritance**: aside from with, the child template still inherits every variable in the caller's scope (exactly as it does without with)
- **override wins**: when a with key collides with a context variable, the with value wins
- **scope isolation**: variables injected by with are valid only inside the child template and never leak back to the caller (an isolated-scope include)
- the with expression is passed straight through to PHP, but **must not contain `}`** (it collides with the directive delimiter) — pass complex expressions such as closures in through a variable
- **counter-example (fool-proofing)**: `with ["k"=>"v"]` (space, no `=`) and `with {"k"=>"v"}` (brace array — invalid
  PHP syntax) are both compile-time errors (halt noting the missing `=`); the historical behavior of silently dropping
  parameters when `=` is missing has been removed. Syntax-invalid with expressions are likewise rejected at compile
  time (directive-level diagnostics, no longer leaking into products)
- **only modifier** (trailing keyword): `with=[...] only` passes only the with values and does not inherit the caller's context;
  a bare `only` (no with) = an empty-context isolated include — useful for componentization (the child sees only the explicitly passed data)

## Macro Definitions

Define reusable, parameterized template fragments (requires the `plugins/macros.php` plugin):

```html
<!--{macro name="formatDate" date="" format="Y-m-d"}-->
    {echo date($format, strtotime($date))}
<!--{/macro}-->

<p>Published: <!--{call name="formatDate" date="$postDate" format="Y-m-d H:i:s"}--></p>
```

- `macro` defines a macro: `name` is the macro name, the remaining attributes are parameters with defaults
- `call` invokes it: pass arguments as same-named attributes (values may be PHP expressions such as `"$postDate"`)
- Macro registry is per template file; define before calling

## On-Demand Plugins (not in the builtin auto-load chain)

The plugins below must be pulled in explicitly with `require_once 'plugins/<name>.php'` (new in v1.12.0):

| Plugin | Usage | Description |
|---|---|---|
| pagination | `{$p\|page_links:$tp,?page=%d}` | Pagination link HTML (window/ellipsis/prev-next; the third parameter is the window radius) |
| asset | `{"css/app.css"\|asset}` | Asset version query `?v=<mtime>` (the second parameter is the docroot, DOCUMENT_ROOT by default; external URLs, URLs that already carry a query, and missing files are returned as-is) |
| text | `{$t\|slug}` / `{$t\|excerpt:100}` / `{$t\|mask:3,4}` | URL-friendly slug (Unicode letters preserved) / excerpt truncation with an ellipsis / masking (keep the first 3 and last 4) |
| number | `{$n\|filesize}` / `{$n\|money:"¥"}` / `{$n\|percent:1}` | human-readable byte sizes / currency / percentage (input as a decimal) |
| nav | `{"/about"\|nav_active}` / `{"a=1"\|query_merge:["p"=>2]}` | output when the current path matches (prefix match, so /about does not wrongly hit /abouts) / query merging |
| seo | `<!--{seo_meta title=".." description=".."}-->` and friends | meta/og tag groups (attribute values starting with `$` are expressions), `<!--{seo_jsonld $data}-->` JSON-LD |

**Filter parameter wrapping convention**: values starting with `$` are passed through as expressions, everything else is treated as a string literal;
multiple parameters are separated by `,` (the engine strips the quotes wrapping the whole parameter list, so string parameters can be written bare).

## Whitespace Control Modifiers

```html
A   <!--{-if $a}-->X<!--{/if}-->        <!-- left trim: remove the whitespace before the tag → AX -->
<!--{if $a-}-->   X<!--{/if}-->        <!-- right trim: remove the whitespace after the tag → X -->
<!--{-if $a-}-->                       <!-- trim on both sides -->
<!--{-/if-}-->                          <!-- closing tags support it as well -->
```

- `-` sits directly against the delimiter (`<!--{-` and `-}-->`); once stripped, the directive body parses normally
- left trim only cuts the **tail of static text** (it never wrongly cuts the heredoc structure of the compiled artifact)
- right trim is consumed by the first static segment after the tag (when another directive/output follows immediately there is no whitespace to cut and it silently has no effect)
- the output syntax `{...}` does not support trim markers (it is ambiguous with the subtraction `-`); the closing tags of php/literal blocks do not support them either

**Counter-example (invalid form — you get an explicit halt diagnostic, not a
silent error)**:

```html
<!--{/foreach}-}-->   <!-- ❌ the `-` sits OUTSIDE the `}` — not recognized
                           as right-trim; the structure validator reports
                           "unclosed / redundant closing" and halts.
                           The `-` must live inside the directive body,
                           immediately before the `}`. -->
```

## Syntax Cheat Sheet (Executable Specification)

> This table is a **machine-readable syntax specification** (docs as tests, #31): `test/DocAsTest.php`
> compiles and renders every entry and asserts byte-for-byte equality with the "expected output". Changing
> engine behavior requires changing the table, and changing the table requires changing the behavior —
> otherwise the test goes red. Entries are self-contained (vars/siteConf travel with the entry).

```json tpl-spec
[
  {"name": "变量输出·简单", "tpl": "Hello {$name}", "vars": {"name": "Zandy"}, "expect": "Hello Zandy"},
  {"name": "变量输出·数组访问", "tpl": "{$user['name']}", "vars": {"user": {"name": "Zandy"}}, "expect": "Zandy"},
  {"name": "变量输出·多维数组", "tpl": "{$a['b']['c']}", "vars": {"a": {"b": {"c": "deep"}}}, "expect": "deep"},
  {"name": "变量表达式（算术）", "tpl": "N={$a+1}", "vars": {"a": 41}, "expect": "N=42"},
  {"name": "条件 if/elseif/else", "tpl": "<!--{if $n > 10}-->大<!--{elseif $n > 5}-->中<!--{else}-->小<!--{/if}-->", "vars": {"n": 7}, "expect": "中"},
  {"name": "loop 格式1（键值）", "tpl": "<!--{loop $rows AS $k => $v}-->[{$k}={$v}]<!--{/loop}-->", "vars": {"rows": {"a": "1", "b": "2"}}, "expect": "[a=1][b=2]"},
  {"name": "loop 格式6（仅值）", "tpl": "<!--{loop $rows $r}-->{$r};<!--{/loop}-->", "vars": {"rows": ["x", "y"]}, "expect": "x;y;"},
  {"name": "循环索引 $_zpte_loop", "tpl": "<!--{loop $rows AS $r}-->{$_zpte_loop->index}:{$r} <!--{/loop}-->", "vars": {"rows": ["a", "b"]}, "expect": "0:a 1:b "},
  {"name": "loop-else 空态分支", "tpl": "<!--{loop $rows AS $r}-->{$r}<!--{loop-else}-->空<!--{/loop}-->", "vars": {"rows": []}, "expect": "空"},
  {"name": "foreach + else", "tpl": "<!--{foreach $rows as $r}-->{$r}<!--{foreach-else}-->空<!--{/foreach}-->", "vars": {"rows": ["p"]}, "expect": "p"},
  {"name": "for-else 空态分支（零次迭代）", "tpl": "<!--{for $i = 0; $i < 0; $i++}-->B{$i}<!--{for-else}-->E<!--{/for}-->", "expect": "E"},
  {"name": "for-else 非空不输出 else 体", "tpl": "<!--{for $i = 0; $i < 2; $i++}-->{$i}<!--{for-else}-->E<!--{/for}-->", "expect": "01"},
  {"name": "循环空态三兄弟一致", "tpl": "<!--{loop $rows AS $v}-->L<!--{loop-else}-->LE<!--{/loop}-->|<!--{foreach $rows as $v}-->F<!--{foreach-else}-->FE<!--{/foreach}-->|<!--{for $i = 0; $i < count($rows); $i++}-->O<!--{for-else}-->OE<!--{/for}-->", "vars": {"rows": []}, "expect": "LE|FE|OE"},
  {"name": "for 循环", "tpl": "<!--{for $i = 0; $i < 3; $i++}-->{$i}<!--{/for}-->", "expect": "012"},
  {"name": "嵌套循环", "tpl": "<!--{loop $grid AS $row}--><!--{loop $row AS $c}-->{$c}<!--{/loop}-->;<!--{/loop}-->", "vars": {"grid": [["a", "b"], ["c"]]}, "expect": "ab;c;"},
  {"name": "switch/case/break-case/default", "tpl": "<!--{switch $x}--><!--{case 'a'}-->A<!--{break-case 'b'}-->B<!--{default}-->D<!--{/switch}-->", "vars": {"x": "b"}, "expect": "BD"},
  {"name": "literal 字面块", "tpl": "<!--{literal}-->{$raw} <!--{if $x}-->y<!--{/if}--><!--{/literal}-->", "expect": "{$raw} <!--{if $x}-->y<!--{/if}-->"},
  {"name": "autoescape js 上下文", "tpl": "<!--{autoescape js}-->{$s}<!--{/autoescape}-->", "vars": {"s": "a\"b"}, "expect": "\"a\\u0022b\""},
  {"name": "autoescape url 上下文", "tpl": "<!--{autoescape url}-->{$q}<!--{/autoescape}-->", "vars": {"q": "a b&c"}, "expect": "a%20b%26c"},
  {"name": "autoescape html 上下文", "tpl": "<!--{autoescape html}-->{$h}<!--{/autoescape}-->", "vars": {"h": "<b>"}, "expect": "&lt;b&gt;"},
  {"name": "trans 复数化（other）", "tpl": "<!--{trans key=\"k\" count=\"$n\" zero=\"无\" one=\"1 个\" other=\"%d 个\"}-->", "vars": {"n": 3}, "expect": "3 个"},
  {"name": "trans 复数化（one）", "tpl": "<!--{trans key=\"k\" count=\"$n\" zero=\"无\" one=\"1 个\" other=\"%d 个\"}-->", "vars": {"n": 1}, "expect": "1 个"},
  {"name": "过滤器 upper", "tpl": "{$s|upper}", "vars": {"s": "abc"}, "expect": "ABC"},
  {"name": "过滤器 lower", "tpl": "{$s|lower}", "vars": {"s": "ABC"}, "expect": "abc"},
  {"name": "过滤器 escape", "tpl": "{$s|escape}", "vars": {"s": "<b>"}, "expect": "&lt;b&gt;"},
  {"name": "过滤器链 upper|escape", "tpl": "{$s|upper|escape}", "vars": {"s": "<x>"}, "expect": "&lt;X&gt;"},
  {"name": "auto_escape 开启（默认转义）", "tpl": "{$s}", "vars": {"s": "<b>"}, "siteConf": {"auto_escape": true}, "expect": "&lt;b&gt;"},
  {"name": "auto_escape 开启 + raw 禁用", "tpl": "{$s|raw}", "vars": {"s": "<b>"}, "siteConf": {"auto_escape": true}, "expect": "<b>"},
  {"name": "set 赋值", "tpl": "<!--{set $v = 'S'}-->{$v}", "expect": "S"},
  {"name": "php 块", "tpl": "<!--{php}-->$pv = 7<!--{/php}-->{$pv}", "expect": "7"},
  {"name": "模板注释（剥离）", "tpl": "A<!--{* 注释 <!--{if $x}--> *}-->B", "expect": "AB"},
  {"name": "echo 表达式", "tpl": "{echo strtoupper($s)}", "vars": {"s": "up"}, "expect": "UP"},
  {"name": "is 测试（not empty）", "tpl": "<!--{if $a is not empty}-->有<!--{/if}-->", "vars": {"a": 1}, "expect": "有"},
  {"name": "is 测试（empty）", "tpl": "<!--{if $a is empty}-->空<!--{/if}-->", "expect": "空"},
  {"name": "is 测试（链式）", "tpl": "<!--{if $a is not empty and $b is empty}-->CH<!--{/if}-->", "vars": {"a": 1, "b": 0}, "expect": "CH"},
  {"name": "LANG 语言包", "tpl": "{LANG greet}", "vars": {"_LANG": {"greet": "你好"}}, "expect": "你好"},
  {"name": "PHP 常量输出", "tpl": "{ZPTE_DOC_CONST}", "expect": "DOCV"},
  {"name": "过滤器 capitalize", "tpl": "{$s|capitalize}", "vars": {"s": "hELLO"}, "expect": "Hello"},
  {"name": "过滤器 title", "tpl": "{$s|title}", "vars": {"s": "hello world"}, "expect": "Hello World"},
  {"name": "过滤器 trim", "tpl": "[{$s|trim}]", "vars": {"s": "  x  "}, "expect": "[x]"},
  {"name": "过滤器 length 字符串", "tpl": "{$s|length}", "vars": {"s": "你好ab"}, "expect": "4"},
  {"name": "过滤器 length 数组", "tpl": "{$a|length}", "vars": {"a": [1, 2, 3]}, "expect": "3"},
  {"name": "过滤器 number_format", "tpl": "{$n|number_format:2}", "vars": {"n": 1234.567}, "expect": "1,234.57"},
  {"name": "过滤器 number_format 多参数含引号逗号", "tpl": "{$n|number_format:2,\".\",\",\"}", "vars": {"n": 1234.567}, "expect": "1,234.57"},
  {"name": "过滤器 number_format 千分位显式空", "tpl": "{$n|number_format:2,\".\",\"\"}", "vars": {"n": 1234.567}, "expect": "1234.57"},
  {"name": "过滤器 number_format 零小数位", "tpl": "{$n|number_format:0}", "vars": {"n": 1234.567}, "expect": "1,235"},
  {"name": "过滤器 constant（编译期内联）", "tpl": "{'PHP_VERSION'|constant}", "expect_pattern": "^\\d+\\.\\d+"},
  {"name": "过滤器 constant（动态名运行时解析）", "tpl": "{$c|constant|upper}", "vars": {"c": "PHP_VERSION"}, "expect_pattern": "^\\d+\\.\\d+"},
  {"name": "函数输出 {|函数} 无参数", "tpl": "[{|trim('  abc  ')}]", "expect": "[abc]"},
  {"name": "函数输出 {|函数:参数}", "tpl": "{|str_repeat:'ab', 2}", "expect": "abab"},
  {"name": "函数输出 {|函数(参数)}", "tpl": "{|round(3.14159, 2)}", "expect": "3.14"},
  {"name": "函数输出 过滤器链", "tpl": "{|str_repeat:'a', 3|upper|truncate:2}", "expect": "AA"},
  {"name": "函数输出 常量两通道一致", "tpl": "{|constant:'PHP_VERSION'}|{'PHP_VERSION'|constant}", "expect_pattern": "^(\\d+(?:\\.\\d+)+)\\|\\1$"},
  {"name": "函数输出 字面量含 | 不切分", "tpl": "{|str_replace('|', '-', 'a|b')}", "expect": "a-b"},
  {"name": "函数输出 替代 {date}", "tpl": "{|date:'Y'}", "expect_pattern": "^\\d{4}$"},
  {"name": "过滤器 json", "tpl": "{$a|json}", "vars": {"a": {"k": "v"}}, "expect": "{\"k\":\"v\"}"},
  {"name": "过滤器 slice 字符串", "tpl": "{$s|slice:1,2}", "vars": {"s": "abcdef"}, "expect": "bc"},
  {"name": "过滤器 first 数组", "tpl": "{$a|first}", "vars": {"a": ["f", "s"]}, "expect": "f"},
  {"name": "过滤器 last 数组", "tpl": "{$a|last}", "vars": {"a": ["f", "s"]}, "expect": "s"},
  {"name": "过滤器 reverse 链 json", "tpl": "{$a|reverse|json}", "vars": {"a": [1, 2, 3]}, "expect": "[3,2,1]"},
  {"name": "过滤器 merge 链 json", "tpl": "{$a|merge:$b|json}", "vars": {"a": {"x": 1}, "b": {"y": 2}}, "expect": "{\"x\":1,\"y\":2}"},
  {"name": "过滤器 round", "tpl": "{$n|round:1}", "vars": {"n": 3.14159}, "expect": "3.1"},
  {"name": "过滤器 abs", "tpl": "{$n|abs}", "vars": {"n": -5}, "expect": "5"},
  {"name": "过滤器 url_encode", "tpl": "{$s|url_encode}", "vars": {"s": "a b"}, "expect": "a%20b"},
  {"name": "trans 命名占位符", "tpl": "<!--{trans key=\"welcome\" name=\"$userName\"}-->", "vars": {"_LANG": {"welcome": "欢迎 {name}！"}, "userName": "Zandy"}, "expect": "欢迎 Zandy！"},
  {"name": "空白控制·左修剪", "tpl": "A   <!--{-if $a}-->X<!--{/if}-->", "vars": {"a": true}, "expect": "AX"},
  {"name": "空白控制·右修剪", "tpl": "<!--{if $a-}-->   X<!--{/if}-->", "vars": {"a": true}, "expect": "X"},
  {"name": "空白控制·闭合标签双侧", "tpl": "A <!--{if $a}-->X<!--{-/if-}--> B", "vars": {"a": true}, "expect": "A XB"},
  {"name": "空白控制·无空白无副作用", "tpl": "A<!--{-if $a-}-->X<!--{/if}-->", "vars": {"a": true}, "expect": "AX"},
  {"name": "空白控制·跨行修剪", "tpl": "A\n\n<!--{-if $a}-->X<!--{/if}-->", "vars": {"a": true}, "expect": "AX"},
  {"name": "template with 基本传参", "tpl": "<!--{template child.zpte.htm with=[\"k\"=>\"v\"]}-->", "files": {"child.zpte.htm": "K={$k}"}, "expect": "K=v"},
  {"name": "template with 覆盖上下文", "tpl": "<!--{template child.zpte.htm with=[\"a\"=>\"new\"]}-->", "vars": {"a": "old"}, "files": {"child.zpte.htm": "{$a}"}, "expect": "new"},
  {"name": "template with 继承上下文", "tpl": "<!--{template child.zpte.htm with=[\"b\"=>\"B\"]}-->", "vars": {"a": "A"}, "files": {"child.zpte.htm": "{$a}-{$b}"}, "expect": "A-B"},
  {"name": "template with 作用域隔离", "tpl": "<!--{template child.zpte.htm with=[\"tmp\"=>\"inner\"]}-->[{$tmp}]", "vars": {"tmp": "outer"}, "files": {"child.zpte.htm": "{$tmp}"}, "expect": "inner[outer]"},
  {"name": "is int 测试", "tpl": "<!--{if $n is int}-->I<!--{/if}-->", "vars": {"n": 5}, "expect": "I"},
  {"name": "is not int 测试", "tpl": "<!--{if $s is not int}-->NI<!--{/if}-->", "vars": {"s": "x"}, "expect": "NI"},
  {"name": "is string 测试", "tpl": "<!--{if $s is string}-->S<!--{/if}-->", "vars": {"s": "x"}, "expect": "S"},
  {"name": "is not string 测试", "tpl": "<!--{if $n is not string}-->NS<!--{/if}-->", "vars": {"n": 5}, "expect": "NS"},
  {"name": "is bool 测试", "tpl": "<!--{if $b is bool}-->B<!--{/if}-->", "vars": {"b": true}, "expect": "B"},
  {"name": "is not bool 测试", "tpl": "<!--{if $n is not bool}-->NB<!--{/if}-->", "vars": {"n": 1}, "expect": "NB"},
  {"name": "is float 测试", "tpl": "<!--{if $f is float}-->F<!--{/if}-->", "vars": {"f": 1.5}, "expect": "F"},
  {"name": "is not float 测试", "tpl": "<!--{if $n is not float}-->NF<!--{/if}-->", "vars": {"n": 1}, "expect": "NF"},
  {"name": "is numeric 测试", "tpl": "<!--{if $s is numeric}-->NUM<!--{/if}-->", "vars": {"s": "123"}, "expect": "NUM"},
  {"name": "is not numeric 测试", "tpl": "<!--{if $s is not numeric}-->NN<!--{/if}-->", "vars": {"s": "abc"}, "expect": "NN"},
  {"name": "is 链式含新类型", "tpl": "<!--{if $a is int and $b is string}-->OK<!--{/if}-->", "vars": {"a": 1, "b": "x"}, "expect": "OK"},
  {"name": "is 省略主语组合含新类型", "tpl": "<!--{if $a is int and is not string}-->OK<!--{/if}-->", "vars": {"a": 1}, "expect": "OK"},
  {"name": "template with only 隔离", "tpl": "<!--{template child.zpte.htm with=[\"a\"=>\"A\"] only}-->", "vars": {"ctx": "C"}, "files": {"child.zpte.htm": "{$a}/{$ctx|default:\"无\"}"}, "expect": "A/无"},
  {"name": "template 裸 only 空上下文", "tpl": "<!--{template child.zpte.htm only}-->", "vars": {"ctx": "C"}, "files": {"child.zpte.htm": "{$ctx|default:\"无\"}"}, "expect": "无"},
  {"name": "template with only 不影响调用方", "tpl": "<!--{template child.zpte.htm with=[\"tmp\"=>\"in\"] only}-->[{$tmp|default:\"外\"}]", "files": {"child.zpte.htm": "{$tmp}"}, "expect": "in[外]"},
  {"name": "插件 page_links 基础", "plugins": ["pagination"], "tpl": "{$p|page_links:$tp,?page=%d}", "vars": {"p": 2, "tp": 3}, "expect": "<a href=\"?page=1\" class=\"page-prev\">&laquo;</a><a href=\"?page=1\">1</a><span class=\"page-current\">2</span><a href=\"?page=3\">3</a><a href=\"?page=3\" class=\"page-next\">&raquo;</a>"},
  {"name": "插件 page_links 省略号", "plugins": ["pagination"], "tpl": "{$p|page_links:$tp,?page=%d,1}", "vars": {"p": 5, "tp": 10}, "expect": "<a href=\"?page=4\" class=\"page-prev\">&laquo;</a><a href=\"?page=1\">1</a><span class=\"page-ellipsis\">&hellip;</span><a href=\"?page=4\">4</a><span class=\"page-current\">5</span><a href=\"?page=6\">6</a><span class=\"page-ellipsis\">&hellip;</span><a href=\"?page=10\">10</a><a href=\"?page=6\" class=\"page-next\">&raquo;</a>"},
  {"name": "插件 asset 外部 URL 原样", "plugins": ["asset"], "tpl": "{\"http://cdn.example.com/a.css\"|asset}", "expect": "http://cdn.example.com/a.css"},
  {"name": "插件 asset 不存在文件原样", "plugins": ["asset"], "tpl": "{\"no/such-file.css\"|asset:.}", "expect": "no/such-file.css"},
  {"name": "插件 asset 真实文件版本号", "plugins": ["asset"], "tpl": "{\"test/fixtures/asset/app.css\"|asset:\".\"}", "expect_pattern": "^test/fixtures/asset/app\\.css\\?v=\\d+$"},
  {"name": "插件 slug 英文", "plugins": ["text"], "tpl": "{\"Hello World!\"|slug}", "expect": "hello-world"},
  {"name": "插件 slug 中文保留", "plugins": ["text"], "tpl": "{\"你好 世界\"|slug}", "expect": "你好-世界"},
  {"name": "插件 excerpt 截断", "plugins": ["text"], "tpl": "{\"hello world foo\"|excerpt:5}", "expect": "hello…"},
  {"name": "插件 excerpt 不截短", "plugins": ["text"], "tpl": "[{\"hi\"|excerpt:5}]", "expect": "[hi]"},
  {"name": "展示上下文 栅栏内指令逐字", "tpl": "A\n```\n<!--{if $on}-->YES<!--{/if}-->\n```", "vars": {"on": true}, "expect": "A\n```\n<!--{if $on}-->YES<!--{/if}-->\n```"},
  {"name": "展示上下文 栅栏外照常执行", "tpl": "```\n<!--{if $on}-->X<!--{/if}-->\n```\n<!--{if $on}-->OUT<!--{/if}-->", "vars": {"on": true}, "expect": "```\n<!--{if $on}-->X<!--{/if}-->\n```\nOUT"},
  {"name": "插件 mask 手机号", "plugins": ["text"], "tpl": "{\"13812341234\"|mask:3,4}", "expect": "138****1234"},
  {"name": "插件 filesize KB", "plugins": ["number"], "tpl": "{1536|filesize}", "expect": "1.5 KB"},
  {"name": "插件 filesize B", "plugins": ["number"], "tpl": "{500|filesize}", "expect": "500 B"},
  {"name": "插件 money 货币", "plugins": ["number"], "tpl": "{1234.5|money:\"¥\"}", "expect": "¥1,234.50"},
  {"name": "插件 percent 百分比", "plugins": ["number"], "tpl": "{0.855|percent:1}", "expect": "85.5%"},
  {"name": "插件 nav_active 命中", "plugins": ["nav"], "tpl": "{\"/about\"|nav_active:on,/about/team}", "expect": "on"},
  {"name": "插件 nav_active 未命中", "plugins": ["nav"], "tpl": "[{\"/about\"|nav_active:on,/other}]", "expect": "[]"},
  {"name": "插件 nav_active 边界不误中", "plugins": ["nav"], "tpl": "[{\"/about\"|nav_active:on,/abouts}]", "expect": "[]"},
  {"name": "插件 query_merge 覆盖", "plugins": ["nav"], "tpl": "{\"page=1&s=x\"|query_merge:[\"page\"=>2]}", "expect": "page=2&s=x"},
  {"name": "插件 seo_meta 字面量", "plugins": ["seo"], "tpl": "<!--{seo_meta title=\"标题\" description=\"描述\"}-->", "expect": "<title>标题</title><meta name=\"description\" content=\"描述\">"},
  {"name": "插件 seo_meta 表达式", "plugins": ["seo"], "tpl": "<!--{seo_meta title=\"$t\"}-->", "vars": {"t": "Hello"}, "expect": "<title>Hello</title>"},
  {"name": "插件 seo_og", "plugins": ["seo"], "tpl": "<!--{seo_og title=\"T\" type=\"article\"}-->", "expect": "<meta property=\"og:title\" content=\"T\"><meta property=\"og:type\" content=\"article\">"},
  {"name": "插件 seo_jsonld", "plugins": ["seo"], "tpl": "<!--{seo_jsonld $d}-->", "vars": {"d": {"@type": "Thing"}}, "expect": "<script type=\"application/ld+json\">{\"@type\":\"Thing\"}</script>"},
  {"name": "未知指令原样保留", "tpl": "X<!--{custom-thing a=1}-->Y", "expect": "X<!--{custom-thing a=1}-->Y"},
  {"name": "CSS 花括号不误吞", "tpl": "<style>.a{color:red}</style>", "expect": "<style>.a{color:red}</style>"}
]
```
