# Zandy_Template 插件目录

本目录包含 Zandy_Template 的内置插件和用户自定义插件。

## 目录结构

```
plugins/
├── README.md              # 本文件
├── builtin.php            # 内置插件（默认启用）
├── custom-loop.php        # 自定义循环指令插件示例
├── when-directive.php     # when/else-when/end-when 指令插件示例
├── date-format.php        # 日期格式化指令插件示例
└── ...                    # 其他插件
```

## 使用方式

### 方式 1：自动加载内置插件（推荐）

```php
require_once 'Template.php';
require_once 'plugins/builtin.php';  // 加载所有内置插件
```

### 方式 2：选择性加载插件

```php
require_once 'Template.php';
require_once 'plugins/custom-loop.php';  // 只加载 custom-loop 插件
require_once 'plugins/when-directive.php';  // 只加载 when 指令插件
```

### 方式 3：在应用初始化时加载

```php
// 在应用的 bootstrap 文件中
require_once 'Template.php';
Zandy_Template::loadBuiltinPlugins();  // 自动加载内置插件
```

## 内置插件说明

内置插件位于 `builtin.php`，包含以下插件：

1. **custom-loop** - 自定义循环指令（示例）
2. **when/else-when/end-when** - 自定义条件指令（示例）
3. **date-format** - 日期格式化指令（示例）
4. **debug-info** - 调试信息指令（示例）

## 开发自定义插件

参考 `examples/plugin_demo.php` 和 `examples/plugin_advanced_demo.php` 中的示例。

插件文件应该：
1. 检查 `Zandy_Template` 类是否已加载
2. 使用 `Zandy_Template::registerDirective()` 注册插件
3. 包含详细的注释说明

示例：

```php
<?php
/**
 * 自定义插件示例
 */

if (!class_exists('Zandy_Template')) {
    require_once __DIR__ . '/../Template.php';
}

// 注册插件
Zandy_Template::registerDirective('my-directive', function($content, $params, $context) {
    // 插件实现
}, 'after');
```
