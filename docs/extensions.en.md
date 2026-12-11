# Extension Protocol (v1.11.0, protocol version 1.0)

> This document is the **written contract** for the template engine's extension
> points: signatures, parameters, return values, lifecycle, hook timing, and
> stability guarantees for all three extension points. Third-party plugins
> should follow this protocol rather than reverse-engineering existing plugins.
> Protocol version constant: `Zandy_Template::ZPTE_EXTENSION_PROTOCOL_VERSION`
> (canonical name, v1.18.0; the legacy `ZTE_EXTENSION_PROTOCOL_VERSION` was removed in v1.20.1).

## 1. The Three Extension Points

> Additionally, an **error-message language pack** API exists:
> `Zandy_Template::registerErrorMessages($lang, $messages, $suggestions)` (or via
> the `Zpte::registerErrorMessages(...)` facade) — third-party languages register
> as plugin files; this is outside the versioned extension protocol, contract in
> [api.en.md](api.en.md#registererrormessages).

| Extension point | Registration | Purpose | Hook |
|---|---|---|---|
| Directive plugin | `registerDirective($name, $handler, $position, $options)` | Custom `<!--{name ...}-->` syntax | before = before core compilation / after = on the compiled output |
| Filter plugin | `registerFunction($name, $handler, $position, $options)` | Custom `{$var\|name:param}` filters (also chainable after `{\|func}`) | same as above |
| Validator plugin | `registerValidator($validator)` | Compile-time template validation (may halt) | pre stage (source template, runs exactly once per compile) |

`$options` (v1.19.0): `array('deprecated' => array('since' => 'x.y', 'use' => 'replacement',
'message' => 'extra note'))` marks the plugin as deprecated — when a template uses it, `E_USER_DEPRECATED`
is raised at compile time and the notice is collected by `Zandy_Template::getDeprecations()` (key
`directive:<name>` / `function:<name>`, once per key per process); the feature keeps working.
The `contract` option was removed in v1.16.0; passing it triggers a warning.

> **Composer installation note**: when installed via Composer, `autoload.files` in
> `composer.json` loads all bundled plugins (template inheritance, macros, fragment
> cache, components and slots, filters, debug-info, etc.) — they are **always enabled**; a manual install
> requires you to `require_once` the plugin files you need. When writing custom
> plugins, assume the bundled ones are already present (duplicate registrations
> under the same name are ignored with an `E_USER_WARNING` notice).

`$position`: `'before'` (default `'after'`) — before plugins process the source
template **before** core compilation (syntax preprocessing/transformation);
after plugins run on the compiled output string **after** core compilation
(custom directives take over there).

## 2. Directive Plugin Contract

```php
Zandy_Template::registerDirective('my-tag', function ($content, $params, $context) {
    return '<div class="my">' . $content . '</div>';
});
```

**Handler signature**: `function (string $content, string $params, array $context): string`

| Parameter | Description |
|---|---|
| `$content` | Block body content (`<!--{my-tag}-->content<!--{/my-tag}-->`); empty string for single-tag form |
| `$params` | Tag parameters (`a=1` from `<!--{my-tag a=1}-->`, trimmed); empty string if none |
| `$context` | Context array, fields below |
| Return value | String replacing the tag (and block body), inserted verbatim into the output |

**Two matched forms** (the same handler receives both):
- Block: `<!--{name params}-->content<!--{/name}-->` → `$content` = inner content
- Single: `<!--{name params}-->` (not followed by `<!--{/name}-->`) → `$content` = `''`

**Context fields**:

| Field | Type | Description |
|---|---|---|
| `tplDir` | string | Template directory (normalized) |
| `cacheDir` | string | Cache directory (normalized) |
| `EOB` | string | Heredoc identifier for this compilation (use when generated code needs heredoc isolation) |
| `tplFileName` | string | Template file name (passed by the parse layer, may be empty) |

**Emission shape (static-island takeover contract; markers come from the API since v1.19.0)**: the
handler's return value enters the product verbatim, and the product is at that point inside a static
context (heredoc/nowdoc = heredoc island, quote = single-quoted echo run, native = inline HTML) —
inserting PHP code requires "close the current static context → code → reopen the static context",
and the open / close markers must come from
`Zandy_Template::staticIslandClose($EOB)` / `staticIslandOpen($EOB)` (adaptive across all four
product forms) — never hard-code `echo <<<$EOB` / `$EOB;`, and do not use
`getHeredocStart($EOB)` / `getHeredocEnd($EOB)` either (that pair serves the compiler core and
returns an empty string under the quote form — replaced PHP would land inside a single-quoted
string literal and break the artifact):

```php
Zandy_Template::registerDirective('my-if', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // single-line form: if (...) {   —— the closing brace is emitted by a paired /my-end style directive
    return Zandy_Template::staticIslandClose($EOB) . "\r\nif ($params) { " . Zandy_Template::staticIslandOpen($EOB);
});
```

In the block form `$content` is the whole paired block body and the opening-tag handler wraps it in one go:
`staticIslandClose` + code + `staticIslandOpen` + `$content` + `staticIslandClose` + code + `staticIslandOpen`
(same shape as custom-loop / component; the closing-tag handler is not invoked for the block form).

**Built-in reference implementation** (components and slots,
plugins/component.php):

- Three block-level directive plugins (`component`/`embed`/`slot`),
  demonstrating the "runtime single typed-stack routing" and the
  "heredoc takeover contract" (EOB close/reopen conservation, same shape
  as custom-loop);
- **Key constraint** (regression lock from hard-won debugging; required
  reading for new block-level plugins): the handler must **not** recursively
  call `Zandy_Template::parse()` on `$content` — under the balanced
  inside-out pairing contract, content is a mix of "static text + inner
  product code"; recompiling it treats product code as static text (heredoc
  forms push it into a static block and stage 13 escapes it; quote / native
  forms drop it into a single-quoted run / inline HTML) — nested products are
  guaranteed to break. Plugins needing an executable body wrap content
  with an emission segment of "staticIslandClose + code + staticIslandOpen"
  (see custom-loop / component implementations);
- Component rendering goes through `Zpte::engine()->includeTemplate()`
  (isolated instance + variable isolation); sandbox/guard fully aligned
  with `include`.

## 3. Filter Plugin Contract

```php
Zandy_Template::registerFunction('my-filter', function ($value, $params) {
    return 'my_php_func(' . $value . ', ' . var_export($params, true) . ')';
});
```

**Handler signature**: `function (string $value, string $params): string`

| Parameter | Description |
|---|---|
| `$value` | Current expression string (in a chain, the previous filter's output expression) |
| `$params` | Raw text after the colon (`50` in `{$v\|my-filter:50}`; surrounding quotes stripped); empty string if none |
| Return value | **Transformed PHP expression string** (not final output — the engine wraps it in `echo <return>;`) |

**Chain semantics**: `{$v|f1|f2:p}` invokes handlers left to right, `$value` passed along.
**Reserved names**: `raw` (removes auto-escaping) and `escape` (explicit escaping)
are protocol-reserved; custom filters must not use them.

**Chaining after `{|function output}` (v1.19.0)**: `{|callee:args|f1|f2}` shares the chain core
with `{$var|f1|f2}` — the handler's `$value` is the function-call expression string; an unregistered
filter name in the chain halts at compile time (filters are never dropped silently).

**Argument wrapping convention** (clarified in v1.12.0; used by all built-in on-demand plugins):

The engine splits name from params at the first `:`, and strips surrounding
quotes only when the **entire** parameter string is quoted. Handlers therefore
receive bare values and must wrap them back into valid PHP expressions:

| Parameter form | Convention | Example |
|---|---|---|
| `$`-prefixed | expression pass-through (no wrapping) | `{$v\|my-filter:$docroot}` |
| Other bare values | plugin adds quotes to form a string literal | `{$v\|my-filter:on}` → `'on'` |
| Multiple params | comma-separated (**bare `:` not allowed** — swallowed by the first-colon rule) | `{$v\|my-filter:3,4}` |
| Arrays / complex expressions | passed through as-is (`[`-prefixed, no quote stripping) | `{$v\|my-filter:["k"=>1]}` |

Reference implementation (the built-in plugins' shared pattern):

```php
$wrap = function($p) {
    $p = trim($p);
    if ($p === '') return "''";
    if ($p[0] === '$') return $p;                    // expression pass-through
    return "'" . addslashes(trim($p, "'\"")) . "'";  // string literal
};
```

## 4. Validator Contract

```php
Zandy_Template::registerValidator(function ($templateSource, $protectedRanges = null) {
    if (strpos($templateSource, 'FORBIDDEN') !== false) {
        Zandy_Template::halt('template contains forbidden content', true);
    }
});
```

**Signature**: `function (string $templateSource, array|null $protectedRanges = null): void`
- Receives the **source template** (before compilation); call `Zandy_Template::halt($msg, true)` on problems
- `$protectedRanges` (v1.17.0): the protected-range table — each item `array(startByteOffset, endByteOffset)`,
  covering literal blocks and markdown code fences (display context); directive tags inside a range are
  display text (documentation examples) and regex scans should skip them (the built-in when / custom-loop
  validators are implemented this way)
- Controlled by the `setValidationEnabled(false)` master switch
- Runs standalone even when only validators are registered (no before plugins) — v1.11.0 protocol fix

## 5. Lifecycle

```
Registration (process start / plugin file load)
  → parse() pre stages: before directive/function plugins process the source; validators run
  → structural scan (block-stack validation, plugin directive names exempt — unknown directives are opaque)
  → token compile core: unknown directives preserved verbatim
  → after plugin stage: custom directives/filters take over on the output
  → stage 13 fidelity escaping → fragment cache post-processing → artifact
```

## 6. Stability Guarantees (protocol 1.x)

- Handler signatures, context field names, and hook timing are **not changed incompatibly** within 1.x
- New context fields are compatible changes (plugins must defensively `isset`)
- The reserved-name list (built-in directive/filter names) only grows — plugins must not register names colliding with built-ins
- Duplicate-registration guard: first registration wins (subsequent handlers are ignored with an `E_USER_WARNING` — the semantics decided by load order must be visible)
- Protocol versioning: incompatible changes bump the major version (2.0), compatible additions bump the minor

## 7. Introspection API

```php
Zandy_Template::getRegisteredDirectives();  // array('before'=>[name=>handler], 'after'=>[...])
Zandy_Template::getRegisteredFunctions();   // same shape
Zandy_Template::getRegisteredValidators();  // array(callable, ...)
Zandy_Template::ZPTE_EXTENSION_PROTOCOL_VERSION; // '1.0' (canonical name; the legacy ZTE_ constant was removed in v1.20.1)
```

## 8. Plugin Skeleton and Best Practices

A minimal runnable skeleton lives at `plugins/skeleton.php` (copy and rename to start). Best practices:

1. **Name prefixing**: prefix plugin directive/filter names (`mytag-`) to avoid collisions with built-ins and other plugins
2. **Output escaping**: user data in handler output must go through `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`
3. **halt diagnostics**: on validation failure call `halt($msg, true)` with enough context to locate the problem
4. **Sandbox compatibility**: never splice template attributes/arguments into PHP expressions raw — call
   `Zandy_Template::checkExpressionAllowed($expr, $line)` first (it halts when sandbox/policy rejects)
5. **Single-file distribution**: a plugin is a single PHP file — require to register, no construction, no state

## 9. Sandbox and Plugin Boundary (v1.14.x)

**The sandbox audits template source text only, never code generated by plugins.** `tpl_sandbox` and
`tpl_sandbox_policy` check expressions and call surfaces in the host template at compile time; PHP code that a
plugin emits during the compile pipeline is not audited again. The following hard constraints follow:

1. **Plugins must be trusted**: enabling a plugin means trusting its code. Only require plugin files from
   trusted sources — never load plugin files uploaded by users, delivered from a database, or writable by
   low-privilege roles.
2. **Never splice arguments into expressions raw**: if a directive handler or filter treats an attribute
   value/argument as a PHP expression, it must re-check through the public entry first, then splice:

```php
// Directive plugin: before using an attribute value as an expression
Zandy_Template::checkExpressionAllowed($expr, $line); // superglobals / dangerous constructs / policy whitelist

// Filter plugin: same for arguments used as expressions
Zandy_Template::checkExpressionAllowed($arg, $line);
```

If a plugin produces dynamic file paths, it must perform its own boundary checks (`isTemplatePathInTplDir()`,
`isCachePathSafe()`); the sandbox does not replace filesystem boundary checks.

3. **Arguments used as callbacks / callables are call surfaces too**: when a template argument is passed as a
   callback to functions such as `array_map` / `call_user_func`, the callback target must be statically
   checkable at compile time — the built-in collection pipeline filters (map / filter / reduce / sort) follow
   exactly this rule: function-name strings, `Class::method`, and array callables are compiled into a
   synthesized call form and checked against the policy whitelist (since v1.19.0); a variable callback
   (`{$rows|map:$cb}`) resolves to whatever the host assigns (the same trust level as variable output), so a
   template author cannot inject a new call surface through it. Plugins accepting callback arguments should
   follow the same rule (`checkExpressionAllowed()` or a synthesized call form); see "Sandbox Mode and Policy
   Object" in security.en.md.

Variable injection in the sandbox is tightened as well: with `tpl_sandbox` enabled,
`extractTemplateVars()` injects only the caller's explicit `$vars`, never `siteConf` or globals (V2-09).
