# API 参考

> [English](api.en.md) | 中文

本文档提供 Zandy_Template 模板引擎的完整 API 参考。

> **API 形态**：三条等价入口——① 实例 API `Zpte::engine(array('tplDir' => ...))`
> （返回 `Zandy_Template_Engine`，状态隔离，新代码首选）；② 静态门面
> `Zpte::validate(...)` / `Zpte::registerErrorMessages(...)` 等（转发引擎静态层）；
> ③ `Zandy_Template::` 历史静态调用（@deprecated 至 v2.0 移除）。实例短别名
> `ZpteEngine` / `Engine`（class_alias）。

> **签名约定**：文中 PHP 签名为**类型化示意形态**（标注参数/返回契约）——
> 引擎实际代码为无类型签名（PHP 5.6 兼容约束），调用方无需 PHP 7+。
> 类型以各方法的参数/返回值说明为准。

## 目录

- [outString()](#outstring)
- [outCache()](#outcache)
- [includeTemplate()](#includetemplate)
- [includeCompiledWithVars()](#includecompiledwithvars)
- [validate()](#validate)
- [validateDetailed()](#validatedetailed)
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
  - [setSiteConf()](#setsiteconf)
  - [onProduct()](#onproduct)
  - [serverHost()](#serverhost)
  - [globalValue()](#globalvalue)
  - [displayFenceLiteralize()](#displayfenceliteralize)
- [输出转义](#setdefaultescape)
  - [setDefaultEscape()](#setdefaultescape)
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
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
echo $html;

// 方式2：显式传递变量（推荐，更安全）
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
echo $html;

// 方式3：配置白名单模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$html = Zandy_Template::outString('template.htm', $tplDir, $cacheDir);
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
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// 方式2：手动 include（需要手动处理变量）
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
extract(Zandy_Template::getTemplateVars(['user' => $user]));
include $cacheFile;

// 方式3：使用全局变量（向后兼容，但不推荐）
$GLOBALS['user'] = $user;
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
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
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir);

// 方式2：显式传递变量（推荐，更安全）
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);

// 方式3：配置白名单模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
Zandy_Template::includeTemplate('template.htm', $tplDir, $cacheDir);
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
$diags = Zandy_Template::validate($tpl);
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
| `code` | string | 错误码（见下表） |
| `level` | string | `error` |
| `line` | int | 模板行号（无法提取时为 0） |
| `message` | string | 原始诊断消息（与 validate() 一致） |
| `suggestion` | string | 修复建议 |
| `snippet` | string | 出错行源码片段（超 160 字符截断加 …） |

错误码表：

| 错误码 | 含义 |
|---|---|
| ZPTE101 | 未闭合块（历史码 ZTE101，`legacy_code` 字段过渡保留） |
| ZPTE102 | 多余闭合 |
| ZPTE103 | 交错嵌套 |
| ZPTE104 | 分支位置（elseif/else/重复 else） |
| ZPTE105 | 循环空态挂靠 |
| ZPTE106 | switch 子块位置 |
| ZPTE107 | 重复 default |
| ZPTE100 | 其他结构错误（历史码 ZTE100，`legacy_code` 过渡保留） |

### 使用示例

```php
foreach (Zandy_Template::validateDetailed($tpl) as $d) {
    printf("[%s] 第 %d 行：%s\n  建议：%s\n", $d['code'], $d['line'], $d['message'], $d['suggestion']);
}
```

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
Zandy_Template::registerErrorMessages('ja', array(
    // 键 = 诊断目录码（含变体后缀），占位符与内置目录一致
    'ZTE101' => 'テンプレート構文エラー：閉じられていないブロック指令があります：{parts}',
), array(
    // 键 = 规范族码（ZPTE1xx）
    'ZPTE101' => '対応する閉じタグを追加してください（例：<!--{/if}-->）',
));

Zandy_Template::setSiteConfValue('tpl_error_lang', 'ja'); // 激活（收敛写入口）
// 实例 API 用户：Zpte::engine(array('tpl_error_lang' => 'ja', ...)) 构造参数等价（Zpte = Zandy_Template_Engine 短别名）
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
Zandy_Template::ZTE_EXTENSION_PROTOCOL_VERSION; // '1.0'
```

### 使用示例

```php
foreach (array_keys(Zandy_Template::getRegisteredFunctions()['after']) as $name) {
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
    Zandy_Template::outString('page.htm', $tplDir, $cacheDir);
} catch (Throwable $e) {
    $tplLine = Zandy_Template::mapCompiledLine($e->getLine());
    echo "模板第 ", var_export($tplLine, true), " 行出错: ", $e->getMessage();
}
```

> **自动模式**：`siteConf['tpl_error_map'] = true` 时（PHP 7+），
> outString 自动完成上述映射并抛出 `Zandy_Template_RuntimeException`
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
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
extract(Zandy_Template::getTemplateVars(['user' => $user]));
include $cacheFile;

// 方式2：使用配置模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data'];
$GLOBALS['user'] = $user;
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
extract(Zandy_Template::getTemplateVars());  // 使用配置的白名单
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
$html = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

// 返回缓存文件路径
$cacheFile = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);

// 返回可 eval 的字符串
$code = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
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
$htmlFile = Zandy_Template::outHTML('template.htm', $tplDir, $cacheDir);

// 返回 HTML 内容
$htmlContent = Zandy_Template::outHTML('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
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
$code = Zandy_Template::outEval('template.htm', $tplDir);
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
$cacheFile = Zandy_Template::outCache('template.htm', $tplDir, $cacheDir);
$result = Zandy_Template::check_syntax($cacheFile, 'template.htm');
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
Zandy_Template::setSiteConf(array(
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
Zandy_Template::setDefaultEscape('html');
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
Zandy_Template::setFragmentCacheStore($adapter->hooks());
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
$cacheFile = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);
include $cacheFile;
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML (2)

返回 HTML 文件路径

```php
$htmlFile = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
```

### ZANDY_TEMPLATE_CACHE_MOD_EVAL (4)

返回可 eval 的字符串

```php
$code = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);
eval($code);
```

### ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS (8)

返回 HTML 内容

```php
$html = Zandy_Template::out('template.htm', $tplDir, $cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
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
    string $position = 'after'
): void
```

#### 参数

- `$name` (string) - 指令名称（如 `when`, `custom-loop`），不能与内置指令同名（同名注册会被拒绝并触发告警）
- `$handler` (callable) - 处理函数，接收参数：`($content, $params, $context)`——块级语法时 `$content` 为块内容，单行语法时为空字符串；`$context` 为上下文数组，包含 `tplDir`（模板目录）、`cacheDir`（缓存目录）、`EOB`（heredoc 结束标识符）、`tplFileName`（模板文件名）
- `$position` (string) - 执行位置：`'before'`（核心功能之前，作用于模板源）或 `'after'`（核心功能之后，作用于编译产物，默认）

#### 返回值

无返回值。

#### 使用示例

```php
// 注册自定义指令（单行语法，参考 examples/plugin_demo.php 的 when 实现）
Zandy_Template::registerDirective('when', function($content, $params, $context) {
    $EOB = $context['EOB'];
    // $params 是开始标签中的参数部分（如 "$user->isAdmin()"）
    // 参考内置 if：先关闭当前 heredoc，再开始 if 块
    return "\r\n$EOB;\r\nif ($params) {echo <<<$EOB\r\n";
}, 'after');

// 使用自定义指令
// 模板：<!--{when $user->isAdmin()}-->
```

### registerFunction()

注册自定义函数插件（过滤器）

#### 语法

```php
public static function registerFunction(
    string $name, 
    callable $handler, 
    string $position = 'after'
): void
```

#### 参数

- `$name` (string) - 函数名称（如 `upper`, `escape`, `truncate`）
- `$handler` (callable) - 处理函数，接收参数：`($value, $params = '')`，返回 PHP 代码字符串
- `$position` (string) - 执行位置：`'before'`（核心功能之前）或 `'after'`（核心功能之后，默认）

#### 返回值

无返回值。

#### 使用示例

```php
// 注册自定义过滤器
Zandy_Template::registerFunction('upper', function($value, $params = '') {
    return "strtoupper($value)";
}, 'after');

// 使用自定义过滤器
// 模板：{$var|upper}
```

### registerValidator()

注册插件验证回调（用于验证指令结构完整性）

#### 语法

```php
public static function registerValidator(callable $validator): void
```

#### 参数

- `$validator` (callable) - 验证函数，接收参数：`($template, $protectedRanges = null)`，如果验证失败应调用 `Zandy_Template::halt()`
  - `$template` (string) - 源模板全文（文本长度与原模板一致）
  - `$protectedRanges` (array|null) - 受保护区间表（每项 `[起始字节偏移, 结束字节偏移)`：literal 块 + 栅栏展示上下文）——区间内的指令标签是展示文本（文档示例），扫描时应跳过（内置插件 when/custom-loop 已按此实现）

#### 返回值

无返回值。

#### 使用示例

```php
// 注册验证回调
Zandy_Template::registerValidator(function($template) {
    // 检查 when/else-when/end-when 结构
    $whenCount = preg_match_all('/<!--\{when\s+/i', $template);
    $endWhenCount = preg_match_all('/<!--\{end-when\}/i', $template);
    if ($whenCount !== $endWhenCount) {
        Zandy_Template::halt('when 指令结构不完整：when 和 end-when 数量不匹配', true);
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
Zandy_Template::setValidationEnabled(true);

// 禁用验证（生产环境可关闭以提高性能）
Zandy_Template::setValidationEnabled(false);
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
$isEnabled = Zandy_Template::isValidationEnabled();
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
Zandy_Template::loadBuiltinPlugins();
```

**内置插件包括**：
- `custom-loop` - 自定义循环指令
- `when/else-when/end-when` - 条件指令
- `date-format` - 日期格式化过滤器
- `debug-info` - 调试信息过滤器
- `filters` - 常用过滤器（upper, lower, escape, truncate, default, nl2br, date）

## 静态 API 退役时间线（v1.9 起）

| 阶段 | 版本 | 状态 |
|---|---|---|
| 共存期开始 | v1.9.0 | 实例化 API 上线（`Zandy_Template_Engine`），静态 API 全保留 |
| 退役标记 | v1.9.0 提前入库，v1.10 起生效 | 静态编译/渲染入口 docblock 标记 `@deprecated`（IDE/静态分析可见，不删除、无运行时变化） |
| 移除 | v2.0.0 | 删除静态入口（触发判据制：实例化 API 稳定运行足够久 + 移除必要性成立） |

### Engine 委托方法清单

> 短别名：`Zpte`（= `Zandy_Template_Engine`）与 `ZpteError`（= `Zandy_Template_Error`），
> `class_alias` 实现——instanceof/类型标注双向成立；用户项目自定义同名类时引擎让位。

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
