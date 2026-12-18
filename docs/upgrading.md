# ZPTE 升级指南

[English](upgrading.en.md)

## 从 v1.20.3 升级到 v1.22.1

v1.21–v1.22 以**内部结构反转与新增能力**为主，无模板语法破坏性变更。

### 1. v1.21.0：类名反转（`Zpte` 真身化）

- `Zpte` 成为真实静态入口类，`ZpteEngine` / `ZpteError` 等实现类同步就位；
  旧名 `Zandy_Template` / `Zandy_Template_Engine` / `Zandy_Template_Error` 等
  通过 `class_alias` 继续等同可用，**不触发弃用通知**。
- **注意：`Engine` 短别名已移除**（不再保留 `class_alias`）。若代码中使用了
  `new Engine(...)` 或 `Engine::`，请改为 `Zpte::engine(...)` 或 `new ZpteEngine(...)`；
  使用 `Zandy_Template*` 或 `Zpte*` 的代码无需修改。
- 编译器世代戳升级（v1.21.0 `1797167716` → v1.22.0 `1797382140`）：
  升级后首次请求会自动全量重编译一次缓存，属预期行为。

### 2. v1.22.0 / v1.22.1：组件缓存、流式渲染与 `.zpte` 后缀

- v1.22.0 新增组件级输出缓存（`cache` / `cache-key` / `cache-tags`，纯静态组件体约束）
  与流式延迟渲染 `Zpte::stream()` / `Zpte::outStream()`（需显式加载
  `plugins/component.php` 与 `plugins/component-defer.php`）。均为可选能力，
  未使用的模板行为不变。
- v1.22.1 原生识别纯 `.zpte` 模板后缀（不再为其追加 `.htm`，无后缀模板名仍补 `.htm`），
  `validate` / `precompile` / `watch` CLI 同步扫描 `.zpte`。
- Composer 约束 `^1.22.0` 已天然兼容 `1.22.1`，直接 `composer update` 即可。

## 从 v1.20.2 升级到 v1.20.3

v1.20.3 新增**一项编译期诊断**（渲染输出不变）：

精确形态（标签体仅为指令名本身）的 `continue` / `break` 放在不存在指令级可执行
上下文的位置时，现在会报出精确引擎诊断，而不再是笼统的产物 lint 错误。仅当所有
外层循环都已进入空态分支（`loop-else` / `foreach-else` / `for-else`，其标签体在
循环外发射）且不在 `switch` 内时才触发。

- 判定取最近的可执行上下文：内层 `else` 中的 `continue` / `break` 可指向尚未进入
  else 分支的外层循环；`switch` 标签体内的 `break` 合法。
- `continue N` / `break N` 保留原样保留契约，不参与诊断。
- 插件或 `php` 标签块发射的循环/switch 不在本检查范围内——这些场景请使用原生 PHP 语句。

迁移方式：把语句移入循环体，或重构空态分支；插件/`php` 块场景改用原生
`continue` / `break`。

## 从 v1.19 升级到 v1.20

v1.20 引入**一项默认行为变更**和**一项新的编译期诊断**（其余均为性能优化与新增能力，
完全向后兼容）：

### 1. 默认产物形态：heredoc → quote

自 v1.20 起，默认编译产物从 heredoc 岛切换为**单引号 echo 合并**（quote）：静态文本
作为单引号字符串进入 echo 累加器，指令 PHP 代码直接发射——产物体积缩小约 44%，渲染
更快（bench：text-page 渲染较 heredoc -50%，并发吞吐 +96%）。

- **升级影响**：升级后首次请求会全量重编译一次缓存（世代戳 + 默认形态变化的预期
  行为，非回归）。四种形态渲染输出**逐字节一致**，无功能差异。
- **回滚方式**：如需保留 heredoc 产物，设置 `siteConf['tpl_product_syntax'] = 'heredoc'`
  （四种形态随时可切换，输出一致）。
- 详见 [性能指南](performance.md) 四形态小节。

### 2. 点语法编译期诊断：`{$x.y}` 直接报错

自 v1.20 起，`{$item.name}` / `{$item.5}`（`$variable.bareword`）会在**编译期失败**
并给出迁移提示——历史行为是运行期 Fatal（PHP 8 `Undefined constant`）或静默输出
垃圾内容（PHP 7.x Warning + 当作字符串 `'name'`）：

```html
<!--  v1.19 及更早：运行期报错 / 静默垃圾输出 -->
{$item.name}

<!--  v1.20 迁移写法 -->
{$item['name']}     <!-- 数组键 -->
{$item->name}       <!-- 对象属性 -->
{$item . 5}         <!-- 字符串拼接（带空格）或 {$item}5（静态文本） -->
{$item[5]}          <!-- 数字下标 -->
```

- **不受影响**：`$a . $b`（带空格拼接）、`$a.$b`（变量拼接）、`1.5`（浮点数）、
  `$item['k']` / `$obj->p`（下标/箭头）均照常工作。
- 详见 [语法参考](syntax.md) 点语法小节。
