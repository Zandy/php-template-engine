<?php
/**
 * debug-bar 插件
 *
 * 可视化调试栏指令：页面底部固定悬浮条（无 JS，details/summary 折叠），
 * 汇总请求级诊断信息。与 debug-info（文本块）互补。
 *
 * 语法：
 *   <!--{debug-bar}-->       <!-- 基础栏：引擎/请求/模板/缓存 四段 -->
 *   <!--{debug-bar full}-->  <!-- 额外包含变量快照（需 tpl_debug_full） -->
 *   <!--{debug-bar vars}-->  <!-- 只展开变量快照段（需 tpl_debug_full） -->
 *
 * 使用方式：
 *   require_once 'plugins/debug-bar.php';
 *
 * 配置选项（通过 $GLOBALS['siteConf'] 设置）：
 *   $GLOBALS['siteConf']['tpl_debug'] = true;       // 启用调试模式（总门禁）
 *   $GLOBALS['siteConf']['tpl_debug_full'] = true;  // 变量快照段需要完整调试权限
 *
 * 安全语义（与 debug-info 同款 fail-closed）：
 *   - tpl_debug 未开启时零输出（生产环境信息泄露面为零）；
 *   - 时间/内存/变量均为运行时求值——缓存命中后仍是实时值；
 *   - 变量显示按敏感键黑名单（子串匹配）过滤；
 *   - 全部值经 htmlspecialchars 转义后输出（模板变量含 HTML 也不逃逸）；
 *   - 栏内无任何脚本（details/summary 原生折叠）——严格 CSP 页面可用。
 *
 * 注意：生产环境的最佳实践是保持 tpl_debug 关闭。
 *
 * @author Zandy
 * @date 2026-12
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
Zandy_Template::registerDirective('debug-bar', function ($content, $params, $context) {
    $EOB = $context['EOB'];
    $tplDir = $context['tplDir'] ?: '(未设置)';
    $cacheDir = $context['cacheDir'] ?: '(未设置)';
    $tplFileName = isset($context['tplFileName']) ? $context['tplFileName'] : '(未知)';

    // 参数与路径为编译期常量，var_export 内嵌到生成代码
    $paramsExp = var_export(trim($params), true);
    $tplFileExp = var_export($tplFileName, true);
    $tplDirExp = var_export($tplDir, true);
    $cacheDirExp = var_export($cacheDir, true);

    // 敏感键黑名单（与 debug-info 同款，子串匹配）
    $sensitiveExp = var_export(array('password', 'passwd', 'pwd', 'secret', 'token', 'key', 'api_key'), true);

    // 引擎版本信息为编译期常量（协议版本/编译器版本不随请求变化）
    $engineNameExp = var_export('Zandy_Template（编译器 ' . ZANDY_TEMPLATE_COMPILER_VERSION . '，扩展协议 ' . Zandy_Template::ZPTE_EXTENSION_PROTOCOL_VERSION . '）', true);

    // 生成运行时门禁 + 运行时求值代码（内部变量统一 __zpte_db_ 前缀，用后即清）：
    // ① tpl_debug 未开启时零输出（fail-closed）
    // ② 请求耗时/内存/变量为运行时求值——缓存命中后仍是实时值
    // ③ full/vars 变量快照段额外要求 tpl_debug_full（与 debug-info 口径一致）
    $lines = array();
    $lines[] = 'if (empty($GLOBALS[\'siteConf\'][\'tpl_debug\'])) {';
    $lines[] = '    // fail-closed：调试模式未开启，零输出';
    $lines[] = '} else {';
    $lines[] = '    $__zpte_db_params = ' . $paramsExp . ';';
    $lines[] = '    $__zpte_db_full = !empty($GLOBALS[\'siteConf\'][\'tpl_debug_full\']);';
    $lines[] = '    $__zpte_db_req = isset($_SERVER[\'REQUEST_TIME_FLOAT\']) ? (microtime(true) - $_SERVER[\'REQUEST_TIME_FLOAT\']) : null;';
    $lines[] = '    $__zpte_db_cacheCount = \'-\';';
    $lines[] = '    $__zpte_db_cd = ' . $cacheDirExp . ';';
    $lines[] = '    if (is_dir($__zpte_db_cd)) { $__zpte_db_files = (array) glob($__zpte_db_cd . \'/*\'); $__zpte_db_cacheCount = count($__zpte_db_files); unset($__zpte_db_files); }';
    $lines[] = '    $__zpte_db_sections = array();';
    $lines[] = '    $__zpte_db_sections[\'引擎\'] = array(';
    $lines[] = '        \'引擎\' => ' . $engineNameExp . ',';
    $lines[] = '        \'PHP\' => PHP_VERSION,';
    $lines[] = '        \'SAPI\' => php_sapi_name(),';
    $lines[] = '    );';
    $lines[] = '    $__zpte_db_sections[\'请求\'] = array(';
    $lines[] = '        \'耗时\' => ($__zpte_db_req === null) ? \'（CLI：无请求时间基点）\' : (number_format($__zpte_db_req * 1000, 2) . \' ms\'),';
    $lines[] = '        \'内存\' => number_format(memory_get_usage() / 1048576, 2) . \' MB（峰值 \' . number_format(memory_get_peak_usage() / 1048576, 2) . \' MB）\',';
    $lines[] = '        \'时间\' => date(\'Y-m-d H:i:s\'),';
    $lines[] = '    );';
    $lines[] = '    $__zpte_db_sections[\'模板\'] = array(';
    $lines[] = '        \'当前模板\' => ' . $tplFileExp . ',';
    $lines[] = '        \'tplDir\' => ' . $tplDirExp . ',';
    $lines[] = '        \'cacheDir\' => $__zpte_db_cd . \'（产物 \' . $__zpte_db_cacheCount . \' 个）\',';
    $lines[] = '    );';
    $lines[] = '    unset($__zpte_db_req, $__zpte_db_cacheCount, $__zpte_db_cd);';
    // 片段缓存统计段：zte_get_fragment_cache_stats（fragment-cache 插件）就绪时展示
    $lines[] = '    if (method_exists(\'Zandy_Template\', \'getDeprecations\')) {';
    $lines[] = '        $__zpte_db_deps = Zandy_Template::getDeprecations();';
    $lines[] = '        $__zpte_db_depsText = \'\';';
    $lines[] = '        foreach ($__zpte_db_deps as $__zpte_db_dk => $__zpte_db_dv) {';
    $lines[] = '            $__zpte_db_depsText .= ($__zpte_db_depsText === \'\' ? \'\' : \'\\n\') . \'[\' . ($__zpte_db_dk + 1) . \'/\' . count($__zpte_db_deps) . \'] \' . $__zpte_db_dv[\'message\'];';
    $lines[] = '        }';
    $lines[] = '        $__zpte_db_sections[\'弃用通知\'] = $__zpte_db_depsText !== \'\' ? $__zpte_db_depsText : \'（无）\';';
    $lines[] = '        unset($__zpte_db_deps, $__zpte_db_depsText, $__zpte_db_dk, $__zpte_db_dv);';
    $lines[] = '    }';
    $lines[] = '    if (function_exists(\'zpte_get_fragment_cache_stats\')) {';
    $lines[] = '        $__zpte_db_frag = zpte_get_fragment_cache_stats();';
    $lines[] = '        $__zpte_db_keys = \'\';';
    $lines[] = '        if (!empty($__zpte_db_frag[\'keys\']) && is_array($__zpte_db_frag[\'keys\'])) {';
    $lines[] = '            $__zpte_db_kn = 0;';
    $lines[] = '            foreach ($__zpte_db_frag[\'keys\'] as $__zpte_db_k => $__zpte_db_kv) {';
    $lines[] = '                if ($__zpte_db_kn >= 5) { break; }';
    $lines[] = '                $__zpte_db_keys .= ($__zpte_db_kn > 0 ? \', \' : \'\') . $__zpte_db_k . \'(h\' . (isset($__zpte_db_kv[\'hit\']) ? $__zpte_db_kv[\'hit\'] : 0) . \'/m\' . (isset($__zpte_db_kv[\'miss\']) ? $__zpte_db_kv[\'miss\'] : 0) . \')\';';
    $lines[] = '                $__zpte_db_kn += 1;';
    $lines[] = '            }';
    $lines[] = '            unset($__zpte_db_k, $__zpte_db_kv, $__zpte_db_kn);';
    $lines[] = '        }';
    $lines[] = '        $__zpte_db_sections[\'片段缓存\'] = array(';
    $lines[] = '            \'命中/未命中/跳过\' => $__zpte_db_frag[\'hit\'] . \' / \' . $__zpte_db_frag[\'miss\'] . \' / \' . $__zpte_db_frag[\'skip\'],';
    $lines[] = '            \'命中率\' => $__zpte_db_frag[\'hit_rate\'] . \'%\',';
    $lines[] = '            \'热点键\' => $__zpte_db_keys !== \'\' ? $__zpte_db_keys : \'（无）\',';
    $lines[] = '        );';
    $lines[] = '        unset($__zpte_db_frag, $__zpte_db_keys);';
    $lines[] = '    }';
    $lines[] = '    if ($__zpte_db_params === \'vars\' || $__zpte_db_params === \'full\') {';
    // 变量快照先入局部再遍历（对齐 debug-info：避免 foreach 头部反复重拍快照卷入循环残留变量）
    $lines[] = '        if ($__zpte_db_full) {';
    $lines[] = '            $__zpte_db_vars = array();';
    $lines[] = '            $__zpte_db_raw = Zandy_Template::getTemplateVars();';
    // 超全局排除（V2-09 同族安全治理）：$_SERVER/$_ENV 等是服务器环境
    // 泄露面（HOSTNAME/请求头/绝对路径全暴露——实测 CI 容器 HOSTNAME
    // 为 runner 任务名直接打面板）且非模板用户变量——不进变量快照。
    // unset 安全：getTemplateVars 返回 array_diff_key 生成的新数组，
    // 非全局符号表引用
    $lines[] = '            foreach (array(\'_SERVER\', \'_GET\', \'_POST\', \'_COOKIE\', \'_FILES\', \'_ENV\', \'_REQUEST\', \'GLOBALS\') as $__zpte_db_sg) { unset($__zpte_db_raw[$__zpte_db_sg]); }';
    $lines[] = '            foreach ($__zpte_db_raw as $__zpte_db_k => $__zpte_db_v) {';
    $lines[] = '                $__zpte_db_hidden = false;';
    $lines[] = '                foreach (' . $sensitiveExp . ' as $__zpte_db_w) {';
    $lines[] = '                    if (strpos(strtolower($__zpte_db_k), $__zpte_db_w) !== false) { $__zpte_db_hidden = true; break; }';
    $lines[] = '                }';
    $lines[] = '                if ($__zpte_db_hidden) { $__zpte_db_vars[$__zpte_db_k] = \'***隐藏***\'; }';
    $lines[] = '                elseif (is_scalar($__zpte_db_v) || $__zpte_db_v === null) { $__zpte_db_vars[$__zpte_db_k] = var_export($__zpte_db_v, true); }';
    $lines[] = '                else { $__zpte_db_vars[$__zpte_db_k] = print_r($__zpte_db_v, true); }';
    $lines[] = '            }';
    $lines[] = '            $__zpte_db_sections[\'变量快照\'] = $__zpte_db_vars;';
    $lines[] = '            unset($__zpte_db_raw, $__zpte_db_k, $__zpte_db_v, $__zpte_db_hidden, $__zpte_db_w);';
    $lines[] = '        } else {';
    $lines[] = '            $__zpte_db_sections[\'变量快照\'] = \'（tpl_debug_full 未开启：变量快照降级隐藏）\';';
    $lines[] = '        }';
    $lines[] = '    }';
    // 输出：无脚本悬浮栏（details/summary 原生折叠），全部值转义
    $lines[] = '    echo \'<div id="zpte-debug-bar" style="position:fixed;bottom:0;left:0;right:0;z-index:99999;max-height:38vh;overflow:auto;background:#111527;color:#e2e8f0;border-top:2px solid #38bdf8;font:12px/1.6 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;box-shadow:0 -4px 12px rgba(0,0,0,.35);">\';';
    $lines[] = '    echo \'<details open>\';';
    $lines[] = '    echo \'<summary style="padding:6px 14px;cursor:pointer;background:#1a2140;color:#7dd3fc;">🛠 ZPTE Debug Bar（\' . date(\'H:i:s\') . \'）——点击折叠</summary>\';';
    $lines[] = '    foreach ($__zpte_db_sections as $__zpte_db_title => $__zpte_db_rows) {';
    $lines[] = '        echo \'<details style="border-top:1px solid #232b4a;">\';';
    $lines[] = '        echo \'<summary style="padding:4px 14px;cursor:pointer;color:#a3e635;">\' . htmlspecialchars($__zpte_db_title, ENT_QUOTES, \'UTF-8\') . \'</summary>\';';
    $lines[] = '        if (is_array($__zpte_db_rows)) {';
    $lines[] = '            echo \'<table style="width:100%;border-collapse:collapse;">\';';
    $lines[] = '            foreach ($__zpte_db_rows as $__zpte_db_rk => $__zpte_db_rv) {';
    $lines[] = '                echo \'<tr><th style="text-align:left;padding:2px 14px;color:#94a3b8;white-space:nowrap;vertical-align:top;width:1%;">\' . htmlspecialchars($__zpte_db_rk, ENT_QUOTES, \'UTF-8\') . \'</th><td style="padding:2px 14px;white-space:pre-wrap;word-break:break-all;">\' . htmlspecialchars($__zpte_db_rv, ENT_QUOTES, \'UTF-8\') . \'</td></tr>\';';
    $lines[] = '            }';
    $lines[] = '            echo \'</table>\';';
    $lines[] = '        } else {';
    $lines[] = '            echo \'<div style="padding:4px 14px;color:#94a3b8;">\' . htmlspecialchars($__zpte_db_rows, ENT_QUOTES, \'UTF-8\') . \'</div>\';';
    $lines[] = '        }';
    $lines[] = '        echo \'</details>\';';
    $lines[] = '    }';
    $lines[] = '    echo \'</details></div>\';';
    $lines[] = '    unset($__zpte_db_params, $__zpte_db_full, $__zpte_db_sections, $__zpte_db_title, $__zpte_db_rows, $__zpte_db_rk, $__zpte_db_rv, $__zpte_db_vars);';
    $lines[] = '}';

    // 生成代码嵌入 heredoc 结构（与 debug-info 一致的包装方式）
    $output = Zandy_Template::staticIslandClose($EOB) . "\r\n";
    $output .= implode("\n", $lines);
    $output .= "\r\n" . Zandy_Template::staticIslandOpen($EOB);

    return $output;
}, 'after');
