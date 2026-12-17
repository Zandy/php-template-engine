# Editor Support

Zandy PHP Template Engine's IDE support follows the **LSP (Language Server Protocol) hub
architecture** — the industry-standard shape: semantic capabilities
(diagnostics/completion/hover/definition/symbols/folding/semantic tokens)
are served by a single backend, **zpte-language-server**, consumed natively
by VSCode / JetBrains / Neovim / Zed — one implementation, every editor, zero drift.

```
zpte-language-server = the single semantic backend
  ├─ VSCode    zpte-vscode extension (vscode-languageclient)
  ├─ JetBrains zpte-jetbrains plugin (IntelliJ 2023.2+ built-in LSP API)
  ├─ Neovim    nvim-lspconfig, three lines
  ├─ Zed       zpte-zed extension (tree-sitter fallback + LSP config)
  ├─ OpenIDEA  zpte-openidea language plugin (HTML base + LSP)
  └─ (per-platform highlight fallbacks: TextMate / tree-sitter / vim syntax)
```

## Semantic backend: zpte-language-server

A PHP stdIO JSON-RPC 2.0 server (zero Composer dependencies, PHP 5.6+).

| LSP capability | Notes |
|---|---|
| Diagnostics (push) | Engine `validateDetailed()` — structured code/line/suggestion |
| Completion | directives (incl. closing) / filters / is-tests, trigger chars `{ \| space / -`; `{\|` function output and ICU two-level completion (0.6.0); ICU `offset:N` clause completion and regex adaptation (0.6.1) |
| Hover | Markdown docs for directives/filters/is-tests (bilingual) |
| Definition | include/extends/template → tplDir-relative resolution (auto .htm); `component name="x.zpte.htm"` attribute value jumps to component template (0.6.0) |
| Document symbols | block-directive hierarchy |
| Folding | block ranges + literal regions |
| semanticTokens | **delimiter-aware semantic highlighting** (shared implementation of the engine v1.14.0 configurable-delimiters feature); declaration modifier (block/macro definition directive names, 0.5.0); ICU block refinement (expression output / operation & selector keyword / branch body output with string strings) and `{\|` function-name filter (0.6.0); ICU `offset` token coloring (0.6.1) |
| completion | directives/filters/is-tests + `name="` value-context completion (block inheritance-chain ancestors, macro/call tplDir macros, 0.5.0) |
| documentLink | include/include_once/template/extends paths clickable (tplDir + auto .htm + boundary guards) |
| documentLink.resolve | large tplDir (>300 files) lazy resolution: initial response carries rawPath only, targets filled via documentLink/resolve (0.5.0) |
| diagnostic (pull) | LSP 3.17 pull diagnostics — opt-in (`initializationOptions.zpte.pullDiagnostics`, default off, avoids push duplication) (0.5.0) |
| references | block name (inheritance chain) / macro name (global) / include path reference lookup (tplDir-wide, literal regions skipped) |
| documentHighlight | same-family block highlighting (open / close / branch markers) |
| codeAction (quickfix) | unclosed block → append close; stray close → delete (whole-line when alone); literal regions skipped |
| formatting | conservative block indentation: directive lines re-indented by depth; non-directive lines / literal / php / protected regions untouched |
| rename + prepareRename | block name across the inheritance chain (ancestors + siblings); macro name / call across tplDir |
| workspace/symbol | tplDir templates / blocks / macros outline (case-insensitive query, cap 500) |
| signatureHelp | filter signature (`\|name:default`) with prefix matching + directive signature (syntax) |
| inlayHint | resolved-target hint for include paths with auto-appended .htm |

Delimiters flow through `initializationOptions.zpte.delimiters` (aligned with
the engine's constant-guard semantics).

### Support status of the new v1.19.0 syntax

The syntax surface added by engine v1.19.0 — `{|function output}`, `component` / `slot` / `embed`,
ICU plural / select blocks, the new filters (map / filter / reduce / sort / column / plural / constant)
and the `debug-bar` directive — **is now part of the zpte-language-server language data**
(`data/zpte.json` 0.7.0 — included since 0.6.1, with the data version sharing the server version number since 0.6.1; 0.4.0 first covered the v1.19 syntax surface: 55 directives / 39 filters / 11 is-tests, verified consistent with the engine
by `check-data.mjs`):

| Capability | Status |
|---|---|
| Diagnostics (push / pull) | ✅ Follows the engine — `EngineBridge` calls the engine's `validateDetailed()` directly; point `initializationOptions.zpte.enginePath` at a v1.19.0 engine and structural diagnostics cover the new syntax (including the ZPTE100 / ZPTE110 families) |
| Completion / hover / signature help | ✅ Since language data 0.4.0 — the new directives and filters have completion entries and bilingual hover texts; **v1.19.0 syntax completion (LSP 0.4.1)**: `{\|` triggers function-name completion (high-frequency subset), `{\$expr, ` triggers plural/select operation completion, and after the operation segment the branch-selector completion (=0/one/…/other); ICU blocks and `{\|…}` output coloring are covered by TextMate/semanticTokens |
| semanticTokens / folding / outline / references | ✅ LSP 0.6.0 — new block directive pairing/coloring landed (semanticTokens ICU/{\|} refinement, component template jump); per-platform syntax layers remain as highlight fallback |

> The currently released LSP server and language data are both at 0.7.0 (0.6.1 added ICU `offset:N`
> completion and loop-metadata variable-name alignment). LSP 0.7.0 (released 2026-12-16) aligns the server and
> language data with engine v1.21/v1.22 (props, component/embed parity, component cache/defer,
> closing blocks/completion/navigation, `aliasOf` conflict validation, and `Zpte::validateDetailed()`
> diagnostics with legacy fallback); VSCode 0.7.1 bundles this server.

## Highlighting Responsibility Contract

| Layer | Responsibility | Implementation |
|---|---|---|
| Syntax layer | Out-of-the-box coloring (no LSP) | TextMate (VSCode / JetBrains), tree-sitter (Zed), Vim syntax, OpenIDEA HTML base mode |
| Semantic layer | Cross-editor consistency (authoritative) | zpte-language-server `semanticTokens`: directive / directiveClose / output / filter / string / comment-literal / keyword (modifier `declaration`: block/macro definition names, 0.5.0; `range` line-subset requests) |

- `as` / `with`: colored directly by the TextMate and Vim syntax layers; Zed's
  tree-sitter does not color them separately by default — enable
  `"semantic_tokens": "combined"` to overlay the LSP `keyword` token.
- New keywords: add them to the syntax layer first (offline out-of-the-box),
  then to semanticTokens (cross-editor consistency). Syntax layers may differ in
  details as long as they do not conflict with the semantic layer.

## Template File Suffix Convention

- **New examples and templates: `.zpte.htm` recommended** — previews directly in the browser as HTML while giving editors a dedicated file type, without polluting ordinary `.htm` files.
- **`.zpte` for IDE-only projects** — pure template projects that do not preview in a browser work zero-config across all editors.
- **Legacy `.htm` remains fully compatible** — the engine and framework bridges keep supporting existing `.htm` templates; editor plugins do not take over ordinary `.htm` automatically (map it manually via `files.associations` if needed).
- **Current support** — in current released versions, every editor and integration (the engine, PhpStorm (JetBrains plugin), OpenIDEA, Vim, VSCode, and the view-framework bridge; see the [GitHub organization](https://github.com/Zandy)) supports both `.zpte.htm` and `.zpte`.
- **Engine suffix resolution** — since v1.22.1, `outCache` / `outString` / `includeTemplate` and `template` / `extends` / `component` natively recognize `.zpte` and `.zpte.htm` (case-insensitive; `.zpte` no longer gets `.htm` appended), and the `validate` / `precompile` / `watch` CLIs scan `.zpte` as well; extensionless template names still auto-append `.htm`. Earlier engine versions render `.zpte.htm` directly (it ends in `.htm`), but do not natively resolve pure `.zpte` templates.

## Editor integration

### VSCode (zpte-vscode)

All semantics via LSP; the extension additionally ships render preview (spawns
the real PHP engine into a Webview), snippets and TextMate highlighting.
Configuration: `zpte.phpPath` / `zpte.enginePath` / `zpte.tplDir` /
`zpte.delimiters.*` / `zpte.serverPath` (the server is bundled, external override allowed).

### Neovim (nvim-lspconfig)

```lua
vim.lsp.start({
  name = "zpte",
  cmd = { "/path/to/zpte-language-server/bin/zpte-lsp" },
  filetypes = { "zpte", "html" },
})
```

### JetBrains (zpte-jetbrains)

IntelliJ IDEA / PhpStorm 2024.1+ (plugin sinceBuild 241; the LSP API is available
since 2023.2) — the plugin registers zpte-lsp with a TextMate bundle for
out-of-the-box highlighting; a settings page configures php/server paths and delimiters.
Directive highlighting inside `.zpte.htm` requires plugin **0.2.3+** (earlier versions let
the built-in HTML file type claim the trailing `.htm`, rendering `<!--{...}-->` as plain comments).

### OpenIDEA (zpte-openidea language plugin)

A data-only language plugin (no WASM): `.zpte` / `.zpte.htm` detection, HTML base
highlighting and a starter template; zpte-lsp is wired through the language
definition's `[[language-servers]]` (diagnostics/completion/hover/definition/
symbols/folding/semantic tokens). Grant the `process:zpte-lsp` capability on
install and put `bin/zpte-lsp` on PATH (or adjust the language-server settings).

### Zed (zpte-zed)

tree-sitter syntax-tree highlighting fallback (Zed platform requirement: no
grammar, no highlighting) + semantic backend wired in `settings.json` via
`"languages"` (`ZPTE.language_servers`) and `"lsp"` (`zpte-lsp.binary.path` for the binary path).

## Repositories

| Repository | Role |
|---|---|
| [zpte-language-server](https://github.com/Zandy/zpte-language-server) | Semantic backend (LSP server) |
| [zpte-vscode](https://github.com/Zandy/zpte-vscode) | VSCode extension (LSP client + preview) |
| [zpte-jetbrains](https://github.com/Zandy/zpte-jetbrains) | JetBrains plugin (LSP bridge + TextMate) |
| [zpte-zed](https://github.com/Zandy/zpte-zed) | Zed extension (tree-sitter + LSP config) |
| [zpte-vim](https://github.com/Zandy/zpte-vim) | Vim 8 legacy highlight fallback (Neovim uses LSP) |
| [zpte-openidea](https://github.com/Zandy/zpte-openidea) | OpenIDEA language plugin (HTML base + LSP) |
