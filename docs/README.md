# 文档目录

[English](README.en.md)

本目录包含 ZPTE 模板引擎的详细文档。

> 🌐 用户文档均提供中英双语（中文 `*.md` / 英文 `*.en.md`）：usage / api / syntax / loop / cheatsheet / cookbook / extensions / security / performance / editor / versions / upgrading。

## 用户文档

### 1. [使用指南](usage.md)

详细的使用说明和最佳实践：
- 安装和配置
- 快速开始
- 变量传递方式
- 使用场景（面向过程、函数/类方法）
- 最佳实践

### 2. [API 参考](api.md)

完整的 API 文档：
- 所有方法的详细说明
- 参数说明和返回值
- 使用示例

### 3. [语法参考](syntax.md)

完整的模板语法参考：
- 变量输出 / 函数输出（{|…}，v1.19.0）
- 循环语法（6 种格式，详见 loop.md）
- 条件判断
- Switch 语句
- 模板继承 / 组件与槽（component / slot / embed）
- 模板包含
- 过滤器链（支持引号参数）与集合管道过滤器（29 内置）
- ICU MessageFormat 复数块 / 选择块
- 其他语法特性

### 4. [Loop 指令完整特性](loop.md)

Loop 指令的详细功能文档：
- 6 种基本语法格式
- 8 项核心特性
- 25 个使用示例（包括边界测试用例）
- 技术实现细节
- 与其他模板引擎对比

### 5. [语法速查表](cheatsheet.md)

一页速查全部模板语法（[English](cheatsheet.en.md)）：输出、条件/循环、is 测试、
switch、转义上下文、i18n、继承/包含、CLI、安全 API。

### 6. [常见场景配方](cookbook.md)

高频场景的可照抄配方（[English](cookbook.en.md)）：分页、面包屑、表单回显、
i18n（trans + ICU 复数）、组件化布局组合、片段缓存策略、空态与降级、调试——
全部配方经引擎实测验证。

### 7. [扩展协议](extensions.md)

- 插件开发契约（指令/过滤器/校验器三扩展点）
- 过滤器参数包装约定
- 弃用标记（`options['deprecated']`）与产物发射辅助（`staticIslandClose` / `staticIslandOpen`）
- 生命周期与内省 API

### 8. [安全指南](security.md)

安全使用指南：
- 变量访问安全
- 代码执行安全
- 路径安全
- HTML 转义和 XSS 防护（默认转义开关、未转义输出点审计 `validate --audit`）
- 最佳实践

### 9. [性能优化指南](performance.md)

性能优化建议和最佳实践：
- 性能特性
- 缓存机制
- 编译优化
- 运行时优化
- 内存优化
- 性能测试

### 10. [编辑器支持](editor.md)

LSP 中心架构的 IDE 生态：
- zpte-language-server 语义后端（诊断/补全/悬停/定义/大纲/折叠/semanticTokens）
- VSCode / JetBrains / Neovim / Zed 接入指引
- 定界符感知语义着色（引擎定界符任意可配置特性的全 IDE 共享）
- 各平台高亮兜底（TextMate / tree-sitter / vim syntax）

### 11. [版本矩阵](versions.md)

生态组件版本对照（引擎 / LSP / 各编辑器 / 缓存适配 / 桥接仓）+ 发版更新纪律。

## 快速参考

- **快速开始**：查看根目录的 [中文 README](../README.md#zpte--zandy-php-template-engine-1) / [English README](../README.md#zpte--zandy-php-template-engine)
- **升级指南**：[upgrading.md](upgrading.md) / [English](upgrading.en.md)（v1.19→v1.20 / v1.20.2→v1.20.3 / v1.20.3→v1.22.1）
- **语法速查**：[cheatsheet.md](cheatsheet.md) / [English](cheatsheet.en.md)
- **场景配方**：[cookbook.md](cookbook.md) / [English](cookbook.en.md)
- **使用指南**：[usage.md](usage.md)
- **API 文档**：[api.md](api.md)
- **语法参考**：[syntax.md](syntax.md)
- **安全指南**：[security.md](security.md)
- **性能优化**：[performance.md](performance.md)
- **性能基准仓**：[php-template-engine-bench](https://github.com/Zandy/php-template-engine-bench)
- **编辑器支持**：[editor.md](editor.md)（VSCode / JetBrains / Neovim / Zed）

## AI / 机器可读

- [llms.txt](../llms.txt) — 一次性入口（Key Facts / API / 指令 / 过滤器 / 开关）
- [llms-full.txt](../llms-full.txt) — 全量文档拼接（`scripts/build-llms-full.sh` 生成）
- [AI 助手 skill](../skills/zpte-templates.md) / [English](../skills/zpte-templates.en.md)

## 生态仓库

框架桥（见 [GitHub 组织仓库](https://github.com/Zandy)） ·
PSR-16 [zpte-cache-psr16](https://github.com/Zandy/zpte-cache-psr16) ·
LSP [zpte-language-server](https://github.com/Zandy/zpte-language-server) ·
VSCode [zpte-vscode](https://github.com/Zandy/zpte-vscode) ·
JetBrains [zpte-jetbrains](https://github.com/Zandy/zpte-jetbrains) ·
Zed [zpte-zed](https://github.com/Zandy/zpte-zed) ·
Vim [zpte-vim](https://github.com/Zandy/zpte-vim)
