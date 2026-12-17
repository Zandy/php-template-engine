# Zpte 性能优化指南

> [English](performance.en.md) | 中文

> 本文档提供 Zpte 模板引擎的性能优化建议和最佳实践。

## 目录

1. [性能特性](#性能特性)
2. [缓存机制](#缓存机制)
3. [编译优化](#编译优化)
4. [运行时优化](#运行时优化)
5. [内存优化](#内存优化)
6. [性能测试](#性能测试)

---

## 性能特性

Zpte 是一个**编译型模板引擎**，具有以下性能特性：

- ✅ **编译时解析**：模板在首次使用时编译为 PHP 代码，后续直接执行 PHP
- ✅ **零运行时开销**：编译后的代码是纯 PHP，性能接近原生 PHP
- ✅ **智能缓存**：自动检测模板文件修改，只在必要时重新编译
- ✅ **高效字符串处理**：产物静态块四形态可选（`tpl_product_syntax`，v1.19.0；**v1.20.0 起默认 quote**——产物 -32%/编译 2.1×）——heredoc（历史产物形态，可选保留）/ nowdoc（字面形态）/ quote（单引号 echo 合并）/ native（内联 HTML + PHP 岛）；四形态渲染输出逐字节一致；**稳态（opcache 开启）四形态持平**（v1.20.3 发布级复测 200KB text-page 0.06–0.08ms），**opcache 关闭或部署后 2s 保护窗仍有形态差异**：quote 0.46 / heredoc 0.84–0.92 / nowdoc 0.65–0.67 / native 0.35–0.39ms（CLI 行 native 较 heredoc -54%/-62%；FPM-prot2 的 native 0.72 为离群值；v1.19.0 快照同向），见 0.0c 节与[基准仓](https://github.com/Zandy/php-template-engine-bench)

**性能对比**：
- 编译型模板引擎（Zpte）：接近原生 PHP 性能
- 解释型模板引擎：运行时解析，性能较低

---

## 缓存机制

### 缓存工作原理

1. **首次编译**：模板文件 → 解析 → PHP 代码 → 缓存文件
2. **后续使用**：检查模板文件修改时间 → 使用缓存（如果未修改）
3. **强制刷新**：设置 `$forceRefreshCache = true` 强制重新编译

### 缓存使用建议

```php
// ✅ 推荐：充分利用缓存
// 首次编译（较慢，约 30-50ms）
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);

// 后续使用（很快，约 0.5-2ms，性能提升 90%+）
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);

// 模板修改后，强制刷新（开发环境）
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, true);
```

### 缓存目录优化

```php
// ✅ 推荐：使用独立的缓存目录
$cacheDir = '/path/to/cache/';

// 建议：
// 1. 使用 SSD 存储（提升 I/O 性能）
// 2. 定期清理旧缓存（建议在部署时执行）
// 3. 设置适当的文件权限（避免权限问题）

// 清理旧缓存示例
function cleanOldCache($cacheDir, $maxAge = 3600) {
    $files = glob($cacheDir . '**/*.php');
    foreach ($files as $file) {
        if (time() - filemtime($file) > $maxAge) {
            unlink($file);
        }
    }
}
```

---

## 编译优化

### 0. 部署期预编译（v1.11.0，生产发布标配）

`scripts/precompile.php` 在部署期递归预编译全部模板——首请求零编译延迟：

```bash
php scripts/precompile.php <模板目录> <缓存目录>
# 输出逐文件结果 + 汇总；任一失败退出码 1（可接入发布流水线闸门）
```

递归扫描含子目录，相对路径作模板名；继承/宏/片段缓存等插件语法
自动可用（内置加载 plugins/builtin.php）。已新鲜的缓存自动跳过
（增量预热）。

### 0.0b 流式编译与校验开关（v1.16.0）

v1.16.0 起编译走 **流式词法**（token 生成器，不物化 token 数组）——编译内存
峰值实测从模板大小的 **24.5× 降至 16.4×**（590KB 模板省约 3MB）。

结构校验（`setValidationEnabled`，默认**开启**）自 v1.17.0 起采用
**诊断单遍融合**：结构检查直接内联编译循环，词法只走一遍——校验的
额外成本从 v1.16.0 的约 29%~35% 降至实测 **15%~21%**（400KB 模板
编译中位 9.4ms→7.4ms）。**生产环境一般无需再关闭校验**（错误消息
质量与拦截能力保持完整）；仍有极致性能诉求时：

```php
Zpte::setValidationEnabled(false);
```

关闭后跳过结构校验（时间再省 15%~21%），代价是结构错误不再编译期
拦截（非法产物运行期才暴露）——仅建议模板已充分验证的部署使用。

### 0.0c 渲染热路径优化（v1.19.0）

编译产物缓存命中后的每次渲染（`outString` / `outCache` → include）只剩一条
**守护链**：路径解析 → 新鲜度判定 → 目录树确认 → 产物 include。v1.19.0 对
这条链做了两项进程内优化，**语义不变、零配置**：

- **目录存在性 memo**：`mkdir()` 对已确认存在的目录在进程内直接返回，热路径
  每次渲染省去 3-4 次 `stat`（原 4-5 次）；目录被外部删除（清缓存 / 部署
  窗口）时经 `is_dir` 复检自动失效并重建目录树——**失效自愈**，无需重启进程
- **同秒平局复核 memo**：模板编译后**同一秒内**的后续渲染，模板与产物 mtime
  相等，会落入新鲜度「平局」分支做读产物头 + `md5_file` 复核（~19µs/次）。
  现在复核通过后按「产物路径 + 产物/模板 mtime + 模板大小」在进程内记忆——
  mtime 变化、大小变化、进程重启均重新验证（保守方向不变）；另有 3 处
  `is_file` + `filemtime` 双 stat 合并为单次 `@filemtime`

开发机实测（1KB 模板，进程内 3000 次均值）：

| 环节 | 优化前 | 优化后 |
|---|---|---|
| 新鲜度判定（守护链内段） | 21.88µs | 2.46µs（-89%） |
| 守护链全段 `outCache` | 36µs | 15.7µs |
| `outString` 全流（守护链 + 产物执行） | 50.78µs | 31.75µs（**-37.5%**） |

> 节省量约 19~23µs/次，是守护链上的**常量**——模板越轻、产物执行越快，
> 相对占比越高；重模板（大循环 / 多层 include）的相对收益相应下降（文档
> 对齐复核：520B 循环模板 ×3000 次同机实测 78.5 → 55.6µs，-29%）。
>
> 两项 memo 都是**进程内**状态，不写盘、不跨进程：长驻进程（PHP-FPM /
> Swoole / RoadRunner）稳定获得收益；每请求全新进程的 CGI 形态 memo 随
> 进程重建，收益限于单请求内的多次渲染。`forceRefreshCache` 仍是无条件
> 重编译，不受 memo 影响。

**循环产物按需生成（P3 + for 裸形态）**：`foreach` / `for` 循环的
had 迭代标志、源物化与守卫簿记的**唯一消费者是 else 空态判定**——
编译期预扫描配对块（按嵌套深度归属），无 `foreach-else` / `for-else`
的循环直接发裸形态（PHP 原生 `foreach` 本就支持数组与 Traversable），
产物体积与运行时簿记双降。实测 200KB text-page 编译 1.57 → 0.86ms
（-45%）；渲染输出零变化（LoopWrapperSlimTest / 金样 32 例锁定）。

**产物语法四形态**（`tpl_product_syntax`）：静态文本发射形态
`quote`（**v1.20.0 起默认**——纯 PHP 产物零模式切换）/ `heredoc`（历史逐字节一致，可选）/ `nowdoc`（`echo <<<'EOB'` 字面形态，静态文本零转义）/ `native`（PHP 原生内联 HTML + `<?php ?>` 岛）——四形态渲染
输出逐字节一致。**稳态（opcache 开启，>99.9% 生产时间）四形态持平**：
v1.20.3 发布级复测 200KB text-page 渲染 0.06–0.08ms（12-09 v1.20.0 同为
0.06/0.06/0.07/0.07）。**opcache 关闭或部署后 2s 保护窗存在形态差异**（CLI 200KB text-page）：
opcache-off quote 0.46 / heredoc 0.84 / nowdoc 0.67 / native 0.39ms
（native -54%）；prot2 quote 0.46 / heredoc 0.92 / nowdoc 0.65 / native
0.35ms（-62%）；FPM 同向（prot2 的 native 0.72 为离群值）。与 v1.19.0
快照同向（0.87 / 0.66 / 0.46 / 0.40 与 0.91 / 0.66 / 0.42 / 0.38）；该差异
仅在无 opcache 或部署后编译缓存失效的窗口出现，稳态循环/数据主导场景
同样持平。
注意：12-09 v1.20.0 测量的环境矩阵（0.14–0.19，环境间无区分）与其自身
headline 矛盾，属失效测量，不应引用。开关值纳入缓存键签名，切换自动失效
重编译。（数据：[基准仓](https://github.com/Zandy/php-template-engine-bench)
[`results/2026-12-11-macos-php8.6-v1.20.3.md`](https://github.com/Zandy/php-template-engine-bench/blob/main/results/2026-12-11-macos-php8.6-v1.20.3.md)
环境矩阵与
[`results/2026-12-06-macos-php8.6.md`](https://github.com/Zandy/php-template-engine-bench/blob/main/results/2026-12-06-macos-php8.6.md) 历史快照）

### 0.1 并发编译锁（内建）

同一缓存文件的并发编译经锁文件串行化——高并发下多请求同时命中
未编译模板时，仅一个请求执行编译，其余等待后复用产物，避免
重复编译与产物写竞争。无需配置。

### 1. 模板文件大小

```php
// ✅ 推荐：将大模板拆分为多个小模板
// 大模板（不推荐）
// template.zpte.htm (5000+ 行)

// 小模板（推荐）
// header.zpte.htm
// content.zpte.htm
// footer.zpte.htm

// 使用模板包含
<!--{template header.zpte.htm}-->
<!--{template content.zpte.htm}-->
<!--{template footer.zpte.htm}-->
```

**原因**：
- 小模板编译更快
- 便于维护和复用
- 可以独立缓存

### 2. 减少正则表达式复杂度

```php
// ✅ 推荐：使用简单的模板语法
{$var}                    // 简单变量
{$array['key']}           // 数组访问

// ⚠️ 避免：过度复杂的表达式
{echo complex_function_call($var1, $var2, $var3)}  // 复杂表达式会增加解析时间
```

### 3. 模板注释

```php
// ✅ 推荐：使用模板注释（编译时移除，不影响性能）
<!--{* 这是注释，编译后会被移除 *}-->

// ❌ 不推荐：使用 HTML 注释（会增加输出内容）
<!-- 这是 HTML 注释，会输出到页面 -->
```

---

## 运行时优化

### 1. 变量传递优化

```php
// ✅ 推荐：只传递需要的变量
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,      // 只传递模板需要的变量
    'data' => $data
]);

// ❌ 不推荐：传递大量不需要的变量
$html = Zpte::outString('template.zpte.htm', $tplDir, $cacheDir, false, [
    'user' => $user,
    'data' => $data,
    'unused1' => $large_array,  // 模板不需要，浪费内存
    'unused2' => $large_object
]);
```

### 2. 循环优化

```php
// ✅ 推荐：在循环中避免复杂计算
<!--{loop $items as $item}-->
    {$item['name']}  <!-- 直接访问，性能好 -->
<!--{/loop}-->

// ⚠️ 避免：在循环中进行复杂计算
<!--{loop $items as $item}-->
    {echo complex_function($item)}  <!-- 每次循环都执行，性能差 -->
<!--{/loop}-->

// ✅ 推荐：在循环外预处理数据
<?php
$processed_items = array_map(function($item) {
    return complex_function($item);
}, $items);
?>
<!--{loop $processed_items as $item}-->
    {$item}
<!--{/loop}-->
```

### 3. 条件判断优化

```php
// ✅ 推荐：使用简单的条件判断
<!--{if $status == 'active'}-->
    激活
<!--{/if}-->

// ⚠️ 避免：复杂的条件判断
<!--{if complex_function($var1, $var2) && another_function($var3)}-->
    内容
<!--{/if}-->
```

---

## 内存优化

### 1. 大数组处理

```php
// ✅ 推荐：分批处理大数组
$large_array = [/* 10000+ 项 */];

// 分批处理
$chunk_size = 100;
for ($i = 0; $i < count($large_array); $i += $chunk_size) {
    $chunk = array_slice($large_array, $i, $chunk_size);
    $html = Zpte::outString('list.zpte.htm', $tplDir, $cacheDir, false, [
        'items' => $chunk
    ]);
    echo $html;
}

// ❌ 不推荐：一次性处理大数组
$html = Zpte::outString('list.zpte.htm', $tplDir, $cacheDir, false, [
    'items' => $large_array  // 可能导致内存溢出
]);
```

### 2. 输出缓冲优化

```php
// ✅ 推荐：使用输出缓冲控制内存
ob_start();
Zpte::includeTemplate('template.zpte.htm', $tplDir, $cacheDir);
$html = ob_get_clean();

// 对于大模板，可以设置输出缓冲大小
ini_set('output_buffering', '4096');
```

---

## 性能测试

### 基准测试示例

```php
// 测试编译性能
$start = microtime(true);
Zpte::outCache('template.zpte.htm', $tplDir, $cacheDir, true);
$compile_time = (microtime(true) - $start) * 1000;  // 毫秒

// 测试运行时性能
$iterations = 100;
$start = microtime(true);
for ($i = 0; $i < $iterations; $i++) {
    Zpte::outString('template.zpte.htm', $tplDir, $cacheDir);
}
$runtime_time = ((microtime(true) - $start) / $iterations) * 1000;  // 毫秒/次

echo "编译时间: {$compile_time}ms\n";
echo "运行时间: {$runtime_time}ms/次\n";
```

### 性能指标参考

- **编译时间**：< 50ms（中等模板，< 1000 行）
- **运行时间**：< 2ms/次（使用缓存）
- **缓存命中渲染（进程内微基准）**：约 32µs/次（1KB 模板，v1.19.0 开发机实测——含守护链与产物 include，见「渲染热路径优化」）
- **内存使用**：< 10MB（中等模板）

---

## 总结

1. **充分利用缓存**：避免重复编译，性能提升 90%+
2. **拆分大模板**：将大模板拆分为多个小模板，提升编译速度
3. **优化变量传递**：只传递需要的变量，减少内存使用
4. **循环优化**：避免在循环中进行复杂计算
5. **定期清理缓存**：保持缓存目录整洁，提升 I/O 性能
6. **渲染热路径**：缓存命中后的守护链已做进程内 memo（v1.19.0）——长驻进程（PHP-FPM / Swoole）稳定受益，无需配置

更多详细信息，请参考：
- [使用指南](usage.md)
- [API 参考](api.md)
- [性能基准仓（php-template-engine-bench）](https://github.com/Zandy/php-template-engine-bench)：跨引擎对比场景、环境矩阵与发布级实测结果
