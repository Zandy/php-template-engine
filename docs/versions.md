# 版本矩阵（生态组件）

> 最后核对：2026-12-05。发布前以此表为准更新/核对。

| 组件 | 当前版本 | 说明 |
|---|---|---|
| PHP 模板引擎 | **v1.17.0**（tag）→ **v1.17.1**（待 tag） | v1.17.1 内部卫生已完成；Packagist 最新 v1.17.0 |
| 语义后端（LSP） | **0.4.0** | semanticTokens 含 `keyword`；新增 documentLink/documentHighlight/codeAction/formatting/rename/workspaceSymbol/signatureHelp/inlayHint；随 VSCode 扩展打包 |
| VSCode 扩展 | **0.5.3** | 内置 server 0.4.0 |
| JetBrains 插件 | **0.1.0** | sinceBuild 241；依赖外部 server |
| Zed 扩展 | **0.2.0** | tree-sitter 兜底 + 可选 LSP 语义着色 |
| Vim 语法 | 源码随 v1.17.x | 无独立版本号（tag v0.1.0 为历史点） |
| OpenIDEA 插件 | **0.1.0** | zpte-openidea；数据型语言插件（HTML 基础 + LSP） |
| PSR-16 缓存适配 | Packagist 最新 | `FragmentStorePsr16` + 渲染装饰器 |
| 框架桥（PHP 框架接入） | 见 GitHub 组织仓库 | 版本独立于引擎，要求 `^1.17` |
| 官网 | 1.0.0（内容 v1.17.0） | docs / llms / playground 由引擎文档同步 |

## 更新纪律

- 发版时先更新本表，再打 tag；
- 引擎 / 编辑器 / LSP 版本独立演进，但契约变更（`initializationOptions`、
  semanticTokens legend）必须同步本表与 [编辑器支持](editor.md)；
- 表中未列具体第三方框架名，仓库入口见 GitHub 组织首页。
