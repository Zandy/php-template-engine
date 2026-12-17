# Syntax Cheatsheet

One-page lookup for all template syntax. Full semantics and edge cases: syntax.en.md / api.en.md.

## Delimiters and Output

| Syntax | Meaning |
|---|---|
| `{$var}` | Variable output (native PHP expression; auto-escaped when default escaping is on) |
| `{$var\|escape}` / `{$var\|raw}` | Manual escaping / per-output exemption |
| `{$var\|upper\|truncate:10}` | Filter chain (29 built-in + `registerFunction` extensions) |
| `{$var\|json}` | Data → JSON (full HEX set, `</script>`-escape-proof, safe for JS context) |
| `{$rows\|column:'name'}` / `{$rows\|map:fn($r) => $r['n']}` / `{$rows\|filter:fn($r) => $r['s'] > 60}` / `{$nums\|reduce:fn($c, $x) => $c + $x, 0}` / `{$rows\|sort:fn($a, $b) => $a['id'] <=> $b['id']}` | Collection pipeline filters (v1.19): column / map / filter / reduce / sort — arguments are PHP expressions (arrow functions PHP 7.4+, function-name strings 5.6-compatible), chainable |
| `{\|func}` / `{\|func:arg}` / `{\|func(args)}` | Function output (v1.19): echoes a PHP function / static method's return value; `{\|Class::method:'x'}` supports namespaces |
| `{\|func\|upper\|truncate:10}` | Function output + filter chain (isomorphic to `{$var\|filter}`); same security gate as `{echo}`, whitelisted under the sandbox |
| `{'PHP_VERSION'\|constant}` | Constant-output filter (v1.19): defined literals are inlined at compile time, otherwise resolved by constant() at runtime |
| `{time}` / `{now}` / `{date "format"}` / `{CONST_NAME}` | Deprecated since v1.19 — use `{\|time}` / `{\|date:'Y-m-d H:i:s'}` / `{\|date:'format'}` / `{\|constant:'NAME'}` |
| `[%* comment *%]` | Template comment (removed from compiled output; follows delimiters) |
| `<!--{set $v = expr}-->` | Variable assignment |

## Conditionals and Loops

```html
<!--{if cond}-->…<!--{elseif cond}-->…<!--{else}-->…<!--{/if}-->
<!--{loop $arr AS $v}-->…<!--{loop-else}-->…<!--{/loop}-->
<!--{foreach $arr AS $k => $v}-->…<!--{foreach-else}-->…<!--{/foreach}-->
<!--{for $i = 0; $i < 10; $i++}-->…<!--{for-else}-->…<!--{/for}-->   for-else = empty-state branch (runs on zero iterations, unified with the two above, v1.19)
```

- Loop metadata: `$_zpte_loop->index/iteration/first/last/even/odd/remaining/length`
- Parent loop: `$_zpte_loop->parent->index`
- `break` / `continue` inside loops (breaking out early is not an empty state — the else body is skipped)

## is Tests (composable anywhere in an expression)

```
$v is empty / is not empty / is null / is array / is int / is string
is bool / is float / is numeric / is object / is callable / is scalar
$o > 1 and $v is empty      (comparison first ✓ v1.17)
($v is empty)               (parenthesized ✓ v1.17)
$a is array and is not empty (chained with omitted subject)
```

## switch

```html
<!--{switch $x}-->
<!--{case 1}-->…<!--{break-case 1}-->
<!--{default}-->…<!--{/switch}-->
```

## Escaping Contexts

```html
<!--{autoescape js}-->…<!--{/autoescape}-->   <!-- js/url/css/html -->
```

- Global default escaping: `setDefaultEscape('html')` (v1.17; see security.en.md)

## i18n

```html
<!--{trans key="greet" name="$name" count="$n"}-->…<!--{/trans}-->
<!--{trans key="apples" locale="ru" count="$n" one="…" few="…" many="…" other="…"}-->…<!--{/trans}-->
{$count, plural, =0 {none} one {1 item} other {# items}}   ICU plural block (#=count; locale=siteConf tpl_default_locale)
{$gender, select, male {Mr} female {Ms} other {Mx}}  ICU select block (exact word match + other fallback)
{$w|plural}   English pluralization filter (items/boxes/babies/people…)
```

## Structure

| Syntax | Meaning |
|---|---|
| `<!--{extends expr}-->` + `<!--{block name}-->` | Template inheritance (parent/append/prepend, multi-level) |
| `<!--{template page.zpte.htm}-->` / `<!--{template "t.zpte.htm" with=["k"=>v] only}-->` | Template include / parameterized include / isolated mode |
| `<!--{include helper.php}-->` / `<!--{include_once …}-->` | PHP file inclusion (quotes optional, v1.17; executed as PHP, not a template) |
| `<!--{macro name="f" a=""}-->…<!--{/macro}-->` | Macro (plugins/macros.php) |
| `<!--{props title="Default" count:int="0" kind:required}-->` | Component props contract (plugins/component.php: defaults / types / required; int/float/bool coerce k="v" literals, array/object via with) |
| `<!--{component name="c.zpte.htm" cache="3600" cache-key="k" cache-tags="t"}-->` | Component output cache (static bodies only; auto-invalidates on skeleton/attrs/config change; tag purge & PSR-16) |
| `<!--{component name="slow.zpte.htm" defer}-->` | Streaming deferred component (plugins/component-defer.php; defer="append/script/event/esi" with `Zpte::stream()` / `Zpte::outStream()`) |
| `<!--{cache key="k" time="3600" …}-->…<!--{/cache}-->` | Fragment cache (plugins/fragment-cache.php, loaded with builtin) |
| `<!--{component name="c.zpte.htm" k="v" with=["k"=>$v]}-->…<!--{slot name="x"}-->…<!--{/slot}--><!--{/component}-->` | Components and slots (plugins/component.php; embed synonym; supports `with=[...]` expression attrs reusing `block` skeletons/blocks, with `parent` referencing skeleton defaults) |

## Native Capabilities

- `<!--{php}-->…<!--{/php}-->` / `{echo expr}`: PHP code block / expression output (PHP capability syntax — the template source must be trusted; the sandbox rejects `php` blocks)
- `<!--{literal}-->…<!--{/literal}-->`: literal block (engine syntax not parsed; wrap literal `{|` text in it)
- Line-leading ``` / ~~~ code fences: display context — directives inside are output verbatim (not executed, not diagnosed)
- Expressions are native PHP (ternary / function calls / bitwise / `??` all available)

## CLI

```bash
php scripts/precompile.php <tplDir> <cacheDir>   # deploy-time precompile
php scripts/validate.php <tplDir>                # syntax validation
php scripts/validate.php <tplDir> --audit [--json]   # unescaped-output audit (v1.19, informational, exit code unaffected)
php scripts/watch.php <tplDir> <cacheDir>        # dev watcher (v1.17)
php scripts/dev-server.php --tpl-dir <dir> --doc-root <dir>   # dev server + hot reload (v1.18)
php scripts/map.php --tpl-dir <dir> [--orphans]  # template usage graph (v1.18)
php scripts/check-versions.php [--strict]        # version matrix check (release gate, v1.18)
php scripts/benchmark.php [sizeKB]               # benchmark
```

## Security

- API: `Zpte::validate($tpl)` / `validateDetailed($tpl)` (ZPTE100-107 / ZPTE110 canonical codes)
- Escape audit: `--audit` classifies `{$…}` output points three ways (escaped / raw / unannotated); the `audit()` API additionally covers the `{echo}` / `{|…}` direct-output forms (see security.en.md)
- Sandbox: `tpl_sandbox` + `tpl_sandbox_policy` whitelist — `{|…}` is fail-closed under the sandbox; the boolean sandbox does not restrict function calls, so untrusted templates require a policy
- Deprecation channel: `{time}` / `{now}` / `{date …}` / `{CONST}` trigger `E_USER_DEPRECATED` at compile time and are collected by `getDeprecations()` (once per key per process)
- Development-time validation is on by default; `setValidationEnabled(false)` disables it
