# Version Matrix (Ecosystem Components)

> Last verified: 2026-12-05. Update/check this table before every release.

| Component | Current version | Notes |
|---|---|---|
| PHP template engine | **v1.17.0** (tag) → **v1.17.1** (pending tag) | v1.17.1 internal hygiene complete; Packagist latest is v1.17.0 |
| Semantic backend (LSP) | **0.4.0** | semanticTokens includes `keyword`; adds documentLink/documentHighlight/codeAction/formatting/rename/workspaceSymbol/signatureHelp/inlayHint; bundled with the VSCode extension |
| VSCode extension | **0.5.3** | bundles server 0.4.0 |
| JetBrains plugin | **0.1.0** | sinceBuild 241; uses an external server |
| Zed extension | **0.2.0** | tree-sitter fallback + optional LSP semantic coloring |
| Vim syntax | source tracks v1.17.x | no independent version (tag v0.1.0 is historical) |
| OpenIDEA plugin | **0.1.0** | zpte-openidea; data-only language plugin (HTML base + LSP) |
| PSR-16 cache adapter | latest on Packagist | `FragmentStorePsr16` + render decorator |
| Framework bridges (PHP framework integration) | see GitHub organization | versioned independently; require `^1.17` |
| Website | 1.0.0 (content v1.17.0) | docs / llms / playground synced from the engine repository |

## Update Discipline

- Update this table before tagging a release.
- Engine / editors / LSP evolve independently, but contract changes
  (`initializationOptions`, semanticTokens legend) must update this table and
  [Editor Support](editor.en.md).
- Third-party framework names are intentionally omitted; see the GitHub
  organization for the bridge repositories.
