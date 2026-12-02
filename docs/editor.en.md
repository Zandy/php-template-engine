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
  └─ (per-platform highlight fallbacks: TextMate / tree-sitter / vim syntax)
```

## Semantic backend: zpte-language-server

A PHP stdIO JSON-RPC 2.0 server (zero Composer dependencies, PHP 5.6+).

| LSP capability | Notes |
|---|---|
| Diagnostics (push) | Engine `validateDetailed()` — structured code/line/suggestion |
| Completion | directives (incl. closing) / filters / is-tests, trigger chars `{ \| space / -` |
| Hover | Markdown docs for directives/filters/is-tests (bilingual) |
| Definition | include/extends/template → tplDir-relative resolution (auto .htm) |
| Document symbols | block-directive hierarchy |
| Folding | block ranges + literal regions |
| semanticTokens | **delimiter-aware semantic highlighting** (shared implementation of the engine v1.14.0 configurable-delimiters feature) |

Delimiters flow through `initializationOptions.zpte.delimiters` (aligned with
the engine's constant-guard semantics).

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

IntelliJ IDEA / PhpStorm etc. 2023.2+ built-in LSP API — the plugin registers
zpte-lsp with a TextMate bundle for out-of-the-box highlighting; a settings
page configures php/server paths and delimiters.

### Zed (zpte-zed)

tree-sitter syntax-tree highlighting fallback (Zed platform requirement: no
grammar, no highlighting) + `[language_servers.zpte-lsp]` consuming the backend.

## Repositories

| Repository | Role |
|---|---|
| [zpte-language-server](https://github.com/Zandy/zpte-language-server) | Semantic backend (LSP server) |
| [zpte-vscode](https://github.com/Zandy/zpte-vscode) | VSCode extension (LSP client + preview) |
| [zpte-jetbrains](https://github.com/Zandy/zpte-jetbrains) | JetBrains plugin (LSP bridge + TextMate) |
| [zpte-zed](https://github.com/Zandy/zpte-zed) | Zed extension (tree-sitter + LSP config) |
| [zpte-vim](https://github.com/Zandy/zpte-vim) | Vim 8 legacy highlight fallback (Neovim uses LSP) |
