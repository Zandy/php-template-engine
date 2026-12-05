# Version Matrix (Ecosystem Components)

> Last verified: 2026-12-05. Update/check this table before every release.

| Component | Current version | Notes |
|---|---|---|
| PHP template engine | **v1.17.1** (tagged) → **v1.18.0** (pending tag) | v1.18.0 theme: error-system modernization (ZPTE rename / zh-en catalog / exception mode) + Zpte facade + dev workflow (dev-server / debug-bar / map / coverage); Packagist latest is v1.17.1 |
| Semantic backend (LSP) | **0.5.0** | references (block/macro/include lookup); completion `name=` value completion; semanticTokens `declaration` modifier + `range`; pull diagnostics opt-in; codes renamed ZPTE1xx (legacy_code transition); formatting CLI; bundled with the VSCode extension |
| VSCode extension | **0.6.0** | bundles server 0.5.0 |
| JetBrains plugin | **0.1.0** | sinceBuild 241; uses an external server |
| Zed extension | **0.2.1** | tree-sitter fallback + HTML injection (injections.scm) + optional LSP semantic coloring |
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
