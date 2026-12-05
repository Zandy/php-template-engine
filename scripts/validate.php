<?php
/**
 * 模板结构诊断 CLI（v1.14.0，--audit 转义审计 v1.19 未发布）
 *
 * 批量检查模板目录的结构错误——CI 闸门：任一模板有结构错误时退出码 1。
 * 复用 Zandy_Template::validateDetailed()（错误码/行号/建议/片段）。
 *
 * 用法：
 *   php scripts/validate.php <模板目录> [--json] [--quiet] [--audit]
 *
 *   --json    输出 JSON 数组（CI/工具消费）
 *   --quiet   仅输出有问题的模板
 *   --audit   未转义输出点审计（信息性报告，退出码不受其影响）：
 *             逐个变量输出点三分类——escaped（链中显式 |escape 或
 *             autoescape 块内）/ raw（显式 |raw 豁免）/ unannotated
 *             （无转义声明，auto_escape 关的环境下将原样输出）；
 *             literal 块、模板注释、markdown 代码栅栏内不扫描
 *             （展示上下文不执行，与引擎语义一致）。
 *             注意：审计是**源码级静态启发**——报告意图分类，不判定
 *             数据安全性（trusted 内容无需 escape 属正常工程决策）。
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
$auditMode = in_array('--audit', $args, true);

if ($dir === '' || !is_dir($dir)) {
    fwrite(STDERR, "用法: php scripts/validate.php <模板目录> [--json] [--quiet] [--audit]\n");
    exit(2);
}

require_once dirname(__DIR__) . '/Template.php';

$tplDir = rtrim($dir, '/') . '/';

/**
 * 未转义输出点审计（源码级静态启发）
 *
 * 排除区（引擎语义：不编译/不执行）：literal 块、模板注释 {* *}、
 * 行首 markdown 代码栅栏（``` / ~~~）。
 * autoescape 块内输出点按其上下文计 escaped。
 *
 * @param string $src 模板源码
 * @return array 每项 array('line'=>int, 'expr'=>string, 'class'=>escaped|raw|unannotated)
 */
function zpte_validate_audit_points($src)
{
    $L = ZANDY_TEMPLATE_DELIMITER_VAR_LEFT;
    $R = ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT;
    $points = array();

    // 排除区折叠为等长空格占位（M10 复核修复：原替换为 '' 删掉换行导致
    // 行号错位——改为等长空格占位，保留换行结构，行号与源一致）
    $masked = preg_replace_callback(
        array(
            '/' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT, '/') . '\s*literal\s*' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT, '/') . '.*?' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT, '/') . '\s*\/literal\s*' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT, '/') . '/is',
            '/' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT, '/') . '\*.*?\*' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT, '/') . '/s',
            '/^(?:[ \t]*(?:```|~~~)).*?^(?:[ \t]*(?:```|~~~))[^\n]*$/ms',
        ),
        function ($m) {
            // 等长占位：非换行字符替换为空格，换行保留（行号结构不变）
            return preg_replace('/[^\n]/', ' ', $m[0]);
        },
        $src
    );

    // autoescape 块范围收集（块内输出点计 escaped）
    $autoRanges = array();
    if (preg_match_all('/' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT, '/') . '\s*autoescape\s+([a-zA-Z_][\w]*)\s*' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT, '/') . '.*?' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT, '/') . '\s*\/autoescape\s*' . preg_quote(ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT, '/') . '/is', $masked, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($ms as $m) {
            $autoRanges[] = array($m[0][1], $m[0][1] + strlen($m[0][0]));
        }
    }
    $inAuto = function ($pos) use ($autoRanges) {
        foreach ($autoRanges as $r) {
            // M10 复核修复：边界 < 而非 <=——闭合标签之后紧邻的输出不算块内
            if ($pos >= $r[0] && $pos < $r[1]) {
                return true;
            }
        }
        return false;
    };

    if (preg_match_all('/' . preg_quote($L, '/') . '(.*?)' . preg_quote($R, '/') . '/s', $masked, $vm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($vm as $m) {
            $expr = trim($m[1][0]);
            // F-10 同口径：变量段必须以 $、引号或数字开头——否则是逻辑
            // 标签体（autoescape/trans 等单字符 VAR 定界下被扫到），跳过
            if (!preg_match('/^(\$|[\'"]|[0-9])/', $expr)) {
                continue;
            }
            $pos = $m[0][1];
            $line = substr_count(substr($masked, 0, $pos), "\n") + 1;
            if (preg_match('/\|\s*raw(\s|\||$)/i', $expr)) {
                $class = 'raw';
            } elseif (preg_match('/\|\s*escape/i', $expr) || $inAuto($pos)) {
                $class = 'escaped';
            } else {
                $class = 'unannotated';
            }
            $points[] = array('line' => $line, 'expr' => $expr, 'class' => $class);
        }
    }

    // M10 复核修复：补 {|...} 函数输出与 ICU 块审计（新语法面——原只扫 {$...}）
    // {|func[:arg]|filter...}——函数直出（无链）或链式（有链按链尾过滤器的转义判定）
    if (preg_match_all('/' . preg_quote($L, '/') . '\|([^}]*)' . preg_quote($R, '/') . '/s', $masked, $fm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($fm as $m) {
            $body = trim($m[1][0]);
            $pos = $m[0][1];
            $line = substr_count(substr($masked, 0, $pos), "\n") + 1;
            // 链式判定：含 |filter 且链尾非 raw → escaped；无链或链尾 raw → unannotated/raw
            if (preg_match('/\|\s*raw(\s|\||$)/i', $body)) {
                $class = 'raw';
            } elseif (strpos($body, '|') !== false && !preg_match('/\|\s*raw(\s|\||$)/i', $body)) {
                $class = 'escaped'; // 链式（链尾过滤器按转义判定——近似）
            } else {
                $class = 'unannotated'; // 无链函数直出
            }
            $points[] = array('line' => $line, 'expr' => '{|' . $body . '}', 'class' => $class);
        }
    }
    // ICU 块 {$n, plural, ...}——# 输出按转义判定（autoescape 块内 escaped，否则 unannotated）
    if (preg_match_all('/' . preg_quote($L, '/') . '\$([^,}]+),\s*(plural|select)\s*,/is', $masked, $im, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($im as $m) {
            $pos = $m[0][1];
            $line = substr_count(substr($masked, 0, $pos), "\n") + 1;
            $class = $inAuto($pos) ? 'escaped' : 'unannotated';
            $points[] = array('line' => $line, 'expr' => '{$' . trim($m[1][0]) . ', ' . $m[2][0] . ', ...}', 'class' => $class);
        }
    }
    return $points;
}

// 递归收集模板文件（相对路径作模板名）
$files = array();
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tplDir, FilesystemIterator::SKIP_DOTS));
foreach ($rii as $file) {
    if ($file->isFile() && preg_match('/\.html?$/i', $file->getFilename())) {
        $files[] = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($tplDir)));
    }
}
sort($files);

$results = array(); // array('file' => ..., 'diagnostics' => array(...), 'audit' => array(...))
$errorFiles = 0;
$errorCount = 0;
$auditTotals = array('escaped' => 0, 'raw' => 0, 'unannotated' => 0);

foreach ($files as $name) {
    $src = file_get_contents($tplDir . $name);
    if ($src === false) {
        continue;
    }
    $diags = Zandy_Template::validateDetailed($src);
    $audit = $auditMode ? zpte_validate_audit_points($src) : array();
    foreach ($audit as $p) {
        $auditTotals[$p['class']]++;
    }
    if (!empty($diags)) {
        $errorFiles++;
        $errorCount += count($diags);
        $results[] = array('file' => $name, 'diagnostics' => $diags) + ($auditMode ? array('audit' => $audit) : array());
    } elseif (!$quiet || ($auditMode && !empty($audit))) {
        $results[] = array('file' => $name, 'diagnostics' => array()) + ($auditMode ? array('audit' => $audit) : array());
    }
}

if ($jsonMode) {
    $payload = $auditMode
        ? array('files' => $results, 'audit_totals' => $auditTotals)
        : $results;
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
} else {
    foreach ($results as $r) {
        if (empty($r['diagnostics'])) {
            echo "✓ {$r['file']}\n";
        } else {
            echo "✗ {$r['file']}\n";
            foreach ($r['diagnostics'] as $d) {
                echo "  [{$d['code']}] 第 {$d['line']} 行：{$d['message']}\n";
                echo "    建议：{$d['suggestion']}\n";
                if ($d['snippet'] !== '') {
                    echo "    片段：{$d['snippet']}\n";
                }
            }
        }
        if ($auditMode && !empty($r['audit'])) {
            echo "  审计 {$r['file']}：\n";
            foreach ($r['audit'] as $p) {
                echo "    第 {$p['line']} 行 [{$p['class']}] {" . $p['expr'] . "}\n";
            }
        }
    }
    echo "\n检查完成：", count($files), " 个模板，", $errorFiles, " 个有结构错误（", $errorCount, " 处）\n";
    if ($auditMode) {
        echo "转义审计：escaped {$auditTotals['escaped']} / raw {$auditTotals['raw']} / unannotated {$auditTotals['unannotated']}",
            "（unannotated 在 auto_escape 关闭的环境将原样输出——按需显式 |escape 或开启 auto_escape）\n";
    }
}

exit($errorFiles > 0 ? 1 : 0);
