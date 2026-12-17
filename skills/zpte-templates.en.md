---
name: zpte-templates
description: Write ZPTE (Zandy PHP Template Engine, static facade `Zpte` / instance `ZpteEngine`) PHP templates — syntax rules, 29 built-in filters, common patterns and pitfalls Use when the user asks to write, modify, or debug templates for this engine. 编写 ZPTE 模板时使用。
---

# ZPTE Template Authoring Guide

ZPTE (Zandy PHP Template Engine, static facade `Zpte` / instance `ZpteEngine`) is a single-file template engine for PHP 5.6-8.6. Templates are a **pure HTML superset**:
logic is wrapped in HTML comments (`<!--{...}-->`), output uses braces (`{...}`) — uncompiled templates preview directly in the browser.
Prefer the `.zpte.htm` suffix for template files (browser preview + dedicated file type); `.zpte` suits IDE-only projects. Legacy `.htm` remains fully compatible. Native pure-`.zpte` rendering and CLI scanning ship in the next release; on current released versions use `.zpte.htm` or `.htm`.

## Syntax Rules

### Output
```
{$var}                    variable (auto-escaped when auto_escape or setDefaultEscape('html') is on; |raw exempts)
{$arr['key']}             array access
{$a+1} {strtoupper($s)}   any PHP expression (pass-through PHP)
{$v|upper|escape}         filter chain (left to right)
{|func} {|date:'Y-m-d'} {|Class::m:'x'}   function output: PHP function / static method, chainable ({|getcwd|upper}, v1.19)
{echo expr}               raw expression output (not escaped)
{LANG key}                language pack
{'CONSTANT_NAME'|constant}  PHP constant (v1.19 filter channel; same as {|constant:'NAME'}; {CONST_NAME} deprecated)
{|date:'Y-m-d'}           date (v1.19; {time}/{now}/{date "…"} deprecated — use {|time}/{|date:'…'})
```

### Control Structures (HTML-comment delimited)
```
<!--{if $a > 5}-->...<!--{elseif $b}-->...<!--{else}-->...<!--{/if}-->
<!--{if $x is empty}--> is-tests, 11 types: empty/null/array/object/int/string/bool/float/numeric/callable/scalar (with is not, chaining & anywhere-in-expression)
line-leading ``` fence: display context — directives inside fences are output verbatim without executing (embed examples in doc templates without literal)
<!--{loop $rows AS $k => $v}-->...<!--{/loop}-->     six formats (AS / key-value / value-only)
<!--{loop $rows $r}-->...<!--{loop-else}-->empty<!--{/loop}-->   empty-state branch
<!--{foreach $rows as $r}-->...<!--{foreach-else}-->empty<!--{/foreach}-->
<!--{for $i=0; $i<3; $i++}-->...<!--{/for}-->     for-else shares the empty-state form: ...<!--{for-else}-->empty<!--{/for}--> (runs on zero iterations, v1.19)
<!--{switch $x}--><!--{case 'a'}-->A<!--{break-case 'b'}-->B<!--{default}-->D<!--{/switch}-->
```
Inside loops, the `$_zpte_loop` object: `index/iteration/first/last/length/even/odd/remaining/parent`

### Block Features
```
<!--{literal}-->{$raw} output as-is<!--{/literal}-->    literal block (for syntax display)
<!--{autoescape js}-->{$s}<!--{/autoescape}-->          context escaping (js/url/css/html)
<!--{trans key="k" count="$n" zero="none" one="1 item" other="%d items"}-->  i18n pluralization
{$count, plural, =0 {none} one {1 item} other {# items}}   ICU plural block (inline, #=count, locale=siteConf tpl_default_locale)
{$gender, select, male {Mr.} female {Ms.} other {hidden}}  ICU select block (exact word + other fallback)
<!--{trans key="welcome" name="$user"}-->               named placeholder {name}
<!--{set $v = 'x'}-->  <!--{php}-->...<!--{/php}-->
<!--{template header.zpte.htm}-->  <!--{template child.zpte.htm with=["k"=>"v"]}--> pass vars (isolated, no leak)
<!--{template child.zpte.htm with=[...] only}-->  with-only: no caller context; bare only = empty context
<!--{-if $a-}-->...<!--{-/if-}-->   whitespace control (- trims static whitespace beside the tag)
<!--{include file.php}-->
<!--{extends base.zpte.htm}--><!--{block name="content"}-->...<!--{/block}-->  inheritance (plugin)
<!--{cache key="k" time="60"}-->...<!--{/cache}-->       fragment cache (plugin)
<!--{component name="alert.zpte.htm" type="danger"}-->...<!--{slot name="footer"}-->...<!--{/component}-->
          components and slots (plugin): attrs injected into component template scope; slot = capture on caller side, outlet inside component template (outputs default when not injected); embed synonym
<!--{component name="notice.zpte.htm" with=["title" => $title] cache="3600" cache-key="notice" cache-tags="notice,home"}-->Static body<!--{/component}-->
          component output cache (v1.22): the consumer body must be static; pass dynamic values to the skeleton via with/props; embed has identical semantics
<!--{component name="slow.zpte.htm" with=["id" => $id] defer}-->Loading…<!--{/component}-->
          streaming defer (v1.22): bare defer equals defer="append"; defer="script", defer="event" and defer="esi" are also available
<!--{* template comment, removed at compile time *}-->
```

Component cache keys automatically cover the skeleton, dependency chain, engine configuration and
attrs digest; an explicit `cache-key` is only an additional fragment. Deferred components require
`require_once 'plugins/component-defer.php'` and consumption through
`foreach (Zpte::stream(...) as $chunk)` or `Zpte::outStream(...)`; `outString()` is not network
streaming. `script` requires explicit `tpl_defer_allow_script=true`, `event` is only for standalone
SSE/JSONL endpoints, and `esi` requires `tpl_defer_secret` and cannot be combined with `cache`.

## Built-in Filters (29)
upper lower escape truncate default nl2br date raw capitalize title trim
length number_format json slice first last reverse merge round abs url_encode
map filter reduce sort column plural constant

- Arguments: `{$v|truncate:50}`, `{$v|number_format:2}`, `{$v|slice:1,3}`
- Chaining: `{$v|trim|capitalize|escape}`; arrays chain into json: `{$arr|reverse|json}`
- constant: `{'PHP_VERSION'|constant}` — defined literals are inlined at compile time, otherwise resolved by constant() at runtime
- On-demand plugins (explicitly require plugins/<name>.php): pagination / asset versioning /
  text (slug/excerpt/mask) / number (filesize/money/percent) / nav / seo / component-defer (streaming defer)
- Plugin argument convention: `$`-prefixed values pass through as expressions, everything
  else is a string literal; multiple arguments are comma-separated
- ICU MessageFormat (v1.20): `{$n, plural, offset:N =0 {…} one {…} other {…}}` — offset:N is for
  "including the speaker" cases (categories and =N exact matches are evaluated against the
  value minus N; `#` shows the original count); plural blocks only

## Pitfalls (must follow)
1. **The loop empty-state branch is `<!--{loop-else}-->`**, not `<!--{else}-->` (the latter belongs to if)
2. **case/default must be direct children of switch** (not wrapped in if)
3. **elseif cannot follow else**; only one default per switch
4. Blocks must close in reverse order of opening (`if→loop→/if→/loop` is rejected at compile time with line numbers)
5. Expressions are pass-through PHP — `{$obj->method()}` works, but sandboxed environments require the policy whitelist
6. Custom directive/filter names must not collide with built-ins (registerDirective rejects them)
7. Keep templates pure rendering — side effects in php blocks run twice under the eval fallback
8. **No dot syntax `{$item.name}`** (compile-time error since v1.20) — array key `{$item['name']}`,
   object property `{$item->name}`, numeric index `{$item[5]}`, concat `{$item . 5}` (with space)

## Compile Switches (siteConf)
`auto_escape` (auto escaping) / `tpl_default_escape` (global default escaping context: html/js/url/css, v1.17) /
`tpl_sandbox` (sandbox) / `tpl_sandbox_policy` (policy object) /
`tpl_strict_variables` (strict variables) / `template_vars_mode` (open/explicit/whitelist) /
`tpl_skip_exec_lint` (declare to skip exec-tier syntax lint) / `tpl_eval_fallback` (eval syntax fallback, on by default) / `tpl_error_map` (PHP 7+ runtime error → template line) /
`tpl_lock_timeout` (compile lock timeout) / `tpl_include_max_depth` (include depth limit)

## Debugging Tools
- `Zpte::validate($tpl)` → structural diagnostics array (non-fatal); `validateDetailed()` → structured diagnostics (error codes ZPTE101-107 / line / fix suggestion / snippet)
- `Zpte::audit($tpl)` → unescaped-output audit (XSS surface)
- `Zpte::getLastSourceMap()` → compiled-line → template-line mapping
- `Zpte::mapCompiledLine($line)` → runtime-error line lookup back to template line
- `scripts/validate.php <tplDir>` → batch structural diagnostics CLI (CI gate)


## Local Dev Workflow (verify your templates)

After writing templates, self-verify with these zero-dependency commands:

```bash
php scripts/validate.php ./templates          # structure diagnostics: ZPTE1xx code/line/fix (non-zero exit = defects)
php scripts/map.php --tpl-dir ./templates --orphans   # unreferenced templates (dead-template hunt)
php scripts/dev-server.php --tpl-dir ./templates      # local server + hot reload (browser auto-reloads on save)
```

For debug output use `<!--{debug-bar}-->` (visual bar; only renders when tpl_debug is on — zero
disclosure surface in production). It docks at the page bottom with collapsible sections:
engine / request / template / vars snapshot.
- Error message language: `tpl_error_lang` (`'zh'` default | `'en'`; third-party languages via `registerErrorMessages()`)
