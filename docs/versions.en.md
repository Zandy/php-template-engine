# Version Matrix (Ecosystem Components)

> Last verified: 2026-12-06 (unreleased v1.19.0 batch: {| function output} / for-else empty-state branch / constant filter / ICU plural blocks / components and slots / escape audit / collection pipeline filters / render hot-path optimization). Update/check this table before every release.

| Component | Current version | Notes |
|---|---|---|
| PHP template engine | **v1.17.1** (tag/Packagist) → **v1.18.0** (tag) → **v1.19.0** (this batch, pending tag) | v1.18.0: error-system modernization (ZPTE rename / zh-en catalog / exception mode) + Zpte facade + dev workflow (dev-server / debug-bar / map / coverage); v1.19.0: `{\| function output}` syntax + deprecation notices for `{time}`/`{now}`/`{date}`/`{CONST}`, for-else semantics fix (loop empty-state branch), constant filter (22 → 29 built-ins), ICU MessageFormat plural/select blocks + plural filter, collection pipeline filters (map/filter/reduce/sort/column), components and slots (component/slot/embed), escape audit (validate `--audit`), four product-syntax forms (`tpl_product_syntax`: heredoc/nowdoc/quote/native — native renders -57% vs heredoc), render hot-path optimization (in-process guard-chain memos: outString full flow -37.5%), on-demand loop codegen (P3: else-less foreach/for emit bare form, compile -45%), ZPTE rename batch layer 2 (`$_zpte_loop` canonical + `$_zte_loop` compat alias) |
| Semantic backend (LSP) | **0.5.0** | references (block/macro/include lookup); completion `name=` value completion; semanticTokens `declaration` modifier + `range`; pull diagnostics opt-in; codes renamed ZPTE1xx (legacy_code transition); formatting CLI; bundled with the VSCode extension. Its language data (directive/filter tables) does not yet include the new v1.19.0 syntax (see editor.en.md) |
| VSCode extension | **0.6.0** | bundles server 0.5.0 |
| JetBrains plugin | **0.1.0** | sinceBuild 241; uses an external server |
| Zed extension | **0.2.1** | tree-sitter fallback + HTML injection (injections.scm) + optional LSP semantic coloring |
| Vim syntax | **v0.2.0** (tag) | Vim 8 legacy highlight fallback (as/with keywords, string protection, code-fence region + regression script); Neovim uses LSP |
| OpenIDEA plugin | **0.1.0** | zpte-openidea; data-only language plugin (HTML base + LSP) |
| PSR-16 cache adapter | latest on Packagist (tag v1.0.0) | `FragmentStorePsr16` + render decorator |
| Framework bridges (PHP framework integration) | see GitHub organization | versioned independently; require `^1.17` |
| Website | 1.0.0 (content synced from the engine docs, last sync: v1.19.0 batch) | docs / llms / playground synced from the engine repository |

## Update Discipline

- Update this table before tagging a release.
- Engine / editors / LSP evolve independently, but contract changes
  (`initializationOptions`, semanticTokens legend) must update this table and
  [Editor Support](editor.en.md).
- Third-party framework names are intentionally omitted; see the GitHub
  organization for the bridge repositories.
- Check with `php scripts/check-versions.php` (report mode) / `--strict` (release gate): the table must match the local tags of each sibling repository.
