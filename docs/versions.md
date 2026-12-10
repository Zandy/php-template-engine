# 版本矩阵（生态组件）

> 最后核对：2026-12-06（v1.19.0 未发布批：{| 函数输出} / for-else 空态分支 / constant 过滤器 / ICU 复数块 / 组件与槽 / 转义审计 / 集合管道过滤器 / 渲染热路径优化）。发布前以此表为准更新/核对。

| 组件 | 当前版本 | 说明 |
|---|---|---|
| PHP 模板引擎 | **v1.17.1**（tag/Packagist）→ **v1.18.0**（tag）→ **v1.19.0**（tag 已发布 2026-12-06）→ **v1.20.0**（tag 已发布 2026-12-09）→ **v1.20.1**（tag 已发布 2026-12-09）→ **v1.20.2**（tag 已发布 2026-12-10） | v1.18.0：错误体系现代化（ZPTE 正名/中英目录/异常模式）+ Zpte 门面 + 开发工作流；v1.19.0：{\| 函数输出} 语法 + `{time}`/`{now}`/`{date}`/`{CONST}` 弃用通知、for-else 语义修正（循环空态分支）、constant 过滤器（内置 22 → 29）、ICU MessageFormat 复数块/选择块 + plural 过滤器、集合管道过滤器（map/filter/reduce/sort/column）、组件与槽（component/slot/embed）、转义审计（validate `--audit`）、产物语法四形态（`tpl_product_syntax`：heredoc/nowdoc/quote/native——native 渲染较 heredoc -57%）、渲染热路径优化（守护链进程内 memo：outString 全流 -37.5%）、循环产物按需生成（P3：无 else 的 foreach/for 走裸形态，编译 -45%）、ZPTE 正名批第二层（`$_zpte_loop` 规范名 + `$_zte_loop` 兼容别名）；v1.20.1：Zpte 双门面补齐（21 个静态方法显式转发，`Zpte::` 与 `Zandy_Template::` 均可正常工作）+ 兼容层到期移除（`$_zte_loop` 旧名 / `ZTE_EXTENSION_PROTOCOL_VERSION` 常量 / `legacy_code` 字段）；v1.20.2：clearCache 编译产物缓存清理 API（双门面，可按模板名单清）+ 示例 Deprecated 修复 + ci fuzz job 检出修复 |
| 语义后端（LSP） | **0.5.0** | references（block/宏/include 引用查找）；completion `name=` 值补全；semanticTokens `declaration` 修饰符 + `range`；pull 诊断 opt-in；诊断码正名 ZPTE1xx（legacy_code 过渡）；格式化 CLI；随 VSCode 扩展打包。语言数据（指令/过滤器表）尚未收录 v1.19.0 新语法（见 editor.md） |
| VSCode 扩展 | **0.6.0** | 内置 server 0.5.0 |
| JetBrains 插件 | **0.1.0** | sinceBuild 241；依赖外部 server |
| Zed 扩展 | **0.2.1** | tree-sitter 兜底 + HTML 注入（injections.scm）+ 可选 LSP 语义着色 |
| Vim 语法 | **v0.2.0**（tag） | Vim 8 传统生态高亮兜底（as/with 关键字、字符串保护区、代码栅栏区 + 回归脚本）；Neovim 走 LSP |
| OpenIDEA 插件 | **0.1.0** | zpte-openidea；数据型语言插件（HTML 基础 + LSP） |
| PSR-16 缓存适配 | Packagist 最新（tag v1.0.0） | `FragmentStorePsr16` + 渲染装饰器 |
| 框架桥（PHP 框架接入） | 见 GitHub 组织仓库 | 版本独立于引擎，要求 `^1.17` |
| 官网 | 1.0.0（内容随引擎 docs 同步，最近同步：v1.19.0 批次） | docs / llms / playground / 全文检索由引擎文档同步 |

## 更新纪律

- 发版时先更新本表，再打 tag；
- 引擎 / 编辑器 / LSP 版本独立演进，但契约变更（`initializationOptions`、
  semanticTokens legend）必须同步本表与 [编辑器支持](editor.md)；
- 表中未列具体第三方框架名，仓库入口见 GitHub 组织首页；
- 核对命令：`php scripts/check-versions.php`（报告模式）/ `--strict`（发版门禁）——表中版本须与各同级仓库的本机 tag 一致。
