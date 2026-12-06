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
 *   $GLOBALS['siteConf']['tpl_debug'] = true;      // 启用调试模式（总门禁）
 *   $GLOBALS['siteConf']['tpl_debug_full'] = true;  // 启用完整调试信息（full/all 参数需要）
 *
 * 安全语义（对标 主流模板引擎 dump()/主流框架 @dump 的环境门控）：
 *   - tpl_debug 未开启时零输出（fail-closed，生产环境信息泄露面为零）
 *   - 全部信息（时间/内存/变量/堆栈）为运行时求值——缓存命中后仍是实时值
 *   - full/all 参数在 tpl_debug_full 未开启时降级为基础信息
 *   - 变量显示按敏感键黑名单（子串匹配）过滤
 *
 * 注意：生产环境的最佳实践是保持 tpl_debug 关闭。
 *
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
Zandy_Template::registerDirective('debug-info', function ($content, $params, $context) {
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

    // 生成运行时门禁 + 运行时求值代码：
    // ① tpl_debug 未开启时零输出（fail-closed，生产环境信息泄露面为零）
    // ② 时间/内存/变量/堆栈均为运行时求值——缓存命中后仍是实时值（历史实现为编译期快照）
    // ③ full/all 参数额外要求 tpl_debug_full，未开启时降级为基础信息
    //
    // 注意：变量快照先入局部变量再遍历——foreach 头部表达式每轮迭代都会重新求值，
    // 直接调用 getTemplateVars() 会在循环中途反复重拍快照，
    // 把循环自身的残留变量（如 continue 时未清理的 $v）一并卷进输出（CI 8.0 腿实测泄漏）
    // 引擎内部变量统一 __zpte_ 前缀，用后即清
    //
    // 生成行统一使用单引号 PHP 字符串：无插值、无转义歧义（双引号 + \\$GLOBALS 曾触发
    // PHP tokenizer 的 string content 解析异常，见 CI 排查记录）

    $lines = array();
    $lines[] = 'if (empty($GLOBALS[\'siteConf\'][\'tpl_debug\'])) {';
    $lines[] = '    // fail-closed：调试模式未开启，零输出';
    $lines[] = '} else {';
    $lines[] = '    $__zpte_di_params = ' . $paramsExp . ';';
    // B-10：内部变量统一 __zpte_ 前缀——历史实现用 $full/$showVars/$showStack，
    // 会覆盖并 unset 模板同名变量（$full 是常见业务变量名）
    $lines[] = '    $__zpte_full = !empty($GLOBALS[\'siteConf\'][\'tpl_debug_full\']); // full 能力（vars+堆栈）由配置门控';
    $lines[] = '    $__zpte_di = array(';
    $lines[] = '        \'模板文件\' => ' . $tplFileExp . ',';
    $lines[] = '        \'模板目录\' => ' . $tplDirExp . ',';
    $lines[] = '        \'缓存目录\' => ' . $cacheDirExp . ',';
    $lines[] = '        \'当前时间\' => date(\'Y-m-d H:i:s\'),';
    $lines[] = '        \'PHP 版本\' => PHP_VERSION,';
    $lines[] = '        \'模板引擎版本\' => \'Zandy_Template\',';
    $lines[] = '        \'内存使用\' => number_format(memory_get_usage() / 1024 / 1024, 2) . \' MB（峰值 \' . number_format(memory_get_peak_usage() / 1024 / 1024, 2) . \' MB）\',';
    $lines[] = '    );';
    $lines[] = '    $__zpte_showVars = ($__zpte_di_params === \'vars\') || $__zpte_full;';
    $lines[] = '    $__zpte_showStack = ($__zpte_di_params === \'stack\') || $__zpte_full;';
    $lines[] = '    if ($__zpte_showVars) {';
    $lines[] = '        $__zpte_raw_vars = Zandy_Template::getTemplateVars();';
    $lines[] = '        foreach ($__zpte_raw_vars as $__zpte_k => $__zpte_v) {';
    $lines[] = '            $__zpte_hidden = false;';
    $lines[] = '            foreach (' . $sensitiveExp . ' as $__zpte_w) {';
    $lines[] = '                if (strpos(strtolower($__zpte_k), $__zpte_w) !== false) { $__zpte_hidden = true; break; }';
    $lines[] = '            }';
    $lines[] = '            if ($__zpte_hidden) { $__zpte_di[\'变量 \' . $__zpte_k] = \'***隐藏***\'; }';
    $lines[] = '            else { $__zpte_di[\'变量 \' . $__zpte_k] = (is_scalar($__zpte_v) || $__zpte_v === null) ? var_export($__zpte_v, true) : print_r($__zpte_v, true); }';
    $lines[] = '        }';
    $lines[] = '        unset($__zpte_raw_vars, $__zpte_k, $__zpte_v, $__zpte_hidden, $__zpte_w);';
    $lines[] = '    }';
    $lines[] = '    if ($__zpte_showStack) {';
    $lines[] = '        $__zpte_di[\'调用堆栈\'] = print_r(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), true);';
    $lines[] = '    }';
    $lines[] = '    echo \'<div style="background:#f5f5f5;border:1px solid #ddd;padding:15px;margin:10px 0;font-family:monospace;font-size:12px;line-height:1.5;">\';';
    $lines[] = '    echo \'<h3 style="margin:0 0 10px 0;color:#333;">🔍 模板调试信息（运行时）</h3>\';';
    $lines[] = '    echo \'<pre style="margin:0;white-space:pre-wrap;word-wrap:break-word;">\';';
    $lines[] = '    echo htmlspecialchars(print_r($__zpte_di, true), ENT_QUOTES, \'UTF-8\');';
    $lines[] = '    echo \'</pre>\';';
    $lines[] = '    echo \'</div>\';';
    $lines[] = '    unset($__zpte_di_params, $__zpte_full, $__zpte_showVars, $__zpte_showStack, $__zpte_di);';
    $lines[] = '}';

    // 生成代码嵌入 heredoc 结构（与原实现一致的包装方式）
    $output = Zandy_Template::staticIslandClose($EOB) . "\r\n";
    $output .= implode("\n", $lines);
    $output .= "\r\n" . Zandy_Template::staticIslandOpen($EOB);

    return $output;
}, 'after');
