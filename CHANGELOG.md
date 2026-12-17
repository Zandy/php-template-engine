# 更新日志

## v1.22.1（2026-12-17）

**原生 `.zpte` 模板后缀与 CLI 扫描闭环**——引擎原生识别纯 `.zpte` 模板，
示例模板统一 `.zpte.htm`，测试缓存目录卫生修复。

- **原生 `.zpte` 后缀解析**（`Template.php`）：`outCache` / `outHTML` 将
  `.zpte`（大小写不敏感）视为完整模板后缀，不再追加 `.htm`，`outString` /
  `includeTemplate` / `template` / `extends` 随之原生支持纯 `.zpte` 渲染；
  无后缀模板名仍自动补 `.htm`，旧 `.htm` 后缀保持完全兼容
- **CLI 扫描同步**（`scripts/validate.php` / `scripts/precompile.php` /
  `scripts/watch.php`）：目录扫描与监视快照同步纳入 `.zpte` 模板；
  `watch` 补齐 `.zpte` 监视与重编译异常捕获
- **示例模板统一 `.zpte.htm`**：51 个示例模板统一为 `.zpte.htm` 后缀，
  同步更新模板内部引用、测试与文档后缀推荐口径
- **test**：新增 `WatchCliTest`（`stream_select` 带超时上限就绪等待 +
  非阻塞管道排空）；基本与链式测试缓存改用系统临时目录，
  原生子进程测试临时目录清理，避免只读挂载失败与源码目录污染

## v1.22.0（2026-12-16）

**组件级输出缓存与流式延迟渲染**——慢组件性能与首屏交付范式升级，
零 Breaking、零 Composer 依赖、PHP 5.6–8.6 兼容、默认零 JS。

- **组件级输出缓存**（`plugins/component.php`）：`component`/`embed` 支持
  `cache="秒数"` / `cache-key` / `cache-tags`（字面量、`$变量`、受限
  `{$path}` 纯路径插值，编译期生成宿主作用域求值表达式并过沙箱校验）；
  纯静态组件体约束（含动态节点即使显式 key 也编译期 halt，杜绝跨用户
  串数据）；全维缓存键覆盖消费方模板与组件体摘要、骨架主文件与依赖链、
  引擎配置签名、host 与世代、attrs 安全摘要、TTL/规范化 tags 与显式 key；
  四形态统一拦截无 `$` 动态输出，命中零骨架执行、空串正常缓存、1s 固定窗
  +stat 快路径；平铺写入 `cache/fragments/*.cache`，复用
  `zpte_clear_cache_by_tag` 与 PSR-16 外部存储钩子；非正数/非白名单
  cache/defer 值保持旧自定义属性语义，对象/资源/超深 attrs 禁用缓存防串数据
- **流式渲染入口**（`Template.php` 仅新增 API，`outString` 契约不变）：
  `Zpte::stream()` 返回 `\Generator`（首屏骨架先产出，`defer` 慢组件随后
  分块产出）；`Zpte::outStream()` 回调式流式直出；每次 `yield` 前挂起流
  上下文防交叉污染；流存活期间 shutdown 自动 flush 关闭，`break`/异常后
  剩余队列静默丢弃零尾部倾倒；阶段 2 重锚 OB 层级防误关外层缓冲
- **可插拔延迟交付插件**（`plugins/component-defer.php`，按需加载）：
  - `defer="append"`（默认，零 JS 顺序分块，嵌套 defer 拓扑内联，64 层上限）
  - `defer="script"`（显式开启 `tpl_defer_allow_script` 的原位回填，支持
    CSP nonce；全 HEX JSON 转义防 `</script>`/`<!--`/U+2028/U+2029 逃逸，
    非法 UTF-8 fail-closed 不输出脚本）
  - `defer="event"`（独立 SSE 端点专用，强制 `emitHead => false` 防混流，
    输出 `id`/`data` 帧与 `zpte-done` 结束帧防 EventSource 重连风暴）
  - `defer="esi"`（输出 HMAC-SHA256 含过期时间签名的 include 注释，验签
    纯函数，源站零入队；边缘侧自行解析路由，不支持与组件 cache 同写）
  - `cache` + `defer` 协同（命中保持 event/script 协议门控，未命中延迟
    渲染；append 子项内联后回填完整缓存，非 append 子项明确拒绝残缺缓存）
  - 运行时守卫：defer 编译产物缺少插件时明确诊断；正常流结束零队列残留；
    `<!--{cache}-->` 片段先内联 defer 再写盘，ESI 签名 include 拒绝固化；
    script/event 队列递归同样受 64 层上限约束；event 拒绝 script 子帧混流；流守卫替代生成器 finally，
    消除 PHP 5.6/7.0 二次 `Cannot resume` Fatal；组件/片段缓存原子 rename
    失败返回 false 并清理临时文件，未加载 fragment-cache 时 PSR-16 钩子仍生效；
    `ZPTE_COMPILER_VERSION` 已 bump
- **只读缓存签名 API**：新增 `Zpte::getCompileConfigSignature()` 与
  `Zpte::getTemplateDepsSignature()`，供插件/宿主构造缓存失效键
- **test**：新增 `ComponentHardeningTest`（四形态静态判据、阶段 2 串流、
  缓存嵌套/摘要/存储/标签、协议与运行时守卫），并补挂三个历史未挂载套件

## v1.21.2（2026-12-15）

**模板组合可靠性闭环与发布管线提速**——依赖链联合指纹修复缓存失效边界、
组件 props 契约、19,607 穷举门并入每次提交、发布验绿秒级直发。

- **依赖链联合指纹（`ZPTE-DEPS-MD5`）**：产物头新增静态模板依赖链联合指纹
  （递归覆盖 `extends` / `embed` / `component` / `template` 字面量目标，屏蔽
  literal 与模板注释，防环限深，缺失文件自动占位）——修复父模板或骨架内容
  变更（含保留 mtime 部署）后引用页产物不刷新；依赖采样先于编译读盘，
  窗口期变更保守触发重编译；无依赖模板零额外读盘，有依赖时单文件指纹走
  1s 固定窗 + 元数据快路径；旧产物无新头自动重编一次补齐
- **组件 props 契约**（`plugins/component.php`）：新增 `<!--{props ...}-->`
  声明（如 `title="默认" count:int="0" kind:required tags:array`）——支持
  字面量默认值、`with`/`k="v"` 覆盖、必填缺失与类型不符明确诊断（异常模式
  抛 `ZpteError` 且无栈/OB 泄漏）、保留字/未知类型/重复声明明确拒绝、int/float/bool 字面量自动强转（array/object 须用 `with`）；非组件上下文与 literal/注释内示例零输出
- **静态模板依赖提取契约**：新增 `zpte_extract_static_template_deps` 与公共
  `zpte_scan_directive_name_attr`，统一依赖收集与组件 `name=` 扫描实现
- **CI 发布管线提速**：
  - 19,607 穷举门作为独立 job 并入普通 CI（每次提交并行守护，不增总墙钟）
  - 发布流改为核验 tag 对应 commit 的普通 CI 最新运行全绿（含跳过已取消
    run）后直接创建 Release，不再重复跑穷举；本地打 tag 钩子瘦身为秒级
    预检（完整性 + 全历史禁词 + 核心套件冒烟）

## v1.21.1（2026-12-15）

**跨平台健壮性与测试深化批**——Windows 原生并发测试解封、并发冷启动目录
创建竞态修复、子进程测试基建统一与覆盖率深化。

- **并发冷启动 `mkdir` 竞态修复**：多进程同时递归创建缓存目录时，中间层被
  抢先创建（`EEXIST`）会导致原生递归 `mkdir` 提前中止返回 `false`，叠加
  带尾斜杠路径的 `is_dir` 负缓存使目录已存在仍误判失败；现清理路径 stat
  缓存并做 2ms 短退避有限重试（3 次），目录存在 memo 命中的热路径零额外开销
- **Windows 跨平台并发与测试适配**：
  - `ConcurrencyFixTest` / `ConcurrencyP1Test` / `CompileLockTest` 从
    `pcntl_fork` 移植至 `proc_open` 独立 worker（`TestKit::spawnWorkers` +
    就绪/go 文件屏障），25 个并发用例在 Windows 原生真实执行、零跳过
  - 并发用例补 worker 退出码与扰动删除计数断言，杜绝「部分 worker 崩溃」
    或「扰动未生效」的假绿；`A-5` 清缓存扰动改 200ms 间歇窗口以兼容
    Windows 子进程语法检查耗时
  - CI 升级 `actions/checkout@v5` 与 `actions/upload-artifact@v6`（原生 Node 24
    运行时，消除 GitHub Actions Node 20 弃用警告）
  - 清除测试子进程中的裸 `php` 命令、`-r` 单引号传码与 `2>/dev/null`
    （统一 `TestKit::runScriptFile` / `lintFile`，使用 `PHP_BINARY` 与
    临时 stderr 文件）；收敛 `TestKit::isWindows()`，修复 PHP 5.6–7.1 下
    `PHP_OS_FAMILY` 未定义常量 Notice；移除零调用方的 `platform_guard.php`
- **组件与嵌入表达力补齐**（`plugins/component.php` / `plugins/template-inheritance.php`）：
  - `component` / `embed` 新增 `with=[...]` 表达式传参（复用内核 `template`
    同一语法与沙箱/策略校验器，支持数组/对象/表达式；原有 `k="v"` 字面
    属性保留并覆盖 `with` 同名键，`name`/`key`/`with`/`only` 保留字不注入）
  - `embed` / `component` 可直接覆盖无 `extends` 骨架中的 `block` 标记，
    且消费方体内直写 `block` 与 `slot` 同权注入；注入内容中的
    `<!--{parent}-->` 由骨架落点替换为同名 `block`/`slot` 默认内容
    （未调用 `parent` 时默认内容保持惰性跳过；`extends` 继承链与直接渲染/
    漏写 `extends` 时 `block` 不输出内容的既有行为完全不变；编译期统一
    组合模型留待后续大版本评估）
- **不可达死代码清理**：移除旧正则流水线残留的 `processSingleTestDirective`、
  `Zpte::mkdir` 的 PHP 4 分支及 `compileViaTokensCore` 的 `$tokens = null`
  兜底（两处调用均显式传入 token 流）
- **测试覆盖与正确性深化**：Template.php PCOV 行覆盖率 72.48% → 77.25%
  （38 个套件子进程接入统一采集钩子、并发 worker 接入采集、修复
  `MutationGapTest` V26/V53 空转测试、补 ICU 畸形分支诊断与插件指令注册防护回归锁）

## v1.21.0（2026-12-13）

**反转结构批**——一切核心是 Zpte：真身搬家进 Zpte 系，`Zandy_Template` 系变
compat 区纯别名（结构上随时可整体删除），兼容期双名等同使用。

- **真身搬家**：`Zandy_Template` 静态实现（约 11280 行）并入 `Zpte`——`Zpte`
  成真静态类，门面 32 个转发方法与 `__callStatic` 兜底转发删除；
  `Zandy_Template_Engine`/`Error` → `ZpteEngine`/`ZpteError` 真身；
  新增 `ZpteSandboxPolicy`/`ZpteRuntimeException` 短名真身（此前无短名）
- **compat 区**（Template.php 尾部 `[COMPAT-BEGIN/END]` 单一区块）：class_alias ×5 +
  `ZANDY_TEMPLATE_*` 常量镜像 ×9 + 旧标记镜像 1——无条件注册、零弃用通知
  （兼容期旧名一等公民），移除时机另行公告；**删除该区块即完成清理**
- **文件级自守卫**（口径：守卫为引擎自己正常工作，非让位宿主）：整个文件体
  收进 `ZPTE_LOADED` 条件壳——双重 include 整块跳过（PHP ≤7.3 类声明
  编译期提前绑定会在重 include 时 fatal，早退守卫防不住，条件壳根治）
  + 撞名指纹受控 die（`ZPTE_ENGINE_ID` 挂真身类，
  宿主撞真身名受控报错改名、撞旧名 class_alias 警告宿主保留自己的类）；
  既有 class_exists 条件注册全部移除；`Engine` 便捷别名废弃（用 `ZpteEngine`）
- **常量反转**：`ZPTE_*` 九常量（CACHE_MOD×4/DELIMITER×4/COMPILER_VERSION）
  为真身；`ZANDY_TEMPLATE_*` 经 compat 镜像同值
- **发射物翻名 + cache-key 世代 bump**（1797081600 → 1797167716）：include
  产物实现调用/die 守卫/fragment-cache helper/debug-bar 生成串全部翻 Zpte*，
  旧产物缓存键隔离、首渲染自愈
- **A1 双名等价验收**：新增 DualNameEquivalenceTest（335 断言：public static
  反射枚举双名可调/实例真身指向/is_a 五对/常量镜像同值/engine 与 catch 等价/
  双重 include/撞名双态子进程实证；compat 缺席自动跳过旧名侧）
- **A2 剥层演练常态化**：新增 scripts/check-compat-removal.sh（副本剥 compat
  区跑全量套件）+ CI job compat-removal-rehearsal（php:8.3-cli 单版本）——
  「随时可删」每个 push 机械证明一次
- **C 批文档**：api 双语真名翻转 + 引言/委托章按反转事实重写；docs 全系 +
  README 双语 + skills + plugins/examples/scripts 注释与调用裸名清零
  （白名单：compat 区/品牌句/历史沿革/bump 痕迹/版本历史行/兼容章自述）；
  README 双语标题翻 ZPTE；composer.json 描述 ZPTE 优先
- **宿主可见变化**：运行时日志前缀翻 `Zpte …`；debug-bar 显示串翻
  `Zpte（编译器…）`；`Engine` 别名移除；PHP4 风格方法 `Zandy_Template()`
  移除；cache-key bump 后旧产物首渲染自愈（输出逐字节不变）；
  宿主预定义保留标记 `ZPTE_LOADED` → 受控拒载（防静默半加载）；
  v1.20.x 时代旧类名序列化载荷经 compat 别名正常反序列化
- **D2**：pgtest 草稿目录已不存在（前批清理覆盖，无遗留）

## v1.20.7（2026-12-13）

- **示例与教学文档迁移至 `Zpte::`**：examples 两个插件演示（38 处）与
  usage/cookbook/extensions/security/performance/syntax/cheatsheet 七个
  教学页（约 92 处）的静态调用全部改写 `Zpte::`（经门面 `__callStatic`
  全量转发，行为等价）；api.md 引言改为「ZPTE 模板引擎」；清除
  examples/cachezptec/ 误提交的编译缓存产物
- **短别名表述修正**：api.md / api.en.md / README（中英）/ Template.php 注释中
  「Zpte = Zandy_Template_Engine 短别名」的混写表述已修正——`ZpteEngine`
  才是引擎实例类别名；`Zpte` 为独立的静态门面类（显式转发常用入口 +
  `__callStatic` 全量兜底转发 `Zandy_Template`）
- **CHANGELOG 段位校正 + 版本矩阵补行**：v1.20.6 定版（2026-12-13，tag 实际
  发布日）+ 错误级别内联条目归位（1944b8a 在 tag 内）；docs/versions.md/.en
  v1.20.5 定版补记 + v1.20.6 行（tag 已发布 2026-12-13）；llms-full.txt
  重新生成

## v1.20.6（2026-12-13）

- **受限运行时语法检查降级开关**：新增 siteConf `tpl_skip_exec_lint`——声明后
  `check_syntax` 跳过 `php -l`（exec）档、直接走 eval 兜底。修复 php-wasm 等
  exec 不可用环境（exec 函数存在但调用即抛 popen/proc_open 不支持异常，且
  异常穿透 JS 桥导致 wasm 请求挂起永不返回）下编译悬挂的问题；组件渲染
  （`Zpte::engine` 实例 overlay 以实例配置合并覆盖 siteConf）经 component 插件
  向实例配置显式继承宿主声明；opcache_get_status 不可信的 SAPI 以 compile_file
  实际结果为准（成功即采用，失败清态降级 exec 档）

- **eval 探针内联**：`check_syntax_with_eval` 原 require 的
  `Template_parse_error_70/56.php` 探针内联进 `Template.php`（两个探针
  文件随之移除）——eval 兜底不再依赖随包探针文件，纯 `Template.php`
  单文件交付场景（php-wasm playground，PHP ≥ 8.4）同样可用

- **错误级别配置内联**：set_error_handler 的错误级别改为
  `PHP_VERSION_ID >= 80400 ? E_ALL : E_ALL ^ constant('E_STRICT')`——
  消除 `Template_error_reporting.php` 依赖（文件随之移除；constant()
  字符串运行时取值，8.4+ 编译期零已废弃常量解析）。修复 PHP < 8.4
  纯单文件交付每次渲染缺该文件 fatal 的问题

- **Zpte 静态门面全量可达**：`Zpte` 门面补 `__callStatic` 全量转发
  `Zandy_Template`（与引擎 `__callStatic` 同构）——插件/宿主所需的全部
  引擎静态 28 个方法经 `Zpte::` 全部可达（此前显式转发 32 个之外，
  插件所需的 18 个方法不可达；另 debug-bar 引用的类常量
  ZPTE_EXTENSION_PROTOCOL_VERSION 不经 __callStatic，仍走
  `Zandy_Template::`）
- **ZPTE 短名常量别名**：`ZPTE_CACHE_MOD_*`（×4）/`ZPTE_DELIMITER_*`（×4）/
  `ZPTE_COMPILER_VERSION` 九个常量以 defined 守卫镜像 `ZANDY_TEMPLATE_*`
  同值——常量面与类别名（Zpte/ZpteError）同哲学：宿主已定义同名时让位
- **文档修正**：api.md「短别名」段此前将 `Zpte` 与 `ZpteEngine` 混写——
  已改为准确表述（`ZpteEngine` = 引擎实例类别名；`Zpte` = 独立静态门面类）

## v1.20.5（2026-12-12）

- **Zpte 门面补 `setValidationEnabled` 转发**（转发数达 32）——框架桥 /
  缓存适配迁移至 `Zpte` 门面所需能力至此齐备（LSP/CLI 因需兼容任意版本
  引擎，保留 `Zandy_Template` 真实类名）；本批所需的 `Zpte::` 能力已齐
- docs：静态 API 退役时间线补"生态迁移批"一行

## v1.20.4（2026-12-12）

- **文档纠错：产物四形态性能口径**——v1.20.3 文档误将 12-09 失效环境矩阵
  （与其自身 headline 矛盾、环境间无区分、不可复现）当作"窗口差异未复现"
  的依据。据基准仓 `results/2026-12-11-macos-php8.6-v1.20.3` 发布级测量
  据实修正：**稳态（opcache 开启）四形态持平**（200KB text-page
  0.06–0.08ms）；**opcache 关闭或部署后 2s 保护窗仍有形态差异**——CLI
  quote 0.46 / heredoc 0.84–0.92 / nowdoc 0.65–0.67 / native 0.35–0.39ms
  （native 较 heredoc -54%/-62%；FPM 同向，prot2 的 native 0.72 为离群值），
  与 v1.19.0 快照同向；performance/syntax/usage/versions 中英统一
- 删除失效的 12-09 环境矩阵引用（"未复现"结论的失效依据）；基准数据出处
  改为 12-11 发布级测量环境矩阵 + 12-06 历史快照（其 prot2 逐形态数据见
  基准仓 README 环境矩阵）
- api 守卫说明精确化：`$_zte_loop` 为历史名（v1.20.1 移除，仅审计分类
  豁免、运行时不再生成）
- test：CoverageBlindSpotTest 补旧名豁免的 off态未转义 类型断言（18 通过）
- test：TokenCompileTest 性能门 CI 分档（<7.1 门 CI 环境由 2500 上浮至
  6000——CI runner 慢机带宽，观测 1497–4207ms；灾难级退化超线性、CI 上
  预计 ≥1.4 万 ms 量级，分档不削弱灾难判定）
- v1.20.0 历史条目的 -57% 补"部署窗口径"注解（稳态四形态持平）
- 渲染输出与引擎行为与 v1.20.3 一致（本版为纯文档/测试补丁）

## v1.20.3（2026-12-11）

- **循环空态分支 continue/break 编译期诊断**：精确形态的 `continue`/`break`
  （body 与指令名相同）在无任何指令级可执行上下文时编译报错——按"最近可执行
  上下文"判定：全部循环都已进入空态分支（else，产物在循环外）且无活跃 switch
  才报；内层 else 作用于外层未进 else 的循环、switch 主体内均合法。
  `continue N`/`break N` 按字面保留契约不诊断；插件或 `php` 块发射的循环或
  switch 不参与判定
- 文档：loop.md / loop.en.md 补充 else 分支跳出限制的精确边界（精确形态、
  带层数写法、外层循环与外层 switch 的合法情形）；syntax.md / syntax.en.md
  同步循环 else 语义说明
- 回归测试：ForeachElseNestingTest 新增确定性用例（9 条断言：else + continue/break、
  loop-else / for-else、双层 else 诊断、循环体/嵌套/switch/continue 2 不误报）
- fuzz 战役扩大：token 池补 v1.19/v1.20 新语法；heavy 循环嵌套深度限 15
  （防指数爆炸误报 hang）；`{|func}` 的 `Call to undefined function` 归入预期
  （仅样本含 `{|` 时豁免，不掩盖引擎自身产物误调）
- **examples 全面实例化**：33 个示例由 `$GLOBALS['siteConf']` + 静态门面迁移到
  `Zpte::engine()` 实例模式；渲染调用参数按实例签名重排
  （`outString(tpl, vars, force)` / `out(tpl, vars, force, mod)` 等），消除
  静态/实例签名错位导致的显式变量丢失；`zpte_clear_cache_by_tag` 显式传
  cacheDir；README API 示范同步
- 示例模板与脚本补齐模板所需变量（`basic.htm` 的 title/user/items、loop 对象
  模拟数据等），创建缺失的 `templates/tools/helper.php`：40 个示例全部 exit 0
  且**零 PHP 告警**（含 3 个模板共 42 处 `$_zte_loop` → `$_zpte_loop` 修正：40 处变量引用 + 2 处章节标题）
- **插件示例重写**：plugin_demo / plugin_advanced_demo 的指令处理器由硬编码
  heredoc 标记改为 `staticIslandClose` / `staticIslandOpen` 契约（四产物形态
  自适应），修正显式变量插值；40 个示例全部可运行
- 文档：循环产物变量旧名 `$_zte_loop` 的表述更正（v1.20.1 已移除，原"保留
  兼容别名"表述过时）；usage / performance 中英的产物四形态列表修正（重复项
  与括号失衡）
- 渲染输出与 v1.20.2 一致（本版为编译期诊断、文档与示例批次）

## v1.20.2（2026-12-10）

- **clearCache 编译产物缓存清理 API**（双门面）：`Zpte::clearCache($cacheDir = '', $tplFileName = '')`
  ——清 cacheDir/zptec 编译产物子树（部署/开发全量重编译运维入口，与片段
  缓存清理 zpte_clear_cache_by_tag 互补）；第二参数可按模板名单清
- 示例修复：loop_complete_demo 的 PHP 8.1+ Deprecated 警告（ArrayAccess
  方法补 #[\ReturnTypeWillChange]，5.6/7.x 为注释无害）+ clearCache 调用
  由守卫死代码转正式
- ci：fuzz job 检出目录名通配（archive 顶层目录名带 -<sha> 后缀）
- 附记：交错链式 is 测试（`$a is array and is not empty and $b is not null`）
  经实证已完整支持（isTokenScanBody token 化早已落地）

## v1.20.1（2026-12-09）

- **双门面补齐**：`Zpte` 显式转发渲染/配置/包含栈等 21 个静态方法——
  `Zpte::` 与 `Zandy_Template::` 双门面均可正常工作（examples 40 个示例
  已全面切到 `Zpte::`）
- **兼容层到期移除**（均零影响/版本适配机制内）：
  - `$_zte_loop` 产物变量旧名（世代戳 + 片段缓存世代感知保证产物与引擎
    同版本，无新旧产物混合场景；模板请用 `$_zpte_loop`）
  - `ZTE_EXTENSION_PROTOCOL_VERSION` 常量（无消费方；
    `ZPTE_EXTENSION_PROTOCOL_VERSION` 在用）
  - validate 输出的 `legacy_code` 历史码字段（原声明一个 minor 周期已
    到期；消费方按 `code`（ZPTE1xx）匹配）
- skills 文档类名对齐 Zpte 门面；文档一致性批次（syntax 点语法节中英 /
  英文升级指南 upgrading.en.md / skills 补 offset 与点语法陷阱）
- CI 配置与忽略规则清理
- 渲染逻辑与产物输出与 v1.20.0 一致（除上述兼容层移除）

## v1.20.0（2026-12-09）——默认产物形态 quote（并发 +96%）/ ICU offset / 点语法诊断 / 渲染热路径批次 / ZPTE 正名扫尾 / 安全治理

### 模板头部指纹 TTL 缓存（并发批次 option A，多轮独立复核后实施）

- `isCompiledCacheStale` 的 M16/D-02 memo 键含「模板头 4KB 的 md5」——
  键含内容则查表前必须先算，memo 永远救不了这次读（实测 12.6µs/渲染，
  全链占比 ~21%）。本批为该计算加 **1s 固定窗 TTL + 元数据快路径**：
  mtime/size/ctime 与缓存一致 → TTL 内复用指纹不重读文件；任一元数据
  变化 → 立即重算（常规改写检出零延迟）；
- **登记窗口**：同 ctime 秒 + 同 size + mtime 保持的改写检出延迟 ≤1s
  （TTL 到期下一次渲染即检出；CI 2317 类跨模板串扰不重开——键前缀
  含产物路径，跨模板不可能碰撞）；
- 实测（多轮独立复核修正口径，worker opcache on）：单 worker aged
  56 → 39µs（−30%）；并发 6 worker aged strict 92.8K/s（P1 基线
  64.5-69.8K 上叠加，反事实预估 +37~67% 区间内）；
- **P1（默认形态切 quote）收益口径修正**：多轮独立复核发现并发探针
  worker 缺 opcache 透传——早前「并发 +96%」为 opcache-off 编译成本
  假象。修正口径（worker opcache on）：四形态渲染执行持平（±5%），
  ZPTE 并发 64-98K/s 领先竞对一 1.15-1.25×。P1 保留依据改为：产物
  体积 -32%（103 vs 151KB）+ 编译快 ~2.1× + 纯 PHP 产物为后续优化基座；
- 并发探针修复：worker 透传 opcache 参数 + `opcache_get_status` 断言
  拒绝无 opcache 出数（防同类测量事故）。

### 默认产物形态 heredoc → quote（v1.20.0）

- `tpl_product_syntax` **默认值 heredoc → quote**（echo 参数累加器，
  纯 PHP 产物零模式切换；siteConf 现可显式选 heredoc——此前该值仅
  env 可达）；heredoc/nowdoc/native 保留可选；
- **收益口径（多轮独立复核修正）**：并发/单 worker 渲染执行四形态持平
  （±5%，worker opcache on 正确口径）——早前「并发 +96%/单 worker
  2.2×」为 opcache-off 编译成本假象（探针缺陷，已修）。quote 的真实
  收益：**产物体积 -32%（103 vs 151KB）+ 编译快 ~2.1×（219 vs
  466µs）**，且纯 PHP 形态为后续优化基座；
- 渲染输出逐字节不变（四形态输出一致性既有断言锁定）；产物字节变化
  由编译器世代戳 bump 承担（升级全量重编译一次，预期语义非回归）；
- 依据：并发跨引擎对比（修正口径 ZPTE 并发 64-98K/s 领先竞对一
  1.15-1.25×，四形态持平）+ 四形态并发实测；
  docs/specs/2026-12-08-concurrent-codegen-design.md v4。

### 渲染热路径批次：G1 路径串 memo + G2 `tpl_freshness_mode`（opt-in fast）

- **G1 路径串 memo**：buildCacheArtifactPath 的确定性构造（host 段
  拼接/normalize/前缀校验/validatePathInBase/字符净化/缓存键 md5）
  只在 memo 未命中时执行；每渲染保留 isCachePathSafe（TOCTOU 防线）、
  mkdir+is_dir 自愈（15173d2 锁）、file_exists——防线零削减；
  memo 键含 host 分段实时值（tpl_cache_host_whitelist 中途变更下次
  渲染即生效）；
- **G2 `tpl_freshness_mode=fast`（opt-in，默认 strict 逐字不动）**：
  非 tie（D-02）指纹键去掉 4KB 头部 md5（aged 生产形态省 ~7µs Linux /
  ~14µs macOS），改纯元数据键（`'|d02f|'` 标记隔离）；mtime 保持型
  改写靠 ctime 变化检出（键变 → 全验）；已登记窗口：同 ctime 秒同
  size 的 mtime 保持改写（fast 专属）；**Windows 自动回落 strict**
  （filectime 为创建时间）；tie 分支（M16/CI 2317 修复）不适用本开关；
- **aged 变体实测**（dev 引擎，text-page 200KB，300 轮中位）：
  strict→fast：macOS 79.3-81.2 → 66.4-66.7µs（−17%）、Linux 容器
  89.8-90.6 → 82.4-83.5µs（−8%）；三场景 md5 与发布基线逐字节一致；
- 新增回归套件 HotPathPerfBatchTest（20 断言）；设计稿与竞对调研：
  docs/specs/2026-12-08-render-hotpath-perf-design.md；
- 新增并发压测门禁 ConcurrencyStressTest（6 worker 进程 × 部署改写
  mtime 保持扰动 × 清缓存扰动，strict+fast 各 8s/次 push）：多轮累计
  **约 400 万次并发渲染零错字节**（含清缓存竞态响亮 halt 对照——
  宁停不错为文档契约，v1.19.0 行为一致）。

### outCache 热路径：配置签名/主机标签单次取值（微优化）

- `compileConfigSignature`/`currentHostTag` 此前在单次 outCache 调用内
  被计算两次（memoKey + buildCacheArtifactPath 缓存键）——两处之间
  无用户代码可改变配置，取值恒等；改为 memoKey 处算一次向下传参
  （buildCacheArtifactPath 新增 `$hostTag`/`$configSig` 参数，私有方法）；
- 渲染开销分解 spike 实测（CLI/FPM 多轮独立复核）每渲染省 ~1µs
  （Linux 0.92+0.12，macOS 0.67+0.12），语义零变化；
- 产物缓存键的字符串形态不变（同样的 substr(md5)/md5 盐结构）——
  升级本版本**不会**引起全站缓存重编译。

### 引擎版本进缓存键 + 产物头 ZPTE 正名（世代戳隔离）

- 采用既有 `ZANDY_TEMPLATE_COMPILER_VERSION` 世代戳机制（时间戳值，
  缓存文件名 md5 盐组成部分），本批 bump：1796498478 → 1796663735
  ——**升级本版本全站缓存首次访问重编译一次**（预期语义非回归）；
  世代戳变更使产物头正名得以安全落地（旧产物不会被新引擎读取）；
- 产物头 `ZTE-TPL-NAME/MD5` → `ZPTE-TPL-NAME/MD5` 全链正名（发射/
  读取/新鲜度判定/诊断定位 19 处；删除路径按产物文件名形态校验，
  新旧产物天然兼容）；
### fuzz 稳健性战役（10,000 样本）——2 真缺陷修复 + 工具入库

- fuzz 工具 `test/fuzz.php`：五大变异策略（token 重组/定界符内畸形
  载荷/深嵌套+1MB token/伪造定界符/随机字节流）、子进程隔离、seed
  确定性重放、发现自动最小化；两批战役 10,000 样本零崩溃零 OOM；
- **D-1** include/include_once 动态路径产物未校验表达式（动态分支漏
  `assertExpressionSyntax`——`{include $a b c}` 曾直通产物致 PHP
  Parse error 致命）——现编译期 halt 诊断，合法动态 include 回归无损；
- **D-3** when 插件校验器大小写敏感比较（正则 /si 不敏感、比较敏感
  ——`WHEN`/`END-WHEN` 大写落空全部配对分支）——指令名 strtolower
  归一；
- 非缺陷核验留档：深嵌套产物超 PHP 解析器内存上限（纯 PHP 基线同
  败）、php 指令原生透传按设计、渲染期无界循环属模板自身语义。

### ZPTE 正名扫尾（内部命名全量，兼容层按计划保留）

- `ZTE_SUPERGLOBAL_PATTERN` → `ZPTE_SUPERGLOBAL_PATTERN`（新名规范 +
  旧名 const 兼容别名，与扩展协议常量同款形态）；
- audit() 守卫口径双名（原仅旧名 `$_zte` 判定——新名 `$_zpte_` 非
  loop 形态纳入守卫；loop 元数据双名都按普通审计——A.3 契约）；
- 告警日志文件名 `zte_error_handler.log` → `zpte_error_handler.log`
  （运维可见变化：升级后新告警写新文件名）；
- fragment-cache DEBUG 常量编译期双名补全（原 4 处只认旧名——规范名
  `ZPTE_FRAGMENT_CACHE_DEBUG` 编译期不生效，现任一开启即嵌入统计）；
- 保留不动：`$_zte_loop` 运行时别名、ZTE1xx legacy_code（v1.20 移除
  计划）；`ZTE-TPL-*`→已正名（见上）；`zte_*` 函数族（已合规双名）。

### 独立复核闭环（中 2 + 低 5 全修）

- pagination/nav 手动单插件安装编译期 Fatal（编译期调用
  `zpte_filter_split_top` 未自举）——头部补 function_exists 守卫
  require，单插件手动装实测编译 OK；
- fuzz.php 判定修正：php -l 的 memory exhausted（解析器资源上限，
  纯 PHP 基线同败）独立 `parser_resource` 类别，不再误归产物语法错；
- PluginSystemTest 死代码删除；cookbook 配方 6 重复 define 删行；
- CI 测试日志上传补 Windows runner.temp 路径（原 /tmp 仅 POSIX 语义）；
- isLexicalPathInBase 盘符段大小写归一（Windows `C:` 与 `c:` 同盘；
  其余分量保持大小写敏感从严判定）。

### ICU plural offset:N 子句（TR35，v2 备忘项落地）

- `{$n, plural, offset:N =0 {…} one {…} other {…}}`：类别判定与 =N
  精确档对减去 N 后的值判定（「算上说话者」场景——offset:1 下
  count=1 命中 =0 档），`#` 占位符显示原始 count；N 整数可负；
- select 块出现 offset 编译期诊断（TR35：offset 仅属 plural）；
  非整数 offset 编译期诊断；validate 同一判定路径零误报；
- offset=0（未写）时产物与历史形态逐字节一致（零 BC 影响）；
- IcuPluralTest 新增 offset 组 12 用例（46 → 58 全绿）；
- syntax.md ICU 节 offset 说明（原「v2 非目标」注记移除）。

### 点语法编译期诊断（迁移引导，双路径 8 段同步）

- `{$item.name}` / `{$item.5}`（$变量.裸键名链）识别为点语法形态，
  编译期 halt + 迁移写法指引——历史形态是运行时 Fatal（PHP 8
  Undefined constant）或静默垃圾输出（PHP 7.x/5.6 Warning + assumed
  'name'）；`.5` 为 PHP 词法浮点字面量陷阱（产物 Parse error）；
- 挂载 assertExpressionSyntax（全表达式入口一处生效）+ validate 8 段
  同步（var/if/for/foreach/switch/case/set + dotSyntaxMessages 辅助——
  双路径不漂移，L5 纪律）；
- 零破坏实证：$a.$b 变量连接、$a . $b 带空格连接、1.5 浮点、下标/
  箭头全放行（DotSyntaxDiagTest 23 用例全绿）；
- 完整点语法实现（数组/对象访问语法）经双独立复核（40 条发现：
  沙箱旁路/isset 编译期致命/代码执行面/数字链消歧/15+ 入口/5.6 兼容）
  后止步——评估记录见 docs/research（独立仓）。

### 独立复核后续批次与 CI 根因治理

- **debug-bar 变量快照排除超全局**（V2-09 同族安全治理）：open 模式
  快照含 $_SERVER——print_r 打出全部服务器环境（CI 实证：runner 注入容器 HOSTNAME=任务名，debug-bar 面板直接展示）——
  超全局不进快照；断言精准化为 var_export 引号形态；
- **fingerprintVerified private → public**：热路径批次配套测试的
  ReflectionProperty getValue 在 PHP 7.4-8.0 对非 public 抛异常
  （8.1+ 默认可访问）——docker 13 版本 7 版红暴露，声明改 public；
- **CI fuzz job 两次首跑坑**：缺 CI_SERVER_URL/CI_REPO env（拉空
  URL）+ archive 顶层目录名为仓库名（无 -ref 后缀——解包目录名修正）。

### 文档与配套

- cookbook 双语 8 配方（分页/面包屑/表单回显/i18n/组件化布局/片段
  缓存/空态降级/调试——全部实测后落稿，含宏定义须在 block 内等坑点）；
- cookbook 配方 2 REQUEST_URI CLI 显式模拟（描述与实测输出一致）；
- editor 双语登记 LSP 0.6.0 补全与跳转支持；llms-full 重建；
- examples 运行残留清理（cacheztec 产物）。


### v1.19.1 计划：Windows 跨平台兼容（CI GitHub Windows runner 首跑暴露 24 项）

非 v1.19 回归（Linux/macOS 全绿；Windows job 一直 skipped、
GitHub runner 首次真实执行暴露）。构成（修复时按此清单逐项）：

- 路径分隔符：`\zptec\default\` vs 断言 `/zptec/default/`（P0-4/
  ApiMethods 的路径断言与 glob 探针——`DirectorySeparator` 常量化）
- 行尾：CRLF checkout 致「自写 PHP 文件格式合规」148 个违规
  （合规检查的行尾归一）
- 退出码：Windows 的 halt exit 255 → 实际 1（退出码语义/截断）
- `C:\` 绝对路径的 include 穿越判定（PARSE_OK 应拒）
- V2-10 错误页路径脱敏对 Windows 路径形态的匹配
- Windows 下个别模板渲染返回 NULL（待逐例定位）
- 测试期望的 getcwd 大小写已修（84dbea4）；其余期望值构造需
  逐项跨平台核对


## v1.19.0（2026-12-06）——ICU 复数块 / 组件与槽 / 转义审计 / 集合管道过滤器 / {| 函数输出} / for-else 空态分支 / 产物语法四形态 / 循环按需生成 / ZPTE 正名批

### 四形态产物语法（heredoc / nowdoc / quote / native）

- `tpl_product_syntax` 扩展为四值：`heredoc`（默认，BC 不变）/ `nowdoc` /
  `quote` / `native`（新增）——形态是产物编译策略，四形态渲染输出
  **逐字节一致**；
- quote 形态：静态文本以单引号串发射进 echo 参数累加器（相邻静态 +
  输出表达式合并为单条多参数 echo），指令 PHP 代码岛直发，产物无
  heredoc 状态机——产物体积约 -44%，text-page 渲染实测 0.91 → 0.45ms
  （较 heredoc 形态 -50%）；
- **native 形态（最快）**：静态文本以 PHP 原生内联 HTML 发射（`<?php ?>`
  标签岛外——Zend 将内联 HTML 编译为常量 echo，与同字节引号串 echo
  相比快 ~23%），指令/输出为 PHP 岛；静态文本**零转义**（`$` 与 `'`
  均字面）；含 `<?` 的内容段切出回退 echo 岛（防被当 PHP 开标签），
  岛闭合后首个换行被 PHP 吞噬由发射层补偿——text-page 渲染实测
  0.91 → **0.39ms**（较 heredoc -57%，较 quote 再 -15%；该差距为 opcache
  关闭/部署窗口径，稳态四形态持平——见 docs/performance.md 0.0c）；
- 插件产物处理契约四形态化：`Zandy_Template::staticIslandClose()` /
  `staticIslandOpen()`（quote=闭合/重开单引号串，native=进入/退出 PHP
  岛）——片段缓存（quote 语句级拆分通道 + native 岛包裹通道）、
  component / custom-loop / when / seo / date-format / debug-bar /
  debug-info 已适配；产物级指令参数与过滤器链经
  `unescapeQuoteProductText()` 反转义还原（仅 quote 需要）；
- 测试基建：`ZPTE_PRODUCT_SYNTAX` 环境变量（四值）支持全套件 × 四形态
  矩阵；新增 EmitModelTest（quote 结构）与 ThreeFormConsistencyTest
  （13 场景 × 四形态 × 缓存 MISS/HIT 输出一致，含 `<?` 守护/换行补偿/
  CRLF 专属场景）；
- 顺手修复：nowdoc 产物模式下 `protectNowdocLiteralSegments` 扫描/拼接
  游标混用导致主静态块 `echo <<<'` 前缀丢失（literal + 任意插件即触发）。

### 循环产物按需生成（P3 + for 裸形态）

- `foreach` / `for` 循环的 had 迭代标志、源物化与守卫簿记的**唯一消费者
  是 else 空态判定**——编译期预扫描配对块（按嵌套深度归属），无
  `foreach-else` / `for-else` 的循环发裸形态（PHP 原生 `foreach` 本就
  支持数组与 Traversable）；实测 200KB text-page 编译 1.57 → 0.86ms
  （-45%），渲染输出零变化；
- for 家族同口径（L1 复核）：预扫描与 P3 同一循环，无
  for-else 时 `compileForOpen` 收 `hadVar=null` 发裸 `for(...){`——
  迭代标志不再无条件物化；
- **行为变化**：裸形态对 null / 标量数据源按 PHP 原生行为产生
  `foreach() argument must be of type array|object` 警告（有 else 的
  循环走守卫形态静默走 else）——数据源可能为 null / 标量时加
  `foreach-else` 或 `(array)` 强转（loop.md 已注明）；
- 回归锁：LoopWrapperSlimTest 13 断言（裸形态产物结构 / else 保留完整
  包装 / 嵌套混合深度归属 / 引用遍历 / 渲染零变化）+ StructureMessageGoldenTest
  32 例（P3 物化词法错误延迟——诊断顺序保持）。

### 四形态复验修复（交叉复验 2 高/2 中/3 低）

- **H1**：native 形态模板以换行开头丢首换行——产物头/eval 前缀的
  PHP 闭标签恒吞噬其后第一个换行；编译起始 `$nativeLastClose` 置
  true，nativeEmitHtml 既有换行补偿覆盖首静态段（outString/outHTML
  两路径同愈）；
- **H2**：产物级插件替换（staticIsland 契约 + fragment-cache 标记替换）
  插入的闭标签系统性吞噬后续换行——`staticIslandOpen` native 分支
  与 fragment-cache native 通道的闭标签后无条件补 `\n`（补的被 PHP
  吞噬、原换行保住；when/debug-info/date-format/component/seo/
  custom-loop/fragment-cache 全愈）；
- **M1**：env 钩子 `ZPTE_PRODUCT_SYNTAX` 纳入编译缓存键
  （compileConfigSignature 改用 `productSyntaxMode()` 生效值）——
  env 切换形态旧产物不再静默复用；顺带消除 siteConf 值大小写
  签名噪音（'Quote' 与 'quote' 同键）；
- **M2**：P3 裸 foreach 对 null/标量源新增 PHP 警告——行为变化
  文档化（loop.md 双语 + 本节注明）；
- **L1**：syntax 双语示例旧名改规范名（`zpte_clear_cache_by_tag` /
  `zpte_clear_all_fragment_cache`）；
- **L2**：fragment-cache 生成代码改调 `zpte_fragment_cache_stats`
  （`@deprecated` 旧名转发器保留）；
- **L3**：fragment-cache 外层守卫名实相符（`zpte_fragment_memo_get`——
  外部先定义旧名时 memo 函数不再整块跳过）；
- 测试补盲：ThreeFormConsistencyTest 新增 6 场景（模板换行开头 ×4 /
  插件标签后跟换行 ×2 + fragment-cache 闭合尾随），144 断言四形态
  + native 矩阵全绿。

### PHP 5.6-7.2 兼容修复（CI run 2308：产物 heredoc 闭合行独占 + stat 缓存）

- **根因**：PHP < 7.3 的 heredoc 闭合行必须独占一行（`EOT;` 后不得
  有任何字符）——`getHeredocEnd`/`staticIslandClose` 返回的闭合标记
  无尾部换行，发射段直接拼接代码会产生 `EOT; 代码` 同行（5.6-7.2
  下闭合无效、块未闭合 → unexpected EOF）；v1.18 硬编码发射段自带
  `\r\n`（`EOT;\r\n} }`）故合法，staticIsland 化后丢失；
- **custom-loop**：发射段 `staticIslandClose . " } } "` 改
  `staticIslandClose . "\r\n} } "`（与 v1.18 结构一致）；
- **ICU `#` 段**：`staticEchoStatement` 后拼接 `echo` 前补 `\r\n`
  （闭合行独占）；
- **ComponentPluginTest 5.6 兼容**：undefined function 在 PHP 5.6 是
  E_ERROR（不可捕获，7.0+ 才是 Error）——异常制造改版本分支
  （5.6 用 Exception / 7+ 用 Error），子进程 catch 改双 catch
  （`catch (Exception) {} catch (Throwable) {}`——Throwable 在 5.6
  不存在不匹配）；
- **5.6 stat 缓存**：`file_put_contents` 后 `filemtime`/`filesize`/
  `filectime` 返回写入前陈旧值（7+ 已随写入失效）——
  `ensureCompiledArtifact` 读模板 mtime 前 `clearstatcache(true, $f)`
  （否则「产物比模板新」误判 + M16 memo 键陈旧，同路径连续渲染
  复用旧产物）；
- 验证：docker 5.6 / 7.0 / 7.2 全量全绿，本机 8.6 全量全绿。

### ZPTE 正名批（zte_ → zpte_）

- **46 个公开函数**正名为 `zpte_` 规范名，旧名保留 `zte_` 兼容转发器
  （@deprecated 语义，移除时机另行公告）——text / number / asset / nav /
  pagination / seo / macros / template-inheritance / fragment-cache 全家族；
- **循环信息对象**：规范名 `$_zpte_loop`，旧名 `$_zte_loop` 为兼容别名
  （两名始终指向同一对象，含嵌套 parent 与 include 边界快照恢复）；
- `zte_error_handler` 扩展点：用户自定义旧名处理器优先于引擎默认
  （BC），引擎默认挂 `zpte_error_handler`；
- 内部产物变量 / 运行时状态键直改 `__zpte_` 前缀（编译产物自包含，
  旧缓存产物不受影响）。


### {| 函数输出} 语法 + 时间/常量输出形态弃用

- 新增输出形态 `{|callee[:参数|(参数)]|过滤器[:参数]...}`：`{` 后紧跟 `|` 是零歧义
  标记（与既有 8 种形态前缀互斥，不需要 function_exists 启发式）——
  `{`|getcwd}` → `echo getcwd();`、`{`|date:'Y-m-d'}` → `echo date('Y-m-d');`、
  `{`|trim("  abc  ")}` → `echo trim("  abc  ");`；
- 函数形态：函数名 / 静态方法 `Class::method`（类名可含命名空间、可带前导 `\`）；
- 参数双形态：冒号参数（沿用过滤器参数语法，实参是原生 PHP 实参表——字面量 /
  表达式 / 逗号分隔多实参）与括号参数（函数原生括号原样保留），产物同构；
- 过滤器链：`{`|getcwd|upper|lower}` → `echo strtolower(strtoupper(getcwd()));`
  ——委托 compileFilterMatch（`{$var|filter}` 两条编译路径共用的链式内核），与
  管道形态完全同构（auto_escape / raw / escape / 上下文转义逐条相同）；
- 词法：前缀探测 + 引号感知 / 括号栈平衡扫描（参数字面量里的 `}` 与 `|` 不截断
  标签；未闭合 / 括号失配编译期 halt，validate 同源 ZPTE100 族诊断）；既有 8 种
  输出形态零破坏（定界符矩阵抽样回归）；
- 安全：与 `{echo}` 同一安全门（调用表达式整体经 checkExpressionAllowed——超全局 /
  危险构造 + 策略白名单函数 / 静态调用逐项校验）；沙箱开启但未配置
  tpl_sandbox_policy 时 fail-closed（`{|}` 纯调用面整体拒绝；`{echo}` 在布尔沙箱
  下放行函数调用属历史行为、未改动）；不预检函数 / 类 / 方法存在性；
- 转义语义：无链 ≡ `{echo}`（autoescape 块 / 默认转义上下文内按上下文转义），
  带链 ≡ `{$var|filter}`；audit() 新增「函数直出」类别；
- 弃用（策略②：编译期 addDeprecation 通知 + getDeprecations 收集，键 `output:*`，
  同键每进程一次；当前版本功能保留，下个 MINOR 移除）：`{time}` → `{`|time}`、
  `{now}` → `{`|date:'Y-m-d H:i:s'}`、`{date "格式"}` → `{`|date:'格式'}`、
  `{CONST_NAME}` → `{`|constant:'NAME'}` / `{'NAME'|constant}` /
  `{echo constant('NAME')}`；`{echo}` / `{LANG key}` 保留；核心弃用映射改为按
  去重键索引（`directive:*` / `output:*`）；
- 新增 PipeFuncTest（0z 注册）：裸函数 / 冒号与括号参数 / 静态方法 / 链式 / 与
  {echo} 输出一致 / 转义语义 / 沙箱矩阵 / 弃用通知与功能保留 / 静态文本安全 /
  编译期诊断 / validate / 定界符矩阵抽样 / 词法契约 / 产物语义 / 5.6 产物兼容 /
  审计 / constant 过滤器 / 多参数过滤器；
- 兼容性：`{|` 此前为普通文本，升级后成为语法标记（字面输出请用 literal 块或
  代码栅栏）；编译产物世代号 bump（同模板产物变化，旧键缓存失效）。

### constant 过滤器（内置 28 → 29）

- 新增 `{'PHP_VERSION'|constant}`：过滤器通道的常量输出——语法已符合既有管道
  规则（引号字符串开头，`{"path"|asset}` 先例），无需新词法；可接过滤器链；
- 编译期 codegen 双层语义：字面量 + 编译期已定义 → 内联常量值（var_export，零
  运行时调用）；编译期未定义的字面量 / 动态常量名 `{$name|constant}` / 对象常量
  → 运行时 `constant()` 解析（运行时仍未定义则遵循 PHP 语义：PHP 8+ 抛 Error，
  7.x 及以下告警并输出空；不在编译期拦截）；
  运行时形态的 constant() 调用面经 checkExpressionAllowed（策略白名单口径与
  `{echo constant(…)}` 一致）；
- 与 `{`|constant:'PHP_VERSION'}` 函数通道并存（不同语法入口，互不冲突），与
  `{echo constant('PHP_VERSION')}` 三种写法输出一致；
- skills 双语过滤器计数 29（description / 清单行）+ DocAsTest 断言同步。

### number_format / slice 多参数解析修复

- `{$v|number_format:2,".",","}` 的千分位实参 `","` 被 `explode(',')` 误拆成空串
  → 千分位丢失（输出 `1234.57`）；改用 zpte_filter_split_top（顶层逗号分割，感知
  引号 / 括号），修复后输出 `1,234.57`；`slice` 同款改用（既有形态行为不变）；
- 顺带修复既有 bug：`{$v|number_format:0}` 被 `!empty($params)` 当成无参数
  （字符串 `'0'` 为 empty）→ 回落 2 位小数；改用 `!== ''` 判空后输出 `1,235`。

### for-else 语义修正：循环空态分支（取消弃用）

- `<!--{for-else}-->` 从「循环结束标记」（else 体在循环后无条件输出）修正为
  **循环空态分支**——for 条件初始不满足（零次迭代）时执行 else 体；循环至少迭代
  一次（含首迭代即 `{break}`）不输出 else 体。与 loop-else / foreach-else 三兄弟
  统一；提前跳出用 `<!--{break}-->` / `<!--{continue}-->` 指令或 php 块 `break;`；
- 编译形态与 foreach-else 同款迭代标志：`$had=false; for(…){ $had=true; 循环体 }
  if(!$had){ else 体 }`（compileForOpen 抽取，F-07/F-08 诊断文案逐字不变）；挂靠
  规则不变（必须直接位于 for 内、至多一个，违例仍 ZPTE105）；
- 取消同一未发布版本加上的 for-else 弃用标记（语义已修正，不再是误导形态）；
- 新增 ForElseSemanticsTest（0aa 注册）：空态 / 非空 / 三兄弟一致性 / {break} 与
  {continue} 不属空态 / 嵌套归属 / 取消弃用 / 产物形态 / 挂靠校验 / 普通 for 回归。

### 产物语法开关（tpl_product_syntax：heredoc 默认 / nowdoc 可选）

- 新增配置键 `tpl_product_syntax`：`'heredoc'`（默认——产物运行时输出与
  历史版本逐字节一致，零迁移；literal 段标识符形态有变（`_LIT` 后缀），
  编译缓存随版本自然失效）或 `'nowdoc'`（`echo <<<'EOB'` 字面形态——
  静态文本零转义、含 `$` 的文本产物更可读）；
- **运行时性能两形态完全一致**（nowdoc 是单引号串的多行语法糖；测量
  实证：opcache 命中后 heredoc/nowdoc/单引号串均 ≈0.004ms/291KB）——
  曾基于无 opcache 口径误判「heredoc 慢 70%」险些驱动破坏性重构，
  该测量缺陷与修正记录见 benchmarks/RESULT.md 口径审计节；
- 转义集差异：heredoc 需防插值转义（`\`→`\\` + `$`→`\$`），nowdoc
  零转义（逐字）；插值语义自 v1.14.0 起已退役（`{$var}` 全部经词法
  编译为 echo 语句），nowdoc 无插值损失；
- 缓存键隔离：开关值纳入 compileConfigSignature（H2 机制）——产物
  文件名签名段随值变化，切换后不复用旧形态产物；
- 插件发射收口：component/when/custom-loop/date-format/debug-bar/
  debug-info/seo/fragment-cache 全部改经 `Zandy_Template::
  getHeredocStart/End`（两形态自动跟随；literal 段改用独立
  `_LIT` 后缀标识符——literal 保护与静态块形态不再混淆）；
- 新增 ProductSyntaxTest（7 断言，0y 注册）：双模式输出逐字节一致/
  形态断言/缓存键隔离/组件与片段缓存跨模式/插值退役保真；
- 文档：usage 双语配置键说明（默认/差异/选型/插值注记）。

### ICU MessageFormat 复数块 / 选择块 + plural 词形过滤器

- 新增 ICU 复数块：`{$count, plural, =0 {暂无} one {1 条} other {# 条}}`
  ——数据驱动的内联消息格式化（输出表达式形态），与 `<!--{trans}-->`
  （键查语言包的翻译工作流）互补共存、不合并；
- CLDR 六类别（zero/one/two/few/many/other）判定复用内核
  transPluralCategory（零外部依赖，不引入 intl/MessageFormatter）；
  `=N` 精确档优先于类别；`#` 占位符编译为 count 表达式（可多次出现）；
  locale 经 siteConf `tpl_default_locale` 运行时读取（默认英文式回落）；
- 新增 select 选择块：精确词匹配 + other 兜底（成本低，按任务书授权
  同版带上）；
- 分支文本按普通文本编译（受阶段 13 静态转义同待遇）；autoescape 块内
  `#` 输出走上下文转义；auto_escape 默认转义覆盖 `#` 输出；
- 词法：`{$expr, plural|select, ...}` 前缀探测 + 大括号平衡扫描
  （定界符感知，多字符定界符兼容）——既有 8 种输出形态零破坏
  （{time}/{now}/{date}/{echo}/{const}/{LANG}/var/pipe 全回归）；
- 非目标（v2 备忘）：`offset:`、分支内嵌套模板表达式（`{$var}` 按字面
  输出）、intl 等外部依赖；
- 结构校验：ICU 分支体未闭合给 `ZTE110`（规范码 `ZPTE110`）——
  validate 与编译期 fail-fast 同源；**`other` 分支为必需**（ICU
  MessageFormat 规范 mandatory——Java ICU / formatjs 同口径），缺失时
  编译期与 validate 同源报「缺少必需的 other 分支」（`=N` 精确档不
  替代 other）；分支文本引号内的 `}` 不再提前截断（扫描/分支解析
  引号状态机）；`=N` 选择器必须十进制数字（非法形态编译期拦截）；
- 新增 plural 词形过滤器（`{$noun|plural}`，内置 27 → 28）：英文规则
  （-s/-es/-ies/-ves）+ 高频不规则词表（~50 组）+ 不可数清单（~27 词）；
  仅英文规则（不做 locale 参数化，文档注明）；
- 新增 IcuPluralTest（46 断言，0x 注册）：CLDR 六类别多 locale、`=N`
  优先、`#` 多次替换、select、转义三口径、词法回归（含自定义定界符
  BRACKET 矩阵回归）、5.6 产物兼容；
- 文档：syntax 双语 ICU 章节 + 目录、cheatsheet 双语 i18n 节、内嵌
  测试矩阵 7 条目（DocAsTest 自动执行）、skills 过滤器计数 28。

### 转义审计（validate CLI `--audit`）

- `php scripts/validate.php <目录> --audit`：逐个变量输出点三分类——
  `escaped`（显式 `|escape` 或 autoescape 块内）/ `raw`（显式豁免）/
  `unannotated`（无转义声明）；literal 块/模板注释/代码栅栏内不扫描
  （展示上下文与引擎语义一致）；
- `--audit --json` 输出 `files[].audit` 逐点数组与 `audit_totals` 统计
  （CI 可集成）；退出码不受审计点影响（结构错误仍为 1）；
- 表达式识别与引擎 F-10 同口径（`$`/引号/数字开头），逻辑标签体不误报；
- security.md 新增「未转义输出点审计」节（推荐姿态：新项目
  escape-by-default + 存量项目 `--audit` 盘点）；README 快速开始补
  安全默认样例；
- ValidateCliTest 增至 29 断言（--audit 三分类/排除区/行号/统计/JSON）。

### audit() API 口径修正（引擎方法，与 CLI 互补）

- `Zandy_Template::audit()` 转义来源补 `tpl_default_escape`（原只识别
  `auto_escape`/autoescape 块——default_escape 开启时报告偏保守）；
- 无转义声明的管道（`{$v|upper}`）补报 `off态未转义`（原只标记 `|raw`
  链，漏报此类）；
- `{$_zte_loop->index}` 等循环元数据不再误归「守卫原样」——按普通变量
  审计（其余 `$_zte_*` 引擎内部变量仍归守卫）。

### 管道链切分统一与诊断修正（review L4/L5/A.4）

- **过滤器链统一顶层切分器** `splitFilterChainTop()`（引号 + 括号栈感知）：
  `compileFilterMatch` / `compileFilterPipe` / 阶段 13 诊断三处同口径——
  回调/实参括号内的位运算 `|`（如 `{$v|map:fn($x) => ($x | 2)}`）不再
  被误切为链分隔符（原报「未注册的过滤器: 2)」）；
- `compileFilterPipe` 链匹配从正则改为手写扫描（原链正则参数排除 `|`，
  含括号位或的合法链被误判未注册）；阶段 13 诊断正则改非贪婪 + 只点名
  真正未注册者（历史对 `{$v|nosuch|lower}` 误报 `lower`）；
- **validate 覆盖对齐编译期**（L5）：ICU 块 count 表达式语法 / 分支文法 /
  `=N` 数字校验（`parseIcuBranchesSafe` 非终止变体，编译/validate 同源）、
  `{|...}` 与管道链的过滤器注册校验（注册表为空的 CLI 独立环境跳过——
  注册状态依赖运行环境，不知道则不报）；
- **constant 内联形态默认转义修复**（A.4）：`{'NAME'|constant}` 在
  `tpl_default_escape` 开启时编译期转义字面量（与动态形态 `{$n|constant}`
  行为一致——原内联经产物级通道替换绕过转义管道，XSS 面）；
  autoescape 块内形态产物无块边界可识别，保持例外（常量值来自宿主
  可信源，security.md 注明）；
- `resolveDefaultEscapeCtx()` 转 public（插件边界只读 API，与
  `checkExpressionAllowed` 同类）；
- 升级指南：README 新增「从 v1.18 升级到 v1.19」（for-else 语义迁移 +
  字面 `{|` 包 literal + 弃用形态迁移）；syntax.md 两节（循环 else /
  展示上下文）从「更多信息」提升为顶级章节；ICU 节注明「总是写 other
  分支」（缺少时未匹配静默输出空，合法语法不报错）；
- llms.txt 全量更新（v1.18.0 / 29 过滤器 / ZPTE 码 / 新语法 / 69 套件）。

### 组件与槽（component / slot / embed 一等化）

- 新增组件指令：`<!--{component name="x.htm" k="v"}-->…<!--{/component}-->`
  ——name 为组件模板路径（tplDir 相对，include 同口径），其余引号属性
  为组件标量变量（组件模板作用域可用，仅字符串字面量，沙箱零绕过面）；
- 新增槽指令：`<!--{slot name="x"}-->…<!--{/slot}-->` 双语义——消费方
  体内为槽内容捕获，组件模板内为槽落点（输出注入内容或槽默认值）；
- 新增 `embed` 为 `component` 同义指令；
- 运行时单栈类型标记架构：begin 压 pending 帧、render 弹出转 emit 帧
  压回，slot 按栈顶帧类型路由（嵌套时外层帧不劫持内层路由）；
  渲染经 Zpte 实例 includeTemplate（变量隔离 + 引擎守护同口径）；
- 编译期发射遵守 heredoc 接管契约（EOB 终止/重开数量守恒，
  custom-loop 同构）；handler 不递归 parse（栈式框架契约下 content
  为静态文本形态，二次编译会损坏产物）；
- 缺 name 属性输出诊断注释（渲染不中断）；组件外 slot 误用透传降级；
- 新增 ComponentPluginTest（20 断言：基础/attrs/具名槽/嵌套/三层/LIFO
  配对/embed/误用降级/串行/栈归零/缓存复用/单引号属性/空体默认槽/
  落点惰性/异常陈帧守卫/name 防劫持/裸 slot 周期），run_tests 0w 注册，
  builtin.php 纳入内置加载；
- 非同源交叉复验（只读，两轮）：首轮 8 项
  发现修复 5 项确认 + 3 项二轮跟进——render 双 catch（PHP 7+ Error
  路径栈/ob 复原）、单引号属性解析（preg 未匹配组填空串遮蔽——引号
  形态按含引号组首字符判别）、空体默认槽回退可达、slot 落点默认惰性
  求值（gate/close 门控形态）、name 解析防劫持（词首负向断言含引号
  排除）、begin 陈帧守卫（ob 层快照比对）+ slot 三入口 purge + 显式
  清理 API `zpte_component_stack_reset()`（异常恢复/长驻进程请求边界：
  捕获期异常泄漏 ob 层时自动层比对失效，调用方 catch 后显式清栈）；
  cacheDir 运行时表达式方案复验否决（作用域变量可污染重定向缓存目录，
  突破 H1 路径守护）——撤回，改帧烘焙值 → siteConf 公共 API 回退链
  （siteConf 未配时与引擎主路径同语义 halt，不放宽）。

### 集合管道过滤器（业界通行数据管道）

- 新增 5 个集合过滤器（内置 22 → 27）：`map` / `filter` / `reduce` /
  `sort` / `column`——参数即 PHP 表达式（闭包 PHP 7.4+，函数名字符串
  5.6 兼容），编译期经 checkExpressionAllowed 沙箱复检后直嵌产物
  （**产物零 eval**，V2-06 表达式直通同门）；
- 编译器：集合过滤器整段参数纳入表达式复检（两条编译路径共用门——
  修复生产 token 路径绕过沙箱复检的缺口）；
- `reduce` 顶层逗号括号感知分割（闭包含逗号正确分离初值）；
- `map`/`filter` 关联键保留；`sort` 空参键保留值升序、比较器重建索引；
- 新增 CollectionFiltersTest（16 断言：双形态/键保留/链式/沙箱/产物
  结构零 eval）。

## v1.18.0（2026-12-05）——错误体系现代化 / ZPTE 正名 / 开发工作流

### 错误体系现代化：ZPTE 正名 / 中英目录 / 异常模式

### 错误体系（本批主题）

- **诊断码正名：ZTE1xx → ZPTE1xx**。validateDetailed `code` 字段输出
  规范码 `ZPTE101-107`（变体后缀归一为 3 位族码），新增 `legacy_code`
  字段保留 `ZTE101-107`（一个 minor 周期的兼容字段，消费方按码匹配的
  逻辑迁移后兼容字段保留，移除时机另行公告）。金样守护：zh 文案逐字节不变。
- **错误文案目录化 + 双语**：新增 `tpl_error_lang` 配置（'zh' 默认 |
  'en'；常量 `ZPTE_ERROR_LANG` 同名覆盖；非法值回退 zh）。配置写入走
  `Zandy_Template::setSiteConfValue()` 收敛入口（v1.17.0 访问器，
  替代直写 $GLOBALS）；实例 API 构造参数 `tpl_error_lang` /
  `tpl_error_mode` 等价（Engine 配置叠加机制自动生效）；实例构造后
  亦可单独设置：`$engine->setConfig('tpl_error_lang', 'ja')`（null =
  从实例配置移除）。恢复默认
  使用 `Zandy_Template::clearSiteConfValue($key)`（键移除语义，
  比"写 null"清晰）——ZPTE1xx
  结构诊断族的消息与修复建议经单一目录按语言渲染（15 条消息 ×2 语言 +
  8 条建议 ×2 语言）。validate() 旧契约（消息字符串列表）保持，语言随
  配置。其余 halt 文案维持中文原文，目录增量收录。
- **异常模式（opt-in）**：新增 `tpl_error_mode` 配置（'halt' 默认 |
  'exception'；常量 `ZPTE_ERROR_MODE`）——exception 模式下结构诊断改抛
  `Zandy_Template_Error`（携带 zpteCode/legacyCode/templateLine/
  suggestion/snippet），进程内可捕获——halt/exit 时代的编译错误测试必须
  走子进程，异常模式让错误处理回归 PHP 异常体系（对齐主流模板引擎；
  默认行为逐字不变；默认值调整另行评估公告）。
- **品牌短别名**：`Zpte`（= `Zandy_Template_Engine`）/ `ZpteError`
  （= `Zandy_Template_Error`）——`new Zpte(array(...))` 即实例 API，
  class_alias 双向成立；用户自定义同名类时引擎让位。
- **公共 API 正名（别名兼容）**：`ZPTE_EXTENSION_PROTOCOL_VERSION`
  规范常量（旧 `ZTE_EXTENSION_PROTOCOL_VERSION` 等值保留）；
  `zpte_fragment_cache_stats` / `zpte_get_fragment_cache_stats` 规范函数
  （旧 `zte_*` 包装转发，@deprecated 一个 minor 周期）；
  `ZPTE_FRAGMENT_CACHE_DEBUG` 规范门禁（旧常量任一开启即生效）。
- **品牌静态门面**：`Zpte` 类（`Zpte::validate / validateDetailed / audit /
  mapCompiledLine / getLastSourceMap / registerDirective / registerFunction /
  registerValidator / registerErrorMessages` 静态入口 + `Zpte::engine($config)`
  实例工厂）；实例短别名 `ZpteEngine` / `Engine`；`ZpteError` 异常别名。
  门面独立成类（PHP 单类不能同名共存实例/静态方法）。`Engine::` 亦获得
  未定义静态调用转发。
- 结构化诊断内部重构：块栈状态机返回结构化条目 {code,line,params}，
  文案经目录渲染——validateDetailed 的子串启发式分类器随之移除
  （码直读，脆弱性清零）；参数级诊断（ZPTE100 族）暂为 raw 透传
  （目录化增量批次）。
- 新增 `ErrorSystemTest`（23 断言：目录/语言/异常/别名）；金样
  32 例全过（zh 字节保真）；DiagnosticsTest/ValidateCliTest 码迁移。

### 开发工作流与调试体验

#### 新增

- `plugins/debug-bar.php`：可视化调试栏指令 `<!--{debug-bar}-->`——页面底部
  悬浮栏（无 JS，details 原生折叠，严格 CSP 页面可用），分引擎/请求/模板/
  变量快照四段；与 `debug-info` 同款 fail-closed 门禁（`tpl_debug` 总门禁 +
  `tpl_debug_full` 变量段门控 + 敏感键掩码 + 全值 HTML 转义）。
- `scripts/dev-server.php`：本地开发服务器——单文件双形态（CLI 拉起
  `php -S` + router 复用）：静态文件直出 / 模板渲染（`?tpl=` 临时切换）/
  热刷新探针（模板树指纹轮询，变更自动 reload）/ 独立错误页（转义）。
  模板名白名单（realpath 越界拒绝）；默认绑定 127.0.0.1。
- `scripts/check-versions.php`：版本矩阵核对——docs/versions.md 与本机各仓
  tag 一致性（报告模式默认 / `--strict` 发版门禁）。
- 跨平台矩阵收口：`run_tests.sh` 新增 `run_test_posix` 平台守卫（Windows
  按 SKIP 计 fork 系并发 / symlink 套件），CI 跨平台 job 移除
  `continue-on-error` 转为 blocking——矩阵红灯 = 真实 Windows 回归。
- debug-bar 接入片段缓存统计：`zte_get_fragment_cache_stats` 就绪时展示
  命中/未命中/跳过、命中率与热点键（插件未加载零输出降级）。
- 新增 `scripts/coverage.php`：测试覆盖率采集——PCOV 零依赖方案
  （原生 start/stop/collect，子进程 prepend+shutdown 采集——套件以
  exit() 收尾时 auto_append 不执行），聚合后给可执行行近似 / 覆盖率 /
  未覆盖行区间报告；子进程用例（runPhp）不在采集范围（边界如实标注）。
- 新增 `scripts/map.php`：模板使用图谱 CLI——include/template/extends
  引用边、被引用数、孤儿模板、指令频次；`--format=json|dot`（等号连写
  argv 归一）、`--orphans`；路径解析与引擎同口径（补 .htm + realpath
  越界拒绝）；文件/边键统一 realpath（macOS /var 符号链接一致）。
- examples 补齐：`debug_bar_demo` / `dev_server_demo`（库函数面 +
  真实启动命令）/ `map_demo` / `validate_demo`（好/坏目录双口径）。
- skills 双语补「本地开发工作流」节（validate/map/dev-server/debug-bar）。
- 新增测试：`DebugBarPluginTest`（19 断言）/ `DevServerTest`（18 断言）/
  `CoverageCliTest`（13 断言，无需 pcov）/ `MapCliTest`（13 断言，
  fixtures 含越界/无后缀/引号路径形态）。

## v1.17.1（内部卫生——测试基座 / 路径统一 / 告警治理）

### 测试基座

- 4 个旧套件迁移 TestKit：`CheckSyntaxTest` / `LoopTest` / `PluginSystemTest` /
  `TemplateInheritanceTest`（共 2545 行）——统一断言、`makeRoot` 隔离、
  `summary` / `cleanupRoots`；`LoopTest` 37 处 PHP `assert()`（`zend.assertions=-1`
  时静默失效）改为 `$this->assertTrue`；子进程统一 `PHP_BINARY`。
- 补登记 `IsTestGeneralizationTest`（v1.17.0 is 泛化守护此前未入总跑）。
- 新增 `StaticHygieneTest`：token 级扫描非 ASCII 变量名——修复
  `TransIcuTest` `$want（实际` 与 `watch.php` `$rel（移除` 两处插值吞中文
  （25+ 条 Undefined variable 消失），并防复发。
- 告警治理：全量 PHP 告警 116 → 7 条（剩余为预期：重复注册 3、性能告警 1、
  故意未定义/数组输出 3）。
- 继承套件改临时根，不再写仓库目录；删除 27 个历史测试生成的已跟踪夹具。
- `test/README.md` 按实际 57 套件重写。

### 路径统一与遗留清理

- `isTemplatePathInTplDir` 手写前缀比较 → 复用 `isResolvedPathWithinBase`。
- 新增 public `isRuntimePathWithinBase`，编译产物的动态 include 边界复核改调
  helper（不再内联复制 realpath+strpos）；编译器版本 bump。
- 删除 2006 年注释残留 `#define` ×3；悬空 docblock 归位到
  `resolveDefaultEscapeCtx`；`git-info-mod.sh` 归档到 `scripts/legacy/`。

### 验证

- `test/run_tests.sh`：57 套件全通过；`exhaustive-gate.php 8`：19,607/19,607；
  `CodeStyleTest` 0 违规；安全三套件通过。
- tag 发布时 release workflow 自动重跑穷举门（新增）。


## v1.17.0（诊断单遍融合——编译提速 21% + is 测试泛化 / 默认转义开关）

### B5 诊断单遍融合（编译时间 -21%）


- **结构校验内联编译循环**：`validateBlockStack` 抽取为
  `blockStackStep` 单步状态机（validate API 与编译循环共享同一实现，
  15 条结构消息单一来源）——编译循环逐 token 内联执行 + EOF 未闭合
  检查，词法从两遍变一遍。400KB 模板编译中位：独立会话对照
  **9.4ms→7.4ms（-21.3%）**，同窗口交错 A/B 复测 **-17.3%**
  （8.14ms→6.73ms，双侧 IQR 无重叠）——保守区间 12%~21%；off 路径
  不退化；token 仍零物化（内存峰值形态不变）
- **双入口诊断遍删除 + 死代码清理**：outCache/parse 两链的
  `scanDirectiveStructureGen` 调用删除；死函数与 `$tokensOut` 死参
  清理（tombstone 注明归宿）
### 新特性（is 测试泛化 / 默认转义 / 引号路径 / watch）


- **is 测试泛化**：`convertIsTests` 第 6.0.4 通用兜底通道（字符串
  字面量感知的逐字符扫描）——三类此前 halt 的形态转为合法：比较在
  前（`$o > 1 and $v is empty`）、括号包裹（`($v is empty)`）、交错
  链式（显式/省略混合，台账#6 闭环）。字面量安全显式化
  （`"it is empty"` 不误转）
- **默认输出转义开关**（P0 安全默认值）：`setDefaultEscape('html')`
  / siteConf `tpl_default_escape`——全部输出形态垫底转义（var/echo/
  过滤器链/trans 占位符），`|raw` 逐输出豁免，autoescape 块照常覆盖。
  关闭态（默认）历史产物逐字节一致（BC 零影响）
- **include/template 引号文件名**：`include "helper.php"` 成对引号
  剥离（文档不引号形态照常）；路径安全双层防线不弱化（../ 穿越
  运行期拦截回归锚）
- **watch.php 开发监视 CLI**：mtime+size 快照 diff，新增/修改自动
  重编译、删除清缓存（与 precompile 同族）
- **片段缓存存储委托**：`setFragmentCacheStore` 外部存储钩子契约
  （exists/read/write）——默认文件原子写语义逐字保留，PSR-16 适配
  见 zpte-cache-psr16 桥；进程内 memo 外部存储模式自动旁路
- **trans ICU 完整复数**：trans 指令新增可选 `locale` 属性 + CLDR
  基数类别六档选形（ru 四档/ar 六档/pl 三档/法系 0 含 one），变体
  属性扩容 two/few/many，类别缺失回退 other；无 locale 属性产物
  逐字节一致（BC 零影响）
- **$GLOBALS 演变阶段 A/B/D**：站点配置访问器化——`siteConfValue` /
  `setSiteConfValue` / `setSiteConf`（键级合并），引擎内部 siteConf
  读点收敛至访问器单点（`siteConfRaw` 保留未设置/空数组 isset 二态；
  变量注入五分支、ON_PRODUCT/server_host 错误呈现、withSiteConf 快照
  全部走访问器）；新增 `onProduct()` / `serverHost()` / `globalValue()`
  / `getSiteConf()` / `siteConfRaw()` 公共访问器并入 API 文档；直写
  `$GLOBALS` 兼容通道全保留（宿主/测试零迁移成本）；桥三仓已迁移
  `setSiteConf`；scripts bootstrap 改走访问器（dogfooding）
- **markdown 代码栅栏展示上下文**：行首 ``` / ~~~ 栅栏内指令视为
  展示文本——逐字输出不执行、零结构诊断、继承/越位机制不吞；CRLF
  行尾识别；父模板经继承合并内容同样保护（二道栅栏化幂等）；闭合
  规则同字符且长度≥开启（```` 包 ``` 示例正确配对）；php 代码块/
  literal/模板注释内的栅栏标记不参与识别；输出字节不变（literal
  nowdoc 逐字保真，标签零输出零换行）；内置插件 validator（when/
  custom-loop）与自定义验证器均感知受保护区间第二参；继承链父模板
  经 `displayFenceLiteralize()`（生态公开形态）在读入时同样保护；
  已知边界：栅栏体内含 `/literal` 闭合标记的形态保持原行为（literal
  自嵌套同源限制）；台账#5 销案

### 修复（默认转义联动）


- **防双转义**：legacy pipe-only `auto_escape` 在默认转义激活时
  让位（否则管道输出 htmlspecialchars 套两层）
- **行为契约**（非"零变化"，三点可验证表述）：
  1. 单错误模板：结构消息逐字不变（金样测试 28 例逐字固化守护）
  2. 多错误模板：接受/拒绝集合不变，首错选择可能翻转——三类先后
    变化（差分实证）：词法错误 vs 结构错误、内核检查 vs 结构校验、
    词法错误 vs 内核检查（旧架构词法 halt 天然压过一切，融合后三类
    错误按 token 顺序交错；156 例差分中三类均有实例）
  3. 参数类：修复 v1.16.0 回归（见下），其余保持
- **验证**：全套 1627 断言全绿（原 1546 + 融合前置新增组）/ 穷举
  19,607 / 金样逐字 / 接受集合不变 / 双审产物逐字节等价（on/off ×
  新旧四维 md5 一致）/ 性能基线对照

### 正确性修复

- **is NOT 大小写混用否定反转（预存，非同源补核发现的发布阻断项）**：
  is 测试 token 扫描器的 not 判定漏 strtolower——`IS NOT EMPTY` /
  `Is Not Null` 大小写混用时否定静默丢失（受保护内容反向显示）。
  补核同时击穿差分语料盲区（124 语料全小写——"语义零差异"表述修正
  为"小写语料零差异"）；大小写四态断言入套件。**教训固化：差分
  oracle 语料必须覆盖目标语法的大小写全变体**
- **foreach-else 静态分支空态语义统一（预存语义漂移）**：引用遍历
  （`as &$v` / `as $k => &$v`）与不可拆分表达式走平面产物——空
  Traversable 不走 else（else 挂守卫 if，零迭代不触发），与主路径
  "零次迭代走 else"相反；hadVar 化统一（守卫+foreach 用原始表达式，
  引用写回契约测试锁定，键引用形态一并覆盖）；深嵌套归属双栈机制
  实证正确（台账#4 前提过时销案——真缺陷为本项）；compileDirectiveToken
  foreach-else 死分支删除；深嵌套回归网新套件
- **template with 缺等号编译期显式 halt（预存静默缺陷）**：`with [...]`
  / `with {...}`（无等号）历史静默丢失传参 → 渲染期 Undefined 变量
  （误导诊断）——对齐"错就是错"契约显式 halt（不发明无等号语法糖）；
  with 表达式补 F-08 编译期语法检查（坏表达式指令级诊断，不再静默
  直达产物）；文件名含 with 词形不误伤
- **大写指令形态破损（预存，双审发现）**：lexer 对指令名小写化
  （/si 流水线）但内核 11 处 body 前缀剥离用大小写敏感正则——
  `IF $a`/`ELSEIF`/`FOR`/`FOREACH` 大写 halt「缺少条件表达式」；
  `SET`/`TEMPLATE`/`INCLUDE` 大写**静默穿透**（标签原样漏进产物
  HTML，fail-silent）。修复：前缀正则全部加 /i（小写行为零变化，
  大小写平权由 CaseInsensitiveDirectiveTest 15 例守护，含语义级
  真赋值/真加载断言）
- **validateDetailed 去重分支穿透裸消息（预存，复核发现）**：
  去重命中时 `return $messages` 把未分类的裸字符串数组穿透给调用方
  （API 契约是带 code/level/suggestion/snippet 的结构数组）。修复：
  改为 `continue` 跳过重复继续分类
- **trans count 空表达式编译出非法 PHP（v1.16.0 回归）**：B4 流式
  编译后诊断遍 `$dirs` 缺 `type` 字段致 `scanOneDirectiveParams`
  静默空转（编译路径参数检查失效）——`<!--{trans count=""}-->`
  编译出 `$tvn = ();`（产物 PHP Parse error），v1.15 会编译期 halt。
  修复：trans 编译分支对产物裸表达式加 `assertExpressionSyntax`
  （根因修复，`''/''/' '`语法非法全拦截；比 v1.15 窄正则更强）。
  审计发现，v1.15/HEAD 双向对照复证

### 工具与文档

- `scripts/benchmark.php`：双口径报告（delta/on 用户视角 +
  delta/off 历史对照）；模板大小参数映射修正（历史传 400 实际生成
  1695KB，现在精确到参数值）
- `docs/performance(.en).md` / `llms-full.txt`：校验成本建议更新
  （融合后 15%~21%，生产环境一般无需关闭校验）



- `docs/cheatsheet.md` 语法速查表（新）
- `security(.en).md` 默认转义章节；`syntax(.en).md` autoescape 指针
- `scripts/benchmark.php` 双口径（delta/on + delta/off）；尺寸参数
## v1.16.0（编译模型现代化——流式编译/语法矩阵完备/全局状态治理）

### 破坏性变更

- **契约 v2 实验机制移除**：v1.15.0 发布的 `registerDirective` contract=2
  选项（handler 第一参收分段数组）废弃——切分器 EOB 归属缺陷 + 立项动机
  系误诊（契约 v1 完全可用）。迁移：contract=2 插件 handler 改回字符串
  content 形态；引擎对 contract 选项触发 E_USER_WARNING。详见
  「正确性修复」小节

### B4 流式编译（内存峰值 -33%）
- **词法器生成器化**：`lexTokenStreamGen()`（12 产出点 yield）——token 流
  生成器消费，不物化 token 数组；`lexTokenStream()` 保留为物化包装
  （诊断 API/测试/token 复用路径兼容）
- **诊断/编译双遍流式**：诊断 Gen 一遍（结构校验）+ 编译 Gen 一遍——
  token 零物化（编译内存峰值实测 24.5×→16.4×，590KB 模板省约 3MB）；
  未开启校验时编译单遍词法
- D5 单次词法+数组复用形态退役（时间换内存——编译为部署期一次性成本）；
  B4 v1.15.0 的 offset 生命周期管理随数组形态退役（生成器流天然释放）
- **B4 后续实测与决策**：诊断 Gen 遍成本实测 = 编译时间 29%~35%
  （双规模）——诊断单遍融合登记 v1.17 候选；生产环境关闭校验的建议
  已写入 performance.md（附量化依据）
- compileViaTokensCore 参数兼容数组|生成器（Traversable 统一 foreach）

### 语法维度嵌套矩阵（NestCombMatrixTest + SyntaxDimensionMatrixTest）
- **两两嵌套矩阵 49 组合**（if/foreach/for/loop/autoescape/custom-loop/when
  全块指令两两，各层数据注入；when 插件加载后支持任意嵌套——49 组合
  经独立核实者矩阵实证，历史"仅栈顶合法"系探针未加载插件的误判）
- **三层代表 10 组 / 深度压力 5 组**（if×8/foreach×4/custom-loop×4/loop×5/
  六层混合栈）
- **随机 fuzz 30 轮**（固定种子深度 1-5，零 fatal 零泄漏断言）
- **特例宿主矩阵 7 形态**（switch/php/literal 作为嵌套宿主与内层；
  literal 字面保留契约按原文断言）
- **空白控制×嵌套 6 形态**（字节级期望锁定；含 B4 左修剪越界裁切
  修复的回归哨兵——修复前该组模板直接 halt）
- **template 包含深度×嵌套 3 形态**（循环体内 template 引子模板；
  深链超限/包含环的明确诊断 halt 也是契约）
- **片段缓存 depends/tags×嵌套 4 形态**（cache 宿主/内层 × if/foreach/
  custom-loop + 二次渲染命中一致性）
- **错误形态拦截**（闭合缺失/交错 → 结构校验不静默）
- 含 **include/template 跨文件嵌套、fragment-cache 缓存块交叉（命中两态
  一致）、macro 定义+调用嵌套、set 变量作用域交叉、表达式形态×宿主
  指令矩阵**（SyntaxDimensionMatrixTest 121 断言）

### 全局状态治理（第一阶段）
- **siteConf 读取点统一**：`getSiteConf()` 单入口 + 形态 A（isset 三目
  读取）15 处替换（引擎 11 + fragment-cache 4）；形态 B（存在性判断/
  键级 isset）48 处保留——语义需逐处分析，随静态路径整体治理
- **内部态 $GLOBALS → 静态属性**：片段缓存模板标识（11 处）+ evalError
  捕获态（4 处含 5.6 分支文件）→ public static（@internal）；保留
  user/server_host/ON_PRODUCT（用户配置契约）与 plugins 函数式内部态

### 契约 v2 迁移核实（结论支撑废弃移除决策）
- custom-loop 为唯一消费 content 的 after 内置块级指令插件（探针实验
  逐插件锁定，宁缺毋滥零迁移）；4 组行为探针固化 20 条断言（v1 失效
  机制重现/直拼型安全/边界重写型安全/反置加载顺序健壮）

### 正确性修复（3 项）

- **空白控制左修剪越界裁切（B4 流式编译回归）**：左修剪 `{-` 的
  `rtrim($out)` 会把紧贴静态段前的结构字节（heredoc 开行 marker
  `echo <<<EOB\r\n` 的尾部 `\r\n`）连同文本空白一起裁掉——阶段 13 的
  END marker（`\r\nEOB;`）串匹配随之失配，后续 PHP 段被误当 heredoc
  文本逐 `$` 转义，产物语法坏 → halt。触发形态：指令标签（if/set 等）
  与左修迭代标签之间的静态段被裁空。修复为静态段范围裁切（登记段起点；
  快路径=rtrim 裁切未越界时直接采用，裁穿段边界才走段内精确重裁慢路径），
  结构字节绝不触碰且单次拷贝开销与历史实现持平（首版 substr 前缀拷贝
  与快路径滞留引用两版性能残余均由核实者/本地微基准捕获后收敛——
  1437KB 语料实测优于历史基线）；修复前左修剪在该形态下既不生效又产
  坏产物，修剪×嵌套此前零测试覆盖（盲区盘点 #3 驱动发现）
- **forceRefreshCache 被 M16 同秒平局短路（核实者发现）**：
  `isCompiledCacheStale` 的 M16 同秒平局指纹分支（md5 一致 → return
  false 视为新鲜）先于 forceRefresh 判定执行——同秒内 `outCache(
  force=true)` 被短路为缓存命中，违背 D-06 契约。修复为 force 判定
  前置到一切新鲜度判定之前；修复后连续 force 调用逐次真实重编译
- **契约 v2 实验机制移除（破坏性变更）**：v1.15.0 发布的实验机制
  （contract=2：handler 第一参收文本/PHP 分段数组）废弃移除——v2 切分器
  在 custom-loop×核心块形态存在 EOB 归属缺陷（产坏产物 halt），且立项
  动机系误诊（双家非同源核实者 + 穷举 19,607 组合实证契约 v1 下
  custom-loop × 核心块/输出指令/插件嵌插件全部完全可用，v1 无已知边界）。
  **迁移说明**：contract=2 插件的 handler 改回字符串 content 形态
  （契约 v1）；`registerDirective` 检测到 contract 选项即触发
  E_USER_WARNING（防静默行为变更）；`segmentArtifactContent()`/
  `mixSegmentsToPhp()`/ContractV2Test 一并退役

### 性能与发布门

- **性能基准 CLI 固化**：`scripts/benchmark.php`（编译耗时/渲染耗时/内存
  峰值三基线，CLI 单命令复测）
- **性能阈值按解释器代际分级**（CI PHP 5.6 假阴性治理）：5.6 实测读数带
  Token 408-531ms / D1 绝对 460-1057ms / D1 比例 6.1-8.4×——阈值放宽至
  Token 2500ms / D1 绝对 3000ms / D1 比例 12×（灾难判别力保留：
  O(N×L) 3925ms 与 O(n²) 16× 仍超门被捕获）；7.1+ 阈值不变
- **穷举发布门固化**：`scripts/exhaustive-gate.php`（打 tag 前运行）——
  7 指令 × 深度 1-5 全序列枚举 19,607 模板，8 并行实测 197.5s，
  19607/19607 全通过；常规守卫仍由矩阵 + fuzz 承担


### 测试
- 全套 **1546 断言**（契约 v2 机制移除 -34、新增契约移除 BC 守卫断言 +2）
- 13 PHP 版本 CI 全绿（PHP 5.6 yield/生成器兼容决定性验证）
- **NestCombMatrixTest 补注册进 CI 全套**（嵌套暴力矩阵 45+ 断言纳入守卫）
- **内部态静态属性化补齐**：evalError 的 PHP 5.6 分支文件写侧同步
  （docker 5.6 实测验证）


## v1.14.0 附：正确性阶段 4 详单（M1~M20，发布段落概要的细化）

- **循环语义（M1/M2/M3/M4/M5/M14）**：子模板/片段缓存块内 loop 结束后恢复
  父级 `$_zte_loop`；loop/foreach 数据源表达式只求值一次；Traversable 物化
  改为键值对列表（重复键不再丢元素）；空 Traversable 的 `foreach-else` 与
  `loop-else` 一致；foreach 数据源/loop 格式探测改为引号+括号感知拆分
  （含空格的函数调用、字符串键内的 " as " 不再误切）
- **编译边界（M6/M9/M10/M11/M12）**：空 switch 合法化；首个 case 前的输出/
  指令给出明确诊断；首分支 break-case/break-default 降级为 case/default；
  autoescape 块内显式 `|escape` 不再二次转义；trans/LANG 输出按上下文转义；
  嵌套子模板运行时错误标注真实子模板与行号（产物头 ZTE-TPL-NAME + 按产物
  注册 source map）；UTF-8 BOM 自动剥离，extends 前有文本时明确诊断
- **诊断一致性（M15）**：validate/validateDetailed 报告非法 autoescape 上下文
  与空 trans key/count（与编译期 halt 同类规则）
- **缓存与异常路径（M7/M8/M16/M17）**：嵌套产物损坏可自愈（按异常文件删除
  损坏产物后重试，最多 3 次）；outCache 异常路径 finally 恢复 error handler；
  outHTML eval 异常不泄漏输出缓冲；同秒 mtime 相等时按内容指纹判定新鲜度
  （不再重复编译，同时保证同秒修改仍失效）；outHTML 用 `.md5` 边车文件
- **实例化 API（M18/M19）**：Engine 的 `cacheDir => ''` 视为未配置（不再映射
  为根目录）；`template ... only` 在非沙箱下保留 `$siteConf`
- **行号（M20）**：纯 CR / 混合行尾的指令/运行时行号按 LF/CRLF/CR 统一计数
- **测试**：新增 SemanticsLoopTest（16）/ SemanticsCompileTest（21）/
  SemanticsCacheTest（11）；PerfRegressionTest D1 改用多轮最小值（剔除容器
  调度噪声，O(n²) 仍稳定 ~16×）；全套 974 PASS（本机 8.6）/ 957（docker 5.6）/
  970（docker 7.4）
- **文档**：syntax(.en).md 补充 switch 首分支约束、only 的 siteConf 语义、
  BOM/extends 诊断、autoescape 内 trans/LANG 与 |escape 行为；security(.en).md
  补充 autoescape 块对 LANG/trans 的转义例外

## v1.15.0（架构与质量深化：技术债清理 + 嵌套块修复 + IDE 工具链）

### 架构清理（5 项，架构审计 P0/P2 遗留）
- **outCache 拆分**（P0#12）：7 职责 234 行编排层化为 4 个内聚方法
  （installZteErrorHandler / resolveCacheDirectories / buildCacheArtifactPath /
  ensureCompiledArtifact / compileAndPersistArtifact），公开签名与行为零变化
- **路径边界校验统一**：isCachePathSafe / isTemplatePathInTplDir /
  validatePathInBase 三份 realpath 前缀判定收敛为单一核心
  isResolvedPathWithinBase（各入口前置语义保持；isLexicalPathInBase 职责
  独立保留——词法消解是 realpath 漏判不存在的越界目标的第二道边界）
- **死代码清理**：enforceSandboxPolicy / getEOBPattern / wrapContentWithHeredoc
  三死方法与 ZANDY_TEMPLATE_CACHE_SIMPLE 死常量移除；compileViaTokens
  标注测试专用入口（影子比对依赖）
- **重复代码合并**（P2#26）：halt 文案转义统一 escapeHaltHtml 单一出口
  （26 处收敛，其中 9 处历史缺 ENT_QUOTES 形态由此获得引号转义——安全
  一致性强化）；词法器 6 处行号计数三元模式收敛 lineDelta
- **测试公共基建**：test/lib/TestKit.php（隔离环境/断言/临时目录治理），
  新套件一律使用；存量套件随改随迁

### 正确性修复（3 项）
- **块级插件嵌套**：parsePlugins 块匹配由非贪婪 `(.*?)` 改为栈式配对 +
  迭代分层替换（replaceBlockDirectivesBalanced）——嵌套同名块（如 custom-loop
  套 custom-loop）从「外层错位截断 + 孤立闭合标签残留」（实测
  `AXYXYZ<!--{/custom-loop}-->B`）修复为完整嵌套循环（`AXYYZXYYZB`）；
  由内向外逐层替换保证 heredoc 接管契约 EOB 守恒，handler 契约零变化；
  迭代上限 200 防病态模板
- **契约 v2（混合体分段）**：`registerDirective` 第四参 `$options['contract'] = 2`——
  handler 第一参收文本/PHP 混合体分段（`segmentArtifactContent()` 解析，
  `mixSegmentsToPhp()` 拼接），**嵌套循环体内的 `{$var}` 输出指令完整可用**
  （历史 heredoc 文本化限制解除）；内置 custom-loop 已迁移契约 v2 为样板；
  旧契约零破坏（缺省 v1，`contract=2 + before` 降级告警）；切分器边界
  归属（EOB; 保留在 PHP 段段首）经产物字节级 round-trip 验证
- **模板继承 literal 穿透**：extends/block 预处理加 literal 保护区——
  literal 内的字面 `<!--{block}-->` 不再被收集为可覆盖块、字面
  `<!--{extends}-->` 不再参与继承判定与首行越位误报（与 macros /
  fragment-cache / 插件三路径的保护形态对齐）
- **outHTML/outEval 边界契约澄清**：tplBaseDir 未配置时保持历史放行但
  输出按天去重的 error_log 提示；新增 `tplRequireBaseDir=true` 收紧开关
  （fail-closed，与 outCache 契约对齐）——强制属行为破坏，v2.0 评估默认

### 性能（2 项 + 1 项撤回）
- **loop 产物精简**：迭代元数据 8 条语句派生化（局部 int 计数器，键无关）、
  sizeof 单次调用、临时变量名缩短；产物世代号 bump（旧缓存自动失效重编译）。
  实测：20 loop 块场景产物体积 -3.1%，渲染持平——性能报告预估的 5.5×
  渲染收益未兑现（膨胀主体在产物包装结构，属编译模型层，deferred 登记）
- **outCache 目录解析进程内 memo**：同请求重复渲染跳过 4 次 realpath/stat；
  键含 host 标签与编译配置摘要；isCachePathSafe 纵深防御不 memo 化
  （TOCTOU 防线必须每次执行，符号链接用例锁定）
- **片段缓存 memo 化撤回**：与「清缓存后同请求重渲染」语义冲突（收益场景
  边缘 vs 正确性风险真实），deferred 登记复活条件

### 文档修正（4 项，文档与实现偏差）
- api：registerDirective 使用示例从旧 handler 签名改为现行契约
  （`($content, $params, $context)`），补 `$context` 四键说明
- security：路径验证示例从旧 stripos 包含判定改为现行 realpath+边界前缀判定；
  新增「入口间边界契约差异」章节（outCache 强制 vs outHTML/outEval 放行+提示）
- syntax：cacheDir 键来源澄清（siteConf['cacheDir'] 从未被读取——它是
  Engine 实例便捷键）；片段缓存缓存基目录表述与实现对齐
- usage：登记 3 个零文档配置键——`alarmEmailThrottle`（v1.10.0）/
  `tpl_debug_full`（v1.7.1）/ `tpl_cache_host_whitelist`（v1.14.0）+
  v1.15.0 新增 `tplRequireBaseDir` 与初版即有的 `forceRefreshCache`

### IDE 工具链（LSP 中心架构——业界标准形态，五个新仓库工件）

Zandy PHP Template Engine 的 IDE 支持重构为 **Language Server 单后端**架构（业界标准：VSCode/JetBrains/
Neovim/Zed 全部原生支持 LSP）——语义能力一处实现，全 IDE 共享，零漂移：

- **zpte-language-server 0.2.0**（新仓库，PHP 实现零依赖 stdIO JSON-RPC 2.0）：
  - 七大 LSP 能力：诊断 push（validateDetailed 直传）/补全（指令/过滤器/is 三
    上下文）/悬停/定义跳转/文档大纲/代码折叠/**semanticTokens**（LSP 标准能力，
    定界符感知高亮全 IDE 共享；delta 编码、literal 透传、与 TextMate 叠加）
  - **定界符 configuration 贯通**：initializationOptions.zpte.delimiters——引擎
    v1.14.0 定界符任意可配置特性进入 LSP（校验回退对齐引擎常量守卫）
  - e2e 61 断言（真实 JSON-RPC 帧交互，含自定义定界符第二 server 实例），
    本机 8.6 + docker 5.6 双端全绿
- **zpte-vscode 0.5.0**（LSP client 架构迁移）：诊断/补全/悬停/定义/大纲/折叠/
  semanticTokens 全部改由 vscode-languageclient（官方包）消费 server——扩展
  运行时 2100 行精简至 618 行（删 9 个内联 provider）；server 随扩展打包
  （git archive 确定性导出 + BUILD-INFO 溯源）或 zpte.serverPath 外部指定；
  vsce 真实出包 890KB。自留 VSCode 特有：TextMate 高亮/渲染预览（spawn php
  真实引擎出 Webview）/片段。破坏性变化：VSCode ≥1.91、语义行为绑定 server 版本
- **zpte-zed**（新仓库，E8）：tree-sitter-zpte grammar（38 指令 + 输出 7 形态 +
  is 11 类型结构化 + literal 透传 + 未知指令兜底），corpus 29/29 全过；
  highlights.scm 映射 Zed 标准捕获。Zed 平台高亮兜底（语义走 LSP 配置）
- **zpte-vim**（新仓库，E9）：syntax/ftdetect/indent 三件（Vim 8 传统生态高亮
  兜底；Neovim 主打 nvim-lspconfig 接入 zpte-lsp——README 主打路径）
- 定位说明：**LSP 是 ZPTE IDE 支持的中心**；TextMate/tree-sitter/syntax 为各
  平台高亮兜底（平台技术要求）

### 测试
- 新增套件：NestedBlockPluginTest（11 断言）；TemplateInheritanceTest
  扩 literal 穿透 4 断言；SecurityPathInfoTest 扩 C3 契约 4 断言
- 全套基线 1390 → **1410 断言**；docker PHP 5.6 / 8.6 双端全绿

## v1.14.0（开发者体验 + 深度 bug 清除：安全/性能/正确性）

### 新功能（3 项）
- **运行时错误模板行映射**：`mapCompiledLine()`（产物行→模板行反查）+
  `tpl_error_map` 开关（PHP 7+：outString 异常包装为
  Zandy_Template_RuntimeException，携带模板名/行号/原始异常）
- **validate CLI**（`scripts/validate.php`）：批量结构诊断，退出码 1 作
  CI 闸门；`--json` / `--quiet`
- **格式合规测试**（CodeStyleTest）：PhpStorm 默认风格 CI 守卫

### 安全加固（14 项，两轮审计）
- 表达式检查器重写（token_get_all）：空白/注释/字符串调用/`${...}()`/
  反引号/裸 include·require·eval 六类绕过全部封堵
- 插件参数过策略（when/custom-loop/fragment-cache 的裸拼参数 RCE）
- 路径不可覆盖（outString/outHTML/includeTemplate 的 extract 顺序——
  任意文件写入/删除）；写入删除前 realpath 边界 + 符号链接校验
- 过滤器参数剥离后复检；缓存键纳入编译配置（auto_escape/sandbox/
  policy/strict）+ outHTML 的 tplDir/host
- 片段缓存跨模板键冲突（无文件名 parse 用内容哈希）；沙箱不注入
  siteConf/全局；生产错误页去绝对路径；缓存目录 0755/文件 0644；
  statics 类名+方法名双维校验；模板名 NUL/超长校验

### 性能（4 项缺陷 + 优化）
- 词法器 O(n²) 消除：16000 指令 2339ms → 16.6ms（141×）
- 连续注释 O(n²) 消除：20000 注释 9086ms → 7.1ms（1287×）
- 片段缓存 ≥400 块 PCRE JIT 溢出修复（1000 块 14.9ms 正常渲染）
- 错误日志上限（10MB 轮转 + 尊重 error_reporting）
- convertIsTests 早退（编译 -26%）；词法流共享（校验+编译单次 lex）；
  官方语料 24.3ms → 14.0ms

### 正确性（38 项）
- 循环：父 `$_zte_loop` 保护 / 数据源单次求值 / Traversable 重复键 /
  空 Traversable else / foreach 引号感知 / `as` 误切
- 编译：空 switch / 首 case 前内容诊断 / 首分支 break-case 降级 /
  autoescape 双转义 / trans·LANG 上下文转义（占位符 XSS）/
  BOM 剥离 / extends 前文本诊断
- 缓存：同秒 mtime 内容指纹判定（不重复编译、修改仍失效）/ outHTML
  `.md5` 边车 / 嵌套损坏产物自愈
- 诊断：validate 与编译一致（非法 autoescape 上下文/空 trans key）/
  子模板错误行号（产物头 ZTE-TPL-NAME）/ CR/CRLF 行号统一
- Engine 空 cacheDir 回退；`template only` 非沙箱注入 siteConf
- 前期批次：关键字后 Tab/换行、过滤器 `$` 表达式参数、损坏产物恢复、
  mkdir 竞态、无参插件块、多级继承 leaf block、片段缓存首节点、
  嵌套缓存层级、trans %d、扩展名大小写、`{$$x}` 守卫

### 第四轮深挖修复（fuzz + 并发 + 架构，36 项）

- **fuzz 正确性 10 项**：tplDir 尾斜杠统一 / extends 首行线性判定（正则
  回溯爆炸修复）/ for `$i--` 不再被空白控制吞掉 / 片段缓存确定性
  （去 microtime）/ 过滤器链顶层三元补括号 / 循环外 break·continue 校验 /
  空参开标签明确 halt / 指令与输出表达式编译期语法预检 / 过滤器匹配
  要求 `$`（CSS `color|upper` 不再误编译）
- **并发 9 项**：check_syntax 窗口 503 修复（先 lint 临时文件再 rename）/
  编译中模板改写静默截断（产物 MD5 指纹默认比对）/ 锁超时
  `tpl_lock_timeout`（默认 30s，超时降级+告警）/ 片段缓存读路径容错 /
  outHTML 编译锁 / forceRefresh 锁内合并 / include 产物被删有限重试
  （stat 缓存 clearstatcache 关键修复）/ 包含环检测（`tpl_include_max_depth`
  默认 32）/ 锁降级 error_log
- **架构 P0 9 项**：outHTML/outEval 纳入 tplBaseDir 边界 / seo_jsonld 参数
  过策略 / 插件正则穿透 literal 修复（literal 区域保护）/ HTTP_HOST 白名单
  化（随机 Host 不再建目录）/ 配置 fail-open 严格化（whitelist 空名单/
  未知 mode 明确报错）/ 片段缓存运行时 ob try/finally / validator 每编译
  仅一次（源模板）/ 阶段间全局状态 try/finally 恢复 / 嵌套 parse 静态
  状态保存恢复（前缀隔离不变量）
- **架构 P1 8 项**：Engine 实例 API 补齐 17 个委托方法（静态 35 方法全部
  可用，v2.0 迁移路线打通）/ composer 插件总是启用文档化 / debug-info
  变量 __zte_ 前缀 / Engine::parse 路径规范化 / 缺失 tplDir 明确诊断 /
  outHTML 空目录修复 / check_syntax 真实语义（true/halt）/ 插件重复
  注册 warning

### 大特性：定界符任意可配置（4 常量任意合理组合全语法面工作）
- **词法层三形态消歧**（同位/包含/分离，运行时自动判定）：
  - 同位（LOGIC_LEFT === VAR_LEFT，如 `{ }` 主流花括号风格）：**输出形态
    优先探测**（var/pipe/time/now/date/echo/const/LANG 八正则 \G 锚定），
    命中→输出 token，全不中→逻辑标签；CSS 花括号配平但非指令名非输出
    →静态字面（不误编译）
  - 包含（VAR_LEFT 嵌在 LOGIC_LEFT 尾部，如 `[[{` 含 `{`）：LOGIC 完整
    配对 + body 首词已知指令名→逻辑；否则输出形态回退（`[[{$v}]]` →
    `[[` 静态 + 输出 + `]]` 静态）；未知体→指令字面（插件产物接管契约）
  - 分离（默认 `<!--{ }-->` 与 `{$ }`）：纯位置判定（原语义零变化）
- **常量守卫**：4 个 define 加 `if (!defined())`（允许 require 前覆盖）+
  首次使用校验（空串/NUL halt）；硬编码清零（模板注释 closer/literal
  保护区/loop 表达式右定界符/阶段 13 过滤器检测全部常量派生）
- **定界符矩阵回归**（DelimiterMatrixTest，150 断言）：8 组合 × 17 语法
  电池 + 守卫 5 + 随机组合 fuzz 16（编译/lint/双渲染确定性，固定种子）
- **已知限制**（文档化 syntax.md「定界符配置」）：同形组合要求静态文本
  花括号配平；病态形态默认行为变化（`<!--{$v}-->` 从指令字面变为变量
  输出，常规模板默认产物逐字节不变，世代号已 bump）；插件指令命名避开
  输出形态首词
- 产物世代号 bump：定界符可配置改变同模板产物形态语义（compiler_version
  世代盐使片段缓存自动失效重渲染）

### 测试与验证### 测试与验证
- 新增套件：SecurityHardening(35)/SecurityCore(74)/SecurityPathInfo(24)/
  OutputSafety(15)/RuntimeErrorMap(16)/ValidateCli(15)/PluginDefects(17)/
  CodeStyle(2)/PerfRegression(19)/SemanticsLoop(16)/SemanticsCompile(21)/
  SemanticsCache(11)/Determinism(6)/Diagnostics(21)
- 全套 1231 PASS；docker 5.6/7.4/8.6 全绿
- 文档：api/syntax/security/extensions 中英同步 + llms-full 重新生成


## v1.13.0（诊断深化 + 测试扩充 + 编译确定性）

- **新增：is 测试扩至 11 类型**（C）——callable / scalar（is_callable /
  is_scalar），单式/否定/链式/省略主语组合全覆盖；修复
  processSingleTestDirective 的 funcMap 漏改（单式路径生成空表达式）
- **新增：validateDetailed() 结构化结构诊断**（B）——错误码体系
  ZTE101 未闭合 / ZTE102 多余闭合 / ZTE103 交错嵌套 / ZTE104 分支位置 /
  ZTE105 循环空态挂靠 / ZTE106 switch 子块位置 / ZTE107 重复 default /
  ZTE100 兜底；每条含 code/level/line/message/suggestion/snippet
  （源码片段），IDE 与 CI 可直接消费；分类规则复合特征优先、同消息去重；
  validate() 原接口与消息完全不变（同一分析路径）
- **新增：编译产物确定性化**（D）——heredoc 标识符由编译输入派生、
  编译期临时变量改用序列号：同内容两次编译产物逐字节一致（历史实现
  microtime+rand 每次不同）——可复现构建、产物内容哈希校验、CI 预热
  一致性
- **测试**：新增 DiagnosticsTest（21 断言）+ DeterminismTest（6 断言）
- **文档**：api.md/api.en.md 新增 validate/validateDetailed 章节（补
  既有 validate 未登记缺口）；syntax 中英编译开关表补结构化诊断一行

## v1.12.0（能力扩充：空白控制 / 模板传参 / is 测试扩充 / 按需插件）

- **新增：template with only 隔离模式**——尾部 only 关键字：with=[...] only
  只传 with 不继承调用方上下文；裸 only（无 with）空上下文隔离包含；
  组件化场景（子模板只见显式传入数据）；3 个语法表条目逐字节验证
- **新增：按需插件六件**（plugins/ 目录，不进 builtin 自动加载链，
  用户显式 require_once 按需引入）：
  pagination（page_links 分页链接 HTML：窗口/省略号/上下页）、
  asset（资源版本号 ?v=<mtime> 缓存 busting）、
  text（slug/excerpt/mask，UTF-8 安全零 mbstring 依赖）、
  number（filesize/money/percent）、
  nav（nav_active 前缀命中/query_merge 合并）、
  seo（seo_meta/seo_og 标签组指令 + seo_jsonld 结构化数据）；
  22 个语法表条目逐字节验证（asset 版本号走 expect_pattern 模式断言）
- **测试基建**：DocAsTest harness 扩展 plugins 字段（条目声明按需插件，
  与生产用法一致）+ expect_pattern 模式断言（版本号等不可逐字节预测
  场景）+ chdir 归一仓库根（asset 相对路径断言与 run_tests.sh 的 cd
  行为兼容）
- **文档全量英文化**：syntax/api/usage/security/performance/loop 六份
  *.en.md（与中文版章节逐节对齐）；六份中文文档顶部双语互链；
  docs/README 索引标注英文版；syntax 文档三处修正（字面 \n 笔误/
  宏章节补全/编译开关表语义）


- **新增：is 测试类型扩充 4→9**——int/string/bool/float/numeric（与 PHP
  函数对齐），单式/否定/链式/省略主语组合全形态支持；类型清单收敛为
  单一来源（testTypeNames()——守卫/链式/组合/单格式注册全部拼接自一处，
  终结枚举散落 7 处的漂移风险）；单格式注册循环化（18 条由清单驱动）；
  表达式生成统一映射表驱动（null 的 === 比较为唯一特例）；
  12 个 DocAsTest 语法表条目逐字节验证


- **新增：template with= 传参**（E）——`<!--{template x.htm with=["k"=>"v"]}-->`
  数组表达式注入子模板：上下文继承（with 之外变量照传）+ with 覆盖优先 +
  作用域隔离（独立作用域 include，with 变量不泄漏回调用方）；with 表达式
  直通 PHP 但不得含 `}`（定界符冲突，复杂表达式改用变量传递）；
  运行时支撑 Zandy_Template::includeCompiledWithVars()；DocAsTest harness
  扩展 files 伴随模板机制，4 个语法表条目逐字节验证（基本/覆盖/继承/隔离）


- **新增：空白控制修饰符**（D）——`<!--{-if $a-}-->` 左右修剪标记
  （主流引擎 {%- -%} 的定界符适配版）：左修剪裁标签前静态尾空白、
  右修剪裁标签后静态段前导空白、闭合标签同样支持；左修剪只裁静态尾
  不误裁 heredoc 结构，右修剪由下一静态段消费（紧邻指令自动失效）；
  输出语法 {...} 不支持（与减法歧义）；5 个语法表条目逐字节验证

## v1.13.0 (English) — Diagnostics depth + test expansion + deterministic compilation

- **is-tests extended to 11 types** (C) — callable / scalar
  (is_callable / is_scalar), all forms covered (single/negated/chained/
  omitted-subject); fixed a funcMap omission in processSingleTestDirective
  that produced empty expressions on the single-test path
- **validateDetailed() structured diagnostics** (B) — error codes ZTE101
  unclosed / ZTE102 unexpected close / ZTE103 interleaved nesting / ZTE104
  branch placement / ZTE105 loop empty-state attachment / ZTE106 switch
  child placement / ZTE107 duplicate default / ZTE100 fallback; each entry
  carries code/level/line/message/suggestion/snippet, ready for IDE and CI;
  compound-feature-first classification, message deduplication; validate()
  keeps its original contract and messages (same analysis path)
- **Deterministic compilation artifacts** (D) — heredoc identifiers derived
  from the compile input and temporary variables named by compile sequence:
  identical content compiles to a byte-identical artifact (the legacy
  implementation used microtime+rand) — reproducible builds, artifact
  content-hash verification, consistent CI precompilation
- **Tests**: new DiagnosticsTest (21 assertions) + DeterminismTest (6)
- **Docs**: validate/validateDetailed sections in api.md/api.en.md (filling
  a pre-existing gap for validate); structured-diagnostics row in the
  bilingual syntax compile-switch table

## v1.12.0 (English) — Capability expansion: whitespace control / template params / is-tests / on-demand plugins

- **Added: whitespace control modifiers** — `<!--{-if $a-}-->` trim markers
  (left trim cuts static whitespace before the tag, right trim cuts it after;
  closing tags supported; output syntax `{...}` excluded due to subtraction
  ambiguity); 5 byte-exact syntax-table entries
- **Added: template with= parameter passing** — `<!--{template x.htm with=["k"=>"v"]}-->`
  context inheritance + with-override precedence + scope isolation
  (independent-scope include via `Zandy_Template::includeCompiledWithVars()`);
  **only modifier**: `with=[...] only` passes only the with array, bare `only`
  includes with an empty context (component isolation)
- **Added: is-test types 4 → 9** — int/string/bool/float/numeric aligned with
  PHP functions; single/negated/chained/omitted-subject forms all supported;
  type list converged to a single source (`testTypeNames()`)
- **Added: six on-demand plugins** (in plugins/, NOT in the builtin auto-load
  chain — explicit require_once): pagination (page_links), asset (mtime
  version fingerprints), text (slug/excerpt/mask), number (filesize/money/
  percent), nav (nav_active/query_merge), seo (seo_meta/seo_og/seo_jsonld);
  filter argument convention: `$`-prefixed = expression pass-through,
  otherwise string literal, comma-separated multiple params
- **Added: examples** — whitespace_control / template_with / is_tests /
  ondemand_plugins demo pairs
- **Docs**: filter argument wrapping convention in the extension protocol;
  security guide gains sandbox policy + eval fallback switch sections;
  performance guide gains precompile CLI + compile lock sections;
  README/README.en bilingual; skill files bilingual (zh/en) with a
  structural sync test; llms.txt in English
- **Testing infrastructure**: DocAsTest harness `plugins` field (per-entry
  on-demand plugin loading) + `expect_pattern` assertions + chdir
  normalization; cache-effectiveness test de-flaked (deterministic mtime
  assertions replace single-sample timing)
- **Full English documentation**: six `*.en.md` files (syntax/api/usage/
  security/performance/loop), section-aligned with the Chinese originals;
  bilingual links in all six Chinese docs; docs/README marks the English
  versions; three syntax-doc fixes (literal `\n` typos, missing macro
  section, compile-switch table wording)


## v1.11.0（退役期满清理：旧正则流水线删除）

- **新增：内置过滤器库扩充 8→22**（A）——capitalize/title/trim/length/
  number_format/json/slice/first/last/reverse/merge/round/abs/url_encode；
  数组类过滤器与 json 链用（{$arr|reverse|json}），字符串类 UTF-8 安全
  无 mbstring 依赖；全部经 DocAsTest 语法表逐字节验证
- **新增：trans 命名占位符**（B）——key/count/zero/one/other 之外的属性
  视为占位符绑定：`<!--{trans key="welcome" name="$user"}` 将文本中的
  {name} 替换为表达式运行时求值；与 %d 复数化可组合
- **新增：模板预编译 CLI**（C）——`php scripts/precompile.php <模板目录>
  <缓存目录>` 部署期递归预热全部模板缓存，首请求零编译延迟；逐文件
  结果 + 汇总，任一失败退出码 1
- **新增：AI 文档层**——llms.txt（AI 助手结构化项目导览，llmstxt.org
  标准）+ llms-full.txt（全文档单文件版 3422 行，生成器 + DocAsTest
  同步测试防漂移）+ skills/zpte-templates.md（可分发 AI 助手技能
  文件：语法/22 过滤器/模式/七陷阱——装进 AI 编码助手即会写模板）
- **新增：eval 兜底开关**（`tpl_eval_fallback`，默认开）——eval 语法兜底会
  完整执行一次编译产物（与 include 副作用等价），含写操作的模板每编译周期
  双触发；关闭后 exec+opcache 双缺环境降级为无法校验 + error_log 告警
- **新增：扩展协议化**（P5-6/T2）——三个扩展点（指令/过滤器/校验器）
  成文契约 docs/extensions.md（签名/参数/生命周期/挂点/稳定承诺）+
  协议版本常量 ZTE_EXTENSION_PROTOCOL_VERSION + 内省 API
  （getRegisteredDirectives/Functions/Validators）+ 插件骨架
  plugins/skeleton.php + 协议符合性测试 8 断言；协议修正：仅注册
  校验器时校验器不再静默缺席（applyPreStages 独立执行兜底）
- **新增：运行时沙箱策略对象**（P5-4/T1）——编译期沙箱从布尔开关升级为
  可配置策略：函数/方法/属性/静态调用四级白名单
  （`Zandy_Template_SandboxPolicy` 链式配置或数组形态），字符串感知的
  表达式调用面提取（引号内 name( 不误报），PHP 语言构造永远放行，
  未列出项编译期 halt 含模板行号；未配置策略时保持 v1.8.0 行为
- **删除：旧正则流水线 parseViaLegacyRegex（-506 行）**——v1.8.0 编译内核翻转时承诺"退役保留 2 个 MINOR"（v1.9/v1.10 已履行），期满执行删除。token 编译器经三个 MINOR 验证（59 文件影子语料逐字节零分歧 + 586 项测试），无回退需求
- **影子比对装置单路径化**——ShadowCompileTest 转为 TokenCompileTest：三态词法契约保留，fixture 语料转为渲染冒烟（编译不 halt + php -l + 无致命错），精确输出断言由 DocAsTest（syntax.md 可执行语法表）承担；性能基线转为绝对耗时守卫（139KB <100ms，历史基线 8-17ms）
- 净效果：核心文件 -506 行，测试装置语义与现状对齐

## v1.10.0（工程化与稳定：并发编译锁 / 文档即测试 / 告警频控）

- **新增：并发编译锁**（#29）——outCache 编译分支按产物文件 flock 排他锁串行化 + 双重检查（获锁后复检新鲜度，等待期间其他进程已完成编译则直接复用），惊群消解；flock 不可用优雅降级为无锁编译（既有行为）。pcntl 真实并发验证：4 子进程同时编译同一过期模板，编译计数从 4（全部重复编译）降为恰 1
- **新增：文档即测试**（#31）——syntax.md 新增「语法速查表（可执行规范）」JSON 块：36 条目覆盖核心语法面（变量输出/条件/loop/foreach/for/嵌套/switch/literal/autoescape 三上下文/trans/过滤器链/auto_escape 两态/set/php/注释/echo/is 测试/LANG/常量/未知指令/CSS 花括号），DocAsTest 逐条编译渲染断言逐字节一致——文档与引擎行为永不漂移
- **新增：告警邮件频控去重**——同一错误签名在窗口期内只发一封（siteConf.alarmEmailThrottle，默认 300 秒，0 = 关闭），批量升级/坏模板场景防告警通道轰炸；分级门控（仅严重错误发信）语义不变
- **审计修正**：v1.7.0 后全量自洽审计（9 处版本引用 + 3 处 CHANGELOG 自引用修正，tag/消息/段落/注释/示例七位一体对齐）

## v1.9.0（实例化 API 上线，共存期开始）

- **新增：实例化 API 薄包装**（Phase 4 非破坏部分，#30）——`new Zandy_Template_Engine([...])`（宿主未占用 `Engine` 类名时自动别名，可直接 `new Engine([...])`）：配置对象化（tplDir/cacheDir/auto_escape/tpl_sandbox/tpl_strict_variables/template_vars_mode 等，键与 siteConf 一致），委托既有静态实现；parse/outString/outCache/validate/getLastSourceMap/registerDirective/registerFunction 全套实例入口；**静态 API 全保留兼容——双轨并存，本类不替代任何静态入口**
- **新增：autoescape 上下文感知转义块**（P5-2）——`<!--{autoescape js|url|css|html}-->...<!--{/autoescape}-->`：块内变量输出按上下文转义（js=json_encode HEX 全套/url=rawurlencode/css=白名单字符过滤/html=htmlspecialchars），上下文优先于 auto_escape/strict_variables
- **新增：trans i18n 复数化块**（P5-3）——`<!--{trans key="键" count="表达式" zero=".." one=".." other=".."}-->`：语言包键查找（$_LANG）优先，缺失回退 zero/one/other 三形态，`%d` 占位替换
- **配套：literal//autoescape 纳入块栈配对校验；trans 的 count 表达式纳入沙箱超全局检测；registerDirective 保留名单同步扩充**
- **新增：literal 块**——`<!--{literal}-->...<!--{/literal}-->` 字面输出：模板语法不解析不插值、nowdoc 隔离零转义损耗（主流模板引擎 同款能力补齐）
- **新增：token 编译内核（编译内核翻转）**——三态词法（static/directive/output）+ 单遍走查取代 17 阶段全文正则流水线；旧正则流水线整体退役保留（2 个 MINOR 后删除）。编译性能净提升（139KB 中位数 0.83-0.96×，此前旧验证器路径为 2 倍耗时）；产物与旧路径渲染逐字节一致（59 文件影子语料硬比对验收）
- **根治：loop-else 体嵌套 loop**——旧实现捕获错位静默产出损坏 PHP，token 走查按嵌套配对自然修复
- **新增：source map**——编译期收集 产物行→模板行 映射（`Zandy_Template::getLastSourceMap()`），literal 体逐行映射
- **新增：validate() 诊断数组**——结构错误收集模式不中断，一次返回全部诊断（对标 主流模板引擎 编译期 lint）
- **新增：沙箱模式**（siteConf `tpl_sandbox`）——编译期禁用 php/include/include_once 指令与超全局访问（$_GET 等 8 项），诊断含模板行号
- **新增：strict_variables**（siteConf `tpl_strict_variables`，P5-1）——简单变量输出编译 isset 检查，未定义变量运行期告警不中断渲染（默认关闭，静默哲学不变）
- **新增：未转义输出点审计 audit()**——词法走查统计未经转义直出的数据输出点（off 态变量输出/{echo} 直出/raw 管道/守卫原样），autoescape 上下文与 auto_escape 开启的输出不计入；审计项含模板行号/类别/原文片段
- **标记：静态 API @deprecated 提前入库**（注释性内容，v1.10 起生效提示）——十个静态编译/渲染入口 docblock 退役标记，IDE 与静态分析即刻可见
- **修复：trans 复数化回退形态 %d 替换**——zero/one/other 兜底文本中的 %d 占位此前原样输出
- **测试深度补强**：双轨并存实测（静态与实例两条编译路径同状态渲染一致）、Engine 委托链全验证（outCache 命中/渲染/source map/自定义指令）、autoescape css 上下文/相邻块隔离/literal 交互、trans 边界三例、Engine 沙箱叠加
- **新增示例：literal / autoescape 上下文 / trans 复数化演示模板**（自动纳入文件级影子语料逐字节比对）
- **影子装置硬化**：文件级语料子进程隔离比对（PHP 5.6 存在不可捕获致命错）、时间敏感模板递归跟随 template/include 检测、性能守卫分层（CI ≤3× 灾难守卫，严格 ≤1.2× 本地实测背书）
- **配套：PluginSystemTest 产物形态断言更新 + registerDirective 内置名冲突拒绝**

**升级须知**：
- ⚠️ **曾按字面渲染的坏模板现在编译期 503**：未闭合指令标签/注释、多余或错配的闭合标签、跨家族交错嵌套（if→loop→/if→/loop）此前静默通过（产物损坏或字面残留），现在编译期 halt 并报模板行号。升级前建议用 `Zandy_Template::validate($template)` 批量预检存量模板
- loop 内裸 else（`<!--{else}-->` 写在 loop 里）从"产物乱嵌 if 链"变为编译期 halt 并定向提示改用 `<!--{loop-else}-->`
- 沙箱与 strict_variables 均默认关闭，开启方式见 docs/syntax.md；literal/autoescape/trans 块为新增语法，存量模板不受影响
- 新增 audit() 审计 API：开发环境可对存量模板批量定位"未转义直出"的输出点（XSS 风险面）
- ENT_SUBSTITUTE 生效后非法 UTF-8 输出替代符（U+FFFD）而非吞空；composer php 约束 >=5.6.0（无上限）：官方测试范围 PHP 5.6-8.6

## v1.8.0（解析现代化 + DX 与安全）

- **新增：指令层结构扫描器（编译期结构校验）**——统一块栈（if/loop/foreach/for/switch/php/literal 全家族），跨家族交错嵌套（如 if→loop→/if→/loop 旧三栈两边都判配对成功、放行后产物损坏）编译期拦截；未闭合指令标签/注释、多余闭合标签、家族不匹配全部带模板行号诊断；顺序规则：elseif-after-else 拒绝、loop 内裸 else 定向提示 loop-else、case 必须 switch 直接子块、default 唯一、循环 else 挂靠家族匹配与唯一
- **新增：literal 块**——`<!--{literal}-->...<!--{/literal}-->` 字面输出：模板语法不解析不插值、nowdoc 隔离零转义损耗（主流模板引擎 同款能力补齐）
- **新增：token 编译内核（编译内核翻转）**——三态词法（static/directive/output）+ 单遍走查取代 17 阶段全文正则流水线；旧正则流水线整体退役保留（2 个 MINOR 后删除）。编译性能净提升（139KB 中位数 0.83-0.96×，此前旧验证器路径为 2 倍耗时）；产物与旧路径渲染逐字节一致（59 文件影子语料硬比对验收）
- **根治：loop-else 体嵌套 loop**——旧实现捕获错位静默产出损坏 PHP，token 走查按嵌套配对自然修复
- **新增：source map**——编译期收集 产物行→模板行 映射（`Zandy_Template::getLastSourceMap()`），literal 体逐行映射
- **新增：validate() 诊断数组**——结构错误收集模式不中断，一次返回全部诊断（对标 主流模板引擎 编译期 lint）
- **新增：沙箱模式**（siteConf `tpl_sandbox`）——编译期禁用 php/include/include_once 指令与超全局访问（$_GET 等 8 项），诊断含模板行号
- **新增：strict_variables**（siteConf `tpl_strict_variables`，P5-1）——简单变量输出编译 isset 检查，未定义变量运行期告警不中断渲染（默认关闭，静默哲学不变）
- **防护：registerDirective 内置名冲突拒绝**——插件指令与内置指令同名时拒绝注册并告警（此前会静默注册永不执行的处理器）
- **修复：验证开关语义收紧**——setValidationEnabled(false) 时残缺标签按字面渲染（与 v1.7.2 语义一致），验证开启时编译期 halt

**升级须知**：
- ⚠️ **曾按字面渲染的坏模板现在编译期 503**：未闭合指令标签/注释、多余或错配的闭合标签、跨家族交错嵌套（if→loop→/if→/loop）此前静默通过（产物损坏或字面残留），现在编译期 halt 并报模板行号。升级前建议用 `Zandy_Template::validate($template)` 批量预检存量模板
- loop 内裸 else（`<!--{else}-->` 写在 loop 里）从"产物乱嵌 if 链"变为编译期 halt 并定向提示改用 `<!--{loop-else}-->`
- 沙箱与 strict_variables 均默认关闭，开启方式见 docs/syntax.md；literal 块为新增语法，存量模板不受影响
- 编译内核已切换为 token 编译器：模板编译产物形状不同（EOB/内部变量名），任何对产物字符串做正则匹配的下游代码需改用渲染输出对比；渲染输出与 v1.7.2 逐字节一致（59 文件影子语料验收）

## v1.7.2（正确性与缓存）

> 编号沿革：本批为修复与收敛（N1-N4/表达式统一/ENT_SUBSTITUTE/error handler），按 SemVer 语义属 PATCH，定名 v1.7.2；v1.8.0 版本号由解析现代化批次使用。

- **修复：嵌套 loop 吞并**——嵌套场景外层指令跨越内层指令边界配对（产物 foreach 数错误/括号错配/内层指令字面输出）。loop 格式 1/3/4/6 捕获段加 tempered 断言，格式 2/5 同加（外层编译后的 PHP 代码不含 '<' 仍可被贪婪跨越）
- **修复：{$expr} 表达式两态统一 echo(expr)**——off 态旧实现保持 {$expr} 依赖 heredoc 插值，而插值复杂语法不支持算术/函数调用（{$a+1} 直接 ParseError、{strtoupper($s)} 字面原样输出），表达式能力随 auto_escape 开关漂移；统一后两态一致（差异仅在是否转义）
- **修复：ENT_SUBSTITUTE 三调用点补齐**——变量输出 on 态、过滤器链 auto_escape、escape 过滤器。非法 UTF-8 用替代符而非吞成空串
- **新增：opcache_invalidate**——编译分支主动失效产物字节码。opcache.validate_timestamps=0 的生产环境不自动检测文件更新，缺失则"模板改了也不生效"（生产事故级）
- **收敛：error handler 返回 false**——历史实现吞掉 error_level 范围内的全部 warning（只进引擎私有日志），与框架将 warning 转异常的做法直接冲突；收敛后标准错误处理继续（display_errors/error_log 生效），引擎日志/邮件保留为叠加告警
- **新增：阶段互污染防护**——变量输出阶段会匹配引擎自产代码（循环栈形态），echo 包裹损坏产物；含赋值/语句/内部变量形态保持原样（根治需结构扫描器，见改进方案 Phase 2）
- **新增：交叉嵌套矩阵测试**（26 断言）——单层 6 格式基线、嵌套格式交叉、loop-else else 体、表达式两态一致性、UTF-8 转义完整性，覆盖格式间交互盲区
- **澄清：loop-else 专用标记**——loop 的 else 为 <!--{loop-else}-->（与 foreach-else/for-else 对称），与 if 的 <!--{else}--> 是两种语法；else 体含 if 与嵌套 loop 均正常渲染（本条发布时"嵌套 loop 暂不支持"的限制，现行版本已消除——v1.17 起双栈配对机制实证）
- **配套：PluginSystemTest 产物形态断言更新 + 过滤器注册依赖修复**

**升级须知**：
- off 态（auto_escape 未开启）下 {$expr} 的产物从 heredoc 插值改为 echo(expr)——**渲染输出等价**（简单变量/访问链行为不变），算术/函数调用表达式从报错/字面输出变为正确求值
- ENT_SUBSTITUTE 生效后非法 UTF-8 输出替代符（U+FFFD）而非吞空
- composer php 约束放开为 >=5.6.0（无上限）：官方测试范围 PHP 5.6-8.6，更新版本发布后纳入测试

## v1.7.1（2026-11-28）

本批次包含大量安全与正确性修复。以下为**破坏性变更 / 行为变更**，升级前请逐条确认：

### 破坏性变更

1. **缺失 `tplBaseDir` / `tplCacheBaseDir` 配置从"静默回退 CWD"改为明确 halt**
   历史实现 `realpath('')` 返回进程工作目录，配置漏写时缓存被写进 CWD（可能是 webroot）
   且路径校验形同虚设。现在会以 503 中止并指出缺失的配置键名。

2. **静态模板文本不再进行 heredoc 插值**
   模板静态文本中的 `$total`（变量插值）、`\n`/`\t`（转义序列）、`${user}` 不再被 PHP 处理，
   一律逐字输出。历史行为会静默篡改文本（如 `C:\new\tab.txt` 被转成换行+制表符）。
   变量输出请继续使用 `{$var}` 语法（不受影响）。

3. **`outHTML()` / `outCache()` / `outEval()` 拒绝模板目录之外的模板名**
   模板名携带 `../` 等穿越分量时：outHTML/outEval 返回 false，outCache 以 503 中止
   （与模板缺失的既有契约一致）。同时 outCache 拒绝含 `..` 分量的模板名。

4. **HTTP_HOST 拼入编译缓存子目录前做白名单清洗**
   仅保留 `[A-Za-z0-9._-]` 并折叠连续点号，清洗后为空回退 `cli`。
   升级后编译缓存目录名可能变化（旧缓存冷启动）。

5. **片段缓存键加入模板文件标识**
   不同模板使用相同 `key` 的片段不再共享缓存（历史行为会互相覆盖内容、跨页串内容）。
   升级后旧片段缓存全部失效（冷启动）。

6. **`outHTML()` 的 HTML 缓存文件名统一为 `文件名.md5(模板名).htm`**
   不同子目录同名模板（`sub/a.htm` 与 `other/a.htm`）不再共用缓存。
   升级后旧 HTML 缓存文件成为孤儿（可手动清理缓存目录）。

7. **`out()` 的 `HTML_CONTENTS` 模式修复**
   历史实现该模式不可达（永远返回 PHP 缓存路径），现正确返回内容字符串。
   依赖旧行为（拿到路径）的代码需要改为使用 `HTML` 模式或 `outCache()`。

8. **`halt()` 的 CLI 退出码由 0 改为 255**
   halt 语义为"模板渲染失败"，退出码 0 曾导致测试套件中途中止也被 CI 报成通过。

9. **`check_syntax` 仅在真正编译时执行**
   缓存命中路径不再派生 `php -l` 子进程（每次请求节省约 40-60ms/模板）。

10. **`<!--{debug-info}-->` 受 `tpl_debug` 运行时门控**
    未开启时零输出（历史行为无条件输出到页面与缓存）；full/all 参数还需 `tpl_debug_full`。
    信息全部为运行时求值（缓存命中后仍是实时值）。

11. **条件继承表达式显式拒绝**
    `<!--{extends $cond ? 'a.htm' : 'b.htm'}-->` 历史实现静默取第一个字面量路径
    （条件永远不生效且无告警），现编译期以 503 中止并说明替代方案。
    请改用字面量路径，或在控制器层完成模板选择。

### 行为改进（向后兼容）

- 变量访问：open/whitelist 空白名单模式不再返回 `GLOBALS` 键
  （PHP ≤8.0 语义下它是完整符号表的自引用副本，曾导致调试输出/序列化连带泄露全部全局数据）
- 告警邮件分级：仅严重错误（E_ERROR/E_USER_ERROR/E_PARSE）发送，
  notice/warning 只记日志；`NOTICE_EMAIL` 未定义不再致命
- 未注册过滤器编译期点名报错；`{CONSTANT}` 未定义常量安全降级为空输出
- 条件继承表达式显式拒绝（历史静默取第一个字面量路径）
- 链式测试（is 测试组合）完善：第一/第二测试均支持 `not` 形式
  （`$var is not null and is not empty` 等组合曾编译为非法 PHP）；
  组合处理器归并为双捕获框对称结构，消除 T2 语义反转隐患；
  `is` 测试与普通 PHP 表达式混合时支持 `&&`/`||` 符号连接符
  （此前符号连接符被整句放弃生成非法 PHP，仅文字 `and`/`or` 可用；
  `is` 测试仍须位于语句开头——句首之外的写法由编译期语法检查明确报错）
- 测试基建：run_tests.sh 聚合退出码、测试失败打印子断言诊断、
  临时目录零遗留、run_tests.sh 末尾集中清理测试产物；
  链式测试套件 18 处按 HTML 回显执行的空转断言转为真实执行
  （空转断言对编译缺陷/语义反转均无感知，曾掩盖两处真实缺陷）

- 编译缓存键加入编译器世代盐：键 = md5(模板路径 | ZANDY_TEMPLATE_COMPILER_VERSION，Unix 时间戳制世代)。
  引擎编译行为变更（bump 世代）后旧键缓存自动失效全量重编译一次，
  杜绝升级后带病缓存继续运行（对齐 主流模板引擎 以引擎版本参与缓存键的做法）。
  本次升级至世代 1795878978（Unix 时间戳制），部署后首次访问各模板多一次编译属预期
- 新增可选配置 `contentIntegrityCheck`（siteConf 键或 TPL_CONTENT_INTEGRITY_CHECK 常量，
  默认关闭，向后兼容）：开启后编译产物头部嵌入模板内容 md5（ZTE-TPL-MD5），
  命中时以内容比对取代 mtime 比较——mtime 回拨/丢失/秒级精度边界全部免疫
  （实测开销约 34µs/请求，15KB 模板）。开启后产物无校验头的旧格式缓存自动
  失效重编译补齐；关闭时维持 mtime 语义不变
- 模板 mtime 新鲜度判断对齐 保守语义（tplMtime >= cacheMtime 即失效）：
  filemtime 秒级精度下，缓存编译后同一秒内修改模板此前不会失效（开发热循环
  显示旧模板），现同秒修改必定重编译；生产时序（模板 mtime 早于首次编译）
  下命中路径零额外编译

### 已知注意事项

- **PHP ≤8.0 的 `$GLOBALS` 引用语义**：`$GLOBALS` 在 ≤8.0 是指向全局符号表的引用，
  对其副本的修改（如 `$t = $GLOBALS; unset($t['x'])`）会直接删除全局变量。
  本引擎内部已规避（`array_diff_key` 生成新数组），**集成方代码**如需遍历全局变量，
  请使用 `array_diff_key($GLOBALS, array('GLOBALS' => 1))` 等不变更原数组的写法
  （PHP 8.1+ 的 restrict 语义无此问题）。

- **升级至编译器世代 1795878978 后**（Unix 时间戳制，bump 时取当前秒，同日多次变更不撞值）：编译缓存键已含世代盐，旧键缓存自动失效，
  部署后首次访问各模板多一次编译属预期，无需手动清理编译缓存；
  使用片段缓存插件（fragment-cache）的站点建议清空片段缓存目录
  （编译修复可能改变片段渲染输出，片段缓存按自身 TTL 过期、无版本感知）

- loop/foreach 支持 Traversable（ArrayIterator/Generator 等，自动物化）
- 嵌套 loop 的 `$_zte_loop` 元数据不再被内层循环破坏
- `foreach-else` 非空数组不再触发 TypeError
- 宏的字符串参数在输出位置 `{$param}` 直接输出字面值；未定义宏调用保留原样
- 继承 `parent` 块内容含 `$100`、`\1` 等文本不再被反向引用机制吞掉
- `truncate` 过滤器中文按 UTF-8 字符截断（优先 mb_substr）
- outHTML/outEval 支持无扩展名模板名与不带尾斜杠的 tplDir
- outHTML 显式 `$cacheDir` 时不同子目录同名模板不再互相覆盖
- `<!--{for-else}-->` 视为循环结束，其后内容在循环后输出（历史版本编译失败）
- `<!--{switch 带括号表达式}-->` 正常匹配 case
- PHP 8.6 发布支持与全套测试回归

### 安全修复

- 修复 `outString()`/`includeTemplate()` 的 extract 变量覆盖导致的本地文件包含（LFI）
- 修复 outHTML 的 vars 覆盖路径参数突破穿越校验
- HTTP_HOST 注入目录穿越分量（缓存路径逃逸面）已消除
- 片段缓存 `unserialize` 禁止对象实例化（PHP 7+）；缓存写入改原子写（tmp+rename）
- 错误处理器告警分级（仅严重错误发邮件）；`NOTICE_EMAIL` 未定义不再致命
- halt 消息中的模板名/缓存路径 HTML 转义（防反射型 XSS）
