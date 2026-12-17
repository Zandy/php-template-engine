# 使用指南

> [English](usage.en.md) | 中文

本文档提供 Zpte 模板引擎的详细使用指南。

## 目录

- [安装和配置](#安装和配置)
- [快速开始](#快速开始)
- [变量传递方式](#变量传递方式)
- [使用场景](#使用场景)
- [最佳实践](#最佳实践)

## 安装和配置

### 安装

#### 方式1：使用 Composer（推荐）

```bash
composer require zandy/php-template-engine
```

**注意**：
- Composer 2.x 本身要求 PHP 7.2.5+，如果您的项目使用 PHP 5.6 - 7.2.4，请使用 Composer 1.x 或手动安装方式
- 模板引擎本身支持 PHP 5.6 - 8.6

#### 方式2：手动安装

1. 下载 `Template.php` 文件
2. 在代码中 `require_once 'Template.php'`
3. 如需使用插件，手动 `require_once` 相应的插件文件

### 基本配置

> **定界符可配置**：4 个定界符常量支持在 require 引擎之前预定义覆盖
> （`ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT/RIGHT`、`VAR_LEFT/RIGHT`）——
> 方括号、花括号、`[% %]` 等任意合理组合，词法层自动消歧。
> 详见 syntax.md「定界符配置」。默认值无需任何设置。


需要设置 `$GLOBALS['siteConf']` 配置：

```php
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => '/path/to/templates/base',      // 模板基础目录
    'tplCacheBaseDir' => '/path/to/cache',          // 缓存基础目录（HTML 缓存缺省也写入此目录；带不带尾斜杠均可）
    'cacheHTMLDir' => '/path/to/cache/html',        // 可选：HTML 缓存专用目录，未配置时回退到 tplCacheBaseDir
    'tplDir' => '/path/to/templates',               // 当前模板目录
);
```

### 配置说明

- `tplBaseDir` - 模板基础目录，用于路径验证
- `tplCacheBaseDir` - 缓存基础目录，用于路径验证（HTML 缓存缺省也写入此目录；带不带尾斜杠均可）
- `cacheHTMLDir` - 可选，HTML 缓存专用目录（仅非空字符串视为有效配置；未配置时回退到 `tplCacheBaseDir`）
- `tplDir` - 当前模板目录，模板文件的查找路径
- `tplCacheMaxTime` - 缓存过期时间（秒），默认 3 小时
- `tpl_lock_timeout` - 可选，编译锁等待总超时（秒），默认 30。持有者卡死
  （调试器冻结、`php -l`  hang、NFS 卡顿）时，等待方超时后降级为无锁编译并
  `error_log` 告警，不再无限期排队
- `tpl_product_syntax` - 可选，产物静态块语法四形态：`'quote'`（默认，v1.20.0 起；产物体积 -32%、编译 2.1×；纯 PHP 产物零模式切换）、`'heredoc'`
  （产物 `echo <<<EOB` 形态，与历史版本逐字节一致）、`'nowdoc'`
  （产物 `echo <<<'EOB'` 字面形态，静态文本零转义）与 `'native'`（PHP 原生内联 HTML +
  `<?php ?>` 岛形态）。四形态渲染输出**逐字节一致**，差异在产物形态与
  编译体积/编译速度——渲染性能：**稳态（opcache 开启）四形态持平**（100KB
  单 worker 24.7-26.7K 渲染/s，±6%；200KB text-page 0.06–0.08ms）；
  **opcache 关闭或部署后 2s 保护窗仍有形态差异**（CLI 200KB text-page：
  opcache-off quote 0.46 / heredoc 0.84 / nowdoc 0.67 / native 0.39ms，
  native 较 heredoc -54%；prot2 0.46 / 0.92 / 0.65 / 0.35，-62%；FPM
  同向，prot2 的 native 0.72 为离群值）——属部署窗内重编译的真实成本，
  非探针假象。静态文本含 `$`
  时 nowdoc/quote/native 均零转义可读；含 `<?` 时 native 自动切出回退
  echo 岛。切换开关经编译配置摘要隔离缓存键——不会命中旧形态产物。
- 组件缓存与流式延迟配置（v1.22.0）：
  - `cache="秒数"` / `cache-key` / `cache-tags` 写在 `component`/`embed` 标签上即启用组件级输出缓存（纯静态组件体；自动纳入骨架/依赖链/引擎配置/attrs 安全摘要、TTL 与规范化标签；平铺存 `cache/fragments/*.cache`，支持 `zpte_clear_cache_by_tag` 与 `setFragmentCacheStore` PSR-16 钩子）。非正数值/非表达式 `cache` 与不在 `append/script/event/esi` 白名单内的 `defer` 值保留为旧组件自定义属性，不抢占；attrs 含对象（含 Closure）、资源或超深数组时禁用该组件缓存，防进程内对象 ID 碰撞跨用户串数据
  - 组件缓存与 `<!--{cache}-->` 片段内的 `append` 子 defer 会先内联再写缓存；`script`/`event` 等非 append 子 defer 无法形成请求无关缓存，会明确 halt，禁止写入请求级占位或残缺 HTML；含 `defer="esi"` 的签名 include 同样拒绝固化（防 `exp` 过期），且 `defer="esi"` 不支持与 `cache` 同写；长驻进程（Swoole/RoadRunner 等）在请求边界调用 `zpte_defer_reset()` 清空手动队列与渲染状态
  - `tpl_defer_allow_script` - 是否允许 `defer="script"` 输出回填脚本（**严格 `true`** 才开启，默认 false；未开启时未命中与缓存命中均抑制脚本内容，旧产物同样在运行时拒绝）
  - `tpl_defer_csp_nonce` - `defer="script"` 的 CSP nonce（严格 CSP 必配，经 `ENT_QUOTES` 转义；CSP 头需带同一 nonce）
  - `tpl_defer_secret` - `defer="esi"` 的 HMAC-SHA256 签名密钥（未配置时 `defer="esi"` 明确 halt）
  - `tpl_defer_esi_base` / `tpl_defer_esi_ttl` - ESI 回源路径前缀（默认 `/_zpte/esi`）与签名有效期秒数（默认 60）；输出签名 include 注释，签名/验签用 `zpte_defer_sign_esi_params` / `zpte_defer_verify_esi_params`（边缘侧自行解析路由，不内置 Web 路由）
  - `tpl_defer_event_format` - `defer="event"` 帧格式（默认 SSE；`'jsonl'` 输出 JSONL 供 fetch 流消费，禁 EventSource）
  - 流式入口 `Zpte::stream()` / `Zpte::outStream()`：FPM 真流式需在任何输出前设好响应头，并避免框架全量捕获缓冲、`zlib.output_compression` 与 Nginx `fastcgi_buffering`（可在响应头加 `X-Accel-Buffering: no`）；流式期间建议 `tpl_error_mode='exception'`，慢组件异常不会混排错误页
- `tpl_freshness_mode` - 新鲜度口径（v1.20.0）：`'strict'`（默认，指纹 TTL 1s 窗 + 元数据快路径——同 ctime 秒同 size 的 mtime 保持改写检出延迟 ≤1s，有界）/ `'fast'`（跳过非 tie 指纹，aged 部署形态单 worker −27%）——两档均不重开 CI 2317 类串扰窗口；
- `tpl_include_max_depth` - 可选，`template` 指令嵌套包含深度上限，默认 32。
  超过上限或检测到包含环（同一模板在包含栈中重复出现）即 halt 明确诊断，
  不再无界递归耗尽内存
- `contentIntegrityCheck` - 可选，编译缓存内容完整性校验（默认关闭）。
  开启后编译产物头部嵌入模板内容 md5（ZPTE-TPL-MD5）与静态依赖链联合指纹（ZPTE-DEPS-MD5，v1.21.2 起默认写入，覆盖 extends/embed/component/template 字面量目标），命中时以内容比对取代
  mtime 比较：模板 mtime 被回拨/丢失/同秒精度边界等场景全部免疫，
  任何内容变化必定失效重编译、内容未变绝不误伤。
  开销约 34µs/请求（15KB 模板实测）；开启后旧格式缓存（无校验头）自动
  失效重编译补齐。也可用常量 `define('TPL_CONTENT_INTEGRITY_CHECK', true)`
- `alarmEmailThrottle` - 可选，告警邮件频控窗口（秒），默认 300，设为 0 关闭
  频控（v1.10.0 引入）。严重错误触发告警邮件时，同一错误签名（消息正文 md5）
  在窗口期内只发一封，批量升级/坏模板场景防止告警通道被轰炸；
  分级门控（仅严重错误发信）不受本键影响
- `tpl_debug_full` - 可选，`<!--{debug-info}-->` 指令 `full`/`all` 参数的
  能力门控（布尔，默认关闭，v1.7.1 引入）。需同时开启 `tpl_debug` 才有
  任何输出；本键未开启时 full/all 降级为基础信息（变量转储与调用堆栈
  不输出）
- `tpl_cache_host_whitelist` - 可选，编译缓存目录 host 分段白名单（字符串
  数组，v1.14.0 引入）。配置后名单内 host（大小写不敏感）的编译产物独立
  存放于 `<tplCacheBaseDir>/zptec/<host>/` 分段，名单外统一归入
  `zptec/default/`；未配置时同样统一 `zptec/default/`。**v1.19.0 起缓存
  目录前缀为 `zptec/`（原 `ztec/`）**——升级后旧产物不会被读取，首次渲染
  全量重编译；旧 `ztec/` 目录确认不再回退使用后可删除。（host 隔离由缓存键的
  md5 盐承担，随机 Host 头不再创建新目录）。定义 `PROJECT_NAME` 常量时
  按项目名分段且优先于本键
- `tplRequireBaseDir` - 可选，路径边界校验收紧开关（布尔，默认关闭，
  v1.15.0 引入）。设为 true 后，`tplBaseDir` 未配置时 outHTML/outEval
  直接拒绝渲染（fail-closed，与 outCache 契约对齐）；默认关闭时保持
  历史放行行为并输出按天去重的 error_log 提示。部署环境就绪后建议开启。
  详见 security.md「模板根目录边界」
- `forceRefreshCache` - 可选，全局强制刷新开关（布尔，默认关闭，
  引擎初版即有）。设为 true 时所有 outCache/outHTML 调用视为强制刷新
  （等效于每次调用传 forceRefreshCache=true，无需逐调用点改动）；
  也可用常量 `TPL_FORCE_CACHE` 等效开启。典型场景：CI 预热校验、
  发布窗口全量重编译；并发编译锁下真正等待过锁时自动合并（v1.14.0）
- `tpl_default_escape` - 可选，默认输出转义上下文（v1.17.0 引入）。
  设为 `'html'`（推荐）后所有输出形态（`{$var}` / echo / `{|函数}` / 过滤器链 / trans
  占位符 / ICU `#`）默认转义（XSS 兜底），`|raw` 逐输出豁免；未配置保持历史不转义
  行为。等价 API：`Zpte::setDefaultEscape('html')`（静态设置优先于本键）。
  详见 security.md。本键在编译缓存键签名内（v1.19.0 起）——切换后旧产物自动失效
  重编译，无需手动清缓存
- `tpl_default_locale` - 可选，ICU 复数块的 CLDR 类别判定语言（v1.19.0 引入，如
  `'ru'` / `'zh'` / `'en'`）：`{$n, plural, …}` 按该 locale 选择 zero/one/two/
  few/many/other 类别；未配置按英文式规则（n=1 → one）。渲染时读取，切换无需重编译
- `tpl_error_lang` / `tpl_error_mode` - 可选，结构诊断文案语言（`'zh'` 默认 /
  `'en'`，第三方语言包经 `registerErrorMessages()` 注册）与失败模式（`'halt'`
  默认 / `'exception'`，v1.18.0）——见下文「错误文案语言与异常模式」
- `tpl_sandbox_policy` - 可选，沙箱策略配置数组（开启 `tpl_sandbox`
  时生效）。数组形态自动转 `ZpteSandboxPolicy` 对象
- `setFragmentCacheStore` - 可选，片段缓存外部存储钩子（v1.17.0 引入，
  API 调用而非配置键）。注册 exists/read/write 三钩子后片段数据层
  委托外部存储（PSR-16 适配见 zpte-cache-psr16 桥）；未注册保持
  文件存储。注意：编译产物缓存（outCache）不适用——产物必须为
  真实文件（include+opcache 约束）

## 快速开始

### 基本使用

```php
// 如果使用 Composer
require_once 'vendor/autoload.php';

// 如果手动安装
require_once 'Template.php';

// 配置
$GLOBALS['siteConf'] = array(
    'tplBaseDir' => '/path/to/templates/base',
    'tplCacheBaseDir' => '/path/to/cache',
    'tplDir' => '/path/to/templates',
);

// 方式1：返回 HTML 字符串（推荐）
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
echo $html;

// 方式2：直接 include（直接显示结果）
include Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
```

## 变量传递方式

模板引擎支持三种变量传递方式，可根据安全需求选择：

### 方式1：完全开放模式（默认，向后兼容）

```php
// 使用全局变量（最简单，向后兼容）
$GLOBALS['user'] = $user;
$GLOBALS['data'] = $data;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
```

**特点**：
- ✅ 零学习成本，使用简单
- ⚠️ 模板可以访问所有全局变量（包括系统变量）
- ⚠️ 适合开发环境或模板来源可信的场景

### 方式2：白名单模式（推荐用于生产环境）

```php
// 配置白名单，只允许指定的变量被模板访问
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];

// 使用方式不变
$GLOBALS['user'] = $user;
$GLOBALS['data'] = $data;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
```

**特点**：
- ✅ 平衡安全性和易用性
- ✅ 只允许模板访问指定的变量
- ✅ 推荐用于生产环境

### 方式3：显式传递模式（最安全）

> **模板间传参（v1.12.0）**：template 指令支持 with= 传参与 only 隔离——
> `<!--{template child.zpte.htm with=["k"=>$v]}-->`（继承上下文 + with 覆盖）、
> `<!--{template child.zpte.htm with=[...] only}-->`（只传 with 不继承）、
> `<!--{template child.zpte.htm only}-->`（空上下文隔离包含）。
> 详见 syntax.md「template 传参」。

### 方式3.1：按需插件（v1.12.0）

六件功能插件**不进** builtin 自动加载链，按需显式引入：

```php
require_once 'plugins/pagination.php';  // 分页 page_links
require_once 'plugins/asset.php';       // 资源版本号 asset
require_once 'plugins/text.php';        // slug/excerpt/mask
require_once 'plugins/number.php';      // filesize/money/percent
require_once 'plugins/nav.php';         // nav_active/query_merge
require_once 'plugins/seo.php';         // seo_meta/seo_og/seo_jsonld
```



```php
// 显式传递变量，完全控制变量访问
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data,
    'items' => $items
]);
```

**特点**：
- ✅ 最安全，完全控制变量访问
- ✅ 不依赖全局变量
- ✅ 适合高安全要求的场景

### 配置说明

通过 `$GLOBALS['siteConf']['template_vars_mode']` 配置变量提取模式：

- `'open'` (默认): 完全开放模式，提取所有全局变量
- `'whitelist'`: 白名单模式，只提取指定的变量
- `'explicit'`: 显式模式，只使用显式传递的变量

**注意**：
- 如果通过 API 显式传递变量（`outString()` 的 `$vars` 参数），则忽略配置，直接使用显式变量
- `siteConf` 变量始终会被包含（模板引擎需要）

## 使用场景

### 场景1：面向过程使用（文件顶层）

```php
<?php
// index.php - 文件顶层
require_once 'Template.php';

$tplDir = '/path/to/templates/';
$cacheDir = '/path/to/cache/';

// 方式1：使用全局变量（向后兼容）
$GLOBALS['user'] = $user;
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);

// 方式2：显式传递（推荐，更安全）
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, ['user' => $user]);
```

### 场景2：函数内部使用

```php
<?php
// functions.php
function renderUserProfile($userId) {
    $tplDir = '/path/to/templates/';
    $cacheDir = '/path/to/cache/';
    
    // 获取数据（局部变量）
    $user = getUserById($userId);
    $posts = getUserPosts($userId);
    $stats = getUserStats($userId);
    
    // 推荐：显式传递（避免污染全局变量）
    return Zpte::outString('user_profile.zpte.htm', $tplDir, $cacheDir, false, [
        'user' => $user,
        'posts' => $posts,
        'stats' => $stats
    ]);
}
```

### 场景3：类方法内部使用

```php
<?php
// Controller.php
class UserController {
    private $tplDir = '/path/to/templates/';
    private $cacheDir = '/path/to/cache/';
    
    public function showProfile($userId) {
        // 获取数据（局部变量）
        $user = $this->getUserById($userId);
        $posts = $this->getUserPosts($userId);
        
        // 推荐：显式传递
        return Zpte::outString('user_profile.zpte.htm', $this->tplDir, $this->cacheDir, false, [
            'user' => $user,
            'posts' => $posts
        ]);
    }
    
    public function renderProfile($userId) {
        // 使用 includeTemplate()（适合直接输出）
        $user = $this->getUserById($userId);
        $posts = $this->getUserPosts($userId);
        
        Zpte::includeTemplate('user_profile.zpte.htm', $this->tplDir, $this->cacheDir, false, [
            'user' => $user,
            'posts' => $posts
        ]);
    }
}
```

### 场景4：outCache() + include 的使用

```php
<?php
// 面向过程使用
$GLOBALS['user'] = $user;
$cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
extract(Zpte::getTemplateVars());  // 使用配置模式
include $cacheFile;

// 函数内部使用（推荐）
function renderPage() {
    $user = getUser();
    
    // 方式1：使用 includeTemplate()（最推荐）
    Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir, false, [
        'user' => $user
    ]);
    
    // 方式2：使用 getTemplateVars() 辅助函数
    $cacheFile = Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir);
    extract(Zpte::getTemplateVars(['user' => $user]));
    include $cacheFile;
}
```

### 场景5：使用模板测试（Tests）语法

```html
<!-- user_list.zpte.htm -->
<!--{if $users is array and is not empty}-->
    <ul>
        <!--{loop $users as $user}-->
            <li>
                <!--{if $user is not null}-->
                    <strong>{$user['name']}</strong>
                    <!--{if $user['email'] is not empty}-->
                        <span>{$user['email']}</span>
                    <!--{/if}-->
                <!--{else}-->
                    <em>用户不存在</em>
                <!--{/if}-->
            </li>
        <!--{/loop}-->
    </ul>
<!--{elseif $users is null}-->
    <p>数据加载失败</p>
<!--{else}-->
    <p>暂无用户</p>
<!--{/if}-->
```

**说明**：
- 使用 `is array` 检查变量是否为数组
- 使用 `is not empty` 检查变量是否不为空
- 使用链式语法 `and` 或 `&&` 连接多个测试
- 提高代码可读性，减少错误

### 场景6：使用宏定义（Macros）

```html
<!-- 定义宏：格式化日期 -->
<!--{macro name="formatDate" date="" format="Y-m-d"}-->
    <span class="date">{echo date($format, strtotime($date))}</span>
<!--{/macro}-->

<!-- 定义宏：显示用户信息卡片 -->
<!--{macro name="userCard" user="" showEmail="true"}-->
    <div class="user-card">
        <h3>{$user['name']}</h3>
        <!--{if $showEmail == "true"}-->
            <p>{$user['email']}</p>
        <!--{/if}-->
    </div>
<!--{/macro}-->

<!-- 调用宏：使用字符串参数 -->
<p>发布日期：<!--{call name="formatDate" date="2026-01-15" format="Y-m-d H:i:s"}--></p>

<!-- 调用宏：使用变量参数 -->
<p>发布日期：<!--{call name="formatDate" date="$postDate" format="Y-m-d"}--></p>

<!-- 调用宏：多个参数 -->
<!--{call name="userCard" user="$currentUser" showEmail="false"}-->

<!-- 在循环中使用宏 -->
<!--{loop $users as $user}-->
    <!--{call name="userCard" user="$user" showEmail="true"}-->
<!--{/loop}-->
```

**使用前需要加载插件**：
```php
require_once 'plugins/macros.php';
```

**说明**：
- 宏定义允许定义可重复使用的代码块，类似函数
- 支持参数传递，参数可以是字符串字面量或变量
- 支持默认参数值，调用时可以覆盖
- 宏定义在编译时处理，运行时零开销
- 适合用于重复的 UI 组件（如用户卡片、日期格式化等）

### 场景7：函数输出与常量（{|…}，v1.19.0）

```html
{|date:'Y-m-d H:i:s'}                    <!-- 函数输出：echo date('Y-m-d H:i:s'); -->
{|strtoupper:$title|escape}              <!-- 冒号参数 + 过滤器链（与 {$var|过滤器} 同构） -->
{|round($price, 2)}                      <!-- 括号参数：原生括号原样保留 -->
{|App\Support\Str::upper:'hi'}          <!-- 静态方法（类名可含命名空间） -->
{'PHP_VERSION'|constant}                 <!-- constant 过滤器：已定义字面量编译期内联 -->
{$name|constant}                         <!-- 动态常量名：运行时 constant() 解析 -->
```

**说明**：
- `{|` 是零歧义标记（与既有输出形态前缀互斥），标签体按「引号感知 + 括号成对」
  扫描——参数字面量里的 `}` 与 `|` 不会截断标签
- 转义与安全口径同 `{echo}`：无链直出（autoescape 块 / 默认转义上下文内按上下文转义），
  带链同管道形态；调用表达式整体经沙箱 / 策略白名单校验，**沙箱下 fail-closed**
- 取代已弃用的 `{time}` / `{now}` / `{date "格式"}` / `{CONST_NAME}`（编译期触发
  弃用通知并计入 `getDeprecations()`；当前版本功能保留，下个 MINOR 移除）
- 需要字面输出 `{|` 时放入 `<!--{literal}-->` 块
- 详见 syntax.md「函数输出」「PHP 常量」

### 场景8：组件与槽（component / slot / embed，v1.19.0）

```html
<!-- 页面（消费方）-->
<!--{component name="alert.zpte.htm" type="danger"}-->
    磁盘空间不足！
    <!--{slot name="footer"}-->请清理临时目录<!--{/slot}-->
<!--{/component}-->
```

组件模板 `alert.zpte.htm`：

```html
<div class="alert-{$type}">
    <!--{slot}-->（无内容）<!--{/slot}-->
    <footer><!--{slot name="footer"}-->（无页脚）<!--{/slot}--></footer>
</div>
```

**使用前需要加载插件**（Composer 安装随 `autoload.files` 自动加载）：
```php
require_once 'plugins/component.php';
```

**说明**：
- `name` 为组件模板路径（tplDir 相对，与 `template` 指令同口径）；其余 `k="v"` 属性
  为组件变量（**仅字符串标量**，不求值）
- 组件模板内的 `<!--{slot}-->` 为落点：输出调用方注入的槽内容，未注入则输出槽标签
  自身内容（默认值）；槽标签之外的体内容 = 默认槽
- 槽内容在**消费方作用域**先渲染后注入；组件模板可读 `$type` 等属性变量
- `embed` 为 `component` 同义指令；组件可任意嵌套（运行时嵌套深度上限 64 层——
  超出判定为组件模板自引用无限递归，halt 报错）
- 捕获期异常后，长驻进程可调用 `zpte_component_stack_reset()` 显式清栈
- 详见 syntax.md「组件与槽」

### 场景9：集合管道、复数块与循环空态（v1.19.0）

```html
<!-- 集合管道过滤器：column / filter / map / reduce / sort -->
{$rows|column:'name'|json}
{$rows|filter:fn($r) => $r['score'] >= 60|map:fn($r) => $r['name']|json}
{$nums|reduce:fn($c, $x) => $c + $x, 0}
{$rows|sort:fn($a, $b) => $b['score'] <=> $a['score']}
{$names|map:'strtoupper'}                <!-- 函数名字符串回调（PHP 5.6 兼容） -->

<!-- ICU 复数块 / 选择块：数据驱动的内联消息格式化（与 trans 指令互补） -->
{$n, plural, =0 {暂无评论} one {1 条评论} other {# 条评论}}
{$gender, select, male {先生} female {女士} other {保密}}
{$count} {$noun|plural}                  <!-- plural 词形过滤器（仅英文规则） -->

<!-- 循环空态三兄弟：loop-else / foreach-else / for-else（零次迭代时执行） -->
<!--{loop $rows AS $r}-->…<!--{loop-else}-->暂无数据<!--{/loop}-->
<!--{for $i = 0; $i < count($rows); $i++}-->…<!--{for-else}-->暂无数据<!--{/for}-->
```

**说明**：
- 回调用箭头函数（PHP 7.4+）或函数名字符串；带花括号函数体的闭包与 `}` 定界符
  冲突，编译期报错
- ICU 复数块的 CLDR 类别按 siteConf `tpl_default_locale` 判定（运行时读取）；
  `#` 为 count 占位符；分支文本按普通文本编译
- 三种循环的 else 语义统一——提前 `break` 不属于空态，不走 else 体
- 详见 syntax.md「集合管道过滤器」「ICU MessageFormat 复数块 / 选择块」「循环 else 语义说明」

## 最佳实践

### 1. 变量传递

**推荐**：
- **函数/类方法内部**：使用显式传递变量，避免污染全局变量
- **面向过程使用**：可以使用 `$GLOBALS` 或显式传递
- **生产环境**：使用白名单模式或显式传递模式

**不推荐**：
- 在函数内部使用 `$GLOBALS`（污染全局变量）
- 在生产环境使用完全开放模式（安全风险）

### 1.1 插件加载说明

- **过滤器**（`|escape`、`|upper`、`|truncate` 等）由 `plugins/filters.php` 提供：
  Composer 安装时随 `autoload.files` 自动加载；**手动安装需自行 `require_once`**，
  否则 `{$var|escape}` 会在编译期报"未注册的过滤器"错误
- **Composer 全量加载说明**：`autoload.files` 会加载全部内置插件
  （含模板继承、片段缓存、debug-info 等）。未使用继承功能的模板中的
  `<!--{block}-->` 标签会被继承插件按标准语义处理；
  如需完全按需加载，请改用手动安装并逐个引入所需插件

### 1.2 调试与 PHP 能力语法

- `<!--{debug-info}-->` 系列指令受 `tpl_debug` 运行时门控：未开启时零输出（生产安全）
- `{echo ...}`、`{|函数}`（v1.19.0）、`<!--{php}-->`、`{CONSTANT}` 属于 PHP 能力语法：模板来源必须可信；
  沙箱（`tpl_sandbox` + `tpl_sandbox_policy`）开启后 `{|…}` 的调用面整体经白名单校验（fail-closed）
- `{CONSTANT}` 引用未定义常量时安全降级为空输出（PHP 8 兼容）——该形态自 v1.19.0 起
  **弃用**（编译期触发弃用通知，下个 MINOR 移除），改用 `{|constant:'NAME'}` /
  `{'NAME'|constant}` / `{echo constant('NAME')}`（未定义常量遵循 PHP 语义，不再输出空串）；
  `{time}` / `{now}` / `{date "格式"}` 同步弃用，改用 `{|time}` / `{|date:'Y-m-d H:i:s'}` / `{|date:'格式'}`
- 静态文本中的 `$`、`\n`、`${...}` 逐字输出，不做 PHP 插值

### 2. outCache 场景

**推荐**：
- 使用 `includeTemplate()` 方法（最推荐）
- 使用 `getTemplateVars()` 辅助函数

**不推荐**：
- 直接使用 `extract($GLOBALS)`（安全风险）

### 3. 模板测试（Tests）语法

**推荐**：
- 使用 `is empty`、`is null`、`is array` 等测试语法，提高代码可读性
- 使用链式语法 `and`/`&&` 或 `or`/`||` 连接多个测试
- 在检查数组时，使用 `is array and is not empty` 确保数组存在且不为空

**示例**：
```html
<!-- ✅ 推荐：使用模板测试语法 -->
<!--{if $items is array and is not empty}-->
    <!-- 处理数组 -->
<!--{/if}-->

<!-- ❌ 不推荐：混合写法（不支持） -->
<!--{if $items is array && !empty($items)}-->
    <!-- 这种写法会导致语法错误 -->
<!--{/if}-->
```

**不推荐**：
- 在 `is` 测试语法中直接使用 PHP 函数调用（如 `&& !empty($var)`）
- 应该使用链式语法 `and is not empty` 代替

### 4. 宏定义（Macros）

**推荐**：
- 使用宏定义封装重复的 UI 组件（如用户卡片、日期格式化等）
- 为宏参数设置合理的默认值，提高易用性
- 在循环中使用宏，减少重复代码

**示例**：
```html
<!-- ✅ 推荐：定义可复用的宏 -->
<!--{macro name="userCard" user="" showEmail="true"}-->
    <div class="user-card">
        <h3>{$user['name']}</h3>
        <!--{if $showEmail == "true"}-->
            <p>{$user['email']}</p>
        <!--{/if}-->
    </div>
<!--{/macro}-->

<!-- 在循环中使用宏 -->
<!--{loop $users as $user}-->
    <!--{call name="userCard" user="$user"}-->
<!--{/loop}-->
```

**不推荐**：
- 在宏定义中硬编码值（应该使用参数）
- 定义过于复杂的宏（应该拆分为多个简单的宏）

### 4. 安全配置

**开发环境**：
```php
// 可以使用完全开放模式（默认），方便调试
// 无需额外配置
```

**生产环境**：
```php
// 推荐使用白名单模式
$GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
$GLOBALS['siteConf']['template_vars_whitelist'] = ['user', 'data', 'items'];
```

**高安全要求**：
```php
// 使用显式传递模式
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data
]);
```

### 4. HTML 转义和 XSS 防护

**转义策略**：
- **默认行为**：不转义（保持向后兼容）
- **转义方式 1**：全局开启 `$GLOBALS['siteConf']['auto_escape'] = true`——`{$var}` 输出自动转义（只对 `{$...}` 输出语法生效，CSS/JS 的 `{...}` 不受影响）
- **转义方式 2**：需要转义时手动添加 `|escape` 修饰符（⚠️ 过滤器由 `plugins/filters.php` 提供，使用前必须加载该插件，否则 `{$var|escape}` 会编译失败）
- **转义方式 3**（推荐）：默认转义开关 `tpl_default_escape = 'html'`（v1.17.0）——
  全部输出形态垫底转义，`|raw` 逐输出豁免；存量模板可用
  `php scripts/validate.php <目录> --audit` 盘点未转义输出点（v1.19.0）

**使用场景**：

1. **用户输入（必须转义）**：
   ```html
   <!-- ✅ 正确：转义用户输入，防止 XSS 攻击 -->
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

3. **过滤器链**：
   ```html
   <!-- 可以组合多个过滤器 -->
   {$username|upper|escape}              <!-- 先转大写，再转义 -->
   {$description|truncate:50|escape}    <!-- 先截断，再转义 -->
   ```

**安全提示**：
- ⚠️ **用户输入必须转义**，防止 XSS 攻击
- ✅ **系统内容可不转义**，但需确保内容安全
- 📖 更多安全建议请参考 [安全指南](security.md#html-转义和-xss-防护)

### 5. 模板来源不可信

如果模板来源不可信，必须：
1. 使用显式传递模式
2. 禁用 PHP 代码块（如果可能）
3. 严格验证模板路径
4. **所有用户输入必须转义**（使用 `|escape`）

## 本地开发工作流

### 开发服务器（scripts/dev-server.php）

零 IDE 依赖的模板开发入口——静态直出 + 模板渲染 + 热刷新：

```bash
php scripts/dev-server.php --tpl-dir ./templates --doc-root ./public --entry index.zpte.htm
```

- 模板页自动注入热刷新探针：保存模板后浏览器自动 reload（模板树指纹轮询）；
- `?tpl=<模板名>` 临时切换渲染目标；静态目录文件直接由内置服务器返回；
- 渲染异常给独立错误页（开发期诊断信息）；默认绑定 `127.0.0.1:8080`。

### 结构诊断 CLI（scripts/validate.php）

```bash
php scripts/validate.php ./templates --quiet   # 批量结构诊断（exit 非零 = 有缺陷）
php scripts/validate.php ./templates --audit            # 未转义输出点审计（v1.19.0）
php scripts/validate.php ./templates --audit --json     # JSON：files[].audit 逐点 + audit_totals
```

### 测试覆盖率（scripts/coverage.php，PCOV 零依赖）

```bash
php scripts/coverage.php --tests TransIcuTest.php --out /tmp/cov.txt
# 需子进程可加载 pcov 扩展（pecl install pcov）；报告给出可执行行近似 /
# 命中 / 覆盖率 / 未覆盖行区间。子进程用例（runPhp 编译验证）不在采集范围。
```

### 模板使用图谱（scripts/map.php）

```bash
php scripts/map.php --tpl-dir ./templates                 # 被引用数 / 孤儿 / 频次
php scripts/map.php --tpl-dir ./templates --orphans       # 只列无人引用的模板
php scripts/map.php --tpl-dir ./templates --format=dot    # Graphviz 引用图
```

### 错误文案语言与异常模式（错误体系现代化）

```php
// 语言：'zh' 默认 | 'en'；第三方语言包经 registerErrorMessages() 注册后按键激活
Zpte::setSiteConfValue('tpl_error_lang', 'en');
// 模式：'halt' 默认 | 'exception'（编译诊断抛 ZpteError，进程内可捕获）
Zpte::setSiteConfValue('tpl_error_mode', 'exception');
// 恢复默认
Zpte::clearSiteConfValue('tpl_error_lang');

// 实例 API：构造参数等价，构造后可单独设置
$engine = Zpte::engine(array('tpl_error_lang' => 'ja', 'tpl_error_mode' => 'exception'));
$engine->setConfig('tpl_error_lang', 'en'); // 运行中切换（null = 回退）
```

- 诊断码：`ZPTE101-107` 规范码；
- 部署期固定语言：`define('ZPTE_ERROR_LANG', 'en')`；
- 语言包注册与完整语义见 [api.md](api.md#registererrormessages)。

### 版本矩阵核对（scripts/check-versions.php）

```bash
php scripts/check-versions.php            # 报告模式（docs/versions.md vs 本机 tag）
php scripts/check-versions.php --strict   # 发版门禁（有差异 exit 1）
```

## 更多信息

- [API 参考](api.md) - 完整的 API 文档
- [语法参考](syntax.md) - 完整的模板语法
- [安全指南](security.md) - 安全使用指南
- [性能优化指南](performance.md) - 性能优化建议和最佳实践
- [插件开发指南](../plugins/README.md) - 插件开发详细说明
- [示例代码](../examples/README.md) - 使用示例
