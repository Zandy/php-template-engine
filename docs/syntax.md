# 模板语法参考

> [English](syntax.en.md) | 中文

本文档提供 Zpte 模板引擎的完整语法参考。

## 目录

- [分隔符规范](#分隔符规范)
- [变量输出](#变量输出)
- [循环](#循环)
- [条件判断](#条件判断)
- [Switch 语句](#switch-语句)
- [模板继承](#模板继承)
- [宏定义](#宏定义)
- [模板包含](#模板包含)
- [组件与槽（component / slot / embed）](#组件与槽component--slot--embed)
- [文件包含](#文件包含)
- [表达式和 PHP 代码](#表达式和-php-代码)
- [函数输出（{|…}）](#函数输出)
- [时间函数](#时间函数)
- [PHP 常量](#php-常量)
- [语言包](#语言包)
- [ICU MessageFormat 复数块 / 选择块](#icu-messageformat-复数块--选择块)
- [模板注释](#模板注释)

## 分隔符规范

### 逻辑控制语句

使用 `<!--{ }-->`（HTML 注释包裹，浏览器预览时不破坏结构）

**适用于**：
- `if`, `for`, `foreach`, `loop`, `switch`
- `template`, `include`, `include_once`
- `php`, `set`

**示例**：
```html
<!--{if $condition}-->
<!--{loop $items as $item}-->
<!--{template header.zpte.htm}-->
```

### 变量输出

使用 `{ }`（简洁，不破坏结构）

**适用于**：
- `{$var}`, `{$array['key']}`
- `{|函数}`, `{|函数:'参数'}`, `{|Class::method}`（v1.19.0 函数输出）
- `{time}`, `{now}`, `{date}`（v1.19.0 起弃用——改用 `{|函数}`）
- `{echo}`, `{LANG}`

**示例**：
```html
{$user['name']}
{echo date('Y-m-d')}
{|date:'Y-m-d'}
{time}
```

### 定界符配置（任意可组合）

4 个定界符常量支持在 require 引擎之前预定义覆盖（未定义时使用上表默认值）：

```php
<?php
// 必须在 require Template.php 之前 define（引擎使用 defined() 守卫，不会覆盖外部预定义值）
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '[%');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', '%]');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '{$');
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '$}');

require_once 'Template.php';
```

**组合规则与自动消歧**——LOGIC 与 VAR 左定界符存在三种关系，引擎在词法层自动消歧：

| 关系 | 形态 | 示例 | 消歧规则 |
|------|------|------|----------|
| 分离 | 两者互不重叠 | `<!--{ }-->` + `{ }` | 纯位置判定：更靠前的候选获胜 |
| 同位 | 两者相同或互为前缀 | `{ }` + `{ }`、`[[ ]]` + `[[ ]]` | **输出形态优先**：`{$v}`/`{time}`/`{CONST}`/`{echo ...}`/`{LANG ...}`/`{|函数}`/管道识别成功 → 输出；否则 → 逻辑标签（`{if $x}` 走逻辑，CSS `{color:red}` 非指令名走文本） |
| 包含 | LOGIC_LEFT 以 VAR_LEFT 结尾 | `<!--{ }-->` + `{ }`、`[[{ }]]` + `{ }` | **LOGIC 先试**：完整配对且 body 首词是已知指令名 → 逻辑标签；否则若输出形态识别成功 → 按 VAR 处理（`[[{$v}]]` → `[[` 静态 + 输出 + `]]` 静态）；其余 → 指令字面保留 |

**编译期校验**（首次使用时）：任一定界符为空字符串或含 NUL 字节 → 明确报错终止。包含/同位形态允许配置（上表消歧兜底）。

**示例**（常用组合，语法面完全一致）：

```php
// 默认：HTML 注释包裹逻辑 + 花括号输出
// <!--{if $x}-->...<!--{/if}--> 与 {$v}

// 方括号（逻辑输出同形）
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '[[');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', ']]');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '[[']);
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', ']]');
// [[if $x]]...[[/if]] 与 [[$v]]

// 主流花括号风格（逻辑输出同形）
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '{');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', '}');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '{');
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '}');
// {if $x}...{/if} 与 {$v}、CSS {color:red} 保持静态

// 百分号标签 + 定界变量输出
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '[%');
define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', '%]');
define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '{$');
define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '$}');
// [%if $x%]...[%/if%] 与 {$$v$}
```

模板注释、空白控制修饰符、literal 块全部跟随 LOGIC 定界符适配：`[%* 注释 *%]`、`[%if $x-%]`、`[%literal%]...[%/literal%]`。

**已知限制**：
- LOGIC 与 VAR 同形（如都为 `{ }`）时，静态文本中的花括号必须配平（未配平的 `{` 会被当作残缺标签；配平但非指令名/输出形态的花括号——CSS/JS——保持静态字面，不受影响）
- 逻辑标签的 body 首词恰为输出形态（`$` 开头、`|` 紧跟左定界符、`time`/`now`/`date`/`echo`/`LANG`、全大写常量）时按输出生效——插件指令命名应避开这些形态
- is 测试语法的链式表达式/尾部条件不得包含右定界符首字符（默认 `}`——与默认组合历史行为一致）

## 变量输出

### 基本语法

```html
{$variable}                    <!-- 简单变量 -->
{$array['key']}               <!-- 数组访问 -->
{$object->property}           <!-- 对象属性 -->
{$array['key1']['key2']}      <!-- 多维数组 -->
{$object->method()->property} <!-- 方法链 -->
```

### 示例

```html
<!-- 输出用户信息 -->
<h1>{$user['name']}</h1>
<p>邮箱: {$user['email']}</p>
<p>年龄: {$user['profile']['age']}</p>
```

### HTML 转义（防止 XSS 攻击）

**转义策略**：
- **默认行为**：不转义（保持向后兼容）
- **自动转义**：可通过配置 `$GLOBALS['siteConf']['auto_escape'] = true` 启用自动转义
- **手动转义**：需要转义时手动添加 `|escape` 修饰符
- **禁用转义**：使用 `|raw` 过滤器可以禁用自动转义

**语法**：
```html
<!-- 转义：防止 XSS 攻击 -->
{$userInput|escape}

<!-- 不转义：系统生成的内容 -->
{$systemContent}

<!-- 自动转义（当 auto_escape=true 时） -->
{$userInput}  <!-- 自动转义 -->

<!-- 禁用自动转义（当 auto_escape=true 时） -->
{$systemContent|raw}  <!-- 不转义 -->
```

**使用场景**：

1. **用户输入（必须转义）**：
   ```html
   <!-- ✅ 正确：转义用户输入 -->
   用户名：{$username|escape}
   评论：{$comment|escape}
   搜索关键词：{$keyword|escape}
   ```

2. **系统内容（可不转义）**：
   ```html
   <!-- ✅ 可以：系统生成的内容 -->
   标题：{$title}
   描述：{$description}
   ```

3. **过滤器链**（支持多个过滤器串联）：
   ```html
   <!-- 可以组合多个过滤器，从左到右依次执行 -->
   {$username|upper|escape}              <!-- 先转大写，再转义 -->
   {$description|truncate:50|escape}    <!-- 先截断，再转义 -->
   {$text|lower|truncate:15|escape}     <!-- 先转小写，再截断，最后转义 -->
   ```
   
   **过滤器链执行顺序**：
   - 过滤器从左到右依次执行
   - 每个过滤器的输出作为下一个过滤器的输入
   - 例如：`{$var|upper|escape}` 会生成 `htmlspecialchars(strtoupper($var), ENT_QUOTES, 'UTF-8')`
   
   **引号参数支持**（参数中包含 `|` 字符时使用）：
   ```html
   {$var|truncate:"10|20"|escape}    <!-- 双引号：参数为 "10|20" -->
   {$var|truncate:'10|20'|escape}    <!-- 单引号：参数为 '10|20' -->
   {$var|truncate:10|escape}         <!-- 无引号：参数为 10（向后兼容） -->
   ```
   
   **说明**：
   - 当过滤器参数中包含 `|` 字符时，必须使用引号包裹参数
   - 支持单引号和双引号
   - 引号会自动移除，参数值传递给过滤器处理器
   - 支持转义的引号：`{$var|filter:"param\"value"|escape}`
   - 多参数按**顶层逗号**分隔——引号 / 括号内的逗号不拆分：`{$n|number_format:2,".",","}`
     的千分位实参 `","` 正确传递（输出 `1,234.57`）；`{$n|number_format:0}` 的
     `0` 是有效实参（零小数位，输出 `1,235`）

4. **集合管道过滤器**（数据变换管道，返回新集合，v1.19.0）：
   ```html
   {$rows|column:'name'}                                <!-- 列抽取（array_column） -->
   {$rows|filter:fn($r) => $r['score'] > 60}            <!-- 过滤（闭包，PHP 7.4+） -->
   {$rows|map:fn($r) => $r['name']}                     <!-- 映射（每个元素变换） -->
   {$nums|reduce:fn($a, $b) => $a + $b, 0}              <!-- 聚合归约（闭包, 初值） -->
   {$items|sort:fn($a, $b) => $a['id'] <=> $b['id']}    <!-- 排序（比较器闭包） -->
   {$names|map:'strtoupper'}                            <!-- 函数名字符串回调（PHP 5.6 兼容） -->
   ```
   
   **注意事项**：
   - 参数即 PHP 表达式，经编译期沙箱复检（V2-06 同门）后直嵌产物——零 eval；
   - 回调两种写法：**箭头函数** `fn($x) => …`（PHP 7.4+）或**函数名字符串**
     `'strtoupper'` / 裸函数名 `map:strtoupper`（PHP 5.6 兼容）。带花括号函数体的
     `function ($x) { return …; }` 形态与右定界符 `}` 冲突——编译期报
     「过滤器链表达式不是合法的 PHP 表达式」；
   - `map`/`filter` 保留关联键；`filter` 无参 = 真值过滤；`sort` 无比较器时值升序
     且保留键，带比较器时重建索引；
   - `reduce` 顶层逗号分割「回调, 初值」（省略初值默认 `0`；回调内含逗号由括号
     感知分割器正确处理）；
   - 回调表达式内的 `|`：括号内的位运算/嵌套调用**不切分**（如
     `map:fn($x) => ($x | 2)`）；**无括号位或是语法歧义**——`|` 同时是
     过滤器链分隔符，`fn($x) => $x | 2` 会被切成两段并报「未注册的
     过滤器: 2」，必须写括号形态 `($x | 2)`；
   - `column` 键省略引号时按字符串键处理（裸词惯例）；
   - 沙箱口径（含字符串回调的白名单边界）见 [安全指南](security.md#沙箱模式与策略对象)。

5. **json 过滤器**（数据转 JSON，JS 上下文安全）：
   ```html
   {$data|json}    <!-- 数组/对象/标量 → JSON 字面量，可直接嵌入 <script> -->
   ```
   
   **说明**：
   - 编译为 `json_encode(…, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)`：
     Unicode 原样保留，`< > & ' "` 全部 HEX 化——含 `</script>` 逃逸防护，产物可安全放进 `<script>` 块或 HTML 属性；
   - 数组 / 对象 / 标量均可；典型用途：把后端数据交给前端 JS、调试输出复杂结构；
   - 来源：`plugins/filters.php`（过滤器由插件提供，加载方式见 usage.md「过滤器」节）。

**自动转义配置**：

1. **启用自动转义**：
   ```php
   $GLOBALS['siteConf']['auto_escape'] = true;
   ```
   - 启用后，所有 `{$var}`（无过滤器）会自动转义
   - 所有 `{$var|filter}`（有过滤器但无 `escape` 和 `raw`）会自动添加转义
   - 使用 `{$var|raw}` 可以禁用自动转义

2. **显式关闭自动转义**：
   ```php
   $GLOBALS['siteConf']['auto_escape'] = false;
   ```
   - 显式关闭自动转义，行为与不设置相同

3. **不设置（默认）**：
   - 不设置 `auto_escape` 时，默认不自动转义（向后兼容）

**自动转义处理逻辑**：

| 语法 | auto_escape=true | auto_escape=false | auto_escape 不设置 |
|------|-----------------|------------------|------------------|
| `{$var}` | 自动转义 | 不转义 | 不转义 |
| `{$var\|escape}` | 转义 | 转义 | 转义 |
| `{$var\|raw}` | 不转义 | 不转义 | 不转义 |
| `{$var\|upper}` | 自动转义 | 不转义 | 不转义 |
| `{$var\|upper\|escape}` | 转义 | 转义 | 转义 |
| `{$var\|upper\|raw}` | 不转义 | 不转义 | 不转义 |

**转义实现**：
- 通过 `filters` 插件提供
- 实现方式：`htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`
- `raw` 过滤器用于禁用自动转义

**安全提示**：
- ⚠️ **用户输入必须转义**，防止 XSS 攻击
- ✅ **系统内容可不转义**，但需确保内容安全
- 🔒 **推荐启用自动转义**：`$GLOBALS['siteConf']['auto_escape'] = true`
- 📖 更多安全建议请参考 [安全指南](security.md)

## 点语法诊断（v1.20+）

`{$x.y}`（`$变量.裸键名`）形态自 **v1.20 起编译期报错**并给出迁移写法——
历史行为是运行时 Fatal（PHP 8 `Undefined constant`）或静默垃圾输出
（PHP 7.x Warning + assumed 'y'）：

```html
<!--  v1.19 及以前：运行时炸 / 静默垃圾 -->
{$item.name}
{$item.5}

<!--  v1.20 迁移写法 -->
{$item['name']}     <!-- 数组键 -->
{$item->name}       <!-- 对象属性 -->
{$item[5]}          <!-- 数字索引 -->
{$item . 5}         <!-- 字符串拼接（带空格）或 {$item}5（静态文本） -->
```

- **不受影响**：`$a . $b`（带空格连接）、`$a.$b`（变量连接）、`1.5`（浮点）、
  `$item['k']` / `$obj->p`（下标/箭头）全部照常。
- `Zpte::validate($tpl)` 同样产出点语法诊断（不中断），可用作 CI 闸门。

## literal 字面块

### 语法

```html
<!--{literal}-->
    此处内容逐字呈现：{$var}、<!--{if $x}-->、{$a|filter} 等模板语法
    一律不解析、不插值，适合展示模板语法本身或嵌入 JS 模板字符串。
<!--{/literal}-->
```

### 说明

- 字面内容经 nowdoc 隔离输出，零转义损耗（`$`、反斜杠、`{` 原样呈现）
- 块栈配对校验覆盖 literal//literal（缺失闭合编译期报模板行号）
- 沙箱模式与 strict_variables 等编译开关见下文"编译开关"

## 编译开关

| 开关 | 配置（siteConf / Engine config） | 说明 |
|---|---|---|
| 沙箱模式 | `tpl_sandbox => true` | 编译期禁用 `php`/`include`/`include_once` 指令与超全局访问（$_GET/$_POST/$_REQUEST/$_SERVER/$_COOKIE/$_FILES/$_ENV/$_SESSION），诊断含模板行号 |
| 严格变量 | `tpl_strict_variables => true` | 简单变量输出编译 isset 检查，未定义变量运行期告警（不中断渲染）；默认关闭（静默输出空） |
| 结构诊断 | `Zpte::validate($tpl)` | 收集全部结构错误返回诊断数组（不 halt），升级前存量模板批量预检 |
| 结构化诊断 | `Zpte::validateDetailed($tpl)` | 每条诊断含错误码（ZPTE100-107 / ZPTE110）/行号/修复建议/源码片段——IDE 与 CI 直接消费 |
| 运行时错误映射 | `tpl_error_map => true` | PHP 7+：outString 运行时异常包装为 ZpteRuntimeException，携带模板名与模板行号（source map 反查；默认关） |
| 编译锁超时 | `tpl_lock_timeout => 30` | 编译锁等待总超时（秒，默认 30）；超时降级无锁编译并 error_log 告警 |
| 包含深度上限 | `tpl_include_max_depth => 32` | template 指令嵌套包含深度上限（默认 32）；超限明确 halt，含包含环检测 |
| 产物语法 | `tpl_product_syntax => 'quote'`（默认，v1.20.0 起）/ `'heredoc'` / `'nowdoc'` / `'native'` | 编译产物静态块形态（四形态渲染输出逐字节一致）——quote 单引号 echo 合并形态（纯 PHP 产物零模式切换，v1.20.0 起默认）；heredoc 与历史产物形态一致（可选保留）；nowdoc 字面形态（零转义）；native PHP 原生内联 HTML + `<?php ?>` 岛形态（零转义）。渲染性能：**稳态（opcache 开启）四形态持平（100KB 单 worker 24.7-26.7K、6 worker 64-67K 渲染/s，±6%；200KB text-page 0.06–0.08ms）**；opcache 关闭/部署后 2s 保护窗仍有形态差异（CLI 200KB text-page：opcache-off quote 0.46 / heredoc 0.84 / nowdoc 0.67 / native 0.39，native -54%；prot2 0.46/0.92/0.65/0.35，-62%；FPM 同向，prot2 的 native 0.72 为离群值）——属部署窗重编译的真实成本，非探针假象；产物体积与编译速度有差异（quote 103KB/219µs vs heredoc 151KB/466µs）。开关值纳入缓存键签名，切换后不复用旧形态产物 |
| 新鲜度口径 | `tpl_freshness_mode => 'strict'`（默认）/ `'fast'` | v1.20.0：模板头 4KB 指纹的改写检出口径——strict（默认）指纹带 1s 固定窗 TTL + 元数据快路径（同 ctime 秒同 size 的 mtime 保持改写检出延迟 ≤1s，有界）；fast 跳过非 tie 分支指纹（aged 部署形态单 worker −27%）——CI 2317 类跨模板串扰两档均不重开（键含产物路径前缀）。typo 非 fast 值回落 strict |
| 错误语言 / 错误模式 | `tpl_error_lang => 'zh'`（默认）/ `'en'`；`tpl_error_mode => 'halt'`（默认）/ `'exception'` | v1.18.0：结构诊断文案语言（第三方语言包经 `registerErrorMessages()` 注册）；exception 模式下结构诊断改抛 `ZpteError`（进程内可捕获），halt 默认行为不变 |
| ICU 复数 locale | `tpl_default_locale => 'ru'` | v1.19.0：ICU 复数块（`{$n, plural, …}`）的 CLDR 类别判定语言，渲染时读取；未配置按英文式规则（n=1 → one） |
| 转义审计 | `php scripts/validate.php <目录> --audit [--json]` | v1.19.0：`{$…}` 输出点三分类（escaped / raw / unannotated）的信息性报告，退出码不受审计点影响；API `Zpte::audit()` 另覆盖 `{echo}` / `{\|…}` 直出面——详见 security.md |
| eval 兜底 | `tpl_eval_fallback`（设为 `false` 关闭） | 默认开：exec+opcache 双缺时用 eval 做语法兜底（**会完整执行一次编译产物**，与 include 副作用等价——含写操作的模板每编译周期双触发）；关闭后双缺环境降级为无法校验 + error_log 告警 |
| 跳过 exec 档语法检查 | `tpl_skip_exec_lint`（设为 `true` 声明） | 默认关：声明后 `check_syntax` 跳过 `php -l`（exec）档、opcache 档失败直接走 eval 兜底。供 php-wasm 等受限运行时声明——exec 函数存在但调用即抛 popen/proc_open 不支持异常（穿透运行时使请求挂起），必须从源头不调用；官方 playground 已声明 |

## 实例化 API（v1.9+，v1.10 起静态入口 @deprecated）

```php
$engine = Zpte::engine(array(
    'tplDir' => './templates/',
    'cacheDir' => './cache/',
    'auto_escape' => true,
    'tpl_sandbox' => true,
));
echo $engine->outString('hello.zpte.htm', array('name' => 'W'));  // 渲染（vars 显式传递）
$code = $engine->parse('{$x}');                              // 编译
$diags = $engine->validate($tpl);                            // 结构诊断
```

- `tplDir` / `cacheDir` 为实例便捷键：`cacheDir` 联动 siteConf 的 `tplCacheBaseDir`（未显式配置 `tplCacheBaseDir` 时取 `rtrim(cacheDir, '/') . '/'`；空字符串视为未配置，回退既有 siteConf），`tplDir` 联动 `tplBaseDir`（取其父目录）——siteConf 层面并无 `cacheDir` 键，缓存侧原生键为 `tplCacheBaseDir`（outHTML 另有 `cacheHTMLDir` 回退）
- 其余配置键与 siteConf 一致（auto_escape/tpl_sandbox/tpl_strict_variables/template_vars_mode 等）
- 实例真身类 `ZpteEngine`：可直接 `new ZpteEngine([...])`，或经 `Zpte::engine([...])` 工厂（v1.21.0 起 `Engine` 便捷别名废弃，统一用 `ZpteEngine`）
- **静态 API 全保留兼容（双轨并存）**；实例配置叠加 siteConf 执行、退出自动还原
- **v1.10 起静态编译/渲染入口（parse/out/outCache/outString 等）标记 @deprecated**：仅注释提示（IDE/静态分析可见），不删除、无运行时行为变化；移除时机另行公告

## autoescape 上下文转义块

> v1.17.0：全局默认转义开关 `setDefaultEscape('html')` / siteConf
> `tpl_default_escape`——{$var} 默认转义，`|raw` 豁免。详见
> security.md「默认转义开关」。

```html
<script>var s = <!--{autoescape js}-->{$userInput}<!--{/autoescape}-->;</script>
<a href="?q=<!--{autoescape url}-->{$q}<!--{/autoescape}-->">
```

- 上下文：`js`（json_encode HEX 全套）/ `url`（rawurlencode）/ `css`（白名单字符过滤）/ `html`（htmlspecialchars）
- 块内变量输出按上下文转义，优先于 auto_escape/strict_variables；上下文必须为四者之一（否则编译期报出模板行号，`validate()` 同样报告）
- 块内 `{LANG}` 与 `<!--{trans}-->` 的输出（含 trans 占位符值）同样按上下文转义
- 过滤器链中已显式使用 `|escape` 或 `|raw` 时不再叠加上下文转义（`{$v|escape}` 不会被转义两次）

## trans i18n 复数化块

```html
<!--{trans key="apples" count="$n" zero="无苹果" one="1 apple" other="%d apples"}-->
```

### ICU 完整复数（locale 属性）

添加可选 `locale` 属性启用 CLDR 基数类别选形——变体属性扩容
`two` / `few` / `many`（六档：zero/one/two/few/many/other），按语言
规则自动选档：

```html
<!--{trans key="apples" locale="ru" count="$n" one="1 статья" few="2-4 статьи" many="5+ статей" other="%d статей"}-->
```

- 规则覆盖常用语系：无复数系（zh/ja/ko/th/vi/id/ms）恒走 other；
  阿拉伯语六档；俄/乌/波兰 slavic 档；法系 one 含 0；葡系 0-1；
  英/德/西/意等 n=1 走 one；未知 locale 回落英文式
- 类别变体缺失时回退 `other`；`other` 缺失回落语言包字符串
  （语言包优先语义不变）；`%d` 与命名占位符照常替换
- 不写 `locale` 属性时保持传统三档（zero/one/other），产物形态与
  历史版本逐字节一致

- 语言包（$_LANG）键查找优先，命中时 `%d` 占位替换为 count；未命中回退 zero/one/other 三形态（count 表达式为任意 PHP 表达式）

## ICU MessageFormat 复数块 / 选择块

> 数据驱动的内联消息格式化（输出表达式形态）——文案内联在模板，不查
> 语言包键。与 `<!--{trans}-->`（键查语言包的翻译工作流）互补共存，
> 二者不合并。CLDR 六类别判定复用内核同一套规则（零外部依赖，
> 不引入 intl/MessageFormatter）。

### plural 复数块

```html
{$count, plural, =0 {暂无评论} one {1 条评论} other {# 条评论}}
```

- `count`：以 `$` 开头的合法 PHP 表达式（变量/数组下标/函数调用；
  管道过滤器形态非目标——`$list|count` 的 count 会解析为裸常量，
  需要计数用 `count($list)` 等预计算形态）
- selector：`=N` 精确档（数值匹配，优先于类别）+ CLDR 六类别
  `zero` / `one` / `two` / `few` / `many` / `other`
- `offset:N` 子句（可选，紧跟 plural 之后）：类别判定与 `=N` 精确档
  对**减去 N 后的值**判定（ICU TR35——「算上说话者」场景：`offset:1`
  下 count=1 命中 `=0` 档），`#` 占位符仍显示**原始 count**；N 为整数
  （可负）；select 块不支持 offset（出现即编译期诊断）
- `#` 占位符：编译为 count 表达式（`#` 即原始值；可多次出现）
- 分支文本按**普通文本编译**（与模板静态文本同待遇）；分支内嵌套模板
  表达式 `{$var}` 为非目标（ICU 口径：纯文本 + `#`）
- locale：经 siteConf `tpl_default_locale` 运行时读取（默认英文式回落；
  未知 locale 同样回落）

```html
<!-- autoescape 块内 # 输出走上下文转义 -->
<!--{autoescape html}-->{$h, plural, =0 {空} other {#}}<!--{/autoescape}-->
```

### select 选择块

精确词匹配 + `other` 兜底（非 CLDR 类别；分支文本无 `#` 语义）：

```html
{$gender, select, male {先生} female {女士} other {保密}}
```

### 结构校验

分支体未闭合（平衡扫描到 EOF）给出 `ZPTE110` 结构诊断；`validate()` 与编译期 fail-fast 同源报告。

**`other` 分支为必需**（ICU MessageFormat 规范 mandatory——Java ICU /
formatjs 同口径）：缺少时编译期与 validate 均报「缺少必需的 other
分支」语法错误（未匹配的 count/值将无分支可走；`=N` 精确档不替代
other）。

### 非目标（v2 备忘）

- `offset:`（`#` 偏移量）
- 分支内嵌套模板表达式（`{$var}` 按字面输出）
- intl/MessageFormatter 等外部依赖

## 循环

> 📖 **详细文档**：查看 [Loop 指令完整特性文档](loop.md) 获取完整的功能说明、25个使用示例和边界测试用例。

### 基本循环语法

Zpte 支持多种循环格式，按以下顺序匹配（从具体到抽象）：

**支持的格式（共6种）：**

1. `<!--{loop $arr AS $key => $value}-->` - 带 AS 和 =>
2. `<!--{loop $arr AS $key $value}-->` - 带 AS 和 key value
3. `<!--{loop $arr AS $value}-->` - 带 AS 和 value
4. `<!--{loop $arr $key => $value}-->` - 带 =>
5. `<!--{loop $arr $key $value}-->` - 带 key value
6. `<!--{loop $arr $value}-->` - 仅 value

**注意**：所有格式都自动提供 `$_zpte_loop` 对象，无需手动指定参数。

### 基本示例

```html
<!-- loop 循环 -->
<!--{loop $items as $item}-->
    <li>{$item}</li>
<!--{/loop}-->

<!-- loop 循环（带键值） -->
<!--{loop $items $k $v}-->
    <p>{$k}: {$v}</p>
<!--{/loop}-->

<!-- loop 循环（AS 语法） -->
<!--{loop $items AS $key => $value}-->
    <p>{$key}: {$value}</p>
<!--{/loop}-->

<!-- loop-else（空数组处理） -->
<!--{loop array() as $v}-->
    <li>{$v}</li>
<!--{loop-else}-->
    <p>没有数据</p>
<!--{/loop}-->

<!-- for 循环 -->
<!--{for $i = 0; $i < 100; $i++}-->
    <span>{$i}</span>
<!--{/for}-->

<!-- for-else（零次迭代时执行——与 loop-else / foreach-else 统一，v1.19.0） -->
<!--{for $i = 0; $i < count($items); $i++}-->
    <span>{$items[$i]}</span>
<!--{for-else}-->
    <p>没有数据</p>
<!--{/for}-->

<!-- 嵌套循环 -->
<!--{loop $categories as $category}-->
    <h3>{$category['name']}</h3>
    <ul>
        <!--{loop $category['items'] as $item}-->
            <li>{$item['name']} - {$item['price']}</li>
        <!--{/loop}-->
    </ul>
<!--{/loop}-->

<!-- foreach 循环 -->
<!--{foreach $items as $item}-->
    <li>{$item}</li>
<!--{/foreach}-->
```

### 循环索引信息（$_zpte_loop 对象）

所有 `loop` 循环都会自动提供 `$_zpte_loop` 对象，包含循环索引信息。

**基本用法：**

```html
<!--{loop $items AS $item}-->
    <!-- 自动提供 $_zpte_loop 对象 -->
    索引: {$_zpte_loop->index}        <!-- 从 0 开始 -->
    迭代: {$_zpte_loop->iteration}   <!-- 从 1 开始 -->
    第一个: {$_zpte_loop->first}      <!-- true/false -->
    最后一个: {$_zpte_loop->last}    <!-- true/false -->
    总数: {$_zpte_loop->length}       <!-- 数组长度 -->
    偶数: {$_zpte_loop->even}         <!-- true/false -->
    奇数: {$_zpte_loop->odd}          <!-- true/false -->
    剩余: {$_zpte_loop->remaining}    <!-- 剩余迭代次数 -->
    
    <div class="item-{$_zpte_loop->index}">
        {$item}
        <!--{if $_zpte_loop->first}-->(第一个)<!--{/if}-->
        <!--{if $_zpte_loop->last}-->(最后一个)<!--{/if}-->
    </div>
<!--{/loop}-->
```

**循环信息属性说明：**

- `$_zpte_loop->index` - 当前索引（从 0 开始）
- `$_zpte_loop->iteration` - 当前迭代次数（从 1 开始）
- `$_zpte_loop->first` - 是否为第一次迭代（布尔值）
- `$_zpte_loop->last` - 是否为最后一次迭代（布尔值）
- `$_zpte_loop->length` - 数组总长度
- `$_zpte_loop->even` - 是否为偶数索引（布尔值，用于交替样式）
- `$_zpte_loop->odd` - 是否为奇数索引（布尔值，用于交替样式）
- `$_zpte_loop->remaining` - 剩余迭代次数
- `$_zpte_loop->parent` - 父循环对象（嵌套循环时，最外层为 null）

**嵌套循环示例：**

```html
<!--{loop $users AS $user}-->
    <div class="user-{$_zpte_loop->index}">
        <h3>{$user['name']}</h3>
        
        <!--{loop $user['posts'] AS $post}-->
            <div class="post-{$_zpte_loop->index}">
                用户索引: {$_zpte_loop->parent->index}  <!-- 访问外层 -->
                文章索引: {$_zpte_loop->index}          <!-- 访问内层 -->
                {$post['title']}
            </div>
        <!--{/loop}-->
    </div>
<!--{/loop}-->
```

**向后兼容：**

`name` 参数已废弃，但仍支持（向后兼容）。推荐使用 `$_zpte_loop` 对象：

```html
<!--{loop $items AS $item}-->
    <!-- 只循环数据，不生成循环信息变量 -->
    <div>{$item}</div>
<!--{/loop}-->
```

## 条件判断

### if/elseif/else

```html
<!--{if $condition}-->
    <p>条件为真</p>
<!--{elseif $other > 100}-->
    <p>其他条件</p>
<!--{else}-->
    <p>默认</p>
<!--{/if}-->
```

### 支持表达式

条件判断支持完整的 PHP 表达式：

```html
<!--{if $user['age'] >= 18 && $user['status'] == 'active'}-->
    <p>成年活跃用户</p>
<!--{/if}-->
```

### 模板测试（Tests）语法

提供便捷的变量测试语法，提高代码可读性：

#### 基本语法

```html
<!--{if $var is empty}-->        <!-- 检查变量是否为空 -->
<!--{if $var is not empty}-->   <!-- 检查变量是否不为空 -->
<!--{if $var is null}-->        <!-- 检查变量是否为 null -->
<!--{if $var is not null}-->    <!-- 检查变量是否不为 null -->
<!--{if $var is array}-->       <!-- 检查变量是否为数组 -->
<!--{if $var is not array}-->   <!-- 检查变量是否不为数组 -->
<!--{if $var is object}-->      <!-- 检查变量是否为对象 -->
<!--{if $var is not object}-->  <!-- 检查变量是否不为对象 -->
```

#### 支持的测试类型

| 语法 | PHP 转换 | 说明 |
|------|---------|------|
| `$var is empty` | `empty($var)` | 检查变量是否为空 |
| `$var is not empty` | `!empty($var)` | 检查变量是否不为空 |
| `$var is null` | `$var === null` | 检查变量是否为 null |
| `$var is not null` | `$var !== null` | 检查变量是否不为 null |
| `$var is array` | `is_array($var)` | 检查变量是否为数组 |
| `$var is not array` | `!is_array($var)` | 检查变量是否不为数组 |
| `$var is object` | `is_object($var)` | 检查变量是否为对象 |
| `$var is not object` | `!is_object($var)` | 检查变量是否不为对象 |
| `$var is int` | `is_int($var)` | 检查变量是否为整数 |
| `$var is not int` | `!is_int($var)` | 检查变量是否不为整数 |
| `$var is string` | `is_string($var)` | 检查变量是否为字符串 |
| `$var is not string` | `!is_string($var)` | 检查变量是否不为字符串 |
| `$var is bool` | `is_bool($var)` | 检查变量是否为布尔 |
| `$var is not bool` | `!is_bool($var)` | 检查变量是否不为布尔 |
| `$var is float` | `is_float($var)` | 检查变量是否为浮点 |
| `$var is not float` | `!is_float($var)` | 检查变量是否不为浮点 |
| `$var is numeric` | `is_numeric($var)` | 检查变量是否为数字（含数字字符串） |
| `$var is not numeric` | `!is_numeric($var)` | 检查变量是否不为数字 |
| `$var is callable` | `is_callable($var)` | 检查变量是否可调用（函数名/闭包/可调用数组） |
| `$var is not callable` | `!is_callable($var)` | 检查变量是否不可调用 |
| `$var is scalar` | `is_scalar($var)` | 检查变量是否为标量（int/float/string/bool） |
| `$var is not scalar` | `!is_scalar($var)` | 检查变量是否不为标量 |

> is 测试是编译期重写的语法糖——等价 PHP 原生写法（右列）在表达式中始终可用，
> 两者可任选；链式（`$a is int and $b is string`）与省略主语组合
>（`$a is int and is not string`）对新旧类型同样适用。

#### 链式语法

支持使用 `and`/`&&` 或 `or`/`||` 连接多个测试：

```html
<!-- 使用 and 连接符 -->
<!--{if $var is array and is not empty}-->
    <p>数组且不为空</p>
<!--{/if}-->

<!-- 使用 && 连接符（等同于 and） -->
<!--{if $var is array && is not empty}-->
    <p>数组且不为空</p>
<!--{/if}-->

<!-- 使用 or 连接符 -->
<!--{if $var is null or is empty}-->
    <p>为 null 或为空</p>
<!--{/if}-->

<!-- 使用 || 连接符（等同于 or） -->
<!--{if $var is null || is empty}-->
    <p>为 null 或为空</p>
<!--{/if}-->
```

**链式语法说明：**
- `and` 等同于 `&&`，`or` 等同于 `||`
- 第二个测试可以省略变量，自动使用第一个测试的变量
- 支持 `is not` 否定形式

#### 使用示例

```html
<!-- 检查用户是否存在 -->
<!--{if $user is not null}-->
    <h1>欢迎，{$user['name']}！</h1>
<!--{else}-->
    <p>请先登录</p>
<!--{/if}-->

<!-- 检查数组是否存在且不为空 -->
<!--{if $items is array and is not empty}-->
    <ul>
        <!--{loop $items as $item}-->
            <li>{$item}</li>
        <!--{/loop}-->
    </ul>
<!--{else}-->
    <p>暂无数据</p>
<!--{/if}-->

<!-- 检查变量类型 -->
<!--{if $data is array}-->
    <p>数据是数组</p>
<!--{elseif $data is object}-->
    <p>数据是对象</p>
<!--{else}-->
    <p>数据是其他类型</p>
<!--{/if}-->
```

#### 注意事项

1. **`is` 测试之后可直接拼接普通 PHP 表达式（含函数调用）**
   ```html
   <!-- ✅ 正确：is 测试在句首，其后任意表达式原样拼接 -->
   <!--{if $var is array && !empty($var)}-->
   <!--{if $var is empty or ($other > 1 and $other < 9)}-->
   ```

2. **编译时转换**：`is` 测试语法会在编译时转换为标准的 PHP 表达式，运行时零开销

3. **与标准 PHP 表达式混合**：`is` 测试必须位于语句开头，其后可用 `and`/`or`/`&&`/`||` 连接任意普通表达式（含括号组合）
4. **`is` 测试不支持用括号包裹**（`($a is empty)`、`!($a is empty)`）——转换器只识别语句头部的裸形态；
   需要括号语义时改写为等价 PHP 原生表达式（`empty($a)` / `!empty($a)`）
5. **`is` 测试仅支持简单变量与数组下标**（`$a`、`$a['k']`）——属性访问（`$obj->prop is empty`）
   请用原生写法（`empty($obj->prop)`）
   ```html
   <!-- ✅ 正确：is 测试在句首 + 任意连接符 -->
   <!--{if $var is empty or $other > 1}-->
   <!--{if $var is array && count($var) > 0}-->
   <!--{if $var is not empty or ($status == 1 and $level < 9)}-->
   
   <!-- ❌ 错误：is 测试不在句首（普通条件在前）——不支持，
        该写法整句原样保留，由编译期语法检查明确报错 -->
   <!--{if $other > 1 and $var is empty}-->
   <!-- ✅ 正确：改写为 is 测试在句首 -->
   <!--{if $var is empty and $other > 1}-->
   ```

## Switch 语句

### 基本语法

```html
<!--{switch $value}-->
    <!--{case 1}-->
        <p>值为 1</p>
    <!--{break-case 2}-->
        <p>值为 2</p>
    <!--{break-default}-->
        <p>默认值</p>
    <!--{default}-->
        <p>其他默认值</p>
<!--{/switch}-->
```

### 特性说明

- `switch` 和 `case` 支持表达式，如 `<!--{switch $x + 1}-->`、`<!--{case $y * 2}-->`
- `switch` 表达式支持一层嵌套括号（如 `<!--{switch strtolower($x)}-->`），
  双层以上嵌套括号暂不支持
- `break-case` 用于 fall-through：break 后继续执行下一个 case
- `break-default` 用于 fall-through：break 后继续执行 default
- `break` 用于跳出当前 case
- `continue` 在 switch 中无效，仅用于循环
- 首个 `case`/`default` 之前只允许空白（自动忽略）；出现输出内容或其他指令时编译期明确报错
  （不再生成非法 PHP），`validate()` 也会报告结构问题
- 空 switch（没有任何 case）是合法的，只输出 switch 前后的内容
- switch 体首个分支写成 `break-case`/`break-default` 时降级为普通 `case`/`default`
  （没有前置分支可跳出）

### 示例

```html
<!--{switch $status}-->
    <!--{case 'active'}-->
        <span class="active">活跃</span>
    <!--{break-case 'pending'}-->
        <span class="pending">待审核</span>
    <!--{break-default}-->
        <span class="inactive">未激活</span>
    <!--{default}-->
        <span>未知状态</span>
<!--{/switch}-->
```

## 模板继承

模板继承功能允许子模板继承父模板，并覆盖或扩展父模板中的内容块，减少重复代码，提高模板的可维护性。

**使用前需要加载插件**：
```php
require_once 'plugins/template-inheritance.php';
```

### extends 指令

声明模板继承关系，必须在模板的第一行（忽略空白和注释）：

```html
<!--{extends base.zpte.htm}-->
```

**说明**：
- `extends` 指令必须在模板的第一行（UTF-8 BOM 会被自动剥离，不破坏该判定）
- `extends` 前存在文本内容时编译期明确报错（历史实现静默失效并丢弃 block 内容）
- 支持相对路径和绝对路径
- 支持字符串字面量：`<!--{extends 'base.zpte.htm'}-->` 或 `<!--{extends "base.zpte.htm"}-->`

### block 指令

定义可覆盖的内容块：

```html
<!--{block name="content"}-->
    默认内容
<!--{/block}-->
```

**说明**：
- `name` 属性指定 block 名称
- block 可以有默认内容（当子模板不覆盖时使用）
- 支持 `append` 和 `prepend` 模式

### parent 调用

在子模板的 block 中调用父模板的 block 内容：

```html
<!--{block name="content"}-->
    <p>子模板内容</p>
    <!--{parent}-->  <!-- 调用父模板的 block 内容 -->
<!--{/block}-->
```

### append 和 prepend 模式

**append 模式**：在父模板内容后追加：

```html
<!--{block name="header" append}-->
    <nav>导航菜单</nav>
<!--{/block}-->
```

**prepend 模式**：在父模板内容前追加：

```html
<!--{block name="header" prepend}-->
    <nav>导航菜单</nav>
<!--{/block}-->
```

### 完整示例

**父模板 base.zpte.htm**：
```html
<!DOCTYPE html>
<html>
<head>
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
</head>
<body>
    <header><!--{block name="header"}-->默认头部<!--{/block}--></header>
    <main><!--{block name="content"}-->默认内容<!--{/block}--></main>
    <footer><!--{block name="footer"}-->默认底部<!--{/block}--></footer>
</body>
</html>
```

**子模板 page.zpte.htm**：
```html
<!--{extends base.zpte.htm}-->

<!--{block name="title"}-->页面标题<!--{/block}-->

<!--{block name="content"}-->
    <p>页面内容</p>
    <!--{parent}-->  <!-- 调用父模板的块内容 -->
<!--{/block}-->
```

### 多层继承

支持多层继承（A extends B, B extends C）：

```html
<!-- layout.zpte.htm -->
<!DOCTYPE html>
<html>
<head><!--{block name="head"}--><!--{/block}--></head>
<body><!--{block name="body"}--><!--{/block}--></body>
</html>

<!-- base.zpte.htm -->
<!--{extends layout.zpte.htm}-->
<!--{block name="head"}-->
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
<!--{/block}-->

<!-- page.zpte.htm -->
<!--{extends base.zpte.htm}-->
<!--{block name="title"}-->页面标题<!--{/block}-->
```

### 注意事项

1. **extends 位置**：`extends` 指令必须在模板的第一行（忽略空白和注释）
2. **block 名称**：block 名称在同一模板中必须唯一
3. **parent 调用**：只能在 block 内使用，不能在 block 外使用
4. **性能考虑**：多层继承会增加解析时间，建议不超过 3 层
5. **循环继承检测**：系统会自动检测并阻止循环继承

**更多信息**：
- 示例代码：`examples/template_inheritance_demo.php`
- 单元测试：`test/TemplateInheritanceTest.php`

## 模板片段缓存

### 基本语法

```html
<!--{cache key="缓存键" time="缓存时间（秒）"}-->
    要缓存的内容
<!--{/cache}-->
```

### 完整语法（支持所有属性）

```html
<!--{cache key="缓存键" time="缓存时间（秒）" if="条件表达式" tags="标签1,标签2" depends="依赖版本"}-->
    要缓存的内容
<!--{/cache}-->
```

**参数说明**：
- `key`：缓存键（必填），可以是字符串字面量或变量（如 `$cacheKey`）
- `time`：缓存时间（可选），单位：秒，默认 3600 秒（1小时），可以是数字或变量（如 `$cacheTime`）
- `if`：条件表达式（可选），只有条件为真时才缓存，否则直接执行内容
- `tags`：缓存标签（可选），逗号分隔，用于批量清除缓存（如 `"user,profile"`）
- `depends`：缓存依赖（可选），当依赖值变化时，缓存自动失效（如 `$userVersion`）

### 使用示例

**基本用法**：
```html
<!--{cache key="user_list" time="3600"}-->
    <div>用户列表内容</div>
<!--{/cache}-->
```

**动态缓存键和时间**：
```html
<!--{cache key="$dynamicKey" time="$cacheTime"}-->
    <div>动态缓存键和时间</div>
<!--{/cache}-->
```

**条件缓存**：
```html
<!--{cache key="user_profile" time="7200" if="$isLoggedIn"}-->
    <div>只有登录用户才缓存</div>
<!--{/cache}-->
```

**缓存标签（批量清除）**：
```html
<!--{cache key="product_list" time="3600" tags="product,catalog"}-->
    <div>产品列表（可批量清除）</div>
<!--{/cache}-->
```

**缓存依赖（自动失效）**：
```html
<!--{cache key="user_data" time="3600" depends="$userVersion"}-->
    <div>用户数据（依赖版本号，版本变化时自动失效）</div>
<!--{/cache}-->
```

**嵌套缓存**：
```html
<!--{cache key="outer" time="3600"}-->
    <div>外层缓存
        <!--{cache key="inner" time="1800"}-->
            <div>内层缓存</div>
        <!--{/cache}-->
    </div>
<!--{/cache}-->
```

### 高级配置

**启用缓存压缩**（可选，默认关闭）：
```php
// 在 PHP 代码中定义
define('ZTE_FRAGMENT_CACHE_COMPRESS', true);
define('ZTE_FRAGMENT_CACHE_COMPRESS_THRESHOLD', 10240); // 只压缩大于 10KB 的内容
```

**启用辅助函数模式**（可选，默认关闭）：
```php
// 在 PHP 代码中定义
define('ZTE_FRAGMENT_CACHE_USE_HELPER', true);
```

**启用调试模式**（可选，默认关闭；v1.18.0 起规范门禁名为 `ZPTE_FRAGMENT_CACHE_DEBUG`，旧名 `ZTE_FRAGMENT_CACHE_DEBUG` 任一开启即生效）：
```php
// 在 PHP 代码中定义
define('ZPTE_FRAGMENT_CACHE_DEBUG', true);
```

### 缓存管理 API

**按标签清除缓存**：
```php
require_once 'plugins/fragment-cache.php';
zpte_clear_cache_by_tag('product'); // 清除所有带 'product' 标签的缓存
```

**清除所有片段缓存**：
```php
zpte_clear_all_fragment_cache();
```

**获取缓存统计**（需要启用调试模式；`zpte_get_fragment_cache_stats()` 为 v1.18.0 规范名，旧名 `zte_get_fragment_cache_stats()` 为 @deprecated 兼容包装）：
```php
$stats = zpte_get_fragment_cache_stats();
// 返回：['hit' => 10, 'miss' => 5, 'skip' => 2, 'keys' => [...], 'hit_rate' => 58.82]
```

**重置统计**：
```php
zpte_reset_fragment_cache_stats();
```

### 注意事项

1. **缓存目录**：缓存文件存储在「缓存基目录/fragments/」下——缓存基目录取显式传入的 `$cacheDir` 参数，为空时回退 siteConf 的 `tplCacheBaseDir`（Engine 实例的 `cacheDir` 便捷键同样联动到该键）
2. **缓存键唯一性**：确保不同模板使用不同的缓存键，避免冲突
3. **依赖变化**：`depends` 属性值变化时，缓存会自动失效
4. **条件缓存**：`if` 条件为假时，内容会执行但不缓存
5. **嵌套缓存**：支持多层嵌套，内层缓存独立于外层缓存
6. **性能优化**：缓存键计算已优化，固定部分在编译时计算

**更多信息**：

## 模板包含

### 基本语法

```html
<!--{template header.zpte.htm}-->
<!--{template ../common/footer.zpte.htm}-->
```

### 路径规则

**注意**：子模板的路径按父模板的相对路径计算。

例如目录结构：
```
common/
  ├── header.zpte.htm
  └── footer.zpte.htm
index/
  ├── index.zpte.htm
  └── menu.zpte.htm
```

在 `index/index.zpte.htm` 中：
```html
<!--{template ../common/header.zpte.htm}-->
<!--{template menu.zpte.htm}-->
<!--{template ../common/footer.zpte.htm}-->
```

## 组件与槽（component / slot / embed）

> 组件 = 可复用的模板单元（组件模板 + 调用方两侧），槽 = 组件的内容注入点。
> 语义对齐业界通行组件模型：attrs 注入组件模板作用域、槽内容在消费方
> 作用域先渲染后注入、组件可任意嵌套。

### 消费方语法

```html
<!--{component name="alert.zpte.htm" type="danger"}-->
    磁盘空间不足！
    <!--{slot name="footer"}-->请清理临时目录<!--{/slot}-->
<!--{/component}-->
```

- `name`：组件模板路径（tplDir 相对，与 `template` 指令同口径）；
- 其余 `k="v"` 属性：组件变量（**仅字符串标量**，组件模板作用域可用——
  无表达式求值，沙箱零绕过面）；
- 槽标签之外的体内容 = 默认槽（`_`）；`<!--{slot name="x"}-->` 定义具名槽；
- `embed` 为 `component` 同义指令（闭合标签同样用 `<!--{/embed}-->`）。

### 组件模板语法

文件 `alert.zpte.htm`（组件模板）：

```html
<div class="alert-{$type}">
    <!--{slot}-->（无内容）<!--{/slot}-->
    <footer><!--{slot name="footer"}-->（无页脚）<!--{/slot}--></footer>
</div>
```

组件模板内的 `<!--{slot}-->` 为**落点**：渲染时输出调用方注入的槽内容，
未注入则输出槽标签自身的内容（默认值）。

### 渲染语义

| 行为 | 规则 |
|------|------|
| 槽内容求值 | 在**消费方作用域**先渲染后注入（`{$var}` 读调用方变量） |
| attrs 作用域 | 组件模板内 `{$type}` 等读调用方传的属性（`include` 同款变量隔离） |
| 未注入落点 | 输出槽标签自身内容（默认值降级） |
| 注入无落点 | 静默丢弃（透传链需组件模板内显式转发） |
| 组件外 slot | 内容透传（误用降级，不报错） |
| 缺 `name` | 输出 `<!-- ZPTE component: 缺少 name 属性 -->` 诊断注释 |
| 异常恢复 | 捕获期异常可能残留组件栈与 ob 层——调用方 catch 后调用
  `zpte_component_stack_reset()` 显式清栈（长驻进程请求边界同）；常规
  CGI/每请求进程无需调用 |

### 嵌套

组件可任意嵌套（槽内容里再用 `component`、组件模板里再用 `component`）。
运行时单栈配对：begin 捕获 → render 弹出转渲染帧，slot 按栈顶帧类型路由——
内层组件的落点读内层注入，外层槽互不串扰。

```html
<!--{component name="outer.zpte.htm"}-->页面主内容
    <!--{slot name="footer"}-->页面页脚<!--{/slot}-->
<!--{/component}-->
```

### 注意事项

- 槽名区分大小写；同名槽多次捕获按出现顺序追加；
- 组件模板路径经引擎 `includeTemplate` 同口径解析（模板目录基准与
  相对规则以 include/includeTemplate 文档为准）；
- 槽内容与 attrs 均经默认转义口径输出（与页面其余输出一致）；
- 渲染经独立引擎实例 `includeTemplate`（变量隔离；路径守护与沙箱
  沿用引擎 include 通道既有口径）。

## 文件包含

> `include` 包含的是 **PHP 文件**（按 PHP 语义执行）——不是模板文件。
> 需要包含并渲染子模板请用 `template` 指令（模板会编译执行）。

### include/include_once

```html
<!--{include helper.php}-->
<!--{include_once helper.php}-->
```

**注意**：包含的文件必须是 PHP 文件，会被直接执行。

## 表达式和 PHP 代码

### echo 表达式

```html
{echo date('Y-m-d H:i:s')}
{echo $a ? 'a' : 'b'}
{echo xxx($aaa, $bbb)}
```

> 纯函数调用形态可用 [函数输出（{|…}）](#函数输出) 改写（v1.19.0）：
> `{echo date('Y-m-d H:i:s')}` ≡ `{|date:'Y-m-d H:i:s'}`——`{|…}` 可直接接过滤器链，
> 且在沙箱下 fail-closed；`{echo}` 保留不弃用。

### PHP 代码块

```html
<!--{php}-->
    if ($a) { 
        echo 'a'; 
    }
<!--{/php}-->
```

### set 变量

```html
<!--{set $var = 'value'}-->
<!--{set $count = count($items)}-->
```

## 函数输出（{|…}）

> v1.19.0 新增。把 PHP 函数 / 静态方法的返回值直接输出——`{` 后紧跟 `|` 是零歧义
> 标记（与既有输出形态前缀互斥），并可作为过滤器链的链首。

### 语法

```html
{|函数[:参数|(参数)]|过滤器[:参数]...}
```

- **无参数函数**：`{|getcwd}` → `echo getcwd();`
- **冒号参数**：`{|date:'Y-m-d'}` → `echo date('Y-m-d');`
- **括号参数**：`{|trim("  abc  ")}` → `echo trim("  abc  ");`
- **静态方法**：`{|Helper::shout:'hi'|upper}` → `echo strtoupper(Helper::shout('hi'));`
- **过滤器链**：`{|getcwd|upper|lower}` → `echo strtolower(strtoupper(getcwd()));`

**函数形态**：函数名（`getcwd` / `time` / `date` / `memory_get_usage` …）或静态方法
`Class::method`——类名可含命名空间（`App\Support\Str::upper`），可带前导 `\`。

**参数双形态**（产物同构：`{|date:'Y-m-d'}` ≡ `{|date('Y-m-d')}`）：

- 冒号参数：沿用过滤器参数语法，参数是原生 PHP 实参表——字面量 / 表达式 /
  逗号分隔多实参，如 `{|date:'Y-m-d', $ts}`、`{|round:3.14159, 2}`
- 括号参数：函数原生括号，原样保留——`{|trim("  abc  ")}`、`{|round(sqrt(16), 1)}`

**过滤器链**：`{|getcwd|upper|lower}` 与 `{$var|filter}` 完全同构——内置过滤器与
`registerFunction` 注册的过滤器都可用，带参数写法相同（`{|str_repeat:'a', 5|truncate:3}`）。
体内与链段首尾空白容忍：`{| getcwd | upper }`。

### 标签体边界（平衡扫描）

标签体按「引号感知 + 括号成对」扫描到右定界符，**参数字面量里的 `}` 与 `|` 不会
截断标签**：

```html
{|str_replace('}', '', $s)}      <!-- 字面量里的 } 不截断标签 -->
{|str_replace('|', '-', $s)}     <!-- 字面量里的 | 不切分过滤器链 -->
{|round($x|1, 2)}                <!-- 括号内的位运算 | 不切分 -->
```

只有**顶层**（引号外、括号外）的 `|` 是过滤器链分隔符。未闭合（扫描到文末）或
括号不配对 → 编译期 halt（含行号）；`validate()` / `validateDetailed()` 同源诊断
（`ZPTE100` 族）。

> 已知边界（与 `set` / `if` 指令体相同）：实参的字符串字面量里若出现完整的模板
> 标签形态（如 `{|str_replace('{$v|upper}', '', $src)}`），会被产物级插件正则二次
> 匹配而破坏产物——请用 `<!--{literal}-->` 块或字符串拼接规避。

### 转义语义

`{|函数}` 与 `{echo 函数();}` 完全同级；带过滤器链时与 `{$var|filter}` 同构：

- **无链**：直出；`autoescape` 块 / 默认转义（`setDefaultEscape`）上下文内按上下文
  转义（同 `{echo}`；legacy `auto_escape` 不作用于无链形态——与 `{echo}` 一致）
- **带链**：`auto_escape` 追加转义、`|raw` 逐输出豁免、`|escape` 显式转义、
  `autoescape` 上下文生效——与管道形态逐条相同

输出用户数据请显式加 `|escape` 或处于转义上下文内。

### 安全

- 调用表达式（函数名 + 参数）整体经 `checkExpressionAllowed()`——与 `{echo}` 同一
  安全门：超全局 / 危险语言构造（沙箱开启即拒绝）、策略白名单
  （`tpl_sandbox_policy`：函数 / 静态调用逐项校验，未列出即编译期拒绝）
- **沙箱 fail-closed**：`tpl_sandbox=true` 但未配置 `tpl_sandbox_policy` 时，
  `{|…}` 的函数 / 静态调用整体拒绝（`{|}` 是纯调用面；需要时请配置白名单）
- 引擎**不预检**函数 / 类 / 方法是否存在：语法合法即编译，运行时错误归用户
  （与 `{echo}` 同哲学）
- 链上未注册的过滤器 → 编译期 halt（与 `{$var|filter}` 同款诊断）

### 与既有写法的关系（弃用迁移）

| 旧写法 | 状态（v1.19.0） | 替代写法 |
|---|---|---|
| `{time}` | 弃用（策略②：编译期通知 + 当前版本功能保留，下个 MINOR 移除） | `{`\|time}` |
| `{now}` | 弃用 | `{`\|date:'Y-m-d H:i:s'}` |
| `{date "Y-m-d"}` | 弃用 | `{`\|date:'Y-m-d'}` |
| `{CONST_NAME}` | 弃用 | `{`\|constant:'CONST_NAME'}` / `{'CONST_NAME'\|constant}` / `{echo constant('CONST_NAME')}` |
| `{echo expr}` | 保留 | — |
| `{LANG key}` | 保留 | — |

弃用形态编译时经 `addDeprecation()` 触发 `E_USER_DEPRECATED`（`@` 抑制，默认
静默），并计入 `Zpte::getDeprecations()`（键 `output:time` /
`output:now` / `output:date` / `output:const`，同键每进程一次）——debug-bar 与
CI 可程序化消费。

> **兼容性提示**：`{|` 此前是普通文本，升级后成为语法标记——模板里需要字面输出
> `{|…}` 时请放入 `<!--{literal}-->` 块或代码栅栏，或改用自定义定界符。

## 时间函数

> ⚠️ **v1.19.0 起弃用**（编译时触发弃用通知；当前版本功能保留，下一个 MINOR 版本
> 移除）：`{time}` / `{now}` / `{date "格式"}` 由 [函数输出（{|…}）](#函数输出)
> 取代——`{`|time}`、`{`|date:'Y-m-d H:i:s'}`、`{`|date:'格式'}`。

### time

输出当前时间戳（弃用，改用 `{|time}`）：

```html
{time}
{|time}                 <!-- v1.19.0 替代写法 -->
```

### now

输出当前日期时间（格式：Y-m-d H:i:s；弃用，改用 `{|date:'Y-m-d H:i:s'}`）：

```html
{now}
{|date:'Y-m-d H:i:s'}   <!-- v1.19.0 替代写法 -->
```

### date

输出格式化日期（弃用，改用 `{|date:'格式'}`）：

```html
{date "Y-m-d"}
{date 'Y-m-d H:i:s'}    <!-- 支持单引号 -->
{|date:'Y-m-d'}         <!-- v1.19.0 替代写法 -->
```

## PHP 常量

输出 PHP 常量（全大写+下划线）——**v1.19.0 起弃用**（编译时触发弃用通知；当前版本
功能保留，下一个 MINOR 版本移除）：

```html
{PHP_VERSION}       <!-- 输出 PHP 版本 -->
{CONSTANT_NAME}     <!-- 输出任何 PHP 常量 -->
```

**替代写法**（三种并存，输出一致）：

```html
{|constant:'PHP_VERSION'}         <!-- 函数通道：见「函数输出（{|…}）」 -->
{'PHP_VERSION'|constant}          <!-- 过滤器通道：constant 过滤器 -->
{echo constant('PHP_VERSION')}    <!-- 表达式形态 -->
```

> 未定义常量的差异：`{CONST_NAME}` 输出空串（`defined()` 防御）；三种替代写法
> 遵循 PHP 语义（PHP 8+ 抛 Error；PHP 7.x 及以下告警并输出空）。

### constant 过滤器

`{'常量名'|constant}`——过滤器通道的常量输出（v1.19.0，内置过滤器 28 → 29）。
语法已符合既有管道规则（引号字符串开头的管道形态，`{"path"|asset}` 先例），可接
过滤器链（`{'PHP_VERSION'|constant|upper}`）。编译期 codegen，双层语义：

- **字面量 + 编译期已定义**（`defined()` 为真）→ **内联常量值**（`var_export`）：
  编译期已知、PHP 常量不可重定义、零运行时调用（最快）——
  `{'PHP_VERSION'|constant}` → `echo '8.x.x';`
- **编译期未定义的字面量** → 运行时 `constant('NAME')` 解析：常量可能在渲染前
  才 `define()`（应用 bootstrap / 部署期预编译场景）；运行时仍未定义则遵循 PHP
  语义（PHP 8+ 抛 Error，7.x 及以下告警并输出空），不在编译期拦截
- **动态常量名**（`{$name|constant}`）→ 运行时 `constant($name)` 解析
- 对象常量不内联（`var_export` 依赖类实现 `__set_state`）→ 同样走运行时解析
- 沙箱：运行时形态引入 `constant()` 调用面，策略白名单口径与
  `{echo constant(…)}` 一致（需 `allowFunction('constant')`）；内联形态无调用面

> 内联值取自**编译时**。部署期预编译（`scripts/precompile.php`）与运行环境的常量
> 取值不一致时（环境相关常量），请改用动态形态 `{$name|constant}` 或
> `{echo constant('NAME')}`；预编译时尚未定义的常量自动走运行时解析，不受影响。

## 语言包

### 标准写法

```html
{$_LANG['title']}
```

### 简化写法

```html
{LANG title}
```

**说明**：
- 如果 `$_LANG['title']` 存在，输出其值
- 如果不存在且开启了调试模式，输出 `#title#`
- 否则输出 `title`

## 模板注释

模板注释在编译时会被移除，不会出现在最终输出中：

```html
<!--{*这是注释内容*}-->
```

## 插件系统

Zpte 支持插件系统，允许用户扩展模板功能。

### 内置插件

通过 `plugins/builtin.php` 加载内置插件：

```php
require_once 'plugins/builtin.php';
```

**内置插件包括**（`plugins/builtin.php` 自动加载；Composer 安装经 `autoload.files` 同样加载此链）：
- `custom-loop` - 自定义循环指令
- `when/else-when/end-when` - 条件指令
- `date-format` - 日期格式化过滤器
- `debug-info` - 调试信息过滤器
- `filters` - 内置过滤器集合（**29 个**：upper / lower / escape / truncate / default / nl2br / date / raw / capitalize / title / trim / length / number_format / json / slice / first / last / reverse / merge / round / abs / url_encode + v1.19.0 新增 map / filter / reduce / sort / column / plural / constant）
- `template-inheritance`（extends/block/parent）/ `macros`（macro/call）/ `fragment-cache`（cache）/ `component`（component/slot/embed，v1.19.0）

**按需引入**（不进 builtin 自动加载链）：`debug-bar`（可视化调试栏，`require_once 'plugins/debug-bar.php'`——悬浮分栏：引擎/请求/模板/变量快照，fail-closed 门禁）与下文「按需插件」表的 pagination / asset / text / number / nav / seo。

### 块级插件的嵌套与能力边界（v1.15.0）

v1.15.0 起块级插件指令支持**同名嵌套**（如 `custom-loop` 套 `custom-loop`）：
栈式配对提取完整嵌套块、由内向外逐层替换，嵌套循环结构与内层数据源独立
性均正确（历史实现非贪婪截断 + 孤立闭合标签残留已修复）。

**能力形态**（v1.16.0 字节级实证 + 非同源模型交叉核实锁定）：

- 循环体内含 `{$var}` 输出指令、核心块指令（if/foreach/loop/for/
  autoescape/when）嵌套：**完全可用**，变量值完整输出（两两矩阵
  49 组合实证，见 `test/NestCombMatrixTest.php`）
- **插件嵌插件**（custom-loop 嵌 custom-loop）：**完全可用**——内层
  执行且变量求值、无标签/残片泄漏（NestedBlockPluginTest 用例 9；
  历史"-->" 残片边界系误诊——原用例模板内层体自带字面 '-->' 文本，
  交叉核实实证去除后零残片）
- `when`（插件指令，须加载 `plugins/when-directive.php`）支持任意
  深度嵌套；未加载插件时 when 标签字面保留

### 自定义插件

可以注册自定义指令和函数插件，详见 [插件开发指南](../plugins/README.md) 和 [API 参考](api.md#插件系统)。

## 更多信息

- [使用指南](usage.md) - 详细的使用说明和最佳实践
- [API 参考](api.md) - 完整的 API 文档
- [安全指南](security.md) - 安全使用指南
- [性能优化指南](performance.md) - 性能优化建议和最佳实践

## 循环 else 语义说明

- `<!--{loop-else}-->` / `<!--{foreach-else}-->` / `<!--{for-else}-->`：循环空态分支
  ——数组为空 / 零次迭代时执行 else 体（经典语义，三者统一）。
  空态判定按**零次迭代**：空数组与空 Traversable（迭代器零元素）均走 else；
  for 循环即 for 条件初始不满足（循环体一次都没执行）；
  深嵌套时 else 归属于最近未闭合的同家族循环（栈式配对，错误挂靠编译期
  ZPTE105 拦截）。引用遍历形态 `as &$v` 与常规形态空态语义一致。
- **提前跳出不属于空态**：循环体执行过（含首迭代即 `<!--{break}-->`）不走
  else 体；提前跳出有专门方式——`<!--{break}-->` / `<!--{continue}-->` 指令，
  或 php 块写 `break;`。
- **空态分支的跳出限制**：else 体在循环外执行，无法作用于本循环的
  `<!--{break}-->`/`<!--{continue}-->`（精确形态；带层数写法按字面保留不诊断。
  无外层可继续的循环或 switch 时编译期诊断；作用于外层循环的 `continue`/`break`、
  外层 switch 的 `break` 不受限）；插件或 `<!--{php}-->` 块发射的循环或 switch
  不参与该判定——这类上下文内请用原生 PHP 语句。
- `<!--{for-else}-->` 的空态判定与 foreach-else 同款迭代标志：
  `$had=false; for(…){ $had=true; …循环体… } if(!$had){ …else 体… }`
  （v1.19.0 语义修正：历史实现把该标签当「循环结束标记」——else 体在循环后
  无条件输出，与另两个兄弟相悖，属实现偏差，已修正）

## 展示上下文（markdown 代码栅栏）

- 行首 ``` 或 ~~~ 栅栏（markdown 代码块）内的所有内容视为**展示文本**：
  指令标签逐字输出——不执行、不产生结构诊断、继承/越位机制不吞；
  CRLF 行尾同样识别；父模板经继承合并的内容同样受保护
- 适用场景：文档类模板内嵌语法示例、README 形态模板
- 栅栏未闭合时按 markdown 语义延伸到文件末尾
- 闭合规则：同字符、长度≥开启、闭合行内栅栏标记后仅空白——四反引号栅栏
  包裹三反引号示例的形态正确配对
- 与显式保护机制的关系：栅栏 = 自动 literal；`<!--{literal}-->` 包裹、
  模板注释 `<!--{* ... *}-->`、`<!--{php}-->` 代码块内的栅栏不参与
  识别（literal 优先/注释由词法剥离/php 块体是代码原文）
- 栅栏外指令照常解析执行
- **反例（防呆）**：不在栅栏内的示例文本仍会被解析执行——展示用途的
  语法示例请放栅栏内，或用 `<!--{literal}-->` 包裹
- **已知边界**：栅栏体内含 `<!--{/literal}-->` 的形态不包裹（literal
  无法嵌套自身闭合，保持原行为）；自定义验证器可通过第二参
  `$protectedRanges` 感知保护区（audit 静态扫描不区分展示上下文）



## template 传参（with=）

```html
<!--{template child.zpte.htm}-->                            <!-- 传统包含：子模板继承当前作用域全部变量 -->
<!--{template child.zpte.htm with=["k"=>"v"]}-->            <!-- with 传参：数组表达式，键值注入子模板 -->
<!--{template child.zpte.htm with=$data}-->                 <!-- 表达式：变量/函数返回的数组均可 -->
```

- **上下文继承**：with 之外，子模板仍继承调用方作用域全部变量（与无 with 一致）
- **覆盖优先**：with 键与上下文同名时 with 生效
- **作用域隔离**：with 注入的变量只在子模板内有效，不泄漏回调用方（独立作用域 include）
- with 表达式是直通 PHP，但**不能含 `}`**（与指令定界符冲突）——闭包等复杂表达式改用变量传递
- **反例（防呆）**：`with ["k"=>"v"]`（空格无等号）与 `with {"k"=>"v"}`（花括号数组——非法 PHP 语法）
  均为编译期错误（halt 提示缺 `=`）；缺等号时传参**静默丢失**的历史行为已移除。
  with 表达式语法非法同样编译期拦截（指令级诊断，不直达产物）
- **only 修饰**（尾部关键字）：`with=[...] only` 只传 with 不继承调用方上下文；
  裸 `only`（无 with）= 空上下文隔离包含——组件化场景（子模板只见显式传入的数据）
- 非沙箱模式下 `only` 仍会注入引擎配置变量 `$siteConf`（引擎内部约定，常见组件依赖）；
  沙箱模式（`tpl_sandbox`）出于内部路径保护不注入

## 宏定义

定义可复用的参数化模板片段（需加载插件 `plugins/macros.php`）：

```html
<!--{macro name="formatDate" date="" format="Y-m-d"}-->
    {echo date($format, strtotime($date))}
<!--{/macro}-->

<p>发布日期：<!--{call name="formatDate" date="$postDate" format="Y-m-d H:i:s"}--></p>
```

- `macro` 定义宏：`name` 为宏名，其余属性为形参及其默认值
- `call` 调用宏：同名属性传实参（值可直通 PHP 表达式，如 `"$postDate"`）
- 宏注册表按模板文件独立；定义在前、调用在后

## 按需插件（不进 builtin 自动加载链）

以下插件需显式 `require_once 'plugins/<名>.php'` 按需引入（v1.12.0 新增）：

| 插件 | 用法 | 说明 |
|---|---|---|
| pagination | `{$p\|page_links:$tp,?page=%d}` | 分页链接 HTML（窗口/省略号/上下页，第三参数窗口半径） |
| asset | `{"css/app.css"\|asset}` | 资源版本号 `?v=<mtime>`（第二参数 docroot，默认 DOCUMENT_ROOT；外部 URL/已带 query/文件不存在时原样） |
| text | `{$t\|slug}` / `{$t\|excerpt:100}` / `{$t\|mask:3,4}` | URL 友好化（Unicode 字母保留）/ 摘要截断省略号 / 打码（留前 3 后 4） |
| number | `{$n\|filesize}` / `{$n\|money:"¥"}` / `{$n\|percent:1}` | 字节人性化 / 货币 / 百分比（输入小数） |
| nav | `{"/about"\|nav_active}` / `{"a=1"\|query_merge:["p"=>2]}` | 当前路径命中输出（前缀匹配，/about 不误中 /abouts）/ query 合并 |
| seo | `<!--{seo_meta title=".." description=".."}-->` 等 | meta/og 标签组（$ 开头属性值为表达式）、`<!--{seo_jsonld $data}-->` JSON-LD |

**过滤器参数包装约定**：`$` 开头按表达式直通，其余按字符串字面量；
多参数用 `,` 分隔（引擎会剥掉整体包裹参数的引号，字符串参数裸写即可）。

## 空白控制修饰符

```html
A   <!--{-if $a}-->X<!--{/if}-->        <!-- 左修剪：移除标签前的空白 → AX -->
<!--{if $a-}-->   X<!--{/if}-->        <!-- 右修剪：移除标签后的空白 → X -->
<!--{-if $a-}-->                       <!-- 双侧修剪 -->
<!--{-/if-}-->                          <!-- 闭合标签同样支持 -->
```

- `-` 紧邻定界符（`<!--{-` 与 `-}-->`），剥离后指令体正常解析
- 左修剪只裁**静态文本尾**（不会误裁编译产物的 heredoc 结构）
- 右修剪由标签后的第一个静态段消费（紧邻其他指令/输出时无空白可裁，自动失效）

**反例（无效写法，会得到明确的 halt 诊断而非静默出错）**：

```html
<!--{/foreach}-}-->   <!-- ❌ `-` 写在了 `}` 外侧——不被识别为右修，
                           结构校验给出"未闭合/多余闭合"诊断；
                           正确写法是 `-` 在指令体内、紧贴 `}` 内侧 -->
```
- 输出语法 `{...}` 不支持修剪标记（与减法 `-` 歧义）；php/literal 块的闭合标签不支持

## 语法速查表（可执行规范）

> 本表是**机器可读的语法规范**（文档即测试，#31）：`test/DocAsTest.php`
> 逐条编译渲染并断言与「预期输出」逐字节一致。修改引擎行为必须同步改表，
> 修改本表必须同步改行为——否则测试红灯。条目自包含（vars/siteConf 随条目携带）。

```json tpl-spec
[
  {"name": "变量输出·简单", "tpl": "Hello {$name}", "vars": {"name": "Zandy"}, "expect": "Hello Zandy"},
  {"name": "变量输出·数组访问", "tpl": "{$user['name']}", "vars": {"user": {"name": "Zandy"}}, "expect": "Zandy"},
  {"name": "变量输出·多维数组", "tpl": "{$a['b']['c']}", "vars": {"a": {"b": {"c": "deep"}}}, "expect": "deep"},
  {"name": "变量表达式（算术）", "tpl": "N={$a+1}", "vars": {"a": 41}, "expect": "N=42"},
  {"name": "条件 if/elseif/else", "tpl": "<!--{if $n > 10}-->大<!--{elseif $n > 5}-->中<!--{else}-->小<!--{/if}-->", "vars": {"n": 7}, "expect": "中"},
  {"name": "loop 格式1（键值）", "tpl": "<!--{loop $rows AS $k => $v}-->[{$k}={$v}]<!--{/loop}-->", "vars": {"rows": {"a": "1", "b": "2"}}, "expect": "[a=1][b=2]"},
  {"name": "loop 格式6（仅值）", "tpl": "<!--{loop $rows $r}-->{$r};<!--{/loop}-->", "vars": {"rows": ["x", "y"]}, "expect": "x;y;"},
  {"name": "循环索引 $_zpte_loop", "tpl": "<!--{loop $rows AS $r}-->{$_zpte_loop->index}:{$r} <!--{/loop}-->", "vars": {"rows": ["a", "b"]}, "expect": "0:a 1:b "},
  {"name": "loop-else 空态分支", "tpl": "<!--{loop $rows AS $r}-->{$r}<!--{loop-else}-->空<!--{/loop}-->", "vars": {"rows": []}, "expect": "空"},
  {"name": "foreach + else", "tpl": "<!--{foreach $rows as $r}-->{$r}<!--{foreach-else}-->空<!--{/foreach}-->", "vars": {"rows": ["p"]}, "expect": "p"},
  {"name": "for-else 空态分支（零次迭代）", "tpl": "<!--{for $i = 0; $i < 0; $i++}-->B{$i}<!--{for-else}-->E<!--{/for}-->", "expect": "E"},
  {"name": "for-else 非空不输出 else 体", "tpl": "<!--{for $i = 0; $i < 2; $i++}-->{$i}<!--{for-else}-->E<!--{/for}-->", "expect": "01"},
  {"name": "for-else 首迭代 break 不属空态", "tpl": "<!--{for $i = 0; $i < 3; $i++}-->B<!--{break}-->X<!--{for-else}-->E<!--{/for}-->", "expect": "B"},
  {"name": "循环空态 标量数据源走 else", "tpl": "<!--{loop $x as $v}-->V<!--{loop-else}-->E<!--{/loop}-->", "vars": {"x": "s"}, "expect": "E"},
  {"name": "循环空态三兄弟一致", "tpl": "<!--{loop $rows AS $v}-->L<!--{loop-else}-->LE<!--{/loop}-->|<!--{foreach $rows as $v}-->F<!--{foreach-else}-->FE<!--{/foreach}-->|<!--{for $i = 0; $i < count($rows); $i++}-->O<!--{for-else}-->OE<!--{/for}-->", "vars": {"rows": []}, "expect": "LE|FE|OE"},
  {"name": "for 循环", "tpl": "<!--{for $i = 0; $i < 3; $i++}-->{$i}<!--{/for}-->", "expect": "012"},
  {"name": "嵌套循环", "tpl": "<!--{loop $grid AS $row}--><!--{loop $row AS $c}-->{$c}<!--{/loop}-->;<!--{/loop}-->", "vars": {"grid": [["a", "b"], ["c"]]}, "expect": "ab;c;"},
  {"name": "switch/case/break-case/default", "tpl": "<!--{switch $x}--><!--{case 'a'}-->A<!--{break-case 'b'}-->B<!--{default}-->D<!--{/switch}-->", "vars": {"x": "b"}, "expect": "BD"},
  {"name": "literal 字面块", "tpl": "<!--{literal}-->{$raw} <!--{if $x}-->y<!--{/if}--><!--{/literal}-->", "expect": "{$raw} <!--{if $x}-->y<!--{/if}-->"},
  {"name": "autoescape js 上下文", "tpl": "<!--{autoescape js}-->{$s}<!--{/autoescape}-->", "vars": {"s": "a\"b"}, "expect": "\"a\\u0022b\""},
  {"name": "autoescape url 上下文", "tpl": "<!--{autoescape url}-->{$q}<!--{/autoescape}-->", "vars": {"q": "a b&c"}, "expect": "a%20b%26c"},
  {"name": "autoescape html 上下文", "tpl": "<!--{autoescape html}-->{$h}<!--{/autoescape}-->", "vars": {"h": "<b>"}, "expect": "&lt;b&gt;"},
  {"name": "trans 复数化（other）", "tpl": "<!--{trans key=\"k\" count=\"$n\" zero=\"无\" one=\"1 个\" other=\"%d 个\"}-->", "vars": {"n": 3}, "expect": "3 个"},
  {"name": "trans 复数化（one）", "tpl": "<!--{trans key=\"k\" count=\"$n\" zero=\"无\" one=\"1 个\" other=\"%d 个\"}-->", "vars": {"n": 1}, "expect": "1 个"},
  {"name": "过滤器 upper", "tpl": "{$s|upper}", "vars": {"s": "abc"}, "expect": "ABC"},
  {"name": "过滤器 lower", "tpl": "{$s|lower}", "vars": {"s": "ABC"}, "expect": "abc"},
  {"name": "过滤器 escape", "tpl": "{$s|escape}", "vars": {"s": "<b>"}, "expect": "&lt;b&gt;"},
  {"name": "过滤器链 upper|escape", "tpl": "{$s|upper|escape}", "vars": {"s": "<x>"}, "expect": "&lt;X&gt;"},
  {"name": "ICU 复数块 en one/other", "tpl": "{$n, plural, =0 {无} one {1 项} other {# 项}}", "vars": {"n": 1}, "expect": "1 项"},
  {"name": "ICU 复数块 other+#", "tpl": "{$n, plural, =0 {无} one {1 项} other {# 项}}", "vars": {"n": 5}, "expect": "5 项"},
  {"name": "ICU =0 精确档", "tpl": "{$n, plural, =0 {无} one {1 项} other {# 项}}", "vars": {"n": 0}, "expect": "无"},
  {"name": "ICU select 精确词+other", "tpl": "{$g, select, male {先生} female {女士} other {保密}}", "vars": {"g": "female"}, "expect": "女士"},
  {"name": "ICU autoescape 块内 # 转义", "tpl": "<!--{autoescape html}-->{$h, plural, other {#}}<!--{/autoescape}-->", "vars": {"h": "<i>"}, "expect": "&lt;i&gt;"},
  {"name": "plural 词形过滤器", "tpl": "{$w|plural}", "vars": {"w": "baby"}, "expect": "babies"},
  {"name": "plural 不规则词", "tpl": "{$w|plural}", "vars": {"w": "person"}, "expect": "people"},
  {"name": "auto_escape 开启（默认转义）", "tpl": "{$s}", "vars": {"s": "<b>"}, "siteConf": {"auto_escape": true}, "expect": "&lt;b&gt;"},
  {"name": "auto_escape 开启 + raw 禁用", "tpl": "{$s|raw}", "vars": {"s": "<b>"}, "siteConf": {"auto_escape": true}, "expect": "<b>"},
  {"name": "set 赋值", "tpl": "<!--{set $v = 'S'}-->{$v}", "expect": "S"},
  {"name": "php 块", "tpl": "<!--{php}-->$pv = 7<!--{/php}-->{$pv}", "expect": "7"},
  {"name": "模板注释（剥离）", "tpl": "A<!--{* 注释 <!--{if $x}--> *}-->B", "expect": "AB"},
  {"name": "echo 表达式", "tpl": "{echo strtoupper($s)}", "vars": {"s": "up"}, "expect": "UP"},
  {"name": "is 测试（not empty）", "tpl": "<!--{if $a is not empty}-->有<!--{/if}-->", "vars": {"a": 1}, "expect": "有"},
  {"name": "is 测试（empty）", "tpl": "<!--{if $a is empty}-->空<!--{/if}-->", "expect": "空"},
  {"name": "is 测试（链式）", "tpl": "<!--{if $a is not empty and $b is empty}-->CH<!--{/if}-->", "vars": {"a": 1, "b": 0}, "expect": "CH"},
  {"name": "LANG 语言包", "tpl": "{LANG greet}", "vars": {"_LANG": {"greet": "你好"}}, "expect": "你好"},
  {"name": "PHP 常量输出", "tpl": "{ZPTE_DOC_CONST}", "expect": "DOCV"},
  {"name": "未定义常量旧形态输出空（弃用形态）", "tpl": "[{ZTE_DOC_UNDEF_CONST_X}]", "expect": "[]"},
  {"name": "过滤器 capitalize", "tpl": "{$s|capitalize}", "vars": {"s": "hELLO"}, "expect": "Hello"},
  {"name": "过滤器 title", "tpl": "{$s|title}", "vars": {"s": "hello world"}, "expect": "Hello World"},
  {"name": "过滤器 trim", "tpl": "[{$s|trim}]", "vars": {"s": "  x  "}, "expect": "[x]"},
  {"name": "过滤器 length 字符串", "tpl": "{$s|length}", "vars": {"s": "你好ab"}, "expect": "4"},
  {"name": "过滤器 length 数组", "tpl": "{$a|length}", "vars": {"a": [1, 2, 3]}, "expect": "3"},
  {"name": "过滤器 number_format", "tpl": "{$n|number_format:2}", "vars": {"n": 1234.567}, "expect": "1,234.57"},
  {"name": "过滤器 number_format 多参数含引号逗号", "tpl": "{$n|number_format:2,\".\",\",\"}", "vars": {"n": 1234.567}, "expect": "1,234.57"},
  {"name": "过滤器 number_format 千分位显式空", "tpl": "{$n|number_format:2,\".\",\"\"}", "vars": {"n": 1234.567}, "expect": "1234.57"},
  {"name": "过滤器 number_format 零小数位", "tpl": "{$n|number_format:0}", "vars": {"n": 1234.567}, "expect": "1,235"},
  {"name": "过滤器 constant（编译期内联）", "tpl": "{'PHP_VERSION'|constant}", "expect_pattern": "^\\d+\\.\\d+"},
  {"name": "过滤器 constant（动态名运行时解析）", "tpl": "{$c|constant|upper}", "vars": {"c": "PHP_VERSION"}, "expect_pattern": "^\\d+\\.\\d+"},
  {"name": "函数输出 {|函数} 无参数", "tpl": "[{|trim('  abc  ')}]", "expect": "[abc]"},
  {"name": "函数输出 {|函数:参数}", "tpl": "{|str_repeat:'ab', 2}", "expect": "abab"},
  {"name": "函数输出 {|函数(参数)}", "tpl": "{|round(3.14159, 2)}", "expect": "3.14"},
  {"name": "函数输出 过滤器链", "tpl": "{|str_repeat:'a', 3|upper|truncate:2}", "expect": "AA"},
  {"name": "函数输出 常量两通道一致", "tpl": "{|constant:'PHP_VERSION'}|{'PHP_VERSION'|constant}", "expect_pattern": "^(\\d+(?:\\.\\d+)+)\\|\\1$"},
  {"name": "函数输出 字面量含 | 不切分", "tpl": "{|str_replace('|', '-', 'a|b')}", "expect": "a-b"},
  {"name": "函数输出 替代 {date}", "tpl": "{|date:'Y'}", "expect_pattern": "^\\d{4}$"},
  {"name": "弃用形态 {time} 功能保留", "tpl": "{time}", "expect_pattern": "^\\d{10}$"},
  {"name": "弃用形态 {date} 功能保留", "tpl": "{date \"Y\"}", "expect_pattern": "^\\d{4}$"},
  {"name": "过滤器 json", "tpl": "{$a|json}", "vars": {"a": {"k": "v"}}, "expect": "{\"k\":\"v\"}"},
  {"name": "过滤器 slice 字符串", "tpl": "{$s|slice:1,2}", "vars": {"s": "abcdef"}, "expect": "bc"},
  {"name": "过滤器 first 数组", "tpl": "{$a|first}", "vars": {"a": ["f", "s"]}, "expect": "f"},
  {"name": "过滤器 last 数组", "tpl": "{$a|last}", "vars": {"a": ["f", "s"]}, "expect": "s"},
  {"name": "过滤器 reverse 链 json", "tpl": "{$a|reverse|json}", "vars": {"a": [1, 2, 3]}, "expect": "[3,2,1]"},
  {"name": "过滤器 merge 链 json", "tpl": "{$a|merge:$b|json}", "vars": {"a": {"x": 1}, "b": {"y": 2}}, "expect": "{\"x\":1,\"y\":2}"},
  {"name": "过滤器 round", "tpl": "{$n|round:1}", "vars": {"n": 3.14159}, "expect": "3.1"},
  {"name": "过滤器 abs", "tpl": "{$n|abs}", "vars": {"n": -5}, "expect": "5"},
  {"name": "过滤器 url_encode", "tpl": "{$s|url_encode}", "vars": {"s": "a b"}, "expect": "a%20b"},
  {"name": "过滤器 map 函数名回调", "tpl": "{$a|map:'strtoupper'|json}", "vars": {"a": ["x", "y"]}, "expect": "[\"X\",\"Y\"]"},
  {"name": "过滤器 map 裸函数名", "tpl": "{$a|map:strtoupper|json}", "vars": {"a": ["x", "y"]}, "expect": "[\"X\",\"Y\"]"},
  {"name": "过滤器 filter 真值过滤", "tpl": "{$a|filter|json}", "vars": {"a": [0, 1, 2]}, "expect": "{\"1\":1,\"2\":2}"},
  {"name": "过滤器 reduce 归约", "tpl": "{$a|reduce:'max'}", "vars": {"a": [3, 1, 2]}, "expect": "3"},
  {"name": "过滤器 reduce 初值", "tpl": "{$a|reduce:'max', 9}", "vars": {"a": [3, 1, 2]}, "expect": "9"},
  {"name": "过滤器 sort 值升序保留键", "tpl": "{$a|sort|json}", "vars": {"a": {"z": 3, "a": 1}}, "expect": "{\"a\":1,\"z\":3}"},
  {"name": "过滤器 column 列抽取", "tpl": "{$a|column:'name'|json}", "vars": {"a": [{"name": "x"}, {"name": "y"}]}, "expect": "[\"x\",\"y\"]"},
  {"name": "过滤器 column 裸键", "tpl": "{$a|column:name|json}", "vars": {"a": [{"name": "x"}, {"name": "y"}]}, "expect": "[\"x\",\"y\"]"},
  {"name": "trans 命名占位符", "tpl": "<!--{trans key=\"welcome\" name=\"$userName\"}-->", "vars": {"_LANG": {"welcome": "欢迎 {name}！"}, "userName": "Zandy"}, "expect": "欢迎 Zandy！"},
  {"name": "空白控制·左修剪", "tpl": "A   <!--{-if $a}-->X<!--{/if}-->", "vars": {"a": true}, "expect": "AX"},
  {"name": "空白控制·右修剪", "tpl": "<!--{if $a-}-->   X<!--{/if}-->", "vars": {"a": true}, "expect": "X"},
  {"name": "空白控制·闭合标签双侧", "tpl": "A <!--{if $a}-->X<!--{-/if-}--> B", "vars": {"a": true}, "expect": "A XB"},
  {"name": "空白控制·无空白无副作用", "tpl": "A<!--{-if $a-}-->X<!--{/if}-->", "vars": {"a": true}, "expect": "AX"},
  {"name": "空白控制·跨行修剪", "tpl": "A\n\n<!--{-if $a}-->X<!--{/if}-->", "vars": {"a": true}, "expect": "AX"},
  {"name": "template with 基本传参", "tpl": "<!--{template child.zpte.htm with=[\"k\"=>\"v\"]}-->", "files": {"child.zpte.htm": "K={$k}"}, "expect": "K=v"},
  {"name": "template with 覆盖上下文", "tpl": "<!--{template child.zpte.htm with=[\"a\"=>\"new\"]}-->", "vars": {"a": "old"}, "files": {"child.zpte.htm": "{$a}"}, "expect": "new"},
  {"name": "template with 继承上下文", "tpl": "<!--{template child.zpte.htm with=[\"b\"=>\"B\"]}-->", "vars": {"a": "A"}, "files": {"child.zpte.htm": "{$a}-{$b}"}, "expect": "A-B"},
  {"name": "template with 作用域隔离", "tpl": "<!--{template child.zpte.htm with=[\"tmp\"=>\"inner\"]}-->[{$tmp}]", "vars": {"tmp": "outer"}, "files": {"child.zpte.htm": "{$tmp}"}, "expect": "inner[outer]"},
  {"name": "is int 测试", "tpl": "<!--{if $n is int}-->I<!--{/if}-->", "vars": {"n": 5}, "expect": "I"},
  {"name": "is not int 测试", "tpl": "<!--{if $s is not int}-->NI<!--{/if}-->", "vars": {"s": "x"}, "expect": "NI"},
  {"name": "is string 测试", "tpl": "<!--{if $s is string}-->S<!--{/if}-->", "vars": {"s": "x"}, "expect": "S"},
  {"name": "is not string 测试", "tpl": "<!--{if $n is not string}-->NS<!--{/if}-->", "vars": {"n": 5}, "expect": "NS"},
  {"name": "is bool 测试", "tpl": "<!--{if $b is bool}-->B<!--{/if}-->", "vars": {"b": true}, "expect": "B"},
  {"name": "is not bool 测试", "tpl": "<!--{if $n is not bool}-->NB<!--{/if}-->", "vars": {"n": 1}, "expect": "NB"},
  {"name": "is float 测试", "tpl": "<!--{if $f is float}-->F<!--{/if}-->", "vars": {"f": 1.5}, "expect": "F"},
  {"name": "is not float 测试", "tpl": "<!--{if $n is not float}-->NF<!--{/if}-->", "vars": {"n": 1}, "expect": "NF"},
  {"name": "is numeric 测试", "tpl": "<!--{if $s is numeric}-->NUM<!--{/if}-->", "vars": {"s": "123"}, "expect": "NUM"},
  {"name": "is not numeric 测试", "tpl": "<!--{if $s is not numeric}-->NN<!--{/if}-->", "vars": {"s": "abc"}, "expect": "NN"},
  {"name": "is 链式含新类型", "tpl": "<!--{if $a is int and $b is string}-->OK<!--{/if}-->", "vars": {"a": 1, "b": "x"}, "expect": "OK"},
  {"name": "is 省略主语组合含新类型", "tpl": "<!--{if $a is int and is not string}-->OK<!--{/if}-->", "vars": {"a": 1}, "expect": "OK"},
  {"name": "template with only 隔离", "tpl": "<!--{template child.zpte.htm with=[\"a\"=>\"A\"] only}-->", "vars": {"ctx": "C"}, "files": {"child.zpte.htm": "{$a}/{$ctx|default:\"无\"}"}, "expect": "A/无"},
  {"name": "template 裸 only 空上下文", "tpl": "<!--{template child.zpte.htm only}-->", "vars": {"ctx": "C"}, "files": {"child.zpte.htm": "{$ctx|default:\"无\"}"}, "expect": "无"},
  {"name": "组件与槽·基础（attrs+默认槽）", "tpl": "<!--{component name=\"card.zpte.htm\" tone=\"red\"}-->警告内容<!--{/component}-->", "files": {"card.zpte.htm": "<div class=\"c-{$tone}\"><!--{slot}-->（空）<!--{/slot}--></div>"}, "plugins": ["component"], "expect": "<div class=\"c-red\">警告内容</div>"},
  {"name": "组件与槽·具名槽注入+默认降级", "tpl": "<!--{component name=\"card2.zpte.htm\"}-->主文<!--{slot name=\"foot\"}-->脚注<!--{/slot}--><!--{/component}-->", "files": {"card2.zpte.htm": "<main><!--{slot}-->（空）<!--{/slot}--><f><!--{slot name=\"foot\"}-->（无）<!--{/slot}--></f></main>"}, "plugins": ["component"], "expect": "<main>主文<f>脚注</f></main>"},
  {"name": "组件与槽·未注入落点输出默认", "tpl": "<!--{component name=\"card3.zpte.htm\"}-->主文<!--{/component}-->", "files": {"card3.zpte.htm": "<main><!--{slot}-->（空）<!--{/slot}--><f><!--{slot name=\"foot\"}-->（无）<!--{/slot}--></f></main>"}, "plugins": ["component"], "expect": "<main>主文<f>（无）</f></main>"},
  {"name": "组件与槽·embed 同义", "tpl": "<!--{embed name=\"card4.zpte.htm\"}-->嵌入<!--{/embed}-->", "files": {"card4.zpte.htm": "<e><!--{slot}-->（空）<!--{/slot}--></e>"}, "plugins": ["component"], "expect": "<e>嵌入</e>"},
  {"name": "组件与槽·组件外 slot 透传", "tpl": "<!--{slot}-->孤槽<!--{/slot}-->", "plugins": ["component"], "expect": "孤槽"},
  {"name": "template with only 不影响调用方", "tpl": "<!--{template child.zpte.htm with=[\"tmp\"=>\"in\"] only}-->[{$tmp|default:\"外\"}]", "files": {"child.zpte.htm": "{$tmp}"}, "expect": "in[外]"},
  {"name": "插件 page_links 基础", "plugins": ["pagination"], "tpl": "{$p|page_links:$tp,?page=%d}", "vars": {"p": 2, "tp": 3}, "expect": "<a href=\"?page=1\" class=\"page-prev\">&laquo;</a><a href=\"?page=1\">1</a><span class=\"page-current\">2</span><a href=\"?page=3\">3</a><a href=\"?page=3\" class=\"page-next\">&raquo;</a>"},
  {"name": "插件 page_links 省略号", "plugins": ["pagination"], "tpl": "{$p|page_links:$tp,?page=%d,1}", "vars": {"p": 5, "tp": 10}, "expect": "<a href=\"?page=4\" class=\"page-prev\">&laquo;</a><a href=\"?page=1\">1</a><span class=\"page-ellipsis\">&hellip;</span><a href=\"?page=4\">4</a><span class=\"page-current\">5</span><a href=\"?page=6\">6</a><span class=\"page-ellipsis\">&hellip;</span><a href=\"?page=10\">10</a><a href=\"?page=6\" class=\"page-next\">&raquo;</a>"},
  {"name": "插件 asset 外部 URL 原样", "plugins": ["asset"], "tpl": "{\"http://cdn.example.com/a.css\"|asset}", "expect": "http://cdn.example.com/a.css"},
  {"name": "插件 asset 不存在文件原样", "plugins": ["asset"], "tpl": "{\"no/such-file.css\"|asset:.}", "expect": "no/such-file.css"},
  {"name": "插件 asset 真实文件版本号", "plugins": ["asset"], "tpl": "{\"test/fixtures/asset/app.css\"|asset:\".\"}", "expect_pattern": "^test/fixtures/asset/app\\.css\\?v=\\d+$"},
  {"name": "插件 slug 英文", "plugins": ["text"], "tpl": "{\"Hello World!\"|slug}", "expect": "hello-world"},
  {"name": "插件 slug 中文保留", "plugins": ["text"], "tpl": "{\"你好 世界\"|slug}", "expect": "你好-世界"},
  {"name": "插件 excerpt 截断", "plugins": ["text"], "tpl": "{\"hello world foo\"|excerpt:5}", "expect": "hello…"},
  {"name": "插件 excerpt 不截短", "plugins": ["text"], "tpl": "[{\"hi\"|excerpt:5}]", "expect": "[hi]"},
  {"name": "展示上下文 栅栏内指令逐字", "tpl": "A\n```\n<!--{if $on}-->YES<!--{/if}-->\n```", "vars": {"on": true}, "expect": "A\n```\n<!--{if $on}-->YES<!--{/if}-->\n```"},
  {"name": "展示上下文 栅栏外照常执行", "tpl": "```\n<!--{if $on}-->X<!--{/if}-->\n```\n<!--{if $on}-->OUT<!--{/if}-->", "vars": {"on": true}, "expect": "```\n<!--{if $on}-->X<!--{/if}-->\n```\nOUT"},
  {"name": "插件 mask 手机号", "plugins": ["text"], "tpl": "{\"13812341234\"|mask:3,4}", "expect": "138****1234"},
  {"name": "插件 filesize KB", "plugins": ["number"], "tpl": "{1536|filesize}", "expect": "1.5 KB"},
  {"name": "插件 filesize B", "plugins": ["number"], "tpl": "{500|filesize}", "expect": "500 B"},
  {"name": "插件 money 货币", "plugins": ["number"], "tpl": "{1234.5|money:\"¥\"}", "expect": "¥1,234.50"},
  {"name": "插件 percent 百分比", "plugins": ["number"], "tpl": "{0.855|percent:1}", "expect": "85.5%"},
  {"name": "插件 nav_active 命中", "plugins": ["nav"], "tpl": "{\"/about\"|nav_active:on,/about/team}", "expect": "on"},
  {"name": "插件 nav_active 未命中", "plugins": ["nav"], "tpl": "[{\"/about\"|nav_active:on,/other}]", "expect": "[]"},
  {"name": "插件 nav_active 边界不误中", "plugins": ["nav"], "tpl": "[{\"/about\"|nav_active:on,/abouts}]", "expect": "[]"},
  {"name": "插件 query_merge 覆盖", "plugins": ["nav"], "tpl": "{\"page=1&s=x\"|query_merge:[\"page\"=>2]}", "expect": "page=2&s=x"},
  {"name": "插件 seo_meta 字面量", "plugins": ["seo"], "tpl": "<!--{seo_meta title=\"标题\" description=\"描述\"}-->", "expect": "<title>标题</title><meta name=\"description\" content=\"描述\">"},
  {"name": "插件 seo_meta 表达式", "plugins": ["seo"], "tpl": "<!--{seo_meta title=\"$t\"}-->", "vars": {"t": "Hello"}, "expect": "<title>Hello</title>"},
  {"name": "插件 seo_og", "plugins": ["seo"], "tpl": "<!--{seo_og title=\"T\" type=\"article\"}-->", "expect": "<meta property=\"og:title\" content=\"T\"><meta property=\"og:type\" content=\"article\">"},
  {"name": "插件 seo_jsonld", "plugins": ["seo"], "tpl": "<!--{seo_jsonld $d}-->", "vars": {"d": {"@type": "Thing"}}, "expect": "<script type=\"application/ld+json\">{\"@type\":\"Thing\"}</script>"},
  {"name": "is callable 测试", "tpl": "<!--{if $f is callable}-->OK<!--{/if}-->", "vars": {"f": "strlen"}, "expect": "OK"},
  {"name": "is not callable 测试", "tpl": "<!--{if $f is not callable}-->NO<!--{/if}-->", "vars": {"f": "not_a_function_xyz"}, "expect": "NO"},
  {"name": "is scalar 测试", "tpl": "<!--{if $n is scalar}-->S<!--{/if}-->", "vars": {"n": 5}, "expect": "S"},
  {"name": "is not scalar 测试", "tpl": "<!--{if $a is not scalar}-->NS<!--{/if}-->", "vars": {"a": [1]}, "expect": "NS"},
  {"name": "未知指令原样保留", "tpl": "X<!--{custom-thing a=1}-->Y", "expect": "X<!--{custom-thing a=1}-->Y"},
  {"name": "CSS 花括号不误吞", "tpl": "<style>.a{color:red}</style>", "expect": "<style>.a{color:red}</style>"}
]
```
