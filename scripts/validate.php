<?php
/**
 * 模板结构诊断 CLI（v1.14.0）
 *
 * 批量检查模板目录的结构错误——CI 闸门：任一模板有结构错误时退出码 1。
 * 复用 Zandy_Template::validateDetailed()（错误码/行号/建议/片段）。
 *
 * 用法：
 *   php scripts/validate.php <模板目录> [--json] [--quiet]
 *
 *   --json    输出 JSON 数组（CI/工具消费）
 *   --quiet   仅输出有问题的模板
 *
 * 退出码：0 = 全部通过；1 = 存在结构错误；2 = 用法/环境错误
 *
 * @author Zandy
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "本脚本仅允许 CLI 运行\n");
    exit(2);
}

$args = array_slice($argv, 1);
$dir = isset($args[0]) && substr($args[0], 0, 2) !== '--' ? $args[0] : '';
$jsonMode = in_array('--json', $args, true);
$quiet = in_array('--quiet', $args, true);

if ($dir === '' || !is_dir($dir)) {
    fwrite(STDERR, "用法: php scripts/validate.php <模板目录> [--json] [--quiet]\n");
    exit(2);
}

require_once dirname(__DIR__) . '/Template.php';

$tplDir = rtrim($dir, '/') . '/';

// 递归收集模板文件（相对路径作模板名）
$files = array();
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tplDir, FilesystemIterator::SKIP_DOTS));
foreach ($rii as $file) {
    if ($file->isFile() && preg_match('/\.html?$/i', $file->getFilename())) {
        $files[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($tplDir)));
    }
}
sort($files);

$results = array(); // array('file' => ..., 'diagnostics' => array(...))
$errorFiles = 0;
$errorCount = 0;

foreach ($files as $name) {
    $src = file_get_contents($tplDir . $name);
    if ($src === false) {
        continue;
    }
    $diags = Zandy_Template::validateDetailed($src);
    if (!empty($diags)) {
        $errorFiles++;
        $errorCount += count($diags);
        $results[] = array('file' => $name, 'diagnostics' => $diags);
    } elseif (!$quiet) {
        $results[] = array('file' => $name, 'diagnostics' => array());
    }
}

if ($jsonMode) {
    echo json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} else {
    foreach ($results as $r) {
        if (empty($r['diagnostics'])) {
            echo "✓ {$r['file']}\n";
            continue;
        }
        echo "✗ {$r['file']}\n";
        foreach ($r['diagnostics'] as $d) {
            echo "  [{$d['code']}] 第 {$d['line']} 行：{$d['message']}\n";
            echo "    建议：{$d['suggestion']}\n";
            if ($d['snippet'] !== '') {
                echo "    片段：{$d['snippet']}\n";
            }
        }
    }
    echo "\n检查完成：", count($files), " 个模板，", $errorFiles, " 个有结构错误（", $errorCount, " 处）\n";
}

exit($errorFiles > 0 ? 1 : 0);
