# Upgrading ZPTE

## From v1.20.2 to v1.20.3

v1.20.3 adds **one compile-time diagnostic** (rendered output is unchanged):

A precise-form `continue` / `break` (the directive body is exactly the
directive name) placed where no directive-level executable context exists
now fails with a precise engine diagnostic instead of the generic product-lint error. The check
fires only when every enclosing loop has entered its empty-state branch
(`loop-else` / `foreach-else` / `for-else`, whose body is emitted outside the
loop) and no `switch` is active.

- The judgement uses the nearest executable context: `continue` / `break`
  inside an inner `else` may target an outer loop that has not entered its
  else branch; inside a `switch` body `break` is valid.
- `continue N` / `break N` keep the literal-retention contract and are not
  diagnosed.
- Loops or switches emitted by plugins or `php` blocks are not part of this
  check — use native PHP statements in those contexts.

Migration: move the statement into the loop body, or restructure the
empty-state branch; for plugin/`php`-block contexts use native
`continue` / `break`.

## From v1.19 to v1.20

v1.20 introduces **one default behavior change** and **one new compile-time
diagnostic** (everything else is performance work and additive features,
fully backward compatible):

### 1. Default artifact shape: heredoc → quote

Since v1.20 the default compiled artifact switches from heredoc islands to
**single-quoted echo merging** (quote): static text is emitted as
single-quoted strings into the echo accumulator while directive PHP code is
emitted directly — artifact size drops ~44% and rendering is faster (bench:
text-page rendering -50% vs heredoc, concurrent throughput +96%).

- **Upgrade impact**: the first request after upgrading recompiles all
  caches once (expected semantics of the generation-stamp + default-shape
  change, not a regression). All four shapes produce **byte-identical
  output** — no functional difference.
- **Rollback**: to keep heredoc artifacts, set
  `siteConf['tpl_product_syntax'] = 'heredoc'` (all four shapes remain
  switchable at any time with identical output).
- See the four-shape section in [performance.md](performance.md).

### 2. Dot-syntax compile-time diagnostic: {$x.y} halts

Since v1.20, `{$item.name}` / `{$item.5}` (`$variable.bareword`) **fail at
compile time** with a migration hint — the historical behavior was a
runtime Fatal (PHP 8 `Undefined constant`) or silent garbage output
(PHP 7.x Warning + assumed 'name'):

```html
<!--  v1.19 and earlier: runtime failure / silent garbage -->
{$item.name}

<!--  v1.20 migration -->
{$item['name']}     <!-- array key -->
{$item->name}       <!-- object property -->
{$item . 5}         <!-- string concat (with space) or {$item}5 (static text) -->
{$item[5]}          <!-- numeric index -->
```

- **Unaffected**: `$a . $b` (spaced concat), `$a.$b` (variable concat),
  `1.5` (float), `$item['k']` / `$obj->p` (subscript/arrow) all keep working.
- See the dot-syntax section in [syntax.en.md](syntax.en.md).
