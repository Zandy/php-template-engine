# Upgrading ZPTE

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
