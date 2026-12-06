<?php
/**
 * 模板预编译 CLI（v1.11.0，C）
 *
 * 部署期预热全部模板缓存——首请求零编译延迟（生产发布流程的标配步骤）。
 *
 * 用法：
 *   php scripts/precompile.php <模板目录> <缓存目录>
 *
 * 行为：
 *   - 递归扫描模板目录下全部 .htm/.html 文件（含子目录，相对路径作模板名）
 *   - 逐个调用 outCache 编译（已新鲜者缓存命中跳过）
 *   - 继承/宏/片段缓存等插件语法需插件已加载（自动尝试 plugins/builtin.php）
 *   - 输出逐文件结果 + 汇总；任一失败退出码 1
 *
 * @author Zandy
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "本脚本仅允许 CLI 运行\n");
    exit(1);
}

$tplDir = isset($argv[1]) ? rtrim($argv[1], '/') . '/' : '';
$cacheDir = isset($argv[2]) ? rtrim($argv[2], '/') . '/' : '';
if ($tplDir === '' || $cacheDir === '' || !is_dir($tplDir)) {
    fwrite(STDERR, "用法: php scripts/precompile.php <模板目录> <缓存目录>\n");
    exit(1);
}

require_once dirname(__DIR__) . '/Template.php';
// 插件语法（继承/宏/片段缓存等）需要插件已加载：builtin 聚合（引擎内置
// 指令与常用过滤器）+ builtin 之外的扩展插件（pagination/asset/seo 等）——
// 预编译渲染校验需覆盖用户模板可能用到的全部官方过滤器注册
$builtinPlugins = dirname(__DIR__) . '/plugins/builtin.php';
if (is_file($builtinPlugins)) {
    require_once $builtinPlugins;
}
foreach (glob(dirname(__DIR__) . '/plugins/*.php') as $pf) {
    if (basename($pf) !== 'builtin.php') {
        require_once $pf;
    }
}

Zandy_Template::setSiteConf(array(
    'tplDir' => $tplDir,
    'tplBaseDir' => dirname(rtrim($tplDir, '/')),
    'tplCacheBaseDir' => $cacheDir,
));
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}

// 递归收集模板文件（相对路径作模板名，正斜杠分隔）
$files = array();
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tplDir, FilesystemIterator::SKIP_DOTS));
foreach ($rii as $file) {
    if ($file->isFile() && preg_match('/\.html?$/i', $file->getFilename())) {
        $rel = substr($file->getPathname(), strlen($tplDir));
        $files[] = str_replace(DIRECTORY_SEPARATOR, '/', $rel);
    }
}
sort($files);

if (empty($files)) {
    echo "未找到模板文件（{$tplDir}）\n";
    exit(0);
}

$ok = 0;
$fail = 0;
foreach ($files as $name) {
    try {
        $result = Zandy_Template::outCache($name, $tplDir, $cacheDir);
        if ($result) {
            $ok++;
            echo "✓ {$name}\n";
        } else {
            $fail++;
            echo "✗ {$name}（编译失败）\n";
        }
    } catch (Throwable $e) {
        $fail++;
        echo "✗ {$name}（" . $e->getMessage() . "）\n";
    } catch (Exception $e) {
        $fail++;
        echo "✗ {$name}（" . $e->getMessage() . "）\n";
    }
}

echo "\n预编译完成：{$ok} 成功 / {$fail} 失败（共 " . count($files) . " 个模板）\n";
exit($fail > 0 ? 1 : 0);
