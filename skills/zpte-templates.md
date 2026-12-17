---
name: zpte-templates
description: 编写 ZPTE（Zandy PHP Template Engine，门面 Zpte / 实例 ZpteEngine）PHP 模板——语法规则、29 个内置过滤器、常见模式与陷阱。当用户要求编写/修改/调试本引擎模板时使用。Write ZPTE (Zandy PHP Template Engine) PHP templates — syntax rules, 29 built-in filters, common patterns and pitfalls. Use when the user asks to write/modify/debug templates for this engine.
---

# ZPTE 模板编写指南

ZPTE（Zandy PHP Template Engine，静态门面 `Zpte` / 实例 `ZpteEngine`）是 PHP 5.6-8.6 单文件模板引擎。模板是**纯 HTML 超集**：
逻辑用 HTML 注释包裹（`<!--{...}-->`），输出用花括号（`{...}`）——浏览器可直接预览未编译模板。
模板文件推荐 `.zpte.htm` 后缀（浏览器预览 + 专属文件类型），纯 IDE 项目可用 `.zpte`；旧 `.htm` 后缀仍完全兼容。纯 `.zpte` 原生渲染与 CLI 扫描自 v1.22.1 起支持（更早版本请用 `.zpte.htm` 或 `.htm`）。

## 语法规则

### 输出
```
{$var}                    变量（auto_escape 或 setDefaultEscape('html') 开启时自动转义；|raw 豁免）
{$arr['key']}             数组访问
{$a+1} {strtoupper($s)}   任意 PHP 表达式（直通 PHP）
{$v|upper|escape}         过滤器链（从左到右）
{|func} {|date:'Y-m-d'} {|Class::m:'x'}   函数输出：PHP 函数/静态方法，可接过滤器链（{|getcwd|upper}，v1.19）
{echo expr}               表达式直出（不转义）
{LANG key}                语言包
{'CONSTANT_NAME'|constant}  PHP 常量（v1.19 过滤器通道；{|constant:'NAME'} 同效；{CONST_NAME} 已弃用）
{|date:'Y-m-d'}           日期（v1.19；{time}/{now}/{date "…"} 已弃用，改 {|time}/{|date:'…'}）
```

### 控制结构（HTML 注释定界）
```
<!--{if $a > 5}-->...<!--{elseif $b}-->...<!--{else}-->...<!--{/if}-->
<!--{if $x is empty}--> is 测试 11 类型：empty/null/array/object/int/string/bool/float/numeric/callable/scalar（含 is not、链式与表达式任意位置）
行首 ``` 栅栏：展示上下文——栅栏内指令逐字输出不执行（文档模板嵌示例免 literal）
<!--{loop $rows AS $k => $v}-->...<!--{/loop}-->     六种格式（AS/键值/仅值）
<!--{loop $rows $r}-->...<!--{loop-else}-->空<!--{/loop}-->   空态分支
<!--{foreach $rows as $r}-->...<!--{foreach-else}-->空<!--{/foreach}-->
<!--{for $i=0; $i<3; $i++}-->...<!--{/for}-->     for-else 空态分支同款：...<!--{for-else}-->空<!--{/for}-->（零次迭代时执行，v1.19）
<!--{switch $x}--><!--{case 'a'}-->A<!--{break-case 'b'}-->B<!--{default}-->D<!--{/switch}-->
```
循环内 `$_zpte_loop` 对象：`index/iteration/first/last/length/even/odd/remaining/parent`

### 块级特性
```
<!--{literal}-->{$raw} 原样输出<!--{/literal}-->       字面块（语法展示）
<!--{autoescape js}-->{$s}<!--{/autoescape}-->          上下文转义（js/url/css/html）
{$count, plural, =0 {暂无} one {1 条} other {# 条}}     ICU 复数块（#=count；locale=siteConf tpl_default_locale）
{$gender, select, male {先生} female {女士} other {保密}}  ICU 选择块（精确词匹配+other 兜底）
<!--{trans key="k" count="$n" zero="无" one="1个" other="%d个"}-->  i18n 复数化
<!--{trans key="welcome" name="$user"}-->               命名占位符 {name}
<!--{set $v = 'x'}-->  <!--{php}-->...<!--{/php}-->
<!--{template header.zpte.htm}-->  <!--{template child.zpte.htm with=["k"=>"v"]}--> 传参（隔离不泄漏）
<!--{template child.zpte.htm with=[...] only}-->  只传 with 不继承上下文；裸 only=空上下文
<!--{-if $a-}-->...<!--{-/if-}-->   空白控制（- 裁标签旁静态空白）
<!--{include file.php}-->
<!--{extends base.zpte.htm}--><!--{block name="content"}-->...<!--{/block}-->  继承（插件）
<!--{cache key="k" time="60"}-->...<!--{/cache}-->       片段缓存（插件）
<!--{component name="alert.zpte.htm" type="danger"}-->...<!--{slot name="footer"}-->...<!--{/component}-->
          组件与槽（插件）：attrs 注入组件模板作用域；slot 在消费方=捕获、组件模板=落点（未注入输出默认值）；embed 同义
<!--{component name="notice.zpte.htm" with=["title" => $title] cache="3600" cache-key="notice" cache-tags="notice,home"}-->静态内容<!--{/component}-->
          组件级输出缓存（v1.22）：消费方体内只能写静态内容；动态值经 with/props 传给骨架，embed 同权
<!--{component name="slow.zpte.htm" with=["id" => $id] defer}-->加载中…<!--{/component}-->
          流式延迟（v1.22）：裸 defer 等同 defer="append"；也可 defer="script"、defer="event"、defer="esi"
<!--{* 模板注释，编译时移除 *}-->
```

组件缓存键会自动纳入骨架、依赖链、引擎配置与 attrs 摘要，显式 `cache-key` 只是额外片段。
延迟组件需 `require_once 'plugins/component-defer.php'`，再以 `foreach (Zpte::stream(...) as $chunk)`
或 `Zpte::outStream(...)` 消费；`outString()` 不是网络流式。`script` 须显式开启
`tpl_defer_allow_script=true`，`event` 仅用于独立 SSE/JSONL 端点，`esi` 须配置
`tpl_defer_secret` 且不能与 `cache` 同写。

## 内置过滤器（29）
upper lower escape truncate default nl2br date raw capitalize title trim
length number_format json slice first last reverse merge round abs url_encode
map filter reduce sort column plural constant

- 参数：`{$v|truncate:50}`、`{$v|number_format:2}`、`{$v|slice:1,3}`
- 链式：`{$v|trim|capitalize|escape}`；数组链 json：`{$arr|reverse|json}`
- constant：`{'PHP_VERSION'|constant}`——字面量已定义则编译期内联，否则运行时 constant() 解析
- 按需插件（显式 require plugins/<名>.php）：pagination 分页 / asset 资源版本 /
  text（slug/excerpt/mask）/ number（filesize/money/percent）/ nav / seo / component-defer（流式延迟）
- 插件参数约定：`$` 开头表达式直通，其余按字符串字面量；多参数逗号分隔
- ICU 消息格式（v1.20）：`{$n, plural, offset:N =0 {…} one {…} other {…}}`——offset:N 用于
  「算上说话者」场景（类别与 =N 档按减 N 后的值判定，`#` 显示原始 count）；仅 plural 支持

## 陷阱（必须遵守）
1. **loop 的空态分支用 `<!--{loop-else}-->`**，不是 `<!--{else}-->`（后者是 if 的）
2. **case/default 必须是 switch 的直接子块**（不能包在 if 里）
3. **elseif 不能在 else 之后**；同一 switch 只能一个 default
4. 块嵌套必须后开先闭（`if→loop→/if→/loop` 会被编译期拦截并报行号）
5. 表达式是直通 PHP——`{$obj->method()}` 可用，但沙箱环境需在策略白名单内
6. 自定义指令/过滤器名不得与内置名冲突（registerDirective 会拒绝）
7. 模板应保持纯渲染——php 块写副作用操作在 eval 语法兜底下会双执行
8. **禁止点语法 `{$item.name}`**（v1.20 起编译期报错）——数组键 `{$item['name']}`、对象属性
   `{$item->name}`、数字索引 `{$item[5]}`、拼接 `{$item . 5}`（带空格）

## 编译开关（siteConf）
`auto_escape`（自动转义）/ `tpl_default_escape`（全局默认转义上下文 html/js/url/css，v1.17）/
`tpl_sandbox`（沙箱）/ `tpl_sandbox_policy`（策略对象）/
`tpl_strict_variables`（严格变量）/ `template_vars_mode`（open/explicit/whitelist）/
`tpl_skip_exec_lint`（受限运行时声明跳过 exec 档语法检查）/ `tpl_eval_fallback`（eval 语法兜底，默认开）/ `tpl_error_map`（PHP 7+ 运行时错误映射模板行）/
`tpl_lock_timeout`（编译锁超时）/ `tpl_include_max_depth`（包含深度上限）

## 调试工具
- `Zpte::clearCache($cacheDir = '', $tplFileName = '')` → 清编译产物缓存（部署/开发全量重编译；双门面）
- `Zpte::validate($tpl)` → 结构诊断数组（不中断）；`validateDetailed()` → 结构化诊断（错误码 ZPTE101-107 / 行号 / 修复建议 / 源码片段）
- `Zpte::audit($tpl)` → 未转义输出点审计（XSS 风险面）
- `Zpte::getLastSourceMap()` → 产物行→模板行映射
- `Zpte::mapCompiledLine($line)` → 运行时异常行号反查模板行
- `scripts/validate.php <模板目录>` → 批量结构诊断 CLI（CI 闸门）


## 本地开发工作流（验证你写的模板）

写完模板后用这套命令自证（全部零依赖）：

```bash
php scripts/validate.php ./templates          # 结构诊断：ZPTE1xx 码/行号/建议（非零 exit = 有缺陷）
php scripts/map.php --tpl-dir ./templates --orphans   # 无人引用的模板（死模板排查）
php scripts/dev-server.php --tpl-dir ./templates      # 本地服务器 + 热刷新（保存即自动 reload）
```

调试输出用 `<!--{debug-bar}-->`（可视化栏，tpl_debug 开启才输出，生产零泄露面）；
条目内嵌进页面底部，引擎/请求/模板/变量快照分段折叠。
- 错误文案语言：`tpl_error_lang`（`'zh'` 默认 | `'en'`；第三方语言经 `registerErrorMessages()` 注册）
