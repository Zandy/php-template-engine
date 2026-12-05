# 版本矩阵（生态组件）

> 最后核对：2026-12-05（v1.19.0 定版：ICU 复数块/组件与槽/转义审计/集合管道过滤器批次）。发布前以此表为准更新/核对。

| 组件 | 当前版本 | 说明 |
|---|---|---|
| PHP 模板引擎 | **v1.17.1**（tag/Packagist）→ **v1.18.0** → **v1.19.0**（本批，待 tag） | v1.18.0：错误体系现代化（ZPTE 正名/中英目录/异常模式）+ Zpte 门面 + 开发工作流；v1.19.0：ICU 复数块/组件与槽/转义审计/集合管道过滤器 |
| 语义后端（LSP） | **0.5.0** | references（block/宏/include 引用查找）；completion `name=` 值补全；semanticTokens `declaration` 修饰符 + `range`；pull 诊断 opt-in；诊断码正名 ZPTE1xx（legacy_code 过渡）；格式化 CLI；随 VSCode 扩展打包 |
| VSCode 扩展 | **0.6.0** | 内置 server 0.5.0 |
| JetBrains 插件 | **0.1.0** | sinceBuild 241；依赖外部 server |
| Zed 扩展 | **0.2.1** | tree-sitter 兜底 + HTML 注入（injections.scm）+ 可选 LSP 语义着色 |
| Vim 语法 | 源码随 v1.17.x | 无独立版本号（tag v0.1.0 为历史点） |
| OpenIDEA 插件 | **0.1.0** | zpte-openidea；数据型语言插件（HTML 基础 + LSP） |
| PSR-16 缓存适配 | Packagist 最新 | `FragmentStorePsr16` + 渲染装饰器 |
| 框架桥（PHP 框架接入） | 见 GitHub 组织仓库 | 版本独立于引擎，要求 `^1.17` |
| 官网 | 1.0.0（内容随引擎 docs 同步，当前 v1.18.0） | docs / llms / playground / 全文检索由引擎文档同步 |

## 更新纪律

- 发版时先更新本表，再打 tag；
- 引擎 / 编辑器 / LSP 版本独立演进，但契约变更（`initializationOptions`、
  semanticTokens legend）必须同步本表与 [编辑器支持](editor.md)；
- 表中未列具体第三方框架名，仓库入口见 GitHub 组织首页。
