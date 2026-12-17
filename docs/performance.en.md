# Zpte Performance Optimization Guide

> This document provides performance optimization tips and best practices for the Zpte template engine.

## Table of Contents

1. [Performance Characteristics](#performance-characteristics)
2. [Caching Mechanism](#caching-mechanism)
3. [Compile Optimization](#compile-optimization)
4. [Runtime Optimization](#runtime-optimization)
5. [Memory Optimization](#memory-optimization)
6. [Performance Testing](#performance-testing)

---

## Performance Characteristics

Zpte is a **compiled template engine** with the following performance characteristics:

- ✅ **Compile-time parsing**: templates are compiled into PHP code on first use and executed directly as PHP afterwards
- ✅ **Zero runtime overhead**: the compiled code is pure PHP, with performance close to native PHP
- ✅ **Smart caching**: template file changes are detected automatically, and recompilation happens only when necessary
- ✅ **Efficient string handling**: four static-block product forms (`tpl_product_syntax`, v1.19.0) —
  quote (default since v1.20.0 — artifact -32%, compile 2.1×) / heredoc (historical form, kept as an option) / nowdoc (literal form) / native (inline HTML + PHP islands); all four render
  byte-identical output. **In steady state (opcache on) the four forms are on par** (v1.20.3
  release-grade re-test: 200KB text-page 0.06–0.08ms), **while opcache-off or the 2s post-deploy
  window still shows per-form gaps**: quote 0.46 / heredoc 0.84–0.92 / nowdoc 0.65–0.67 /
  native 0.35–0.39ms (CLI rows: native -54% opcache-off / -62% prot2 vs heredoc; FPM-prot2 native 0.72 is an outlier; the v1.19.0 snapshot agrees) — see section 0.0c and the [benchmark repository](https://github.com/Zandy/php-template-engine-bench)

**Performance comparison**:
- Compiled template engines (Zpte): performance close to native PHP
- Interpreted template engines: parsed at runtime, lower performance

---

## Caching Mechanism

### How Caching Works

1. **First compile**: template file → parse → PHP code → cache file
2. **Subsequent use**: check the template file modification time → use the cache (if unmodified)
3. **Force refresh**: set `$forceRefreshCache = true` to force recompilation

### Cache Usage Recommendations

```php
// ✅ Recommended: make full use of the cache
// First compile (slower, about 30-50ms)
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);

// Subsequent use (very fast, about 0.5-2ms, 90%+ performance gain)
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);

// Force a refresh after the template changes (development environment)
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, true);
```

### Cache Directory Optimization

```php
// ✅ Recommended: use a dedicated cache directory
$cacheDir = '/path/to/cache/';

// Suggestions:
// 1. Use SSD storage (improves I/O performance)
// 2. Clean up old cache periodically (recommended at deployment time)
// 3. Set appropriate file permissions (avoid permission problems)

// Example of cleaning old cache
function cleanOldCache($cacheDir, $maxAge = 3600) {
    $files = glob($cacheDir . '**/*.php');
    foreach ($files as $file) {
        if (time() - filemtime($file) > $maxAge) {
            unlink($file);
        }
    }
}
```

---

## Compile Optimization

### 0. Deployment-time Precompile (v1.11.0, standard for production releases)

`scripts/precompile.php` recursively precompiles all templates at deployment time—zero compile latency on the first request:

```bash
php scripts/precompile.php <template directory> <cache directory>
# Outputs per-file results + a summary; exit code 1 if any fails (can gate a release pipeline)
```

The recursive scan includes subdirectories, and relative paths serve as template names; plugin syntax such as
inheritance/macro/fragment cache is automatically available (plugins/builtin.php is loaded internally). Already-fresh cache entries are skipped
automatically (incremental warm-up).

### 0.0b Streaming compilation and the validation switch (v1.16.0)

Since v1.16.0 compilation uses a **streaming lexer** (token generator; the
token array is never materialized) — measured compile-time memory peak
dropped from **24.5× to 16.4×** of template size (about 3 MB saved per
590 KB template).

Structural validation (`setValidationEnabled`, **on** by default) is
**fused into the compile loop** since v1.17.0: structural checks run
inline while lexing happens once — the validation overhead dropped from
~29%~35% (v1.16.0) to a measured **15%~21%** (400 KB template median
9.4 ms -> 7.4 ms). **Production no longer needs to disable validation**
(error quality and interception stay intact); only turn it off for
extreme performance needs:

```php
Zpte::setValidationEnabled(false);
```

With validation off, structural checks are skipped (another 15%~21%
faster) at the cost of compile-time interception — structural errors
surface at runtime instead. Only recommended for deployments whose
templates are already fully verified.

### 0.0c Render Hot-Path Optimization (v1.19.0)

Once the compiled artifact is cached, every render (`outString` / `outCache` → include)
runs a short **guard chain**: path resolution → freshness check → directory-tree
confirmation → artifact include. v1.19.0 optimized this chain with two in-process
changes — **no semantic change, no configuration**:

- **Directory-existence memo**: `mkdir()` returns immediately for directories already
  confirmed to exist in this process, saving 3-4 `stat` calls per render on the hot
  path (previously 4-5); when the directory is deleted externally (cache flush /
  deployment window), an `is_dir` re-check invalidates the memo and rebuilds the
  directory tree — **self-healing**, no process restart needed
- **Same-second tie re-verification memo**: for renders that follow a compile within
  the **same second**, template and artifact mtimes are equal, so the freshness check
  falls into its "tie" branch and re-verifies by reading the artifact header +
  `md5_file` (~19µs per call). Once verification passes, the result is remembered
  in-process keyed by "artifact path + artifact/template mtime + template size" —
  an mtime change, a size change or a process restart all force re-verification
  (the conservative direction is unchanged); in addition, 3 places doing an
  `is_file` + `filemtime` double stat were merged into a single `@filemtime`

Measured on the development machine (1 KB template, in-process mean of 3000 runs):

| Stage | Before | After |
|---|---|---|
| Freshness check (inner guard-chain stage) | 21.88µs | 2.46µs (-89%) |
| Guard chain `outCache` | 36µs | 15.7µs |
| `outString` full flow (guard chain + artifact execution) | 50.78µs | 31.75µs (**-37.5%**) |

> The saving, roughly 19-23µs per call, is a **constant** on the guard chain — the
> lighter the template and the faster the artifact executes, the higher its relative
> share; heavy templates (big loops / deep includes) gain proportionally less
> (documentation-alignment re-check: 520 B loop template × 3000 runs on the same
> machine, 78.5 → 55.6µs, -29%).
>
> Both memos are **in-process** state — nothing is written to disk or shared across
> processes: long-running workers (PHP-FPM / Swoole / RoadRunner) benefit steadily;
> under per-request CGI processes the memo is rebuilt with each process, so the gain
> is limited to multiple renders within one request. `forceRefreshCache` is still an
> unconditional recompile and is unaffected by the memos.

**On-demand loop codegen (P3 + bare `for`)**: the had iteration flag, source
materialization, and guard bookkeeping of `foreach` / `for` loops exist **solely
for the else empty-state decision** — a compile-time pre-scan of the paired block
(nesting-depth aware) emits a bare form for loops without `foreach-else` /
`for-else` (PHP's native `foreach` already accepts arrays and Traversables),
cutting both artifact size and runtime bookkeeping. Measured: 200 KB text-page
compile 1.57 → 0.86ms (-45%); rendered output unchanged (locked by
LoopWrapperSlimTest and the 32 golden-message cases).

**Four product syntax forms** (`tpl_product_syntax`): static-text emission as
`quote` (**default since v1.20.0** — pure-PHP artifact, zero mode switches) / `heredoc` (historical form, kept as an option) / `nowdoc` (literal form; `echo <<<'EOB'` with zero static-text escaping) / `native` (PHP-native inline HTML + `<?php ?>` islands)
— all four render byte-identical output. **In steady state (opcache on; production
runs opcache-on >99.9% of the time) the four forms are on par**: the v1.20.3 release-grade
re-test measures 200KB text-page render at 0.06–0.08ms (12-09 v1.20.0: 0.06/0.06/
0.07/0.07). **With opcache off or in the 2s post-deploy window, per-form gaps
remain** (CLI 200KB text-page): opcache-off quote 0.46 / heredoc 0.84 /
nowdoc 0.67 / native 0.39ms (native -54% vs heredoc); prot2 quote 0.46 /
heredoc 0.92 / nowdoc 0.65 / native 0.35ms (-62%); FPM agrees (prot2 native
0.72 is an outlier). The same direction as the v1.19.0 snapshot (0.87/0.66/
0.46/0.40 and 0.91/0.66/0.42/0.38, -54~-58%); the gap only appears without
opcache or in the recompile window after a deploy, and loop/data-dominated
scenes are on par in steady state. Note: the 12-09 v1.20.0
environment matrix (0.14–0.19 with no separation between environments) contradicts
its own headline and is an invalid measurement — do not cite it. The switch value
is part of the cache-key signature, so toggling invalidates old artifacts
automatically. (Data: [bench repository](https://github.com/Zandy/php-template-engine-bench)
[`results/2026-12-11-macos-php8.6-v1.20.3.md`](https://github.com/Zandy/php-template-engine-bench/blob/main/results/2026-12-11-macos-php8.6-v1.20.3.md)
environment matrix and the
[`results/2026-12-06-macos-php8.6.md`](https://github.com/Zandy/php-template-engine-bench/blob/main/results/2026-12-06-macos-php8.6.md) historical
snapshot.)

### 0.1 Concurrent Compile Lock (built in)

Concurrent compiles of the same cache file are serialized through a lock file—when many requests hit an
uncompiled template at high concurrency, only one request performs the compile while the others wait and then reuse the artifact, avoiding
duplicate compilation and write races on the artifact. No configuration needed.

### 1. Template File Size

```php
// ✅ Recommended: split large templates into multiple small templates
// Large template (not recommended)
// template.zpte.htm (5000+ lines)

// Small templates (recommended)
// header.zpte.htm
// content.zpte.htm
// footer.zpte.htm

// Use template includes
<!--{template header.zpte.htm}-->
<!--{template content.zpte.htm}-->
<!--{template footer.zpte.htm}-->
```

**Reasons**:
- Small templates compile faster
- Easier to maintain and reuse
- Can be cached independently

### 2. Reduce Regular Expression Complexity

```php
// ✅ Recommended: use simple template syntax
{$var}                    // simple variable
{$array['key']}           // array access

// ⚠️ Avoid: overly complex expressions
{echo complex_function_call($var1, $var2, $var3)}  // complex expressions increase parsing time
```

### 3. Template Comments

```php
// ✅ Recommended: use template comments (removed at compile time, no performance impact)
<!--{* 这是注释，编译后会被移除 *}-->

// ❌ Not recommended: use HTML comments (adds to the output)
<!-- This is an HTML comment and will be output to the page -->
```

---

## Runtime Optimization

### 1. Variable Passing Optimization

```php
// ✅ Recommended: pass only the variables that are needed
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,      // pass only the variables the template needs
    'data' => $data
]);

// ❌ Not recommended: pass a large number of unneeded variables
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data,
    'unused1' => $large_array,  // not needed by the template, wastes memory
    'unused2' => $large_object
]);
```

### 2. Loop Optimization

```php
// ✅ Recommended: avoid complex computation inside loops
<!--{loop $items as $item}-->
    {$item['name']}  <!-- direct access, good performance -->
<!--{/loop}-->

// ⚠️ Avoid: complex computation inside a loop
<!--{loop $items as $item}-->
    {echo complex_function($item)}  <!-- executed on every iteration, poor performance -->
<!--{/loop}-->

// ✅ Recommended: preprocess data outside the loop
<?php
$processed_items = array_map(function($item) {
    return complex_function($item);
}, $items);
?>
<!--{loop $processed_items as $item}-->
    {$item}
<!--{/loop}-->
```

### 3. Conditional Optimization

```php
// ✅ Recommended: use simple conditions
<!--{if $status == 'active'}-->
    Active
<!--{/if}-->

// ⚠️ Avoid: complex conditions
<!--{if complex_function($var1, $var2) && another_function($var3)}-->
    Content
<!--{/if}-->
```

---

## Memory Optimization

### 1. Large Array Handling

```php
// ✅ Recommended: process large arrays in batches
$large_array = [/* 10000+ items */];

// Process in batches
$chunk_size = 100;
for ($i = 0; $i < count($large_array); $i += $chunk_size) {
    $chunk = array_slice($large_array, $i, $chunk_size);
    $html = Zpte::outString('list.zpte.htm', $tplDir, $cacheDir, false, [
        'items' => $chunk
    ]);
    echo $html;
}

// ❌ Not recommended: process a large array all at once
$html = Zpte::outString('list.zpte.htm', $tplDir, $cacheDir, false, [
    'items' => $large_array  // may cause memory exhaustion
]);
```

### 2. Output Buffering Optimization

```php
// ✅ Recommended: use output buffering to control memory
ob_start();
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir);
$html = ob_get_clean();

// For large templates, you can set the output buffer size
ini_set('output_buffering', '4096');
```

---

## Performance Testing

### Benchmark Example

```php
// Test compile performance
$start = microtime(true);
Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir, true);
$compile_time = (microtime(true) - $start) * 1000;  // milliseconds

// Test runtime performance
$iterations = 100;
$start = microtime(true);
for ($i = 0; $i < $iterations; $i++) {
    Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
}
$runtime_time = ((microtime(true) - $start) / $iterations) * 1000;  // milliseconds per run

echo "Compile time: {$compile_time}ms\n";
echo "Runtime: {$runtime_time}ms per run\n";
```

### Performance Metric Reference

- **Compile time**: < 50ms (medium template, < 1000 lines)
- **Runtime**: < 2ms per run (with cache)
- **Cache-hit render (in-process micro-benchmark)**: about 32µs per run (1 KB template, v1.19.0 dev-machine measurement — guard chain plus artifact include, see "Render Hot-Path Optimization")
- **Memory usage**: < 10MB (medium template)

---

## Summary

1. **Make full use of the cache**: avoid recompilation, 90%+ performance gain
2. **Split large templates**: split large templates into several small templates to improve compile speed
3. **Optimize variable passing**: pass only the variables that are needed to reduce memory usage
4. **Loop optimization**: avoid complex computation inside loops
5. **Clean the cache periodically**: keep the cache directory tidy and improve I/O performance
6. **Render hot path**: the cache-hit guard chain now uses in-process memos (v1.19.0) — long-running workers (PHP-FPM / Swoole) benefit steadily with no configuration

For more details, please refer to:
- [Usage Guide](usage.md)
- [API Reference](api.md)
- [Benchmark repository (php-template-engine-bench)](https://github.com/Zandy/php-template-engine-bench) — cross-engine scenarios, environment matrix and release-grade results
