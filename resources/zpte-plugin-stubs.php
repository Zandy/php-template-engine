<?php
/**
 * ZPTE 插件作者静态分析桩（PHPStan / Psalm / IDE 补全用）
 *
 * 用途：插件/桥作者在自己包里引用本文件（或将其加入 phpstan
 * scanFiles），获得引擎插件 API 与回调签名的精确补全与类型检查。
 * 引擎本体（Template.php）本身可被 PHPStan 直接分析——本文件补充的
 * 是"回调形态"与"运行时对象"的形状声明（源码里是 closure，无法
 * 从签名读出契约）。
 *
 * 纪律：全部 function_exists 包裹（永不产生运行时定义冲突）；
 * 与 extensions.md 插件契约 v1.0 同源维护。
 *
 * @see docs/extensions.md
 */

if (!function_exists('Zandy_Template_registerFunction_signature')) {
    /**
     * 过滤器回调契约：value 进、字符串/标量出；$params 为冒号后参数原文
     *（{$v|upper} / {$v|truncate:10} → params='10'）
     */
    function Zandy_Template_registerFunction_signature(
        string $name,
        callable $handler, // fn (mixed $value, string $params = ''): mixed
        string $position = 'after' // 'before'|'after'（链式次序）
    ): void {
    }
}

if (!function_exists('Zandy_Template_registerDirective_signature')) {
    /**
     * 指令回调契约：收 token 与产物写入器，返回 PHP 代码片段
     * $options: array{ contract?: 1, priority?: int }
     */
    function Zandy_Template_registerDirective_signature(
        string $name,
        callable $handler, // fn (array $token, callable $emit): string
        string $position = 'after', // 'before'|'after'
        array $options = array()
    ): void {
    }
}

if (!function_exists('Zandy_Template_registerValidator_signature')) {
    /**
     * 校验器回调契约：收源模板全文，发现问题调用
     * Zandy_Template::halt($msg, true)（编译期拦截的官方出口）
     */
    function Zandy_Template_registerValidator_signature(
        callable $validator // fn (string $templateSource): void
    ): void {
    }
}

if (!function_exists('Zandy_Template_loopMeta_shape')) {
    /**
     * $_zpte_loop 运行时对象形状（循环体内自动提供；嵌套经 parent 链）
     * @property int    $index      0 起索引
     * @property int    $iteration  1 起次数
     * @property int    $length     元素总数
     * @property bool   $first
     * @property bool   $last
     * @property bool   $even
     * @property bool   $odd
     * @property int    $remaining
     * @property object|null $parent 父循环对象（嵌套链）
     */
    function Zandy_Template_loopMeta_shape(): void {
    }
}
