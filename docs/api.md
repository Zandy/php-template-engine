# API 参考

> [English](api.en.md) | 中文

本文档提供 ZPTE 模板引擎的完整 API 参考。

> **API 形态**：两条真名入口 + 一组兼容别名（v1.21.0 反转批）——① 实例 API
> `Zpte::engine(array('tplDir' => ...))`（返回 `ZpteEngine`，状态隔离，新代码首选）；
> ② 静态入口 `Zpte::validate(...)` 等（v1.21.0 起 `Zpte` 为真身实现，非转发）。
> **兼容别名**：旧名 `Zandy_Template` / `Zandy_Template_Engine` / `Zandy_Template_Error` /
> `Zandy_Template_RuntimeException` / `Zandy_Template_SandboxPolicy` 经 class_alias 与新名
> **等同可用**（一等公民，无弃用通知；移除时机另行公告）。

> **签名约定**：文中 PHP 签名为**类型化示意形态**（标注参数/返回契约）——
> 引擎实际代码为无类型签名（PHP 5.6 兼容约束），调用方无需 PHP 7+。
> 类型以各方法的参数/返回值说明为准。

## 目录

- [outString()](#outstring)
- [stream()](#stream)
- [outStream()](#outstream)
- [getCompileConfigSignature() / getTemplateDepsSignature()](#getcompileconfigsignature--gettemplatedepssignature)
- [outCache()](#outcache)
- [includeTemplate()](#includetemplate)
- [includeCompiledWithVars()](#includecompiledwithvars)
- [validate()](#validate)
- [validateDetailed()](#validatedetailed)
- [audit()](#audit)
- [getLastSourceMap()](#getlastsourcemap)
- [弃用通知通道（getDeprecations）](#弃用通知通道getdeprecations)
- [ZpteError（异常模式）](#zpteerror异常模式)
- [checkExpressionAllowed()](#checkexpressionallowed)
- [getHeredocStart() / getHeredocEnd()](#getheredocstart--getheredocend)
- [getRegisteredDirectives() / getRegisteredFunctions() / getRegisteredValidators()](#getregistereddirectives--getregisteredfunctions--getregisteredvalidators)
- [mapCompiledLine()](#mapcompiledline)
- [getTemplateVars()](#gettemplatevars)
- [out()](#out)
- [outHTML()](#outhtml)
- [outEval()](#outeval)
- [check_syntax()](#check_syntax)
- [插件系统](#插件系统)
  - [registerDirective()](#registerdirective)
  - [registerFunction()](#registerfunction)
  - [registerValidator()](#registervalidator)
  - [setValidationEnabled()](#setvalidationenabled)
  - [isValidationEnabled()](#isvalidationenabled)
  - [loadBuiltinPlugins()](#loadbuiltinplugins)
- [站点配置访问器](#siteconfvalue)
  - [getSiteConf()](#getsiteconf)
  - [siteConfRaw()](#siteconfraw)
  - [siteConfValue()](#siteconfvalue)
  - [setSiteConfValue()](#setsiteconfvalue)
  - [clearSiteConfValue()](#clearsiteconfvalue)
  - [clearCache()](#clearcache)
  - [setSiteConf()](#setsiteconf)
  - [onProduct()](#onproduct)
  - [serverHost()](#serverhost)
  - [globalValue()](#globalvalue)
  - [displayFenceLiteralize()](#displayfenceliteralize)
- [输出转义](#setdefaultescape)
  - [setDefaultEscape()](#setdefaultescape)
  - [getDefaultEscape()](#getdefaultescape)
- [片段缓存存储委托](#setfragmentcachestore)
  - [setFragmentCacheStore()](#setfragmentcachestore)
  - [fragmentStoreHooks()](#fragmentstorehooks)
- [trans ICU 复数](#transpluralcategory)
  - [transPluralCategory()](#transpluralcategory)
  - [transPickVariant()](#transpickvariant)
- [片段运行时状态](#fragmentruntimeget)
  - [fragmentRuntimeGet() / fragmentRuntimeSet() / fragmentRuntimeUnset()](#fragmentruntimeget--fragmentruntimeset--fragmentruntimeunset)
- [缓存模式常量](#缓存模式常量)

## outString()

返回填充数据后的 HTML 字符串（推荐）

### 语法

```php
public static function outString(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    array|null $vars = null
): string
```

### 参数

- `$tplFileName` (string) - 模板文件名
- `$tplDir` (string) - 模板目录（可选，默认使用 `$GLOBALS['siteConf']['tplDir']`）
- `$cacheDir` (string) - 缓存目录（可选，默认使用 `$GLOBALS['siteConf']['tplCacheBaseDir']`）
- `$forceRefreshCache` (bool) - 是否强制刷新缓存（默认 false）
- `$vars` (array|null) - 显式传递的变量数组（可选，如果提供则只使用这些变量）

### 返回值

返回填充数据后的 HTML 字符串。

### 使用示例

```php
// 方式1：使用全局变量（向后兼容）
$GLOBALS['user'] = $user;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
echo $html;

// 方式2：显式传递变量（推荐，更安全）
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
echo $html;

// 方式3：配置白名单模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
```

## outCache()

返回编译后的缓存文件路径，然后 include

### 语法

```php
public static function outCache(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false
): string|false
```

### 参数

- `$tplFileName` (string) - 模板文件名
- `$tplDir` (string) - 模板目录（可选）
- `$cacheDir` (string) - 缓存目录（可选）
- `$forceRefreshCache` (bool) - 是否强制刷新缓存（默认 false）

### 返回值

返回编译后的缓存文件路径，失败返回 false。

### 使用示例

```php
// 方式1：使用 includeTemplate()（推荐，支持安全模式）
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// 方式2：手动 include（需要手动处理变量）
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars(['user' => $user]));
include $cacheFile;

// 方式3：使用全局变量（向后兼容，但不推荐）
$GLOBALS['user'] = $user;
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract($GLOBALS);  // ⚠️ 安全问题
include $cacheFile;
```

## includeTemplate()

安全地 include 模板文件（推荐用于 outCache 方式）

### 语法

```php
public static function includeTemplate(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    array|null $vars = null
): void
```

### 参数

- `$tplFileName` (string) - 模板文件名
- `$tplDir` (string) - 模板目录（可选）
- `$cacheDir` (string) - 缓存目录（可选）
- `$forceRefreshCache` (bool) - 是否强制刷新缓存（默认 false）
- `$vars` (array|null) - 显式传递的变量数组（可选）

### 返回值

无返回值，直接输出模板内容。

### 使用示例

```php
// 方式1：使用全局变量（向后兼容）
$GLOBALS['user'] = $user;
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir);

// 方式2：显式传递变量（推荐，更安全）
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// 方式3：配置白名单模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir);
```

## includeCompiledWithVars()

带显式变量包含编译产物（v1.12.0，template with= 传参的运行时支撑）

### 语法

```php
public static function includeCompiledWithVars(
    string $compiledFile,
    array $vars
): mixed
```

### 参数

- `$compiledFile` (string) - 编译产物路径（通常为 outCache 返回值）
- `$vars` (array) - 变量集（在独立作用域 extract 后 include）

### 返回值

include 返回值（失败 false）。

### 说明

在独立作用域 extract（EXTR_SKIP 保护本方法参数名）后 include——
传入变量不泄漏到调用方作用域。template 指令的 with=/only 即构建于
此方法之上；一般用于需要"显式变量集 + 隔离包含"的自定义场景。


## validate()

结构诊断（不 halt）：收集全部模板结构错误，返回消息数组。

### 语法

```php
public static function validate(string $template): array
```

### 参数

- `$template` (string) - 模板内容

### 返回值

array - 诊断消息列表（合法模板返回空数组）

### 使用示例

```php
$diags = Zpte::validate($tpl);
foreach ($diags as $msg) {
    echo $msg, "\n";
}
```

## validateDetailed()

结构化结构诊断（v1.13.0）：在 validate() 基础上为每条诊断附加错误码、
行号、修复建议与源码片段，便于 IDE 插件与 CI 集成消费。

### 语法

```php
public static function validateDetailed(string $template): array
```

### 参数

- `$template` (string) - 模板内容

### 返回值

array - 诊断列表，每项字段：

| 字段 | 类型 | 说明 |
|---|---|---|
| `code` | string | 错误码（见下表，规范码 ZPTE1xx） |
| `level` | string | `error` |
| `line` | int | 模板行号（无法提取时为 0） |
| `message` | string | 原始诊断消息（与 validate() 一致；语言随 `tpl_error_lang`，默认 zh） |
| `suggestion` | string | 修复建议 |
| `snippet` | string | 出错行源码片段（超 160 字符截断加 …） |

> v1.20.1 起不再返回 `legacy_code` 字段（历史码 ZTE1xx 已移除）——消费方统一读 `code`（ZPTE1xx）。

错误码表：

| 错误码 | 含义 |
|---|---|
| ZPTE101 | 未闭合块 |
| ZPTE102 | 多余闭合 |
| ZPTE103 | 交错嵌套 |
| ZPTE104 | 分支位置（elseif/else/重复 else） |
| ZPTE105 | 循环空态挂靠（loop-else / foreach-else / for-else 未直接位于对应循环内，或同块重复） |
| ZPTE106 | switch 子块位置 |
| ZPTE107 | 重复 default |
| ZPTE110 | ICU 复数/选择块分支体未闭合（v1.19.0；validate 与编译期 fail-fast 同源） |
| ZPTE100 | 其他结构错误 |

### 使用示例

```php
foreach (Zpte::validateDetailed($tpl) as $d) {
    printf("[%s] 第 %d 行：%s\n  建议：%s\n", $d['code'], $d['line'], $d['message'], $d['suggestion']);
}
```

## audit()

未转义输出点审计（开发期工具）：词法走查模板，列出「数据未经转义直出」的
输出点，用于定位 XSS 风险面。与 CLI `validate --audit` 的三分类互为补充
（CLI 按源码静态分类、面向模板目录；本 API 面向单模板，且覆盖 `{echo}` /
`{|…}` 直出形态）。

### 语法

```php
public static function audit(string $template): array
```

### 参数

- `$template` (string) - 模板内容

### 返回值

审计列表，每项 `array('line' => int, 'type' => string, 'snippet' => string)`：

| type | 含义 |
|---|---|
| `off态未转义` | `{$var}` 或无转义声明的管道（如 `{$v\|upper}`）在 `auto_escape` 关闭、`tpl_default_escape` 未设置且不在 autoescape 块内——原样输出 |
| `echo直出` | `{echo 表达式}` |
| `函数直出` | `{\|函数}` 无链，或链上无 `escape` / `raw`（v1.19.0 新增类别） |
| `raw管道` | 链上显式 `\|raw`（含 `{\|函数\|raw}`） |
| `守卫原样` | 标签体含 `=` / `;` 的输出（引擎原样保留不编译）或 `$_zpte_*` 引擎内部变量（loop 元数据 `$_zpte_loop` 及历史名 `$_zte_loop`——后者已于 v1.20.1 移除，仅在审计分类中豁免，运行时不再生成——按普通变量审计；旧前缀 `$_zte_*` 仅历史模板兜底） |

不计入：autoescape 块内、`auto_escape` 开启、`tpl_default_escape` 已设置、
链含 `|escape` 的输出点；展示上下文（markdown 代码栅栏）先行 literal 化，
与 validate 同契约。

### 使用示例

```php
foreach (Zpte::audit($tpl) as $p) {
    printf("第 %d 行 [%s] %s\n", $p['line'], $p['type'], $p['snippet']);
}
```

## getLastSourceMap()

读取最近一次编译的 source map（产物行号 → 模板行号；`mapCompiledLine()`
省略第二参时的默认数据源）。

### 语法

```php
public static function getLastSourceMap(): array
```

### 返回值

`array(产物行号 => 模板行号)`；进程内尚未编译过时为空数组。

## 弃用通知通道（getDeprecations）

引擎内置的 deprecation 通道（v1.19.0）：编译期用到弃用语法——当前为
`{time}` / `{now}` / `{date "格式"}` / `{CONST_NAME}` 四个输出形态，或经
`$options['deprecated']` 标记的插件指令 / 过滤器——时触发。双通道并行：
① `E_USER_DEPRECATED`（`@` 触发，默认静默；应用自设的 error handler 仍可
收集）；② 进程内收集器（本节 API），供 debug-bar / CI 程序化消费。同一键
每进程只触发一次。

### 语法

```php
public static function getDeprecations(): array
public static function addDeprecation(string $key, string $message): void
public static function clearDeprecations(): void
```

- `getDeprecations()` - 已收集的弃用通知：`array(0 => array('key' => string, 'message' => string), ...)`
- `addDeprecation($key, $message)` - 记录一条弃用通知（插件作者可复用同一通道；`$key` 为去重键）
- `clearDeprecations()` - 清空收集器与去重集（测试 / 长驻进程分段消费）

### 弃用键

| 键 | 弃用形态 | 替代写法 |
|---|---|---|
| `output:time` | `{time}` | `{\|time}` |
| `output:now` | `{now}` | `{\|date:'Y-m-d H:i:s'}` |
| `output:date` | `{date "格式"}` | `{\|date:'格式'}` |
| `output:const` | `{CONST_NAME}` | `{\|constant:'NAME'}` / `{'NAME'\|constant}` / `{echo constant('NAME')}` |
| `directive:<名>` | 插件指令（`registerDirective()` 的 `options['deprecated']`） | 标记中的 `use` 字段 |
| `function:<名>` | 插件过滤器（`registerFunction()` 的 `options['deprecated']`） | 标记中的 `use` 字段 |

当前版本弃用形态**功能保留**，下个 MINOR 移除；`{echo}` / `{LANG key}` 不在弃用范围。

### 使用示例

```php
Zpte::clearDeprecations();
$html = Zpte::outString('page.zpte.htm', $tplDir, $cacheDir);
foreach (Zpte::getDeprecations() as $d) {
    error_log('[弃用] ' . $d['key'] . '：' . $d['message']);   // CI 中非空即告警
}
```

## ZpteError（异常模式）

结构诊断默认走 `halt()`（输出错误页并 `exit(255)`）。开启异常模式（v1.18.0）
后，编译期**结构诊断族**（ZPTE1xx）改抛 `ZpteError`（`Exception`
子类；兼容旧名 `Zandy_Template_Error`），进程内可捕获：

```php
Zpte::setSiteConfValue('tpl_error_mode', 'exception');   // 或 define('ZPTE_ERROR_MODE', 'exception')
try {
    Zpte::outString('page.zpte.htm', $tplDir, $cacheDir);
} catch (ZpteError $e) {
    // $e->zpteCode      规范诊断码（ZPTE1xx）
    // $e->legacyCode    历史码（ZTE1xx；仅异常载荷保留，validateDetailed 输出已移除）
    // $e->templateLine  模板行号（0 = 未知）
    // $e->suggestion    修复建议（当前语言）
    // $e->snippet       出错行源码片段
}
```

- 默认 `'halt'` 行为逐字不变；实例 API 等价配置：
  `Zpte::engine(array('tpl_error_mode' => 'exception'))` 或构造后
  `$engine->setConfig('tpl_error_mode', 'exception')`
- 仅结构诊断族走异常；参数级诊断（ZPTE100 族）与其余 halt 文案维持 halt
- 文案语言随 `tpl_error_lang`（`'zh'` 默认 / `'en'`；常量 `ZPTE_ERROR_LANG`），
  第三方语言包见 [registerErrorMessages()](#registererrormessages)

## checkExpressionAllowed()

表达式安全检查统一入口（沙箱 / 策略；插件作者复用——详见 security.md
「沙箱与插件边界」与 extensions.md 第九节）。

### 语法

```php
public static function checkExpressionAllowed(string $expr, int $line = 0): bool
```

### 判定顺序

1. 超全局变量（`$GLOBALS` 与 `$_*` 家族）——沙箱开启即拒绝
2. 危险语言构造（反引号 / include / require / eval）——沙箱开启即拒绝
3. 策略白名单（仅配置 `tpl_sandbox_policy` 时）：函数 / 方法 / 属性 / 静态调用
   逐项校验，不可静态判定的动态调用面一律拒绝

未开启沙箱时直接放行（非沙箱模式行为不变）。检查失败调用 `halt()`（诊断含
模板行号，`$line` 为 0 时省略行号）；通过返回 `true`。

### 使用示例

```php
// 插件把模板属性当表达式拼接前的复检
Zpte::checkExpressionAllowed($expr, $line);
$code = 'my_func(' . $expr . ')';   // 能执行到这里即通过
```

## getHeredocStart() / getHeredocEnd()

产物静态块发射辅助（v1.19.0，随 `tpl_product_syntax` 开关引入；指令插件作者使用）。

### 语法

```php
public static function getHeredocStart(string $EOB): string
public static function getHeredocEnd(string $EOB): string
```

- `getHeredocStart()` - 静态文本块开标记：`echo <<<EOB\r\n`（heredoc）或
  `echo <<<'EOB'\r\n`（nowdoc）；**quote / native 形态返回空串**（该两形态无
  heredoc 岛——插件产物替换不得使用本方法，见下方警告）
- `getHeredocEnd()` - 静态文本块闭标记：`\r\nEOB;`（heredoc / nowdoc）；
  **quote / native 形态返回空串**

### 说明

- `$EOB` 取 `$context['EOB']`（本次编译的 heredoc 标识符）；
- ⚠️ **插件作者请改用 [staticIslandClose() / staticIslandOpen()](#staticislandclose--staticislandopen)**：
  本对方法服务编译器核心（quote 形态返回空串）——插件产物替换在 quote 形态
  下用本对方法会把 PHP 落进单引号字符串字面量，产物损坏；
- 发射形态示例见 [registerDirective()](#registerdirective)。

## staticIslandClose() / staticIslandOpen()

插件产物替换的静态上下文开 / 关标记（v1.19.0，四产物形态自适应；指令插件作者使用）。

### 语法

```php
public static function staticIslandClose(string $EOB): string
public static function staticIslandOpen(string $EOB): string
```

### 说明

插件 handler 在产物上替换标签时，标签位于静态上下文中——替换契约为
`staticIslandClose` + PHP 代码 + `staticIslandOpen`：

| 产物形态 | Close（关闭静态上下文） | Open（重开静态上下文） |
|---|---|---|
| heredoc / nowdoc | `\r\nEOB;`（岛终止） | `echo <<<'EOB'`（岛重开） |
| quote | `';`（闭合单引号串） | `echo '`（重开单引号串） |
| native | `<?php `（进入 PHP 岛） | `?>`（退出 PHP 岛） |

- `$EOB` 取 `$context['EOB']`；发射形态示例见 [registerDirective()](#registerdirective)
  与 [extensions.md](extensions.md)「发射形态」节。

## setConfig() / getConfig()

实例配置读写（与构造参数同键同名；渲染回调期叠加进 siteConf）：

```php
$engine->setConfig('tpl_error_lang', 'ja');   // 单独设置（构造后亦可）
$engine->setConfig('tpl_error_lang', null);   // null = 从实例配置移除（回退 siteConf/默认）
$lang = $engine->getConfig('tpl_error_lang'); // 读取
$all  = $engine->getConfig();                 // 全量读取
```

## registerErrorMessages()

注册第三方错误消息语言包（插件式语言包：语言包文件 require 后调用即生效，
引擎核心零 I/O——不扫描任何目录）。

```php
// 语言包文件（如 lang/ja.php）：require 后调用注册
Zpte::registerErrorMessages('ja', array(
    // 键 = 诊断目录码（含变体后缀），占位符与内置目录一致
    'ZTE101' => 'テンプレート構文エラー：閉じられていないブロック指令があります：{parts}',
), array(
    // 键 = 规范族码（ZPTE1xx）
    'ZPTE101' => '対応する閉じタグを追加してください（例：<!--{/if}-->）',
));

Zpte::setSiteConfValue('tpl_error_lang', 'ja'); // 激活（收敛写入口）
// 实例 API 用户：Zpte::engine(array('tpl_error_lang' => 'ja', ...)) 构造参数等价（Zpte 为引擎静态门面短入口）
```

语义：

- 缺键回退内置 zh（语言包不必全量翻译）；
- 同键覆盖——也可对内置 `zh` / `en` 文案做品牌化改写；
- 与 `tpl_error_lang` / `ZPTE_ERROR_LANG` 配置联动，非法语言键回退 zh。


## getRegisteredDirectives() / getRegisteredFunctions() / getRegisteredValidators()

扩展协议内省 API（v1.11.0）：读取当前进程已注册的插件表——插件清单
展示、调试与宿主集成使用。

### 语法

```php
public static function getRegisteredDirectives(): array   // array('before'=>[名=>handler], 'after'=>[...])
public static function getRegisteredFunctions(): array    // 同上
public static function getRegisteredValidators(): array   // array(callable, ...)
```

### 返回值

- 指令/过滤器：`array('before' => array(名 => handler), 'after' => array(...))`
- 校验器：注册顺序的可调用列表

### 协议版本常量

```php
Zpte::ZPTE_EXTENSION_PROTOCOL_VERSION; // '1.0'（规范名，v1.18.0）
```

### 使用示例

```php
foreach (array_keys(Zpte::getRegisteredFunctions()['after']) as $name) {
    echo $name, "\n";   // upper / lower / escape / ...
}
```

## mapCompiledLine()

编译产物行号 → 模板行号（v1.14.0 运行时错误定位）

### 语法

```php
public static function mapCompiledLine(int $compiledLine, array|null $sourceMap = null): ?int
```

### 参数

- `$compiledLine` (int) - 产物行号（异常 stack trace 中的行号）
- `$sourceMap` (array|null) - 映射表（默认最近一次编译的 source map）

### 返回值

int|null - 模板行号；无映射返回 null（精确未命中时向前找最近映射行）

### 使用示例

```php
try {
    Zpte::outString('page.zpte.htm', $tplDir, $cacheDir);
} catch (Throwable $e) {
    $tplLine = Zpte::mapCompiledLine($e->getLine());
    echo "模板第 ", var_export($tplLine, true), " 行出错: ", $e->getMessage();
}
```

> **自动模式**：`siteConf['tpl_error_map'] = true` 时（PHP 7+），
> outString 自动完成上述映射并抛出 `ZpteRuntimeException`
> ——异常对象带 `templateFile` / `templateLine` 属性，消息前缀含
> "（模板第 N 行）"；原始异常保留在 `getPrevious()`。

## getTemplateVars()

安全地提取模板变量（用于 outCache + include 方式）

### 语法

```php
public static function getTemplateVars(array|null $explicitVars = null): array
```

### 参数

- `$explicitVars` (array|null) - 显式传递的变量数组（可选）

### 返回值

返回提取的变量数组。

### 使用示例

```php
// 方式1：显式传递变量（推荐）
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars(['user' => $user]));
include $cacheFile;

// 方式2：使用配置模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars());  // 使用配置的白名单
include $cacheFile;
```

## out()

通用输出方法，可指定输出模式

### 语法

```php
public static function out(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    int $cacheMod = ZANDY_TEMPLATE_CACHE_MOD_PHPC
): string|false
```

### 参数

- `$tplFileName` (string) - 模板文件名
- `$tplDir` (string) - 模板目录（可选）
- `$cacheDir` (string) - 缓存目录（可选）
- `$forceRefreshCache` (bool) - 是否强制刷新缓存（默认 false）
- `$cacheMod` (int) - 缓存模式（见下方常量说明）

### 返回值

根据缓存模式返回不同的值（见缓存模式常量说明）。

### 使用示例

```php
// 返回 HTML 内容
$html = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

// 返回缓存文件路径
$cacheFile = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);

// 返回可 eval 的字符串
$code = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
eval($code);
```

## outHTML()

返回 HTML 文件路径或内容

### 语法

```php
public static function outHTML(
    string $tplFileName, 
    string $tplDir = '', 
    string $cacheDir = '', 
    bool $forceRefreshCache = false, 
    int $outMod = ZANDY_TEMPLATE_CACHE_MOD_HTML, 
    array|null $vars = null
): string|false
```

### 参数

- `$tplFileName` (string) - 模板文件名
- `$tplDir` (string) - 模板目录（可选，缺省使用 `siteConf['tplDir']`；仅非空字符串视为有效值）
- `$cacheDir` (string) - 缓存目录（可选，仅非空字符串视为有效目录，带或不带尾斜杠均可；缺省时依次回退 `siteConf['cacheHTMLDir']` → `siteConf['tplCacheBaseDir']`）
- `$forceRefreshCache` (bool) - 是否强制刷新缓存（默认 false）
- `$outMod` (int) - 输出模式（见缓存模式常量）
- `$vars` (array|null) - 显式传递的变量数组（可选）

### 返回值

根据输出模式返回 HTML 文件路径或内容。

### 使用示例

```php
// 返回 HTML 文件路径
$htmlFile = Zpte::outHTML('template.zpte.htm', $tplDir, $cacheDir);

// 返回 HTML 内容
$htmlContent = Zpte::outHTML('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
```

## outEval()

返回可 eval 的字符串

### 语法

```php
public static function outEval(string $tplFileName, string $tplDir = ''): string|false
```

### 参数

- `$tplFileName` (string) - 模板文件名
- `$tplDir` (string) - 模板目录（可选）

### 返回值

返回可 eval 的字符串，失败返回 false。

### 使用示例

```php
$code = Zpte::outEval('template.zpte.htm', $tplDir);
if ($code !== false) {
    ob_start();
    eval($code);
    $result = ob_get_clean();
    echo $result;
}
```

## check_syntax()

检查编译产物（PHP 文件）的语法是否正确

### 语法

```php
public static function check_syntax(string $filename, string $tplName = '', bool $unlinkOnFailure = false): bool
```

### 参数

- `$filename` (string) - 要检查的 PHP 文件路径
- `$tplName` (string) - 模板名称（可选，用于错误信息显示）
- `$unlinkOnFailure` (bool) - 语法错误时在 halt 前删除被检文件（内部编译流程使用）

### 返回值与失败契约

- **语法正确**：返回 `true`
- **语法错误**：不返回错误字符串——按引擎统一失败契约 `halt()`（输出错误页并
  `exit(255)`）。调用方无法通过返回值拿到错误详情；完整诊断（路径、出错行
  上下文）写入 error_log

### 使用示例

```php
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
$result = Zpte::check_syntax($cacheFile, 'template.zpte.htm');
// 能执行到这里即语法正确（$result === true）；语法错误已在内部 halt
```

### getSiteConf()

读取站点配置数组（未设置返回空数组；插件生态复用）

#### 语法

```php
public static function getSiteConf(): array
```

#### 返回值

站点配置数组；未设置返回空数组。

### siteConfRaw()

读取站点配置原始形态（区分"未设置"与"空数组"；高级形态，生态侧通常无需使用）

#### 语法

```php
public static function siteConfRaw(): array|null
```

#### 返回值

未设置返回 `null`；设置返回配置数组（含空数组）。getSiteConf() 把未设置折叠为空数组，本方法保留区分。

### siteConfValue()

读取单个站点配置项（引擎内部读点统一入口；外部直写 $GLOBALS['siteConf'] 的兼容通道实时生效）

#### 语法

```php
public static function siteConfValue(string $key, mixed $default = null): mixed
```

#### 参数

- `$key` (string) - 配置键（tplDir / tplCacheBaseDir / tpl_sandbox / default_escape 等）
- `$default` (mixed) - 未设置时的默认值

#### 返回值

配置值；未设置返回 `$default`。

### setSiteConfValue()

写入单个站点配置项（键级写入，不整表覆盖）

#### 语法

```php
public static function setSiteConfValue(string $key, mixed $value): void
```

#### 参数

- `$key` (string) - 配置键
- `$value` (mixed) - 值

#### 返回值

无返回值。写入对引擎实时生效。

### clearCache()

清除编译产物缓存（cacheDir/zptec 子树——部署后/开发期全量重编译的运维入口；v1.20.2）

#### 语法

```php
public static function clearCache(string $cacheDir = '', string $tplFileName = ''): int
```

#### 参数

- `$cacheDir` (string) - 缓存目录（空 = 回退 siteConf.tplCacheBaseDir）
- `$tplFileName` (string) - 模板名（空 = 全部产物；非空 = 仅该模板产物）

#### 返回值

- `int` - 清除的产物文件数

#### 示例

```php
Zpte::clearCache();                  // 全清（回退 siteConf.tplCacheBaseDir）
Zpte::clearCache('/path/cache/');    // 全清指定目录
Zpte::clearCache('', 'index.zpte.htm');   // 只清 index.zpte.htm 的产物
```

> 只清编译产物（zptec 子树），不触碰片段缓存——片段缓存清理用
> `zpte_clear_cache_by_tag()` / `zpte_clear_all_fragment_cache()`。

### clearSiteConfValue()

清除单个站点配置项（恢复默认语义——键移除，比"写 null"清晰；v1.18.0）

#### 语法

```php
public static function clearSiteConfValue(string $key): void
```

#### 参数

- `$key` (string) - 配置键

#### 返回值

无返回值。键不存在时静默忽略；配置读取回到引擎默认值。

#### 使用示例

```php
Zpte::setSiteConfValue('tpl_error_lang', 'en');
Zpte::clearSiteConfValue('tpl_error_lang');   // 恢复默认（zh）
```

### setSiteConf()

批量写入站点配置（键级合并，不覆盖未列出的键）

#### 语法

```php
public static function setSiteConf(array $conf): void
```

#### 参数

- `$conf` (array) - 键值对数组

#### 返回值

无返回值。

#### 使用示例

```php
// 桥/宿主推荐入口（替代直接写 $GLOBALS['siteConf']）
Zpte::setSiteConf(array(
    'tplDir' => '/path/views/',
    'tplCacheBaseDir' => '/path/cache/',
    'tpl_sandbox' => true,
));
```

### onProduct()

是否生产环境（实时读取 `$GLOBALS['ON_PRODUCT']` 旗标）

#### 语法

```php
public static function onProduct(): bool
```

#### 返回值

- 未设置或假值：`false`
- 宿主设置真值后：`true`（引擎加载后写入仍实时感知）

### serverHost()

服务器主机名（实时读取 `$GLOBALS['server_host']`）

#### 语法

```php
public static function serverHost(): string
```

#### 返回值

主机名字符串；未设置返回空串 `''`。错误呈现场景用于诊断信息附注。

### globalValue()

动态全局变量读取（白名单模式等按名读取场景；与 siteConfValue 同构）

#### 语法

```php
public static function globalValue(string $key, mixed $default = null): mixed
```

#### 参数

- `$key` (string) - 全局变量名
- `$default` (mixed) - 未设置时的默认值

#### 返回值

全局变量值；未设置返回 `$default`。

### displayFenceLiteralize()

markdown 代码栅栏展示上下文 literal 化（生态公开形态；幂等）

#### 语法

```php
public static function displayFenceLiteralize(string $s): string
```

#### 参数

- `$s` (string) - 模板内容

#### 返回值

处理后的模板内容——行首 ``` / ~~~ 栅栏内指令标签被 literal 包裹（逐字
输出不执行）。已包裹栅栏幂等跳过；literal/模板注释/`<!--{php}-->` 内
的栅栏不参与识别。插件在自行读取模板文件（如继承链父模板）后调用，
使栅栏内示例在自身处理前即受展示上下文保护。

### setDefaultEscape()

设置默认输出转义上下文（安全默认值：全部输出形态垫底转义，`|raw` 逐输出豁免）

#### 语法

```php
public static function setDefaultEscape(string $ctx): void
```

#### 参数

- `$ctx` (string) - `'html'` / `'js'` / `'url'` / `'css'`；`''` 关闭（默认，向后兼容）

#### 返回值

无返回值。未知上下文 trigger_error 并忽略。

#### 使用示例

```php
// 生产环境强烈建议开启（XSS 兜底；详见 security.md）
Zpte::setDefaultEscape('html');
```

### getDefaultEscape()

读取默认输出转义上下文（v1.17.0）

#### 语法

```php
public static function getDefaultEscape(): string
```

#### 返回值

`''`（关闭）或 `html` / `js` / `url` / `css`。只反映 `setDefaultEscape()` 的设置值；
**生效上下文**的优先级：`setDefaultEscape()` 设置了非空上下文时以其为准，否则取
siteConf 键 `tpl_default_escape`，两者皆无即关闭（详见 security.md「默认转义开关」）。

#### 使用示例

```php
if (Zpte::getDefaultEscape() === '') {
    error_log('提示：生产环境建议 setDefaultEscape(\'html\')');
}
```

### setFragmentCacheStore()

注册片段缓存外部存储钩子（数据层委托；默认文件原子写语义不变）

#### 语法

```php
public static function setFragmentCacheStore(array|null $hooks): void
```

#### 参数

- `$hooks` (array|null) - `array{exists: callable, read: callable, write: callable}`（键 = 片段缓存文件路径；read 未命中返回 false）；null 撤销

#### 返回值

无返回值。缺钩子/不可调用时 trigger_error 并忽略。

#### 使用示例

```php
// PSR-16 适配器见 zpte-cache-psr16 桥
Zpte::setFragmentCacheStore($adapter->hooks());
```

### fragmentStoreHooks()

读取当前片段缓存存储钩子

#### 语法

```php
public static function fragmentStoreHooks(): array|null
```

#### 返回值

钩子数组或 null（默认文件存储）。

### transPluralCategory()

CLDR 基数类别判定（trans 指令 ICU 复数选形）

#### 语法

```php
public static function transPluralCategory(string $locale, mixed $number): string
```

#### 参数

- `$locale` (string) - 语言码（大小写/下划线不敏感）
- `$number` (mixed) - count 求值结果（整数或小数）

#### 返回值

`'zero'|'one'|'two'|'few'|'many'|'other'`。规则覆盖常用语系；未知 locale 回落英文式（n=1 → one）。

### transPickVariant()

按类别挑选变体（类别缺失回退 other，other 缺失返回空串）

#### 语法

```php
public static function transPickVariant(array $variants, string $category): string
```

#### 参数

- `$variants` (array) - `array('zero'=>…,'one'=>…,'two'=>…,'few'=>…,'many'=>…,'other'=>…)`
- `$category` (string) - transPluralCategory 的类别名

#### 返回值

选中的变体文本。

### fragmentRuntimeGet() / fragmentRuntimeSet() / fragmentRuntimeUnset()

片段缓存运行时状态访问器（fragment-cache 插件内部消费——勿外部依赖）

#### 语法

```php
public static function fragmentRuntimeGet(string $key, mixed $default = null): mixed
public static function fragmentRuntimeSet(string $key, mixed $value): void
public static function fragmentRuntimeUnset(string $key): void
```

#### 缓存模式常量

### ZANDY_TEMPLATE_CACHE_MOD_PHPC (1)

返回编译后的 PHP 文件路径

```php
$cacheFile = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);
include $cacheFile;
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML (2)

返回 HTML 文件路径

```php
$htmlFile = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
```

### ZANDY_TEMPLATE_CACHE_MOD_EVAL (4)

返回可 eval 的字符串

```php
$code = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
eval($code);
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS (8)

返回 HTML 内容

```php
$html = Zpte::out('template.zpte.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
echo $html;
```

## 插件系统

### registerDirective()

注册自定义指令插件

#### 语法

```php
public static function registerDirective(
    string $name,
    callable $handler,
    string $position = 'after',
    array $options = array()
): void
```

#### 参数

- `$name` (string) - 指令名称（如 `when`, `custom-loop`），不能与内置指令同名（同名注册会被拒绝并触发告警）
- `$handler` (callable) - 处理函数，接收参数：`($content, $params, $context)`——块级语法时 `$content` 为块内容，单行语法时为空字符串；`$context` 为上下文数组，包含 `tplDir`（模板目录）、`cacheDir`（缓存目录）、`EOB`（本次编译的 heredoc 标识符）、`tplFileName`（模板文件名）
- `$position` (string) - 执行位置：`'before'`（核心功能之前，作用于模板源）或 `'after'`（核心功能之后，作用于编译产物，默认）
- `$options` (array) - 可选（弃用标记 v1.19.0）：`array('deprecated' => array('since' => '1.9.0',
  'use' => '替代写法', 'message' => '补充说明'))`——模板用到该指令时编译期触发
  `E_USER_DEPRECATED` 并计入 `getDeprecations()`（键 `directive:<名>`）。
  `contract` 选项已于 v1.16.0 移除，传入触发告警。
  实例 API（`$engine->registerDirective()`）与 `Zpte` 门面同名方法同样接收 `$options`

#### 返回值

无返回值。名称非法 / 与内置指令同名 / 重复注册时触发 `E_USER_WARNING`
并忽略本次注册（同名先到先得）。

#### 使用示例

```php
// 单行形态（when 指令的参考实现）：关闭当前静态上下文 → PHP 代码 → 重开静态上下文
// 标记经 staticIslandClose/Open 取得（四产物形态自适应），不要硬编码 echo <<<EOB
Zpte::registerDirective('when', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    // $params 是开始标签中的参数部分（如 "$user->isAdmin()"）
    return Zpte::staticIslandClose($EOB) . "\r\nif ($params) { " . Zpte::staticIslandOpen($EOB);
}, 'after');

// 块级形态（custom-loop 同构）：$content 是配对好的整个块体，由本 handler 一次包裹
Zpte::registerDirective('my-list', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    if ($content === '') {
        return '<!-- my-list: 需要块级写法 -->';   // 单行形态没有块体
    }
    return Zpte::staticIslandClose($EOB) . "\r\nforeach ((array)(" . $params . ") as \$item) { "
         . Zpte::staticIslandOpen($EOB) . $content . Zpte::staticIslandClose($EOB)
         . "\r\n} " . Zpte::staticIslandOpen($EOB);
});
// 模板：<!--{my-list $items}--><li>{$item}</li><!--{/my-list}-->

// 弃用标记（v1.19.0）：模板用到 my-old-tag 时编译期通知，功能保留
Zpte::registerDirective('my-old-tag', $handler, 'after', array(
    'deprecated' => array('since' => '1.9.0', 'use' => 'my-tag', 'message' => '将在下个 MINOR 移除'),
));
```

### registerFunction()

注册自定义函数插件（过滤器）

#### 语法

```php
public static function registerFunction(
    string $name,
    callable $handler,
    string $position = 'after',
    array $options = array()
): void
```

#### 参数

- `$name` (string) - 函数名称（如 `upper`, `escape`, `truncate`）
- `$handler` (callable) - 处理函数，接收参数：`($value, $params = '')`，返回 PHP 代码字符串
- `$position` (string) - 执行位置：`'before'`（核心功能之前）或 `'after'`（核心功能之后，默认）
- `$options` (array) - 可选（弃用标记 v1.19.0）：`array('deprecated' => array('since' => …,
  'use' => …, 'message' => …))`——模板用到该过滤器时编译期触发 `E_USER_DEPRECATED`
  并计入 `getDeprecations()`（键 `function:<名>`）

#### 返回值

无返回值。名称非法 / 重复注册时触发 `E_USER_WARNING` 并忽略本次注册（同名先到先得）。

#### 说明

- 过滤器 handler 是**编译期 codegen**：返回的是 PHP 表达式串（引擎包成 `echo <返回值>;`），
  不是运行时取值回调；完整契约见 [扩展协议](extensions.md)
- 过滤器参数（`$params`）在编译期经沙箱 / 策略复检后直嵌产物——参数当表达式
  使用的插件须遵守 extensions.md「沙箱与插件边界」
- `{|函数|过滤器}` 函数输出语法可接任何已注册过滤器（v1.19.0）

#### 使用示例

```php
// 注册自定义过滤器
Zpte::registerFunction('upper', function ($value, $params = '') {
    return "strtoupper($value)";
}, 'after');

// 弃用标记（v1.19.0）
Zpte::registerFunction('shout', $handler, 'after', array(
    'deprecated' => array('since' => '1.9.0', 'use' => 'upper', 'message' => '将在下个 MINOR 移除'),
));

// 使用自定义过滤器
// 模板：{$var|upper}    函数输出链接：{|getcwd|upper}
```

### registerValidator()

注册插件验证回调（用于验证指令结构完整性）

#### 语法

```php
public static function registerValidator(callable $validator): void
```

#### 参数

- `$validator` (callable) - 验证函数，接收参数：`($template, $protectedRanges = null)`，如果验证失败应调用 `Zpte::halt()`
  - `$template` (string) - 源模板全文（文本长度与原模板一致）
  - `$protectedRanges` (array|null) - 受保护区间表（每项 `[起始字节偏移, 结束字节偏移)`：literal 块 + 栅栏展示上下文）——区间内的指令标签是展示文本（文档示例），扫描时应跳过（内置插件 when/custom-loop 已按此实现）

#### 返回值

无返回值。

#### 使用示例

```php
// 注册验证回调
Zpte::registerValidator(function($template) {
    // 检查 when/else-when/end-when 结构
    $whenCount = preg_match_all('/<!--\{when\s+/i', $template);
    $endWhenCount = preg_match_all('/<!--\{end-when\}/i', $template);
    if ($whenCount !== $endWhenCount) {
        Zpte::halt('when 指令结构不完整：when 和 end-when 数量不匹配', true);
    }
});
```

### setValidationEnabled()

设置是否启用指令结构验证

#### 语法

```php
public static function setValidationEnabled(bool $enable): void
```

#### 参数

- `$enable` (bool) - 是否启用验证（true 启用，false 禁用）

#### 返回值

无返回值。

#### 使用示例

```php
// 启用验证（默认）
Zpte::setValidationEnabled(true);

// 禁用验证（生产环境可关闭以提高性能）
Zpte::setValidationEnabled(false);
```

### isValidationEnabled()

获取当前验证状态

#### 语法

```php
public static function isValidationEnabled(): bool
```

#### 返回值

返回当前验证是否启用（true 启用，false 禁用）。

#### 使用示例

```php
$isEnabled = Zpte::isValidationEnabled();
if ($isEnabled) {
    echo "验证已启用";
}
```

### loadBuiltinPlugins()

加载内置插件

#### 语法

```php
public static function loadBuiltinPlugins(): bool
```

#### 参数

无参数。

#### 返回值

bool——插件文件存在并加载成功返回 true，否则返回 false。

#### 使用示例

```php
// 加载所有内置插件
require_once 'plugins/builtin.php';
// 或
Zpte::loadBuiltinPlugins();
```

**内置插件包括**（`plugins/builtin.php` 加载链；Composer 安装经 `autoload.files` 自动加载）：
- `custom-loop` - 自定义循环指令
- `when/else-when/end-when` - 条件指令
- `date-format` - 日期格式化过滤器
- `debug-info` - 调试信息过滤器
- `filters` - 内置过滤器集合（29 个，清单见 syntax.md「插件系统」）
- `template-inheritance`（extends/block/parent）/ `macros`（macro/call）/ `fragment-cache`（cache）/
  `component`（component/slot/embed，v1.19.0；v1.21.1 起支持 `with=[...]` 表达式传参，且 `embed`/`component` 可直接覆盖无 `extends` 骨架中的 `block` 标记——非组件直渲时 `block` 仍不输出内容，行为不变；消费方体内直写 `block` 与 `slot` 同权注入，注入内容中的 `<!--{parent}-->` 替换为骨架同名默认内容，未调用时默认内容惰性跳过；v1.22.0 起支持 `cache`/`cache-key`/`cache-tags` 组件级输出缓存与 `defer` 流式延迟交付）
- **流式渲染入口（v1.22.0）**：`Zpte::stream($tplFileName, $tplDir = '', $cacheDir = '', $vars = null, array $options = array())` 返回 `\Generator`（首屏骨架先产出，`defer` 慢组件随后分块产出）；`Zpte::outStream($tplFileName, $tplDir = '', $cacheDir = '', $vars = null, $onChunk = null, array $options = array())` 回调式流式直出

按需引入（不在 builtin 链）：`debug-bar`（`require_once 'plugins/debug-bar.php'`）与
pagination / asset / text / number / nav / seo。

## stream()

返回惰性 `\Generator`，先产出首屏骨架，再按入队顺序产出 `defer` 组件分块（v1.22.0）。

### 语法

```php
public static function stream(
    string $tplFileName,
    string $tplDir = '',
    string $cacheDir = '',
    array|null $vars = null,
    array $options = []
): \Generator
```

### 参数与帧协议

- 前三个参数与 `outString()` 一致；`$vars` 对应 `outString()` 的第 5 个参数（第 4 参 `$forceRefreshCache` 在流式入口不暴露）；生成器未迭代时不渲染。
- 默认 `emitHead => true`：首块为完整首屏 HTML（`append` 子组件保留注释占位，随后逐块输出原始 HTML；`script` 子组件输出回填脚本）。
- `options['emitHead'] => false`：仅限**纯 `defer="event"` 组件模板**，首屏必须为空且至少存在一个 event 组件；否则明确 halt。未加载 `component-defer.php` 时也明确 halt，不静默丢弃首屏。
- 纯 event 流默认输出 SSE `id`/`data` 数据帧，最后输出 `event: zpte-done`；配置 `tpl_defer_event_format='jsonl'` 时输出逐行 JSON 与 `{"done":true}` 结束行。event 不得混入普通 HTML 流，包括阶段 2 才渲染出的嵌套 event。
- 每次 `yield` 前挂起本流上下文；迭代之间或 `outStream` 回调内渲染其他模板不会串入当前队列。提前 `break` 或异常只丢弃本流未消费项，不在 shutdown 倾倒尾部。
- `outString()` 仍返回完整 HTML 字符串，不提供网络流式；流式建议 `tpl_error_mode='exception'`。FPM 部署还需避免框架全量捕获缓冲、`zlib.output_compression` 与 Nginx `fastcgi_buffering`（可发送 `X-Accel-Buffering: no`）。

## outStream()

回调式消费 `stream()`；`$onChunk` 为 `function (string $chunk)`，为 `null` 时逐块 `echo` 并刷新当前顶层 OB 后 `flush()`。

```php
public static function outStream(
    string $tplFileName,
    string $tplDir = '',
    string $cacheDir = '',
    array|null $vars = null,
    callable|null $onChunk = null,
    array $options = []
): void
```

`$onChunk` 非 null 且不可调用时明确 halt；`$options` 与 `stream()` 相同。

## getCompileConfigSignature() / getTemplateDepsSignature()

供缓存/插件构造失效键的只读签名（v1.22.0）。

```php
public static function getCompileConfigSignature(): string
public static function getTemplateDepsSignature(string $f, string $tplDir = ''): string
```

- 前者返回当前引擎编译配置签名（含转义/沙箱等影响产物的配置）。
- 后者返回指定模板静态依赖链的统计签名；`$tplDir` 为模板根目录。
- 返回值均为**不透明字符串**：调用方只应比较相等/不等或纳入哈希，不应解析格式；不修改渲染状态。

## 静态 API 退役时间线（v1.9 起）

| 阶段 | 版本 | 状态 |
|---|---|---|
| 共存期开始 | v1.9.0 | 实例化 API 上线（`ZpteEngine`），静态 API 全保留 |
| 退役标记 | v1.9.0 提前入库，v1.10 起生效 | 静态编译/渲染入口 docblock 标记 `@deprecated`（IDE/静态分析可见，不删除、无运行时变化） |
| 移除 | 未排期 | 静态入口退役时机另行公告（双轨保留中，迁移期写法见 usage.md） |
| 生态迁移批 | v1.20.5 | 框架桥 / 缓存适配已迁移至 `Zpte` 门面（composer 约束 `^1.20.5`）；LSP/CLI 因需兼容任意版本引擎（enginePath/自包含 phar），保留 `Zandy_Template` 真实类名 |

### Engine 委托方法清单

> 命名与兼容（v1.21.0 反转批）：真身类为 `Zpte`（静态入口）、`ZpteEngine`（实例）、
> `ZpteError` / `ZpteRuntimeException` / `ZpteSandboxPolicy`（辅助）；旧名
> `Zandy_Template` / `Zandy_Template_Engine` / `Zandy_Template_Error` /
> `Zandy_Template_RuntimeException` / `Zandy_Template_SandboxPolicy` 经
> class_alias 与新名**等同可用**（一等公民，无弃用通知；移除时机另行公告）。
> 引擎加载自守卫：整个文件体收进条件壳（双重 include 整块跳过）；宿主撞
> 真身名为宿主侧问题（受控报错，不让位、不静默）。

实例 API 与静态 API 方法对齐（v1.14.0 补齐）：渲染 `out/outString/outHTML/outCache/
outEval/includeTemplate/includeCompiledWithVars`；编译 `parse/validate/validateDetailed/
check_syntax`；诊断 `audit/mapCompiledLine/getLastSourceMap`；插件 `registerDirective/
registerFunction/registerValidator/loadBuiltinPlugins/getRegistered*`；策略
`checkExpressionAllowed`；变量 `getTemplateVars/set`。全部按 `withSiteConf` 模式委托。

被标记入口：parse / out / outCache / outString / outHTML / outEval / includeTemplate / getTemplateVars / loadBuiltinPlugins / check_syntax。
迁移方式见 [syntax.md 实例化 API 章节](syntax.md)。

## 更多信息

- [使用指南](usage.md) - 详细的使用说明和最佳实践
- [语法参考](syntax.md) - 完整的模板语法
- [安全指南](security.md) - 安全使用指南
- [插件开发指南](../plugins/README.md) - 插件开发详细说明
