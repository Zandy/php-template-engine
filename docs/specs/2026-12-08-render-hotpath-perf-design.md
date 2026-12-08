# 渲染热路径性能批次设计：路径串 memo + 非 tie 分支指纹跳过（v2）

- 日期：2026-12-08（v2，经 builder-check（核实）四问修订）
- 状态：**定稿**（2026-12-08 用户拍板：G2 采用方案 a——`tpl_freshness_mode` 开关默认 strict；竞对 vendor 源码调研支持该决策：三大主流竞对（品牌名按本仓门禁隐去，精确对照见 bench 仓）均为纯 mtime 判定无内容指纹且都有"关检查"开关，ZPTE strict 为全行业独有差异化，fast 对齐竞对且仍多一层元数据保护）
- 依据：渲染开销分解 spike（2026-12-07）+ 多轮独立独立复核
  （独立复核）+ Linux 容器反事实补丁实测
- 前置：1 号微优化（配置签名/主机标签单次取值）已落地 `8e5f6fc`

## 〇、builder-check 修订记录（v1 → v2）

| # | 质疑 | 处置 |
|---|---|---|
| 1 | CI 2317 事故机制归属 + M5"先例"引用 | **核实成立**：事故档案在 git（`d58094d` 诊断 → `bc07576` 修复 → `b64dc16` 收尾）。机制 = 同秒同 size 同 ctime 的元数据键碰撞，发生在 tie 分支；修复把 M16 与 D-02 **两分支**键都补了指纹——即此类窗口已被项目**判定不可接受并封闭**。v1 引用"M5 注记是接受窗口的先例"为**错误引用**（M5 窗口恰是被 2317 封闭的对象）。v2 撤回该论证，G2 重构为 opt-in 形态 |
| 2 | Windows `filectime()` = 创建时间 | **成立**：原地改写不改变 Windows ctime → 元数据键在 Windows 上对同尺寸改写**永久盲**。v2：fast 模式在 Windows 自动回落 strict（代码 OS 分支 + 既有 `run_test_posix` 跳过先例） |
| 3 | memo 键未覆盖 `hostCacheDirSegment()`（`tpl_cache_host_whitelist` 实时语义） | **成立**：键并入 per-render 实时计算的 host 分段值（getSiteConf ~0.05µs），白名单改动下次渲染即生效的既有契约保持 |
| 4 | bench 仓归属与 aged 机制落点 | **定案**：bench 仓在本批范围内；aged 拨旧落 **BenchRunner + EngineAdapter**（新增 `ageSource()` 方法，四适配器同口径实现），不动 Scenario（纯数据对象无生命周期钩子）；验收 = Docker(Linux) + macOS 双跑，实现者跑数、合并前用户过目 |

## 一、意图与背景

渲染热路径（`outString → outCache → ensureCompiledArtifact → include`）
经全量分解与三方复核确认：echo 执行地板（~59%）已是架构最优；引擎
开销里可优化的两个真实来源：

1. `buildCacheArtifactPath` 纯字符串构造链（Linux 暖态 ~3.1µs/渲染）；
2. `isCompiledCacheStale` 的 4KB 头部 md5 指纹前置（Linux 7.29µs /
   macOS 15.2µs 每渲染必付；反事实补丁全桩收益 Linux −5.3µs /
   macOS −12µs）。

**但 2317 档案（`bc07576`）证明该指纹是串扰事故的根治手段**——
头部 md5 的每渲染成本是"内容判据进 memo 键"的必要代价，不可默认
移除。故变更 4 转为 **opt-in fast 模式**（默认 strict 不变）。

## 二、目标 / 非目标 / 反目标

**目标**
- G1：路径串 memo（确定性构造只算一次，防线全保留）；
- G2：`tpl_freshness_mode=fast`（**opt-in，默认 strict**）——非 tie
  分支跳过 4KB 头部 md5；Windows 自动回落 strict；
- G3：bench aged-mtime 变体——strict 与 fast 并列成列（沿用
  file_update_protection prot0/prot2 的双列口径先例）。

**非目标**
- 不改 tie 分支（M16）任何语义（CI 2317 修复，红线）；
- 不做"跳过整条链"的 prod_mode；
- 不动 passthru / stat memo / is_readable 替换（复核已关闭）；
- **默认部署路径（strict）的任何语义都不变化**。

**反目标**
- strict 模式下任何已知缓存串扰窗口存在或重开（CI 2317 类）；
- fast 模式的窗口未在文档登记；
- bench 任何引擎任何场景 md5 一致性破坏；
- PerfRegressionTest（19 项）任何一项变红。

## 三、约束（安全红线）

1. `isCachePathSafe($path, $baseDir)` 每渲染必须执行（TOCTOU 防线，
   SecurityCore 3.4 用例锁定）；
2. tie 分支指纹语义逐字不动；
3. 目录自愈（mkdir + is_dir 复检 + dirExistMemo 清空重建，15173d2
   回归锁）保留每渲染；
4. `getSiteConf()` 文档契约（实时读取、写侧免通知）不得因 memo 弱化
   ——host 分段实时值进 memo 键（builder-check 问 3）；
5. PHP 5.6-8.6 兼容语法；全量测试 + CI 全版本矩阵绿。

## 四、变更 2：路径串 memo（G1）

**memo 键**：`hostTag|configSig|tplDir|cacheDir|hostSegment|tplFileName`
——其中 `hostSegment = hostCacheDirSegment()` **每渲染实时计算**
（约束 4；~0.05µs），白名单中途变更下次渲染即生效。

**memo 值**：`$cacheRealFilename`。

**每渲染仍执行**：`isCachePathSafe`（0.25µs）、`mkdir`(dirExistMemo)
+ `is_dir` 自愈复检、`file_exists($cacheRealDir)`。

**memo 后跳过**：host 段目录树拼接 / normalizePathInternal / 前缀
strpos / validatePathInBase / 六字符 str_replace / 缓存键 md5 /
adjustPath（全部为键 → 输出确定性计算）。

**失效**：容量 128 全清（B3 风格）；host/config/目录任一变化经键自然
分离。

**预估收益**：Linux ~2µs、macOS ~2.5-3µs/渲染。

## 五、变更 4：`tpl_freshness_mode`（G2）——已拍板：方案 a

**决策（2026-12-08）**：采用方案 a——`tpl_freshness_mode=fast` 开关
**默认 strict**（默认路径零语义变化）。竞对 vendor 调研佐证：
三家主流竞对（品牌名隐去，源码佐证存 bench 仓同批调研）的判定形如
`filemtime($path) < $time` 纯 mtime，且各提供显式关闭新鲜度检查的
开关（`autoReload` / `shouldCheckTimestamps` / `COMPILECHECK_OFF`
三类形态）；
均为纯 mtime 判定 + 显式关检查开关，**均无内容指纹、均不防 mtime
保持型改写**——strict 模式是 ZPTE 全行业独有的差异化（README 可作
卖点），fast 模式对齐竞对生产实践且仍多一层元数据保护。

三方案对比记录（拍板依据）：

| 方案 | 语义 | 优点 | 代价 |
|---|---|---|---|
| **a. opt-in fast（推荐）** | 默认 strict（现语义逐字不动）；显式 `tpl_freshness_mode=fast` 后非 tie 分支 fpMemoKey 去 4KB 头部 md5（改 `cacheRealFilename\|cacheMtime\|filectime\|filesize` 四元）；Windows 自动回落 strict | 默认路径零语义变化；收益由部署方自主兑现；bench strict/fast 双列与 prot0/prot2 口径先例同构 | 默认口径收益 0，bench 矩阵多一列 |
| b. 计数抽验 | 每渲染元数据键 + 每 N 渲染强制全验 | 默认开启有收益 | 引入"最多 N 渲染陈旧"新默认语义；N 的取舍又是一层决策 |
| c. 砍掉 G2 | 只做 G1+G3 | 最保守 | 放弃最大单项（Linux ~7µs / macOS ~15µs） |

**fast 模式登记的窗口**（须随实现写入 docs/lessons.md 或部署文档）：
- POSIX：mtime 保持型改写 + ctime 同秒粒度巧合 → 该 worker 进程内
  旧产物最长服务至 mtime/size/ctime 再变化或 TTL（默认一天）；
- Windows：fast 模式不可用（自动回落 strict）——filectime 为创建
  时间，原地改写永不触发键变化；
- 进程间不一致可能性：部分 worker 命中旧 memo → 同站页面临时不同版
  本（FPM 常驻放大）——fast 模式文档必须明示。

**fast 模式预估收益**：Linux ~6-7µs、macOS ~12-15µs/渲染（aged 口径；
strict 口径为 0）。

## 六、G3：bench aged-mtime 变体

- 落点：`BenchRunner` 渲染轮次前对模板源做 mtime 拨旧（untimed），
  经 `EngineAdapter` 新增 `ageSource(): void`，ZPTE 与三竞对适配器
  （共四个，品牌名见 bench 仓）
  四适配器各自实现（touch 自己的模板文件）——引擎无关、口径统一；
- strict/fast（仅 ZPTE 生效，其他引擎不受该配置影响）在 aged 口径下
  并列成列；
- 验收环境：Docker（Linux, PHP 8.5/8.6）+ 本机 macOS 双跑。

## 七、验收标准

1. 全量测试退出码 0 + CI 全版本矩阵绿；strict 模式全部既有用例行为
   不变；新增回归：
   - 非 tie 新鲜度（aged 模板 → 正常渲染不重编译，strict 与 fast）；
   - mtime 保持型改写检出：strict 下 `touch -r` 回拨 → 下次渲染重编译
     且输出为新内容；fast 下该用例登记为窗口用例（POSIX 仅 ctime 同秒
     窗口不可测，用 ctime 跨秒场景验证检出）；
   - Windows 矩阵：fast 自动回落 strict（`run_test_posix` 先例的反向
     ——本用例 Windows 必须跑）；
   - 路径 memo：外部清缓存自愈（DirMemoExternalClearTest 模式）；
   - `tpl_cache_host_whitelist` 中途变更 → 下次渲染路径重建（问 3）；
2. bench aged 变体：fast 较 strict 提升 ≥6µs（Linux）/ ≥12µs（macOS）；
   strict 与现口径数字在噪声内一致；其他引擎噪声内；
3. spike 分解复跑：aged+fast 口径下 HMD5 项从归因表消失；
4. 三场景（现口径 strict）md5 与发布基线逐字节一致。

## 八、留给实现者的决定

- memo 容量与淘汰（沿用 B3 全清风格）；
- fpMemoKey 是否并入 filesize（提案含）；
- fast 开关读取频次（siteConf 已有 memo）；
- 回归测试组织（独立套件 vs 并入 SemanticsCacheTest）；
- CHANGELOG/文档措辞。

## 九、预估总收益

| 口径 | 变更 2 | 变更 4（fast，opt-in） | 默认路径合计 |
|---|---|---|---|
| Linux | ~2µs | ~6-7µs | 默认仅 ~2µs；fast 部署 ~8-9µs（~10% R0） |
| macOS | ~2.5-3µs | ~12-15µs | 默认仅 ~3µs；fast 部署 ~15-18µs（~18-22% R0） |

**默认路径收益就是变更 2 的 ~2-3µs——本批的主要收益以 opt-in 形态
交付**，这是 2317 安全约束下的诚实定价。
