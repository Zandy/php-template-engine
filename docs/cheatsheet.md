# 语法速查表（Cheatsheet）

一页速查全部模板语法。完整语义与边界见 syntax.md / api.md。

## 定界符与输出

| 语法 | 说明 |
|---|---|
| `{$var}` | 变量输出（原生 PHP 表达式；开启默认转义时自动转义） |
| `{$var\|escape}` / `{$var\|raw}` | 手动转义 / 逐输出豁免转义 |
| `{$var\|upper\|truncate:10}` | 过滤器链（29 内置 + registerFunction 扩展） |
| `{$var\|json}` | 数据转 JSON（HEX 全套，防 `</script>` 逃逸，可入 JS 上下文） |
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

- 循环元数据：`$_zte_loop->index/iteration/first/last/even/odd/remaining/length`
- 嵌套访问父循环：`$_zte_loop->parent->index`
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
| `<!--{include page.htm}-->` / `<!--{include_once …}-->` | 包含（引号可选，v1.17） |
| `<!--{template "t.htm" with=["k"=>v] only}-->` | 带参包含/隔离模式 |
| `<!--{macro name="f" a=""}-->…<!--{/macro}-->` | 宏（plugins/macros.php） |
| `<!--{fragment cache="key" …}-->…<!--{/fragment}-->` | 片段缓存 |
| `<!--{component name="c.htm" k="v"}-->…<!--{slot name="x"}-->…<!--{/slot}--><!--{/component}-->` | 组件与槽（plugins/component.php；embed 同义） |

## 原生能力

- `<!--{php …}-->` / `<!--{echo 表达式}-->`：PHP 代码块/echo
- `<!--{literal}-->…<!--{/literal}-->`：字面块（引擎语法不解析）
- 行首 ``` / ~~~ 代码栅栏：展示上下文——栅栏内指令逐字输出（不执行、不诊断）
- 表达式 = 原生 PHP（三元/函数调用/位运算/`??` 全可用）

## CLI

```bash
php scripts/precompile.php <tplDir> <cacheDir>   # 部署期预热
php scripts/validate.php <tplDir>                # 语法校验
php scripts/watch.php <tplDir> <cacheDir>        # 开发监视（v1.17）
php scripts/benchmark.php [sizeKB]               # 性能基准
```

## 安全

- API：`Zandy_Template::validate($tpl)` / `validateDetailed($tpl)`（ZPTE100-107 规范码，历史码 ZTE1xx 由 legacy_code 过渡）
- 开发期校验默认开启；`setValidationEnabled(false)` 关闭
