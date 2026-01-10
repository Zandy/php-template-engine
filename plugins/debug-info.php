<?php
/**
 * debug-info 插件
 * 
 * 调试信息指令插件，用于输出调试信息（模板目录、缓存目录、时间戳等）。
 * 
 * 语法：
 *   <!--{debug-info}-->
 * 
 * 使用方式：
 *   require_once 'plugins/debug-info.php';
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
    $tplDir = $context['tplDir'];
    $cacheDir = $context['cacheDir'];
    
    $info = [
        'tplDir' => $tplDir ?: '(未设置)',
        'cacheDir' => $cacheDir ?: '(未设置)',
        'timestamp' => date('Y-m-d H:i:s'),
    ];
    
    $infoStr = htmlspecialchars(print_r($info, true));
    return "\r\n$EOB;\r\necho '<pre>Debug Info:\\n$infoStr</pre>'; echo <<<$EOB\r\n";
}, 'after');
