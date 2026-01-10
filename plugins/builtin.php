<?php
/**
 * Zandy_Template 内置插件集合
 * 
 * 本文件自动加载所有内置插件。
 * 这些插件是可选功能，默认不启用，用户可以根据需要加载。
 * 
 * 使用方式：
 *   require_once 'plugins/builtin.php';
 * 
 * 或者使用自动加载方法：
 *   Zandy_Template::loadBuiltinPlugins();
 * 
 * 内置插件列表：
 * 1. custom-loop - 自定义循环指令
 * 2. when/else-when/end-when - 自定义条件指令
 * 3. date-format - 日期格式化指令
 * 4. debug-info - 调试信息指令
 * 5. filters - 常用过滤器集合（支持过滤器链功能）
 * 
 * 注意：本文件通过 require_once 加载各个独立的插件文件，避免代码重复。
 * 如果需要单独使用某个插件，可以直接 require 对应的插件文件。
 * 
 * @author Zandy
 * @date 2026-01
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 加载所有内置插件
require_once __DIR__ . '/custom-loop.php';
require_once __DIR__ . '/when-directive.php';
require_once __DIR__ . '/date-format.php';
require_once __DIR__ . '/debug-info.php';
require_once __DIR__ . '/filters.php';