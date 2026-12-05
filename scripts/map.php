<?php
/**
 * 模板使用图谱 CLI（scripts/map.php）
 *
 * 扫描 tplDir 全部模板的 include/include_once/template/extends 引用，
 * 产出使用图谱：每模板被引用数 / 孤儿模板（无任何入边）/ 入口模板 /
 * 指令使用频次。路径解析口径与引擎一致（tplDir 相对 + 自动补 .htm +
 * realpath 越界拒绝）。
 *
 * 用法：
 *   php scripts/map.php --tpl-dir <模板根目录>                 # 文本摘要
 *   php scripts/map.php --tpl-dir <dir> --format=json          # 机器可读
 *   php scripts/map.php --tpl-dir <dir> --format=dot           # Graphviz digraph
 *   php scripts/map.php --tpl-dir <dir> --orphans              # 只列孤儿
 *
 * 退出码：0 = 正常；2 = 参数/环境错误。
 */

if (!function_exists('zpte_map_scan_dir')) {
    /**
     * 扫描模板目录：每文件的路径引用边 + 指令频次
     *
     * @param string $tplDir 模板根目录
     * @return array {files: path=>path, edges: {from,to}[], freq: {name:int}}
     */
    function zpte_map_scan_dir($tplDir)
    {
        $tplDir = rtrim((string)$tplDir, '/\\');
        $result = array('files' => array(), 'edges' => array(), 'freq' => array());
        if ($tplDir === '' || !is_dir($tplDir)) {
            return $result;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tplDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        $realTplDir = @realpath($tplDir);
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $name = $file->getFilename();
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $isZpte = ($ext === 'zpte') || (strpos($name, '.zpte.') !== false);
            if (!$isZpte && !in_array($ext, array('htm', 'html'), true)) {
                continue;
            }
            // 与边目标同口径（realpath）：macOS /var 符号链接等场景键一致
            $realSelf = @realpath($file->getPathname());
            $path = str_replace('\\', '/', $realSelf !== false ? $realSelf : $file->getPathname());
            $result['files'][$path] = $path;
            $src = @file_get_contents($path);
            if ($src === false) {
                continue;
            }
            // 路径引用指令（引用边）
            if (preg_match_all('/<!--\{-?\s*(template|include_once|include|extends)\s+(.*?)-?}-->/', $src, $ms, PREG_SET_ORDER)) {
                foreach ($ms as $m) {
                    $directive = $m[1];
                    $result['freq'][$directive] = isset($result['freq'][$directive]) ? $result['freq'][$directive] + 1 : 1;
                    // 路径参数：首段引号串或裸路径词
                    $rest = trim($m[2]);
                    $arg = null;
                    if (preg_match('/^([\'"])(.*?)\1/', $rest, $am)) {
                        $arg = $am[2];
                    } elseif (preg_match('/^([^\s\]}]+(?:\.[A-Za-z0-9]+)?)/', $rest, $am)) {
                        $arg = $am[1];
                    }
                    if ($arg === null || $arg === '') {
                        continue;
                    }
                    $arg = str_replace('\\', '/', $arg);
                    if (strpos($arg, '..') !== false) {
                        continue; // 穿越序列：引擎会拒绝，图谱不采信
                    }
                    $candidate = $tplDir . '/' . ltrim($arg, '/');
                    if (!preg_match('/\.[A-Za-z0-9]+$/', $candidate)) {
                        $candidate .= '.htm'; // 引擎口径：无后缀自动补 .htm
                    }
                    $real = @realpath($candidate);
                    if ($real === false || $realTplDir === false || strncmp($real, $realTplDir, strlen($realTplDir)) !== 0) {
                        continue; // 解析不到 / 越界：不构成边
                    }
                    $result['edges'][] = array('from' => $path, 'to' => str_replace('\\', '/', $real), 'directive' => $directive);
                }
            }
            // 指令频次（块/宏/输出之外的粗粒度画像：块与宏）
            if (preg_match_all('/<!--\{-?\s*\/?(block|macro|call)(\s|-|\}|>)/', $src, $bs)) {
                foreach ($bs[1] as $b) {
                    $result['freq'][$b] = isset($result['freq'][$b]) ? $result['freq'][$b] + 1 : 1;
                }
            }
        }
        ksort($result['files']);
        return $result;
    }
}

if (!function_exists('zpte_map_incoming')) {
    /**
     * 入边计数：target => 来源列表
     * @param array $edges
     * @return array {toPath: fromPath[]}
     */
    function zpte_map_incoming($edges)
    {
        $in = array();
        foreach ((array)$edges as $edge) {
            $to = $edge['to'];
            if (!isset($in[$to])) {
                $in[$to] = array();
            }
            if (!in_array($edge['from'], $in[$to], true)) {
                $in[$to][] = $edge['from'];
            }
        }
        return $in;
    }
}

if (defined('ZPTE_MAP_LIB')) {
    return; // 测试/库形态：函数已定义，不执行 CLI
}

/* ------------------------------------------------------------------ */
/* CLI                                                                 */
/* ------------------------------------------------------------------ */

$args = array_slice($argv, 1);
$tplDir = null;
$format = 'text';
$orphansOnly = false;
for ($i = 0; $i < count($args); $i++) {
    $a = $args[$i];
    // --key=value 等号连写形态归一（--format=dot 等常用写法）
    if (strpos($a, '--') === 0 && strpos($a, '=') !== false) {
        $pair = explode('=', $a, 2);
        array_splice($args, $i, 1, $pair); // 原位展开为 [--key, value]
    }
    $a = $args[$i];
    if ($a === '--tpl-dir' && isset($args[$i + 1])) {
        $tplDir = rtrim($args[++$i], '/\\');
    } elseif ($a === '--format' && isset($args[$i + 1])) {
        $format = $args[++$i];
    } elseif ($a === '--orphans') {
        $orphansOnly = true;
    } elseif ($a === '-h' || $a === '--help') {
        fwrite(STDERR, "用法：php scripts/map.php --tpl-dir <模板根目录> [--format=text|json|dot] [--orphans]\n");
        exit(0);
    }
}
if ($tplDir === null || !is_dir($tplDir)) {
    fwrite(STDERR, "用法：php scripts/map.php --tpl-dir <模板根目录> [--format=text|json|dot] [--orphans]\n（--tpl-dir 必填且须为存在目录）\n");
    exit(2);
}

$map = zpte_map_scan_dir($tplDir);
$in = zpte_map_incoming($map['edges']);

$orphans = array();
$entries = array();
foreach (array_keys($map['files']) as $path) {
    $incoming = isset($in[$path]) ? count($in[$path]) : 0;
    if ($incoming === 0) {
        $orphans[] = $path; // 无入边 = 没人引用（入口或孤儿，按维护口径甄别）
        $entries[] = $path;
    }
}

if ($format === 'json') {
    header_remove();
    echo json_encode(array(
        'tplDir' => $tplDir,
        'files' => array_keys($map['files']),
        'edges' => $map['edges'],
        'incoming' => array_map('count', $in),
        'orphans' => $orphans,
        'freq' => $map['freq'],
    ), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
    exit(0);
}

if ($format === 'dot') {
    echo "digraph zpte_templates {\n  rankdir=LR;\n";
    foreach ($map['edges'] as $edge) {
        echo '  "' . basename($edge['from']) . '" -> "' . basename($edge['to']) . "\";\n";
    }
    // 孤儿/入口节点单独标色
    foreach ($orphans as $path) {
        echo '  "' . basename($path) . "\" [style=dashed];\n";
    }
    echo "}\n";
    exit(0);
}

// text 摘要
if ($orphansOnly) {
    foreach ($orphans as $path) {
        echo basename($path), "\n";
    }
    exit(0);
}
echo "==========================================\n";
echo "ZPTE 模板使用图谱（tplDir：{$tplDir}）\n";
echo "==========================================\n";
echo '模板数：' . count($map['files']) . '；引用边：' . count($map['edges']) . " 条\n\n";
echo "被引用数（多入边优先）\n";
$rows = array();
foreach (array_keys($map['files']) as $path) {
    $rows[] = array(basename($path), isset($in[$path]) ? count($in[$path]) : 0);
}
usort($rows, function ($a, $b) { return $b[1] - $a[1] ?: strcmp($a[0], $b[0]); });
foreach ($rows as $row) {
    echo sprintf("  %-32s %d\n", $row[0], $row[1]);
}
echo "\n孤儿/入口（无入边，" . count($orphans) . " 个）：\n";
foreach ($orphans as $path) {
    echo '  - ', basename($path), "\n";
}
echo "\n指令使用频次：\n";
$freq = $map['freq'];
arsort($freq);
foreach ($freq as $name => $count) {
    echo sprintf("  %-16s %d\n", $name, $count);
}
exit(0);
