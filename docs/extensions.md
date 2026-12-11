# 扩展协议（v1.11.0，协议版本 1.0）

> [English](extensions.en.md) | 中文

> 本文是模板引擎扩展点的**成文契约**：三个扩展点的签名、参数、返回值、
> 生命周期、挂点时机与稳定承诺。第三方插件以本协议为准，而非以既有
> 插件为逆向样本。协议版本常量：`Zandy_Template::ZPTE_EXTENSION_PROTOCOL_VERSION`
> （规范名，v1.18.0；旧名 `ZTE_EXTENSION_PROTOCOL_VERSION` 已于 v1.20.1 移除）。

## 一、三个扩展点总览

> 另有**错误消息语言包**注册 API：`Zandy_Template::registerErrorMessages($lang,
> $messages, $suggestions)`（或经 `Zpte::registerErrorMessages(...)` 门面）——
> 第三方语言以插件文件形态注册，不属于扩展协议版本化范围，契约见
> [api.md](api.md#registererrormessages)。

| 扩展点 | 注册方法 | 用途 | 挂点 |
|---|---|---|---|
| 指令插件 | `registerDirective($name, $handler, $position, $options)` | 自定义 `<!--{name ...}-->` 语法 | before=核心编译前 / after=核心编译后（产物上） |
| 过滤器插件 | `registerFunction($name, $handler, $position, $options)` | 自定义 `{$var\|name:param}` 过滤器（亦可接在 `{\|函数}` 之后） | 同上 |
| 校验器插件 | `registerValidator($validator)` | 编译期模板校验（可 halt） | 前置阶段（源模板，每次编译仅执行一次） |

`$options`（v1.19.0）：`array('deprecated' => array('since' => 'x.y', 'use' => '替代写法',
'message' => '补充说明'))` 标记弃用——模板用到时编译期触发 `E_USER_DEPRECATED` 并计入
`Zandy_Template::getDeprecations()`（键 `directive:<名>` / `function:<名>`，同键每进程一次）；
功能保留。`contract` 选项已于 v1.16.0 移除，传入触发告警。

> **Composer 安装说明**：通过 Composer 安装时，`composer.json` 的 `autoload.files`
> 会自动加载全部内置插件（模板继承、宏、片段缓存、组件与槽、filters、debug-info 等）——
> 它们**总是启用**，无需（也不能重复）手动注册；手动安装则需自行
> `require_once` 所需插件文件。编写自定义插件时请假设内置插件已存在
> （同名重复注册会被忽略并触发 `E_USER_WARNING` 提示）。

`$position`：`'before'`（默认 `'after'`）——before 插件在核心编译**之前**
处理源模板（可做语法预处理/转换）；after 插件在核心编译**之后**的产物
字符串上执行（自定义指令在此接管）。

## 二、指令插件契约

```php
Zandy_Template::registerDirective('my-tag', function ($content, $params, $context) {
    return '<div class="my">' . $content . '</div>';
});
```

**handler 签名**：`function (string $content, string $params, array $context): string`

| 参数 | 说明 |
|---|---|
| `$content` | 块级形态的标签体内容（`<!--{my-tag}-->内容<!--{/my-tag}-->` 的中间部分）；单行形态为空串 |
| `$params` | 标签参数（`<!--{my-tag a=1}-->` 的 `a=1`，已 trim）；无参为空串 |
| `$context` | 上下文数组，字段见下表 |
| 返回值 | 替换标签（及块体）的字符串，原样进入产物 |

**两种匹配形态**（同一 handler 都会收到）：
- 块级：`<!--{name params}-->内容<!--{/name}-->` → `$content` = 中间内容
- 单行：`<!--{name params}-->`（后面不跟 `<!--{/name}-->`）→ `$content` = `''`

**context 字段**：

| 字段 | 类型 | 说明 |
|---|---|---|
| `tplDir` | string | 模板目录（规范化后） |
| `cacheDir` | string | 缓存目录（规范化后） |
| `EOB` | string | 本次编译的 heredoc 标识符（生成代码需要 heredoc 隔离时使用） |
| `tplFileName` | string | 模板文件名（parse 层传入，可能为空串） |

**发射形态（静态岛接管契约，v1.19.0 起标记经 API 取得）**：handler 返回值原样进入产物，
产物此时正处于静态上下文中（heredoc/nowdoc=heredoc 岛、quote=单引号 echo 串、
native=内联 HTML）——需要插入 PHP 代码时必须「关闭当前静态上下文 → 代码 →
重开静态上下文」，开 / 关标记**经 `Zandy_Template::staticIslandClose($EOB)` /
`staticIslandOpen($EOB)` 取得**（四产物形态自适应），不要硬编码 `echo <<<$EOB` /
`$EOB;`，也不要用 `getHeredocStart($EOB)` / `getHeredocEnd($EOB)`（后者服务编译器
核心，quote 形态返回空串——替换的 PHP 会落进单引号字符串字面量，产物损坏）：

```php
Zandy_Template::registerDirective('my-if', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // 单行形态：if (...) {   —— 闭合由配对的 /my-end 类指令发射
    return Zandy_Template::staticIslandClose($EOB) . "\r\nif ($params) { " . Zandy_Template::staticIslandOpen($EOB);
});
```

块级形态下 `$content` 是配对好的整个块体，由开标签 handler 一次包裹：
`staticIslandClose` + 代码 + `staticIslandOpen` + `$content` + `staticIslandClose` + 代码 + `staticIslandOpen`
（custom-loop / component 同构；闭合标签 handler 在块级形态下不会被调用）。

**内置参照实现**（组件与槽，plugins/component.php）：

- `component`/`embed`/`slot` 三个块级指令插件，示范「运行时单栈类型
  标记路由」与「heredoc 接管契约」（EOB 终止/重开数量守恒，
  custom-loop 同构）；
- **关键约束**（踩坑回归锁，新块级插件必读）：handler **不得**对
  `$content` 递归 `Zandy_Template::parse()`——栈式配对由内向外替换后，
  content 是「静态文本 + 内层产物代码」混合体，二次编译会把产物代码
  当静态文本处理（heredoc 系形态塞进静态块并遭阶段 13 转义，quote /
  native 形态落进单引号串 / 内联 HTML），嵌套场景产物必然损坏；
  需要执行体的插件用「staticIslandClose + 代码 + staticIslandOpen」的
  发射段包裹 content（见 custom-loop / component 实现）；
- 组件渲染走 `Zpte::engine()->includeTemplate()`（独立实例 + 变量
  隔离），沙箱/守护与 include 全量同口径。

## 三、过滤器插件契约

```php
Zandy_Template::registerFunction('my-filter', function ($value, $params) {
    return 'my_php_func(' . $value . ', ' . var_export($params, true) . ')';
});
```

**handler 签名**：`function (string $value, string $params): string`

| 参数 | 说明 |
|---|---|
| `$value` | 当前表达式串（链式调用时为前一过滤器的输出表达式） |
| `$params` | 冒号后的参数原文（`{$v\|my-filter:50}` 的 `50`；引号参数已去引号）；无参为空串 |
| 返回值 | **变换后的 PHP 表达式串**（不是最终输出——引擎包 `echo <返回值>;`） |

**链式语义**：`{$v|f1|f2:p}` 按从左到右依次调用，`$value` 逐段传递。
**特殊过滤器**：`raw`（移除自动转义）与 `escape`（显式转义）为协议保留名，
自定义过滤器不得使用。

**`{|函数输出}` 链接（v1.19.0）**：`{|callee:args|f1|f2}` 与 `{$var|f1|f2}` 共用同一
链式内核——handler 收到的 `$value` 是函数调用表达式串；链上未注册的过滤器名
在编译期 halt（不静默丢过滤器）。

**参数包装约定**（v1.12.0 明确，内置按需插件同款）：

引擎对过滤器参数的处理是——首个 `:` 分隔过滤器名与参数，参数**整体**
被引号包裹时剥掉两端引号后传给 handler。因此 handler 收到的 `$params`
可能是裸值（引号已被剥除），插件负责把裸值包装回合法 PHP 表达式：

| 参数形态 | 约定 | 示例 |
|---|---|---|
| `$` 开头 | 表达式直通（不包装） | `{$v\|my-filter:$docroot}` |
| 其余裸值 | 插件补引号成字符串字面量 | `{$v\|my-filter:on}` → `'on'` |
| 多参数 | `,` 分隔（**不可用裸 `:`**——会被首 `:` 规则吞并） | `{$v\|my-filter:3,4}` |
| 数组/复杂表达式 | 原样直通（`[` 开头无引号剥除） | `{$v\|my-filter:["k"=>1]}` |

参考实现（内置插件统一模式）：

```php
$wrap = function($p) {
    $p = trim($p);
    if ($p === '') return "''";
    if ($p[0] === '$') return $p;              // 表达式直通
    return "'" . addslashes(trim($p, "'\"")) . "'";  // 字符串字面量
};
```

## 四、校验器契约

```php
Zandy_Template::registerValidator(function ($templateSource, $protectedRanges = null) {
    if (strpos($templateSource, 'FORBIDDEN') !== false) {
        Zandy_Template::halt('模板含禁用内容', true);
    }
});
```

**签名**：`function (string $templateSource, array|null $protectedRanges = null): void`
- 入参为**源模板**（编译前）；发现问题调用 `Zandy_Template::halt($msg, true)`
- `$protectedRanges`（v1.17.0）：受保护区间表——每项 `array(起始字节偏移, 结束字节偏移)`，
  覆盖 literal 块与 markdown 代码栅栏（展示上下文）；区间内的指令标签是展示文本
  （文档示例），正则扫描应跳过（内置 when / custom-loop 校验器已按此实现）
- 受 `setValidationEnabled(false)` 总开关控制
- 仅注册校验器（无 before 插件）时也会独立执行（v1.11.0 协议修正）

## 五、生命周期

```
注册（进程启动/插件文件加载）
  → parse() 前置阶段：before 指令/函数插件处理源模板；校验器运行
  → 结构扫描（块栈校验，含插件指令名豁免——未知指令不透明）
  → token 编译核心：未知指令 verbatim 保留
  → after 插件阶段：自定义指令/过滤器在产物上接管
  → 阶段 13 保真转义 → 片段缓存后处理 → 产物
```

## 六、稳定承诺（协议 1.x）

- handler 签名、context 字段名、挂点时机在 1.x 内**不破坏变更**
- 新增 context 字段视为兼容变更（插件须用 `isset` 防御）
- 保留名清单（内置指令/过滤器名）只增不减——插件不得依赖注册与内置同名的指令
- 重复注册防护：同名先到先得（第二个 handler 被忽略并触发 `E_USER_WARNING`——
  加载顺序决定的语义必须可见）
- 协议版本号变更规则：破坏变更升主版本（2.0），兼容新增升次版本

## 七、内省 API

> v1.17.0：`resources/zpte-plugin-stubs.php` 提供插件作者静态分析桩
> （PHPStan/Psalm/IDE 补全——回调契约与 $_zpte_loop 形状声明），
> 全部 function_exists 包裹，引入零运行时冲突。

```php
Zandy_Template::getRegisteredDirectives();  // array('before'=>[名=>handler], 'after'=>[...])
Zandy_Template::getRegisteredFunctions();   // 同上
Zandy_Template::getRegisteredValidators();  // array(callable, ...)
Zandy_Template::ZPTE_EXTENSION_PROTOCOL_VERSION; // '1.0'（规范名；ZTE_ 旧名已于 v1.20.1 移除）
```

## 八、插件骨架与最佳实践

最小可运行骨架见 `plugins/skeleton.php`（复制改名即可起步）。最佳实践：

1. **命名前缀**：插件指令/过滤器名加前缀（`mytag-`）防与内置及他插件冲突
2. **输出转义**：handler 输出的用户数据必须 `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`
3. **halt 诊断**：校验失败用 `halt($msg, true)` 并含足够定位信息
4. **沙箱兼容**：不要把模板属性/参数当 PHP 表达式裸拼——先调用
   `Zandy_Template::checkExpressionAllowed($expr, $line)`（沙箱/策略不通过会 halt）
5. **单文件分发**：插件为单 PHP 文件，require 即注册，无构造无状态

## 九、沙箱与插件边界（v1.14.x）

**沙箱只审计模板原文，不审计插件生成的代码。** `tpl_sandbox` 与
`tpl_sandbox_policy` 在编译期检查的是宿主模板里的表达式与调用面；插件在
编译流水线中直接生成的 PHP 代码不会再送检。由此产生以下硬性约束：

1. **插件必须可信**：启用插件即信任其代码。只 require 来自可信来源的
   插件文件，不要加载用户上传、数据库下发或低权限角色可改写的插件。
2. **不得把参数当表达式拼接**：指令处理器 / 过滤器若要把属性值或参数
   当作 PHP 表达式使用，必须先用公共检查入口复检，再拼接进产物：

```php
// 指令插件：属性值作为表达式使用前
Zandy_Template::checkExpressionAllowed($expr, $line); // 超全局/危险构造/策略白名单

// 过滤器插件：参数作为表达式使用时同样处理
Zandy_Template::checkExpressionAllowed($arg, $line);
```

插件内若生成动态文件路径，还需自行做边界校验（`isTemplatePathInTplDir()`、
`isCachePathSafe()`）；沙箱不会替代这些文件系统边界检查。

3. **参数作为回调 / 可调用值同样是调用面**：把模板参数当回调传给 `array_map` /
   `call_user_func` 一类函数时，回调指向必须是编译期可静态校验的形态——内置集合
   管道过滤器（map / filter / reduce / sort）即按此口径：函数名字符串、
   `Class::method`、数组 callable 在编译期合成调用形态送策略白名单校验
   （v1.19.0 起）；变量回调（`{$rows|map:$cb}`）的指向由宿主 assign 决定
   （与变量输出同信任级），模板作者无法经其注入新调用面。插件接受回调参数时
   应复用同一口径（`checkExpressionAllowed()` 或合成调用形态送检），见 security.md
   「沙箱模式与策略对象」

沙箱模式下的变量注入也已收紧：`tpl_sandbox` 开启时 `extractTemplateVars()`
只注入调用方显式传入的 `$vars`，不注入 `siteConf` 与全局变量（V2-09）。
