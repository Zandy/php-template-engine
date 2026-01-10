<?php
/**
 * when/else-when/end-when 指令插件
 * 
 * 自定义条件指令插件，功能类似于内置的 if/elseif/else，但语法更简洁。
 * 
 * 语法：
 *   <!--{when $score >= 90}-->
 *       <p>优秀！</p>
 *   <!--{else-when $score >= 60}-->
 *       <p>及格</p>
 *   <!--{else-when}-->
 *       <p>不及格</p>
 *   <!--{end-when}-->
 * 
 * 使用方式：
 *   require_once 'plugins/when-directive.php';
 * 
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册插件（registerDirective 方法内部已包含防重复注册机制）
Zandy_Template::registerDirective('when', function($content, $params, $context) {
    $EOB = $context['EOB'];
    return "\r\n$EOB;\r\nif ($params){echo <<<$EOB\r\n";
}, 'after');

Zandy_Template::registerDirective('else-when', function($content, $params, $context) {
    $EOB = $context['EOB'];
    if (empty(trim($params))) {
        return "\r\n$EOB;\r\n}else{echo <<<$EOB\r\n";
    }
    return "\r\n$EOB;\r\n}elseif ($params){echo <<<$EOB\r\n";
}, 'after');

Zandy_Template::registerDirective('end-when', function($content, $params, $context) {
    $EOB = $context['EOB'];
    return "\r\n$EOB;\r\n}echo <<<$EOB\r\n";
}, 'after');
