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
 *
 * 标准插件（通过 registerDirective 注册）：
 * 1. custom-loop - 自定义循环指令
 * 2. when/else-when/end-when - 自定义条件指令
 * 3. date-format - 日期格式化指令
 * 4. debug-info - 调试信息指令
 * 5. filters - 常用过滤器集合（支持过滤器链功能）
 *
 * 核心扩展功能（直接函数调用，在 Template.php 中通过 function_exists 检查）：
 * 6. template-inheritance - 模板继承功能（extends, block, parent）
 * 7. macros - 宏定义功能（macro, call）
 * 8. fragment-cache - 模板片段缓存功能（cache）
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

// 标准插件（通过 registerDirective 注册）
require_once __DIR__ . '/custom-loop.php';
require_once __DIR__ . '/when-directive.php';
require_once __DIR__ . '/date-format.php';
require_once __DIR__ . '/debug-info.php';
require_once __DIR__ . '/filters.php';

// 核心扩展功能（直接函数调用，在 Template.php 中通过 function_exists 检查）
// 注意：这些功能不是通过 registerDirective 注册的，而是通过直接函数调用
// 用户可以选择性加载，或者通过 loadBuiltinPlugins() 一次性加载
require_once __DIR__ . '/template-inheritance.php';
require_once __DIR__ . '/macros.php';
require_once __DIR__ . '/fragment-cache.php';
require_once __DIR__ . '/component.php';
