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
 * 注意：此插件主要用于开发和调试阶段，生产环境建议移除。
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
    
    // 解析参数
    $params = trim($params);
    $showFull = ($params === 'full' || $params === 'all');
    $showVars = ($params === 'vars' || $showFull);
    $showStack = ($params === 'stack' || $showFull);
    
    // 检查配置选项
    $siteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array();
    $debugEnabled = isset($siteConf['tpl_debug']) && $siteConf['tpl_debug'];
    $debugFull = isset($siteConf['tpl_debug_full']) && $siteConf['tpl_debug_full'];
    
    if ($showFull || $debugFull) {
        $showVars = true;
        $showStack = true;
    }
    
    // 基础信息
    $info = [
        '模板文件' => $tplFileName,
        '模板目录' => $tplDir,
        '缓存目录' => $cacheDir,
        '当前时间' => date('Y-m-d H:i:s'),
        'PHP 版本' => PHP_VERSION,
        '模板引擎版本' => 'Zandy_Template',
    ];
    
    // 添加变量信息
    if ($showVars) {
        // 获取当前作用域的变量（通过 extractTemplateVars）
        $vars = Zandy_Template::getTemplateVars();
        if (!empty($vars)) {
            // 过滤敏感信息
            $filteredVars = array();
            foreach ($vars as $key => $value) {
                // 跳过敏感变量
                if (in_array(strtolower($key), ['password', 'passwd', 'pwd', 'secret', 'token', 'key', 'api_key'])) {
                    $filteredVars[$key] = '***隐藏***';
                } else {
                    // 限制变量值的显示长度
                    if (is_string($value) && strlen($value) > 200) {
                        $filteredVars[$key] = substr($value, 0, 200) . '... (已截断)';
                    } elseif (is_array($value) && count($value) > 20) {
                        $filteredVars[$key] = '数组 (共 ' . count($value) . ' 个元素，仅显示前 20 个)';
                        $filteredVars[$key . '_preview'] = array_slice($value, 0, 20);
                    } else {
                        $filteredVars[$key] = $value;
                    }
                }
            }
            $info['可用变量'] = $filteredVars;
        } else {
            $info['可用变量'] = '(无)';
        }
    }
    
    // 添加错误堆栈信息
    if ($showStack) {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        if (!empty($backtrace)) {
            // 过滤和格式化堆栈信息
            $stack = array();
            foreach ($backtrace as $index => $trace) {
                $stackItem = array();
                if (isset($trace['file'])) {
                    $stackItem['文件'] = $trace['file'];
                }
                if (isset($trace['line'])) {
                    $stackItem['行号'] = $trace['line'];
                }
                if (isset($trace['function'])) {
                    $stackItem['函数'] = $trace['function'];
                }
                if (isset($trace['class'])) {
                    $stackItem['类'] = $trace['class'];
                }
                if (isset($trace['type'])) {
                    $stackItem['类型'] = $trace['type'];
                }
                if (!empty($stackItem)) {
                    $stack[] = $stackItem;
                }
            }
            $info['调用堆栈'] = $stack;
        } else {
            $info['调用堆栈'] = '(无)';
        }
    }
    
    // 添加内存使用信息
    if (function_exists('memory_get_usage')) {
        $info['内存使用'] = [
            '当前' => number_format(memory_get_usage() / 1024 / 1024, 2) . ' MB',
            '峰值' => number_format(memory_get_peak_usage() / 1024 / 1024, 2) . ' MB',
        ];
    }
    
    // 格式化输出
    $infoStr = htmlspecialchars(print_r($info, true), ENT_QUOTES, 'UTF-8');
    
    // 生成输出代码
    $output = "\r\n$EOB;\r\n";
    $output .= "echo '<div style=\"background:#f5f5f5;border:1px solid #ddd;padding:15px;margin:10px 0;font-family:monospace;font-size:12px;line-height:1.5;\">';";
    $output .= "echo '<h3 style=\"margin:0 0 10px 0;color:#333;\">🔍 模板调试信息</h3>';";
    $output .= "echo '<pre style=\"margin:0;white-space:pre-wrap;word-wrap:break-word;\">';";
    $output .= "echo " . var_export($infoStr, true) . ";";
    $output .= "echo '</pre>';";
    $output .= "echo '</div>';";
    $output .= "echo <<<$EOB\r\n";
    
    return $output;
}, 'after');
