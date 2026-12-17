# 编辑器支持

Zandy PHP Template Engine 的 IDE 支持采用 **LSP（Language Server Protocol）中心架构**——业界标准形态：
语义能力（诊断/补全/悬停/定义跳转/大纲/折叠/语义着色）由独立后端
**zpte-language-server** 统一供给，VSCode / JetBrains / Neovim / Zed 全部原生
支持 LSP——一处实现，全 IDE 共享，零漂移。

```
zpte-language-server = 唯一语义后端
  ├─ VSCode    zpte-vscode 扩展（vscode-languageclient 消费）
  ├─ JetBrains zpte-jetbrains 插件（IntelliJ 2023.2+ 内置 LSP API 消费）
  ├─ Neovim    nvim-lspconfig 三行接入
  ├─ Zed       zpte-zed 扩展（tree-sitter 高亮兜底 + LSP 配置）
  ├─ OpenIDEA  zpte-openidea 语言插件（HTML 基础高亮 + LSP）
  └─ （各平台高亮兜底：TextMate / tree-sitter / vim syntax——平台技术要求）
```

## 语义后端：zpte-language-server

PHP 实现的 stdIO JSON-RPC 2.0 server（零 Composer 依赖，PHP 5.6+ 兼容）。

| LSP 能力 | 说明 |
|---|---|
| 诊断（push） | 引擎 `validateDetailed()` 直传——错误码/行号/建议结构化输出 |
| 补全 | 指令（含闭合）/过滤器/is 测试三上下文，触发字符 `{ \| 空格 / -`；**v1.19 新语法（0.6.0）**：`{\|` 触发函数名补全（高频子集，链段衔接过滤器补全）、ICU 两级补全（`{$expr, ` → plural/select 操作关键字；操作段后 → 分支类别 =0/one/…/other，other 兜底置顶）；ICU `offset:N` 子句补全与正则适配（0.6.1） |
| 悬停 | 指令/过滤器/is 类型 Markdown 文档（中英） |
| 定义跳转 | include/extends/template → tplDir 相对路径解析（自动补 .htm）；`component name="x.zpte.htm"` 属性值跳转到组件模板（0.6.0） |
| 文档大纲 | 块指令层级符号 |
| 代码折叠 | 块区间 + literal 保护区 |
| semanticTokens | **定界符感知语义着色**（引擎 v1.14.0 定界符任意可配置特性的全 IDE 共享实现）；declaration 修饰符（块/宏定义指令名，0.5.0）；ICU 块细分（表达式 output / 操作与分支类别 keyword / 分支体 output 且字符串 string）与 `{\|` 函数名 filter（0.6.0）；ICU `offset` 词元着色（0.6.1） |
| completion | 指令/过滤器/is 测试补全 + `name="` 值上下文补全（block 继承链祖先块名、macro/call tplDir 宏名，0.5.0） |
| documentLink | include/include_once/template/extends 路径可点击（tplDir + 自动补 .htm + 越界防护） |
| documentLink.resolve | 大 tplDir（>300 文件）惰性解析：初始响应只带 rawPath，目标经 documentLink/resolve 补齐（0.5.0） |
| diagnostic（pull） | LSP 3.17 拉取诊断——opt-in（`initializationOptions.zpte.pullDiagnostics`，默认关，防与 push 重复展示）（0.5.0） |
| references | block 名（继承链内）/ 宏名（全局）/ include 路径引用查找（tplDir 全量，literal 保护区跳过） |
| documentHighlight | 块指令同族高亮（开/闭/分支标记名字跨度） |
| codeAction（quickfix） | 未闭合块 → 末尾补闭合；多余闭合标签 → 删除（独占一行连行删）；literal 保护区跳过 |
| formatting | 保守块结构缩进：指令行按块深度重排，非指令行 / literal / php / 保护区不动 |
| rename + prepareRename | block 名沿继承链（祖先 + 同链后代）改名；宏名 / call 全 tplDir 改名 |
| workspace/symbol | tplDir 模板 / block / 宏大纲（query 过滤，上限 500） |
| signatureHelp | 过滤器签名（`\|name:默认参数`，输入未完成按前缀命中）+ 指令签名（syntax） |
| inlayHint | include 路径自动补 .htm 的解析结果行内提示 |

定界符等配置经 `initializationOptions.zpte.delimiters` 贯通（对齐引擎常量守卫语义）。

### v1.19–v1.22 语法面的支持状态

**当前已发布 LSP 0.7.0** 的语言数据自 0.6.1 起收录引擎 v1.19.0 语法面——`{|函数输出}`、
`component` / `slot` / `embed`、ICU 复数块 / 选择块、新过滤器
（map / filter / reduce / sort / column / plural / constant）与 `debug-bar` 指令
（`data/zpte.json` 0.7.0；数据版本自 0.6.1 起与服务器版本同号，0.4.0 首次收录
v1.19 语法面；指令 55 / 过滤器 39 / is 测试 11，与引擎 `check-data.mjs` 漂移检测一致）：

| 能力 | 已发布 0.7.0 状态 |
|---|---|
| 诊断（push / pull） | ✅ 随引擎——`EngineBridge` 调用引擎 `validateDetailed()` 直传，`initializationOptions.zpte.enginePath` 指向 v1.19.0 引擎即覆盖新语法的结构诊断（含 ZPTE100 / ZPTE110 族） |
| 补全 / 悬停 / 签名帮助 | ✅ 语言数据 0.4.0 起收录——新指令、新过滤器有补全条目与双语悬停文案；**v1.19.0 新语法补全（LSP 0.4.1）**：`{|` 触发函数名补全（高频子集）、`{$expr, ` 触发 plural/select 操作补全、操作段后触发分支类别补全（=0/one/…/other）；ICU 块与 `{\|…}` 的输出着色由 TextMate/semanticTokens 覆盖 |
| semanticTokens / 折叠 / 大纲 / 引用 | ✅ LSP 0.6.0——新块指令配对识别与着色已落地（semanticTokens ICU/{\|} 细分、component 模板跳转）；各平台语法层保留高亮兜底 |

> 当前已发布 LSP 软件版本与语言数据版本均为 0.7.0（0.6.1 起含 ICU `offset:N`
> 补全与循环元数据变量名对齐）。

**0.7.0（2026-12-16 已发布）** 已在 0.6.1 之上对齐引擎 v1.21 / v1.22 语法面：

| 能力 | 0.7.0 对齐状态 |
|---|---|
| 语言数据与块结构 | ✅ 新增 `props` 契约（v1.21.2）；`component` / `embed` 补齐 `with=[…]` 表达式传参与骨架 block / parent 说明（v1.21.1）、`cache` / `cache-key` / `cache-tags` 和 `defer` 四模式（v1.22）；补齐 `/component` / `/slot` / `/embed` 闭合条目，修复合法组件块的闭合诊断、折叠、大纲与着色；新增 `aliasOf` 与自带 `attributes` 同时声明的冲突校验 |
| 补全 / 悬停 | ✅ `component` / `embed` 属性名（name / with / cache / cache-key / cache-tags / defer）、`defer` 的 append / script / event / esi 取值，以及 `props` 九类型与 `required` 修饰补全；结构化属性数据带中英说明 |
| 跳转 / 链接 / 引用 / 行内提示 | ✅ `component` 与 `embed` 的 `name="…"` 路径同权处理；属性提取采用引号感知顶层扫描 |
| semanticTokens / quickfix / formatting | ✅ 组件参数内的 `with` 关键字着色与缺 `=` quickfix 同权覆盖 component / embed；component 闭合标签参与块格式化深度 |
| 诊断入口 | ✅ 优先调用引擎 v1.21+ 真身 `Zpte::validateDetailed()`，旧引擎回退 `Zandy_Template::validateDetailed()` |

> 上述对齐已随 LSP 0.7.0 发布（服务器与语言数据版本号均为 0.7.0），VSCode 扩展 0.7.1 内置该 server。

## 高亮职责契约

| 层 | 负责 | 实现 |
|---|---|---|
| 语法层 | 开箱着色（无需 LSP） | TextMate（VSCode / JetBrains）、tree-sitter（Zed）、Vim syntax、OpenIDEA HTML 基础模式 |
| 语义层 | 跨端一致性（权威） | zpte-language-server `semanticTokens`：directive / directiveClose / output / filter / string / comment-literal / keyword（修饰符 `declaration`：块/宏定义名，0.5.0；`range` 行区间子集） |

- `as` / `with`：TextMate 与 Vim 语法层直接着色；Zed 默认 tree-sitter
  不单独着色，开启 `"semantic_tokens": "combined"` 后由 LSP `keyword` token 补齐。
- 新增关键字：先补语法层（保证离线开箱），再补 semanticTokens（保证跨端一致）；
  语法层允许存在不影响语义的细节差异，但不得与语义层冲突。

## 模板文件后缀约定

- **新增示例与模板推荐 `.zpte.htm`**：浏览器可直接以 HTML 预览未编译模板，同时作为专属文件类型被各端插件识别，不污染普通 `.htm`。
- **`.zpte` 适合纯 IDE 项目**：不面向浏览器直接预览、仅在编辑器内开发的纯模板项目可全端零配置使用。
- **旧 `.htm` 后缀仍完全兼容**：引擎与框架桥继续支持既有 `.htm` 模板；编辑器插件不主动接管普通 `.htm`（需要时可在编辑器 `files.associations` 中手动关联）。
- **各端支持现状**：当前各端已发布版本（引擎 / PhpStorm（JetBrains 插件）/ OpenIDEA / Vim / VSCode / 视图框架桥，见 [GitHub 组织仓库](https://github.com/Zandy)）均已支持 `.zpte.htm` 与 `.zpte`。
- **引擎后缀解析口径**：自 v1.22.1 起，`outCache` / `outString` / `includeTemplate` 及 `template` / `extends` / `component` 原生识别 `.zpte` 与 `.zpte.htm`（大小写不敏感，不再为 `.zpte` 追加 `.htm`），`validate` / `precompile` / `watch` CLI 同步扫描 `.zpte`；无后缀模板名仍自动补 `.htm`。更早版本可直接渲染以 `.htm` 结尾的 `.zpte.htm`，纯 `.zpte` 原生解析自 v1.22.1 起支持。

## 编辑器接入

### VSCode（zpte-vscode 扩展）

语义能力全走 LSP；扩展自带渲染预览（spawn PHP 真实引擎出 Webview）、片段、
TextMate 高亮。配置键：`zpte.phpPath` / `zpte.enginePath` / `zpte.tplDir` /
`zpte.delimiters.*` / `zpte.serverPath`（server 随扩展打包，也可外部指定）。

### Neovim（nvim-lspconfig）

```lua
vim.lsp.start({
  name = "zpte",
  cmd = { "/path/to/zpte-language-server/bin/zpte-lsp" },
  filetypes = { "zpte" },
})
```

### JetBrains（zpte-jetbrains 插件）

IntelliJ IDEA / PhpStorm 等 2024.1+（插件 sinceBuild 241；LSP API 自 2023.2
起可用）——插件注册 zpte-lsp，TextMate 高亮开箱即用。设置页可配置
php/server 路径与定界符。`.zpte.htm` 的指令高亮需插件 **0.2.3+**（更早版本
复合后缀被内置 HTML 文件类型按末级 `.htm` 接管，`<!--{...}-->` 显示为灰色注释）。

### OpenIDEA（zpte-openidea 语言插件）

数据型语言插件（无 WASM）：`.zpte` / `.zpte.htm` 识别 + HTML 基础高亮 +
新建模板；zpte-lsp 通过语言定义 `[[language-servers]]` 接入（诊断/补全/悬停/
跳转/大纲/折叠/语义着色）。安装时授予 `process:zpte-lsp` 能力，server 的
`bin/zpte-lsp` 需在 PATH（或改语言服务设置）。

### Zed（zpte-zed 扩展）

tree-sitter 语法树高亮兜底（Zed 平台要求：无 grammar 即无着色）+
在 `settings.json` 中通过 `"languages"`（`ZPTE.language_servers`）与 `"lsp"`
（`zpte-lsp.binary.path` 配置二进制路径）接入语义后端。

## 仓库清单

| 仓库 | 角色 |
|---|---|
| [zpte-language-server](https://github.com/Zandy/zpte-language-server) | 语义后端（LSP server） |
| [zpte-vscode](https://github.com/Zandy/zpte-vscode) | VSCode 扩展（LSP client + 预览） |
| [zpte-jetbrains](https://github.com/Zandy/zpte-jetbrains) | JetBrains 插件（LSP 桥 + TextMate） |
| [zpte-zed](https://github.com/Zandy/zpte-zed) | Zed 扩展（tree-sitter + LSP 配置） |
| [zpte-vim](https://github.com/Zandy/zpte-vim) | Vim 8 传统生态高亮兜底（Neovim 走 LSP） |
| [zpte-openidea](https://github.com/Zandy/zpte-openidea) | OpenIDEA 语言插件（HTML 基础 + LSP） |
