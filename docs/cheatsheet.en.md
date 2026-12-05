# Syntax Cheatsheet

One-page lookup for all template syntax. Full semantics and edge cases: syntax.en.md / api.en.md.

## Delimiters and Output

| Syntax | Meaning |
|---|---|
| `{$var}` | Variable output (native PHP expression; auto-escaped when default escaping is on) |
| `{$var\|escape}` / `{$var\|raw}` | Manual escaping / per-output exemption |
| `{$var\|upper\|truncate:10}` | Filter chain (29 built-in + `registerFunction` extensions) |
| `{$var\|json}` | Data → JSON (full HEX set, `</script>`-escape-proof, safe for JS context) |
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

- Loop metadata: `$_zte_loop->index/iteration/first/last/even/odd/remaining/length`
- Parent loop: `$_zte_loop->parent->index`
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
```

## Structure

| Syntax | Meaning |
|---|---|
| `<!--{extends expr}-->` + `<!--{block name}-->` | Template inheritance (parent/append/prepend, multi-level) |
| `<!--{include page.htm}-->` / `<!--{include_once …}-->` | Include (quotes optional, v1.17) |
| `<!--{template "t.htm" with=["k"=>v] only}-->` | Parameterized / isolated include |
| `<!--{macro name="f" a=""}-->…<!--{/macro}-->` | Macro (plugins/macros.php) |
| `<!--{fragment cache="key" …}-->…<!--{/fragment}-->` | Fragment cache |
| `<!--{component name="c.htm" k="v"}-->…<!--{slot name="x"}-->…<!--{/slot}--><!--{/component}-->` | Components and slots (plugins/component.php; embed synonym) |

## Native Capabilities

- `<!--{php …}-->` / `<!--{echo expr}-->`: PHP code block / echo
- `<!--{literal}-->…<!--{/literal}-->`: literal block (engine syntax not parsed)
- Line-leading ``` / ~~~ code fences: display context — directives inside are output verbatim (not executed, not diagnosed)
- Expressions are native PHP (ternary / function calls / bitwise / `??` all available)

## CLI

```bash
php scripts/precompile.php <tplDir> <cacheDir>   # deploy-time precompile
php scripts/validate.php <tplDir>                # syntax validation
php scripts/watch.php <tplDir> <cacheDir>        # dev watcher (v1.17)
php scripts/benchmark.php [sizeKB]               # benchmark
```

## Security

- API: `Zandy_Template::validate($tpl)` / `validateDetailed($tpl)` (ZPTE100-107 canonical codes; legacy ZTE1xx kept in legacy_code)
- Development-time validation is on by default; `setValidationEnabled(false)` disables it
