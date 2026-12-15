# 版本矩阵（生态组件）

> 最后核对：2026-12-15（v1.21.2 模板组合可靠性闭环与发布管线提速：依赖链联合指纹 + 组件 props 契约 + 穷举并入普通 CI + 发布验绿直发）。发布前以此表为准更新/核对。

| 组件 | 当前版本 | 说明 |
|---|---|---|
| PHP 模板引擎 | **v1.17.1**（tag/Packagist）→ **v1.18.0**（tag）→ **v1.19.0**（tag 已发布 2026-12-06）→ **v1.20.0**（tag 已发布 2026-12-09）→ **v1.20.1**（tag 已发布 2026-12-09）→ **v1.20.2**（tag 已发布 2026-12-10）→ **v1.20.3**（tag 已发布 2026-12-11）→ **v1.20.4**（tag 已发布 2026-12-12）→ **v1.20.5**（tag 已发布 2026-12-12）→ **v1.20.6**（tag 已发布 2026-12-13）→ **v1.20.7**（tag 已发布 2026-12-13）→ **v1.21.0**（tag 已发布 2026-12-13）→ **v1.21.1**（tag 已发布 2026-12-15）→ **v1.21.2**（tag 已发布 2026-12-15） | v1.18.0：错误体系现代化（ZPTE 正名/中英目录/异常模式）+ Zpte 门面 + 开发工作流；v1.19.0：{\| 函数输出} 语法 + `{time}`/`{now}`/`{date}`/`{CONST}` 弃用通知、for-else 语义修正（循环空态分支）、constant 过滤器（内置 22 → 29）、ICU MessageFormat 复数块/选择块 + plural 过滤器、集合管道过滤器（map/filter/reduce/sort/column）、组件与槽（component/slot/embed）、转义审计（validate `--audit`）、产物语法四形态（`tpl_product_syntax`：heredoc/nowdoc/quote/native——稳态四形态持平；opcache 关闭/部署窗仍有形态差异，CLI 行 native 较 heredoc -54%（opcache-off）/ -62%（prot2）；FPM 同向）、渲染热路径优化（守护链进程内 memo：outString 全流 -37.5%）、循环产物按需生成（P3：无 else 的 foreach/for 走裸形态，编译 -45%）、ZPTE 正名批第二层（`$_zpte_loop` 规范名 + `$_zte_loop` 兼容别名）；v1.20.1：Zpte 双门面补齐（21 个静态方法显式转发，`Zpte::` 与 `Zandy_Template::` 均可正常工作）+ 兼容层到期移除（`$_zte_loop` 旧名 / `ZTE_EXTENSION_PROTOCOL_VERSION` 常量 / `legacy_code` 字段）；v1.20.2：clearCache 编译产物缓存清理 API（双门面，可按模板名单清）+ 示例 Deprecated 修复 + ci fuzz job 检出修复；v1.20.3：循环空态分支 continue/break 编译期诊断（精确形态、指令级判定，带层数写法按字面保留）+ fuzz 战役扩大（token 池补 v1.19/v1.20 语法、heavy 深度限 15）+ examples 全面实例化（33 示例 + README，含插件示例重写）；v1.20.4：四形态性能口径据基准仓 12-11 发布级测量据实修正（稳态持平/窗口差异 -54~-62%）+ 已移除 API 口径收尾；v1.20.5：Zpte 门面补 `setValidationEnabled` 转发（转发数 32）——框架桥 / 缓存适配迁移至 `Zpte` 门面所需能力齐备；v1.20.6：受限运行时（php-wasm）语法检查降级开关 `tpl_skip_exec_lint` + w08（get_status 不可信以 compile_file 结果为准）——修复 playground 编译悬挂；eval 探针内联（Template_parse_error_70/56.php 移除）+ 错误级别配置内联（Template_error_reporting.php 移除）——单文件交付全版本（5.6-8.6）成立；v1.20.7：Zpte 门面补 `__callStatic` 全量兜底转发 `Zandy_Template`（插件/宿主所需全部引擎静态经 `Zpte::` 可达）+ ZPTE_* 短名常量别名九个（CACHE_MOD×4 / DELIMITER×4 / COMPILER_VERSION，defined 守卫镜像）+ test（73 文件 859 处）/ examples（38 处）/ docs 教学七页（约 92 处）静态调用迁移 `Zpte::`（api 参考页保留真实类名与三条入口结构）；v1.21.0：反转结构——真身搬家（`Zandy_Template` 静态实现并入 `Zpte` 真静态类、`ZpteEngine`/`ZpteError` 真身化、新增 `ZpteSandboxPolicy`/`ZpteRuntimeException`），compat 区（class_alias ×5 + 常量镜像 ×9 + 旧标记镜像，零弃用通知，随时可整体删除），文件级自守卫（`ZPTE_LOADED` 条件壳：双重 include 整块跳过 + 撞名指纹受控 die），`Engine` 别名废弃，常量反转（`ZPTE_*` 真身），发射物翻名 + cache-key bump（1797167716），A1 双名等价验收（DualNameEquivalenceTest 335 断言）+ A2 剥层演练常态化（scripts/check-compat-removal.sh + CI job）；v1.21.1：跨平台健壮性与组件表达力——Windows 原生并发解封（proc_open worker + 就绪屏障，25 用例零跳过）+ 并发递归 mkdir 竞态加固（clearstatcache + 2ms×3 退避重试）+ 组件/嵌入补齐（with=[...] 表达式传参含沙箱同口径校验、embed/component 复用 block 骨架、消费方直写 block 注入、parent 引用骨架默认内容且未调用时惰性跳过）+ 死代码清理 + 子进程测试统一收编（PCOV 72.48% → 77.25%）+ CI 升级 checkout@v5 / upload-artifact@v6（Node 24）；v1.21.2：模板组合可靠性闭环与发布管线提速——产物头依赖链联合指纹（ZPTE-DEPS-MD5，修 extends/embed/component/template 字面量依赖变更不触发重编译，parse 前采样防 TOCTOU，无依赖零额外读盘）+ 组件 props 契约（默认值/9 类型白名单/必填校验/int·float·bool 字面量强转/异常模式无泄漏）+ 静态依赖提取契约统一 + 19,607 穷举门并入普通 CI + 发布流验普通 CI 全绿秒级直发 + 本地打 tag 钩子瘦身为秒级预检 |
| 语义后端（LSP） | **0.6.1** | references（block/宏/include 引用查找）；completion `name=` 值补全 + `{|` 函数输出 + ICU 两级补全（plural/select 分支类别）+ ICU `offset:N`；semanticTokens ICU 细分与 `declaration` 修饰符；pull 诊断 opt-in；诊断码正名 ZPTE1xx；格式化 CLI；随 VSCode 扩展打包。语言数据 0.6.1 已收录 v1.19 语法面（0.4.0 起）（component/slot/embed、map/filter/reduce/sort/column/plural/constant），循环元数据变量名对齐 `$_zpte_loop`（v0.6.1，见 editor.md） |
| VSCode 扩展 | **0.6.1** | 内置 server 0.6.1（ICU offset 补全与正则适配；snippets / 语言数据变量名对齐 `$_zpte_loop`） |
| JetBrains 插件 | **0.2.0** | sinceBuild 241；依赖外部 server；tmLanguage 指令枚举追平 v1.19（component/slot/embed 等） |
| Zed 扩展 | **v0.3.0** | tree-sitter 兜底 + HTML 注入（injections.scm）+ 可选 LSP 语义着色；grammar 源统一到 main（v1.19 语法）+ snippets 28 条 |
| Vim 语法 | **v0.2.1**（tag） | Vim 8 传统生态高亮兜底（as/with 关键字、字符串保护区、代码栅栏区 + 回归脚本；ICU 关键词补 offset）；Neovim 走 LSP |
| OpenIDEA 插件 | **0.1.0** | zpte-openidea；数据型语言插件（HTML 基础 + LSP） |
| PSR-16 缓存适配 | Packagist 最新（tag v1.0.0） | `FragmentStorePsr16` + 渲染装饰器 |
| 框架桥（PHP 框架接入） | 见 GitHub 组织仓库 | 版本独立于引擎，要求 `^1.20.5` |
| 官网 | 1.0.0（内容随引擎 docs 同步，最近同步：2026-12-12（v1.20.5 定版批）） | docs / llms / playground / 全文检索由引擎文档同步 |

## 更新纪律

- 发版时先更新本表，再打 tag；
- 引擎 / 编辑器 / LSP 版本独立演进，但契约变更（`initializationOptions`、
  semanticTokens legend）必须同步本表与 [编辑器支持](editor.md)；
- 表中未列具体第三方框架名，仓库入口见 GitHub 组织首页；
- 核对命令：`php scripts/check-versions.php`（报告模式）/ `--strict`（发版门禁）——表中版本须与各同级仓库的本机 tag 一致。
