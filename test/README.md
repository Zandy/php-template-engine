# Zandy_Template 测试套件

## 运行

```bash
# 全量（逐套件聚合退出码，任一失败整体 exit 1）
bash test/run_tests.sh

# 单个套件
php test/BasicFeaturesTest.php

# 发布前穷举门（7 类可嵌套指令 × 深度 1–5，共 19,607 模板，约 4 分钟）
php scripts/exhaustive-gate.php 8
```

## 约定

- 所有套件 `extends TestKit`（`test/lib/TestKit.php`），统一 `assertTrue/assertEquals`、
  `makeRoot/writeTemplate`、`summary` 与 `cleanupRoots`。
- 渲染类用例一律子进程隔离（halt/exit 不可捕获）；约定见 `TestKit.php` 文件头。
- 临时目录统一 `sys_get_temp_dir()` 前缀命名，套件结束清理，不写仓库目录。
- 预期告警（如重复注册、未定义变量）在用例内局部静音；不得全局掩盖真实失败。
- `StaticHygieneTest` 会扫描全仓 PHP，禁止非 ASCII 变量名（PHP 插值吞字缺陷）。

## 套件清单（57）

| 套件 | 覆盖 |
|---|---|
| `ApiMethodsTest.php` | API 方法 |
| `ArchitectureP0Test.php` | 架构 P0 修复回归 |
| `BasicFeaturesTest.php` | 基本功能 |
| `CaseInsensitiveDirectiveTest.php` | 指令大小写不敏感回归 |
| `ChainedTestSyntaxTest.php` | 链式语法 |
| `CheckSyntaxTest.php` | check_syntax 方法及其相关改进 |
| `CodeStyleTest.php` | 代码格式合规 |
| `CompileLockTest.php` | 并发编译锁 |
| `ConcurrencyFixTest.php` | 并发生命周期高危修复回归 |
| `ConcurrencyP1Test.php` | 并发中危 + 架构 P1 修复回归 |
| `CrossNestedMatrixTest.php` | 交叉嵌套矩阵 |
| `DelimiterMatrixTest.php` | 定界符组合矩阵回归 |
| `DeterminismTest.php` | 编译产物确定性 |
| `DiagnosticsTest.php` | 结构化诊断 |
| `DisplayContextTest.php` | 展示上下文守护 |
| `DocAsTest.php` | 文档即：syntax.md 语法速查表可执行化 |
| `DoubleIncludeTest.php` | 插件双包含守卫 |
| `EdgeCasesTest.php` | 边界情况 |
| `EscapeDefaultTest.php` | 默认转义回归 |
| `ExtensionProtocolTest.php` | 扩展协议符合性 |
| `ForeachElseNestingTest.php` | foreach-else 深嵌套归属 + 静态分支空态语义守护 |
| `FragmentStoreTest.php` | 片段缓存存储委托 |
| `FusionAcceptanceSetTest.php` | 融合接受集 |
| `FuzzCorrectnessTest.php` | fuzz 正确性修复回归 |
| `GlobalsConvergenceTest.php` | $GLOBALS 读点收敛守护 |
| `IsTestGeneralizationTest.php` | is 泛化回归 |
| `LoopTest.php` | Loop 指令 |
| `MutationGapTest.php` | 变异逃逸点补测 |
| `NestCombMatrixTest.php` | 嵌套组合暴力矩阵 |
| `NestedBlockPluginTest.php` | 块级插件指令嵌套回归 |
| `OutputSafetyTest.php` | 输出安全/健壮性 |
| `PerfRegressionTest.php` | 性能回归 |
| `PerformanceTest.php` | 性能 |
| `Phase3Test.php` | Phase 3 |
| `PluginDefectsTest.php` | 插件缺陷回归 |
| `PluginSystemTest.php` | 插件系统 |
| `QuotedFilenameTest.php` | 引号文件名回归 |
| `RuntimeErrorMapTest.php` | 运行时错误 → 模板行映射 |
| `SandboxPolicyTest.php` | 沙箱策略对象 |
| `SecurityCoreTest.php` | 安全核心回归 |
| `SecurityHardeningTest.php` | 安全加固回归 |
| `SecurityPathInfoTest.php` | 安全阶段 2：路径 / 信息泄露 / 权限类缺陷回归 |
| `SemanticsCacheTest.php` | 缓存与异常路径语义 |
| `SemanticsCompileTest.php` | 编译语义边界 |
| `SemanticsLoopTest.php` | 循环语义边界 |
| `StaticHygieneTest.php` | 静态卫生检查 |
| `StructureMessageGoldenTest.php` | 结构消息金样 |
| `StructureScannerTest.php` | 结构扫描器 |
| `SyntaxDimensionMatrixTest.php` | 语法维度嵌套矩阵 |
| `TemplateInheritanceTest.php` | 模板继承功能 |
| `TokenCompileTest.php` | token 编译器渲染与语料 |
| `TransCountParamTest.php` | trans count 参数回归 |
| `TransIcuTest.php` | trans ICU 完整复数 |
| `V19Test.php` | v1.9.0 ：实例化 API/ P5-2 上下文感知转义块 / P5-3 trans 块 |
| `ValidateCliTest.php` | validate CLI |
| `VariableAccessControlTest.php` | 变量访问控制 |
| `WithParamDiagnosticTest.php` | template with 传参诊断守护 |
