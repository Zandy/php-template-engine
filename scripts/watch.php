<?php
/**
 * 模板开发监视 CLI（v1.17.0，D1）
 *
 * 轮询监视模板目录变更，自动重编译受影响模板——开发期免手动
 * forceRefreshCache/清缓存（与 precompile.php 同族：watch = 常驻，
 * precompile = 一次性）。
 *
 * 用法：
 *   php scripts/watch.php <模板目录> <缓存目录> [轮询秒数，默认 1]
 *
 * 行为：
 *   - 递归快照模板目录（相对路径 → mtime），与上次快照 diff
 *   - 新增/修改：forceRefreshCache 重编译；删除：连带清缓存产物
 *     （缓存产物键与模板相对路径同构，按前缀匹配移除）
 *   - 轮询间隔默认 1 秒；Ctrl-C 退出；无第三方依赖（inotify 不可用
 *     时的 portable 形态，PHP 5.6+）
 *
 * @author Zandy
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "本脚本仅允许 CLI 运行\n");
    exit(1);
}

$tplDir = isset($argv[1]) ? rtrim($argv[1], '/') . '/' : '';
$cacheDir = isset($argv[2]) ? rtrim($argv[2], '/') . '/' : '';
$interval = isset($argv[3]) ? max(1, (int)$argv[3]) : 1;
if ($tplDir === '/' || $cacheDir === '/' || !is_dir($tplDir) || !is_dir($cacheDir)) {
    fwrite(STDERR, "用法: php scripts/watch.php <模板目录> <缓存目录> [轮询秒数]\n");
    exit(1);
}

// 引擎与内置插件加载（precompile 同款约定）
require_once dirname(__DIR__) . '/Template.php';
if (is_file(dirname(__DIR__) . '/plugins/builtin.php')) {
    require_once dirname(__DIR__) . '/plugins/builtin.php';
}
// siteConf（outCache 路径校验需要 tplBaseDir/tplDir/tplCacheBaseDir 全套）——走引擎写访问器
Zpte::setSiteConf(array(
    'tplDir' => $tplDir,
    'tplBaseDir' => dirname(rtrim($tplDir, '/')) . '/',
    'tplCacheBaseDir' => $cacheDir,
));

/** 递归扫描模板目录：相对路径 => mtime（含 size 双因子，防同秒改动漏检） */
function watchSnapshot($dir, $base)
{
    $out = array();
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $f) {
        if (!$f->isFile() || !preg_match('/\.(?:html?|zpte)$/i', $f->getFilename())) {
            continue;
        }
        $rel = ltrim(substr($f->getPathname(), strlen($base)), '/\\');
        $out[$rel] = $f->getMTime() . ':' . $f->getSize();
    }
    return $out;
}

echo "[watch] 模板目录: $tplDir\n[watch] 缓存目录: $cacheDir\n[watch] 轮询: {$interval}s（Ctrl-C 退出）\n";

$last = watchSnapshot($tplDir, $tplDir);
echo "[watch] 初始快照: " . count($last) . " 个模板\n";

while (true) {
    sleep($interval);
    $now = watchSnapshot($tplDir, $tplDir);

    // 变更/新增：强制重编译
    foreach ($now as $rel => $sig) {
        if (!isset($last[$rel]) || $last[$rel] !== $sig) {
            $t0 = microtime(true);
            try {
                Zpte::outCache($rel, $tplDir, $cacheDir, true);
                printf("[watch] 重编译 %s（%.1fms）\n", $rel, (microtime(true) - $t0) * 1000);
            } catch (Exception $e) {
                // PHP 5.6 无 Throwable，ZpteError 继承 Exception，须先捕获
                printf("[watch] 编译失败 %s: %s\n", $rel, mb_substr($e->getMessage(), 0, 80));
            } catch (Throwable $e) {
                printf("[watch] 编译失败 %s: %s\n", $rel, mb_substr($e->getMessage(), 0, 80));
            }
        }
    }

    // 删除：连带清缓存产物（产物键以模板相对路径为前缀）
    foreach ($last as $rel => $sig) {
        if (!isset($now[$rel])) {
            $count = 0;
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $f) {
                if ($f->isFile() && strpos($f->getFilename(), $rel) !== false) {
                    @unlink($f->getPathname());
                    $count++;
                }
            }
            echo "[watch] 清缓存 {$rel}（移除 {$count} 个产物）\n";
        }
    }

    $last = $now;
}
