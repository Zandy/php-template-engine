<?php
/**
 * 插件骨架（扩展协议最小可运行示例，v1.11.0）
 *
 * 复制本文件改名为 my-plugin.php，按需实现三个扩展点。
 * 协议规范见 docs/extensions.md（协议版本 1.0）。
 *
 * 使用：require_once 'plugins/my-plugin.php';（require 即注册，无构造无状态）
 */

// ============================================================
// 1. 指令插件：<!--{skeleton-greet 名字}--> 或块级形态
// ============================================================
Zandy_Template::registerDirective('skeleton-greet', function ($content, $params, $context) {
    // $params = 标签参数（已 trim）；$content = 块级形态的标签体（单行形态为空串）
    // $context = array('tplDir', 'cacheDir', 'EOB', 'tplFileName')
    $name = $params !== '' ? $params : 'World';
    return '<p class="skeleton-greet">Hello, ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '!</p>' . $content;
});

// ============================================================
// 2. 过滤器插件：{$var|skeleton-shout} 或 {$var|skeleton-repeat:3}
// ============================================================
Zandy_Template::registerFunction('skeleton-shout', function ($value, $params) {
    // $value = 当前表达式串；返回变换后的 PHP 表达式（引擎包 echo）
    return 'strtoupper(' . $value . ')';
});

Zandy_Template::registerFunction('skeleton-repeat', function ($value, $params) {
    // 参数包装约定（v1.12.0，扩展协议 §三）：引擎会剥掉整体包裹参数的引号，
    // $params 可能是裸值——$ 开头按表达式直通，其余自行补引号成字符串字面量；
    // 多参数用逗号分隔（不可用裸冒号，会被首冒号规则吞并）
    $times = $params !== '' ? (int)$params : 2;
    return 'str_repeat(' . $value . ', ' . $times . ')';
});

// ============================================================
// 3. 校验器插件：编译期模板校验（可选，示例为无操作占位）
// ============================================================
Zandy_Template::registerValidator(function ($templateSource) {
    // 示例：取消注释以禁止 TODO 标记进入编译
    // if (strpos($templateSource, 'TODO') !== false) {
    //     Zandy_Template::halt('模板含 TODO 标记，禁止编译', true);
    // }
});
