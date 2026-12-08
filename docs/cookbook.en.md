# Cookbook: Common Recipes

This document collects high-frequency recipes for the Zandy_Template template engine. Each recipe provides a **scenario, a template, the data and render call, and the key output**. Every recipe was verified against the current engine on PHP 8.6 (rendered output checked byte by byte), so you can copy them as-is.

For syntax semantics, see [syntax.en.md](syntax.en.md); this document is about how to combine the pieces.

## Contents

- [Recipe 1: List Pagination](#recipe-1-list-pagination)
- [Recipe 2: Breadcrumbs and Active Navigation](#recipe-2-breadcrumbs-and-active-navigation)
- [Recipe 3: Form Echo (old values + selected/checked)](#recipe-3-form-echo-old-values--selectedchecked)
- [Recipe 4: i18n Pages (trans + ICU plurals)](#recipe-4-i18n-pages-trans--icu-plurals)
- [Recipe 5: Component-Based Layouts (inheritance + components + macros)](#recipe-5-component-based-layouts-inheritance--components--macros)
- [Recipe 6: Fragment Cache Strategy (MISS/HIT and key design)](#recipe-6-fragment-cache-strategy-misshit-and-key-design)
- [Recipe 7: Empty States and Fallbacks](#recipe-7-empty-states-and-fallbacks)
- [Recipe 8: Debugging (debug-info / debug-bar)](#recipe-8-debugging-debug-info--debug-bar)

## Recipe 1: List Pagination

**Scenario**: a pager for product lists, search results, and any long listing. The `page_links` filter (provided by `plugins/pagination.php`, loaded on demand) renders the complete strip — previous link, page sequence with the current page highlighted, ellipsis gaps, next link. Page numbers open a window around the current page; the first and last pages are always visible.

**Template** `list.htm`:

```html
<ul>
<!--{loop $items as $it}--><li>{$it['name']}</li><!--{/loop}-->
</ul>
<nav class="pager">{$page|page_links:$totalPages,"?page=%d"}</nav>
<!--{set $pattern = 'search.php?kw=' . $kwEnc . '&page=%d'}-->
<nav class="pager-wide">{$page|page_links:$totalPages,$pattern,1}</nav>
<div class="pager-single">{$page|page_links:$single,"?page=%d"}</div>
```

**Data and rendering**:

```php
require_once 'plugins/pagination.php';

$vars = array(
    'items' => array(
        array('name' => 'Alpha'),
        array('name' => 'Beta'),
    ),
    'page' => 5,        // current page
    'totalPages' => 20, // total pages
    'kwEnc' => 'zpte',  // pre-encoded search term
    'single' => 1,      // single-page case
);
$html = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, false, $vars);
```

**Key output** (page=5, totalPages=20, window radius 1):

```html
<a href="?page=4" class="page-prev">&laquo;</a><a href="?page=1">1</a><span class="page-ellipsis">&hellip;</span><a href="?page=4">4</a><span class="page-current">5</span><a href="?page=6">6</a><span class="page-ellipsis">&hellip;</span><a href="?page=20">20</a><a href="?page=6" class="page-next">&raquo;</a>
```

- Argument order: `current page | page_links:totalPages,urlPattern[,window]`; the default window radius is 2;
- `page-current` highlights the current page, `page-ellipsis` fills the gaps, and the first/last page numbers are always shown;
- With one page or fewer the filter outputs an **empty string** — single-page listings simply render no pager;
- The URL pattern is a `sprintf` format string: `%d` is the page placeholder; a literal `%` in the static part must be written `%%` (e.g. for already-encoded query values);
- Arguments starting with `$` pass through as expressions — the example builds a dynamic URL pattern that keeps the search term via `set`; everything else is treated as a string literal (quoting is optional);
- Link hrefs go through `htmlspecialchars`, so `&` in query strings renders as `&amp;`.

## Recipe 2: Breadcrumbs and Active Navigation

**Scenario**: breadcrumbs for hierarchical pages (ancestors as links, the last crumb as the current location) plus an active-state highlight for the top navigation. The `loop` object `$_zpte_loop` handles first/last detection; `nav_active` / `query_merge` from `plugins/nav.php` handle path matching and query preservation.

**Template** `layout.htm`:

```html
<ul class="nav">
<!--{loop $navItems as $item}-->
    <li class="nav-link {$item['url']|nav_active}"><a href="{$item['url']}">{$item['label']}</a></li>
<!--{/loop}-->
</ul>
<nav class="breadcrumb" aria-label="Breadcrumb">
<!--{loop $crumbs as $c}-->
    <!--{if $_zpte_loop->first}-->
    <a href="{$c['url']}">{$c['label']}</a>
    <!--{elseif $_zpte_loop->last}-->
    <span class="sep">/</span> <span aria-current="page">{$c['label']}</span>
    <!--{else}-->
    <span class="sep">/</span> <a href="{$c['url']}">{$c['label']}</a>
    <!--{/if}-->
<!--{/loop}-->
</nav>
<a class="page-2" href="?{"page=1&lang=en"|query_merge:["page"=>2]}">Page 2</a>
```

**Data and rendering**:

```php
require_once 'plugins/nav.php';

// nav_active reads $_SERVER['REQUEST_URI'] by default — set it explicitly
// under CLI to simulate the current path /docs/cookbook (unneeded on the web)
$_SERVER['REQUEST_URI'] = '/docs/cookbook';
$vars = array(
    'navItems' => array(
        array('url' => '/', 'label' => 'Home'),
        array('url' => '/docs', 'label' => 'Docs'),
        array('url' => '/about', 'label' => 'About'),
    ),
    'crumbs' => array(
        array('url' => '/', 'label' => 'Home'),
        array('url' => '/docs/', 'label' => 'Docs'),
        array('url' => '/docs/cookbook', 'label' => 'Cookbook'),
    ),
);
$html = Zandy_Template::outString('layout.htm', $tplDir, $cacheDir, false, $vars);
```

**Key output**:

- `nav_active` matches by prefix: with the current path `/docs/cookbook`, `/docs` outputs `active`, `/about` outputs an empty string, and `/` only matches the exact home page (never a subpath) — matched items render `<li class="nav-link active">`, unmatched ones `class="nav-link "`;
- The first crumb renders as a link, the last as plain text with `aria-current="page"`, and middle crumbs as "separator + link";
- `query_merge` parses the base query string and merges new parameters (same-name keys overwrite): merging `page=2` into `"page=1&lang=en"` outputs `page=2&lang=en` — so pager and sort links keep the user's current filters.

**Variants**: the second `nav_active` argument customizes the hit output (`{"\/about"|nav_active:on}` outputs `on`), and the third passes the URI explicitly (handy for tests and CLI, no `$_SERVER` dependency).

## Recipe 3: Form Echo (old values + selected/checked)

**Scenario**: re-filling a form after failed validation — escaped values in inputs and textareas, `selected`/`checked` state from the old values, and an error style on the failing field.

**Template** `form.htm`:

```html
<form method="post" action="/profile">
    <input type="text" name="name" value="{$old['name']|escape}"<!--{if $errors['name'] is not empty}--> class="is-invalid"<!--{/if}-->>
    <em class="err">{$errors['name']|escape}</em>
    <input type="email" name="email" value="{$old['email']|escape}">
    <select name="country">
        <!--{loop $countries as $code => $name}-->
        <option value="{$code}"<!--{if $old['country'] == $code}--> selected<!--{/if}-->>{$name}</option>
        <!--{/loop}-->
    </select>
    <!--{loop $plans as $plan}-->
    <label><input type="radio" name="plan" value="{$plan}"<!--{if $old['plan'] == $plan}--> checked<!--{/if}-->> {$plan}</label>
    <!--{/loop}-->
    <label><input type="checkbox" name="subscribe" value="1"<!--{if $old['subscribe']}--> checked<!--{/if}-->> Subscribe</label>
    <textarea name="bio">{$old['bio']|escape}</textarea>
</form>
```

**Data and rendering**:

```php
$vars = array(
    // values echoed back after a failed POST (typical PHP-side shape: $_POST merged with defaults)
    'old' => array(
        'name' => 'Zandy <admin>',
        'email' => 'user@example.com',
        'country' => 'cn',
        'plan' => 'pro',
        'subscribe' => true,
        'bio' => "R&D and <ops>\nsecond line",
    ),
    'errors' => array('name' => 'Name is taken', 'email' => ''),
    'countries' => array('us' => 'United States', 'cn' => 'China', 'jp' => 'Japan'),
    'plans' => array('free', 'pro', 'team'),
);
$html = Zandy_Template::outString('form.htm', $tplDir, $cacheDir, false, $vars);
```

**Key output**:

- Everything echoed goes through `|escape`: `Zandy <admin>` renders as `Zandy &lt;admin&gt;` and `R&D` as `R&amp;D` — the XSS line holds in echo-back scenarios too;
- State markers are written as **conditional fragments inside the tag**: on match they emit ` selected` / ` checked` (keep the leading space), on miss nothing at all — `<option value="cn" selected>China</option>`;
- Error styling uses an is-test: `<!--{if $errors['name'] is not empty}--> class="is-invalid"<!--{/if}-->`;
- The key/value `loop` form yields both the country code and its label, so the selected check is a single comparison.

## Recipe 4: i18n Pages (trans + ICU plurals)

**Scenario**: a page that uses all three i18n facilities at once — language-pack keys (`{LANG}`), pluralized copy (`trans` variant attributes / the ICU `plural` block), and salutation selection (the `select` block). Complex plural languages such as Russian are picked automatically by the CLDR rules.

**Template** `page.htm`:

```html
<h1>{LANG site_title}</h1>
<p class="greet"><!--{trans key="greet_user" name="$userName"}--></p>
<p class="cart"><!--{trans key="cart" count="$n" zero="Cart is empty" one="1 item in cart" other="%d items in cart"}--></p>
<p class="ru-trans"><!--{trans key="articles" locale="ru" count="$n" one="%d статья" few="%d статьи" many="%d статей" other="%d статьи"}--></p>
<p class="ru-icu">{$n, plural, =0 {Корзина пуста} one {# товар} few {# товара} many {# товаров} other {# товара}}</p>
<p class="salute">{$gender, select, male {Уважаемый гость} female {Уважаемая гостья} other {Уважаемый(ая) гость}}</p>
```

**Data and rendering**:

```php
$GLOBALS['siteConf']['tpl_default_locale'] = 'ru'; // CLDR language for ICU plural blocks (read at render time)

foreach (array(0, 1, 3, 5, 11, 21) as $n) {
    $vars = array(
        'userName' => 'Zandy',
        'n' => $n,
        'gender' => 'female',
        // pass the language pack with the explicit variables ($_LANG is not
        // pulled from $GLOBALS in explicit-vars mode)
        '_LANG' => array(
            'site_title' => 'Магазин',
            'greet_user' => 'Hello, {name}!',
        ),
    );
    $html = Zandy_Template::outString('page.htm', $tplDir, $cacheDir, true, $vars);
}
```

**Key output** (n=21, verified):

```html
<h1>Магазин</h1>
<p class="greet">Hello, Zandy!</p>
<p class="cart">21 items in cart</p>
<p class="ru-trans">21 статья</p>
<p class="ru-icu">21 товар</p>
<p class="salute">Уважаемая гостья</p>
```

- **Classic three forms** (no `locale` attribute): `zero` / `one` / `other` are language-independent — count 0 picks zero, 1 picks one, everything else picks other, with `%d` replaced by the count;
- **CLDR six categories** (`locale="ru"`): the variant is selected by language rules — for Russian, verified n=1/21 → `one`, n=3 → `few`, n=0/5/11 → `many`; a missing variant falls back to `other`;
- **The ICU `plural` block**: `tpl_default_locale` decides the category; the `=0` exact selector wins over categories; `#` outputs the count itself;
- **The ICU `select` block**: exact word matching with an `other` fallback (not a CLDR category);
- `{LANG}` and `trans` both consult the language pack (`$_LANG`) first; a `trans` key that misses the pack falls back to its variant attributes;
- Named placeholders on `trans` (`name="$userName"` → `{name}` in the pack string) are replaced as usual.

> The template above shows the Russian strings inline for the locale demo; in a real app keep the `other` branch of the ICU blocks and the `%d` forms consistent with your translation files.

## Recipe 5: Component-Based Layouts (inheritance + components + macros)

**Scenario**: when the whole site shares one page structure, split responsibilities this way — **page skeleton via inheritance** (`extends`/`block`), **reusable UI units via components** (`component`/`slot`), **parameterized inline snippets via macros** (`macro`/`call`). The three mechanisms have distinct jobs and do not replace each other.

**Layout skeleton** `layout.htm`:

```html
<!DOCTYPE html>
<html>
<head><title><!--{block name="title"}-->Demo site<!--{/block}--></title></head>
<body>
    <header><!--{block name="header"}-->Site header<!--{/block}--></header>
    <main><!--{block name="content"}--><!--{/block}--></main>
    <footer><!--{block name="footer"}-->Site footer<!--{/block}--></footer>
</body>
</html>
```

**Component template** `card.htm` (attrs injection + slot landing points):

```html
<section class="card card-{$tone}">
    <div class="card-body"><!--{slot}-->（empty）<!--{/slot}--></div>
    <footer class="card-footer"><!--{slot name="meta"}-->--<!--{/slot}--></footer>
</section>
```

**Page** `dashboard.htm` (consuming all three):

```html
<!--{extends layout.htm}-->

<!--{block name="title"}-->Dashboard · {$siteName}<!--{/block}-->

<!--{block name="content"}-->
<!--{macro name="badge" role="" tone="muted"}-->
<span class="badge badge-{$tone}">{$role}</span>
<!--{/macro}-->
<h1><!--{trans key="dash_title" count="$total" zero="Overview" one="1 project" other="%d projects"}--></h1>
<!--{component name="card.htm" tone="warn"}-->
Disk usage above 90%.
<!--{slot name="meta"}-->Reviewed by {$reviewer}<!--{/slot}-->
<!--{/component}-->
<ul class="team">
    <!--{loop $members as $m}-->
    <li>{$m['name']} <!--{set $role = $m['role']}--><!--{call name="badge" role="$role" tone="ok"}--></li>
    <!--{/loop}-->
</ul>
<!--{/block}-->
```

**Data and rendering**:

```php
require_once 'plugins/template-inheritance.php';
require_once 'plugins/component.php';
require_once 'plugins/macros.php';

$vars = array(
    'siteName' => 'Acme',
    'reviewer' => 'Ops Team',
    'total' => 3,
    'members' => array(
        array('name' => 'Ada', 'role' => 'Admin'),
        array('name' => 'Bohr', 'role' => 'Editor'),
    ),
);
$html = Zandy_Template::outString('dashboard.htm', $tplDir, $cacheDir, false, $vars);
```

**Key output**:

- Inheritance: `<title>Dashboard · Acme</title>` (child block overrides the parent's), while the untouched footer keeps the parent's default content;
- Macros: `tone="ok"` is substituted textually at compile time into `badge-{$tone}`, while `{$role}` stays runtime and picks up each loop iteration — `<span class="badge badge-ok">Admin</span>`; the macro definition itself never appears in the output;
- Components: `tone="warn"` is injected into the component template's scope (`class="card card-warn"`); the default slot emits the consumer body; the named slot `meta` renders in the **consumer's scope** (`Reviewed by Ops Team` reads the caller's variable).

**Notes**:

- **Macro definitions must live inside a block**: the preprocessing pipeline runs in a fixed order — inheritance → macros → fragment cache — so a macro defined outside any block is dropped during the inheritance merge and its `call` stays in the output verbatim (verified behavior);
- `call` attribute values are simple strings; subscripted expressions like `role="$m['role']"` cannot be passed — bounce the value through `set` into a plain variable first (as in the example);
- Component attrs accept string scalars only (never evaluated); for complex data use a `template with=` include instead.

## Recipe 6: Fragment Cache Strategy (MISS/HIT and key design)

**Scenario**: expensive page regions such as a hot-items sidebar or a product listing. The `cache` directive from `plugins/fragment-cache.php` executes the block and persists it on the first render (MISS), then replays the frozen output on later renders (HIT). Three invalidation levers: `depends` (auto-expire when a version value changes), `tags` (event-driven bulk purge), and `time` (TTL backstop).

**Template** `dash.htm`:

```html
<!--{cache key="hot:sidebar" time="300" tags="sidebar"}-->
<aside class="hot">rev={$dataRev}</aside>
<!--{/cache}-->
<!--{cache key="$listKey" time="300" depends="$dataRev"}-->
<ul class="list">
<!--{loop $items as $it}--><li>{$it}</li><!--{/loop}-->
</ul>
<!--{/cache}-->
```

**Data and rendering** (four renders to observe MISS/HIT):

```php
define('ZPTE_FRAGMENT_CACHE_DEBUG', true); // stats gate (canonical name)
define('ZPTE_FRAGMENT_CACHE_DEBUG', true);  // canonical name (legacy ZTE_FRAGMENT_CACHE_DEBUG also works)
                                           // stats calls into the compiled product
require_once 'plugins/fragment-cache.php';

function renderDash($tplDir, $cacheDir, $rev, $items) {
    return Zandy_Template::outString('dash.htm', $tplDir, $cacheDir, true, array(
        'dataRev' => $rev,
        'listKey' => 'products:list', // variable cache key ($ passes through as an expression)
        'items' => $items,
    ));
}

$h1 = renderDash($tplDir, $cacheDir, 'r1', array('A', 'B')); // 1) all MISS, rendered live
$h2 = renderDash($tplDir, $cacheDir, 'r2', array('C', 'D')); // 2) sidebar HIT (frozen r1), list MISS via depends
$h3 = renderDash($tplDir, $cacheDir, 'r2', array('C', 'D')); // 3) all HIT, byte-identical to 2)
zpte_clear_cache_by_tag('sidebar');                           // 4) event purge
$h4 = renderDash($tplDir, $cacheDir, 'r2', array('C', 'D')); //    sidebar MISS (shows r2), list still HIT

$stats = zpte_get_fragment_cache_stats(); // ['hit'=>4, 'miss'=>4, 'keys'=>['hot:sidebar'=>['hit'=>2,'miss'=>2'], ...]]
```

**Key output** (verified):

- In render 2 the sidebar still shows `rev=r1` — **a HIT replays the frozen output**; later variable changes do not touch cached content;
- After `depends="$dataRev"` moves from r1 to r2, the list re-renders immediately as `<li>C</li><li>D</li>` (the dependency value participates in the cache key);
- `zpte_clear_cache_by_tag('sidebar')` removes only the sidebar's fragment files; the list is untouched;
- Keys are scoped per template (the template identity is mixed in at compile time) — two templates using the same `key` never overwrite each other;
- When an `if="$cacheable"` condition is false, the block runs live and **nothing is written to the cache**, counted as `skip` — the classic use is caching for guests only (`if="!$isLoggedIn"`).

**Notes**:

- Fragment files live under `cacheDir/fragments/*.cache`; switching a `depends` version leaves the previous version's files behind (no auto-cleanup) — `zpte_clear_all_fragment_cache()` sweeps them;
- `zpte_get_fragment_cache_stats()` accepts both names at compile time and runtime (canonical `ZPTE_FRAGMENT_CACHE_DEBUG`, legacy `ZTE_FRAGMENT_CACHE_DEBUG` compatible) — either set to true enables it;
- Key design convention: a stable prefix plus a scope (`hot:sidebar`, `guest:panel`), data dimensions via a variable key or `depends`, event invalidation via `tags`.

## Recipe 7: Empty States and Fallbacks

**Scenario**: a listing page that presents all three data shapes properly (data / load failure / empty collection); one-line loop empty states; `default` filter for optional fields.

**Template** `list.htm`:

```html
<!--{if $items is array and is not empty}-->
<ul class="list">
    <!--{loop $items as $item}-->
    <li>{$item['title']}</li>
    <!--{/loop}-->
</ul>
<!--{elseif $items is null}-->
<p class="error">Failed to load <a href="/retry">retry</a></p>
<!--{else}-->
<p class="empty">Nothing here yet — publish the first post.</p>
<!--{/if}-->
<section class="comments">
<!--{loop $comments as $c}-->
    <div class="comment">{$c}</div>
<!--{loop-else}-->
    <p class="empty">No comments yet.</p>
<!--{/loop}-->
</section>
<p class="tagline">{$tagline|default:"(no tagline)"}</p>
<p class="count">{$n, plural, =0 {No results} one {# result} other {# results}}</p>
```

**Data and rendering** (one render per shape):

```php
$hData = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, true, array(
    'items' => array(array('title' => 'First post'), array('title' => 'Second post')),
    'comments' => array('nice!', '+1'),
    'tagline' => 'Ship fast',
    'n' => 2,
));
$hNull = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, true, array(
    'items' => null, 'comments' => array(), 'tagline' => '', 'n' => 0,
));
$hEmpty = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, true, array(
    'items' => array(), 'comments' => array(), 'tagline' => 'Ship fast', 'n' => 0,
));
```

**Key output** (verified):

- `is array and is not empty` (chained is-test) distinguishes "an array with items"; `$items is null` gets its own load-failure branch (with a retry link); an empty array falls to the `else` empty state — the three shapes never bleed into each other;
- `loop-else` runs its body when the array is empty; **an early `break` is not an empty state** (once the body has run, the else branch never will);
- The `default` filter falls back on an `empty()` check: an undefined or empty-string `$tagline` renders the fallback copy, a real value passes through untouched;
- Count-style copy maps directly onto the ICU `plural` `=0` exact selector: `No results` / `2 results` in one step.

## Recipe 8: Debugging (debug-info / debug-bar)

**Scenario**: tracking down template issues during development. `debug-info` (a text block) prints template/runtime diagnostics; `debug-bar` (a floating bar at the bottom of the page) aggregates request-level information. Both are gated by `tpl_debug` — **with the gate off they output nothing**, so the directives can stay in templates permanently.

**Template** (the two diagnostic directives can live at the end of a template; they vanish in production):

```html
<div class="page">Hello {$name}</div>
<!--{debug-info vars}-->
<!--{debug-bar full}-->
```

**Data and rendering**:

```php
require_once 'plugins/debug-info.php';
require_once 'plugins/debug-bar.php'; // loaded on demand (not in the builtin chain)

$GLOBALS['siteConf']['tpl_debug'] = true;      // master gate: the only switch for debug directives
$GLOBALS['siteConf']['tpl_debug_full'] = true; // capability gate: the debug-bar vars section
$GLOBALS['name'] = 'Zandy';
$GLOBALS['password'] = 'hunter2';  // sensitive key (blacklist substring match)
$GLOBALS['api_key'] = 'sk-123';

$html = Zandy_Template::outString('page.htm', $tplDir, $cacheDir);
```

**Key output** (verified):

- With `tpl_debug` unset: both directives output **nothing** (fail-closed) — only business content renders;
- `debug-info vars`: a "template debug info (runtime)" text block — template file/dirs/cache dir, current time, PHP version, memory (peak) plus the variable snapshot; time/memory/variables are evaluated **at runtime**, so values stay live even on cache hits;
- Sensitive-key masking: variable names matching the blacklist (`password` / `passwd` / `pwd` / `secret` / `token` / `key` / `api_key`, substring match) render as `***隐藏***` with the original value absent;
- `debug-bar`: a fixed floating bar at the bottom (no JS; native `details`/`summary` collapsing) with sections for engine / request (duration, memory) / template (tplDir, cacheDir) / deprecation notices; loaded together with `fragment-cache`, it appends a "fragment cache" section (hit/miss/hit rate/hot keys);
- The `debug-bar full` vars section requires `tpl_debug_full=true`; without it the bar shows a "vars snapshot hidden" placeholder;
- Argument forms: `debug-info` (basics) / `debug-info vars` (+snapshot) / `debug-info stack` (+call stack); `debug-bar` (basics) / `debug-bar vars|full` (+vars section);
- Production best practice: keep `tpl_debug` off — the directives emit nothing even when present in templates.

## See Also

- [Syntax reference](syntax.en.md) — full syntax semantics and edge cases
- [Usage guide](usage.en.md) — installation, configuration, variable passing
- [Performance guide](performance.en.md) — compile cache and render tuning
- [Plugin guide](../plugins/README.md) — directive/filter extension points
- [Examples](../examples/README.md) — runnable demo scripts
