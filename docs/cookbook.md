# 常见场景配方（Cookbook）

> [English](cookbook.en.md) | 中文

本文档收录 Zandy_Template 模板引擎的高频场景配方：每个配方给出**场景描述 + 模板 + 数据与渲染 + 输出要点**。全部配方均在引擎当前版本下以 PHP 8.6 实测验证（模板逐字节渲染核对），可直接照抄。

语法细节以 [syntax.md](syntax.md) 为准；本文只讲「怎么组合」。

## 目录

- [配方 1：列表分页](#配方-1列表分页)
- [配方 2：面包屑导航与导航高亮](#配方-2面包屑导航与导航高亮)
- [配方 3：表单回显（old value + 选中状态）](#配方-3表单回显old-value--选中状态)
- [配方 4：多语言页面（trans + ICU 复数）](#配方-4多语言页面trans--icu-复数)
- [配方 5：组件化布局组合（继承 + 组件 + 宏）](#配方-5组件化布局组合继承--组件--宏)
- [配方 6：片段缓存策略（MISS/HIT 与键设计）](#配方-6片段缓存策略misshit-与键设计)
- [配方 7：空态与降级](#配方-7空态与降级)
- [配方 8：调试（debug-info / debug-bar）](#配方-8调试debug-info--debug-bar)

## 配方 1：列表分页

**场景**：商品列表、搜索结果等长列表的分页条。`page_links` 过滤器（`plugins/pagination.php` 提供，按需引入）生成「上一页 / 页码序列（当前页高亮）/ 省略号 / 下一页」的完整 HTML，页码围绕当前页开窗，首尾页恒在。

**模板** `list.htm`：

```html
<ul>
<!--{loop $items as $it}--><li>{$it['name']}</li><!--{/loop}-->
</ul>
<nav class="pager">{$page|page_links:$totalPages,"?page=%d"}</nav>
<!--{set $pattern = 'search.php?kw=' . $kwEnc . '&page=%d'}-->
<nav class="pager-wide">{$page|page_links:$totalPages,$pattern,1}</nav>
<div class="pager-single">{$page|page_links:$single,"?page=%d"}</div>
```

**数据与渲染**：

```php
require_once 'plugins/pagination.php';

$vars = array(
    'items' => array(
        array('name' => 'Alpha'),
        array('name' => 'Beta'),
    ),
    'page' => 5,        // 当前页
    'totalPages' => 20, // 总页数
    'kwEnc' => 'zpte',  // 已编码的搜索词
    'single' => 1,      // 单页场景
);
$html = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, false, $vars);
```

**输出要点**（page=5，totalPages=20，窗口半径 1）：

```html
<a href="?page=4" class="page-prev">&laquo;</a><a href="?page=1">1</a><span class="page-ellipsis">&hellip;</span><a href="?page=4">4</a><span class="page-current">5</span><a href="?page=6">6</a><span class="page-ellipsis">&hellip;</span><a href="?page=20">20</a><a href="?page=6" class="page-next">&raquo;</a>
```

- 参数顺序：`当前页 | page_links:总页数,URL模式[,窗口半径]`，默认窗口半径 2；
- `page-current` 高亮当前页，`page-ellipsis` 填补页码缺口，首尾页码始终可见；
- 总页数 ≤ 1 时输出**空串**（单页列表自然不渲染分页条）；
- URL 模式是 `sprintf` 格式串：`%d` 为页码占位；静态部分出现字面 `%` 要写 `%%`（例如已编码的查询值）；
- `$` 开头的参数按表达式直通——上例用 `set` 拼出保留搜索词的动态 URL 模式；其余参数按字符串字面量（可加引号）；
- 链接 href 经 `htmlspecialchars` 转义，查询串中的 `&` 输出为 `&amp;`。

## 配方 2：面包屑导航与导航高亮

**场景**：层级页面的面包屑（首级是链接、末级是当前位置）+ 顶部导航当前路径高亮。`loop` 的 `$_zpte_loop` 对象负责首末判断；`plugins/nav.php` 的 `nav_active` / `query_merge` 负责路径命中与查询参数保留。

**模板** `layout.htm`：

```html
<ul class="nav">
<!--{loop $navItems as $item}-->
    <li class="nav-link {$item['url']|nav_active}"><a href="{$item['url']}">{$item['label']}</a></li>
<!--{/loop}-->
</ul>
<nav class="breadcrumb" aria-label="Breadcrumb">
<!--{loop $crumbs as $c}-->
    <!--{if $_zpte_loop->first}-->
    <a href="{$c['url']}">{$c['label']}</a>
    <!--{elseif $_zpte_loop->last}-->
    <span class="sep">/</span> <span aria-current="page">{$c['label']}</span>
    <!--{else}-->
    <span class="sep">/</span> <a href="{$c['url']}">{$c['label']}</a>
    <!--{/if}-->
<!--{/loop}-->
</nav>
<a class="page-2" href="?{"page=1&lang=en"|query_merge:["page"=>2]}">Page 2</a>
```

**数据与渲染**：

```php
require_once 'plugins/nav.php';

// nav_active 默认读 $_SERVER['REQUEST_URI']——CLI 下无此值，显式模拟
// 当前路径 /docs/cookbook（Web 环境无需此行）
$_SERVER['REQUEST_URI'] = '/docs/cookbook';
$vars = array(
    'navItems' => array(
        array('url' => '/', 'label' => 'Home'),
        array('url' => '/docs', 'label' => 'Docs'),
        array('url' => '/about', 'label' => 'About'),
    ),
    'crumbs' => array(
        array('url' => '/', 'label' => 'Home'),
        array('url' => '/docs/', 'label' => 'Docs'),
        array('url' => '/docs/cookbook', 'label' => 'Cookbook'),
    ),
);
$html = Zandy_Template::outString('layout.htm', $tplDir, $cacheDir, false, $vars);
```

**输出要点**：

- `nav_active` 前缀匹配：`/docs` 在当前路径 `/docs/cookbook` 下输出 `active`，`/about` 输出空串，`/` 只在精确访问首页时命中（不误中子路径）——命中项 `<li class="nav-link active">`，未命中 `class="nav-link "`；
- 面包屑首级渲染为链接，末级无链接并带 `aria-current="page"`，中间级「分隔符 + 链接」；
- `query_merge` 解析基础 query 串并入新参数（同键覆盖）：`"page=1&lang=en"` 并入 `page=2` 后输出 `page=2&lang=en`——分页/排序链接保留用户当前筛选。

**变体**：`nav_active` 第二参数自定义命中输出（`{"\/about"|nav_active:on}` 输出 `on`），第三参数显式传 URI（测试/CLI 场景，免依赖 `$_SERVER`）。

## 配方 3：表单回显（old value + 选中状态）

**场景**：验证失败后回填表单——文本框/文本域转义回显，select/radio/checkbox 按旧值标记状态，错误字段挂错误样式。

**模板** `form.htm`：

```html
<form method="post" action="/profile">
    <input type="text" name="name" value="{$old['name']|escape}"<!--{if $errors['name'] is not empty}--> class="is-invalid"<!--{/if}-->>
    <em class="err">{$errors['name']|escape}</em>
    <input type="email" name="email" value="{$old['email']|escape}">
    <select name="country">
        <!--{loop $countries as $code => $name}-->
        <option value="{$code}"<!--{if $old['country'] == $code}--> selected<!--{/if}-->>{$name}</option>
        <!--{/loop}-->
    </select>
    <!--{loop $plans as $plan}-->
    <label><input type="radio" name="plan" value="{$plan}"<!--{if $old['plan'] == $plan}--> checked<!--{/if}-->> {$plan}</label>
    <!--{/loop}-->
    <label><input type="checkbox" name="subscribe" value="1"<!--{if $old['subscribe']}--> checked<!--{/if}-->> Subscribe</label>
    <textarea name="bio">{$old['bio']|escape}</textarea>
</form>
```

**数据与渲染**：

```php
$vars = array(
    // 验证失败回填值（PHP 侧惯例：$old = $_POST 旧值 + 默认值合并）
    'old' => array(
        'name' => 'Zandy <admin>',
        'email' => 'user@example.com',
        'country' => 'cn',
        'plan' => 'pro',
        'subscribe' => true,
        'bio' => "R&D and <ops>\nsecond line",
    ),
    'errors' => array('name' => '名称已占用', 'email' => ''),
    'countries' => array('us' => 'United States', 'cn' => 'China', 'jp' => 'Japan'),
    'plans' => array('free', 'pro', 'team'),
);
$html = Zandy_Template::outString('form.htm', $tplDir, $cacheDir, false, $vars);
```

**输出要点**：

- 所有回显内容过 `|escape`：`Zandy <admin>` 输出 `Zandy &lt;admin&gt;`，`R&D` 输出 `R&amp;D`——XSS 防线在回显场景同样成立；
- 状态标记写在**标签内侧的条件片段**：命中输出 ` selected` / ` checked`（注意保留前导空格），未命中什么都不输出——`<option value="cn" selected>China</option>`；
- 错误样式用 is 测试：`<!--{if $errors['name'] is not empty}--> class="is-invalid"<!--{/if}-->`；
- loop（键值格式）同时拿到国家码与名称，选中判断只需一次比较。

## 配方 4：多语言页面（trans + ICU 复数）

**场景**：一个页面同时用到三类 i18n 能力——语言包键（`{LANG}`）、复数文案（`trans` 变体属性 / ICU `plural` 块）与称谓选择（`select` 块）。俄语等复杂复数语言由 CLDR 规则自动选档。

**模板** `page.htm`：

```html
<h1>{LANG site_title}</h1>
<p class="greet"><!--{trans key="greet_user" name="$userName"}--></p>
<p class="cart"><!--{trans key="cart" count="$n" zero="购物车是空的" one="购物车有 1 件商品" other="购物车有 %d 件商品"}--></p>
<p class="ru-trans"><!--{trans key="articles" locale="ru" count="$n" one="%d статья" few="%d статьи" many="%d статей" other="%d статьи"}--></p>
<p class="ru-icu">{$n, plural, =0 {Корзина пуста} one {# товар} few {# товара} many {# товаров} other {# товара}}</p>
<p class="salute">{$gender, select, male {Уважаемый гость} female {Уважаемая гостья} other {Уважаемый(ая) гость}}</p>
```

**数据与渲染**：

```php
$GLOBALS['siteConf']['tpl_default_locale'] = 'ru'; // ICU 复数块的 CLDR 判定语言（渲染时读取）

foreach (array(0, 1, 3, 5, 11, 21) as $n) {
    $vars = array(
        'userName' => 'Zandy',
        'n' => $n,
        'gender' => 'female',
        // 语言包随显式变量一起传入（显式模式下 $_LANG 不从 $GLOBALS 提取）
        '_LANG' => array(
            'site_title' => 'Магазин',
            'greet_user' => '你好，{name}！',
        ),
    );
    $html = Zandy_Template::outString('page.htm', $tplDir, $cacheDir, true, $vars);
}
```

**输出要点**（n=21 实测）：

```html
<h1>Магазин</h1>
<p class="greet">你好，Zandy！</p>
<p class="cart">购物车有 21 件商品</p>
<p class="ru-trans">21 статья</p>
<p class="ru-icu">21 товар</p>
<p class="salute">Уважаемая гостья</p>
```

- **传统三档**（不写 `locale` 属性）：`zero` / `one` / `other` 与语言无关——count 0 走 zero、1 走 one、其余走 other，`%d` 替换为 count；
- **CLDR 六档**（`locale="ru"`）：按语言规则自动选形——俄语实测 n=1/21 → `one`，n=3 → `few`，n=0/5/11 → `many`；变体缺失回退 `other`；
- **ICU `plural` 块**：`tpl_default_locale` 决定类别判定；`=0` 精确档优先于类别；`#` 占位符输出 count 本值；
- **ICU `select` 块**：精确词匹配 + `other` 兜底（非 CLDR 类别）；
- `{LANG}` 与 `trans` 同查语言包（`$_LANG`），键命中优先；未命中的 `trans` 键回落到变体属性；
- `trans` 的命名占位符（`name="$userName"` → 语言包串里的 `{name}`）照常替换。

## 配方 5：组件化布局组合（继承 + 组件 + 宏）

**场景**：整站页面结构统一时的组合策略——**页面骨架用继承**（`extends`/`block`）、**可复用 UI 单元用组件**（`component`/`slot`）、**参数化小片段用宏**（`macro`/`call`）。三者职责不同，不互相替代。

**布局骨架** `layout.htm`：

```html
<!DOCTYPE html>
<html>
<head><title><!--{block name="title"}-->Demo site<!--{/block}--></title></head>
<body>
    <header><!--{block name="header"}-->Site header<!--{/block}--></header>
    <main><!--{block name="content"}--><!--{/block}--></main>
    <footer><!--{block name="footer"}-->Site footer<!--{/block}--></footer>
</body>
</html>
```

**组件模板** `card.htm`（attrs 注入 + 槽落点）：

```html
<section class="card card-{$tone}">
    <div class="card-body"><!--{slot}-->（empty）<!--{/slot}--></div>
    <footer class="card-footer"><!--{slot name="meta"}-->--<!--{/slot}--></footer>
</section>
```

**页面** `dashboard.htm`（消费三者）：

```html
<!--{extends layout.htm}-->

<!--{block name="title"}-->Dashboard · {$siteName}<!--{/block}-->

<!--{block name="content"}-->
<!--{macro name="badge" role="" tone="muted"}-->
<span class="badge badge-{$tone}">{$role}</span>
<!--{/macro}-->
<h1><!--{trans key="dash_title" count="$total" zero="Overview" one="1 project" other="%d projects"}--></h1>
<!--{component name="card.htm" tone="warn"}-->
Disk usage above 90%.
<!--{slot name="meta"}-->Reviewed by {$reviewer}<!--{/slot}-->
<!--{/component}-->
<ul class="team">
    <!--{loop $members as $m}-->
    <li>{$m['name']} <!--{set $role = $m['role']}--><!--{call name="badge" role="$role" tone="ok"}--></li>
    <!--{/loop}-->
</ul>
<!--{/block}-->
```

**数据与渲染**：

```php
require_once 'plugins/template-inheritance.php';
require_once 'plugins/component.php';
require_once 'plugins/macros.php';

$vars = array(
    'siteName' => 'Acme',
    'reviewer' => 'Ops Team',
    'total' => 3,
    'members' => array(
        array('name' => 'Ada', 'role' => 'Admin'),
        array('name' => 'Bohr', 'role' => 'Editor'),
    ),
);
$html = Zandy_Template::outString('dashboard.htm', $tplDir, $cacheDir, false, $vars);
```

**输出要点**：

- 继承：`<title>Dashboard · Acme</title>`（子块覆盖父 block），未覆盖的 footer 输出父模板默认内容；
- 宏：`badge-{$tone}` 的 `tone="ok"` 编译期文本替换，`{$role}` 保留到运行时取循环当前值——`<span class="badge badge-ok">Admin</span>`；宏定义标签本身不输出；
- 组件：`tone="warn"` 注入组件模板作用域（`class="card card-warn"`）；默认槽输出消费方体内容；具名槽 `meta` 在**消费方作用域**渲染（`Reviewed by Ops Team` 读到调用方变量）。

**要点**：

- **宏定义必须放在 block 内**：预处理管线固定顺序为「继承 → 宏 → 片段缓存」，block 外的宏定义会随继承合并被丢弃，`call` 标签原样保留（实测行为）；
- `call` 的参数值是简单属性串，含引号的下标表达式（`role="$m['role']"`）无法传递——先用 `set` 中转到简单变量（上例同款）；
- 组件 attrs 只接受字符串标量（不求值）；需要传复杂数据时改用 `template with=` 包含。

## 配方 6：片段缓存策略（MISS/HIT 与键设计）

**场景**：侧栏热搜、商品列表等渲染成本高的页面区块。`plugins/fragment-cache.php` 的 `cache` 指令在首次渲染（MISS）执行块并落盘，后续渲染（HIT）直接回放冻结输出。失效手段三件套：`depends`（版本号变化自动失效）、`tags`（事件驱动批量清除）、`time`（TTL 兜底）。

**模板** `dash.htm`：

```html
<!--{cache key="hot:sidebar" time="300" tags="sidebar"}-->
<aside class="hot">rev={$dataRev}</aside>
<!--{/cache}-->
<!--{cache key="$listKey" time="300" depends="$dataRev"}-->
<ul class="list">
<!--{loop $items as $it}--><li>{$it}</li><!--{/loop}-->
</ul>
<!--{/cache}-->
```

**数据与渲染**（四次渲染观察 MISS/HIT）：

```php
define('ZPTE_FRAGMENT_CACHE_DEBUG', true); // 片段缓存统计门禁（旧名 ZTE_FRAGMENT_CACHE_DEBUG 同效）
require_once 'plugins/fragment-cache.php';

function renderDash($tplDir, $cacheDir, $rev, $items) {
    return Zandy_Template::outString('dash.htm', $tplDir, $cacheDir, true, array(
        'dataRev' => $rev,
        'listKey' => 'products:list', // 变量缓存键（$ 开头按表达式直通）
        'items' => $items,
    ));
}

$h1 = renderDash($tplDir, $cacheDir, 'r1', array('A', 'B')); // 1) 全 MISS，实时渲染
$h2 = renderDash($tplDir, $cacheDir, 'r2', array('C', 'D')); // 2) sidebar HIT（冻结 r1），list depends 失效 MISS
$h3 = renderDash($tplDir, $cacheDir, 'r2', array('C', 'D')); // 3) 全 HIT，输出与 2) 逐字节一致
zpte_clear_cache_by_tag('sidebar');                           // 4) 事件清除
$h4 = renderDash($tplDir, $cacheDir, 'r2', array('C', 'D')); //    sidebar MISS（显示 r2），list 仍 HIT

$stats = zpte_get_fragment_cache_stats(); // ['hit'=>4, 'miss'=>4, 'keys'=>['hot:sidebar'=>['hit'=>2,'miss'=>2'], ...]]
```

**输出要点**（实测）：

- 渲染 2 的 sidebar 仍显示 `rev=r1`——**HIT 回放的是冻结输出**，块内变量变化不影响已缓存内容；
- `depends="$dataRev"` 从 r1 变 r2 后 list 立即重渲染出 `<li>C</li><li>D</li>`（依赖值参与缓存键）；
- `zpte_clear_cache_by_tag('sidebar')` 只删 sidebar 的片段文件，list 不受影响；
- 键按模板作用域隔离（编译期混入模板标识）——不同模板用同名 `key` 不会互相覆盖；
- `if="$cacheable"` 条件不满足时块实时执行、**不写缓存**，计入 `skip` 统计——典型用法：仅对游客缓存（`if="!$isLoggedIn"`）。

**要点**：

- 片段文件在 `缓存目录/fragments/*.cache`；`depends` 换版本会在 fragments/ 留下各版本的缓存文件（不自动清理），可用 `zpte_clear_all_fragment_cache()` 清场；
- 统计函数 `zpte_get_fragment_cache_stats()` 的编译期嵌入与运行时门禁双名同效（规范名 `ZPTE_FRAGMENT_CACHE_DEBUG`，旧名 `ZTE_FRAGMENT_CACHE_DEBUG` 兼容）——任一为 true 即开启；
- 键设计惯例：稳定前缀 + 作用域（`hot:sidebar`、`guest:panel`），数据维度走变量键或 `depends`，事件失效走 `tags`。

## 配方 7：空态与降级

**场景**：列表页的三种数据形态（有数据 / 加载失败 / 空集合）各自给出合适的呈现；循环空态用 `loop-else` 一行兜底；可选字段用 `default` 过滤器降级。

**模板** `list.htm`：

```html
<!--{if $items is array and is not empty}-->
<ul class="list">
    <!--{loop $items as $item}-->
    <li>{$item['title']}</li>
    <!--{/loop}-->
</ul>
<!--{elseif $items is null}-->
<p class="error">数据加载失败 <a href="/retry">重试</a></p>
<!--{else}-->
<p class="empty">还没有内容，来发布第一条吧。</p>
<!--{/if}-->
<section class="comments">
<!--{loop $comments as $c}-->
    <div class="comment">{$c}</div>
<!--{loop-else}-->
    <p class="empty">暂无评论，抢个沙发。</p>
<!--{/loop}-->
</section>
<p class="tagline">{$tagline|default:"（未填写标语）"}</p>
<p class="count">{$n, plural, =0 {No results} one {# result} other {# results}}</p>
```

**数据与渲染**（三种形态各渲染一次）：

```php
$hData = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, true, array(
    'items' => array(array('title' => 'First post'), array('title' => 'Second post')),
    'comments' => array('nice!', '+1'),
    'tagline' => 'Ship fast',
    'n' => 2,
));
$hNull = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, true, array(
    'items' => null, 'comments' => array(), 'tagline' => '', 'n' => 0,
));
$hEmpty = Zandy_Template::outString('list.htm', $tplDir, $cacheDir, true, array(
    'items' => array(), 'comments' => array(), 'tagline' => 'Ship fast', 'n' => 0,
));
```

**输出要点**（实测）：

- `is array and is not empty`（链式 is 测试）区分「数组且非空」；`$items is null` 单独给出加载失败分支（可以带重试入口）；空数组走 `else` 空态——三种形态互不误判；
- `loop-else` 在数组为空时执行 else 体；**提前 `break` 不属于空态**（循环体执行过就不走 else）；
- `default` 过滤器按 `empty()` 判定兜底：`$tagline` 为空串/未定义时输出默认文案，有值时原样直出；
- 计数类提示交给 ICU `plural` 的 `=0` 精确档：`No results` / `2 results` 一步到位。

## 配方 8：调试（debug-info / debug-bar）

**场景**：开发环境排查模板问题。`debug-info`（文本块）输出模板/运行时诊断，`debug-bar`（页面底部悬浮栏）汇总请求级信息；两者都以 `tpl_debug` 为总门禁——**未开启时零输出**，可安全常驻模板。

**模板**（两行诊断指令可常驻模板尾部，生产环境零输出）：

```html
<div class="page">Hello {$name}</div>
<!--{debug-info vars}-->
<!--{debug-bar full}-->
```

**数据与渲染**：

```php
require_once 'plugins/debug-info.php';
require_once 'plugins/debug-bar.php'; // 按需引入（不在 builtin 自动加载链）

$GLOBALS['siteConf']['tpl_debug'] = true;      // 总门禁：调试指令的唯一开关
$GLOBALS['siteConf']['tpl_debug_full'] = true; // 能力门控：debug-bar 的变量快照段
$GLOBALS['name'] = 'Zandy';
$GLOBALS['password'] = 'hunter2';  // 敏感键（黑名单子串匹配）
$GLOBALS['api_key'] = 'sk-123';

$html = Zandy_Template::outString('page.htm', $tplDir, $cacheDir);
```

**输出要点**（实测）：

- `tpl_debug` 未开启：两条指令**零输出**（fail-closed），页面只剩业务内容；
- `debug-info vars`：输出「🔍 模板调试信息（运行时）」文本块——模板文件/目录/缓存目录、当前时间、PHP 版本、内存（峰值）+ 变量快照；时间/内存/变量为**运行时求值**，缓存命中后仍是实时值；
- 敏感键掩码：变量名命中黑名单（`password` / `passwd` / `pwd` / `secret` / `token` / `key` / `api_key`，子串匹配）时输出 `***隐藏***`，原文不出现；
- `debug-bar`：页面底部固定悬浮栏（无 JS，`details`/`summary` 折叠），分段展示引擎 / 请求（耗时、内存）/ 模板（tplDir、cacheDir）/ 弃用通知；与 `fragment-cache` 插件同开时自动追加「片段缓存」段（命中/未命中/命中率/热点键）；
- `debug-bar full` 的变量快照段需要 `tpl_debug_full=true`；未开启时显示「变量快照降级隐藏」提示；
- 参数形态：`debug-info`（基础）/ `debug-info vars`（+变量快照）/ `debug-info stack`（+调用堆栈）；`debug-bar`（基础）/ `debug-bar vars|full`（+变量快照段）；
- 生产环境最佳实践：保持 `tpl_debug` 关闭（指令常驻模板也不会有任何输出）。

## 更多信息

- [语法参考](syntax.md) — 全部语法语义与边界
- [使用指南](usage.md) — 安装、配置、变量传递方式
- [性能优化指南](performance.md) — 编译缓存与渲染调优
- [插件开发指南](../plugins/README.md) — 指令/过滤器扩展点
- [示例代码](../examples/README.md) — 可运行示例清单
