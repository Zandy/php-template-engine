# 安全指南

> [English](security.en.md) | 中文

本文档提供 Zandy_Template 模板引擎的安全使用指南。

## 目录

- [变量访问安全](#变量访问安全)
- [代码执行安全](#代码执行安全)
- [路径安全](#路径安全)
- [HTML 转义和 XSS 防护](#html-转义和-xss-防护)
- [最佳实践](#最佳实践)

## 变量访问安全

### 问题说明

⚠️ **重要**：默认情况下，模板可以访问所有全局变量，包括系统变量和配置信息。

### 安全风险

- **变量泄露**：模板可以访问所有全局变量
- **敏感信息泄露**：可能泄露数据库连接信息、API密钥等
- **变量覆盖**：可能导致变量覆盖，影响程序逻辑

### 解决方案

#### 方案1：白名单模式（推荐用于生产环境）

```php
// 配置白名单，只允许指定的变量被模板访问
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];

// 使用方式不变
$GLOBALS['user'] = $user;
$GLOBALS['data'] = $data;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

**优点**：
- 平衡安全性和易用性
- 只允许模板访问指定的变量
- 推荐用于生产环境

#### 方案2：显式传递模式（最安全）

```php
// 显式传递变量，完全控制变量访问
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

**优点**：
- 最安全，完全控制变量访问
- 不依赖全局变量
- 适合高安全要求的场景

### 安全建议

1. **开发环境**：可以使用完全开放模式（默认），方便调试
2. **生产环境**：推荐使用白名单模式或显式传递模式
3. **高安全要求**：使用显式传递模式，完全控制变量访问
4. **模板来源不可信**：必须使用显式传递模式，并禁用 PHP 代码块

## 代码执行安全

### 问题说明

⚠️ **重要**：以下语法允许执行任意 PHP 代码，请确保模板来源可信：

- `<!--{php}-->...<!--{/php}-->` - 执行任意 PHP 代码
- `<!--{set ...}-->` - 设置变量，可执行代码
- `<!--{include ...}-->` - 包含 PHP 文件
- `{echo 表达式}` / `{|函数:参数}`（v1.19.0）- 调用任意 PHP 函数 / 静态方法并输出返回值
- `{CONST_NAME}`（弃用）/ `{'NAME'|constant}` / `{echo constant('NAME')}` - 读取 PHP 常量

### 安全风险

- **任意代码执行**：模板可以执行任意 PHP 代码
- **系统访问**：可以访问文件系统、数据库等
- **数据泄露**：可以读取敏感文件

### 安全建议

1. **模板来源可信**：
   - 如果模板由开发者编写，可以使用这些功能
   - 确保模板文件权限正确

2. **模板来源不可信**：
   - 必须禁用 PHP 代码块（如果可能）
   - 使用白名单机制限制可包含的文件
   - 严格验证模板路径

3. **生产环境**：
   - 如果模板来源不可信，应禁用这些功能
   - 考虑在模板解析阶段过滤这些语法

### 沙箱模式与策略对象（v1.11.0）

**编译期沙箱**（`tpl_sandbox`）：开启后编译期拒绝 `php` 块、`include`
系列指令与超全局变量访问：

```php
$GLOBALS['siteConf']['tpl_sandbox'] = true;
```

**沙箱策略对象**（`tpl_sandbox_policy`）：沙箱开启时的细粒度白名单——
`Zandy_Template_SandboxPolicy` 提供函数/方法/属性/静态调用四级管控，
字符串感知的调用面提取（字符串字面量内容不误判为调用）：

```php
$policy = new Zandy_Template_SandboxPolicy();
$policy->allowFunction('strtoupper')->allowFunction('date');
$policy->allowMethod('getName');        // 对象方法白名单
$policy->allowProperty('name');         // 对象属性白名单
$policy->allowStatic('MyClass::fmt');   // 静态调用白名单
$GLOBALS['siteConf']['tpl_sandbox'] = true;
$GLOBALS['siteConf']['tpl_sandbox_policy'] = $policy;
```

不在白名单内的调用面在**编译期**即被拒绝（带模板行号的诊断），
不会进入产物。

**`{| 函数输出}` 的沙箱口径**（v1.19.0）：调用表达式（函数名 + 参数）与 `{echo}` 走同一
安全门（超全局 / 危险构造 / 策略白名单）；此外 **fail-closed**——沙箱开启但未配置
`tpl_sandbox_policy` 时，`{|…}` 的函数 / 静态调用整体拒绝（`{echo}` 是通用表达式形态，
布尔沙箱下放行函数调用属历史行为、保持不变；`{|}` 是纯调用面且无历史包袱，新语法
不复制宽松面）。需要在沙箱模板里使用时，把函数 / 静态调用加入白名单：

```php
$policy->allowFunction('date')->allowStatic('Helper::shout');
```

常量输出的运行时形态——`{|constant:'NAME'}` 与过滤器通道 `{'NAME'|constant}` 的动态
常量名 / 编译期未定义字面量——同样产生 `constant()` 调用面，策略模式下需
`allowFunction('constant')`（`{'NAME'|constant}` 的已定义字面量在编译期内联，无调用面）。
**布尔沙箱不是函数沙箱**：只开 `tpl_sandbox` 而未配置 `tpl_sandbox_policy` 时，引擎只拒绝
`php` / `include` 系指令、超全局访问与危险语言构造（反引号 / include / require / eval）——
`{echo 任意函数()}`、`{$rows|map:'函数名'}` 这类**函数调用照常放行**（历史行为，`{|…}`
因 fail-closed 例外）。不可信模板必须同时配置 `tpl_sandbox_policy` 白名单。

**集合管道过滤器的字符串 / 变量回调（v1.19.0 已知限制）**：`map` / `filter` / `reduce` / `sort`
的回调参数可以是**函数名字符串**（`{$rows|map:'strtoupper'}`）或**变量**
（`{$rows|map:$cb}`）。两者都不是编译期可静态识别的调用面——策略白名单只校验**表达式
形态**的调用（`fn(...) => …` 回调体内的函数、`func(...)` 实参），不校验字符串 / 变量在
运行时实际指向的函数。换言之，策略沙箱下这两种回调形态可绕过函数白名单：**不可信模板
的沙箱环境请只放行箭头函数回调**——可用 `registerValidator()` 在编译期拦截非 `fn(…)`
形态的回调参数（校验器接收源模板，命中即 `halt()`）。


### 沙箱与插件边界（v1.14.x）

**沙箱只审计模板原文，不审计插件生成的代码。** 编译期沙箱（`tpl_sandbox`）
与策略白名单检查的是宿主模板里的表达式/调用面；插件（指令处理器、过滤器、
校验器、before/after 钩子）在编译流水线中直接生成 PHP 代码，这段产物不会
再经过沙箱审计。因此：

- **启用插件即信任其代码**：只加载可信来源的插件；不要加载用户上传或
  可被低权限角色修改的插件文件。
- **插件不得把模板参数当 PHP 表达式裸拼**：过滤器/指令处理器若需要把
  属性值或参数当作表达式使用，必须先调用
  `Zandy_Template::checkExpressionAllowed($expr, $line)` 复用核心的
  超全局/危险构造/策略白名单检查，通过后再拼接。
- 插件生成的动态文件路径同样要做边界校验（`isTemplatePathInTplDir()` /
  `isCachePathSafe()`），不要假定沙箱会替你兜底。

```php
// 指令插件中把属性值当表达式使用前的正确做法
if (strpos($value, '$') !== false || preg_match('/[A-Za-z_]/', $value)) {
    Zandy_Template::checkExpressionAllowed($value, $line); // 沙箱/策略不通过会 halt
}
```

**沙箱变量注入收紧（V2-09）**：`tpl_sandbox` 开启时 `extractTemplateVars()`
只注入调用方通过 `$vars` 参数显式传入的变量，不再注入 `siteConf` 与任何
全局变量。沙箱模板需要的配置项（如 `auto_escape`）应在调用方整理后以显式
变量传入；非沙箱模式保持历史语义（open/whitelist/explicit 模式不变）。

### eval 语法兜底开关（v1.11.0）

编译产物默认经临时文件 + `php -l` 校验后 include 执行；当环境缺少
exec 与 opcache 时，引擎回退 eval 执行编译产物。eval 会**完整执行**
一次产物（与 include 副作用等价）——若模板含副作用操作（如 php 块
写库），双执行环境需注意。可显式关闭：

```php
$GLOBALS['siteConf']['tpl_eval_fallback'] = false;
// 关闭后双缺环境（无 exec 且无 opcache）降级为无法校验 + error_log 提示
```

## 路径安全

### 保护机制

模板引擎会自动验证：

- ✅ 模板目录必须在 `tplBaseDir` 内
- ✅ 缓存目录必须在 `tplCacheBaseDir` 内
- ✅ 防止路径遍历攻击（使用 `realpath()` 检查）

### 路径验证代码

```php
// 模板路径验证（validatePathInBase：realpath 消解后做边界前缀比较）
$resolvedPath = realpath($path); // 消解 ../、符号链接与多余分隔符
if ($resolvedPath === false) {
    self::halt('$tplDir is not a valid tpl path', true);
}
// 边界判定：路径等于边界目录（去尾分隔符）或位于其内部（"边界目录 + 目录分隔符"前缀）。
// 不可用 stripos 之类字符串包含判定：边界目录字符串出现在路径中段会被构造绕过，
// 尾分隔符差异也会把「模板目录 == 边界目录」误判为越界。
$base = rtrim($tplBaseDir, '/\\');
if ($resolvedPath !== $base && 0 !== strpos($resolvedPath, $base . DIRECTORY_SEPARATOR)) {
    self::halt('$tplDir is not a valid tpl path', true);
}

// 缓存路径验证共用同一边界语义（realpath + 前缀比较）；
// 缓存文件写入另经 isCachePathSafe()：位于缓存目录内（realpath 边界）且不是符号链接。
// 对「当前不存在、越界后才存在」的目标，编译期还有词法路径判定（按分量消解 . 与 .. 后
// 前缀比较）作为第二道边界。
```

### 安全建议

1. **配置正确的路径**：
   - 确保 `tplBaseDir` 和 `tplCacheBaseDir` 配置正确
   - 使用绝对路径，避免相对路径问题

### 入口间的边界契约差异（v1.15.0 澄清）

| 入口 | tplBaseDir 未配置时 | 配置后 |
|------|--------------------|--------|
| `outCache` / 实例 API | **强制要求**（缺失即明确报错终止） | 路径边界校验生效 |
| `outHTML` / `outEval` | 历史放行（fail-open）+ **按天去重的 error_log 提示**（v1.15.0 起） | 路径边界校验生效 |

未配置 `tplBaseDir` 时 outHTML/outEval 无法建立边界基准（校验被跳过，
模板目录可指向任意位置）。v1.15.0 起该状态会输出按天去重的 error_log 提示；
部署就绪后设置 `$GLOBALS['siteConf']['tplRequireBaseDir'] = true` 可收紧
为强制（缺失即拒绝渲染，与 outCache 契约完全对齐）。建议所有生产环境
配置 `tplBaseDir`，并在升级验证完成后开启 `tplRequireBaseDir`。

2. **文件权限**：
   - 模板文件：只读权限
   - 缓存目录：可写权限，但限制访问

3. **路径验证**：
   - 引擎已自动验证路径，无需额外处理
   - 确保配置的路径正确

## HTML 转义和 XSS 防护

### 转义策略

Zandy_Template 采用**手动转义**策略，并自 v1.17.0 起提供**默认转义开关**：

- **默认行为**：不转义（保持向后兼容）
- **转义方式**：需要转义时手动添加 `|escape` 修饰符
- **语法**：
  - 转义：`{$var|escape}` → `htmlspecialchars($var, ENT_QUOTES, 'UTF-8')`
  - 不转义：`{$var}` → `$var`

### 默认转义开关（v1.17.0）

生产环境**强烈建议开启默认转义**——模板作者忘写 `|escape` 时的
XSS 兜底（escape-by-default 等价能力）：

```php
// 方式一：静态设置（引擎加载后执行一次）
Zandy_Template::setDefaultEscape('html');

// 方式二：siteConf 配置键（与 tpl_sandbox 同通道）
$GLOBALS['siteConf']['tpl_default_escape'] = 'html';
```

| 项 | 说明 |
|---|---|
| 上下文 | `'html'` / `'js'` / `'url'` / `'css'`；`''` 关闭（默认） |
| 覆盖面 | 全部输出形态（`{$var}` / `{echo}` / `{|函数}` / 过滤器链 / `{LANG}` / trans 占位符 / ICU 复数块 `#`）。例外：`{CONST_NAME}`（弃用形态）与 `{'NAME'|constant}` 的编译期内联形态不经转义（常量值直出），需要转义请显式接 `\|escape` |
| 逐输出豁免 | `{$var|raw}`——过滤器链含 `raw` 即免转义（需加载 plugins/filters.php） |
| 块级覆盖 | `<!--{autoescape js}-->` 等块照常覆盖默认上下文 |
| 不转义区 | `<!--{php}-->` / `<!--{literal}-->` 块天然原样 |
| 鲁棒性 | 数组/null 输出按警告形态渲染而非致命错误（`(string)` cast） |

关闭开关时与历史行为**逐字节一致**（零迁移成本）；开启即获得
escape-by-default 安全姿态。

> ⚠️ **开启时机**：请在**首个模板编译前**设置。`tpl_default_escape` 不在编译缓存键签名内——
> 产物已存在后再开启（含「部署期预编译 → 生产开启默认转义」的组合：`scripts/precompile.php`
> 不知道应用的 siteConf）会复用旧的**未转义产物**，直到模板变更 / 清空编译缓存 /
> `forceRefreshCache=true`。`auto_escape` 键在签名内，切换不受此限。

### 未转义输出点审计（validate CLI `--audit`）

批量模板目录的转义意图审计（CI 可集成的信息性报告）：

```bash
php scripts/validate.php ./templates --audit
php scripts/validate.php ./templates --audit --json   # CI/工具消费
```

逐个变量输出点三分类：

| 分类 | 含义 |
|---|---|
| `escaped` | 链中显式 `|escape`，或处于 `<!--{autoescape ctx}-->` 块内 |
| `raw` | 显式 `|raw` 豁免（信任内容的有意声明） |
| `unannotated` | 无转义声明——`auto_escape` 关闭的环境下将原样输出 |

- 排除区与引擎语义一致：`<!--{literal}-->` 块、`<!--{* 模板注释 *}-->`、
  markdown 代码栅栏（展示上下文不执行）内不扫描；
- 审计是**源码级静态启发**——报告转义意图分类，不判定数据安全性
  （trusted 内容不 escape 属正常工程决策）；
- 退出码不受审计点影响（结构错误仍为 1）；JSON 模式输出
  `files[].audit` 逐点数组与 `audit_totals` 统计。

**推荐姿态**：新项目直接开启 `tpl_default_escape`（escape-by-default）+
存量项目以 `--audit` 盘点 unannotated 点，按数据可信度逐个补 `|escape`
或标记 `|raw`。

**覆盖面**：CLI 审计只分类 `{$…}` 变量 / 管道输出点（与引擎 F-10 同口径：`$` / 引号 / 数字
开头）；`{echo …}` 与 `{|…}` 直出形态不在三分类内——需要盘点这两类直出面时用 API
`Zandy_Template::audit()`（类别 `echo直出` / `函数直出` / `raw管道`，见 api.md）。
启用 `tpl_default_escape` 后，`unannotated` 点在运行时实际已被转义——审计分类反映的是
**源码意图**而非生效配置。

### 使用场景

#### 场景 1：用户输入（必须转义）

```html
<!-- 用户输入必须转义，防止 XSS 攻击 -->
用户名：{$username|escape}
评论内容：{$comment|escape}
搜索关键词：{$keyword|escape}
```

**为什么必须转义**：
- 用户输入可能包含恶意脚本（如 `<script>alert('XSS')</script>`）
- 不转义会导致 XSS 攻击
- 转义后：`&lt;script&gt;alert(&#039;XSS&#039;)&lt;/script&gt;`（安全）

#### 场景 2：可信内容（可不转义）

```html
<!-- 系统生成的内容，来源可信，可不转义 -->
标题：{$title}
描述：{$description}
```

**什么时候可以不转义**：
- 内容由系统生成，不来自用户输入
- 内容已经过验证和清理
- 内容来源完全可信

#### 场景 3：HTML 内容（需要特殊处理）

```html
<!-- 如果变量包含 HTML 内容，需要根据情况处理 -->
<!-- 情况1：HTML 来自用户输入，必须转义 -->
用户提交的 HTML：{$userHtml|escape}

<!-- 情况2：HTML 来自系统生成，且需要渲染 -->
系统生成的 HTML：{$systemHtml}
<!-- 注意：确保 $systemHtml 的内容是安全的 -->
```

**最佳实践**：
- 如果 HTML 来自用户输入，**必须转义**（显示为纯文本）
- 如果 HTML 来自系统生成，且需要渲染，**可以不转义**（但需确保内容安全）
- 如果允许用户输入 HTML，应使用 HTML 清理库（如 HTMLPurifier）处理后再输出

### 转义实现

转义功能通过 `filters` 插件提供：

```php
// 加载 filters 插件
require_once 'plugins/filters.php';

// 或通过 builtin 插件加载
require_once 'plugins/builtin.php';
```

**转义实现方式**：
```php
// 内部实现
htmlspecialchars($var, ENT_QUOTES, 'UTF-8')
```

### 安全建议

1. **用户输入必须转义**：
   ```html
   <!-- ✅ 正确：转义用户输入 -->
   {$userInput|escape}
   
   <!-- ❌ 错误：不转义用户输入 -->
   {$userInput}
   ```

2. **系统内容可不转义**：
   ```html
   <!-- ✅ 可以：系统生成的内容 -->
   {$systemTitle}
   {$systemDescription}
   ```

3. **HTML 内容谨慎处理**：
   ```html
   <!-- ✅ 推荐：用户 HTML 转义为纯文本 -->
   {$userHtml|escape}
   
   <!-- ⚠️ 谨慎：系统 HTML 不转义（需确保安全） -->
   {$systemHtml}
   ```

4. **使用过滤器链**：
   ```html
   <!-- 可以组合多个过滤器 -->
   {$username|upper|escape}  <!-- 先转大写，再转义 -->
   {$description|truncate:50|escape}  <!-- 先截断，再转义 -->
   ```

### 常见错误

#### ❌ 错误示例 1：忘记转义用户输入

```html
<!-- 危险：用户输入未转义 -->
用户名：{$username}
评论：{$comment}
```

**风险**：如果用户输入 `<script>alert('XSS')</script>`，会导致 XSS 攻击。

#### ✅ 正确示例 1：转义用户输入

```html
<!-- 安全：用户输入已转义 -->
用户名：{$username|escape}
评论：{$comment|escape}
```

#### ❌ 错误示例 2：过度转义系统内容

```html
<!-- 不必要：系统内容不需要转义 -->
标题：{$systemTitle|escape}
```

**说明**：虽然不会造成安全问题，但会显示 HTML 实体（如 `&lt;`），影响显示效果。

#### ✅ 正确示例 2：系统内容不转义

```html
<!-- 正确：系统内容不转义 -->
标题：{$systemTitle}
```

### 安全检查清单

- [ ] 所有用户输入是否都使用了 `|escape` 转义？
- [ ] 表单提交的数据是否都转义了？
- [ ] URL 参数、Cookie 数据是否都转义了？
- [ ] 数据库存储的用户数据输出时是否转义了？
- [ ] HTML 内容是否根据来源正确处理了（用户输入转义，系统生成可不转义）？
- [ ] 是否已开启默认转义（`tpl_default_escape` / `setDefaultEscape('html')`），或已用 `--audit` 盘点存量模板的未转义输出点？
- [ ] 开启默认转义前，编译缓存是否已在开启后的配置下重新生成（该键不在缓存键签名内）？

## 最佳实践

### 开发环境

```php
// 可以使用完全开放模式（默认），方便调试
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

### 生产环境

```php
// 推荐：白名单模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
```

### 高安全要求

```php
// 推荐：显式传递模式
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### 模板来源不可信

如果模板来源不可信，必须：

1. **使用显式传递模式**：
   ```php
   $html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
       'user' => $user
   ]);
   ```

2. **禁用 PHP 代码块**（如果可能）：
   - 在模板解析阶段过滤 `<!--{php}-->` 语法
   - 或使用模板验证机制

3. **严格验证模板路径**：
   - 确保模板文件在允许的目录内
   - 使用白名单机制限制可包含的文件

## 安全检查清单

- [ ] 生产环境是否使用白名单模式或显式传递模式？
- [ ] 模板文件权限是否正确（只读）？
- [ ] 缓存目录权限是否正确（可写但限制访问）？
- [ ] 模板路径配置是否正确？
- [ ] 如果模板来源不可信，是否禁用了 PHP 代码块？
- [ ] 是否使用了 `includeTemplate()` 或 `getTemplateVars()` 而不是直接 `extract($GLOBALS)`？

## 输出转义与静态文本

### auto_escape 的覆盖面

`$GLOBALS['siteConf']['auto_escape'] = true` 时：

- **自动转义**：`{$var}`、`{$var|upper}` 等变量输出语法（仅 `{$` 开头的花括号）
- **不转义**：`{echo ...}`、无链的 `{|函数}`（v1.19.0，与 `{echo}` 同级）、`{LANG key}`、`{CONSTANT}`（弃用形态）、`<!--{php}-->` 块、include 的子模板输出
  （`autoescape` 上下文块是例外：块内 `{LANG}` 与 `trans` 输出按上下文转义，
  显式 `|escape` 也不会被二次转义）
- **不受影响**：CSS/JS 里的普通花括号（`.a{color:red}`、`{a:1}`）——auto_escape 只认 `{$` 开头

### 静态文本逐字保真

模板中的静态文本按字面输出：`$total`、`\n`、`\t`、`${user}` 等不会被 PHP 插值或转义处理
（历史版本会把这些文本交给 heredoc 插值，导致内容被静默篡改）。

注意例外：`{$var}` 形式是模板变量输出语法（会插值），若需要在文本中原样输出
`{$` 字样，请使用 `{echo '{'}` 组合或改写文案。

### 模板路径与缓存路径

- 模板名会做穿越校验（`../` 等分量被拒绝），但仍建议使用白名单路由映射，
  而不是把请求参数直接拼接为模板文件名
- 模板名在进入文件系统调用前会拒绝 NUL 字节与超过 4096 字节的超长名字
  （PHP 8 对含 NUL 的路径会抛 `ValueError`）；目录/缓存路径同样受限
- HTTP_HOST 拼入编译缓存子目录前会做白名单清洗；生产环境建议同时在
  Web 服务器层固定 Host（如 Nginx `server_name` 校验）或定义 `PROJECT_NAME` 常量
- 显式传入的 `$cacheDir` 参数必须位于 `tplCacheBaseDir` 配置目录内部（边界校验强制）
- 引擎创建的缓存目录统一 0755、缓存文件 0644（历史版本为 0777）；
  临时文件使用目标目录内 `tempnam()` 随机名，写入前复核非符号链接

### 错误页信息（V2-10）

`tpl_debug` 关闭（生产默认）时，模板缺失/语法错误等致命错误页面只显示
模板名与通用提示，**不包含部署绝对路径与编译产物行内容**；完整诊断写入
`error_log` 供运维定位。开发环境可设置：

```php
$GLOBALS['siteConf']['tpl_debug'] = true; // 错误页保留路径/产物行/详细错误
// 或定义常量 TPL_DEBUG
```

## 更多信息

- [使用指南](usage.md) - 详细的使用说明
- [API 参考](api.md) - 完整的 API 文档
- [语法参考](syntax.md) - 完整的模板语法
- [性能优化指南](performance.md) - 性能优化建议和最佳实践
