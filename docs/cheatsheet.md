# 语法速查表（Cheatsheet）

一页速查全部模板语法。完整语义与边界见 syntax.md / api.md。

## 定界符与输出

| 语法 | 说明 |
|---|---|
| `{$var}` | 变量输出（原生 PHP 表达式；开启默认转义时自动转义） |
| `{$var\|escape}` / `{$var\|raw}` | 手动转义 / 逐输出豁免转义 |
| `{$var\|upper\|truncate:10}` | 过滤器链（29 内置 + registerFunction 扩展） |
| `{$var\|json}` | 数据转 JSON（HEX 全套，防 `</script>` 逃逸，可入 JS 上下文） |
| `{$rows\|column:'name'}` / `{$rows\|map:fn($r) => $r['n']}` / `{$rows\|filter:fn($r) => $r['s'] > 60}` / `{$nums\|reduce:fn($c, $x) => $c + $x, 0}` / `{$rows\|sort:fn($a, $b) => $a['id'] <=> $b['id']}` | 集合管道过滤器（v1.19）：列抽取 / 映射 / 过滤 / 归约 / 排序——参数即 PHP 表达式（箭头函数 PHP 7.4+、函数名字符串 5.6 兼容），可接过滤器链 |
| `{\|func}` / `{\|func:参数}` / `{\|func(参数)}` | 函数输出（v1.19）：PHP 函数/静态方法返回值直出；`{\|Class::method:'x'}` 支持命名空间 |
| `{\|func\|upper\|truncate:10}` | 函数输出 + 过滤器链（与 `{$var\|过滤器}` 同构）；安全与 `{echo}` 同级，沙箱下须白名单 |
| `{'PHP_VERSION'\|constant}` | 常量输出过滤器（v1.19）：已定义字面量编译期内联，否则运行时 constant() |
| `{time}` / `{now}` / `{date "格式"}` / `{CONST_NAME}` | v1.19 起弃用——改 `{\|time}` / `{\|date:'Y-m-d H:i:s'}` / `{\|date:'格式'}` / `{\|constant:'NAME'}` |
| `[%* 注释 *%]` | 模板注释（不出现在产物；跟随定界符适配） |
| `<!--{set $v = 表达式}-->` | 变量赋值 |

## 条件与循环

```html
<!--{if 条件}-->…<!--{elseif 条件}-->…<!--{else}-->…<!--{/if}-->
<!--{loop $arr AS $v}-->…<!--{loop-else}-->…<!--{/loop}-->
<!--{foreach $arr AS $k => $v}-->…<!--{foreach-else}-->…<!--{/foreach}-->
<!--{for $i = 0; $i < 10; $i++}-->…<!--{for-else}-->…<!--{/for}-->   for-else = 空态分支（零次迭代时执行，与上两者统一，v1.19）
```

- 循环元数据：`$_zpte_loop->index/iteration/first/last/even/odd/remaining/length`
- 嵌套访问父循环：`$_zpte_loop->parent->index`
- 循环体内 `break` / `continue`（提前跳出不属于空态，不走 else 体）

## is 测试语法（可组合进任意表达式位置）

```
$v is empty / is not empty / is null / is array / is int / is string
is bool / is float / is numeric / is object / is callable / is scalar
$o > 1 and $v is empty      （比较在前 ✓ v1.17）
($v is empty)               （括号包裹 ✓ v1.17）
$a is array and is not empty （链式省略主语）
```

## switch

```html
<!--{switch $x}-->
<!--{case 1}-->…<!--{break-case 1}-->
<!--{default}-->…<!--{/switch}-->
```

## 转义上下文

```html
<!--{autoescape js}-->…<!--{/autoescape}-->   <!-- js/url/css/html -->
```

- 全局默认转义：`setDefaultEscape('html')`（v1.17，详见 security.md）

## i18n

```html
<!--{trans key="greet" name="$name" count="$n"}-->…<!--{/trans}-->
<!--{trans key="apples" locale="ru" count="$n" one="…" few="…" many="…" other="…"}-->…<!--{/trans}-->
{$count, plural, =0 {暂无} one {1 条} other {# 条}}   ICU 复数块（#=count；locale=siteConf tpl_default_locale）
{$gender, select, male {先生} female {女士} other {保密}}  ICU 选择块（精确词匹配+other 兜底）
{$w|plural}   英文词形复数过滤器（items/boxes/babies/people…）
```

## 组织结构

| 语法 | 说明 |
|---|---|
| `<!--{extends expr}-->` + `<!--{block name}-->` | 模板继承（parent/append/prepend，多层） |
| `<!--{template page.zpte.htm}-->` / `<!--{template "t.zpte.htm" with=["k"=>v] only}-->` | 模板包含 / 带参包含 / 隔离模式 |
| `<!--{include helper.php}-->` / `<!--{include_once …}-->` | PHP 文件包含（引号可选，v1.17；按 PHP 语义执行，非模板） |
| `<!--{macro name="f" a=""}-->…<!--{/macro}-->` | 宏（plugins/macros.php） |
| `<!--{props title="默认" count:int="0" kind:required}-->` | 组件属性契约（plugins/component.php：默认值 / 类型 / 必填校验；int/float/bool 支持 k="v" 字面量强转，array/object 须用 with 传参） |
| `<!--{component name="c.zpte.htm" cache="3600" cache-key="k" cache-tags="t"}-->` | 组件级输出缓存（纯静态组件体；改骨架/attrs/配置自动失效；支持标签清理与 PSR-16） |
| `<!--{component name="slow.zpte.htm" defer}-->` | 流式延迟组件（plugins/component-defer.php；defer="append/script/event/esi"，配合 `Zpte::stream()` / `Zpte::outStream()`） |
| `<!--{cache key="k" time="3600" …}-->…<!--{/cache}-->` | 片段缓存（plugins/fragment-cache.php，随 builtin 加载） |
| `<!--{component name="c.zpte.htm" k="v" with=["k"=>$v]}-->…<!--{slot name="x"}-->…<!--{/slot}--><!--{/component}-->` | 组件与槽（plugins/component.php；embed 同义，支持 with 表达式传参，骨架与消费方均可直接使用 block 标记，注入内容支持 parent 引用骨架默认内容） |

## 原生能力

- `<!--{php}-->…<!--{/php}-->` / `{echo 表达式}`：PHP 代码块 / 表达式直出（PHP 能力语法——模板来源须可信；沙箱开启即拒绝 `php` 块）
- `<!--{literal}-->…<!--{/literal}-->`：字面块（引擎语法不解析；需要字面输出 `{|` 时用它包裹）
- 行首 ``` / ~~~ 代码栅栏：展示上下文——栅栏内指令逐字输出（不执行、不诊断）
- 表达式 = 原生 PHP（三元/函数调用/位运算/`??` 全可用）

## CLI

```bash
php scripts/precompile.php <tplDir> <cacheDir>   # 部署期预热
php scripts/validate.php <tplDir>                # 语法校验
php scripts/validate.php <tplDir> --audit [--json]   # 未转义输出点审计（v1.19，信息性，退出码不受其影响）
php scripts/watch.php <tplDir> <cacheDir>        # 开发监视（v1.17）
php scripts/dev-server.php --tpl-dir <dir> --doc-root <dir>   # 开发服务器 + 热刷新（v1.18）
php scripts/map.php --tpl-dir <dir> [--orphans]  # 模板使用图谱（v1.18）
php scripts/check-versions.php [--strict]        # 版本矩阵核对（发版门禁，v1.18）
php scripts/benchmark.php [sizeKB]               # 性能基准
```

## 安全

- API：`Zpte::validate($tpl)` / `validateDetailed($tpl)`（ZPTE100-107 / ZPTE110 规范码）
- 转义审计：`--audit` 对 `{$…}` 输出点三分类（escaped / raw / unannotated）；API `audit()` 另覆盖 `{echo}` / `{|…}` 直出面（详见 security.md）
- 沙箱：`tpl_sandbox` + `tpl_sandbox_policy` 白名单——`{|…}` 在沙箱下 fail-closed；布尔沙箱不限制函数调用，不可信模板必须配策略
- 弃用通道：`{time}` / `{now}` / `{date …}` / `{CONST}` 编译期触发 `E_USER_DEPRECATED` 并计入 `getDeprecations()`（同键每进程一次）
- 开发期校验默认开启；`setValidationEnabled(false)` 关闭
