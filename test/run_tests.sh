#!/bin/bash
# 运行所有单元测试
# 逐脚本聚合退出码：任一套件失败则整体以非 0 退出（CI 可靠红灯的前提；
# 历史实现不收集退出码，任何失败都"永远绿灯"）

cd "$(dirname "$0")"

FAILED=0

run_test() {
    local name="$1"
    if php "$name"; then
        echo "✓ $name 通过"
    else
        echo "✗ $name 失败"
        FAILED=1
    fi
    echo ""
}

# 跨平台说明：全部用例（含 symlink 单点与并发竞态）在各平台真实执行；
# symlink 单点由 MutationGapTest 用例内自跳过覆盖，并发竞态经 TestKit::runWorkers
# 的 proc_open worker + 就绪屏障在 Windows 原生多进程执行。macOS / Linux / Windows 全量照跑。

echo "=========================================="
echo "运行 Zpte 单元测试套件"
echo "=========================================="
echo ""

# 运行交叉嵌套矩阵测试（Phase 0：格式间交互盲区）
echo "0. 运行交叉嵌套矩阵测试..."
run_test CrossNestedMatrixTest.php

# 运行结构扫描器测试（解析现代化：块栈配对/交错/顺序规则）
echo "0b. 运行结构扫描器测试..."
run_test StructureScannerTest.php

# 运行结构消息金样测试（v1.17 融合前置：15 条消息逐字固化）
echo "0b. 运行结构消息金样测试..."
run_test StructureMessageGoldenTest.php

# 运行融合接受集测试（v1.17 融合前置：合法/非法集合固化）
echo "0c. 运行融合接受集测试..."
run_test FusionAcceptanceSetTest.php

# 运行 trans count 参数回归测试（v1.16.0 B4 回归修复守护）
echo "0d. 运行 trans count 参数回归测试..."
run_test TransCountParamTest.php

# 运行指令大小写不敏感回归测试（body 前缀 /i 修复守护）
echo "0e. 运行指令大小写不敏感回归测试..."
run_test CaseInsensitiveDirectiveTest.php

# 运行引号文件名回归测试（include/template 引号剥离守护）
echo "0f. 运行引号文件名回归测试..."
run_test QuotedFilenameTest.php

# 运行默认转义回归测试（v1.17.0 L1 安全默认值守护）
echo "0g. 运行默认转义回归测试..."
run_test EscapeDefaultTest.php

# 运行片段缓存存储委托测试（存储委托 + 外部存储钩子守护）
echo "0h. 运行片段缓存存储委托测试..."
run_test FragmentStoreTest.php

# 运行 $GLOBALS 读点收敛守护测试（访问器化 + isset 二态锁定）
echo "0i. 运行 \$GLOBALS 读点收敛守护测试..."
run_test GlobalsConvergenceTest.php

# 运行 foreach-else 深嵌套与空态语义测试（栈式归属 + 引用遍历守护）
echo "0j. 运行 foreach-else 深嵌套与空态语义测试..."
run_test ForeachElseNestingTest.php

# 运行展示上下文测试（markdown 栅栏 literal 化全契约）
echo "0k. 运行展示上下文测试..."
run_test DisplayContextTest.php

# 运行 with 传参诊断测试（缺等号 halt + 表达式检查 + 误伤豁免）
echo "0l. 运行 with 传参诊断测试..."
run_test WithParamDiagnosticTest.php

# 运行 trans ICU 完整复数测试（locale + CLDR 基数类别选形）
echo "0i. 运行 trans ICU 完整复数测试..."
run_test TransIcuTest.php

# 运行插件双包含守卫测试（composer files-autoload 路径代理）
echo "0j. 运行插件双包含守卫测试..."
run_test DoubleIncludeTest.php

# 运行 token 编译器测试（词法契约/语料渲染冒烟/性能基线）
echo "0c. 运行 token 编译器测试..."
run_test TokenCompileTest.php

# 运行 Phase 3 测试（v1.9：literal/source map/validate/沙箱/strict_variables）
echo "0d. 运行 Phase 3 测试..."
run_test Phase3Test.php

# 运行结构化诊断测试（v1.13.0：validateDetailed 错误码/建议/片段）
echo "0e. 运行结构化诊断测试..."
run_test DiagnosticsTest.php

# 运行产物确定性测试（v1.13.0：同内容编译产物逐字节一致）
echo "0f. 运行产物确定性测试..."
run_test DeterminismTest.php

# 运行 validate CLI 测试（v1.14.0：批量结构诊断 CLI 退出码/JSON/安静模式）
echo "0g. 运行 validate CLI 测试..."
run_test ValidateCliTest.php

# 运行 watch CLI 测试（模板后缀快照识别与变更重编译）
echo "0g2. 运行 watch CLI 测试..."
run_test WatchCliTest.php

# 运行格式合规测试（v1.14.0：PhpStorm 默认风格 CI 守卫）
echo "0h. 运行格式合规测试..."
run_test CodeStyleTest.php

# 运行运行时错误映射测试（v1.14.0：tpl_error_map 异常包装/行号反查）
echo "0i. 运行运行时错误映射测试..."
run_test RuntimeErrorMapTest.php

# 运行输出安全测试（v1.14.0：autoescape 过滤器/静态 {$/$ 插值/ob 泄漏/大小写）
echo "0j. 运行输出安全测试..."
run_test OutputSafetyTest.php

# 运行变异逃逸点补测（v1.14.0：沙箱切换缓存失效/is_link/lang 引号/url 矩阵）
echo "0k. 运行变异逃逸点补测..."
run_test MutationGapTest.php  # is_link 子项内部自带不可建链自跳过（Windows 无 symlink 特权时安全降级）

# 运行循环语义边界测试（正确性阶段 4：M1/M2/M3/M4/M5/M13/M14）
echo "0j2. 运行循环语义边界测试..."
run_test SemanticsLoopTest.php

# 运行编译语义边界测试（正确性阶段 4：M6/M9/M10/M11/M12/M15/M18/M19/M20）
echo "0j3. 运行编译语义边界测试..."
run_test SemanticsCompileTest.php

# 运行缓存与异常路径语义测试（正确性阶段 4：M7/M8/M16/M17）
echo "0j4. 运行缓存语义测试..."
run_test SemanticsCacheTest.php

# 运行 fuzz 正确性修复测试（批次 1：F-01 ~ F-10 + 29 条最小复现回归）
echo "0j5. 运行 fuzz 正确性修复测试..."
run_test FuzzCorrectnessTest.php

# 运行并发高危修复测试（批次 1：D-01 check_syntax 窗口 / D-02 编译中改写）
echo "0j6. 运行并发高危修复测试..."
run_test ConcurrencyFixTest.php  # 并发用例已改 proc_open worker（Windows 可用）

# 运行架构 P0 修复测试（批次 2：边界/沙箱/literal/Host/配置/ob/validator/全局状态/嵌套编译）
echo "0j7. 运行架构 P0 修复测试..."
run_test ArchitectureP0Test.php

# 运行并发中危 + 架构 P1 修复测试（批次 3：锁超时/outHTML 锁/forceRefresh 合并/
# include 重试/包含环/Engine API/debug-info/tplDir 诊断/目录/文档/注册告警）
echo "0j8. 运行并发中危 + 架构 P1 修复测试..."
run_test ConcurrencyP1Test.php  # 并发用例已改 proc_open worker（Windows 可用）

# 运行 v1.9 测试（实例化 API/autoescape 上下文/trans 复数化）
echo "0e. 运行 v1.9 测试..."
run_test V19Test.php

# 运行并发编译锁测试（v1.10：#29）
echo "0f. 运行并发编译锁测试..."
run_test CompileLockTest.php  # 并发用例已改 proc_open worker（Windows 可用）

# 运行沙箱策略对象测试（v1.11：P5-4/T1）
echo "0g. 运行沙箱策略对象测试..."
run_test SandboxPolicyTest.php

# 运行安全加固测试（v1.14.x：8 类沙箱/路径穿越缺陷回归）
echo "0g2. 运行安全加固测试..."
run_test SecurityHardeningTest.php

# 运行安全路径/信息泄露测试（V2-08 ~ V2-13：片段缓存隔离/沙箱注入/错误页脱敏/权限/NUL）
echo "0g3. 运行安全路径/信息泄露测试..."
run_test SecurityPathInfoTest.php

# 运行安全核心测试（阶段 1：调用面提取/插件参数/参数覆盖/过滤器复检/缓存键）
echo "0g3. 运行安全核心测试..."
run_test SecurityCoreTest.php

# 运行文档即测试（v1.10：#31，syntax.md 语法表可执行化）
echo "0h. 运行文档即测试..."
run_test DocAsTest.php

# 运行扩展协议符合性测试（v1.11：P5-6/T2）
echo "0i. 运行扩展协议符合性测试..."
run_test ExtensionProtocolTest.php

# 运行基本功能测试
echo "1. 运行基本功能测试..."
run_test BasicFeaturesTest.php

# 运行 Loop 功能测试
echo "2. 运行 Loop 功能测试..."
run_test LoopTest.php

# 运行语法检查测试
echo "3. 运行语法检查测试..."
run_test CheckSyntaxTest.php

# 运行 API 方法测试
echo "4. 运行 API 方法测试..."
run_test ApiMethodsTest.php

# 运行变量访问控制测试
echo "5. 运行变量访问控制测试..."
run_test VariableAccessControlTest.php

# 运行边界情况测试
echo "6. 运行边界情况测试..."
run_test EdgeCasesTest.php

# 运行链式测试语法测试
echo "7. 运行链式测试语法测试..."
run_test ChainedTestSyntaxTest.php

# 运行插件系统测试
echo "8. 运行插件系统测试..."
run_test PluginSystemTest.php

# 运行模板继承测试
echo "9. 运行模板继承测试..."
run_test TemplateInheritanceTest.php

# 运行插件缺陷回归测试（1.9 多级继承 leaf 覆盖 / 1.12 片段缓存首节点指令）
echo "9b. 运行插件缺陷回归测试..."
run_test PluginDefectsTest.php

# 运行块级插件嵌套回归测试（v1.15.0 C1：栈式配对替代非贪婪块匹配）
run_test NestedBlockPluginTest.php


# 运行嵌套组合暴力矩阵测试（v1.15.0 补注册：两两 43 组合/三层/深度/fuzz）
run_test NestCombMatrixTest.php

# 运行语法维度嵌套矩阵测试（v1.16.0：include/template 跨文件/cache 交叉/macro 嵌套/
# set 作用域/表达式×宿主矩阵/fuzz v2——为流式编译重构护住行为）
run_test SyntaxDimensionMatrixTest.php

# 运行定界符组合矩阵测试（任意可配置定界符：8 组合 × 核心语法电池 + 守卫 + fuzz）
echo "0l. 运行定界符组合矩阵测试..."
run_test DelimiterMatrixTest.php

# 运行 is 测试泛化回归（v1.17.0：表达式任意位置/括号包裹/交错链式）
echo "0m. 运行 is 测试泛化回归..."
run_test IsTestGeneralizationTest.php

# 运行静态卫生检查（非 ASCII 变量名会被 PHP 并进变量名——插值丢值 + warning）
echo "0n. 运行静态卫生检查..."
run_test StaticHygieneTest.php

# 运行 debug-bar 插件测试（可视化调试栏：fail-closed/变量快照/敏感掩码）
echo "0p. 运行 debug-bar 插件测试..."
run_test DebugBarPluginTest.php

# 运行 dev-server 开发服务器测试（指纹/配置/探针注入/白名单/halt 直通）
echo "0q. 运行 dev-server 开发服务器测试..."
run_test DevServerTest.php

# 运行 coverage CLI 测试（聚合/可执行行近似/报告区间——无需 pcov）
echo "0r. 运行 coverage CLI 测试..."
run_test CoverageCliTest.php

echo "0ab. 运行发布 CI 验绿门禁测试..."
run_test ReleaseCiGateTest.php

echo "0ac. 运行静态模板依赖提取测试..."
run_test TemplateDependencyTest.php

echo "0ad. 运行模板依赖链联合指纹测试..."
run_test CacheDependencyFingerprintTest.php

echo "0ae. 运行组件级输出缓存测试..."
run_test ComponentCacheTest.php

echo "0af. 运行流式入口与延迟组件测试..."
run_test ComponentStreamTest.php

echo "0ag. 运行延迟交付进阶模式测试..."
run_test ComponentDeferModesTest.php

echo "0ah. 运行组件缓存与流式加固测试..."
run_test ComponentHardeningTest.php

# 补挂历史已存在但未纳入总 runner 的套件（2026-12-16 发布复核发现）
echo "0ai. 补跑集合过滤器 / 覆盖率盲区 / 点语法诊断历史套件..."
run_test CollectionFiltersTest.php
run_test CoverageBlindSpotTest.php
run_test DotSyntaxDiagTest.php

# 运行 map CLI 测试（引用边/频次/孤儿/穿越拒绝/CLI 形态）
echo "0s. 运行 map CLI 测试..."
run_test MapCliTest.php

# 运行错误体系测试（目录/语言/异常模式/ZPTE 正名别名）
echo "0t. 运行错误体系测试..."
run_test ErrorSystemTest.php

# 运行 A1 双名等价验收测试（v1.21 反转批：compat 存续期双名等同使用守护）
echo "0u. 运行双名等价验收测试..."
run_test DualNameEquivalenceTest.php
echo "0v. 运行弃用通知系统测试..."
run_test DeprecationSystemTest.php

# 运行组件与槽插件测试（component/slot/embed 一等化：嵌套/槽路由/缓存复用）
echo "0w. 运行组件与槽插件测试..."
run_test ComponentPluginTest.php

# 运行 ICU 复数块 + plural 过滤器测试（CLDR 六类/=N/#/select/校验/词形）
echo "0x. 运行 ICU 复数块 + plural 过滤器测试..."
run_test IcuPluralTest.php

# 运行产物语法开关测试（heredoc 默认/nowdoc 可选：双模式输出一致/缓存隔离/形态断言）
echo "0y. 运行产物语法开关测试..."
run_test ProductSyntaxTest.php

# 运行 {| 函数输出} 语法测试（v1.19.0：函数/静态方法/参数双形态/过滤器链/沙箱/弃用通知/定界符矩阵）
echo "0z. 运行 {| 函数输出} 语法测试..."
run_test PipeFuncTest.php

# 运行 for-else 空态分支语义测试（v1.19.0 语义修正：与 loop-else/foreach-else 统一）
echo "0aa. 运行 for-else 空态分支语义测试..."
run_test ForElseSemanticsTest.php

# 运行性能测试
echo "10. 运行性能测试..."
run_test PerformanceTest.php

# 运行性能回归测试（阶段 3：D1/D2 线性守卫、D3 大块片段缓存、D4 日志上限）
echo "10b. 运行性能回归测试..."
run_test PerfRegressionTest.php
run_test LoopWrapperSlimTest.php
run_test DirMemoExternalClearTest.php

# 运行渲染热路径性能批次回归（G1 路径串 memo + G2 tpl_freshness_mode）
echo "10c. 运行渲染热路径性能批次回归..."
run_test HotPathPerfBatchTest.php

# 运行渲染热路径并发压测（每次 push 门禁：strict+fast 各 8s，错字节=硬失败）
echo "10d. 运行渲染热路径并发压测..."
run_test ConcurrencyStressTest.php

# 运行渲染输出 raw-md5 golden（逐字节基线——空白级回归也拦截；四形态一致性）
echo "10e. 运行渲染输出 raw-md5 golden..."
run_test RawOutputGoldenTest.php

# 运行发射模型测试（quote 产物语法形态：单引号静态 + echo 合并 + 字节保真）
echo "10c. 运行发射模型测试（quote 形态）..."
run_test EmitModelTest.php

# 运行三形态产物语法一致性测试（heredoc/nowdoc/quote 输出逐字节一致，
# 覆盖片段缓存/ICU/未知指令透传/debug-bar 四处 heredoc 耦合适配面）
echo "10d. 运行三形态产物语法一致性测试..."
run_test ThreeFormConsistencyTest.php

echo "=========================================="
if [ $FAILED -eq 0 ]; then
    echo "所有测试完成：全部通过"
else
    echo "所有测试完成：存在失败套件"
fi
echo "=========================================="

# 清理本套件在系统临时目录的测试产物（zpte_ 前缀）
# 各套件的断言已在上方完成，此处仅做临时目录卫生，不掩盖任何失败
find "$(php -r 'echo sys_get_temp_dir();')" -maxdepth 1 -name 'zpte_*' -exec rm -rf {} + 2>/dev/null || true

exit $FAILED
