# Version Matrix (Ecosystem Components)

> Last verified: 2026-12-12 (released v1.20.4: four-form performance claims corrected per bench data; v1.20.5 finalization batch: Zpte facade `setValidationEnabled` forwarding). Update/check this table before every release.

| Component | Current version | Notes |
|---|---|---|
| PHP template engine | **v1.17.1** (tag/Packagist) → **v1.18.0** (tag) → **v1.19.0** (tagged 2026-12-06) → **v1.20.0** (tagged 2026-12-09) → **v1.20.1** (tagged 2026-12-09) → **v1.20.2** (tagged 2026-12-10) → **v1.20.3** (tagged 2026-12-11) → **v1.20.4** (tagged 2026-12-12) → **v1.20.5** (pending tag) | v1.18.0: error-system modernization (ZPTE rename / zh-en catalog / exception mode) + Zpte facade + dev workflow (dev-server / debug-bar / map / coverage); v1.19.0: `{\| function output}` syntax + deprecation notices for `{time}`/`{now}`/`{date}`/`{CONST}`, for-else semantics fix (loop empty-state branch), constant filter (22 → 29 built-ins), ICU MessageFormat plural/select blocks + plural filter, collection pipeline filters (map/filter/reduce/sort/column), components and slots (component/slot/embed), escape audit (validate `--audit`), four product-syntax forms (`tpl_product_syntax`: heredoc/nowdoc/quote/native — on par in steady state; window gaps remain (CLI rows: native -54% opcache-off / -62% prot2 vs heredoc; FPM agrees), consistent with the v1.19.0 snapshot as re-measured on v1.20.3), render hot-path optimization (in-process guard-chain memos: outString full flow -37.5%), on-demand loop codegen (P3: else-less foreach/for emit bare form, compile -45%), ZPTE rename batch layer 2 (`$_zpte_loop` canonical + `$_zte_loop` compat alias); v1.20.1: full Zpte dual facade (21 static methods forwarded) + due compat removals (`$_zte_loop` old name / `ZTE_EXTENSION_PROTOCOL_VERSION` / `legacy_code`); v1.20.2: clearCache compiled-artifact purge API (dual facade, optional template list) + example Deprecated fix + ci fuzz job checkout fix; v1.20.3: loop-else continue/break compile-time diagnostic (precise form, directive-level judgement, numbered forms kept literal) + wider fuzz campaign (v1.19/v1.20 tokens, heavy depth cap 15) + examples instantiation (33 examples + README, incl. plugin-example rewrite); v1.20.4: four-form performance claims corrected per the bench repo 12-11 release-grade measurements (steady-state par / window gaps -54~-62%) + removed-API wording cleanup; v1.20.5: Zpte facade adds `setValidationEnabled` forwarding (32 forwards) — facade-migration capabilities required by framework bridges / cache adapters now complete |
| Semantic backend (LSP) | **0.6.1** | references (block/macro/include lookup); completion `name=` values + `{|` function output + ICU two-level completion + ICU `offset:N`; semanticTokens ICU subdivision and `declaration` modifier; pull diagnostics opt-in; codes renamed ZPTE1xx; formatting CLI; bundled with the VSCode extension. Language data 0.6.1 covers the v1.19 syntax surface (since 0.4.0) (component/slot/embed, map/filter/reduce/sort/column/plural/constant); loop metadata variable names aligned to `$_zpte_loop` (v0.6.1, see editor.en.md) |
| VSCode extension | **0.6.1** | bundles server 0.6.1 (ICU offset completion and regex; snippets/language data variable names aligned to `$_zpte_loop`) |
| JetBrains plugin | **0.2.0** | sinceBuild 241; uses an external server; tmLanguage directive enum caught up with v1.19 (component/slot/embed etc.) |
| Zed extension | **v0.3.0** | tree-sitter fallback + HTML injection (injections.scm) + optional LSP semantic coloring; grammar source unified to main (v1.19 syntax) + 28 snippets |
| Vim syntax | **v0.2.1** (tag) | Vim 8 legacy highlight fallback (as/with keywords, string protection, code-fence region + regression script; ICU keywords include offset); Neovim uses LSP |
| OpenIDEA plugin | **0.1.0** | zpte-openidea; data-only language plugin (HTML base + LSP) |
| PSR-16 cache adapter | latest on Packagist (tag v1.0.0) | `FragmentStorePsr16` + render decorator |
| Framework bridges (PHP framework integration) | see GitHub organization | versioned independently; require `^1.20.5` |
| Website | 1.0.0 (content synced from the engine docs, last sync: 2026-12-12 (v1.20.5 finalization batch)) | docs / llms / playground synced from the engine repository |

## Update Discipline

- Update this table before tagging a release.
- Engine / editors / LSP evolve independently, but contract changes
  (`initializationOptions`, semanticTokens legend) must update this table and
  [Editor Support](editor.en.md).
- Third-party framework names are intentionally omitted; see the GitHub
  organization for the bridge repositories.
- Check with `php scripts/check-versions.php` (report mode) / `--strict` (release gate): the table must match the local tags of each sibling repository.
