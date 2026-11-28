<?php
/**
 * debug-info 插件
 * 
 * 调试信息指令插件，用于输出详细的调试信息。
 * 
 * 语法：
 *   <!--{debug-info}-->          <!-- 基础调试信息 -->
 *   <!--{debug-info full}-->      <!-- 完整调试信息（包括错误堆栈、变量等） -->
 *   <!--{debug-info vars}-->      <!-- 只显示变量信息 -->
 *   <!--{debug-info stack}-->     <!-- 只显示错误堆栈 -->
 * 
 * 使用方式：
 *   require_once 'plugins/debug-info.php';
 * 
 * 配置选项（通过 $GLOBALS['siteConf'] 设置）：
 *   $GLOBALS['siteConf']['tpl_debug'] = true;  // 启用调试模式
 *   $GLOBALS['siteConf']['tpl_debug_full'] = true;  // 启用完整调试信息（包括错误堆栈）
 * 
 * 注意：调试信息受 tpl_debug 运行时门禁控制（fail-closed：未开启时零输出），
 *       且全部信息为运行时求值（缓存命中后仍是实时值）。full/all 参数还需 tpl_debug_full。
 *       生产环境的最佳实践是保持 tpl_debug 关闭（对标 主流模板引擎 dump()/主流框架 @dump 的环境门控）。
 * 
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
Zandy_Template::registerDirective('debug-info', function($content, $params, $context) {
    $EOB = $context['EOB'];
    $tplDir = $context['tplDir'] ?: '(未设置)';
    $cacheDir = $context['cacheDir'] ?: '(未设置)';
    $tplFileName = isset($context['tplFileName']) ? $context['tplFileName'] : '(未知)';
    
    // 解析参数（编译期常量，var_export 内嵌到生成代码）
    $params = trim($params);
    $paramsExp = var_export($params, true);
    
    // 路径为编译期常量，同样内嵌
    $tplFileExp = var_export($tplFileName, true);
    $tplDirExp = var_export($tplDir, true);
    $cacheDirExp = var_export($cacheDir, true);
    
    // 敏感键黑名单（变量显示时过滤）
    $sensitiveExp = var_export(array('password', 'passwd', 'pwd', 'secret', 'token', 'key', 'api_key'), true);
    
    // 生成运行时门禁 + 运行时求值代码（对标 主流模板引擎 dump()/主流框架 @dump 的环境门控实践）：
    // ① tpl_debug 未开启时零输出（fail-closed，生产环境信息泄露面为零）
    // ② 时间/内存/变量/堆栈均为运行时求值——缓存命中后仍是实时值（历史实现为编译期快照）
    // ③ full/all 参数额外要求 tpl_debug_full，未开启时降级为基础信息
    $lines = array();
    $lines[] = "if (empty(\$GLOBALS['siteConf']['tpl_debug'])) {";
    $lines[] = "    // fail-closed：调试模式未开启，零输出";
    $lines[] = "} else {";
    $lines[] = "    \$__zte_di_params = " . $paramsExp . ";";
    $lines[] = "    \$full = !empty(\$GLOBALS['siteConf']['tpl_debug_full']); // full 能力（vars+堆栈）由配置门控";
    $lines[] = "    \$__zte_di = array(";
    $lines[] = "        '模板文件' => " . $tplFileExp . ",";
    $lines[] = "        '模板目录' => " . $tplDirExp . ",";
    $lines[] = "        '缓存目录' => " . $cacheDirExp . ",";
    $lines[] = "        '当前时间' => date('Y-m-d H:i:s'),";
    $lines[] = "        'PHP 版本' => PHP_VERSION,";
    $lines[] = "        '模板引擎版本' => 'Zandy_Template',";
    $lines[] = "        '内存使用' => number_format(memory_get_usage() / 1024 / 1024, 2) . ' MB（峰值 ' . number_format(memory_get_peak_usage() / 1024 / 1024, 2) . ' MB）',";
    $lines[] = "    );";
    $lines[] = "    \$showVars = (\$__zte_di_params === 'vars') || \$full;";
    $lines[] = "    \$showStack = (\$__zte_di_params === 'stack') || \$full;";
    $lines[] = "    if (\$showVars) {";
    $lines[] = "        foreach (Zandy_Template::getTemplateVars() as \$k => \$v) {";
    $lines[] = "            \$hidden = false; foreach ($sensitiveExp as \$w) { if (strpos(strtolower(\$k), \$w) !== false) { \$hidden = true; break; } } if (\$hidden) { \$__zte_di['变量 ' . \$k] = '***隐藏***'; continue; }";
    $lines[] = "            \$__zte_di['变量 ' . \$k] = (is_scalar(\$v) || \$v === null) ? var_export(\$v, true) : print_r(\$v, true);";
    $lines[] = "        }";
    $lines[] = "    }";
    $lines[] = "    if (\$showStack) {";
    $lines[] = "        \$__zte_di['调用堆栈'] = print_r(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), true);";
    $lines[] = "    }";
    $lines[] = "    echo '<div style=\"background:#f5f5f5;border:1px solid #ddd;padding:15px;margin:10px 0;font-family:monospace;font-size:12px;line-height:1.5;\">';";
    $lines[] = "    echo '<h3 style=\"margin:0 0 10px 0;color:#333;\">🔍 模板调试信息（运行时）</h3>';";
    $lines[] = "    echo '<pre style=\"margin:0;white-space:pre-wrap;word-wrap:break-word;\">';";
    $lines[] = "    echo htmlspecialchars(print_r(\$__zte_di, true), ENT_QUOTES, 'UTF-8');";
    $lines[] = "    echo '</pre>';";
    $lines[] = "    echo '</div>';";
    $lines[] = "}";
    
    // 生成代码嵌入 heredoc 结构（与原实现一致的包装方式）
    $output = "\r\n$EOB;\r\n";
    $output .= implode("\n", $lines);
    $output .= "\r\necho <<<$EOB\r\n";
    
    return $output;
}, 'after');
