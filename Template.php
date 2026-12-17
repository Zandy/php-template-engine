<?php
/**
 * ZPTE — Zandy PHP Template Engine（zpte.dev）
 * 引擎真身类：Zpte（v1.21.0 反转批；Zandy_Template 系为兼容别名，移除时机另行公告）
 * 单文件 · 零依赖 · HTML 注释语法（浏览器可直接预览）· PHP 5.6-8.6
 *
 * 历史沿革：20060211 创建（ZandyTemplate → 20070528 改名 Zandy_Template
 * → Zandy PHP Template Engine）；产物内 ZTE- 标识与 ztec_/ztec_ 技术前缀已正名（缓存目录前缀 zptec）
 * 为 Zandy Template Engine 的历史缩写，兼容保留
 *
 * @version $Id: Template.php 45318 2013-03-19 13:21:07Z zandy $
 * @author  : Zandy
 * 版权所有，违者必揪！
 */
//ini_set('display_errors', 1);
//error_reporting(E_ALL ^ E_NOTICE);
/**
 * 模板语法说明：
 *
 * 分隔符使用规范：
 * 1. 逻辑控制语句使用 <!--{ }--> (HTML 注释包裹，浏览器预览时不破坏结构)
 *    适用于：if, for, foreach, loop, switch, template, include, php, set 等
 *    示例：<!--{if $condition}-->, <!--{loop $items as $item}-->, <!--{template header.htm}-->
 *    块级语法：<!--{php}-->...<!--{/php}-->
 *
 * 2. 变量输出使用 { } (简洁，不破坏结构)
 *    适用于：{$var}, {$array['key']}, {|函数}, {time}, {now}, {date}, {echo}, {LANG} 等
 *    示例：{$user['name']}, {echo date('Y-m-d')}, {|date:'Y-m-d'}, {time}
 *    （{time}/{now}/{date}/{CONST_NAME} 自 v1.19.0 弃用——改用 {| 函数输出}，见 syntax.md）
 *
 * 模板示例：
 *
 * <!--{include tpl/header.htm}-->
 *
 * {$helloTPL}
 *
 * <!--{if $showContent}-->
 *     <p>内容显示</p>
 * <!--{/if}-->
 *
 * <!--{include tpl/footer.htm}-->
 *
 * 输出方式：
 * 1. include Zpte::outCache($tplFileName, $tplDir);
 * 2. echo Zpte::outHTML($tplFileName, $tplDir);
 * 3. eval(Zpte::outEval($tplFileName, $tplDir));
 *
 * 或者使用通用方法：
 * include_once(Zpte::out($tplName, $tplDir, '', false, ZPTE_CACHE_MOD_PHPC));
 * echo Zpte::out($tplName, $tplDir, '', false, ZPTE_CACHE_MOD_HTML);
 * eval(Zpte::out($tplName, $tplDir, '', false, ZPTE_CACHE_MOD_EVAL));
 *
 * 此文件最后有更多使用方法例子
 */
// {{{
#!defined('TPL_BASE_DIR')    && die('please define tpl const var TPL_BASE_DIR');
#!defined('TPL_DIR')         && die('please define tpl const var TPL_DIR');
#!defined('TPL_COMPILE_DIR') && die('please define tpl const var TPL_COMPILE_DIR');
// }}}
// 撞名受控报错（指纹自识，用户口径：守卫为引擎自己正常工作，非让位）——
// 进程内已有同名 Zpte 且指纹缺失/不符 → 拒载并说清该谁改；引擎绝不静默残废。
if (class_exists('Zpte', false)
    && (!defined('Zpte::ZPTE_ENGINE_ID') || Zpte::ZPTE_ENGINE_ID !== 'zpte-engine-id-1')) {
    die('ZPTE 致命错误：当前进程已存在同名类 Zpte 且非本引擎（自标识指纹缺失或不符）——请将宿主侧类改名后重试');
}
// 文件级自守卫（v1.21.0 反转批）：整个文件体收进条件壳——双重 include 时
// 第二次直接跳过（PHP ≤7.3 的类声明编译期提前绑定会在重 include 时 fatal，
// 早退守卫防不住，条件壳根治）；守卫为引擎自身正常工作，非让位宿主——
// 宿主撞真身名属宿主自理（受控报错），旧名撞名 class_alias 按语言语义警告。
if (!defined('ZPTE_LOADED')) {
    define('ZPTE_LOADED', true);
defined('ZPTE_CACHE_MOD_PHPC') || define('ZPTE_CACHE_MOD_PHPC', 1); // parsed a file and return the result file name
defined('ZPTE_CACHE_MOD_HTML') || define('ZPTE_CACHE_MOD_HTML', 2); // cache as a html file and return the html file name
defined('ZPTE_CACHE_MOD_EVAL') || define('ZPTE_CACHE_MOD_EVAL', 4); // parsed a file and return as a string for eval
defined('ZPTE_CACHE_MOD_HTML_CONTENTS') || define('ZPTE_CACHE_MOD_HTML_CONTENTS', 8); // cache as a html file and return the html file content
/**
 * 模板分隔符定义
 *
 * 设计原则：
 * - 逻辑控制语句使用 <!--{ }--> (HTML 注释包裹，浏览器预览时不破坏结构)
 *   适用于：if, for, foreach, loop, switch, template, include, php, set 等
 *   块级语法：<!--{php}-->...<!--{/php}-->
 * - 变量输出使用 { } (简洁，不破坏结构)
 *   适用于：{$var}, {$array['key']}, {|函数}, {time}, {now}, {date}, {LANG} 等
 */
// define 守卫：允许用户在 require 本文件之前预定义覆盖（定界符任意可配置）。
// 注意：覆盖值在首次编译时经 validateDelimiterConfig() 校验（空串/NUL 拒绝）
defined('ZPTE_DELIMITER_LOGIC_LEFT') || define('ZPTE_DELIMITER_LOGIC_LEFT', '<!--{'); // 逻辑控制语句左分隔符
defined('ZPTE_DELIMITER_LOGIC_RIGHT') || define('ZPTE_DELIMITER_LOGIC_RIGHT', '}-->'); // 逻辑控制语句右分隔符
defined('ZPTE_DELIMITER_VAR_LEFT') || define('ZPTE_DELIMITER_VAR_LEFT', '{'); // 变量输出左分隔符
defined('ZPTE_DELIMITER_VAR_RIGHT') || define('ZPTE_DELIMITER_VAR_RIGHT', '}'); // 变量输出右分隔符

// 编译产物世代号——不是项目发布版本（两者独立）。
// 判断标准：这条变更会不会让同一个模板编译出不同的 PHP 代码？
// 会 → 必须 bump（否则升级后旧键缓存带病运行）；不会 → 保持；拿不准 → bump。
// 值采用 Unix 时间戳（秒）：bump 时取当前秒（date +%s）写入，同一天多次
// 变更也不会撞值，且严格递增。首个时间戳世代涵盖本轮评审批次全部编译修复
// （is 测试组合语义/混合写法守卫/链式编译/eval 兜底语法检查）。
// v1.19.0 bump：{| 函数输出} 新语法（原按字面输出的 {|…} 改编译为 echo 调用）
// + for-else 语义修正（循环结束标记 → 空态分支，for 产物引入迭代标志）。
define('ZPTE_COMPILER_VERSION', '1797382140'); // v1.22.0 世代 bump：组件 cache/defer 编译产物新增运行时守卫与缓存保护，旧产物全量隔离自愈；
// 上一世代（v1.21.0）：发射物实现类名/守卫常量名翻 Zpte*（Zandy_Template::halt→Zpte::halt 等），
// 旧产物缓存键全量隔离自愈；上一次 bump：默认产物形态 heredoc → quote


/**
 * ZPTE 结构化错误异常（tpl_error_mode = 'exception' 时替代 halt/exit）
 *
 * 携带结构化诊断载荷（码/行号/建议/片段），调用方可捕获后自行决定
 * 展示形态——对齐主流模板引擎的异常体系（诊断展示是应用层的职责）。
 * halt 默认行为不变（503 头 + 脱敏 + echo + exit 255）。
 */
class ZpteError extends Exception
{
    /** @var string 规范诊断码（ZPTE1xx） */
    public $zpteCode;
    /** @var string 历史码（ZTE1xx；仅异常载荷保留，validateDetailed 输出已移除该字段） */
    public $legacyCode;
    /** @var int 模板行号（0 = 未知） */
    public $templateLine;
    /** @var string 修复建议（当前语言） */
    public $suggestion;
    /** @var string 诊断片段（源模板行） */
    public $snippet;

    public function __construct($message, $code = 0, $legacyCode = '', $templateLine = 0, $suggestion = '', $snippet = '')
    {
        parent::__construct($message, 0);
        $this->zpteCode = (string)$code;
        $this->legacyCode = (string)$legacyCode;
        $this->templateLine = (int)$templateLine;
        $this->suggestion = (string)$suggestion;
        $this->snippet = (string)$snippet;
    }
}

/**
 * 内部流守卫：替代生成器 try/finally——PHP 5.6/7.0 在生成器体内 exit 时，
 * finally 会触发额外的 Cannot resume an already running generator；析构清理无此问题。
 */
class ZpteStreamGuard
{
    /** @var string|null 当前拥有的流 ID；正常完成时置 null */
    public $id;

    public function __construct($id)
    {
        $this->id = $id;
    }

    public function __destruct()
    {
        if ($this->id !== null && function_exists('zpte_defer_end_stream')) {
            $id = $this->id;
            $this->id = null;
            zpte_defer_end_stream($id, true);
        }
    }
}


// 设置默认时区（仅 PHP 5.6 及以下版本需要，PHP 7.0+ 会自动使用 UTC）
if (version_compare(PHP_VERSION, '7.0.0', '<') && empty(ini_get('date.timezone'))) {
    // 在 PHP 5.6 中，如果未设置时区，使用 date() 函数会触发警告
    // 优先检查是否已通过代码设置时区（使用 @ 抑制可能的警告）
    $timezone = @date_default_timezone_get();
    if (empty($timezone)) {
        // 如果未设置时区，默认使用 UTC
        date_default_timezone_set('UTC');
    } else {
        // 如果已通过代码设置时区，确保时区被正确设置（避免警告）
        date_default_timezone_set($timezone);
    }
}

class Zpte
{
    /** 自标识指纹（撞名受控报错用；v1.21.0 反转后随真身保留） */
    const ZPTE_ENGINE_ID = 'zpte-engine-id-1';
    /** 实例工厂：Zpte::engine(array('tplDir' => ...)) → 引擎实例 */
    public static function engine($config = array())
    {
        return new ZpteEngine(is_array($config) ? $config : array());
    }
    /**
     * 构造函数（PHP 5+）
     *
     * Zpte 类使用静态方法，构造函数为空。
     * 保留此方法以支持实例化语法（虽然不推荐）。
     *
     * @return void
     */
    public function __construct()
    {
    }

    // {{{ 插件系统

    /**
     * 插件注册表
     *
     * 存储用户注册的自定义指令和函数插件。
     * 插件分为两类：
     * - directives_before: 在核心功能之前执行的指令插件
     * - directives_after: 在核心功能之后执行的指令插件
     * - functions_before: 在核心功能之前执行的函数插件
     * - functions_after: 在核心功能之后执行的函数插件
     *
     * @var array
     * @access private
     * @static
     */
    private static $plugins = [
        'directives_before' => [],  // 在核心功能之前执行的指令插件
        'directives_after' => [],   // 在核心功能之后执行的指令插件
        'functions_before' => [],   // 在核心功能之前执行的函数插件
        'functions_after' => [],     // 在核心功能之后执行的函数插件
        'validators' => [],          // 插件验证回调（在插件处理之前执行）
        'directives_meta' => [],     // 指令注册元数据（弃用标记等）
        'functions_meta' => [],      // 函数注册元数据（弃用标记等）
    ];

    /** @var array 本进程已收集的弃用通知（业界通行 deprecation 通道） */
    private static $deprecations = array();
    /** @var array 已触发去重集（同键只触发一次 E_USER_DEPRECATED） */
    private static $deprecationsNotified = array();

    /**
     * 记录弃用通知（业界通行 deprecation 通道）
     *
     * 双通道：① trigger_error(E_USER_DEPRECATED)——尊重应用的
     * error_reporting/自设 handler；② 内部收集器
     * getDeprecations() 供 debug-bar/CI 程序化消费。同键去重（每进程一次）。
     *
     * @param string $key 去重键（如 'output:time'、'directive:指令名'）
     * @param string $message 弃用文案（含 since/替代写法）
     * @return void
     * @access public
     * @static
     */
    public static function addDeprecation($key, $message)
    {
        $key = (string)$key;
        if (isset(self::$deprecationsNotified[$key])) {
            return;
        }
        self::$deprecationsNotified[$key] = true;
        self::$deprecations[] = array('key' => $key, 'message' => $message);
        @trigger_error('ZPTE deprecated: ' . $message, E_USER_DEPRECATED);
    }

    /**
     * 获取本进程收集的弃用通知（debug-bar / CI 消费）
     * @return array array(0 => array('key','message'), ...)
     * @access public
     * @static
     */
    public static function getDeprecations()
    {
        return self::$deprecations;
    }

    /**
     * 清空弃用通知收集器（测试/长驻进程分段消费用）
     * @return void
     * @access public
     * @static
     */
    public static function clearDeprecations()
    {
        self::$deprecations = array();
        self::$deprecationsNotified = array();
    }

    /**
     * 核心弃用映射（引擎内置语法——指令与输出形态——的弃用标记）
     *
     * 键即 getDeprecations() 的去重键：'directive:指令名' / 'output:输出形态'。
     * 当前条目：{time}/{now}/{date "格式"} 三个散装时间输出形态与 {CONST_NAME}
     * 常量输出形态，自 v1.19.0 由 {| 函数输出} 取代——当前版本保留功能 +
     * 编译期通知，下一个 MINOR 移除：
     * - time → {|time}
     * - now  → {|date:'Y-m-d H:i:s'}（PHP 无 now() 函数，{now} 是引擎自造词）
     * - date → {|date:'格式'}
     * - const → {|constant:'NAME'}（函数通道）/ {'NAME'|constant}（过滤器通道）
     *   / {echo constant('NAME')}（表达式形态）——三种写法并存
     *
     * for-else 不在映射内：v1.19.0 其语义已修正为循环空态分支（与
     * loop-else / foreach-else 统一），不再是误导形态，不弃用。
     *
     * @var array 去重键 → array('since','use','form','message')
     */
    private static $coreDeprecations = array(
        'output:time' => array(
            'since' => '1.19.0',
            'use' => '{|time}',
            'form' => '{time}',
            'message' => '将在下一个 MINOR 版本移除，请改用函数输出语法 {|time}。',
        ),
        'output:now' => array(
            'since' => '1.19.0',
            'use' => "{|date:'Y-m-d H:i:s'}",
            'form' => '{now}',
            'message' => '{now} 是引擎自造词（PHP 无 now() 函数），将在下一个 MINOR 版本移除，请改用 {|date:\'Y-m-d H:i:s\'}。',
        ),
        'output:date' => array(
            'since' => '1.19.0',
            'use' => "{|date:'Y-m-d'}",
            'form' => '{date "格式"}',
            'message' => '将在下一个 MINOR 版本移除，请改用函数输出语法 {|date:\'格式\'}。',
        ),
        'output:const' => array(
            'since' => '1.19.0',
            'use' => "{|constant:'NAME'} / {'NAME'|constant} / {echo constant('NAME')}",
            'form' => '{CONST_NAME}',
            'message' => '将在下一个 MINOR 版本移除，请改用 {|constant:\'常量名\'}（函数通道）、{\'常量名\'|constant}（过滤器通道）或 {echo constant(\'常量名\')}。',
        ),
    );

    /**
     * 核心弃用检查（编译期使用到弃用的内置语法时触发）
     * @param string $key 弃用键（'directive:指令名' / 'output:输出形态'）
     * @return void
     * @access private
     * @static
     */
    private static function noticeCoreDeprecation($key)
    {
        if (isset(self::$coreDeprecations[$key])) {
            $meta = self::$coreDeprecations[$key];
            $msg = '语法 ' . $meta['form'] . '（自 ' . $meta['since'] . ' 弃用，改用 ' . $meta['use'] . '）：' . $meta['message'];
            self::addDeprecation($key, $msg);
        }
    }

    /**
     * 是否启用指令结构验证
     *
     * 默认启用验证，可以在生产环境中关闭以提高性能。
     * 建议在开发环境中启用，在生产环境中关闭（如果模板已经稳定）。
     *
     * @var bool
     */
    private static $enableValidation = true;

    /**
     * 默认输出转义上下文（v1.17.0 安全默认值开关）
     *
     * '' = 关闭（历史行为，转义为 opt-in：autoescape 块）；'html'/'js'/
     * 'url'/'css' = 全部输出以该上下文垫底转义——{$var} 默认转义，
     * autoescape 块照常覆盖上下文，{$var|raw} 逐输出豁免（过滤器链含
     * raw 即免转义，既有机制）。siteConf tpl_default_escape 键等效。
     *
     * @var string
     */
    private static $defaultEscape = '';

    /**
     * 设置默认输出转义上下文（v1.17.0）
     *
     * @param string $ctx 'html'|'js'|'url'|'css'，'' 或 null 关闭（历史行为）
     * @return void 未知上下文 trigger_error 并忽略
     * @access public
     * @static
     */
    public static function setDefaultEscape($ctx)
    {
        $ctx = strtolower(trim((string)$ctx));
        if ($ctx !== '' && !in_array($ctx, array('html', 'js', 'url', 'css'), true)) {
            trigger_error("setDefaultEscape: 未知转义上下文 '{$ctx}'（允许 html/js/url/css 或空串关闭），已忽略", E_USER_WARNING);
            return;
        }
        self::$defaultEscape = $ctx;
    }

    /**
     * 读取默认输出转义上下文（v1.17.0）
     *
     * @return string ''（关闭）或 html/js/url/css
     * @access public
     * @static
     */
    public static function getDefaultEscape()
    {
        return self::$defaultEscape;
    }

    /**
     * 片段缓存外部存储钩子（v1.17.0 存储委托）
     *
     * null = 默认文件存储（历史行为）；array{exists,read,write} 三个
     * 可调用 = 外部存储（PSR-16 适配见 zpte-cache-psr16 桥）：
     *   exists(string $file): bool
     *   read(string $file): string|false   （serialize 形态原文）
     *   write(string $file, string $raw): bool
     * 键 = 片段缓存文件路径（适配器可自行映射）；进程内 memo 在外部
     * 存储模式下自动旁路（文件 mtime 缺失）。
     *
     * @var array|null
     */
    private static $fragmentStoreHooks = null;

    /**
     * 注册片段缓存外部存储钩子（v1.17.0）
     *
     * @param array|null $hooks array{exists:callable,read:callable,write:callable} 或 null 撤销
     * @return void 缺钩子/不可调用时 trigger_error 并忽略
     * @access public
     * @static
     */
    public static function setFragmentCacheStore($hooks)
    {
        if ($hooks === null) {
            self::$fragmentStoreHooks = null;
            return;
        }
        foreach (array('exists', 'read', 'write') as $k) {
            if (!isset($hooks[$k]) || !is_callable($hooks[$k])) {
                trigger_error("setFragmentCacheStore: 缺少可调用的 '{$k}' 钩子，已忽略", E_USER_WARNING);
                return;
            }
        }
        self::$fragmentStoreHooks = $hooks;
    }

    /**
     * 读取片段缓存存储钩子（fragment-cache.php 委托函数内部消费）
     *
     * @return array|null
     * @access public
     * @static
     */
    public static function fragmentStoreHooks()
    {
        return self::$fragmentStoreHooks;
    }

    /**
     * 片段缓存运行时状态（v1.17.0 $GLOBALS 演变阶段 D）
     *
     * 原 $GLOBALS 五键（__fragment_cache_blocks / __zpte_fragment_tpl_file /
     * __zpte_fragment_tpl_file_prev / __zpte_skip_postprocess_fragment_cache /
     * __zpte_parsing_fragment_cache）迁入静态注册表——快照/重入保护语义不变
     * （snapshotParseGlobals/restoreParseGlobals 改对本表操作）。产物不直接
     * 触碰这些键（实证 emit 内零触点），状态协调发生在引擎与插件函数之间。
     *
     * @var array
     */
    private static $fragmentRuntimeState = array();

    /**
     * 片段运行时状态读取（fragment-cache 插件内部消费——勿外部依赖）
     *
     * @param string $key     状态键
     * @param mixed  $default 未设置时的默认值
     * @return mixed
     * @access public
     * @static
     */
    public static function fragmentRuntimeGet($key, $default = null)
    {
        return isset(self::$fragmentRuntimeState[$key]) ? self::$fragmentRuntimeState[$key] : $default;
    }

    /**
     * 片段运行时状态写入
     *
     * @param string $key   状态键
     * @param mixed  $value 值
     * @return void
     * @access public
     * @static
     */
    public static function fragmentRuntimeSet($key, $value)
    {
        self::$fragmentRuntimeState[$key] = $value;
    }

    /**
     * 片段运行时状态键移除
     *
     * @param string $key 状态键
     * @return void
     * @access public
     * @static
     */
    public static function fragmentRuntimeUnset($key)
    {
        unset(self::$fragmentRuntimeState[$key]);
    }

    /**
     * CLDR 基数类别判定（trans ICU 复数，v1.17.0）
     *
     * 按 locale 返回 'zero'|'one'|'two'|'few'|'many'|'other'。
     * 规则覆盖常用语系（CLDR plurals.xml 的整数/小数主干的工程简化形）：
     *   无复数系（zh/ja/ko/th/vi/id/ms）恒 other；阿拉伯语六档；
     *   俄/乌/波兰 slavic 三/四档；法系 one 含 0；英/德/西/意系 n=1 one；
     *   葡系 0-1 one。未知 locale 回落英文式（n=1 → one）。
     *
     * @param string $locale 语言码（zh_CN/ru/EN 大小写与下划线不敏感）
     * @param mixed  $number count 表达式求值结果（整数或小数）
     * @return string 类别名
     * @access public
     * @static
     */
    public static function transPluralCategory($locale, $number)
    {
        $n = abs((float)$number);
        $i = (int)$n;
        $dec = ('' . $n);
        $dot = strpos($dec, '.');
        $v = ($dot === false) ? 0 : (strlen($dec) - $dot - 1);
        $base = strtolower(substr(trim((string)$locale), 0, 2));
        switch ($base) {
            case 'zh': case 'ja': case 'ko': case 'th': case 'vi': case 'id': case 'ms':
                return 'other';
            case 'ar':
                if ($n === 0.0) {
                    return 'zero';
                }
                if ($n === 1.0) {
                    return 'one';
                }
                if ($n === 2.0) {
                    return 'two';
                }
                $r = (int)fmod($n, 100);
                if ($r >= 3 && $r <= 10) {
                    return 'few';
                }
                if ($r >= 11 && $r <= 99) {
                    return 'many';
                }
                return 'other';
            case 'ru': case 'uk':
                if ($v === 0) {
                    $r = $i % 10;
                    $c = $i % 100;
                    if ($r === 1 && $c !== 11) {
                        return 'one';
                    }
                    if ($r >= 2 && $r <= 4 && ($c < 12 || $c > 14)) {
                        return 'few';
                    }
                    return 'many';
                }
                return 'other';
            case 'pl':
                if ($v === 0) {
                    if ($i === 1) {
                        return 'one';
                    }
                    $r = $i % 10;
                    $c = $i % 100;
                    if ($r >= 2 && $r <= 4 && ($c < 12 || $c > 14)) {
                        return 'few';
                    }
                    return 'many';
                }
                return 'other';
            case 'fr':
                return ($i === 0 || $i === 1) ? 'one' : 'other';
            case 'pt':
                return ($n >= 0.0 && $n < 2.0 && $v === 0) ? 'one' : 'other';
            case 'es': case 'it': case 'de': case 'nl': case 'sv': case 'da': case 'nb': case 'no':
                return ($n === 1.0) ? 'one' : 'other';
            default:
                return ($n === 1.0) ? 'one' : 'other';
        }
    }

    /**
     * 变体挑选（trans ICU 复数）：类别命中且变体非空 → 该变体；
     * 否则回退 other；other 缺失 → 空串（上层回落语言包字符串）
     *
     * @param array  $variants 类别 → 变体文本
     * @param string $category transPluralCategory 的类别名
     * @return string
     * @access public
     * @static
     */
    public static function transPickVariant($variants, $category)
    {
        if (isset($variants[$category]) && $variants[$category] !== '') {
            return $variants[$category];
        }
        return isset($variants['other']) ? $variants['other'] : '';
    }

    /**
     * 解析生效的默认转义上下文（static 设置优先，siteConf 键兜底）
     *
     * @return string ''（关闭）或 html/js/url/css
     * @access public
     * @static
     */
    public static function resolveDefaultEscapeCtx()
    {
        $ctx = self::$defaultEscape;
        if ($ctx === '' && self::siteConfValue('tpl_default_escape') !== null) {
            $ctx = strtolower(trim((string)self::siteConfValue('tpl_default_escape')));
        }
        return in_array($ctx, array('html', 'js', 'url', 'css'), true) ? $ctx : '';
    }

    /**
     * 最近一次 token 编译的 source map（产物行号 → 模板行号）
     *
     * 每次核心编译（compileViaTokensCore）覆盖写入；
     * 通过 getLastSourceMap() 读取，供调试与产物行回溯定位。
     *
     * @var array
     * @access public
     * @static
     */
    public static $lastSourceMap = array();

    /**
     * 目录存在性 memo（mkdir 热路径优化）
     *
     * 记录已确认存在的目录路径，渲染热路径跳过 file_exists/递归 mkdir
     * 的 4-5 次 stat/调用。失效自愈：目录被外部删除（清缓存/部署窗口）
     * 时，buildCacheArtifactPath 的 is_dir 复检会重置本 memo 并重建
     * 目录树（15173d2 曾因 memo 跨外部删除失效导致 halt，本机制为其回归锁）。
     *
     * @var array
     * @access private
     * @static
     */
    private static $dirExistMemo = array();

    /**
     * 词法错误延迟标志（P3 物化模式）
     *
     * 编译主循环前置物化 token 流（iterator_to_array）时置位：词法器
     * 的未闭合错误不即时 halt，改产 lex_error token，由编译主循环按
     * token 顺序处理——保持「内核参数检查先于词法未闭合」的诊断顺序
     *（L1 翻转锁定：物化若即时 halt 会让词法错误抢跑内核检查）。
     *
     * @var bool
     * @access private
     * @static
     */
    private static $lexDeferError = false;

    /**
     * 编译产物 → source map 注册表（M11 嵌套错误定位）
     *
     * 子模板在渲染父模板期间编译会覆盖 $lastSourceMap；以产物路径为键
     * 保存各自映射，wrapTemplateError 可按异常文件反查对应模板的行号。
     *
     * @var array
     * @access private
     * @static
     */
    private static $sourceMapRegistry = array();

    /**
     * 编译锁降级告警去重表（D-09）：已告警的产物路径 => true
     * （按进程+路径去重，防并发降级时日志刷屏）
     *
     * @var array
     * @access private
     * @static
     */
    private static $lockDegradeLogged = array();

    /**
     * 运行期模板包含栈（D-08）：template 指令嵌套包含的产物路径栈，
     * 用于包含环/深度检测（pushTemplateInclude/popTemplateInclude）
     *
     * @var array
     * @access private
     * @static
     */
    private static $templateIncludeStack = array();

    /**
     * 告警邮件频控状态（v1.10.0）：上次告警签名与时间（同签名窗口期去重）
     *
     * @var string
     * @access private
     * @static
     */
    private static $lastAlarmSignature = '';

    /** @var int 上次告警时间戳 */
    private static $lastAlarmTime = 0;

    /**
     * 超全局变量访问的编译期检测模式（沙箱模式使用）
     *
     * $GLOBALS 与 $_* 家族同等危险（可经 siteConf 读取模板目录、数据库口令等），
     * 历史模式遗漏 $GLOBALS 导致 `<!--{if $GLOBALS["siteConf"]...}-->` 直通。
     */
    const ZPTE_SUPERGLOBAL_PATTERN = '/\$_(GET|POST|REQUEST|SERVER|COOKIE|FILES|ENV|SESSION)\b|\$GLOBALS\b/';
    /** @var string 旧名兼容别名（ZPTE 正名批，等值保留）
     *  @deprecated 请用 ZPTE_SUPERGLOBAL_PATTERN（将随退役段移除） */
    const ZTE_SUPERGLOBAL_PATTERN = self::ZPTE_SUPERGLOBAL_PATTERN;

    /**
     * 扩展协议版本（v1.11.0，P5-6）
     *
     * 三个扩展点（registerDirective/registerFunction/registerValidator）
     * 的契约版本：1.x 内向后兼容（handler 签名/context 字段/挂点语义
     * 不破坏变更），插件可声明兼容的协议版本。
     */
    /** 扩展协议版本 */
    const ZPTE_EXTENSION_PROTOCOL_VERSION = '1.0';

    /**
     * 预编译的正则表达式模式缓存
     *
     * 用于缓存所有预编译的正则表达式模式，避免重复编译。
     * 在第一次调用 parse() 时初始化，之后一直使用缓存。
     *
     * @var array|null
     * @access private
     * @static
     */
    private static $compiledPatterns = null;

    /**
     * 定界符形态标记（validateDelimiterConfig 计算，首次使用时）
     *
     * 消歧决策用：
     * - logicLeftEndsWithVarLeft：包含形态（LOGIC_LEFT 以 VAR_LEFT 结尾，如
     *   <!--{ 含 {、[[{ 含 {）——VAR 候选嵌在 LOGIC 候选内部
     * - delimitersAmbiguous：同位或包含形态（LOGIC_LEFT === VAR_LEFT，或包含
     *   形态）——LOGIC 候选不成立时允许回退 VAR/文本
     *
     * @var array|null null=尚未校验
     */
    private static $delimiterShape = null;
    // }}}

    /**
     * 错误处理函数：输出错误信息并终止脚本执行
     *
     * 当模板引擎遇到严重错误时调用此方法，会：
     * 1. 设置 HTTP 503 状态码
     * 2. 输出错误信息
     * 3. 可选择发送告警邮件
     * 4. 终止脚本执行
     *
     * @param string $msg 错误信息
     * @param bool $send_email 是否发送告警邮件（默认 false）
     * @return void 此方法不会返回，会终止脚本执行
     */
    /**
 * halt/错误页面文案的 HTML 转义（A4 统一：显示用转义单一出口）
 *
 * 统一 ENT_QUOTES + UTF-8：历史实现部分调用缺参（默认 ENT_COMPAT 不转义
 * 单引号），错误文案含单引号路径时属性上下文存在注入面。仅用于引擎
 * 自产文案的显示转义；产物内运行时输出转义（用户数据）不经过本方法。
 *
 * @param mixed $value 任意标量（强转 string）
 * @return string HTML 转义后的文本
 * @access private
 * @static
 */
private static function escapeHaltHtml($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

    /**
     * 终止引擎执行并输出错误
     *
     * @param string $msg 错误消息
     * @param bool $send_email 是否发送告警邮件
     * @return void
     * @access public
     * @static
     */
    /**
     * 读取站点配置的统一入口（v1.16.0 第一阶段：形态 A 读取主路径收敛）
     *
     * 等价于历史内联形态 isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array()。
     * 语义边界：本方法无法表达"键是否存在"（不存在返回空数组）——存在性判断
     * （isset($GLOBALS['siteConf'])）与键级 isset 各处保留原样（语义需要），
     * 静态 API 退役整体治理另行公告。
     *
     * @return array 站点配置数组（未设置时返回空数组）
     * @access public（插件生态复用：fragment-cache 等）
     * @static
     */
    public static function getSiteConf()
    {
        return isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array();
    }

    /**
     * 读取单个站点配置项（站点配置访问器，v1.17.0 \$GLOBALS 演变阶段 A）
     *
     * 引擎内部读取统一走本方法——\$GLOBALS 直读收敛到 getSiteConf 单点。
     * 外部写入通道（直接写 $GLOBALS['siteConf']）保持兼容：本方法实时
     * 读取，写侧无需变更即可被引擎感知。
     *
     * @param string $key     配置键
     * @param mixed  $default 未设置时的默认值
     * @return mixed
     * @access public
     * @static
     */
    public static function siteConfValue($key, $default = null)
    {
        $conf = self::getSiteConf();
        return isset($conf[$key]) ? $conf[$key] : $default;
    }

    /**
     * 写入单个站点配置项（站点配置访问器，v1.17.0 \$GLOBALS 演变阶段 A）
     *
     * 键级写入（不整表覆盖）——桥/宿主推荐入口，替代直接写
     * $GLOBALS['siteConf']（键级写在 PHP 8.1+ 的 $GLOBALS 限制下仍合法，
     * 且收敛写入面）。
     *
     * @param string $key   配置键
     * @param mixed  $value 值
     * @return void
     * @access public
     * @static
     */
    public static function setSiteConfValue($key, $value)
    {
        if (!isset($GLOBALS['siteConf']) || !is_array($GLOBALS['siteConf'])) {
            $GLOBALS['siteConf'] = array();
        }
        $GLOBALS['siteConf'][$key] = $value;
    }

    /**
     * 清除单个站点配置项（恢复默认语义——比"写 null"更清晰）
     *
     * 配置读取走 isset 两态：键不存在 = 引擎默认值。本方法把键从
     * siteConf 中移除（真正"没有"），与 setSiteConfValue 组成写/清对。
     *
     * @param string $key 配置键
     * @return void
     * @access public
     * @static
     */
    public static function clearSiteConfValue($key)
    {
        if (isset($GLOBALS['siteConf']) && is_array($GLOBALS['siteConf'])) {
            unset($GLOBALS['siteConf'][$key]);
        }
    }

    /**
     * 清除编译产物缓存（zptec 子树）
     *
     * 部署后/开发期全量重编译的运维入口；与片段缓存清理
     * （zpte_clear_cache_by_tag / zpte_clear_all_fragment_cache）互补——
     * 本方法只清编译产物（cacheDir/zptec/），不触碰片段缓存与其他文件。
     *
     * @param string $cacheDir 缓存目录（空 = 回退 siteConf.tplCacheBaseDir）
     * @param string $tplFileName 模板名（空 = 全部产物；非空 = 仅该模板的产物）
     * @return int 清除的产物文件数
     * @access public
     * @static
     */
    public static function clearCache($cacheDir = '', $tplFileName = '')
    {
        if ($cacheDir === '') {
            $cacheDir = self::siteConfValue('tplCacheBaseDir', '');
        }
        if ($cacheDir === '') {
            return 0;
        }
        $root = rtrim($cacheDir, '/') . '/zptec/';
        if (!is_dir($root)) {
            return 0;
        }
        $count = 0;
        $rii = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($rii as $file) {
            if (!$file->isFile()) {
                continue;
            }
            // 按模板名过滤：产物文件名形如 <tpl>.<hash>.php[.lock/.md5]
            if ($tplFileName !== '' && strpos($file->getFilename(), $tplFileName . '.') !== 0) {
                continue;
            }
            if (@unlink($file->getPathname())) {
                $count++;
            }
        }
        // 清理空目录（CHILD_FIRST 保证子目录先空）
        $dirs = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($dirs as $dir) {
            if ($dir->isDir()) {
                @rmdir($dir->getPathname());
            }
        }
        return $count;
    }

    /**
     * 批量写入站点配置（键级合并，不覆盖未列出的键）
     *
     * @param array $conf 键值对
     * @return void
     * @access public
     * @static
     */
    public static function setSiteConf($conf)
    {
        foreach ((array)$conf as $k => $v) {
            self::setSiteConfValue($k, $v);
        }
    }

    /**
     * 读取站点配置原始形态（未设置返回 null，设置返回数组）
     *
     * 与 getSiteConf() 的差异：不把"未设置"折叠成空数组——需要区分
     * "宿主未配置"与"配置为空数组"的读点使用本方法（变量注入 isset
     * 语义守护）。引擎内部（含 Engine 实例类）$GLOBALS['siteConf']
     * 直读收敛到本方法与 getSiteConf/setSiteConfValue 三个单点。
     * 生态侧通常无需使用（高级形态）。
     *
     * @return array|null
     * @access public
     * @static
     */
    public static function siteConfRaw()
    {
        return isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
    }

    /**
     * 是否生产环境（ON_PRODUCT 旗标访问器）
     *
     * 实时读取 $GLOBALS['ON_PRODUCT']——宿主在引擎加载后设置仍被感知
     * （迟绑定 BC 通道契约）。未设置或假值返回 false。
     *
     * @return bool
     * @access public
     * @static
     */
    public static function onProduct()
    {
        return isset($GLOBALS['ON_PRODUCT']) && $GLOBALS['ON_PRODUCT'] ? true : false;
    }

    /**
     * 服务器主机名（server_host 旗标访问器）
     *
     * 实时读取 $GLOBALS['server_host']，未设置返回空串。错误呈现
     * 场景使用（诊断信息附注宿主标识）。
     *
     * @return string
     * @access public
     * @static
     */
    public static function serverHost()
    {
        return isset($GLOBALS['server_host']) ? $GLOBALS['server_host'] : '';
    }

    /**
     * 动态全局变量读取（白名单模式等按名读取场景）
     *
     * 与 siteConfValue 同构：键存在返回值，否则返回默认值。
     * 收敛引擎内部 $GLOBALS[$key] 形态的动态直读。
     *
     * @param string $key    全局变量名
     * @param mixed  $default 未设置时的默认值
     * @return mixed
     * @access public
     * @static
     */
    public static function globalValue($key, $default = null)
    {
        return isset($GLOBALS[$key]) ? $GLOBALS[$key] : $default;
    }


    public static function halt($msg, $send_email = false)
    {
        @header('HTTP/1.1 503 Service Temporarily Unavailable');
        @header('Status: 503 Service Temporarily Unavailable');
        if ($send_email) {
            self::sendAlarmEmail($msg, E_ERROR);
        }
        // V2-10：生产模式（tpl_debug 关闭）错误页脱敏——
        // 完整诊断先写 error_log（运维可查），页面只输出绝对路径已替换的诊断，
        // 避免向终端用户泄露部署目录结构。开发模式保持原文（调试便利）。
        if (!self::isDebugMode()) {
            @error_log('Zpte halt: ' . strip_tags((string)$msg));
            $msg = self::redactAbsolutePaths($msg);
        }
        echo $msg;
        // 退出码 255：halt 语义为"模板渲染失败"。
        // 历史 die() 退出码 0，导致测试套件中途中止也被 CI 报成通过（评审 S8 的核心失败模式）
        exit(255);
    }

    /* ==================== 错误消息目录与结构化诊断（i18n / 异常模式） ====================
     *
     * 设计（ZPTE 错误体系现代化，见 CHANGELOG「未发布」）：
     *   - tpl_error_lang：错误文案语言，'zh'（默认）| 'en'——目录化单源，
     *     halt / validateDetailed 共用；非法值回退 zh（文档化口径）。
     *   - tpl_error_mode：'halt'（默认，行为逐字不变）| 'exception'——
     *     结构化诊断改抛 ZpteError（携带码/行号/建议/片段），
     *     展示归调用方（对齐主流模板引擎异常体系）。
     *   - 码族：ZPTE1xx 规范码（本批正名）；legacy_code 过渡字段已到期移除
     *     （v1.20.1——原声明一个 minor 周期，消费方按 code 匹配）。
     *   - 文案目录只覆盖 ZPTE1xx 结构诊断族；其余 halt 文案暂维持中文
     *     原文（增量收录，未收录项不受语言配置影响）。
     */

    /** @var array 结构诊断消息目录（内部键为历史码 ZTE1xx 含变体后缀 → zh/en 模板，
     *  {占位符} 由 params 填充；对外输出码统一为规范码 ZPTE1xx） */
    private static $structMessageCatalog = array(
        'ZTE101' => array(
            'zh' => '模板语法错误：以下块指令未闭合（缺少对应的闭合标签）：{parts}',
            'en' => 'Template syntax error: the following block directives are unclosed (missing closing tags): {parts}',
        ),
        'ZTE102' => array(
            'zh' => '模板语法错误：多余的 \'{name}\' 指令（第 {line} 行），没有对应的开启指令',
            'en' => 'Template syntax error: unexpected directive \'{name}\' (line {line}): no matching opening directive',
        ),
        'ZTE103' => array(
            'zh' => '模板语法错误：交错嵌套——\'{name}\'（第 {line} 行）与最近未闭合的 \'{top}\'（第 {topline} 行）不匹配，块嵌套必须后开先闭',
            'en' => 'Template syntax error: interleaved nesting — \'{name}\' (line {line}) does not match the nearest unclosed \'{top}\' (line {topline}); blocks must close in reverse order of opening',
        ),
        'ZTE104A' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）必须在 \'if\' 块内',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) must be inside an \'if\' block',
        ),
        'ZTE105A' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）位于 \'{top}\'（第 {topline} 行）内——循环的空态分支应使用专用标记 loop-else/foreach-else/for-else；条件分支必须放在 \'if\' 块内',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) is inside \'{top}\' (line {topline}) — loops take dedicated empty-state markers loop-else/foreach-else/for-else; conditional branches must live inside an \'if\' block',
        ),
        'ZTE104B' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）必须在 \'if\' 块内（最近未闭合的是 \'{top}\'，第 {topline} 行）',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) must be inside an \'if\' block (nearest unclosed: \'{top}\', line {topline})',
        ),
        'ZTE104C' => array(
            'zh' => '模板语法错误：同一 if 块内重复的 \'else\'（第 {line} 行）',
            'en' => 'Template syntax error: duplicate \'else\' within the same if block (line {line})',
        ),
        'ZTE104D' => array(
            'zh' => '模板语法错误：\'elseif\'（第 {line} 行）不得出现在 \'else\' 之后',
            'en' => 'Template syntax error: \'elseif\' (line {line}) must not appear after \'else\'',
        ),
        'ZTE106A' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）必须直接位于 \'switch\' 块内',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) must be directly inside a \'switch\' block',
        ),
        'ZTE106B' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）必须是 \'switch\' 的直接子块（最近未闭合的是 \'{top}\'，第 {topline} 行）',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) must be a direct child of \'switch\' (nearest unclosed: \'{top}\', line {topline})',
        ),
        'ZTE107' => array(
            'zh' => '模板语法错误：同一 switch 块内重复的 \'{name}\'（第 {line} 行）',
            'en' => 'Template syntax error: duplicate \'{name}\' within the same switch block (line {line})',
        ),
        'ZTE100A' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）必须位于 loop/foreach/for/switch 块内',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) must be inside a loop/foreach/for/switch block',
        ),
        'ZTE105B' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）必须直接位于 \'{need}\' 块内',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) must be directly inside a \'{need}\' block',
        ),
        'ZTE105C' => array(
            'zh' => '模板语法错误：\'{name}\' 指令（第 {line} 行）必须直接位于 \'{need}\' 块内（最近未闭合的是 \'{top}\'，第 {topline} 行）',
            'en' => 'Template syntax error: directive \'{name}\' (line {line}) must be directly inside a \'{need}\' block (nearest unclosed: \'{top}\', line {topline})',
        ),
        'ZTE105D' => array(
            'zh' => '模板语法错误：同一 \'{need}\' 块内重复的 \'{name}\'（第 {line} 行）',
            'en' => 'Template syntax error: duplicate \'{name}\' within the same \'{need}\' block (line {line})',
        ),
        'ZTE110' => array(
            'zh' => '模板语法错误：ICU 复数/选择块（第 {line} 行）分支体未闭合——缺少配对的右花括号',
            'en' => 'Template syntax error: ICU plural/select block (line {line}) has an unclosed branch body — missing the matching closing brace',
        ),
    );

    /** @var array EOF 未闭合项的子模板（聚合消息的 parts 条目） */
    private static $structPartTemplates = array(
        'zh' => '\'{name}\'（第 {line} 行，缺少 /{family}）',
        'en' => '\'{name}\' (line {line}, missing /{family})',
    );

    /** @var array 修复建议目录（规范码 → zh/en） */
    private static $structSuggestionCatalog = array(
        'ZPTE101' => array(
            'zh' => '补上对应的闭合标签（如 <!--{/if}-->）',
            'en' => 'Add the matching closing tag (e.g. <!--{/if}-->)',
        ),
        'ZPTE102' => array(
            'zh' => '删除多余的闭合标签，或补上对应的开启指令',
            'en' => 'Remove the stray closing tag, or add the matching opening directive',
        ),
        'ZPTE103' => array(
            'zh' => '调整嵌套顺序为后开先闭：块必须按开启的逆序关闭',
            'en' => 'Reorder the nesting to close innermost-first: blocks must close in reverse order of opening',
        ),
        'ZPTE104' => array(
            'zh' => '条件分支（elseif/else）只能位于 if 块内，且 else 之后不得再有 elseif；同一 if 只能有一个 else',
            'en' => 'Conditional branches (elseif/else) may only live inside an if block, no elseif may follow else, and each if takes at most one else',
        ),
        'ZPTE105' => array(
            'zh' => '循环的空态分支使用专用标记：loop-else / foreach-else / for-else',
            'en' => 'Use the dedicated empty-state markers for loops: loop-else / foreach-else / for-else',
        ),
        'ZPTE106' => array(
            'zh' => 'case/default/break-case/break-default 必须直接位于 switch 块内，不能包在 if/loop 里',
            'en' => 'case/default/break-case/break-default must be direct children of a switch block — never wrapped in if/loop',
        ),
        'ZPTE107' => array(
            'zh' => '每个 switch 只保留一个 default（含 break-default）',
            'en' => 'Keep at most one default per switch (including break-default)',
        ),
        'ZPTE100' => array(
            'zh' => '检查该行附近的块结构是否成对闭合',
            'en' => 'Check whether block directives near this line are properly paired',
        ),
        'ZPTE110' => array(
            'zh' => '补上 ICU 块分支的配对右花括号（形如 {$count, plural, =0 {文本} other {# 文本}}）',
            'en' => 'Add the matching closing brace for the ICU block branch (e.g. {$count, plural, =0 {text} other {# text}})',
        ),
    );

    /** @var array 第三方语言包（lang => array('messages' => {目录码: 模板}, 'suggestions' => {规范码: 文案})） */
    private static $structLangPacks = array();

    /**
     * 注册第三方错误消息语言包（插件式语言包，ZPTE 正名批）
     *
     * 语言包 = 独立文件/独立包，require 后调用本方法即生效——引擎核心
     * 零 I/O（不扫描任何目录），与扩展协议的插件形态同构。
     *
     * 结构：
     *   $messages    目录码（含变体后缀，如 'ZTE101' / 'ZTE104A'）→ 模板
     *                （{占位符} 与内置目录一致：{name}/{line}/{top}/
     *                {topline}/{need}/{parts}）
     *   $suggestions 规范族码（'ZPTE101'…）→ 文案
     *
     * 语义：
     *   - 同键覆盖（可对 zh/en 内置文案做品牌化改写）；
     *   - 缺键回退链：语言包缺项 → 内置 zh（建议同理）；
     *   - 'zh' / 'en' 也可注册（合并内置）。
     *
     * @param string $lang 语言键（如 'ja' / 'ko' / 'de'；空串拒绝）
     * @param array $messages 消息模板（目录码 → 模板）
     * @param array $suggestions 修复建议（规范码 → 文案）
     * @return bool true = 注册成功
     */
    public static function registerErrorMessages($lang, array $messages = array(), array $suggestions = array())
    {
        $lang = trim((string)$lang);
        if ($lang === '') {
            return false;
        }
        if (!isset(self::$structLangPacks[$lang])) {
            self::$structLangPacks[$lang] = array('messages' => array(), 'suggestions' => array());
        }
        foreach ((array)$messages as $code => $tpl) {
            self::$structLangPacks[$lang]['messages'][(string)$code] = (string)$tpl;
        }
        foreach ((array)$suggestions as $code => $text) {
            self::$structLangPacks[$lang]['suggestions'][(string)$code] = (string)$text;
        }
        return true;
    }

    /** 语言包消息取值（当前语言包命中优先，缺键回退内置目录的 zh） */
    private static function packOrCatalogMessage($lang, $catalogCode)
    {
        if (isset(self::$structLangPacks[$lang]['messages'][$catalogCode])) {
            return self::$structLangPacks[$lang]['messages'][$catalogCode];
        }
        return isset(self::$structMessageCatalog[$catalogCode][$lang])
            ? self::$structMessageCatalog[$catalogCode][$lang]
            : self::$structMessageCatalog[$catalogCode]['zh'];
    }

    /** 语言包建议取值（规范族码；缺键回退内置 zh） */
    private static function suggestionText($sugKey, $lang)
    {
        if (isset(self::$structLangPacks[$lang]['suggestions'][$sugKey])) {
            return self::$structLangPacks[$lang]['suggestions'][$sugKey];
        }
        if (isset(self::$structSuggestionCatalog[$sugKey])) {
            return isset(self::$structSuggestionCatalog[$sugKey][$lang])
                ? self::$structSuggestionCatalog[$sugKey][$lang]
                : self::$structSuggestionCatalog[$sugKey]['zh'];
        }
        return '';
    }

    /** 错误文案语言（'zh' 默认 | 'en' | 已注册语言包键；非法值回退 zh） */
    private static function errorLang()
    {
        $lang = self::siteConfValue('tpl_error_lang');
        if ($lang === null) {
            // 常量覆盖形态（define('ZPTE_ERROR_LANG', 'en')）——部署期固定语言
            $lang = defined('ZPTE_ERROR_LANG') ? ZPTE_ERROR_LANG : null;
        }
        $lang = ($lang === null) ? 'zh' : (string)$lang;
        // 合法值：内置 en / 注册语言包键；其余回退 zh（fail-closed）
        if ($lang === 'zh' || $lang === 'en' || isset(self::$structLangPacks[$lang])) {
            return $lang;
        }
        return 'zh';
    }

    /** 错误处理模式（'halt' 默认 | 'exception'；非法值回退 halt） */
    private static function errorMode()
    {
        $mode = self::siteConfValue('tpl_error_mode');
        if ($mode === null) {
            $mode = defined('ZPTE_ERROR_MODE') ? ZPTE_ERROR_MODE : null;
        }
        return ($mode === 'exception') ? 'exception' : 'halt';
    }

    /** 结构消息格式化（目录模板 + params 占位符填充；zh 模板与历史文案逐字一致） */
    private static function formatStructMsg($catalogCode, $params)
    {
        $lang = self::errorLang();
        $catalog = isset(self::$structMessageCatalog[$catalogCode]) ? self::$structMessageCatalog[$catalogCode] : null;
        if ($catalog === null) {
            return (string)$catalogCode; // 目录缺口兜底（不应发生）
        }
        $tpl = self::packOrCatalogMessage($lang, $catalogCode);
        $filled = array();
        foreach ((array)$params as $k => $v) {
            $filled['{' . $k . '}'] = (string)$v;
        }
        return strtr($tpl, $filled);
    }

    /** 结构诊断条目 → 消息 + 按模式 halt/抛异常（结构族统一出口） */
    private static function haltStructured($entry, $sendEmail = false)
    {
        $message = self::formatStructMsg($entry['code'], isset($entry['params']) ? $entry['params'] : array());
        $zpteCode = 'ZPTE' . substr($entry['code'], 3);
        $legacyCode = $entry['code'];
        $line = isset($entry['line']) ? (int)$entry['line'] : 0;
        $sugKey = isset($entry['suggestionCode']) ? $entry['suggestionCode'] : 'ZPTE' . substr($entry['code'], 3);
        $suggestion = self::suggestionText($sugKey, self::errorLang());
        if (self::errorMode() === 'exception') {
            throw new ZpteError($message, $zpteCode, $legacyCode, $line, $suggestion, isset($entry['snippet']) ? $entry['snippet'] : '');
        }
        self::halt($message, $sendEmail);
    }

    /**
     * 是否开启调试模式（`siteConf['tpl_debug']` 或 `TPL_DEBUG` 常量）
     *
     * 生产模式下错误页必须脱敏（V2-10），开发模式保留完整诊断。
     *
     * @return bool
     * @access private
     * @static
     */
    private static function isDebugMode()
    {
        if (self::siteConfValue('tpl_debug') !== null && self::siteConfValue('tpl_debug')) {
            return true;
        }
        return defined('TPL_DEBUG') && TPL_DEBUG;
    }

    /**
     * 错误信息脱敏：把绝对路径替换为占位符（V2-10）
     *
     * 规则保守——Unix 路径要求至少两级目录（避免误伤 `</p>` 等 HTML 标签），
     * Windows 路径按盘符识别。相对模板名、配置键名、行号等诊断关键片段保留，
     * 既有测试与运维定位依赖这些关键字。
     *
     * @param string $msg 错误信息
     * @return string
     * @access private
     * @static
     */
    private static function redactAbsolutePaths($msg)
    {
        $msg = (string)$msg;
        // Windows 盘符路径：C:\foo\bar 或 C:/foo/bar
        // 负向后顾排除 "http:" 这类协议前缀（p: 前面是字母，不是盘符起始）
        $msg = preg_replace(
            '#(?<![A-Za-z])[A-Za-z]:[\\\\/](?:[^\s<>"\'\\\\/]+[\\\\/])*[^\s<>"\'\\\\/]*#',
            '[路径已隐藏]',
            $msg
        );
        // Unix 绝对路径：至少两级目录才视为路径；
        // 负向后顾排除 URL（"http://host/path" 的第二个斜杠前是 ':' 或 '/'）
        $msg = preg_replace(
            '#(?<![\w:/])/(?:[A-Za-z0-9._~+\-@%]+/)+[A-Za-z0-9._~+\-@%]*#',
            '[路径已隐藏]',
            $msg
        );
        return $msg;
    }

    /**
     * 根据配置提取模板变量
     *
     * 支持三种模式：
     * 1. 'open' (默认): 完全开放模式，提取所有全局变量（向后兼容）
     * 2. 'whitelist': 白名单模式，只提取指定的变量（推荐用于生产环境）
     * 3. 'explicit': 显式模式，只使用显式传递的变量（最安全）
     *
     * 配置方式：
     * self::siteConfValue('template_vars_mode') = 'whitelist';
     * self::siteConfValue('template_vars_whitelist') = ['user', 'data', 'items'];
     *
     * 沙箱模式（`tpl_sandbox` 开启）下只注入显式传递的 vars：
     * - 不注入 `siteConf`（可经它读取模板目录、缓存目录等内部路径）；
     * - 不按 open/whitelist/explicit 模式注入任何全局变量。
     * 沙箱模板需要的数据必须通过 `$vars` 参数显式传入；非沙箱模式保持
     * 历史语义（open 注入全部全局变量，各模式均注入 siteConf）。
     *
     * @param array|null $explicitVars 显式传递的变量（优先级最高，如果提供则忽略配置）
     * @return array 提取的变量数组
     */
    private static function extractTemplateVars($explicitVars = null)
    {
        $siteConf = self::getSiteConf();
        $sandbox = !empty($siteConf['tpl_sandbox']);

        // 如果提供了显式变量，直接使用（优先级最高）
        if ($explicitVars !== null && is_array($explicitVars)) {
            // 非沙箱模式始终包含 siteConf（模板引擎历史约定）；
            // 沙箱模式不注入——siteConf 含内部路径等敏感配置（V2-09）
            $siteConfRaw = self::siteConfRaw();
            if (!$sandbox && $siteConfRaw !== null) {
                $explicitVars['siteConf'] = $siteConfRaw;
            }
            return $explicitVars;
        }

        // 沙箱模式（V2-09）：未显式传参时不注入任何全局变量，
        // 模板数据必须由调用方通过 $vars 明确提供
        if ($sandbox) {
            return array();
        }

        // 根据配置模式提取变量
        $mode = isset($siteConf['template_vars_mode']) ? $siteConf['template_vars_mode'] : 'open';

        switch ($mode) {
            case 'whitelist':
                // 白名单模式：只提取指定的变量
                $whitelist = isset($siteConf['template_vars_whitelist'])
                    ? $siteConf['template_vars_whitelist']
                    : [];
                if (empty($whitelist)) {
                    // P0-5：白名单模式 + 空白名单 = 严格模式（只注入 siteConf）。
                    // 历史实现 fail-open 回落 open——部署方按文档推荐配置
                    // "生产白名单模式"却漏填列表时，反而暴露全部全局变量，
                    // 安全配置写错 = 静默失效且更不安全
                    $vars = [];
                    $siteConfRaw = self::siteConfRaw();
                    if ($siteConfRaw !== null) {
                        $vars['siteConf'] = $siteConfRaw;
                    }
                    return $vars;
                }
                $vars = [];
                foreach ($whitelist as $key) {
                    $val = self::globalValue($key);
                    if ($val !== null) {
                        $vars[$key] = $val;
                    }
                }
                // 始终包含 siteConf（模板引擎需要）
                $siteConfRaw = self::siteConfRaw();
                if ($siteConfRaw !== null) {
                    $vars['siteConf'] = $siteConfRaw;
                }
                return $vars;

            case 'explicit':
                // 显式模式：只使用显式传递的变量
                // 如果没有显式传递，只包含 siteConf
                $vars = [];
                $siteConfRaw = self::siteConfRaw();
                if ($siteConfRaw !== null) {
                    $vars['siteConf'] = $siteConfRaw;
                }
                return $vars;

            case 'open':
                // 完全开放模式：提取所有全局变量（默认，向后兼容）
                // 排除 GLOBALS 键：PHP 8.0- 语义下它是完整符号表的自引用副本，
                // 递归输出（print_r/调试/序列化）会连带泄露全部全局数据，
                // extract 注入后模板作用域也会出现诡异的 $GLOBALS 变量
                // （PHP 8.1+ 因 $GLOBALS 受限语义无此键，行为跨版本不一致）
                // 注意：必须用 array_diff_key 生成新数组——
                // 禁止 "$vars = $GLOBALS; unset($vars[...])" 的写法：
                // PHP ≤8.0 的 $GLOBALS 是指向全局符号表的引用，
                // 对其副本的 unset 会直接删除符号表里的全局变量（历史灾难）
                return array_diff_key($GLOBALS, array('GLOBALS' => 1));

            default:
                // P0-5：未识别的 mode 值是配置错误（如 whitelst 拼写错误）——
                // 历史实现静默回落 open（可读全部全局变量），配置错误不得
                // 静默降级为更不安全的形态
                self::halt('配置错误：template_vars_mode 只支持 open / whitelist / explicit'
                    . '（实际值：' . self::escapeHaltHtml((string)$mode) . '）', true);
        // v1.14.0 防御：未知 mode（配置拼写错误）不静默返回 null——空数组
        }
    }

    /**
     * 编译配置摘要（缓存键盐，H2）
     *
     * 影响编译产物的配置变化必须使旧缓存失效，否则「先无沙箱编译、后开沙箱」
     * 会复用未拦截/未转义的旧产物。摘要覆盖 auto_escape / tpl_strict_variables /
     * tpl_sandbox / tpl_sandbox_policy / template_vars_mode（含白名单）。
     * 策略白名单排序后序列化，保证声明顺序不同但语义相同的配置命中同一键。
     *
     * @return string 32 位 md5 摘要
     * @access private
     * @static
     */
    private static function compileConfigSignature()
    {
        $siteConf = self::getSiteConf();
        $parts = array();
        // M13 复核修复：tpl_default_escape 纳入签名——开启默认转义后旧产物
        // 不得复用（安全开关被缓存抵消）；setDefaultEscape() 静态值经
        // siteConfValue 读取（与 tpl_default_escape 同通道）
        $keys = array('auto_escape', 'tpl_strict_variables', 'tpl_sandbox', 'template_vars_mode', 'tpl_eval_fallback', 'tpl_default_escape');
        foreach ($keys as $k) {
            $parts[$k] = isset($siteConf[$k]) ? $siteConf[$k] : null;
        }
        // M1 复核修复（复验）：产物语法键改用 productSyntaxMode()
        // 生效值（解析 ZPTE_PRODUCT_SYNTAX env 后）——原读 siteConf 原始值，
        // env 切换形态时签名相同、旧形态产物静默复用（形态 bug 经缓存跨
        // 模式泄漏）；顺带消除 siteConf 值未小写化/未校验的签名噪音
        //（'Quote' 与 'quote' 同形态不同键）
        $parts['tpl_product_syntax'] = self::productSyntaxMode();
        $parts['tpl_sandbox_policy'] = self::sandboxPolicySignature(
            isset($siteConf['tpl_sandbox_policy']) ? $siteConf['tpl_sandbox_policy'] : null
        );
        $parts['template_vars_whitelist'] = isset($siteConf['template_vars_whitelist'])
            ? $siteConf['template_vars_whitelist']
            : null;
        return md5(serialize($parts));
    }

    /**
     * 沙箱策略签名（数组/对象两种配置形态统一规范化）
     *
     * @param mixed $policy 策略对象、数组或未配置
     * @return string 规范化签名
     * @access private
     * @static
     */
    private static function sandboxPolicySignature($policy)
    {
        if ($policy instanceof ZpteSandboxPolicy) {
            return $policy->signature();
        }
        if (is_array($policy)) {
            $norm = array();
            foreach (array('functions', 'methods', 'properties', 'statics') as $group) {
                $list = isset($policy[$group]) && is_array($policy[$group]) ? array_values($policy[$group]) : array();
                sort($list, SORT_STRING);
                $norm[$group] = $list;
            }
            return 'array:' . serialize($norm);
        }
        return $policy === null ? '' : 'other:' . gettype($policy);
    }

    /**
     * 当前主机标识（缓存键盐用）
     *
     * PROJECT_NAME 优先；否则取 Host 头并白名单清洗（仅 [A-Za-z0-9._-]，
     * 多点串折叠为单点）。空主机（CLI）统一为 cli。
     * 注意：本标识只用于缓存键（md5 盐），不直接用作目录名——
     * 目录分段见 hostCacheDirSegment（P0-4）。
     *
     * @return string 主机标识（如 example.com / cli）
     * @access private
     * @static
     */
    private static function currentHostTag()
    {
        if (defined('PROJECT_NAME')) {
            $host = strtolower(PROJECT_NAME);
        } else {
            $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
            // Host 头来自外部输入，白名单清洗：仅保留 [A-Za-z0-9._-] 并把任意长度点串折叠为单点
            // （历史实现仅替换 ':'；str_replace('..','.') 对 .... 这类偶数点串折叠不完全，
            //   仍会残留 '..' 目录穿越分量）
            $host = preg_replace('/[^A-Za-z0-9._-]/', '', $host);
            $host = preg_replace('/\.{2,}/', '.', $host);
            $host = strtolower($host);
        }
        return $host == '' ? 'cli' : $host;
    }

    /**
     * 缓存目录的 host 分段（P0-4：Host 头不再直接创建目录）
     *
     * 历史实现把 HTTP_HOST 直接拼成 cache/zptec/<host>/ 目录——攻击者用
     * 随机 Host 头即可让每个请求创建一套新目录（磁盘/inode 放大，缓存
     * 命中率稀释）。修复后只有显式配置才按 host 分目录：
     *   - PROJECT_NAME 常量：按项目名分目录（部署方显式配置，可信）；
     *   - siteConf.tpl_cache_host_whitelist 数组：名单内 host 独立目录，
     *     名单外归入 default；
     *   - 默认：统一 default 目录，host 隔离由缓存键（md5 盐）承担。
     *
     * @return string 形如 zptec/<segment> 的路径片段
     * @access private
     * @static
     */
    private static function hostCacheDirSegment()
    {
        if (defined('PROJECT_NAME')) {
            return 'zptec/' . self::currentHostTag();
        }
        $siteConf = self::getSiteConf();
        if (isset($siteConf['tpl_cache_host_whitelist']) && is_array($siteConf['tpl_cache_host_whitelist'])) {
            $host = self::currentHostTag();
            foreach ($siteConf['tpl_cache_host_whitelist'] as $allowed) {
                if (is_string($allowed) && strtolower($allowed) === $host) {
                    return 'zptec/' . $host;
                }
            }
            return 'zptec/default';
        }
        return 'zptec/default';
    }

    /**
     * 通用输出方法：根据缓存模式返回不同的结果
     *
     * 这是一个通用方法，根据 $cacheMod 参数调用不同的输出方法：
     * - ZPTE_CACHE_MOD_PHPC (1): 返回 PHP 缓存文件路径（用于 include）
     * - ZPTE_CACHE_MOD_HTML (2): 返回 HTML 文件路径
     * - ZPTE_CACHE_MOD_HTML_CONTENTS (8): 返回 HTML 内容字符串
     * - ZPTE_CACHE_MOD_EVAL (4): 返回可 eval 的 PHP 代码字符串
     *
     * @param string $tplFileName 模板文件名（如 'header.htm'）
     * @param string $tplDir 模板目录路径（可选，默认使用 self::siteConfValue('tplDir')）
     * @param string $cacheDir 缓存目录路径（可选，默认使用 self::siteConfValue('tplCacheBaseDir')）
     * @param bool $forceRefreshCache 是否强制刷新缓存（默认 false）
     * @param int $cacheMod 缓存模式（默认 ZPTE_CACHE_MOD_PHPC）：
     *   - ZPTE_CACHE_MOD_PHPC (1): 返回 PHP 缓存文件路径
     *   - ZPTE_CACHE_MOD_HTML (2): 返回 HTML 文件路径
     *   - ZPTE_CACHE_MOD_HTML_CONTENTS (8): 返回 HTML 内容字符串
     *   - ZPTE_CACHE_MOD_EVAL (4): 返回可 eval 的 PHP 代码字符串
     * @param array|null $vars 显式传递的变量（可选，仅用于 HTML 模式）
     * @return string|false 根据 $cacheMod 返回文件路径、内容字符串或 PHP 代码，失败返回 false
     *
     * @example
     * // 返回 PHP 缓存文件路径（用于 include）
     * $cacheFile = Zpte::out('template.htm', $tplDir, $cacheDir, false, ZPTE_CACHE_MOD_PHPC);
     * include $cacheFile;
     *
     * // 返回 HTML 文件路径
     * $htmlFile = Zpte::out('template.htm', $tplDir, $cacheDir, false, ZPTE_CACHE_MOD_HTML);
     * echo file_get_contents($htmlFile);
     *
     * // 返回 HTML 内容字符串
     * $html = Zpte::out('template.htm', $tplDir, $cacheDir, false, ZPTE_CACHE_MOD_HTML_CONTENTS, ['user' => $user]);
     * echo $html;
     *
     * // 返回可 eval 的 PHP 代码
     * $code = Zpte::out('template.htm', $tplDir, false, false, ZPTE_CACHE_MOD_EVAL);
     * eval($code);
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function out($tplFileName, $tplDir = '', $cacheDir = '', $forceRefreshCache = false, $cacheMod = ZPTE_CACHE_MOD_PHPC, $vars = null)
    {
        // HTML_CONTENTS(8) 不在下方 $mods 位掩码内（7 & 8 = 0），
        // 必须先于 switch 判断，否则该模式永远落入 default 返回 PHP 缓存路径
        if ($cacheMod & ZPTE_CACHE_MOD_HTML_CONTENTS) {
            return Zpte::outHTML(
                $tplFileName,
                $tplDir,
                $cacheDir,
                $forceRefreshCache,
                ZPTE_CACHE_MOD_HTML_CONTENTS,
                $vars
            );
        }
        $mods = ZPTE_CACHE_MOD_PHPC | ZPTE_CACHE_MOD_HTML | ZPTE_CACHE_MOD_EVAL;
        switch ($mods & $cacheMod) {
            case ZPTE_CACHE_MOD_PHPC:
                return Zpte::outCache($tplFileName, $tplDir, $cacheDir, $forceRefreshCache);
            case ZPTE_CACHE_MOD_HTML:
                return Zpte::outHTML(
                    $tplFileName,
                    $tplDir,
                    $cacheDir,
                    $forceRefreshCache,
                    ZPTE_CACHE_MOD_HTML,
                    $vars
                );
            case ZPTE_CACHE_MOD_EVAL:
                return Zpte::outEval($tplFileName, $tplDir);
            default:
                return Zpte::outCache($tplFileName, $tplDir, $cacheDir, $forceRefreshCache);
        }
    }

    /**
     * 返回填充数据后的 HTML 字符串（推荐）
     *
     * @param string $tplFileName 模板文件名
     * @param string $tplDir 模板目录
     * @param string $cacheDir 缓存目录
     * @param bool $forceRefreshCache 是否强制刷新缓存
     * @param array|null $vars 显式传递的变量（可选，如果提供则只使用这些变量，忽略全局变量配置）
     * @return string HTML 字符串
     *
     * 使用示例：
     * // 方式1：使用全局变量（向后兼容）
     * $GLOBALS['user'] = $user;
     * $html = Zpte::outString('template.htm', $tplDir, $cacheDir);
     *
     * // 方式2：显式传递变量（更安全）
     * $html = Zpte::outString('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);
     *
     * // 方式3：配置白名单模式
     * self::siteConfValue('template_vars_mode') = 'whitelist';
     * self::siteConfValue('template_vars_whitelist') = ['user', 'data'];
     * $html = Zpte::outString('template.htm', $tplDir, $cacheDir);
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function outString($tplFileName, $tplDir = '', $cacheDir = '', $forceRefreshCache = false, $vars = null)
    {
        // v1.14.0：tpl_error_map 开启（且 PHP 7+）时，运行时异常包装为
        // ZpteRuntimeException——携带模板行号（source map 反查）
        $errorMap = !empty(self::siteConfValue('tpl_error_map'));
        // H1/C3：编译缓存路径在任何 extract 之前取得，且模板代码在独立作用域
        // （includeCompiledWithVars）执行——用户变量与模板赋值都无法覆盖
        // 本方法作用域内的路径变量（LFI / 任意文件删除闭环）。
        if (!$errorMap || PHP_VERSION_ID < 70000) {
            $__zpte_ob = ob_get_level();
            $__zpte_force = $forceRefreshCache;
            for ($__zpte_try = 0; ; $__zpte_try++) {
                $__zpte_compiled_file = null;
                $__zpte_vars = null;
                $__zpte_map = null;
                ob_start();
                try {
                    $__zpte_compiled_file = self::outCache($tplFileName, $tplDir, $cacheDir, $__zpte_force);
                    // D-07：outCache 返回后产物被并发删除（清缓存/部署窗口）——
                    // include 前复检，缺失时强制重编译重试（有限次数），仍缺失明确报错
                    if (!is_file($__zpte_compiled_file)) {
                        self::restoreObLevel($__zpte_ob);
                        if ($__zpte_try >= 2) {
                            self::halt('模板编译产物缺失（并发清缓存竞态，重试后仍不存在）：'
                                . self::escapeHaltHtml(basename((string)$__zpte_compiled_file)), true);
                        }
                        $__zpte_force = true;
                        continue;
                    }
                    $__zpte_vars = self::extractTemplateVars($vars);
                    $__zpte_map = self::$lastSourceMap;
                    $__zpte_inc_result = self::includeCompiledWithVars($__zpte_compiled_file, $__zpte_vars);
                    // D-07 残余微窗口：is_file 复检与 include 之间产物被删
                    //（include 返回 false 且产物已不存在）——按产物缺失重试；
                    // 产物仍在而返回 false 是模板自身 return false，属正常输出。
                    // 复检前必须 clearstatcache——PHP stat 缓存会让 is_file
                    // 对已删除文件返回陈旧 true（微窗口内刚做过 is_file）
                    if ($__zpte_inc_result === false) {
                        clearstatcache(true, $__zpte_compiled_file);
                    }
                    if ($__zpte_inc_result === false && !is_file($__zpte_compiled_file)) {
                        self::restoreObLevel($__zpte_ob);
                        if ($__zpte_try >= 2) {
                            self::halt('模板编译产物缺失（并发清缓存竞态，重试后仍不存在）：'
                                . self::escapeHaltHtml(basename((string)$__zpte_compiled_file)), true);
                        }
                        $__zpte_force = true;
                        continue;
                    }
                    $__zpte_out = ob_get_clean();
                    self::$lastSourceMap = $__zpte_map;
                    return $__zpte_out;
                } catch (ParseError $__zpte_e) {
                    // v1.14.0：产物损坏（外部篡改/截断）→ 删除并强制重编译重试；
                    // M7：嵌套子模板产物损坏时，异常文件指向子产物——一并删除，
                    // 否则重编译父模板后仍会再次 include 损坏的子产物。
                    self::restoreObLevel($__zpte_ob);
                    self::discardCompiledFile($__zpte_compiled_file, $cacheDir);
                    self::discardCorruptArtifact($__zpte_e->getFile(), $cacheDir);
                    if ($__zpte_try >= 2) {
                        throw $__zpte_e;
                    }
                    $__zpte_force = true;
                } catch (Exception $__zpte_e) {
                    self::restoreObLevel($__zpte_ob);
                    throw $__zpte_e;
                } catch (Throwable $__zpte_e) {
                    // PHP 7+ 的 Error（5.6 下 Throwable 不存在，此块永不匹配）
                    self::restoreObLevel($__zpte_ob);
                    throw $__zpte_e;
                }
            }
        }
        $__zpte_ob = ob_get_level();
        $__zpte_force = $forceRefreshCache;
        for ($__zpte_try = 0; ; $__zpte_try++) {
            $__zpte_compiled_file = null;
            $__zpte_vars = null;
            $__zpte_map = null;
            ob_start();
            try {
                $__zpte_compiled_file = self::outCache($tplFileName, $tplDir, $cacheDir, $__zpte_force);
                // D-07：outCache 返回后产物被并发删除（清缓存/部署窗口）——
                // include 前复检，缺失时强制重编译重试（有限次数），仍缺失明确报错
                if (!is_file($__zpte_compiled_file)) {
                    self::restoreObLevel($__zpte_ob);
                    if ($__zpte_try >= 2) {
                        self::halt('模板编译产物缺失（并发清缓存竞态，重试后仍不存在）：'
                            . self::escapeHaltHtml(basename((string)$__zpte_compiled_file)), true);
                    }
                    $__zpte_force = true;
                    continue;
                }
                $__zpte_vars = self::extractTemplateVars($vars);
                $__zpte_map = self::$lastSourceMap;
                $__zpte_inc_result = self::includeCompiledWithVars($__zpte_compiled_file, $__zpte_vars);
                // D-07 残余微窗口：is_file 复检与 include 之间产物被删
                //（include 返回 false 且产物已不存在）——按产物缺失重试；
                // 产物仍在而返回 false 是模板自身 return false，属正常输出。
                // 复检前必须 clearstatcache——PHP stat 缓存会让 is_file
                // 对已删除文件返回陈旧 true（微窗口内刚做过 is_file）
                if ($__zpte_inc_result === false) {
                    clearstatcache(true, $__zpte_compiled_file);
                }
                if ($__zpte_inc_result === false && !is_file($__zpte_compiled_file)) {
                    self::restoreObLevel($__zpte_ob);
                    if ($__zpte_try >= 2) {
                        self::halt('模板编译产物缺失（并发清缓存竞态，重试后仍不存在）：'
                            . self::escapeHaltHtml(basename((string)$__zpte_compiled_file)), true);
                    }
                    $__zpte_force = true;
                    continue;
                }
                $__zpte_out = ob_get_clean();
                self::$lastSourceMap = $__zpte_map;
                return $__zpte_out;
            } catch (Throwable $e) {
                self::restoreObLevel($__zpte_ob);
                if ($e instanceof ParseError) {
                    // v1.14.0：产物损坏 → 删除重编译重试（M7 同时清理嵌套损坏产物）；
                    // 超过重试上限才包装抛出
                    self::discardCompiledFile($__zpte_compiled_file, $cacheDir);
                    self::discardCorruptArtifact($e->getFile(), $cacheDir);
                    if ($__zpte_try < 2) {
                        $__zpte_force = true;
                        continue;
                    }
                }
                throw self::wrapTemplateError($e, $tplFileName, $__zpte_compiled_file, $__zpte_map);
            }
        }
    }

    /**
     * 把输出缓冲层级恢复到指定值（M7：异常路径不得泄漏 ob 层级）
     *
     * @param int $level 目标层级
     * @return void
     * @access private
     * @static
     */
    private static function restoreObLevel($level)
    {
        while (ob_get_level() > $level) {
            ob_end_clean();
        }
    }

    /**
     * 删除损坏的嵌套编译产物（M7）
     *
     * 仅当目标文件是引擎产物（含 ZPTE-TPL-NAME 标记）且位于缓存目录内时删除，
     * 避免误删用户文件。顶层产物由调用方另行删除。
     *
     * @param string $file 异常指向的文件
     * @param string $cacheDir 缓存目录
     * @return void
     * @access private
     * @static
     */
    private static function discardCorruptArtifact($file, $cacheDir)
    {
        if (!is_string($file) || $file === '') {
            return;
        }
        // 损坏/截断的产物可能已丢失 ZPTE-TPL-NAME 头——再按产物命名形态
        //（<模板名>.<12位配置摘要>.<32位md5>.php）识别，避免漏删导致无法自愈
        $looksLikeArtifact = self::compiledArtifactName($file) !== null
            || (bool)preg_match('/\.[0-9a-f]{12}\.[0-9a-f]{32}\.php$/', $file);
        if (!$looksLikeArtifact) {
            return;
        }
        self::discardCompiledFile($file, $cacheDir);
    }

    /**
     * 安全删除编译产物（仅限缓存目录内且非符号链接）
     *
     * 异常重试路径会 unlink 编译产物；模板代码在独立作用域执行后本不应
     * 影响该路径，此处再做一次 realpath 边界 + 符号链接校验，作为纵深防御。
     *
     * @param string $compiledFile 编译产物路径
     * @param string $cacheDir 缓存目录（空字符串时回退 siteConf.tplCacheBaseDir）
     * @return bool 是否执行删除
     * @access private
     * @static
     */
    private static function discardCompiledFile($compiledFile, $cacheDir)
    {
        $baseDir = is_string($cacheDir) && $cacheDir !== ''
            ? $cacheDir
            : (self::siteConfValue('tplCacheBaseDir') !== null ? self::siteConfValue('tplCacheBaseDir') : '');
        if (!self::isCachePathSafe($compiledFile, $baseDir)) {
            return false;
        }
        return @unlink($compiledFile);
    }

    /**
     * 缓存路径安全判定：位于缓存目录内（realpath 边界）且不是符号链接
     *
     * P0-2：提升为 public——docs/security.md 要求插件在写缓存文件前调用
     * 本方法做边界校验，private 形态下插件作者照文档调用即致命错误。
     *
     * @param string $path 目标文件路径
     * @param string $baseDir 缓存目录边界
     * @return bool true = 可安全写入/删除
     * @access public（插件缓存写入前的边界校验契约）
     * @static
     */
    public static function isCachePathSafe($path, $baseDir)
    {
        if (!is_string($path) || $path === '' || !is_string($baseDir) || $baseDir === '') {
            return false;
        }
        // 目标本身是符号链接：拒绝（防写入/删除被重定向到目录之外）
        if (is_link($path)) {
            return false;
        }
        $base = realpath($baseDir);
        if ($base === false) {
            return false;
        }
        // realpath(dirname) 会解析父目录中的符号链接：指向外部时前缀校验失败
        $dir = realpath(dirname($path));
        if ($dir === false) {
            return false;
        }
        return self::isResolvedPathWithinBase($dir, $base);
    }

    /**
     * 已解析路径的边界判定（A2 统一核心：三份 realpath 前缀校验共用）
     *
     * 判定语义：$path 等于 base（去尾分隔符）或位于 base 内部
     * （"base + 目录分隔符"前缀）。$path 与 $base 都必须是已解析
     * （realpath / 词法消解后）的形态——本方法只做最后的双分支比较。
     * base 去尾分隔符后为空（base 即文件系统根）时恒真。
     *
     * @param string $path 已解析的目标路径
     * @param string $base 已解析的边界目录
     * @return bool true = 不越界
     * @access private
     * @static
     */
    private static function isResolvedPathWithinBase($path, $base)
    {
        $base = rtrim($base, '/\\');
        if ('' === $base) {
            return true; // base 即根：一切路径都在根内
        }
        return $path === $base || 0 === strpos($path, $base . DIRECTORY_SEPARATOR);
    }

    /**
     * 运行期路径边界判定（编译产物专用）
     *
     * 入参 $path / $base 均须已由 realpath 消解；目标不存在时调用方保持
     * 历史 include 语义（PHP warning，不 halt），不进入本方法。判定语义
     * 与 isResolvedPathWithinBase 完全一致，避免产物内联复制同一段逻辑。
     *
     * @param string $path 已解析的目标路径
     * @param string $base 已解析的边界目录
     * @return bool true = 不越界
     * @access public
     * @static
     */
    public static function isRuntimePathWithinBase($path, $base)
    {
        return self::isResolvedPathWithinBase($path, $base);
    }

    /**
     * 编译产物行号 → 模板行号（v1.14.0 运行时错误定位）
     *
     * 异常 stack trace 中的行号是编译产物的行号；本方法用 source map
     * 反查模板行。精确命中优先，未命中时向前找最近映射行
     *（heredoc 段落在映射中只记录起始行）。
     *
     * @param int $compiledLine 产物行号
     * @param array|null $sourceMap 映射表（默认最近一次编译的映射）
     * @return int|null 模板行号；无映射返回 null
     * @access public
     * @static
     */
    public static function mapCompiledLine($compiledLine, $sourceMap = null)
    {
        $map = $sourceMap === null ? self::$lastSourceMap : $sourceMap;
        if (empty($map) || !is_array($map)) {
            return null;
        }
        for ($i = (int)$compiledLine; $i >= 1; $i--) {
            if (isset($map[$i])) {
                return (int)$map[$i];
            }
        }
        return null;
    }

    /**
     * 把运行时异常包装为带模板行号的异常（v1.14.0，tpl_error_map 内部使用）
     *
     * @param Throwable $e 原始异常
     * @param string $tplFileName 模板名
     * @param string $compiledFile 编译产物路径
     * @param array $sourceMap 编译时的 source map
     * @return ZpteRuntimeException
     * @access private
     * @static
     */
    private static function wrapTemplateError($e, $tplFileName, $compiledFile, $sourceMap)
    {
        // M11：定位异常真正发生在哪个编译产物（可能位于嵌套子模板）——
        // 抛出点文件优先，其次沿调用栈寻找带 ZPTE-TPL-NAME 标记的产物
        $resolvedName = $tplFileName;
        $resolvedFile = $compiledFile;
        $resolvedMap = $sourceMap;
        $candidates = array($e->getFile());
        foreach ($e->getTrace() as $frame) {
            if (isset($frame['file'])) {
                $candidates[] = $frame['file'];
            }
        }
        foreach ($candidates as $cand) {
            if (!is_string($cand) || $cand === '' || $cand === $compiledFile) {
                continue;
            }
            $artifactName = self::compiledArtifactName($cand);
            if ($artifactName === null) {
                continue;
            }
            $resolvedName = $artifactName;
            $resolvedFile = $cand;
            $resolvedMap = isset(self::$sourceMapRegistry[$cand]) ? self::$sourceMapRegistry[$cand] : null;
            break;
        }
        $tplLine = null;
        if (!empty($resolvedMap) && is_array($resolvedMap)) {
            // 抛出点本身（异常自身的 file/line 指向产物文件内的抛出语句）
            if ($e->getFile() === $resolvedFile) {
                $tplLine = self::mapCompiledLine($e->getLine(), $resolvedMap);
            }
            // 回退：trace 中匹配产物文件的帧（异常在更深层抛出时）
            if ($tplLine === null) {
                foreach ($e->getTrace() as $frame) {
                    if (isset($frame['file'], $frame['line']) && $frame['file'] === $resolvedFile) {
                        $tplLine = self::mapCompiledLine($frame['line'], $resolvedMap);
                        if ($tplLine !== null) {
                            break;
                        }
                    }
                }
            }
        }
        $lineInfo = $tplLine !== null ? '（模板第 ' . $tplLine . ' 行）' : '';
        $wrapped = new ZpteRuntimeException(
            '[模板 ' . $resolvedName . $lineInfo . '] ' . $e->getMessage(),
            (int)$e->getCode(),
            $e
        );
        $wrapped->templateFile = $resolvedName;
        $wrapped->templateLine = $tplLine;
        return $wrapped;
    }

    /**
     * 读取编译产物头记录的模板名（M11）
     *
     * 产物首行形如 `<?php /* ZPTE-TPL-MD5: ... * / /* ZPTE-DEPS-MD5: ... * / /* ZPTE-TPL-NAME: child.htm * /`。
     * 不是引擎产物（用户文件/损坏文件）时返回 null。
     *
     * @param string $file 文件路径
     * @return string|null 模板名或 null
     * @access private
     * @static
     */
    private static function compiledArtifactName($file)
    {
        if (!is_string($file) || $file === '' || !is_file($file)) {
            return null;
        }
        $head = @file_get_contents($file, false, null, 0, 512);
        if (!is_string($head) || strpos($head, 'ZPTE-TPL-NAME:') === false) {
            return null;
        }
        if (preg_match('/ZPTE-TPL-NAME: (.*?) \*\//s', $head, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * 带显式变量包含编译产物（template with= 传参的运行时支撑，v1.12.0）
     *
     * 在独立作用域 extract 后 include——with 变量不泄漏到调用方作用域。
     * 传入变量集通常为 get_defined_vars() 与 with 表达式的合并（with 优先）。
     * EXTR_SKIP 保护本方法参数名不被同名变量覆盖。
     *
     * @param string $compiledFile 编译产物路径
     * @param array $vars 变量集
     * @return mixed include 返回值（失败 false）
     * @access public
     * @static
     */
    public static function includeCompiledWithVars($compiledFile, $vars)
    {
        // D-07：include 前复检产物存在——outCache 返回后产物被并发删除
        //（清缓存/部署窗口）时，include 的 E_WARNING（含绝对路径）不得进入
        // 页面；返回 false 由调用方决定重试/报错（display_errors=Off 时
        // 历史表现为静默空白页）
        if (!is_file($compiledFile)) {
            return false;
        }
        if (is_array($vars)) {
            extract($vars, EXTR_SKIP);
        }
        // D-07 残余微窗口：is_file 复检与 include 之间产物仍可能被并发删除。
        // 临时 error handler 只吞掉 include 语句本身的"打不开文件"告警
        //（$errfile 为引擎文件自身；模板内部告警 $errfile 指向产物，不受影响），
        // include 失败返回 false，由调用方按"产物缺失"重试
        set_error_handler(function ($errno, $errstr, $errfile) {
            if ($errfile === __FILE__
                && (stripos($errstr, 'Failed to open stream') !== false || stripos($errstr, 'Failed opening') !== false)) {
                return true;
            }
            return false;
        });
        try {
            $result = include $compiledFile;
        } finally {
            restore_error_handler();
        }
        return $result;
    }

    /**
     * 运行期模板包含栈：入栈（D-08 包含环/深度检测）
     *
     * template 指令生成代码在 require 子模板产物前调用。同一产物路径在栈中
     * 重复出现即判定包含环（a 包含 a、a→b→a），深度超过上限（siteConf
     * tpl_include_max_depth，默认 32）判定异常包含链——两者都 halt 明确诊断，
     * 历史实现无检测：循环 include 无界递归直至 memory_limit 耗尽杀死 worker。
     *
     * 顺序包含（循环内多次包含同一模板）不入栈期重叠，不会误报。
     *
     * @param string $artifactPath 子模板编译产物路径（唯一标识模板）
     * @param string $tplName 模板名（诊断用）
     * @return void
     * @access public（template 指令生成代码调用）
     * @static
     */
    public static function pushTemplateInclude($artifactPath, $tplName = '')
    {
        $max = 32;
        if (self::siteConfValue('tpl_include_max_depth') !== null && (int)self::siteConfValue('tpl_include_max_depth') > 0) {
            $max = (int)self::siteConfValue('tpl_include_max_depth');
        }
        $key = (string)$artifactPath;
        if (in_array($key, self::$templateIncludeStack, true)) {
            $chain = array();
            foreach (self::$templateIncludeStack as $p) {
                $chain[] = basename($p);
            }
            $chain[] = basename($key);
            self::halt(
                '模板包含环检测：模板在包含栈中重复出现（'
                . self::escapeHaltHtml(implode(' -> ', $chain))
                . '）——请检查 template 指令是否构成循环包含',
                true
            );
        }
        if (count(self::$templateIncludeStack) >= $max) {
            self::halt(
                '模板包含深度超限（上限 ' . $max . ' 层，当前包含 '
                . self::escapeHaltHtml((string)$tplName)
                . '）——请检查模板包含链是否过深或存在循环',
                true
            );
        }
        self::$templateIncludeStack[] = $key;
    }

    /**
     * 运行期模板包含栈：出栈（与 pushTemplateInclude 配对，finally 中调用）
     *
     * @return void
     * @access public（template 指令生成代码调用）
     * @static
     */
    public static function popTemplateInclude()
    {
        array_pop(self::$templateIncludeStack);
    }

    /**
     * 在独立作用域内执行编译产物（outHTML 的 eval 版本）
     *
     * 与 includeCompiledWithVars 同一隔离目标：模板代码只污染本方法作用域，
     * 无法覆写调用方（outHTML）的路径变量（C2 任意文件写入）。
     * EXTR_SKIP 保护本方法参数名不被同名用户变量覆盖。
     *
     * @param string $code 编译产物 PHP 代码
     * @param array $vars 变量集
     * @return void
     * @access private
     * @static
     */
    private static function evalTemplateScope($code, $vars)
    {
        if (is_array($vars)) {
            extract($vars, EXTR_SKIP);
        }
        // native 产物为 HTML+岛（无开标签的纯 PHP 形态假设不成立）——
        // 以闭合标签前缀切入 HTML 模式再 eval
        if (self::productSyntaxNative()) {
            eval('?>' . $code);
            return;
        }
        eval($code);
    }

    /**
     * 安全地 include 模板文件（推荐用于 outCache 方式）
     *
     * 使用示例：
     * // 方式1：使用全局变量（向后兼容）
     * $GLOBALS['user'] = $user;
     * Zpte::includeTemplate('template.htm', $tplDir, $cacheDir);
     *
     * // 方式2：显式传递变量（更安全，推荐用于函数/类方法内部）
     * Zpte::includeTemplate('template.htm', $tplDir, $cacheDir, false, ['user' => $user]);
     *
     * // 方式3：配置白名单模式
     * self::siteConfValue('template_vars_mode') = 'whitelist';
     * self::siteConfValue('template_vars_whitelist') = ['user', 'data'];
     * $GLOBALS['user'] = $user;
     * Zpte::includeTemplate('template.htm', $tplDir, $cacheDir);
     *
     * @param string $tplFileName 模板文件名
     * @param string $tplDir 模板目录
     * @param string $cacheDir 缓存目录
     * @param bool $forceRefreshCache 是否强制刷新缓存
     * @param array|null $vars 显式传递的变量（可选，如果提供则只使用这些变量，忽略全局变量配置）
     * @return void 此方法直接输出内容，不返回值
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function includeTemplate($tplFileName, $tplDir = '', $cacheDir = '', $forceRefreshCache = false, $vars = null)
    {
        // H1：编译缓存路径在 extract 之前取得，模板在独立作用域执行——
        // 用户变量不得覆盖 tplDir/tplFileName/cacheDir（模板来源被切换）
        $__zpte_compiled_file = self::outCache($tplFileName, $tplDir, $cacheDir, $forceRefreshCache);
        // D-07：产物在 outCache 返回后（或 include 瞬间）被并发删除——
        // 重编译重试（有限次数）；仍缺失则明确报错（不得静默空白或告警入页面）
        for ($__zpte_try = 0; ; $__zpte_try++) {
            if (is_file($__zpte_compiled_file)) {
                $__zpte_inc_result = self::includeCompiledWithVars($__zpte_compiled_file, self::extractTemplateVars($vars));
                if ($__zpte_inc_result === false) {
                    // 复检前必须 clearstatcache——PHP stat 缓存会让 is_file
                    // 对已删除文件返回陈旧 true（微窗口内刚做过 is_file）
                    clearstatcache(true, $__zpte_compiled_file);
                }
                if ($__zpte_inc_result !== false || is_file($__zpte_compiled_file)) {
                    return; // 成功（产物仍在而返回 false 是模板自身 return false，属正常输出）
                }
                // include 瞬间产物被删——落入下方重编译重试
            }
            if ($__zpte_try >= 2) {
                self::halt('模板编译产物缺失（并发清缓存竞态，重试后仍不存在）：'
                    . self::escapeHaltHtml(basename((string)$__zpte_compiled_file)), true);
            }
            $__zpte_compiled_file = self::outCache($tplFileName, $tplDir, $cacheDir, true);
        }
    }

    /**
     * 安全地提取模板变量（用于 outCache + include 方式）
     *
     * 使用示例：
     * // 方式1：显式传递变量（推荐）
     * $cacheFile = Zpte::outCache('template.htm', $tplDir, $cacheDir);
     * extract(Zpte::getTemplateVars(['user' => $user]));
     * include $cacheFile;
     *
     * // 方式2：使用配置模式
     * self::siteConfValue('template_vars_mode') = 'whitelist';
     * self::siteConfValue('template_vars_whitelist') = ['user', 'data'];
     * $GLOBALS['user'] = $user;
     * $cacheFile = Zpte::outCache('template.htm', $tplDir, $cacheDir);
     * extract(Zpte::getTemplateVars());  // 使用配置的白名单
     * include $cacheFile;
     *
     * @param array|null $explicitVars 显式传递的变量（可选，如果提供则只使用这些变量，忽略全局变量配置）
     * @return array 提取的变量数组
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function getTemplateVars($explicitVars = null)
    {
        return self::extractTemplateVars($explicitVars);
    }

    /**
     * 编译模板并返回 PHP 缓存文件路径
     *
     * 将模板文件编译成 PHP 文件并缓存，返回缓存文件的完整路径。
     * 如果模板文件已修改或强制刷新，会重新编译。
     * 编译后的 PHP 文件可以直接使用 include 包含执行。
     *
     * @param string $tplFileName 模板文件名（如 'header.htm'）
     * @param string $tplDir 模板目录路径（可选，默认使用 self::siteConfValue('tplDir')）
     * @param string $cacheDir 缓存目录路径（可选，默认使用 self::siteConfValue('tplCacheBaseDir')）
     * @param bool $forceRefreshCache 是否强制刷新缓存（默认 false）
     * @return string|false 返回缓存文件的完整路径，失败返回 false
     *
     * @example
     * // 基本用法
     * $cacheFile = Zpte::outCache('header.htm', '/path/to/templates/', '/path/to/cache/');
     * if ($cacheFile) {
     *     extract(Zpte::getTemplateVars());
     *     include $cacheFile;
     * }
     *
     * // 强制刷新缓存
     * $cacheFile = Zpte::outCache('header.htm', $tplDir, $cacheDir, true);
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function outCache($tplFileName, $tplDir = '', $cacheDir = '', $forceRefreshCache = false)
    {
        // V2-13：模板名在进入任何文件系统调用（substr/is_readable/拼接）之前校验；
        // PHP 8 的 is_readable() 遇 NUL 字节抛未捕获 ValueError（500），
        // 超长名字在部分平台产生 ENAMETOOLONG，统一改为友好 halt。
        self::validateTemplateName($tplFileName);
        // 接管 error handler（安装逻辑见 installZteErrorHandler；A1 拆分）
        self::installZteErrorHandler();
        // M8：异常路径（插件校验器/指令处理器抛异常、编译失败等）同样必须
        // 恢复 error handler——历史实现只在成功路径 restore，用户 handler
        // 被引擎覆盖后不再恢复。halt() 退出进程时 finally 不执行，无副作用。
        try {

        // .htm / .html / .zpte 均视为完整模板后缀；其他名称（含无后缀）保持原逻辑补 .htm
        $tplNameTail = strtolower(substr($tplFileName, -5));
        if (substr($tplNameTail, -4) !== '.htm' && $tplNameTail !== '.html' && $tplNameTail !== '.zpte') {
            $tplFileName .= '.htm';
        }
        // ① 校验域：解析并校验模板目录/缓存目录（A1 拆分，halt 文案与顺序保持原样）
        // B3（v1.15.0）：进程内 memo 仅缓存目录解析四元组（同请求内重复渲染
        // 同一模板跳过 4 次 realpath/stat）。memo 键含 host 标签与编译配置
        // 摘要（FPM worker 复用时 host/配置变化不得复用旧结果）。
        // buildCacheArtifactPath **不** memo 化——其内的 isCachePathSafe
        // 纵深防御（符号链接/越界复核）是检查-写入窗口的 TOCTOU 防线，
        // 语义上必须每次执行（SecurityCore 3.4 符号链接用例锁定）。
        // 容量上限 128，超限全清回源。
        // 热路径微优化：compileConfigSignature/currentHostTag 在本次调用内
        // memoKey 与下方 buildCacheArtifactPath 缓存键两处取值必然相等
        // （两处之间无用户代码可改变配置）——算一次向下传参，消除每渲染
        // 的重复 md5/序列化（渲染开销分解 spike 实测：Linux ~1µs/渲染）。
        // 语义零变化：两次取值同一调用内恒等。
        $hostTag = self::currentHostTag();
        $configSig = self::compileConfigSignature();
        $memoKey = $hostTag . '|' . $configSig . '|' . $tplDir . '|' . $cacheDir;
        if (isset(self::$cachePathMemo[$memoKey])) {
            list($tplDir2, $cacheDir2, $tplCacheBaseDir, $tplBaseDir) = self::$cachePathMemo[$memoKey];
        } else {
            list($tplDir2, $cacheDir2, $tplCacheBaseDir, $tplBaseDir) = self::resolveCacheDirectories($tplDir, $cacheDir);
            if (count(self::$cachePathMemo) > 128) {
                self::$cachePathMemo = array();
            }
            self::$cachePathMemo[$memoKey] = array($tplDir2, $cacheDir2, $tplCacheBaseDir, $tplBaseDir);
        }
        // ② 缓存产物路径域：目录树构造 + 缓存键 + 纵深防御（A1 拆分，每次执行）
        $cacheRealFilename = self::buildCacheArtifactPath($tplFileName, $tplDir2, $cacheDir2, $tplCacheBaseDir, $tplBaseDir, $hostTag, $configSig);
        $f = $tplDir2 . $tplFileName; // tpl file full name
        // 模板名含 ".." 路径分量直接拒绝（v1.14.0：此前朴素 strpos 把
        // "a..b.htm" 这类合法名也拒绝；改为按路径分量判定——仅当某段
        // 恰为 ".." 时视为穿越）。缓存文件名由模板名原文拼接，分量
        // 级遍历已封闭，普通双点串（a..b）不会越出缓存目录。
        $tplSegments = preg_split('/[\/\\\\]/', $tplFileName);
        if (in_array('..', $tplSegments, true)) {
            self::halt('"' . self::escapeHaltHtml($tplFileName) . '" is not a valid tpl path', true);
        }
        // L18 复核修复：is_file 前置——is_readable 对目录也返回 true，目录
        // 路径会进入编译流程（目录 mtime 被当模板 mtime、md5_file 返回 false）。
        // is_file 与 is_readable 共享 PHP stat 缓存（同路径连续调用第二次
        // 命中缓存），零额外 syscall
        if (is_file($f) && is_readable($f)) {
            // 模板名穿越校验：模板目录之外的文件不得编译（模板名可能来自路由参数；
            // 本方法既有失败契约为 halt，与模板缺失行为一致）
            if (!self::isTemplatePathInTplDir($f, $tplDir2)) {
                self::halt('"' . self::escapeHaltHtml($f) . '" is not a valid tpl path', true);
            }
            // ③ 锁+编译+写读域：新鲜度判定 → 编译锁 → 编译 → 原子写（A1 拆分）
            self::ensureCompiledArtifact($cacheRealFilename, $f, $tplFileName, $cacheDir, $forceRefreshCache);
            return $cacheRealFilename;
        } else {
            // V2-10：页面只显示模板名（不含部署绝对路径），完整路径写 error_log
            @error_log('Zpte 模板不存在：' . $f);
            $msg = '<p>The template file <b>' . self::escapeHaltHtml($tplFileName) . '</b> does not exists!</p>';
            self::halt($msg, true);
            die();
            //return false;
        }
        } finally {
            restore_error_handler();
        }
    }

    /**
     * 安装引擎 error handler（A1 拆分：原 outCache 内联块）
     *
     * 引擎叠加告警（日志/邮件）的安装入口：定义 zte_error_handler
     * （幂等，函数全局唯一）并 set_error_handler 挂载。调用方以
     * try/finally + restore_error_handler() 配对使用。
     *
     * @return void
     * @access private
     * @static
     */
    private static function installZteErrorHandler()
    {
        // 旧扩展点 BC（ZPTE 正名批）：用户自定义 zte_error_handler 优先于
        // 引擎默认——旧覆盖语义保留；无覆盖时引擎默认挂 zpte_ 规范名
        //（zte_error_handler 为 @deprecated 兼容钩子名——新代码请定义 zpte_error_handler）
        if (function_exists('zte_error_handler') && !function_exists('zpte_error_handler')) {
            $handlerName = 'zte_error_handler';
        } else {
            if (!function_exists('zpte_error_handler')) {
            // PHP 8.0+ 移除了 $errcontext 参数，需要兼容处理
            function zpte_error_handler($errno, $errstr, $errfile, $errline, $errcontext = null)
            {
                // D4：尊重 error_reporting()——@ 抑制时 PHP 7/8 仍会调用 handler，
                // 但 error_reporting() 返回 0；被抑制的告警不落盘、不发邮件
                if (!(error_reporting() & $errno)) {
                    return false;
                }
                // 告警分级：仅严重错误发邮件（历史实现逐条发送，高频 notice 会导致邮件轰炸）；
                // 日志写入系统临时目录（历史硬编码 /tmp/，Windows 下静默失败）
                $serious = ($errno & (E_ERROR | E_USER_ERROR | E_PARSE)) !== 0;
                $filename = sys_get_temp_dir() . "/zpte_error_handler." . date("Ymd") . ".log";
                $data = array(
                    'datetime: ' . date("Y-m-d H:i:s"),
                    '$errno: ' . Zpte::friendlyErrorType($errno),
                    '$errstr: ' . print_r($errstr, true),
                    '$errfile: ' . print_r($errfile, true),
                    '$errline: ' . print_r($errline, true)
                );
                $log_error = join("\n", $data) . "\n----\n";
                if ($serious) {
                    Zpte::sendAlarmEmail($log_error, $errno);
                }
                // D4：10MB 上限 + 单代轮转；写入失败静默（不得引发二次错误）
                Zpte::appendErrorLog($filename, $log_error);

                // 返回 false：标准错误处理继续执行（display_errors/error_log 配置生效）。
                // 历史实现无返回值（隐式 null = "已处理"），warning 被完全吞掉，
                // 与框架将 warning 转异常的做法直接冲突（评审批次 Phase 1 收敛）。
                // 引擎的日志/邮件为叠加告警，不再替代 PHP 的标准错误可见性。
                return false;
            }
            }
            $handlerName = 'zpte_error_handler';
        }
        // 错误级别：PHP 8.4+ 已废弃 E_STRICT（E_ALL 即完整集合）；8.4 以下需排除。
        // 用 constant() 以字符串运行时取值——编译期零 E_STRICT 常量解析（8.4+
        // 不产生任何弃用噪音），且消除原 require Template_error_reporting.php
        // 的多文件依赖（PHP < 8.4 纯单文件交付曾因缺该文件渲染 fatal）
        $error_level = PHP_VERSION_ID >= 80400
            ? E_ALL
            : E_ALL ^ constant('E_STRICT');
        set_error_handler($handlerName, $error_level);
    }

    /**
     * 解析并校验模板目录与缓存目录（A1 拆分：原 outCache 内联块——校验域）
     *
     * 职责：siteConf 读取、tplBaseDir/tplCacheBaseDir 必需目录解析、
     * tplDir2/cacheDir2 解析校验与 halt 语义。halt 文案与判定顺序
     * 与历史实现逐字一致（测试断言依赖）。
     *
     * @param string $tplDir 调用方传入的模板目录（可为空 = 用 siteConf['tplDir']）
     * @param string $cacheDir 调用方传入的缓存目录（可为空 = 用 siteConf['tplCacheBaseDir']）
     * @return array [模板目录（含尾分隔符）, 缓存根目录（含尾分隔符）, 缓存基目录, 模板基目录]
     * @access private
     * @static
     */
    private static function resolveCacheDirectories($tplDir, $cacheDir)
    {
        $siteConf = self::getSiteConf();
        // need tplBaseDir tplCacheBaseDir, need tplDir if $tplDir is empty.
        // 使用公共方法验证和解析路径
        $tplBaseDir = self::validateAndResolvePath(
            isset($siteConf['tplBaseDir']) ? $siteConf['tplBaseDir'] : '',
            'tplBaseDir is not a valid path: ' . (isset($siteConf['tplBaseDir']) ? $siteConf['tplBaseDir'] : 'not set'),
            true
        );
        $tplBaseDir = self::normalizePathInternal($tplBaseDir);

        $tplCacheBaseDir = self::validateAndResolvePath(
            isset($siteConf['tplCacheBaseDir']) ? $siteConf['tplCacheBaseDir'] : '',
            'tplCacheBaseDir is not a valid path: ' . (isset($siteConf['tplCacheBaseDir']) ? $siteConf['tplCacheBaseDir'] : 'not set'),
            true
        );
        $tplCacheBaseDir = self::normalizePathInternal($tplCacheBaseDir);

        $tplDir2 = '' != $tplDir ? $tplDir : (isset($siteConf['tplDir']) ? $siteConf['tplDir'] : '');
        // B-12：缺失 tplDir 给明确诊断——历史实现直接读 $siteConf['tplDir']
        // （PHP 8 下 Undefined array key 警告 + null 进 normalizePathInternal
        // 触发 Deprecated），最后 halt 文案却是误导性的 "is not a valid tpl path"
        if (!is_string($tplDir2) || '' === $tplDir2) {
            self::halt('未配置模板目录：请通过参数传入 $tplDir，或设置 $GLOBALS[\'siteConf\'][\'tplDir\']', true);
        }
        $tplDir2 = self::validateAndResolvePath($tplDir2, null, false);
        $tplDir2 = self::normalizePathInternal($tplDir2);
        self::validatePathInBase($tplDir2, $tplBaseDir, '$tplDir("' . $tplDir . '") is not a valid tpl path');

        $cacheDir2 = '' != $cacheDir ? $cacheDir : $siteConf['tplCacheBaseDir'];
        $cacheDir2 = self::validateAndResolvePath($cacheDir2, null, false);
        $cacheDir2 = self::normalizePathInternal($cacheDir2);
        // 补齐尾分隔符：required=false 分支对尚不存在的目录返回原样（无尾分隔符），
        // 直接拼接会生成 <目录名>zptec 同级目录（首次部署即失败并留下垃圾目录）
        $cacheDir2 = self::appendDirSeparator($cacheDir2);
        // {{{ check
        if (empty($tplDir2) || empty($cacheDir2)) {
            self::halt('lost parameter "$tplDir" or "$cacheDir"', true);
        }
        // }}}

        return array($tplDir2, $cacheDir2, $tplCacheBaseDir, $tplBaseDir);
    }

    /**
     * 构造编译产物完整路径并确保目录就绪（A1 拆分：原 outCache 内联块——缓存路径域）
     *
     * 职责：host 分段 + 首字母分段 + 模板相对层次 → 缓存目录树创建与
     * 前缀复核 → 缓存键（世代盐+配置摘要+host 盐）→ 产物目录创建 →
     * isCachePathSafe 纵深防御。
     *
     * @param string $tplFileName 已归一扩展名的模板名
     * @param string $tplDir2 已校验模板目录
     * @param string $cacheDir2 已校验缓存根目录
     * @param string $tplCacheBaseDir 缓存基目录（纵深防御边界）
     * @param string $tplBaseDir 模板基目录（相对层次计算基准）
     * @return string 编译产物完整路径
     * @access private
     * @static
     */
    private static function buildCacheArtifactPath($tplFileName, $tplDir2, $cacheDir2, $tplCacheBaseDir, $tplBaseDir, $hostTag, $configSig)
    {
        // G1 路径串 memo（docs/specs/2026-12-08-render-hotpath-perf-design.md）：
        // host 段拼接/normalize/前缀校验/validatePathInBase/字符净化/缓存键
        // md5 均为键 → 输出确定性计算，memo 未命中才执行；每渲染保留：
        //   - mkdir(dirExistMemo)+is_dir 自愈（15173d2 回归锁，红线）；
        //   - file_exists(产物目录)；
        //   - isCachePathSafe（TOCTOU 防线——其 realpath(dirname)+
        //     realpath(base)+is_link 每次解析当前文件系统状态，为
        //     validatePathInBase 目录级检查的超集，memo 命中跳过后者
        //     不损失防线；SecurityCore 3.4 符号链接用例锁定）。
        // memo 键含 host 分段实时值——tpl_cache_host_whitelist 中途变更
        // 下次渲染即生效（getSiteConf 实时契约保持）。
        $host = self::hostCacheDirSegment();
        $pathMemoKey = $hostTag . '|' . $configSig . '|' . $tplDir2 . '|' . $cacheDir2 . '|' . $host . '|' . $tplFileName;
        $memoHit = isset(self::$cacheArtifactPathMemo[$pathMemoKey]);
        if ($memoHit) {
            list($cacheDirBuilt, $cacheRealFilename) = self::$cacheArtifactPathMemo[$pathMemoKey];
        } else {
            // P0-4：目录分段白名单化（随机 Host 头不再创建新目录）；
            // host 隔离改由缓存键承担（下方 md5 盐含 currentHostTag）
            $index = substr(basename($tplFileName), 0, 1);
            $xx = str_replace($tplBaseDir, '', $tplDir2); // 取得文件相对目录层次以创建cache目录
            $cacheDirBuilt = $cacheDir2 . $host . '/' . $index . '/' . $xx;
            $cacheDirBuilt = self::normalizePathInternal($cacheDirBuilt);
            // mkdir 前先做文本前缀校验：host 已清洗、tplDir 已校验，正常恒通过；
            // 极端情况尽早 halt，防止在校验通过前就在 base 之外创建目录树
            $expectedCachePrefix = rtrim($tplCacheBaseDir, '/\\') . DIRECTORY_SEPARATOR;
            if (0 !== strpos($cacheDirBuilt, $expectedCachePrefix)) {
                self::halt('"' . $cacheDirBuilt . '" is not a valid cache path', true);
            }
        }
        // —— 目录创建 + 自愈（15173d2 回归锁，红线；原顺序保持：mkdir 在
        //    validatePathInBase 之前——后者的 realpath 前缀校验依赖目录已存在）——
        self::mkdir($cacheDirBuilt, 0755, true);
        if (!is_dir($cacheDirBuilt)) {
            // 目录被外部删除（清缓存/部署窗口）而存在性 memo 仍标记存在——
            // 失效自愈：清空 memo 强制重建目录树，再复核一次。以单次
            // is_dir stat 换回 memo 失效自愈能力（热路径仍省 3-4 次 stat）。
            self::$dirExistMemo = array();
            self::mkdir($cacheDirBuilt, 0755, true);
        }
        if (!is_dir($cacheDirBuilt)) {
            self::halt('"' . $cacheDirBuilt . '" is not a valid cache path', true);
        }
        if (!$memoHit) {
            self::validatePathInBase($cacheDirBuilt, $tplCacheBaseDir, '"' . $cacheDirBuilt . '" is not a valid cache path');
            // {{{ 为了安全和能正确的创建目录
            $cacheDir2x = str_replace(array(
                "*",
                "?",
                "<",
                ">",
                "|",
                "\""
            ), array(
                "_",
                "_",
                "_",
                "_",
                "_",
                "_"
            ), $cacheDirBuilt);
            // }}}
            // 缓存键：编译器世代盐 + 编译配置摘要（H2：配置变化不得复用旧产物）。
            // 配置摘要放在世代盐之前，保持 ".md5.php" 结尾形态向后兼容。
            // P0-4：host 标识纳入缓存键——目录分段默认归入 zptec/default 后，
            // 同 host 缓存隔离语义由键保证（不同 host 不共享编译产物）。
            // $hostTag/$configSig 由 outCache 传入（同一次调用内取值恒等，
            // 免去重复计算——热路径微优化，见 outCache memoKey 处注释）
            $cacheRealFilename = $cacheDir2x . $tplFileName . '.'
                . substr($configSig, 0, 12) . '.'
                . md5($tplDir2 . $tplFileName . '|' . ZPTE_COMPILER_VERSION . '|' . $hostTag) . '.php';
            if (count(self::$cacheArtifactPathMemo) > 128) {
                self::$cacheArtifactPathMemo = array();
            }
            self::$cacheArtifactPathMemo[$pathMemoKey] = array($cacheDirBuilt, $cacheRealFilename);
        }
        $cacheRealDir = dirname($cacheRealFilename) . DIRECTORY_SEPARATOR;
        $cacheRealDir = Zpte::adjustPath($cacheRealDir);
        if (!file_exists($cacheRealDir)) {
            Zpte::mkdir($cacheRealDir, 0755, true);
        }
        // 纵深防御：写入/删除目标必须位于缓存根目录内且不是符号链接
        //（每次渲染执行——TOCTOU 防线，红线）
        if (!self::isCachePathSafe($cacheRealFilename, $tplCacheBaseDir)) {
            self::halt('缓存路径不安全（越界或符号链接）：'
                . self::escapeHaltHtml($cacheRealFilename), true);
        }
        return $cacheRealFilename;
    }

    /**
     * 确保编译产物就绪：新鲜度判定 → 编译锁 → 编译 → 原子写（A1 拆分——锁/编译/写读域）
     *
     * 职责：mtime 采集、isCompiledCacheStale 判定、编译锁获取与双重检查
     * （惊群消解 + D-06 forceRefresh 并发合并）、编译与原子写委托
     * compileAndPersistArtifact、锁释放。
     *
     * @param string $cacheRealFilename 编译产物完整路径
     * @param string $f 模板文件完整路径
     * @param string $tplFileName 模板名（产物头/parse 透传）
     * @param string $cacheDir 原始缓存目录参数（parse 透传，保持历史语义）
     * @param bool $forceRefreshCache 是否强制刷新
     * @return void
     * @access private
     * @static
     */
    private static function ensureCompiledArtifact($cacheRealFilename, $f, $tplFileName, $cacheDir, $forceRefreshCache)
    {
        // tplCacheMaxTime default is one day（新鲜度判定见 isCompiledCacheStale）
        // 性能：@filemtime 单次 stat（false 即不存在）——is_file+filemtime
        // 双 stat 合并（热路径每次渲染省 1 次 syscall）
        // 5.6-8.5 兼容修复（CI run 2308 复验二）：PHP 的 stat 缓存不随
        // file_put_contents/rename 失效（5.6-8.5 均如此；8.6 起写入即失效
        // 故仅 8.6 绿）——模板 mtime/size/ctime 可能返回写入前陈旧值，
        // 致「产物比模板新」误判与 M16 memo 键陈旧（同路径连续渲染复用
        // 旧产物，间歇性）。注意 clearstatcache(true, $f) 的第二参只清
        // realpath 缓存、不清该文件 stat 缓存（PHP 文档语义，前版误用）——
        // 必须无参全清；clearstatcache 本身无 syscall，后续 stat 读取
        // 的真实 syscall 是 mtime 语义必需成本
        clearstatcache();
        $tplMtime = @filemtime($f);
        // 新鲜度判定：contentIntegrityCheck 开启时以产物头 ZPTE-TPL-MD5 与当前
        // 模板内容比对为准（mtime 回拨/丢失/秒级精度边界免疫）；默认 mtime 语义
        if (self::isCompiledCacheStale($cacheRealFilename, $f, $tplMtime, $forceRefreshCache)) {
            // 编译锁（#29）：同一缓存文件的并发编译串行化——获锁后双重检查，
            // 等待期间其他进程已完成编译则直接复用（惊群消解）；
            // flock 不可用/超时优雅降级为无锁编译（error_log 留痕，见 acquireCompileLock）
            $lockWaitStart = time();
            $lockWaited = false;
            $compileLock = self::acquireCompileLock($cacheRealFilename, $lockWaited);
            if ($compileLock === null) {
                $stillStale = true;
            } else {
                $stillStale = self::isCompiledCacheStale($cacheRealFilename, $f, $tplMtime, $forceRefreshCache);
                // D-06：forceRefresh 并发合并——forceRefresh 下双重检查恒为 stale，
                // 会把锁退化为"N 进程串行全量编译"；等待期间产物已被其他进程
                // 刷新（mtime 不早于本次等待开始）则直接复用。
                // 仅真正等待过锁（$lockWaited）才合并：顺序调用（无竞争）
                // 必须保持 forceRefresh "每次都重编译"的语义
                if ($stillStale && $lockWaited && self::forceRefreshRequested($forceRefreshCache)
                    && is_file($cacheRealFilename) && filemtime($cacheRealFilename) >= $lockWaitStart) {
                    $stillStale = false;
                }
            }
            if ($stillStale) {
                self::compileAndPersistArtifact($cacheRealFilename, $f, $tplFileName, $cacheDir);
            }
            if ($compileLock !== null) {
                self::releaseCompileLock($compileLock);
            }
        }
    }

    /**
     * 编译模板并原子写入产物（A1 拆分：原 outCache 内联块——编译/写读域）
     *
     * 职责：读模板源 → html_compress → parse 编译 → 产物头
     * （ZPTE-TPL-MD5 / ZPTE-TPL-NAME / 沙箱守卫）→ source map 登记 →
     * tempnam 临时文件写入 → 语法检查 → rename 原子替换 → OPcache 失效。
     *
     * @param string $cacheRealFilename 编译产物完整路径
     * @param string $f 模板文件完整路径
     * @param string $tplFileName 模板名（产物头/parse 透传）
     * @param string $cacheDir 原始缓存目录参数（parse 透传，保持历史语义）
     * @return void
     * @access private
     * @static
     */
    private static function compileAndPersistArtifact($cacheRealFilename, $f, $tplFileName, $cacheDir)
    {
        // E②（复核 #1 TOCTOU）：先确保静态依赖提取器就绪，并在读盘/parse 之前采样依赖指纹——
        // 若 parse 窗口内依赖被改写，产物头记录较旧指纹 → 下次校验必判 stale 重编译（保守自愈，
        // 与主文件读盘时采样对称；杜绝「头比正文新」导致陈旧正文被持续服务）
        $depsMd5 = self::computeTemplateDepsHash($f, dirname($f) . DIRECTORY_SEPARATOR);
        $s = file_get_contents($f);
        $tplMd5 = md5($s); // 原始模板内容指纹（compress 之前），嵌入产物头供命中校验
        if (function_exists('html_compress')) {
            $s = html_compress($s);
        }
        $r = Zpte::parse($s, dirname($f) . DIRECTORY_SEPARATOR, $cacheDir, $tplFileName);
        // M11：产物头记录模板名（嵌套运行时错误可标注真实子模板）；
        // 同时登记本产物的 source map 供异常行号反查
        $nameTag = str_replace(array('*/', '<?', '?>'), array('* /', '< ?', '? >'), (string)$tplFileName);
        self::$sourceMapRegistry[$cacheRealFilename] = self::$lastSourceMap;
        if (self::productSyntaxNative()) {
            // native 形态：产物头闭岛——内容为 HTML+岛自包含序列，
            // 尾部不得再挂闭合标签（HTML 模式下会成字面输出，破坏字节一致）
            $r = '<?php /* ZPTE-TPL-MD5: ' . $tplMd5 . ' */ /* ZPTE-DEPS-MD5: ' . $depsMd5 . ' */ /* ZPTE-TPL-NAME: ' . $nameTag
                . ' */ defined(\'ZPTE_LOADED\') || die(\'<h3>Access denied !</h3>\'); ?>' . $r;
        } else {
            $r = '<?php /* ZPTE-TPL-MD5: ' . $tplMd5 . ' */ /* ZPTE-DEPS-MD5: ' . $depsMd5 . ' */ /* ZPTE-TPL-NAME: ' . $nameTag
                . ' */ defined(\'ZPTE_LOADED\') || die(\'<h3>Access denied !</h3>\');' . $r . '?>';
        }

        // V2-11 + D-01：tempnam 临时文件写入 → 先对临时产物做语法
        // 检查 → 通过后再 rename 原子替换。历史顺序（先 rename 后
        // lint）存在窗口：lint 期间产物被清缓存/部署删除时，php -l
        // 报 "Could not open input file" 被误判为模板语法错误并
        // halt(255)——正常运维操作（清缓存/滚动发布）直接打出 503。
        // 临时文件在目标目录内创建（不可预测名），写入前复核符号链接，
        // 0644 + rename 原子替换；失败按失败契约中止，不得返回不存在
        // 的缓存路径。必须位于编译分支内部——缓存命中路径不经过本分支
        $tmpArtifact = self::writeCacheTempFile($cacheRealFilename, $r);
        if ($tmpArtifact === false) {
            self::halt('save compiled file failed: ' . self::escapeHaltHtml($cacheRealFilename), true);
            return;
        }

        // 语法检查仅在真正发生编译时执行（编译分支内），且作用于临时
        // 产物——lint 失败时正式产物从未出现（缓存目录不留坏产物），
        // 临时文件由 check_syntax 失败分支清理；历史实现放在 mtime
        // 判断之外：每次请求（包括缓存命中）都执行一次 check_syntax，
        // php -l 子进程派生约 40-60ms/模板，页面嵌 10 个模板即 0.5s+，
        // 且是 DoS 放大器
        self::check_syntax($tmpArtifact, $f, true);
        if (!self::renameCacheTempFile($tmpArtifact, $cacheRealFilename)) {
            @unlink($tmpArtifact);
            self::halt('save compiled file failed: ' . self::escapeHaltHtml($cacheRealFilename), true);
            return;
        }

        // OPcache 一致性（评审批次 Phase 1）：opcache.validate_timestamps=0
        // 的生产环境不会自动检测文件更新，模板改了也无法生效——主动失效
        // 编译产物的字节码缓存。check_syntax 之后调用：语法检查若经
        // opcache 路径塞入的字节码也一并失效。
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($cacheRealFilename, true);
        }
    }

    /**
     * 表达式调用面提取（token_get_all 词法扫描，阶段 1 重写）
     *
     * 手写字符扫描器会被空白/注释/字符串可调用/变量变量等形态绕过，
     * 此处改用 PHP 官方词法器：把表达式包进 "<?php expr;" 后 token 化，
     * 跳过 T_WHITESPACE/T_COMMENT/T_DOC_COMMENT，识别：
     *   - 函数调用 name(（含命名空间名 \Foo\bar）
     *   - 方法调用 ->name( / 属性访问 ->name
     *   - 静态调用 Class::method(（类名与方法名都提取）
     *   - 实例化 new Class
     *   - 动态调用面：$fn( / $$x / ${...} / ->$m / ::$m / 字符串可调用 /
     *     数组可调用 / 动态实例化——策略模式下不可静态判定，一律拒绝
     *   - 危险语言构造：反引号、include/include_once/require/require_once/eval
     *     （与是否配置策略无关，沙箱开启即拒绝）
     *
     * @param string $expr 表达式原文
     * @return array functions/methods/properties/statics/dynamic/forbidden
     * @access private
     * @static
     */
    private static function extractExpressionCalls($expr)
    {
        $calls = array(
            'functions' => array(),
            'methods' => array(),
            'properties' => array(),
            'statics' => array(),
            'dynamic' => array(),
            'forbidden' => array(),
        );
        $expr = (string)$expr;
        if (trim($expr) === '') {
            return $calls;
        }
        // 前缀 php 开放标签：表达式按 PHP 代码词法化；词法错误不会抛异常
        $rawTokens = @token_get_all('<?php ' . $expr . ';');
        if (!is_array($rawTokens)) {
            return $calls;
        }

        // 归约：丢弃空白/注释/开放标签；命名空间分段合并为单个名字 token
        $nameIds = array(T_STRING, T_NS_SEPARATOR);
        if (defined('T_NAME_QUALIFIED')) {
            $nameIds[] = T_NAME_QUALIFIED;
            $nameIds[] = T_NAME_FULLY_QUALIFIED;
            $nameIds[] = T_NAME_RELATIVE;
        }
        $sig = array();
        $buf = '';
        foreach ($rawTokens as $tok) {
            if (is_array($tok)) {
                $id = $tok[0];
                $text = $tok[1];
            } else {
                $id = null;
                $text = $tok;
            }
            if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT
                || $id === T_OPEN_TAG || $id === T_CLOSE_TAG) {
                // 空白/注释中断命名空间合并（Foo \ Bar 非法，不需要跨空白合并）
                if ($buf !== '') {
                    $sig[] = array('id' => 'name', 'text' => $buf);
                    $buf = '';
                }
                continue;
            }
            if ($id === T_INCLUDE || $id === T_INCLUDE_ONCE || $id === T_REQUIRE
                || $id === T_REQUIRE_ONCE || $id === T_EVAL
                || $id === T_PRINT || $id === T_ECHO || $id === T_EXIT) {
                // 语言构造在表达式位置出现即不可信（print/echo/exit/die 可绕过
                // 函数白名单输出或中断渲染，include/require/eval 直接执行代码）
                $calls['forbidden'][] = '语言构造 ' . strtolower(trim($text));
                continue;
            }
            if ($id === null && $text === '`') {
                // 反引号 shell 执行（token 化为单字符 '`'）
                $calls['forbidden'][] = '反引号命令执行';
                continue;
            }
            if (in_array($id, $nameIds, true)) {
                $buf .= $text;
                continue;
            }
            if ($buf !== '') {
                $sig[] = array('id' => 'name', 'text' => $buf);
                $buf = '';
            }
            $sig[] = array('id' => $id, 'text' => $text);
        }
        if ($buf !== '') {
            $sig[] = array('id' => 'name', 'text' => $buf);
        }

        $n = count($sig);
        for ($i = 0; $i < $n; $i++) {
            $t = $sig[$i];
            $id = $t['id'];
            $text = $t['text'];
            $prevText = $i > 0 ? $sig[$i - 1]['text'] : null;
            $nextText = $i + 1 < $n ? $sig[$i + 1]['text'] : null;
            $isArrow = ($prevText === '->' || $prevText === '?->');

            if ($id === T_VARIABLE) {
                if ($isArrow) {
                    // 动态方法名/属性名：$o->$m / $o->$p
                    $calls['dynamic'][] = '动态方法/属性访问';
                } elseif ($prevText === '::') {
                    $calls['dynamic'][] = '动态静态调用';
                }
                if ($nextText === '(') {
                    // $fn(...) 变量函数调用
                    $calls['dynamic'][] = '变量函数调用';
                }
                continue;
            }

            if ($id === 'name') {
                if ($nextText === '(') {
                    if ($isArrow) {
                        $calls['methods'][] = $text;
                    } elseif ($prevText === '::') {
                        // 静态方法名（类名在同级名字 token 处单独提取）
                        $calls['statics'][] = $text;
                    } elseif ($i > 0 && $sig[$i - 1]['id'] === T_NEW) {
                        // new Class(...)：实例化已在 T_NEW 分支归入 statics
                    } else {
                        $calls['functions'][] = $text;
                    }
                } elseif ($nextText === '::') {
                    // 静态调用/常量访问的类名
                    $calls['statics'][] = $text;
                } elseif ($isArrow) {
                    $calls['properties'][] = $text;
                }
                continue;
            }

            if ($id === T_NEW) {
                $nxt = $i + 1 < $n ? $sig[$i + 1] : null;
                if ($nxt === null) {
                    continue;
                }
                if ($nxt['id'] === 'name') {
                    $calls['statics'][] = $nxt['text'];
                } elseif ($nxt['id'] === T_VARIABLE || $nxt['text'] === '$' || $nxt['text'] === '(') {
                    $calls['dynamic'][] = '动态实例化';
                }
                // new class（匿名类）不在此判定：类体与构造参数仍逐个被扫描
                continue;
            }

            if ($id === T_CONSTANT_ENCAPSED_STRING) {
                if ($nextText === '(') {
                    // 字符串可调用："system"(...)
                    $calls['dynamic'][] = '字符串可调用';
                }
                continue;
            }

            if ($id === null) {
                if ($text === '$') {
                    // 变量变量：${...} 与 $$x
                    $calls['dynamic'][] = '变量变量';
                    continue;
                }
                if (($prevText === '->' || $prevText === '?->' || $prevText === '::') && $text === '{') {
                    $calls['dynamic'][] = '动态方法/属性访问';
                    continue;
                }
                if (($text === ']' || $text === ')') && $nextText === '(') {
                    // 数组可调用 / 闭包返回值调用：不可静态判定
                    $calls['dynamic'][] = '动态可调用表达式';
                    continue;
                }
            }
        }

        // 去重：同一表达式重复出现的同一调用面只报告一次
        foreach ($calls as $k => $v) {
            $calls[$k] = array_values(array_unique($v));
        }
        return $calls;
    }

    /**
     * 表达式安全检查（沙箱/策略统一入口，插件可复用）
     *
     * 判定顺序：
     *   1. 超全局变量（$GLOBALS 与 $_* 家族）——沙箱开启即拒绝（历史行为）
     *   2. 危险语言构造（反引号/include/require/eval）——沙箱开启即拒绝
     *   3. 策略白名单（仅配置 tpl_sandbox_policy 时）：
     *      函数/方法/属性/静态调用逐项校验；不可静态判定的动态调用面一律拒绝
     *
     * 未开启沙箱且无策略时直接放行（保持非沙箱模式的既有行为）。
     * 检查失败调用 halt（诊断含模板行号，$line 为 0 时省略行号）。
     *
     * @param string $expr 表达式原文
     * @param int $line 模板行号（可选，诊断用）
     * @return bool 通过返回 true；失败 halt（不返回）
     * @access public
     * @static
     */
    public static function checkExpressionAllowed($expr, $line = 0)
    {
        $siteConf = self::getSiteConf();
        $sandbox = !empty($siteConf['tpl_sandbox']);
        if (!$sandbox) {
            // 策略仅在沙箱开启时生效（与编译内核 gate 一致）
            return true;
        }
        $policy = null;
        if (isset($siteConf['tpl_sandbox_policy'])) {
            $policyConfig = $siteConf['tpl_sandbox_policy'];
            if ($policyConfig instanceof ZpteSandboxPolicy) {
                $policy = $policyConfig;
            } elseif (is_array($policyConfig)) {
                $policy = ZpteSandboxPolicy::fromArray($policyConfig);
            }
        }
        self::enforceSandboxExpression($expr, $policy, $line);
        return true;
    }

    /**
     * PHP 语句/表达式语法校验（F-08/F-09：编译期拦截非法表达式）
     *
     * 历史实现把指令/输出表达式直接拼进产物，非法表达式（括号不配对、
     * 引号未闭合、缺 as 的 foreach 等）要到产物 php -l 甚至运行时才暴露，
     * 且报错位置漂移。此处编译期即判定：
     *   - PHP 7+：token_get_all(TOKEN_PARSE) 真实解析（ParseError 归一为 false）；
     *   - PHP 5.x：无 TOKEN_PARSE——闭包定义干跑（eval 只解析不执行闭包体，
     *     无侧效应；parse 错误在 PHP 5 返回 false，告警经 error handler 吞掉）。
     *
     * @param string $stmt 完整 PHP 语句（如 "if (\$x) {}" / "echo (\$a);"）
     * @return bool 语法合法
     * @access public（内置插件 when-directive 等复用同一校验）
     * @static
     */
    public static function isPhpStatementSyntaxValid($stmt)
    {
        static $canTokenParse = null;
        if ($canTokenParse === null) {
            $canTokenParse = PHP_VERSION_ID >= 70000 && defined('TOKEN_PARSE');
        }
        if ($canTokenParse) {
            try {
                token_get_all('<?php ' . $stmt, TOKEN_PARSE);
                return true;
            } catch (ParseError $e) {
                return false;
            } catch (Throwable $e) {
                return false;
            }
        }
        // PHP 5.x 回退：闭包定义干跑（函数体不执行，无侧效应）
        set_error_handler(function () {
            return true;
        });
        $ok = false;
        try {
            $ok = eval('return function () {' . $stmt . '};') !== false;
        } catch (Exception $e) {
            $ok = false;
        }
        restore_error_handler();
        return $ok;
    }

    /**
     * 表达式语法断言（编译期 halt 形态，F-08/F-09）
     *
     * @param string $stmt 完整 PHP 语句
     * @param int $line 模板行号（0 = 未知，诊断省略行号）
     * @param string $what 诊断主语（如 "if 条件"、"输出表达式"）
     * @return void 语法非法时 halt（不返回）
     * @access public（内置插件复用）
     * @static
     */
    /**
     * 点语法形态检测（迁移引导诊断，仅字母键形态）
     *
     * 拦截对象：`$变量.裸键名`（键名 [A-Za-z_] 开头）——PHP 词法上是
     * 「连接裸常量」，运行时 PHP 8 Fatal（Undefined constant）、
     * PHP 7.x/5.6 静默垃圾输出（Warning + assumed 'name'）——编译期
     * halt 并给出迁移写法（数组键 $x['k'] / 对象属性 $obj->prop）。
     *
     * 不拦（合法 PHP 连接语义，与裸引擎行为一致）：
     *   - 点后纯数字（$item.5 = $item . 5，拼接数字——合法输出）
     *   - 点后 $（$a.$b = $a . $b，变量连接）
     *   - 点两侧带空格（$a . $b 显式连接形态）
     *   - 点前是数字（1.5 浮点字面量）
     *   - 引号字符串内的点（点前非 $ 变量）、-> 属性链（无点形态）
     *
     * @param string $stmt 组装后的 PHP 语句（与 assertExpressionSyntax 同口径）
     * @return string|null 命中的点语法片段（如 "$item.name"）；无则 null
     * @access private
     * @static
     */
    private static function detectDotSyntax($stmt)
    {
        // 字母键：.键名 → 连接裸常量（运行时 Fatal/垃圾输出）
        if (preg_match('/\\$\\w+(?:\\.[A-Za-z_][A-Za-z0-9_]*)+/', $stmt, $m)) {
            return $m[0];
        }
        // 数字键：.5 → PHP 词法解析为浮点字面量 0.5（产物 Parse error）
        if (preg_match('/\\$\\w+\\.[0-9]+(?:\\.[A-Za-z0-9_]+)*/', $stmt, $m)) {
            return $m[0];
        }
        return null;
    }

    /**
     * 点语法诊断消息（validate 路径——与编译期 assertExpressionSyntax
     * 同一 detectDotSyntax 判定，双路径不漂移）
     *
     * @param string $expr 表达式原文
     * @param int $line 模板行号
     * @return array 诊断消息列表
     * @access private
     * @static
     */
    private static function dotSyntaxMessages($expr, $line)
    {
        $hit = self::detectDotSyntax($expr);
        if ($hit !== null) {
            return array('模板语法错误：检测到点语法 "' . $hit . '"（第 ' . $line . ' 行）——PHP 词法陷阱：.5 会被解析为浮点字面量、.键名 是连接裸常量。正确写法：数组键 $item[\'name\'] 或 $item[5]；对象属性 $obj->name；字符串拼接 $item . 5（带空格）');
        }
        return array();
    }

    public static function assertExpressionSyntax($stmt, $line, $what)
    {
        // 点语法迁移引导诊断（先于语法校验——字母键形态是合法 PHP
        // （连接裸常量），语法校验不拦；命中即 halt 给迁移写法指引。
        // 点后纯数字为合法连接（$item . 5），不在拦截范围
        $dotHit = self::detectDotSyntax($stmt);
        if ($dotHit !== null) {
            self::halt('模板语法错误：检测到点语法 "' . self::escapeHaltHtml($dotHit) . '"（' . $what . '，第 ' . $line . ' 行）——PHP 词法陷阱：.5 会被解析为浮点字面量（0.5）致产物语法错误，.键名 是连接裸常量致运行时 Fatal。正确写法：字符串拼接 $item . 5（带空格）或 {$item}5（静态文本）；数组键 $item[' . "'name'" . ']；对象属性 $obj->name', true);
        }
        if (!self::isPhpStatementSyntaxValid($stmt)) {
            $lineInfo = $line > 0 ? '（第 ' . $line . ' 行）' : '';
            self::halt('模板语法错误：' . $what . '不是合法的 PHP 表达式' . $lineInfo
                . '——请检查括号/引号配对与表达式完整性。', true);
        }
    }

    /**
     * 沙箱/策略执行主体（超全局 + 危险构造 + 策略白名单）
     *
     * @param string $expr 表达式原文
     * @param ZpteSandboxPolicy|null $policy 策略对象（null = 仅布尔沙箱）
     * @param int $line 模板行号
     * @return void
     * @access private
     * @static
     */
    private static function enforceSandboxExpression($expr, $policy, $line)
    {
        $lineInfo = $line > 0 ? '（第 ' . $line . ' 行）' : '';
        $calls = self::extractExpressionCalls($expr);
        if (preg_match(self::ZPTE_SUPERGLOBAL_PATTERN, $expr)) {
            self::halt('沙箱模式：禁用超全局变量访问' . $lineInfo, true);
        }
        foreach ($calls['forbidden'] as $kind) {
            self::halt('沙箱模式：禁止' . $kind . $lineInfo, true);
        }
        if ($policy === null) {
            return;
        }
        $builtin = array('isset', 'empty', 'array', 'list', 'unset');
        foreach ($calls['functions'] as $fn) {
            if (in_array(strtolower($fn), $builtin, true)) {
                continue; // PHP 语言构造是语法非函数，永远放行
            }
            if (!$policy->isFunctionAllowed($fn) && !$policy->isFunctionAllowed(self::shortCallName($fn))) {
                self::halt('沙箱策略：禁止调用函数 ' . $fn . $lineInfo, true);
            }
        }
        foreach ($calls['methods'] as $m) {
            if (!$policy->isMethodAllowed($m)) {
                self::halt('沙箱策略：禁止调用方法 ' . $m . $lineInfo, true);
            }
        }
        foreach ($calls['properties'] as $p) {
            if (!$policy->isPropertyAllowed($p)) {
                self::halt('沙箱策略：禁止访问属性 ' . $p . $lineInfo, true);
            }
        }
        foreach ($calls['statics'] as $s) {
            if (!$policy->isStaticAllowed($s) && !$policy->isStaticAllowed(self::shortCallName($s))) {
                self::halt('沙箱策略：禁止静态调用/实例化 ' . $s . $lineInfo, true);
            }
        }
        foreach ($calls['dynamic'] as $kind) {
            self::halt('沙箱策略：禁止' . $kind . '（无法静态判定' . $lineInfo . '）', true);
        }
    }

    /**
     * 调用名短名提取（\Foo\bar → bar），用于白名单短名匹配
     *
     * @param string $name 完整调用名
     * @return string 最后一段名字
     * @access private
     * @static
     */
    private static function shortCallName($name)
    {
        $pos = strrpos($name, '\\');
        return $pos === false ? $name : substr($name, $pos + 1);
    }

    /**
     * 沙箱策略执行（P5-4）：表达式调用面逐一过白名单，未列出即 halt
     *
     * 保留为私有兼容入口：策略模式下等价于 enforceSandboxExpression。
     *
     * @param string $expr 表达式原文
     * @param ZpteSandboxPolicy $policy 策略对象
     * @param int $line 模板行号（诊断用）
     * @return void
     * @access private
     * @static
     */
    /**
     * trans 指令的表达式承载面（沙箱检查用）
     *
     * trans 的 count 与占位符属性值在产物中是裸 PHP 表达式（key/zero/one/
     * other 经 var_export 转义，不参与求值）。这些值在模板标签里被双引号
     * 包裹，字符串感知的调用面提取会把它们当字面量跳过——此处从标签体
     * 解码出表达式承载面，与指令体一并送检。
     *
     * @param array $t directive token
     * @return string 检查用表达式面
     * @access private
     * @static
     */
    private static function transExpressionSurface($t)
    {
        $surface = $t['body'];
        if (preg_match_all('/(\w+)\s*=\s*"([^"]*)"/', $t['body'], $attrs, PREG_SET_ORDER)) {
            foreach ($attrs as $attr) {
                if ($attr[1] === 'count' || !in_array($attr[1], array('key', 'zero', 'one', 'other'), true)) {
                    $surface .= ' ' . $attr[2];
                }
            }
        }
        return $surface;
    }

    /**
     * 编译缓存新鲜度判定（outCache 编译分支与编译锁双重检查共用）
     *
     * contentIntegrityCheck 开启（siteConf 或 TPL_CONTENT_INTEGRITY_CHECK 常量）：
     * 以"编译时模板内容 md5"（产物头 ZPTE-TPL-MD5）与当前模板内容比对为准，
     * mtime 回拨/丢失/秒级精度边界全部免疫；产物无校验头视为失效重编译补齐。
     * 默认关闭：维持既有 mtime 语义（tplMtime >= cacheMtime 即失效）。
     *
     * @param string $cacheRealFilename 编译产物路径
     * @param string $f 模板文件路径
     * @param int|false $tplMtime 模板 mtime
     * @param bool $forceRefreshCache 强制刷新
     * @return bool 需要重新编译
     * @access private
     * @static
     */
    private static function isCompiledCacheStale($cacheRealFilename, $f, $tplMtime, $forceRefreshCache)
    {
        clearstatcache(); // 无参全清（第二参只清 realpath，不清 stat——见入口注释）
        // D-06：forceRefresh 语义 = 无条件重编译，必须在一切新鲜度判定
        //（含 M16 同秒平局指纹短路）之前判定——否则同秒内 force 调用
        // 被 M16 的 return false 短路，强制刷新静默失效（核实者
        // 发现：同进程连续 force 调用 mtime 恒不变、耗时降为命中级）
        if (self::forceRefreshRequested($forceRefreshCache)) {
            return true;
        }
        $cacheMtime = @filemtime($cacheRealFilename); // 单次 stat（false 即不存在）
        if ($cacheMtime === false) {
            return true;
        }
        $siteConf = self::getSiteConf();
        $tplCacheMaxTime = isset($siteConf['tplCacheMaxTime']) && $siteConf['tplCacheMaxTime'] > 0 ? $siteConf['tplCacheMaxTime'] : 3 * 60 * 60;
        $contentIntegrityCheck = (isset($siteConf['contentIntegrityCheck']) && $siteConf['contentIntegrityCheck']) || (defined('TPL_CONTENT_INTEGRITY_CHECK') && TPL_CONTENT_INTEGRITY_CHECK);
        $md5Verified = false;
        if ($contentIntegrityCheck) {
            $artifactHead = (string)@file_get_contents($cacheRealFilename, false, null, 0, 256);
            if (self::isArtifactDepsHeadFresh($artifactHead, $f, md5_file($f))) {
                $md5Verified = true;
            } else {
                return true;
            }
        }
        if ($cacheMtime + $tplCacheMaxTime < time()) {
            return true;
        }
        if (!$contentIntegrityCheck && $tplMtime !== false && $tplMtime >= $cacheMtime) {
            // M16：mtime 相等/更新时用产物头内容指纹复核。
            //  - 同秒内编译后再次渲染：内容未变 → 命中缓存（历史实现恒判 stale，
            //    同秒连续请求重复编译；并发下 10 进程放大为多次编译）；
            //  - 同秒内修改内容（mtime 不变）→ 指纹不同 → 仍会失效。
            // 性能（热路径主热点）：编译后同秒内每次渲染都会落入本分支做
            // 读头+md5（~15-20µs）。进程内 memo：键含产物/模板 mtime 与
            // 模板文件大小——真实验证通过后同进程复用；同秒同大小改内容
            // 属极端场景（大小不变的改写），mtime 变化/大小变化/进程重启
            // 均会重新验证（保守方向不变）
            // M5 复核修复：键加 ctime（改变时间）——同秒同大小改写（内容变、
            // size/mtime 不变）时 ctime 变 → 键变 → 重验；保留 mtime 部署
            // （rsync -a）产生新文件 ctime 变 → 同样重验。极端残留：同
            // mtime 同大小同 ctime 改内容不会被发现（文档注记）
            // 内容指纹修复（CI run 2317/DIAG 现场确认）：tieKey 的纯元数据
            // 字段（mtime|size|ctime）在同秒快节奏的连续渲染下碰撞（同秒
            // 同 size 同 ctime 的不同内容模板）——memo 跨内容命中，复用
            // 另一模板的产物（串扰）。追加模板头部 4KB 的 md5 指纹作内容
            // 判据（读 4KB + md5 ≈ 10µs，远低于全文件 md5；不同内容的
            // 头部指纹碰撞概率可忽略）。M5 注记的「同 mtime 同大小同
            // ctime 改内容不会被发现」边界就此封闭
            // tplHeadFingerprint（v1.20.0 并发批次）：头部指纹带 1s 固定窗
            // TTL + 元数据快路径——同元数据改写的检出延迟 ≤1s（有界），
            // 其余改写（mtime/size/ctime 任一变化）立即重算零延迟
            $tplHeadMd5 = self::tplHeadFingerprint($f);
            $depsSig = self::templateDepsStatSignature($f, dirname($f) . DIRECTORY_SEPARATOR);
            $tieKey = $cacheRealFilename . '|m16|' . $cacheMtime . '|' . $tplMtime . '|' . @filesize($f) . '|' . @filectime($f) . '|' . $tplHeadMd5 . '|' . $depsSig;
            if (!isset(self::$fingerprintVerified[$tieKey])) {
                $artifactHead = (string)@file_get_contents($cacheRealFilename, false, null, 0, 256);
                if (self::isArtifactDepsHeadFresh($artifactHead, $f, @md5_file($f))) {
                    if (count(self::$fingerprintVerified) > 256) {
                        self::$fingerprintVerified = array();
                    }
                    self::$fingerprintVerified[$tieKey] = true;
                    return false;
                }
                return true;
            }
            return false;
        }
        if (isset($_SERVER['SCRIPT_FILENAME'])) {
            $scriptMtime = @filemtime($_SERVER['SCRIPT_FILENAME']); // 单次 stat
            if ($scriptMtime !== false && $scriptMtime > $cacheMtime) {
                return true;
            }
        }
        // D-02：mtime 判定全部通过后再做产物头内容指纹兜底比对——模板在编译
        // 过程中被原地改写时（写者先落一半、编译器读到半成品、写者补全后
        // mtime 推后），产物 mtime 比模板新，上述 mtime 分支全部失效；但产物
        // 头 ZPTE-TPL-MD5 记录的是半成品指纹，与当前模板不符即判 stale 重编译。
        // 默认启用（成本：读产物头 256B + md5_file 模板）；contentIntegrityCheck
        // 已校验过则跳过（同一逻辑前置）
        // 性能：同产物（mtime 相同）的指纹已验证过 → 进程内 memo 跳过重复
        // 读头+md5（热路径每次渲染省 ~10-15µs）；产物重建（mtime 变）后
        // 重新验证。保守方向不变：memo 未命中仍执行完整比对
        // M5 复核修复：键加模板 ctime（同 M16——降低保留 mtime 部署风险）
        // 内容指纹修复（同 M16 tieKey——D-02 键不含 size/mtime，碰撞面更大）
        // tpl_freshness_mode=fast（opt-in，默认 strict；设计稿
        // docs/specs/2026-12-08-render-hotpath-perf-design.md）：
        // 非 tie 分支 fpMemoKey 去掉 4KB 头部 md5（省每渲染读头+md5
        // ~7-15µs）——键改 cacheRealFilename|cacheMtime|ctime|size 纯元数据。
        // 检出能力：mtime 保持型改写（rsync -a）ctime 必变 → 键变 →
        // memo miss → 下方全验（产物头 256B + md5_file）照常执行；
        // 已登记窗口（fast 模式专属，见部署文档）：同 cacheMtime 同
        // ctime 秒 同 size 的 mtime 保持型改写（POSIX 秒粒度巧合）——
        // 该进程内旧产物最长服务至元数据再变化或 TTL；
        // Windows 自动回落 strict（filectime 为创建时间，原地改写不变，
        // 元数据键对该平台同尺寸改写永久盲）；
        // tie 分支（M16）不适用本开关——指纹语义逐字不动（红线）；
        // 非 fast 值一律按 strict（性能配置，typo 朝安全方向回落）。
        $freshnessFast = isset($siteConf['tpl_freshness_mode'])
            && $siteConf['tpl_freshness_mode'] === 'fast'
            && !(defined('PHP_OS_FAMILY')
                ? PHP_OS_FAMILY === 'Windows'
                : strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');
        $depsSig = self::templateDepsStatSignature($f, dirname($f) . DIRECTORY_SEPARATOR);
        if ($freshnessFast) {
            $fpMemoKey = $cacheRealFilename . '|d02f|' . $cacheMtime . '|' . @filectime($f) . '|' . @filesize($f) . '|' . $depsSig;
        } else {
            $tplHeadMd5 = self::tplHeadFingerprint($f);
            $fpMemoKey = $cacheRealFilename . '|' . $cacheMtime . '|' . @filectime($f) . '|' . $tplHeadMd5 . '|' . $depsSig;
        }
        if (!$md5Verified && !isset(self::$fingerprintVerified[$fpMemoKey])) {
            $artifactHead = (string)@file_get_contents($cacheRealFilename, false, null, 0, 256);
            if (!self::isArtifactDepsHeadFresh($artifactHead, $f, @md5_file($f))) {
                return true;
            }
            if (count(self::$fingerprintVerified) > 256) {
                self::$fingerprintVerified = array();
            }
            self::$fingerprintVerified[$fpMemoKey] = true;
        }
        return false;
    }

    /**
     * v1.22.0：流式渲染入口（生成器）——首屏骨架先 yield，defer 慢组件随后逐个产出
     *
     * 阶段 1 复用 outString（OB 自开自关）；每次 yield 前挂起流上下文防交叉污染；
     * 守卫析构仅丢弃本流剩余队列（绝不 yield），shutdown 不会倾倒未消费组件。
     *
     * @param string $tplFileName 模板名
     * @param string $tplDir 模板目录
     * @param string $cacheDir 缓存目录
     * @param array|null $vars 模板变量
     * @param array $options 可选 emitHead（默认 true）
     * @return \Generator（仅 docblock，守 PHP 5.6 无返回类型声明）
     */
    public static function stream($tplFileName, $tplDir = '', $cacheDir = '', $vars = null, array $options = array())
    {
        $streamId = function_exists('zpte_defer_begin_stream') ? zpte_defer_begin_stream() : null;
        $guard = new ZpteStreamGuard($streamId);
        $head = self::outString($tplFileName, $tplDir, $cacheDir, false, $vars);
        if ($streamId !== null) {
            zpte_defer_suspend_stream($streamId);
        }
        $noHead = isset($options['emitHead']) && $options['emitHead'] === false;
        if ($noHead && $streamId === null) {
            Zpte::halt('options[\'emitHead\'] => false 需要加载 plugins/component-defer.php 且模板仅含 defer="event" 组件', true);
        }
        if ($streamId !== null && function_exists('zpte_defer_stream_has_event')) {
            $hasEvent = zpte_defer_stream_has_event($streamId);
            if ($hasEvent && !$noHead) {
                Zpte::halt('defer="event" 要求 stream() 设置 options[\'emitHead\'] => false（独立 text/event-stream 端点，禁止与 HTML 首屏混流）', true);
            }
            if ($noHead && (trim($head) !== '' || !$hasEvent)) {
                Zpte::halt('options[\'emitHead\'] => false 仅限纯 defer="event" 组件模板（首屏含普通 HTML 或无 event 组件，禁止 SSE 协议混流）', true);
            }
            zpte_defer_set_stream_allow_event($streamId, $noHead && $hasEvent);
        }
        if (!$noHead) {
            yield $head;
        }
        if ($streamId !== null) {
            while (true) {
                zpte_defer_resume_stream($streamId);
                $item = zpte_defer_dequeue($streamId);
                if ($item === null) {
                    zpte_defer_suspend_stream($streamId);
                    break;
                }
                $chunk = zpte_defer_render_item($item);
                // 每次 yield 前挂起，调用方两次迭代间或 outStream 回调内的宿主渲染不得串流
                zpte_defer_suspend_stream($streamId);
                yield $chunk;
            }
            if ($noHead) {
                yield self::siteConfValue('tpl_defer_event_format') === 'jsonl'
                    ? "{\"done\":true}\n"
                    : "event: zpte-done\ndata: {}\n\n";
            }
            zpte_defer_end_stream($streamId, false);
            $streamId = null;
            $guard->id = null;
        }
    }

    /**
     * v1.22.0：回调式流式输出——逐块回调 $onChunk；为 null 时直接 echo 并刷新当前顶层 OB
     *
     * @param string $tplFileName 模板名
     * @param string $tplDir 模板目录
     * @param string $cacheDir 缓存目录
     * @param array|null $vars 模板变量
     * @param callable|null $onChunk 块回调 function(string $chunk)
     * @param array $options 透传 stream() 选项
     * @return void
     */
    public static function outStream($tplFileName, $tplDir = '', $cacheDir = '', $vars = null, $onChunk = null, array $options = array())
    {
        if ($onChunk !== null && !is_callable($onChunk)) {
            self::halt('outStream 的 onChunk 必须是可调用对象或 null', true);
        }
        foreach (self::stream($tplFileName, $tplDir, $cacheDir, $vars, $options) as $chunk) {
            if ($onChunk !== null) {
                call_user_func($onChunk, $chunk);
            } else {
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                @flush();
            }
        }
    }

    /**
     * v1.22.0：只读暴露编译配置签名（供组件级缓存键纳入 auto_escape/默认转义/沙箱等安全维度）
     * 仅委托既有私有实现，零行为变化。
     */
    public static function getCompileConfigSignature()
    {
        return self::compileConfigSignature();
    }

    /**
     * v1.22.0：只读暴露模板静态依赖链签名（供组件缓存命中路径经 1s 固定窗快路径判定失效）
     * 仅委托既有私有实现，零行为变化。
     */
    public static function getTemplateDepsSignature($f, $tplDir = '')
    {
        return self::templateDepsStatSignature($f, $tplDir);
    }

    /**
     * E②：校验产物头指纹是否与当前模板及其静态依赖链一致
     *
     * 含 ZPTE-DEPS-MD5 的新产物：比对依赖链联合哈希（已含主文件内容哈希）；
     * 旧产物（无 ZPTE-DEPS-MD5 头）：保守返回 false，触发一次重编译自动补齐新头。
     */
    private static function isArtifactDepsHeadFresh($artifactHead, $f, $currentMainMd5)
    {
        // ① 主文件自身内容指纹：与既有 ZPTE-TPL-MD5 严格比对逐字节等价（不可省略——
        //    无依赖模板的依赖哈希恒为空映射哈希，若跳过本步将丢失主文件同秒改写检出）
        if (!preg_match('/ZPTE-TPL-MD5: ([a-f0-9]{32})/', $artifactHead, $mMain)
            || $currentMainMd5 === false || $mMain[1] !== $currentMainMd5
        ) {
            return false;
        }
        // ② 依赖链联合指纹（增量第二道校验；旧产物无此头 → 保守重编一次补齐）
        if (!preg_match('/ZPTE-DEPS-MD5: ([a-f0-9]{32})/', $artifactHead, $mDeps)) {
            return false;
        }
        return $mDeps[1] === self::computeTemplateDepsHash($f, dirname($f) . DIRECTORY_SEPARATOR);
    }

    /**
     * E②：计算模板依赖链联合指纹（主文件 + 全部静态 extends/embed/component/template 目标）
     *
     * 递归收集静态字面量依赖（限深 16 + visited 防环；literal/注释内伪依赖不计），
     * 以「realpath => md5_file（缺失记 missing）」排序序列化取 md5——任一父模板或
     * 骨架内容变化（含同 mtime 回拨）均改变联合指纹，触发引用页重编译。
     *
     * @param string $f 主模板文件路径
     * @param string $tplDir 模板目录（空则取 dirname($f)）
     * @return string 32 位 md5
     */
    public static function computeTemplateDepsHash($f, $tplDir = '')
    {
        $files = array();
        self::collectTemplateDepsFiles($f, $tplDir, 0, $files);
        $mainKey = realpath($f) !== false ? realpath($f) : (string)$f;
        unset($files[$mainKey]); // 主文件新鲜度由既有 tplHeadFingerprint + md5_file 负责，不重复计入
        ksort($files, SORT_STRING);
        $map = array();
        foreach ($files as $path => $unused) {
            // 冷编译/校验实时读盘：不预写运行期 1s 缓存，避免冷编译同秒改写盲区
            $map[$path] = is_file($path) ? (string)@md5_file($path) : 'missing';
        }
        return md5(serialize($map));
    }

    /**
     * E②：依赖链内容签名（驱动 M16/D-02 验证 memo 键）——复用单文件 1s 固定窗
     * 内容指纹：无依赖模板仅主文件一次 memo 查询（近零开销）；依赖文件同元数据
     * 1s 内复用 md5（零重复读盘），元数据变化或 TTL 到期自动重算并使验证 memo 失效。
     */
    private static function templateDepsStatSignature($f, $tplDir = '')
    {
        $files = array();
        self::collectTemplateDepsFiles($f, $tplDir, 0, $files);
        $mainKey = realpath($f) !== false ? realpath($f) : (string)$f;
        unset($files[$mainKey]); // 无静态依赖模板：空签名，零额外读盘，热路径与既有行为一致
        if (empty($files)) {
            return '';
        }
        ksort($files, SORT_STRING);
        $parts = array();
        foreach ($files as $path => $unused) {
            $parts[] = $path . ':' . self::dependencyFileFingerprint($path);
        }
        return md5(implode('|', $parts));
    }

    /**
     * E②：单文件内容指纹（带 1s 固定窗 TTL + 元数据快路径，与 tplHeadFingerprint 同契约）
     *
     * 元数据（mtime|size|ctime）与缓存一致且未超 1.0s → 直接复用 md5（零读盘）；
     * 元数据变化或 TTL 到期 → 重新 md5_file（缺失文件记 missing，出现后立即检出）。
     */
    private static function dependencyFileFingerprint($path)
    {
        $st = @stat($path);
        $metaKey = $path . '|' . ($st === false ? 'missing' : $st['mtime'] . '-' . $st['size'] . '-' . $st['ctime']);
        $now = microtime(true);
        if (isset(self::$templateDepsFileMd5Memo[$metaKey])) {
            $entry = self::$templateDepsFileMd5Memo[$metaKey];
            if ($now - $entry['t'] < 1.0) {
                return $entry['md5'];
            }
        }
        $md5 = ($st !== false && is_file($path)) ? (string)@md5_file($path) : 'missing';
        if (count(self::$templateDepsFileMd5Memo) > 256) {
            self::$templateDepsFileMd5Memo = array();
        }
        self::$templateDepsFileMd5Memo[$metaKey] = array('t' => $now, 'md5' => $md5);
        return $md5;
    }

    /**
     * E②：内核内置静态依赖提取（单文件交付零插件依赖；不加载任何插件文件）
     *
     * 与插件层 zpte_extract_static_template_deps 同契约：屏蔽 literal 块与模板注释，
     * 提取 extends/embed/component/template 字面量目标，跳过动态表达式，保序去重。
     */
    private static function extractStaticDepsInternal($source)
    {
        $guards = array();
        $protected = self::protectLiteralBlocks($source, $guards);
        $left = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
        $right = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');
        $protected = preg_replace('/' . $left . '\*.*?\*' . $right . '/s', '', $protected);
        $deps = array();
        $seen = array();
        if (!preg_match_all('/' . $left . '([A-Za-z_][A-Za-z0-9_\-]*)(?:\s+(.*?))?' . $right . '/s', $protected, $ms, PREG_SET_ORDER)) {
            return array();
        }
        foreach ($ms as $m) {
            $op = strtolower($m[1]);
            $params = isset($m[2]) ? trim($m[2]) : '';
            $name = '';
            if ($op === 'embed' || $op === 'component') {
                $name = function_exists('zpte_scan_directive_name_attr')
                    ? zpte_scan_directive_name_attr($params)
                    : self::scanDirectiveNameAttrInternal($params);
            } elseif ($op === 'extends' || $op === 'template') {
                if ($params === '' || strpos($params, '$') !== false
                    || (strpos($params, '?') !== false && strpos($params, ':') !== false)
                ) {
                    continue;
                }
                if ($params[0] === '"' || $params[0] === "'") {
                    if (!preg_match('/^(["\'])(.*?)\1/s', $params, $qm)) {
                        continue;
                    }
                    $name = $qm[2];
                } else {
                    $parts = preg_split('/\s+/', $params, 2);
                    $name = $parts[0];
                }
            } else {
                continue;
            }
            if ($name === '') {
                continue;
            }
            $dk = $op . "\0" . $name;
            if (!isset($seen[$dk])) {
                $seen[$dk] = true;
                $deps[] = array('type' => $op, 'name' => $name);
            }
        }
        return $deps;
    }

    /** E②：内核内置顶层引号感知 name= 扫描（未加载继承插件时使用） */
    private static function scanDirectiveNameAttrInternal($params)
    {
        $len = strlen($params);
        $quote = null;
        $i = 0;
        while ($i < $len) {
            $ch = $params[$i];
            if ($quote !== null) {
                if ($ch === '\\' && $i + 1 < $len) {
                    $i += 2;
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                $i++;
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $i++;
                continue;
            }
            if (($ch === 'n' || $ch === 'N') && ($i === 0 || !preg_match('/[A-Za-z0-9_\-]/', $params[$i - 1]))) {
                if (preg_match('/\Gname\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $params, $m, 0, $i)) {
                    return isset($m[2]) && $m[2] !== '' ? $m[2] : (isset($m[3]) ? $m[3] : '');
                }
            }
            $i++;
        }
        return '';
    }

    /** E②：递归收集模板及其静态依赖文件（带 1s TTL 列表 memo；realpath 为键防环） */
    private static function collectTemplateDepsFiles($f, $tplDir, $depth, &$files)
    {
        $real = realpath($f);
        $key = $real !== false ? $real : (string)$f;
        if (isset($files[$key]) || $depth > 16) {
            return;
        }
        $files[$key] = true;
        $st = @stat($f);
        $memoKey = $key . '|' . ($st === false ? 'missing' : $st['mtime'] . '-' . $st['size'] . '-' . $st['ctime']);
        $now = microtime(true);
        if (isset(self::$templateDepsListMemo[$memoKey])) {
            $entry = self::$templateDepsListMemo[$memoKey];
            if ($now - $entry['t'] < 1.0) {
                if ($depth < 16) {
                    foreach ($entry['deps'] as $depFile) {
                        self::collectTemplateDepsFiles($depFile, $tplDir, $depth + 1, $files);
                    }
                }
                return;
            }
        }
        $deps = array();
        $src = is_file($f) ? (string)@file_get_contents($f) : '';
        if ($src !== '') {
            $rawDeps = function_exists('zpte_extract_static_template_deps')
                ? zpte_extract_static_template_deps($src)
                : self::extractStaticDepsInternal($src);
            $baseDir = self::normalizeTplDir($tplDir !== '' ? $tplDir : dirname($f));
            foreach ($rawDeps as $d) {
                $name = str_replace(array('..', " "), array('', ''), (string)$d['name']);
                if ($name === '') {
                    continue;
                }
                $candidate = $baseDir . $name;
                // 字面量依赖若越出模板根（realpath 可判定时），交由运行时边界守卫处理，不纳入指纹
                if (is_file($candidate)) {
                    $deps[] = $candidate;
                } else {
                    $deps[] = $candidate; // 缺失也登记（missing → 出现后自动失效）
                }
            }
        }
        if (count(self::$templateDepsListMemo) > 256) {
            self::$templateDepsListMemo = array();
        }
        self::$templateDepsListMemo[$memoKey] = array('t' => $now, 'deps' => $deps);
        if ($depth < 16) {
            foreach ($deps as $depFile) {
                self::collectTemplateDepsFiles($depFile, $tplDir, $depth + 1, $files);
            }
        }
    }

    /**
     * 模板头部 4KB 指纹（带 1s 固定窗 TTL + 元数据快路径）
     *
     * v1.20.0 并发批次（docs/specs/2026-12-08-concurrent-codegen-design.md）：
     * M16/D-02 的 memo 键含头部内容指纹——指纹必须在查表前算出，故每渲染
     * 一次「读模板头 4KB + md5」（实测 ~12.6µs，全链占比 ~21%；6 worker
     * 并发争用下放大为 +37~67% 吞吐损失）。本方法将该计算缓存：
     *   - 元数据快路径：mtime/size/ctime 与缓存时一致 → TTL 内复用指纹
     *     （不重读文件）——同元数据改写的检出延迟 ≤1s（有界，TTL 到期
     *     下一次渲染即检出）；
     *   - 元数据任一变化（mtime/size/ctime）→ 立即重算——常规改写
     *     （mtime 更新/size 变化）检出零延迟，rsync -a 保留 mtime 改写
     *     由 ctime 变化触发立即重算；
     *   - 固定窗（自计算时刻起算，非滑动）——持续流量下不会无限顺延
     *     检出；容量 256 超限全清（B3 同款）。
     *
     * @param string $f 模板文件路径
     * @return string 头部 4KB 的 md5
     * @access private
     * @static
     */
    private static function tplHeadFingerprint($f)
    {
        $now = microtime(true);
        $mtime = @filemtime($f);
        $meta = ($mtime === false ? 'f' : $mtime) . '|' . @filesize($f) . '|' . @filectime($f);
        $cached = isset(self::$tplHeadFpCache[$f]) ? self::$tplHeadFpCache[$f] : null;
        if (is_array($cached) && $cached[1] === $meta && $cached[2] > $now) {
            return $cached[0];
        }
        $md5 = md5((string) @file_get_contents($f, false, null, 0, 4096));
        if (count(self::$tplHeadFpCache) > 256) {
            self::$tplHeadFpCache = array();
        }
        self::$tplHeadFpCache[$f] = array($md5, $meta, $now + 1.0);
        return $md5;
    }

    /**
     * forceRefresh 是否生效（参数 / siteConf.forceRefreshCache / TPL_FORCE_CACHE 常量）
     *
     * D-06：outCache/outHTML 的锁内合并与 isCompiledCacheStale 共用同一判定。
     *
     * @param bool $forceRefreshCache 调用方传入的强制刷新标志
     * @return bool
     * @access private
     * @static
     */
    private static function forceRefreshRequested($forceRefreshCache)
    {
        $siteConf = self::getSiteConf();
        return (bool)$forceRefreshCache
            || (isset($siteConf['forceRefreshCache']) && $siteConf['forceRefreshCache'])
            || (defined('TPL_FORCE_CACHE') && TPL_FORCE_CACHE);
    }

    /**
     * HTML 缓存新鲜度判定（M17）
     *
     * outHTML 的产物就是 HTML 内容，不能像 PHP 产物那样把内容指纹写进文件头
     * （会改变输出），改用同名 .md5 边车文件记录模板内容指纹：
     *   - 模板 mtime 严格更新 → 失效；
     *   - mtime 相等（同一秒内修改/编译）→ 指纹不同才失效，既修复同秒修改
     *     漏更新，也避免未修改时反复重渲染；
     *   - 超过 tplCacheMaxTime → 失效（与 outCache 语义一致）。
     *
     * @param string $f 模板文件
     * @param string $cacheRealFilename HTML 缓存文件
     * @param int $tplCacheMaxTime 缓存最长存活秒数
     * @param bool $forceRefreshCache 是否强制刷新
     * @return bool true = 需要重新渲染
     * @access private
     * @static
     */
    private static function htmlCacheIsStale($f, $cacheRealFilename, $tplCacheMaxTime, $forceRefreshCache)
    {
        if ($forceRefreshCache || !file_exists($cacheRealFilename)) {
            return true;
        }
        $cacheMtime = filemtime($cacheRealFilename);
        $tplMtime = filemtime($f);
        if ($cacheMtime === false || $tplMtime === false) {
            return true;
        }
        if ($cacheMtime + $tplCacheMaxTime < time()) {
            return true;
        }
        if ($tplMtime > $cacheMtime) {
            return true;
        }
        if ($tplMtime === $cacheMtime) {
            $sidecar = $cacheRealFilename . '.md5';
            $stored = is_file($sidecar) ? trim((string)@file_get_contents($sidecar)) : '';
            $current = @md5_file($f);
            if ($stored !== '' && $current !== false && $stored === $current) {
                return false;
            }
            return true;
        }
        return false;
    }

    /**
     * 获取编译锁（#29）：同一缓存文件的并发编译串行化
     *
     * 锁文件为 <产物路径>.lock（0 字节常驻不删除——删除会与等待方产生
     * inode 竞态）。flock 不可用时返回 null，调用方降级为无锁编译（既有行为）。
     *
     * D-03：非阻塞轮询 + 总超时（siteConf.tpl_lock_timeout，默认 30 秒）——
     * 历史实现为阻塞 flock，持有者卡死（SIGSTOP / php -l hang / NFS 卡顿）
     * 时同模板请求无限期排队；超时后返回 null 走无锁编译路径并 error_log 告警。
     * D-09：锁不可获取（权限/只读/目录占位/跨用户）不再静默降级——
     * error_log 告警（含模板与原因，按进程+路径去重）。
     *
     * @param string $cacheRealFilename 编译产物路径
     * @param bool|null $waited 出参：是否经历了等待（true = 首次非阻塞获取失败，
     *        锁曾被其他进程持有——D-06 的 forceRefresh 合并只应在真正等待过时生效，
     *        顺序调用（无竞争）必须保持"每次都重编译"的 forceRefresh 语义）
     * @return resource|null 锁句柄（null = 锁不可用/超时，调用方降级无锁编译）
     * @access private
     * @static
     */
    private static function acquireCompileLock($cacheRealFilename, &$waited = null)
    {
        $waited = false;
        $fp = @fopen($cacheRealFilename . '.lock', 'c');
        if ($fp === false) {
            self::logLockDegradeOnce($cacheRealFilename, '无法创建/打开锁文件（权限、只读目录或路径被占位）');
            return null;
        }
        // 总超时：tpl_lock_timeout（秒，默认 30；<=0 或非法值按默认）
        $timeout = 30.0;
        if (self::siteConfValue('tpl_lock_timeout') !== null && is_numeric(self::siteConfValue('tpl_lock_timeout'))) {
            $configured = (float)self::siteConfValue('tpl_lock_timeout');
            if ($configured > 0) {
                $timeout = $configured;
            }
        }
        $deadline = microtime(true) + $timeout;
        while (!flock($fp, LOCK_EX | LOCK_NB)) {
            $waited = true;
            if (microtime(true) >= $deadline) {
                fclose($fp);
                self::logLockDegradeOnce(
                    $cacheRealFilename,
                    '等待编译锁超时（' . $timeout . 's，持有者可能卡死）'
                );
                return null;
            }
            usleep(50000); // 50ms 轮询粒度
        }
        return $fp;
    }

    /**
     * 编译锁降级告警（D-09：降级必须留痕，按进程+路径去重防日志刷屏）
     *
     * @param string $cacheRealFilename 编译产物路径（含模板名，便于定位）
     * @param string $reason 降级原因
     * @return void
     * @access private
     * @static
     */
    private static function logLockDegradeOnce($cacheRealFilename, $reason)
    {
        if (isset(self::$lockDegradeLogged[$cacheRealFilename])) {
            return;
        }
        self::$lockDegradeLogged[$cacheRealFilename] = true;
        error_log(
            'Zpte: 编译锁不可用（' . $reason . '），降级为无锁编译'
            . '（并发惊群保护失效）：' . $cacheRealFilename
        );
    }

    /**
     * 释放编译锁
     *
     * @param resource $fp acquireCompileLock 返回的锁句柄
     * @return void
     * @access private
     * @static
     */
    private static function releaseCompileLock($fp)
    {
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    /**
     * 原子写入缓存文件（V2-11）
     *
     * 安全约定：
     * - 临时文件用 `tempnam()` 在目标目录内创建（不可预测文件名，默认 0600），
     *   不再使用 `<目标> + uniqid()` 的可预测命名；
     * - 写入前复核目标与临时文件都不是符号链接（防写入被重定向到缓存目录之外）；
     * - 最终文件 chmod 0644（目录由 mkdir 统一 0755）；
     * - rename 原子替换，Windows 下先 unlink 目标（rename 不覆盖已存在文件）。
     *
     * @param string $target 目标文件
     * @param string $content 文件内容
     * @return bool 成功返回 true
     * @access private
     * @static
     */
    private static function writeCacheFileAtomic($target, $content)
    {
        $tmp = self::writeCacheTempFile($target, $content);
        if ($tmp === false) {
            return false;
        }
        if (!self::renameCacheTempFile($tmp, $target)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * 写入缓存临时文件（tempnam 阶段，不 rename）
     *
     * D-01：语法检查需要在 rename 之前作用于临时文件——先写临时文件、
     * lint 通过后再 renameCacheTempFile 原子替换，消除"产物写完→lint
     * 期间产物被清缓存/部署删除→php -l 报 Could not open input file
     * 被误判为模板语法错误并 halt(255)"的窗口。
     *
     * @param string $target 目标文件（仅用于定位目录与形态复核）
     * @param string $content 文件内容
     * @return string|false 临时文件路径（失败 false）
     * @access private
     * @static
     */
    private static function writeCacheTempFile($target, $content)
    {
        if (is_link($target)) {
            return false;
        }
        $dir = dirname($target);
        $tmp = @tempnam($dir, '.ztew');
        if ($tmp === false || !is_string($tmp)) {
            return false;
        }
        // tempnam 在目标目录不可写时会回退系统临时目录：必须在目标目录内才继续。
        // 语义差异说明：这里比较的是「临时文件父目录 == 目标目录」（回退检测），
        // 不是「路径是否位于 base 内」——故刻意不复用 isResolvedPathWithinBase。
        $realDir = realpath($dir);
        $realTmpDir = realpath(dirname($tmp));
        if ($realDir === false || $realTmpDir === false || $realDir !== $realTmpDir) {
            @unlink($tmp);
            return false;
        }
        if (is_link($tmp)) {
            @unlink($tmp);
            return false;
        }
        if (false === @file_put_contents($tmp, $content, LOCK_EX)) {
            @unlink($tmp);
            return false;
        }
        @chmod($tmp, 0644);
        return $tmp;
    }

    /**
     * 临时文件原子替换为目标文件（rename 阶段）
     *
     * @param string $tmp writeCacheTempFile 返回的临时文件路径
     * @param string $target 目标文件
     * @return bool 成功返回 true（失败时临时文件由调用方清理）
     * @access private
     * @static
     */
    private static function renameCacheTempFile($tmp, $target)
    {
        if (is_link($target)) {
            return false;
        }
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' && file_exists($target)) {
            @unlink($target);
        }
        if (!@rename($tmp, $target)) {
            return false;
        }
        @chmod($target, 0644);
        return true;
    }


    /**
     * 检查 PHP 文件的语法是否正确
     *
     * 使用优先级策略检查语法：
     * 1. opcache_compile_file（最安全，只编译不执行，需要 OPcache 扩展）
     * 2. php -l CLI 命令（安全，独立进程，需要 PHP CLI）
     * 3. eval（最后备选，可能不安全）
     *
     * 如果检测到语法错误，会 halt 并输出详细的错误信息（包含文件名和行号）。
     *
     * @param string $filename 要检查的 PHP 文件路径
     * @param string $tplName 模板名称（可选，用于错误信息显示）
     * @param bool $unlinkOnFailure 语法错误时在 halt 前删除被检文件
     *        （D-01：编译分支对 tempnam 临时产物 lint——失败不得残留临时文件）
     * @return bool 语法正确返回 true；语法错误时不返回——按引擎统一失败契约
     *         halt（输出错误页并 exit(255)），不会返回错误信息字符串
     *
     * @example
     * // 检查编译后的缓存文件语法（语法错误会 halt，进程终止）
     * $cacheFile = Zpte::outCache('template.htm', $tplDir, $cacheDir);
     * $result = Zpte::check_syntax($cacheFile, 'template.htm');
     * // 能执行到这里即语法正确（$result === true）
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function check_syntax($filename, $tplName = '', $unlinkOnFailure = false)
    {
        $error_message = null;
        $result = false;
        $error_line = 0;

        // 优先级1: 使用 opcache_compile_file (最安全，只编译不执行)
        // 注意：需要 OPcache 扩展已安装且已启用（在 CLI 模式下需要 opcache.enable_cli=On）
        if (function_exists('opcache_compile_file')) {
            // 检查 OPcache 是否已启用（在 CLI 模式下需要检查）
            $opcache_enabled = true;
            if (function_exists('opcache_get_status')) {
                $status = @opcache_get_status();
                if ($status === false || (isset($status['opcache_enabled']) && !$status['opcache_enabled'])) {
                    $opcache_enabled = false;
                }
            }

            if ($opcache_enabled) {
                $result = self::check_syntax_with_opcache($filename, $error_message, $error_line);
            } else {
                // w08（php-wasm 实证）：部分 SAPI 的 opcache_get_status 返回
                // false 但 opcache_compile_file 实际可用——状态不可信时仍尝试
                // 编译；失败则清态降级下一优先级（opcache 真关闭环境 compile
                // 亦失败 → exec 档，与既有行为一致；php-wasm 场景编译成功，
                // 不再落入 exec 档 → 不触发 popen 不支持导致的请求死锁）
                $result = self::check_syntax_with_opcache($filename, $error_message, $error_line);
                if ($result === false) {
                    $error_message = null;
                    $error_line = 0;
                }
            }
        } else {
            $result = false;
        }

        // 如果 opcache 检查失败（未启用或函数不存在），继续下一个优先级
        // siteConf tpl_skip_exec_lint=true：受限运行时（php-wasm 等）声明跳过 exec 档——
        // exec 函数虽存在，但运行时不支持 popen/proc_open 时调用会使 wasm 挂起永不返回
        //（JS 桥异步异常不可被 PHP try/catch 捕获），必须从源头不调用
        $exec_unavailable = !function_exists('exec') || self::siteConfValue('tpl_skip_exec_lint') === true; // safe_mode 已于 PHP 5.4 移除，无需检查
        if ($result === false && empty($error_message)) {
            // 优先级2: 使用 php -l 命令 (安全，独立进程检查)
            if (!$exec_unavailable) {
                try {
                    $result = self::check_syntax_with_php_cli($filename, $error_message, $error_line);
                } catch (Throwable $lint_e) {
                    // 受限运行时（wasm / 禁 exec 的 SAPI 等）：exec 函数存在但调用即抛
                    //（php-wasm 场景——弹 popen/proc_open 不支持异常，JS 桥挂起永不返回）
                    // ——按"exec 不可用"处理：清态后落入优先级3 eval 兜底，不让异常穿透
                    $exec_unavailable = true;
                    $result = false;
                    $error_message = null;
                    $error_line = 0;
                    error_log('Zpte: php -l 语法检查不可用（exec 调用抛异常：' . $lint_e->getMessage() . '），降级至 eval 兜底优先级');
                }
            }
            // 优先级3: 使用 eval 兜底 (不安全，但兼容性最好)
            if ($exec_unavailable && $result === false && empty($error_message)) {
                // eval 兜底开关（v1.11.0）：eval 会完整执行一次编译产物（与
                // include 副作用等价）——含写操作的模板每编译周期双触发。
                // siteConf.tpl_eval_fallback=false 关闭：双缺环境降级为
                // "无法校验"（放行 + error_log 告警），不执行模板代码
                $evalFallbackEnabled = self::siteConfValue('tpl_eval_fallback') === null || self::siteConfValue('tpl_eval_fallback');
                if (!$evalFallbackEnabled) {
                    error_log('Zpte: 语法检查跳过——opcache 与 exec 均不可用，且 tpl_eval_fallback 已关闭（产物未经语法验证直接交付）');
                    return true;
                }
                $result = self::check_syntax_with_eval($filename, $error_message, $error_line);
            }
        }

        if (!$result && $error_message) {
            // D-01：编译分支对 tempnam 临时产物 lint 时，失败先清理临时文件
            //（halt 退出后不留 .ztew 残渣——坏模板每个请求重试编译会累积）
            if ($unlinkOnFailure) {
                @unlink($filename);
            }
            // 如果还没有提取到行号，尝试从错误信息中提取
            if ($error_line <= 0) {
                if (preg_match('/on line (?P<line>\d+)/is', $error_message, $mmm)) {
                    $error_line = isset($mmm['line']) ? intval($mmm['line']) : 0;
                }
            }

            // 构建完整的错误信息，包含编译后的文件名、原模板文件名和出错行数
            $compiled_file = $filename; // 编译后的文件名
            $template_file = !empty($tplName) ? $tplName : $filename; // 原模板文件名

            // V2-10：生产模式输出不含绝对路径与产物行内容的通用错误页；
            // 完整诊断（路径、出错行上下文）写入 error_log 供运维定位。
            if (!self::isDebugMode()) {
                $displayTpl = !empty($tplName) ? basename($tplName) : '模板';
                $lineInfo = $error_line > 0 ? '，第 ' . $error_line . ' 行' : '';
                @error_log(
                    'Zpte 语法错误：模板 ' . $template_file
                    . '；编译产物 ' . $compiled_file
                    . '；行 ' . $error_line
                    . '；详情 ' . $error_message
                );
                self::halt(
                    '<div style="border: 1px solid #c00; padding: 8px; font-size: 13px;">'
                    . '模板语法错误（' . self::escapeHaltHtml($displayTpl) . $lineInfo . '）'
                    . '，请联系管理员查看服务器错误日志。</div>',
                    true
                );
            }

            if ($error_line > 0) {
                $explode = explode("\n", file_get_contents($filename));
                $line_count = count($explode);

                $tplinfo = "Compiled file: <strong>" . self::escapeHaltHtml($compiled_file) . "</strong><br />";
                $tplinfo .= "Template file: <strong>" . self::escapeHaltHtml($template_file) . "</strong><br />";
                $tplinfo .= "Error on line: <strong style=\"color: red;\">{$error_line}</strong><br />";

                $msg = "<div style=\"border: 1px solid blue; padding: 3px; font-size: 12px;\">";
                $msg .= $tplinfo . "<hr size=\"1\" />";
                $msg .= "<strong>Error message:</strong> " . self::escapeHaltHtml($error_message) . "<br />";
                $msg .= "<div style=\"border: 1px solid red; padding: 3px;\">";

                // 显示错误行及上下文（确保数组索引有效）
                if ($error_line > 1 && isset($explode[$error_line - 2])) {
                    $msg .= "<strong>prev line ({$error_line} - 1):</strong>" . str_replace(" ", "&nbsp;", self::escapeHaltHtml($explode[$error_line - 2])) . "<br />";
                }
                if (isset($explode[$error_line - 1])) {
                    $msg .= "<span style=\"color: blue;\"><strong style=\"color: red;\">error line ({$error_line}):</strong>" . str_replace(" ", "&nbsp;", self::escapeHaltHtml($explode[$error_line - 1])) . "</span><br />";
                }
                if ($error_line < $line_count && isset($explode[$error_line])) {
                    $msg .= "<strong>next line ({$error_line} + 1):</strong>" . str_replace(" ", "&nbsp;", self::escapeHaltHtml($explode[$error_line])) . "<br />";
                }

                $msg .= "</div></div>";

                self::halt($msg, true);
            } else {
                // 无法提取行号，但仍然显示文件名信息
                $msg = "<div style=\"border: 1px solid blue; padding: 3px; font-size: 12px;\">";
                $msg .= "Compiled file: <strong>" . self::escapeHaltHtml($compiled_file) . "</strong><br />";
                $msg .= "Template file: <strong>" . self::escapeHaltHtml($template_file) . "</strong><br />";
                $msg .= "<hr size=\"1\" />";
                $msg .= "<strong>Error message:</strong> " . self::escapeHaltHtml($error_message) . "<br />";
                $msg .= "</div>";

                self::halt($msg, true);
            }
        }

        // 语法正确：返回 true（B-14：与文档承诺的 true/halt 语义一致——
        // 历史实现成功路径无 return 语句，隐式返回 null）
        return true;
    }

    /**
     * 使用 opcache_compile_file 检查语法（优先级1）
     *
     * 最安全的语法检查方法，只编译不执行，不会影响当前进程。
     * 需要 OPcache 扩展已安装且已启用（在 CLI 模式下需要 opcache.enable_cli=On）。
     *
     * @param string $filename 要检查的 PHP 文件路径
     * @param string|null &$error_message 错误信息（通过引用返回）
     * @param int &$error_line 错误行号（通过引用返回）
     * @return bool 语法正确返回 true，语法错误返回 false
     */
    private static function check_syntax_with_opcache($filename, &$error_message = null, &$error_line = 0)
    {
        // 清除之前的错误 (PHP 7.0+)
        if (function_exists('error_clear_last')) {
            error_clear_last();
        }

        // 尝试编译文件（不执行）
        $result = @opcache_compile_file($filename);

        if ($result === false) {
            // 获取错误信息
            $error = error_get_last();
            if ($error) {
                // 尝试从错误信息中提取行号
                if (preg_match('/on line (\<b\>)?(?P<line>\d+)/is', $error['message'], $matches)) {
                    $error_line = isset($matches['line']) ? intval($matches['line']) : 0;
                    $error_message = $error['message'];
                } else {
                    $error_message = $error['message'];
                    $error_line = 0;
                }
            } else {
                $error_message = "Syntax error (opcache_compile_file returned false)";
                $error_line = 0;
            }

            // 确保错误信息包含文件名和行号
            $basename = basename($filename);
            if (strpos($error_message, $basename) === false) {
                if ($error_line > 0) {
                    $error_message = $error_message . " in " . $basename . " on line " . $error_line;
                } else {
                    $error_message = $error_message . " in " . $basename . " on line 1";
                    $error_line = 1;
                }
            } else {
                // 如果已经包含文件名，确保行号正确
                if (!preg_match('/on line \d+/i', $error_message)) {
                    if ($error_line > 0) {
                        $error_message = $error_message . " on line " . $error_line;
                    } else {
                        $error_message = $error_message . " on line 1";
                        $error_line = 1;
                    }
                }
            }

            return false;
        }

        // opcache_compile_file 在 PHP 7+ 中如果语法错误可能会抛出 ParseError
        // 但由于使用了 @ 操作符，异常会被抑制，错误信息会通过 error_get_last() 获取
        // 所以这里不需要额外的异常处理

        return true;
    }

    /**
     * 使用 php -l 命令检查语法（优先级2）
     *
     * 通过执行独立的 PHP CLI 进程检查语法，安全且可靠。
     * 支持 Windows 和 Unix 系统，自动处理 PHP 路径。
     *
     * @param string $filename 要检查的 PHP 文件路径
     * @param string|null &$error_message 错误信息（通过引用返回）
     * @param int &$error_line 错误行号（通过引用返回）
     * @return bool 语法正确返回 true，语法错误返回 false
     */
    private static function check_syntax_with_php_cli($filename, &$error_message = null, &$error_line = 0)
    {
        // 检查文件是否存在
        if (!file_exists($filename)) {
            $error_message = "File not found: " . $filename;
            $error_line = 0;
            return false;
        }

        // 判断操作系统
        $is_windows = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');

        // 获取 PHP CLI 路径
        $path = PHP_BINARY;

        // Windows 系统特殊处理
        if ($is_windows) {
            // Windows 下处理 php-fpm.exe 和 php-cgi.exe
            if (stripos($path, 'php-fpm') !== false) {
                $path = str_ireplace('php-fpm', 'php', $path);
                // 确保保留 .exe 扩展名
                if (substr($path, -4) !== '.exe') {
                    $path_info = pathinfo($path);
                    $path = $path_info['dirname'] . DIRECTORY_SEPARATOR . $path_info['filename'] . '.exe';
                }
            } elseif (stripos($path, 'php-cgi') !== false) {
                $path = str_ireplace('php-cgi', 'php', $path);
                // 确保保留 .exe 扩展名
                if (substr($path, -4) !== '.exe') {
                    $path_info = pathinfo($path);
                    $path = $path_info['dirname'] . DIRECTORY_SEPARATOR . $path_info['filename'] . '.exe';
                }
            }

            // Windows 下确保使用 .exe 扩展名（如果路径中没有扩展名）
            $path_info = pathinfo($path);
            if (!isset($path_info['extension']) || empty($path_info['extension'])) {
                // 检查是否存在 php.exe
                $php_exe = $path . '.exe';
                if (file_exists($php_exe)) {
                    $path = $php_exe;
                } else {
                    // 如果 php.exe 不存在，尝试在相同目录下查找
                    $dir = isset($path_info['dirname']) ? $path_info['dirname'] : dirname($path);
                    $php_exe = $dir . DIRECTORY_SEPARATOR . 'php.exe';
                    if (file_exists($php_exe)) {
                        $path = $php_exe;
                    }
                }
            }
        } else {
            // Unix/Linux/macOS 系统处理
            if (strpos($path, 'php-fpm') !== false || strpos($path, 'php-cgi') !== false) {
                $candidate = str_replace(array('php-fpm', 'php-cgi'), 'php', $path);
                // Homebrew 等布局：php-fpm 在 sbin/、CLI php 在 bin/——
                // 直接替换得到 sbin/php（不存在），须回退到存在的 CLI 路径
                //（FPM 下 lint 子进程曾因 sbin/php 不存在而编译失败）
                if (!file_exists($candidate)) {
                    $binCandidate = preg_replace('#/sbin/php$#', '/bin/php', $candidate);
                    if (is_string($binCandidate) && file_exists($binCandidate)) {
                        $candidate = $binCandidate;
                    } elseif (defined('PHP_BINDIR') && file_exists(PHP_BINDIR . DIRECTORY_SEPARATOR . 'php')) {
                        $candidate = PHP_BINDIR . DIRECTORY_SEPARATOR . 'php';
                    }
                }
                $path = $candidate;
            }
        }

        // w08：受限运行时（php-wasm）下 PHP_BINARY 为空串——回退字面量
        // 'php'（PATH 查找语义；php-wasm 的沙箱 shell 按命令名解析），
        // 避免生成空二进制名的命令串导致 spawn 失败挂起
        if (!is_string($path) || $path === '') {
            $path = 'php';
        }

        // 检测 opcache 扩展是否存在但 CLI 未启用
        $opcache_extension_loaded = extension_loaded('Zend OPcache') || extension_loaded('opcache');
        $opcache_cli_enabled = ini_get('opcache.enable_cli');

        // 如果 opcache 扩展存在但 CLI 未启用，使用 -d 参数在命令行中启用它
        // 注意：ini_set() 无法设置 opcache.enable_cli（PHP_INI_SYSTEM 类型），
        // 但可以通过命令行 -d 参数在启动时设置
        $opcache_flag = '';
        if ($opcache_extension_loaded && !$opcache_cli_enabled) {
            $opcache_flag = '-d opcache.enable_cli=1';
        }

        // 转义文件名，防止命令注入
        $escaped_filename = escapeshellarg($filename);
        $escaped_path = escapeshellarg($path);

        // 构建命令（如果需要在 CLI 中启用 opcache，使用 -d 参数）
        if (!empty($opcache_flag)) {
            $command = sprintf('%s %s -l %s 2>&1', $escaped_path, $opcache_flag, $escaped_filename);
        } else {
            $command = sprintf('%s -l %s 2>&1', $escaped_path, $escaped_filename);
        }

        $output = array();
        $return_var = 0;

        // 执行命令（Windows 和 Unix 都支持直接 exec）
        @exec($command, $output, $return_var);

        // Windows 下如果直接 exec 失败，尝试使用 cmd /c
        if ($is_windows && $return_var !== 0 && empty($output)) {
            $cmd_command = sprintf('cmd /c %s', $command);
            @exec($cmd_command, $output, $return_var);
        }

        // php -l 返回 0 表示语法正确，非 0 表示有错误
        if ($return_var !== 0) {
            $error_output = implode("\n", $output);

            // 如果输出为空，可能是命令执行失败
            if (empty($error_output)) {
                $error_message = "Failed to execute PHP syntax check command. PHP binary: $path";
                $error_line = 0;
                return false;
            }

            // 解析错误信息
            $error_output = trim($error_output);
            if (empty($error_output)) {
                $error_message = "Syntax error detected";
                $error_line = 0;
                return false;
            } elseif (preg_match('/on line (?P<line>\d+)/is', $error_output, $matches)) {
                $error_line = isset($matches['line']) ? intval($matches['line']) : 0;
                $error_message = $error_output;
                if (empty($error_message)) {
                    $error_message = "Syntax error detected";
                }
                return false;
            } else {
                $error_message = $error_output;
                if (empty($error_message)) {
                    $error_message = "Syntax error detected";
                }
                $error_line = 0;
                return false;
            }
        }

        return true;
    }

    /**
     * 使用 eval 检查语法（优先级3，最后备选）
     *
     * 通过包装代码并使用 eval 检查语法，兼容 PHP 5.6+。
     * 注意：此方法会执行代码，可能存在安全风险，仅在无法使用前两种方法时使用。
     *
     * @param string $filename 要检查的 PHP 文件路径
     * @param string|null &$error_message 错误信息（通过引用返回）
     * @param int &$error_line 错误行号（通过引用返回）
     * @return bool 语法正确返回 true，语法错误返回 false
     */
    private static function check_syntax_with_eval($filename, &$error_message = null, &$error_line = 0)
    {
        $tmpcontent = file_get_contents($filename);

        // 规范化输入：eval() 的代码字符串默认已在 PHP 模式，PHP 7.0+ 中
        // 字符串里的 PHP 开标签本身是语法错误——若调用方传入的是带开标签的
        // PHP 文件（而非本引擎的无开标签编译产物），剥离开标签后再解析。
        $tmpcontent = preg_replace('/^\s*<\?php[ \t]*/i', '', $tmpcontent);

        // 直接以 PHP 语义解析产物：eval() 的代码字符串默认已在 PHP 模式，
        // 编译产物又不含 PHP 开标签，二者天然契合，无需任何包装。
        // 历史缺陷：原包装以 return true; 加 PHP 结束标签开头，让产物进入
        // HTML 模式，从未被当作 PHP 解析——空转检查，非法产物一律放行；
        // 修复过程中曾尝试 "<?php " 前缀包装，实测在 PHP 7.0+ 中 eval 字符串
        // 里的开标签本身就是语法错误（unexpected token "<"，5.6 宽容），
        // 合法产物反被误判，故最终采用零包装直解析。
        // 注意：修正后 eval 会真正执行合法产物（输出已进输出缓冲、与 include
        // 时执行的副作用等价），此方法仍是 exec 不可用时的最后兜底手段。
        $evalstr = $tmpcontent;
        ob_start();
        $parse_error = null;

        // 以下探针原为 require Template_parse_error_70/56.php——已内联
        //（单文件承诺：eval 兜底不再依赖随包 helper，纯 Template.php 交付
        // 场景——如 php-wasm playground——同样可用 eval 兜底）
        if (PHP_VERSION_ID >= 70000) {
            // PHP 7.0+：语法错误抛 ParseError（Error 家族），逐类捕获
            try {
                @eval($evalstr);
            } catch (ParseError $e) {
                $parse_error = $e;
            } catch (Error $e) {
                $parse_error = $e;
            } catch (Exception $e) {
                $parse_error = $e;
            }
        } else {
            // PHP 5.6：语法错误不抛异常，error_get_last 比对判定
            //（error_clear_last 为 7.0+，5.6 无此函数——记录调用前快照，
            // 值全等比较视为历史残留，避免同进程上次 E_PARSE 污染本次判定）
            $prev_error = error_get_last();
            @eval($evalstr);
            $error = error_get_last();
            if ($error && $error !== $prev_error && ($error['type'] === E_PARSE || $error['type'] === E_COMPILE_ERROR)) {
                Zpte::$evalError = $error;
            }
        }

        $obcontent = ob_get_clean();
        // }}}

        // PHP 5.6 中，@eval 会抑制错误输出，需要使用 error_get_last() 获取错误
        if (PHP_VERSION_ID < 70000 && self::$evalError !== null) {
            $error = self::$evalError;
            self::$evalError = null;

            $error_message = $error['message'];
            $error_line = isset($error['line']) ? intval($error['line']) : 0;

            // 从错误信息中提取行号
            if (preg_match('/on line (?P<line>\d+)/is', $error_message, $matches)) {
                $extracted_line = isset($matches['line']) ? intval($matches['line']) : 0;
                if ($extracted_line > 0) {
                    // <?php 前缀与产物首行同行，行号天然对齐，无需偏移
                    $error_line = $extracted_line;
                }
            }

            // 确保错误信息包含文件名和行号
            $basename = basename($filename);
            if (strpos($error_message, $basename) === false) {
                $error_message = $error_message . " in " . $basename . " on line " . $error_line;
            } else {
                if (!preg_match('/on line \d+/i', $error_message)) {
                    $error_message = $error_message . " on line " . $error_line;
                }
            }

            return false;
        }

        // 如果捕获到解析错误异常，处理异常信息
        if ($parse_error !== null) {
            $error_message = $parse_error->getMessage();
            $exception_line = $parse_error->getLine();

            // <?php 前缀与产物首行同行，异常行号即产物行号，无需偏移
            $error_line = $exception_line > 0 ? $exception_line : 1;

            // 从异常信息中提取行号（优先使用异常信息中的行号，因为它可能更准确）
            // 异常信息格式通常是：syntax error, unexpected '?' on line X
            if (!empty($error_message) && preg_match('/on line (?P<line>\d+)/is', $error_message, $matches)) {
                $extracted_line = isset($matches['line']) ? intval($matches['line']) : 0;
                if ($extracted_line > 0) {
                    // 行号天然对齐，无需偏移
                    $error_line = $extracted_line;
                }
            }

            // 构建包含文件名的错误信息
            if (empty($error_message)) {
                $error_message = "Parse error";
            }
            $error_message = trim($error_message);
            // 确保错误信息包含文件名和行号
            $basename = basename($filename);
            if (strpos($error_message, $basename) === false) {
                $error_message = $error_message . " in " . $basename . " on line " . $error_line;
            } else {
                // 如果已经包含文件名，确保行号正确
                if (!empty($error_message) && !preg_match('/on line \d+/i', $error_message)) {
                    $error_message = $error_message . " on line " . $error_line;
                }
            }

            return false;
        }

        // 说明：eval 无 ParseError 且 error_get_last 无 E_PARSE 即语法合法，
        // 此时产物渲染输出（缓冲内）是正常现象，不构成错误——历史实现曾把
        // 输出缓冲内容误当错误信息导致合法产物误判（产物真执行后该分支
        // 从死代码变为必触发，已删除）。

        return true;
    }

    /**
     * 编译模板并返回 HTML 文件路径或内容
     *
     * 根据 $outMod 参数决定返回文件路径还是 HTML 内容。
     * 模板会被编译并缓存为 HTML 文件，支持原子写入（避免并发写入问题）。
     *
     * @param string $tplFileName 模板文件名（如 'page.htm'）
     * @param string $tplDir 模板目录路径（可选，默认使用 self::siteConfValue('tplDir')）
     * @param string $cacheDir 缓存目录路径（可选，仅非空字符串视为有效目录，带或不带尾斜杠均可。缺省时依次回退 self::siteConfValue('cacheHTMLDir') → self::siteConfValue('tplCacheBaseDir')）
     * @param bool $forceRefreshCache 是否强制刷新缓存（默认 false）
     * @param int $outMod 输出模式（默认 ZPTE_CACHE_MOD_HTML）：
     *   - ZPTE_CACHE_MOD_HTML (2): 返回 HTML 文件路径
     *   - ZPTE_CACHE_MOD_HTML_CONTENTS (8): 返回 HTML 内容字符串
     * @param array|null $vars 显式传递的变量（可选，如果提供则只使用这些变量，忽略全局变量配置）
     * @return string|false 根据 $outMod 返回文件路径或内容字符串，失败返回 false
     *
     * @example
     * // 返回文件路径
     * $htmlFile = Zpte::outHTML('page.htm', $tplDir, $cacheDir, false, ZPTE_CACHE_MOD_HTML);
     * if ($htmlFile) {
     *     echo file_get_contents($htmlFile);
     * }
     *
     * // 返回 HTML 内容
     * $html = Zpte::outHTML('page.htm', $tplDir, $cacheDir, false, ZPTE_CACHE_MOD_HTML_CONTENTS, ['user' => $user]);
     * echo $html;
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function outHTML($tplFileName, $tplDir = '', $cacheDir = '', $forceRefreshCache = false, $outMod = ZPTE_CACHE_MOD_HTML, $vars = null)
    {
        // V2-13：文件系统调用前校验模板名（NUL 字节 / 超长）
        self::validateTemplateName($tplFileName);
        //global $siteConf;
        $siteConf = self::getSiteConf();
        // 注意：extract 用户变量延迟到编译分支内（eval 之前）——
        // 若在参数解析前 extract，vars 中的 tplDir/tplFileName/cacheDir 键会覆盖方法参数，
        // 使穿越校验以被篡改的目录为界（历史缺陷）
        // 模板目录：参数为空字符串（或非字符串）时回退到配置；仅非空字符串视为有效配置
        if (!is_string($tplDir) || '' === $tplDir) {
            $tplDir = isset($siteConf['tplDir']) && is_string($siteConf['tplDir']) && '' !== $siteConf['tplDir'] ? $siteConf['tplDir'] : '';
        }
        // tplDir 补齐尾分隔符（与 outCache 路径约定一致；
        // 无尾斜杠配置曾拼出 /path/tplt.htm 导致 is_file 失败静默返回 false）
        if (is_string($tplDir) && '' !== $tplDir) {
            $tplDir = self::appendDirSeparator($tplDir);
        }
        // P0-1：与 outCache 相同的 tplBaseDir 边界校验——历史实现只校验
        // "不越出自身 tplDir"，tplDir 本身越出模板根时可读模板根外文件
        // （同参数 outCache 立即 halt，安全契约因入口而异）
        if (!self::isTplDirWithinConfiguredBase($tplDir)) {
            return false;
        }
        // 无扩展名模板名：原样文件不存在时尝试补 .htm（与 outCache 自动补 .htm 的语义对齐）。
        // 历史缺陷：缓存文件名计算访问 pathinfo 的 extension 键，
        // 无扩展名模板产生 Undefined array key 警告 + strlen(null) 弃用，且文件名被截断 noext → noex.htm
        if (is_string($tplFileName) && strtolower(substr($tplFileName, -4)) != '.htm' && strtolower(substr($tplFileName, -5)) != '.html'
            && strtolower(substr($tplFileName, -5)) != '.zpte'
            && !is_file($tplDir . $tplFileName) && is_file($tplDir . $tplFileName . '.htm')) {
            $tplFileName .= '.htm';
        }
        // 严格按类型判断：参数声明为 string，仅非空字符串视为有效缓存目录
        // '' 为默认值表示未提供；null/0/false 等非字符串类型不应被松散比较伪装成目录名
        if (is_string($cacheDir) && '' !== $cacheDir) {
            // 归一化尾部分隔符，保证缓存文件写入目录内部而非与目录名拼成同级文件名
            $cacheDir = self::appendDirSeparator($cacheDir);
        } else {
            // 缓存目录回退：优先 cacheHTMLDir，未配置时回退到通用的 tplCacheBaseDir
            // （与 outCache 等方法一致；仅非空字符串视为有效配置，避免缺键警告与 null 传参）
            $cacheDir = '';
            if (isset($siteConf['cacheHTMLDir']) && is_string($siteConf['cacheHTMLDir']) && '' !== $siteConf['cacheHTMLDir']) {
                $cacheDir = $siteConf['cacheHTMLDir'];
            } elseif (isset($siteConf['tplCacheBaseDir']) && is_string($siteConf['tplCacheBaseDir']) && '' !== $siteConf['tplCacheBaseDir']) {
                $cacheDir = $siteConf['tplCacheBaseDir'];
            }
            // 归一化尾部分隔符（空字符串保持原样）
            $cacheDir = self::appendDirSeparator($cacheDir);
        }
        // 统一计算缓存文件名：模板名（含子目录）的 md5 作后缀。
        // 历史实现两个分支不一致（参数分支取 basename），
        // 不同子目录同名模板（sub/a.htm 与 other/a.htm）会共用缓存互相覆盖
        $a = pathinfo($tplFileName);
        $tplBase = isset($a['filename']) ? $a['filename'] : $tplFileName;
        // H3：缓存键纳入模板目录、host 与编译配置摘要——
        // 不同 tplDir 的同名模板、不同站点宿主不得互相覆盖；
        // auto_escape/sandbox 等配置变化不得复用旧 HTML 产物。
        $cacheRealFilename = $cacheDir . $tplBase . '.'
            . md5(
                $tplFileName . '|' . ZPTE_COMPILER_VERSION
                . '|' . $tplDir . '|' . self::currentHostTag()
                . '|' . self::compileConfigSignature()
            ) . '.htm';
        $f = $tplDir . $tplFileName;
        if (is_file($f)) {
            // 模板名穿越校验：模板目录之外的文件不得读取或执行（模板名可能来自路由参数）
            if (!self::isTemplatePathInTplDir($f, $tplDir)) {
                return false;
            }
            $r = null; // 初始化 $r 变量
            // 缓存过期时间与 outCache 语义一致（tplCacheMaxTime，默认 3 小时）：
            // 历史实现 HTML 缓存仅依赖 mtime 失效，部署保留 mtime（rsync -a）时可能长期陈旧
            $tplCacheMaxTime = isset($siteConf['tplCacheMaxTime']) && $siteConf['tplCacheMaxTime'] > 0 ? $siteConf['tplCacheMaxTime'] : 3 * 60 * 60;
            if (self::htmlCacheIsStale($f, $cacheRealFilename, $tplCacheMaxTime, $forceRefreshCache)) {
                // D-05：与 outCache 相同的编译锁 + 双重检查——历史实现 outHTML
                // 完全无锁，并发冷启动 N 进程重复解析 N 次（CPU 放大）；
                // 获锁后复检新鲜，等待期间其他进程已渲染则直接复用
                $lockWaitStart = time();
                $lockWaited = false;
                $htmlLock = self::acquireCompileLock($cacheRealFilename, $lockWaited);
                if ($htmlLock === null) {
                    $stillStale = true;
                } else {
                    $stillStale = self::htmlCacheIsStale($f, $cacheRealFilename, $tplCacheMaxTime, $forceRefreshCache);
                    // D-06：forceRefresh 并发合并（与 outCache 同一语义）——
                    // 等待期间产物已被刷新（mtime 不早于等待开始）则复用；
                    // 仅真正等待过锁才合并（顺序调用保持 forceRefresh 语义）
                    if ($stillStale && $lockWaited && self::forceRefreshRequested($forceRefreshCache)
                        && is_file($cacheRealFilename) && filemtime($cacheRealFilename) >= $lockWaitStart) {
                        $stillStale = false;
                    }
                }
                if ($stillStale) {
                // C2/H1：模板代码在独立作用域执行（不污染本方法路径变量），
                // 用户变量也只注入该作用域——模板无法改写 cacheRealFilename。
                // M7：eval 执行异常（模板代码抛错）同样不得泄漏输出缓冲——
                // 历史实现 ob_start 后无异常清理，每次失败 ob 层级 +1
                $__zpte_ob = ob_get_level();
                ob_start();
                try {
                    $s = file_get_contents($f);
                    $parsed = Zpte::parse($s, $tplDir, $cacheDir, $tplFileName);
                    self::evalTemplateScope($parsed, self::extractTemplateVars($vars));
                    $r = ob_get_clean();
                } catch (Exception $__zpte_e) {
                    self::restoreObLevel($__zpte_ob);
                    if ($htmlLock !== null) {
                        self::releaseCompileLock($htmlLock);
                    }
                    throw $__zpte_e;
                } catch (Throwable $__zpte_e) {
                    self::restoreObLevel($__zpte_ob);
                    if ($htmlLock !== null) {
                        self::releaseCompileLock($htmlLock);
                    }
                    throw $__zpte_e;
                }
                // B-13：按真实产物路径创建目录——历史实现 dirname($cacheDir . $tplFileName)
                // 是旧缓存命名的残留，渲染 sub/a.htm 会创建无意义的 cache/<tplDir>/ 空目录；
                // 产物真实路径为 $cacheDir . <basename>.<md5>.htm，目录即 $cacheDir
                $cacheRealDir = dirname($cacheRealFilename);
                if (!file_exists($cacheRealDir)) {
                    Zpte::mkdir($cacheRealDir, 0755, true);
                }
                // 纵深防御：写入/删除目标必须位于缓存目录内且不是符号链接
                if (!self::isCachePathSafe($cacheRealFilename, $cacheDir)) {
                    if ($htmlLock !== null) {
                        self::releaseCompileLock($htmlLock);
                    }
                    return false;
                }
                // V2-11：tempnam 临时文件 + 符号链接复核 + 0644 + rename 原子替换
                // 写入失败返回 false（文档定义的失败行为），不得返回不存在的路径
                if (!self::writeCacheFileAtomic($cacheRealFilename, $r)) {
                    if ($htmlLock !== null) {
                        self::releaseCompileLock($htmlLock);
                    }
                    return false;
                }
                // M17：记录模板内容指纹（同秒 mtime 相等时据此判定是否失效）
                @file_put_contents($cacheRealFilename . '.md5', md5($s));
                }
                if ($htmlLock !== null) {
                    self::releaseCompileLock($htmlLock);
                }
            }
            // 统一读路径：缓存命中 / 双重检查复用 / 本次渲染后——需要内容而
            // $r 尚未取得时从产物读取（@：并发删除竞态按失败处理，告警不入页面）
            if (($outMod & ZPTE_CACHE_MOD_HTML_CONTENTS) && $r === null) {
                if (!self::isCachePathSafe($cacheRealFilename, $cacheDir)) {
                    return false;
                }
                $r = @file_get_contents($cacheRealFilename);
            }
            if ($outMod & ZPTE_CACHE_MOD_HTML_CONTENTS) {
                return $r; // return html contents
            }
            return $cacheRealFilename; // return html filename
        } else {
            return false;
        }
    }

    /**
     * 解析模板并返回可 eval 的 PHP 代码字符串
     *
     * 将模板文件解析为可执行的 PHP 代码字符串，不生成缓存文件。
     * 适用于需要直接执行模板代码的场景，或需要自定义变量作用域的场景。
     *
     * @param string $tplFileName 模板文件名（如 'template.htm'）
     * @param string $tplDir 模板目录路径（可选，默认使用 self::siteConfValue('tplDir')）
     * @return string|false 返回可 eval 的 PHP 代码字符串，失败返回 false
     *
     * @example
     * // 基本用法
     * $code = Zpte::outEval('template.htm', $tplDir);
     * if ($code) {
     *     extract(['user' => $user, 'data' => $data]);
     *     eval($code);
     * }
     *
     * // 在函数内部使用（避免全局变量污染）
     * function renderTemplate($tplFile, $tplDir, $vars) {
     *     $code = Zpte::outEval($tplFile, $tplDir);
     *     if ($code) {
     *         extract($vars);
     *         eval($code);
     *     }
     * }
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function outEval($tplFileName, $tplDir = '')
    {
        // V2-13：文件系统调用前校验模板名（NUL 字节 / 超长）
        self::validateTemplateName($tplFileName);
        //global $siteConf;
        $siteConf = self::getSiteConf();
        // 模板目录：参数为空字符串（或非字符串）时回退到配置；仅非空字符串视为有效配置
        if (!is_string($tplDir) || '' === $tplDir) {
            $tplDir = isset($siteConf['tplDir']) && is_string($siteConf['tplDir']) && '' !== $siteConf['tplDir'] ? $siteConf['tplDir'] : '';
        }
        // tplDir 补齐尾分隔符（无尾斜杠配置曾拼出 /path/tplt.htm 静默失败）
        if (is_string($tplDir) && '' !== $tplDir) {
            $tplDir = self::appendDirSeparator($tplDir);
        }
        // P0-1：与 outCache 相同的 tplBaseDir 边界校验（失败契约 false）
        if (!self::isTplDirWithinConfiguredBase($tplDir)) {
            return false;
        }
        $f = $tplDir . $tplFileName;
        if (is_file($f)) {
            // 模板名穿越校验：模板目录之外的文件不得读取（模板名可能来自路由参数）
            if (!self::isTemplatePathInTplDir($f, $tplDir)) {
                return false;
            }
            $s = file_get_contents($f);
            $r = Zpte::parse($s, $tplDir, '', $tplFileName);
            return $r;
        } else {
            return false;
        }
    }

    /**
     * 模板编译入口（v1.8 起默认 token 编译器）
     *
     * 编排：前置阶段（继承/宏/片段缓存/before 插件）→ 结构扫描 →
     * token 编译核心（三态词法 + 单遍走查）→ after 插件/保真转义 →
     * 后置阶段（片段缓存）。旧正则流水线已于 v1.11.0 删除
     *（v1.8 翻转后按承诺保留 v1.9/v1.10 两个 MINOR）。
     *
     * @param string $s 模板内容
     * @param string $tplDir 模板目录
     * @param string $cacheDir 缓存目录
     * @param string $tplFileName 模板文件名
     * @return string 编译产物 PHP 代码
     * @access public
     * @static
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function parse($s, $tplDir = '', $cacheDir = '', $tplFileName = '')
    {
        self::initCompiledPatterns();
        // M12：容忍 UTF-8 BOM——BOM 会让模板继承的"extends 必须第一行"判定失效
        $s = self::stripUtf8Bom($s);
        // F-01：tplDir 入口即规范化并补尾部分隔符（前置阶段的继承插件与
        // 核心编译共用同一约定——无尾斜杠曾致 extends/include 路径拼接缺分隔符）
        $tplDir = self::normalizeTplDir($tplDir);
        // P0-9：编译期静态状态快照——嵌套 parse（片段缓存递归编译子块）不得
        // 覆盖父编译单元的序列号/前缀（历史实现嵌套后父子模板复用同一组
        // 临时变量名，编译单元隔离不变量被破坏）
        $savedCompileSeq = self::$compileSeq;
        $savedCompileSeqPrefix = self::$compileSeqPrefix;
        // P0-8：阶段间全局开关快照——parse 中途异常（插件校验器/处理器抛出）
        // 不得把 __fragment_cache_blocks / __zpte_fragment_tpl_file 等状态
        // 残留在进程里（长驻进程跨模板污染）
        $globalsSnapshot = self::snapshotParseGlobals();
        self::$compileSeq = 0;
        self::$compileSeqPrefix = substr(md5($s), 0, 8);
        try {
            $EOB = self::generateEOB($s);
            $zpteFragOwned = false;
            $s = self::applyPreStages($s, $tplDir, $cacheDir, $tplFileName, $EOB, $zpteFragOwned);
            // v1.17.0 诊断单遍融合：结构校验内联进编译循环（blockStackStep
            // 逐 token 执行）——词法只走一遍（B4 的"诊断 Gen + 编译 Gen"
            // 双遍词法退役；编译时间实测基线 9.39ms/400KB → 融合后逼近
            // 关闭态 6.54ms）。token 仍零物化，内存峰值形态不变。
            $tokGen = self::lexTokenStreamGen($s);
            $cacheDir = self::normalizePath($cacheDir);
            $out = self::compileViaTokensCore($s, $tplDir, $cacheDir, $tplFileName, $EOB, $tokGen);
            return self::applyPostStages($out, $tplDir, $cacheDir, $zpteFragOwned);
        } finally {
            self::$compileSeq = $savedCompileSeq;
            self::$compileSeqPrefix = $savedCompileSeqPrefix;
            self::restoreParseGlobals($globalsSnapshot);
        }
    }

    /**
     * parse() 入口的全局状态快照（P0-8）
     *
     * 键清单即阶段间通信的全部全局开关：片段缓存块表、片段缓存模板标识
     * （含 prev）、跳过后处理标志、片段缓存解析中标志。快照记录"存在性 +
     * 值"，恢复时精确还原（不存在的键重新 unset）。
     *
     * @return array 快照（键 => array(是否存在, 值)）
     * @access private
     * @static
     */
    private static function snapshotParseGlobals()
    {
        $keys = array(
            '__fragment_cache_blocks',
            '__zpte_fragment_tpl_file',
            '__zpte_fragment_tpl_file_prev',
            '__zpte_skip_postprocess_fragment_cache',
            '__zpte_parsing_fragment_cache',
        );
        $snapshot = array();
        foreach ($keys as $key) {
            $snapshot[$key] = array(isset(self::$fragmentRuntimeState[$key]), isset(self::$fragmentRuntimeState[$key]) ? self::$fragmentRuntimeState[$key] : null);
        }
        return $snapshot;
    }

    /**
     * 恢复 parse() 入口的全局状态快照（P0-8，try/finally 出口调用）
     *
     * @param array $snapshot snapshotParseGlobals 的返回
     * @return void
     * @access private
     * @static
     */
    private static function restoreParseGlobals($snapshot)
    {
        foreach ($snapshot as $key => $entry) {
            if ($entry[0]) {
                self::$fragmentRuntimeState[$key] = $entry[1];
            } else {
                unset(self::$fragmentRuntimeState[$key]);
            }
        }
    }

    // {{{ 正则表达式预编译系统

    /**
     * 初始化预编译的正则表达式模式
     *
     * 预编译所有常用的正则表达式模式，避免重复编译，提升性能。
     * 只在第一次调用时执行，之后使用缓存。
     *
     * @return void
     * @access private
     * @static
     */
    private static function initCompiledPatterns()
    {
        if (self::$compiledPatterns !== null) {
            return;
        }

        // 编译期定界符校验（首次使用时）：空串/NUL 拒绝，形态标记计算
        self::validateDelimiterConfig();

        // 预编译分隔符模式
        $left = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
        $right = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');
        $varLeft = preg_quote(ZPTE_DELIMITER_VAR_LEFT, '/');
        $varRight = preg_quote(ZPTE_DELIMITER_VAR_RIGHT, '/');

        self::$compiledPatterns = [
            'delimiters' => [
                'logic_left' => $left,
                'logic_right' => $right,
                'var_left' => $varLeft,
                'var_right' => $varRight,
            ],
            // 输出语法形态正则（\G 锚定在候选位置使用）——全部由 VAR 定界符
            // 常量驱动（历史实现硬编码 { }，自定义 VAR 定界符组合无法识别）。
            // 构造约束：默认定界符下与历史硬编码正则逐字符等价。
            // 字符类排除取定界符"首字符"：默认单字符时与原 [^|}] / [^{}] 一致；
            // 多字符右定界符（如 -->）时排除首字符是不动点近似（表达式内出现
            // 该字符属极端形态，由字面回退语义兜底）
            'output_patterns' => self::buildOutputPatterns(
                ZPTE_DELIMITER_VAR_LEFT,
                ZPTE_DELIMITER_VAR_RIGHT
            ),
        ];
    }

    /**
     * 编译期定界符配置校验（首次使用时执行一次）
     *
     * 规则：
     *   - 任一定界符为空字符串 → halt 明确报错（无法构成可解析的标签语法）
     *   - 任一定界符含 NUL 字节 → halt（NUL 可绕过文件系统/协议层校验，安全面）
     *   - LOGIC_LEFT === VAR_LEFT（同位形态）→ 允许，词法输出形态优先消歧
     *   - LOGIC_LEFT 以 VAR_LEFT 结尾（包含形态）→ 允许，词法回退消歧兜底
     *
     * @return void
     * @access private
     * @static
     */
    private static function validateDelimiterConfig()
    {
        if (self::$delimiterShape !== null) {
            return;
        }
        $names = array(
            'ZPTE_DELIMITER_LOGIC_LEFT',
            'ZPTE_DELIMITER_LOGIC_RIGHT',
            'ZPTE_DELIMITER_VAR_LEFT',
            'ZPTE_DELIMITER_VAR_RIGHT',
        );
        foreach ($names as $name) {
            $value = constant($name);
            if (!is_string($value) || $value === '') {
                self::halt('模板定界符配置错误：' . $name . ' 不能为空字符串——4 个定界符常量（逻辑/变量的左右定界符）必须为非空字符串，请在 require Template.php 之前 define 覆盖默认值', true);
            }
            if (strpos($value, "\0") !== false) {
                self::halt('模板定界符配置错误：' . $name . ' 含 NUL 字节——定界符不允许包含 NUL（空字节可绕过文件系统与协议层校验）', true);
            }
        }
        $logicLeft = ZPTE_DELIMITER_LOGIC_LEFT;
        $varLeft = ZPTE_DELIMITER_VAR_LEFT;
        $endsWithVar = ($logicLeft !== $varLeft && $varLeft !== ''
            && strlen($logicLeft) >= strlen($varLeft)
            && substr($logicLeft, -strlen($varLeft)) === $varLeft);
        // 记录形态（允许配置，供词法消歧决策使用；同位/包含形态启用回退兜底）
        self::$delimiterShape = array(
            'sameLeft' => ($logicLeft === $varLeft),
            'logicLeftEndsWithVarLeft' => $endsWithVar,
            'ambiguous' => ($logicLeft === $varLeft || $endsWithVar),
        );
    }

    /**
     * 构建输出语法形态正则表（定界符驱动）
     *
     * 8 种输出形态的 \G 锚定正则，全部由 VAR_LEFT/VAR_RIGHT 派生。
     * 默认定界符（{ }）下与历史硬编码正则匹配语义逐字符等价（含修饰符）。
     *
     * 另有 2 种前缀探测形态不进本表（正则无法表达嵌套平衡，由
     * classifyOutputAt 探测前缀 + 手写平衡扫描取完整体）：ICU 复数/选择块
     * （{$expr, plural|select, ...}）与 {| 函数输出}（{|callee[:参数|(参数)]|过滤器}，
     * v1.19.0——`{` 后紧跟 `|` 是零歧义标记，与本表 8 种形态前缀互斥）。
     *
     * 表达式体采用 tempered 点号（(?:(?!右定界符).)）：表达式内可以出现
     * 右定界符的"首字符"——如 VAR_RIGHT=$} 时 {$echo strtoupper($v)$} 的
     * $v 不被截断（历史字符类 [^X] 在多字符定界符下会误排除首字符）；
     * 默认单字符定界符下 tempered 与字符类语义完全一致（每处 } 皆是
     * 定界符起点）。
     *
     * @param string $varLeft 变量输出左定界符
     * @param string $varRight 变量输出右定界符
     * @return array kind => 正则（含定界符），按分类优先级排序
     * @access private
     * @static
     */
    private static function buildOutputPatterns($varLeft, $varRight)
    {
        $lq = preg_quote($varLeft, '/');
        $rq = preg_quote($varRight, '/');
        // 不跨越右定界符起点的表达式体（tempered 点号 + /s 跨行——历史字符类
        // 语义：[^|}] 等可跨行）
        $gNoPipe = '(?:(?!' . $rq . '|\|).)';    // var：再排除管道符
        $gQuotes = '(?:(?!' . $rq . '|[\'"]).)'; // date：再排除引号
        $gNoEol = '(?:(?!' . $rq . '|[\r\n]).)'; // echo：再排除换行
        // 管道形态体同时排除左定界符起点（历史 [^{}] 双侧排除语义；嵌套
        // 开定界符属静态文本，误匹配会把非法表达式送进编译期校验致 halt）
        $gNoBoth = '(?:(?!' . $rq . '|' . $lq . ').)';
        return array(
            // {$expr}（无管道）——引擎语法：$ 必须紧贴左定界符
            'var' => '/\G' . $lq . '(\$' . $gNoPipe . '+)' . $rq . '/s',
            'time' => '/\G' . $lq . 'time' . $rq . '/i',
            'now' => '/\G' . $lq . 'now' . $rq . '/i',
            'date' => '/\G' . $lq . 'date ([\"\'])(' . $gQuotes . '+)\1' . $rq . '/is',
            'echo' => '/\G' . $lq . 'echo +(' . $gNoEol . '+)' . $rq . '/is',
            'const' => '/\G' . $lq . '([A-Z_]+)' . $rq . '/',
            'lang' => '/\G' . $lq . 'LANG (.+?)' . $rq . '/si',
            // {$expr|filter} 管道形态（分类优先级最低）
            'pipe' => '/\G' . $lq . '\$' . $gNoBoth . '*\|' . $gNoBoth . '*' . $rq . '/s',
        );
    }

    /**
     * 获取转义后的分隔符模式（带缓存）
     *
     * 从预编译缓存中获取分隔符模式，如果缓存不存在则初始化。
     *
     * @param string $type 分隔符类型：'logic_left', 'logic_right', 'var_left', 'var_right'
     * @return string 转义后的分隔符模式
     * @access private
     * @static
     */
    private static function getDelimiterPattern($type)
    {
        self::initCompiledPatterns();
        return isset(self::$compiledPatterns['delimiters'][$type])
            ? self::$compiledPatterns['delimiters'][$type]
            : preg_quote(constant('ZPTE_DELIMITER_' . strtoupper(str_replace('_', '_', $type))), '/');
    }

    /**
     * 当前定界符组合是否为"歧义形态"（同位/包含）
     *
     * 同位（LOGIC_LEFT === VAR_LEFT）或包含（LOGIC_LEFT 以 VAR_LEFT 结尾）
     * 时，VAR 候选会与 LOGIC 候选重叠，需要词法消歧。validateDelimiterConfig
     * 在首次使用时计算形态标记。
     *
     * @return bool
     * @access private
     * @static
     */
    private static function delimiterShapeAmbiguous()
    {
        if (self::$delimiterShape === null) {
            self::validateDelimiterConfig();
        }
        return self::$delimiterShape['ambiguous'];
    }

    /**
     * 在候选位置做输出语法形态分类（\G 锚定，定界符驱动）
     *
     * 分类优先级与历史硬编码形态一致：var / time / now / date / echo /
     * const / LANG / pipe。正则来自 initCompiledPatterns 的
     * output_patterns 缓存（由 VAR_LEFT/VAR_RIGHT 派生）。
     *
     * 前缀探测形态（正则之前，前缀与 8 种正则形态互斥）：
     *   - func / func_unclosed：{| 函数输出}——VAR_LEFT 后紧跟 `|`，平衡扫描
     *     取完整体（m[1]=标签体，m[2]=null|unclosed|unbalanced）；
     *   - icu / icu_unclosed：ICU 复数/选择块——{$expr, plural|select, …}。
     *
     * @param string $s 模板内容
     * @param int $pos 候选位置（VAR_LEFT 起点）
     * @return array|null null=非输出形态；否则 array(kind, m, raw)
     * @access private
     * @static
     */
    private static function classifyOutputAt($s, $pos)
    {
        // 独立词法路径（audit/scanDirectiveStructure 直连）可能尚未初始化缓存
        self::initCompiledPatterns();
        $lq = ZPTE_DELIMITER_VAR_LEFT;
        $rq = ZPTE_DELIMITER_VAR_RIGHT;
        // CI run 2308 性能修复（O(n²) 词法探测）：PCRE 的 `\G`+offset 并非
        // 「只在 offset 尝试」——探测失败后引擎从 offset 逐位置推进扫完剩余
        // 全串（每次匹配 O(剩余长度)，16000 个 var 标签 × 平均 1MB = O(n²)，
        // docker 7.4 实测 862ms）。改为探测窗口截断：正则只看 pos 起 4KB
        //（`\G` 在窗口内锚定语义不变；探测命中后的完整体提取仍用手写扫描
        // 全文）。4KB 足够容纳合理输出标签；>4KB 的病态标签保守降级为静态
        // 透传（与未知形态同语义）。ICU/func 命中后的配对扫描（scanIcuBodyEnd
        // / scanFuncOutputEnd）不受窗口影响
        $probeLen = 4096;
        $probe = ($pos + $probeLen <= strlen($s)) ? substr($s, $pos, $probeLen) : substr($s, $pos);
        // {| 函数输出（v1.19.0）：VAR_LEFT 后紧跟 `|` 是零歧义标记（与下方 8 种
        // 正则形态前缀互斥，无需 function_exists 启发式）。体内可含字符串字面量
        // 与嵌套括号（参数里的 } / | 不得截断标签）——引号感知 + 括号栈平衡扫描
        // 取完整体。m[1] 存标签体、m[2] 存扫描错误码（null / unclosed /
        // unbalanced）——同位/包含消歧的 preClassified 路径同样经 m 取字段
        //（不经局部变量传递：主循环两条分类路径只有 m 是共有载体）
        $lLen = strlen($lq);
        if ($pos + $lLen < strlen($s) && substr($s, $pos, $lLen) === $lq && $s[$pos + $lLen] === '|') {
            $bodyStart = $pos + $lLen + 1;
            $fScan = self::scanFuncOutputEnd($s, $bodyStart, $rq);
            $bodyLen = $fScan['end'] - $bodyStart - ($fScan['err'] === null ? strlen($rq) : 0);
            $fm = array(substr($s, $pos, $fScan['end'] - $pos), substr($s, $bodyStart, $bodyLen), $fScan['err']);
            return array(
                'kind' => $fScan['err'] === null ? 'func' : 'func_unclosed',
                'm' => $fm,
                'raw' => $fm[0],
            );
        }
        // ICU 复数/选择块（{$expr, plural|select, selector {text} ...}）——嵌套
        // 大括号形态正则无法平衡匹配：前缀探测 + 手写平衡扫描取完整体。
        // 前置于 var/pipe 分类（{$n, plural, ...} 会被 var 正则在分支体
        // 第一个 } 处截断误配）。非 ICU 的逗号形态（{$a, b}）探测不中，
        // 走 var 历史形态不破坏
        if (preg_match('/\G' . preg_quote($lq, '/') . '(\$[^,}]+?)\s*,\s*(plural|select)\s*,/is', $probe, $im)) {
            $bodyStart = $pos + strlen($im[0]);
            $bodyEnd = self::scanIcuBodyEnd($s, $bodyStart, $lq, $rq);
            if ($bodyEnd >= 0) {
                // m[0] 覆盖为完整体（主循环 $raw = $m[0] 是 LOGIC/VAR 合流
                // 语义——探测前缀不可作为消费长度）
                $im[0] = substr($s, $pos, $bodyEnd - $pos);
                return array(
                    'kind' => 'icu',
                    'm' => $im,
                    'raw' => $im[0],
                    'expr' => $im[1],
                    'op' => strtolower($im[2]),
                    'bodyStart' => $bodyStart,
                    'bodyEnd' => $bodyEnd,
                );
            }
            // 未闭合（平衡扫描到 EOF）——raw 取探测前缀推进扫描；编译遍
            // halt（fail-fast），诊断遍产出 ZTE110/ZPTE110
            return array(
                'kind' => 'icu_unclosed',
                'm' => $im,
                'raw' => substr($s, $pos, strlen($im[0])),
                'expr' => $im[1],
                'op' => strtolower($im[2]),
            );
        }
        foreach (self::$compiledPatterns['output_patterns'] as $kind => $pattern) {
            if (preg_match($pattern, $probe, $m)) {
                return array('kind' => $kind, 'm' => $m, 'raw' => $m[0]);
            }
        }
        return null;
    }

    /**
     * ICU 块体平衡扫描（定界符感知）
     *
     * 从分支体起点扫描至深度归零的右定界符（含）——返回结束偏移；
     * 到 EOF 未闭合返回 -1。多字符定界符按子串匹配（单字符默认下与
     * 逐字符扫描等价）。
     *
     * @param string $s 模板内容
     * @param int $offset 分支体起点（第三段逗号之后）
     * @param string $lq VAR 左定界符（原始形态）
     * @param string $rq VAR 右定界符（原始形态）
     * @return int 结束偏移（含右定界符）或 -1
     * @access private
     * @static
     */
    private static function scanIcuBodyEnd($s, $offset, $lq, $rq)
    {
        $len = strlen($s);
        $depth = 0;
        $i = $offset;
        $lLen = strlen($lq);
        $rLen = strlen($rq);
        $lFirst = $lLen > 0 ? $lq[0] : '';
        $rFirst = $rLen > 0 ? $rq[0] : '';
        // L7 复核修复：引号状态机——分支文本引号内的 {/}（如 other {He said "}"}）
        // 不参与深度计数（原 strpos 跳扫不感知引号，引号内 } 提前截断报未闭合）
        $quote = null;
        while ($i < $len) {
            $ch = $s[$i];
            if ($quote !== null) {
                if ($ch === '\\') {
                    $i += 2; // 转义序列整体跳过（与 scanFuncOutputEnd 同款）
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                $i++;
                continue;
            }
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $i++;
                continue;
            }
            if ($ch === $lFirst && $lLen > 0 && substr($s, $i, $lLen) === $lq) {
                $depth++;
                $i += $lLen;
                continue;
            }
            if ($ch === $rFirst && substr($s, $i, $rLen) === $rq) {
                if ($depth === 0) {
                    return $i + $rLen;
                }
                $depth--;
                $i += $rLen;
                continue;
            }
            $i++;
        }
        return -1;
    }

    /**
     * {| 函数输出} 标签体平衡扫描（引号感知 + 括号栈，定界符感知）
     *
     * 从 `{|` 之后扫描到「栈空且位于引号外」的右定界符（含）为止。与 ICU 的
     * scanIcuBodyEnd（只数定界符花括号）不同：函数参数是 PHP 表达式——字符串
     * 字面量里的 } / | 必须跳过，() [] {} 三类括号必须成对参与平衡
     * （{|str_replace('}', '', $s)} / {|round($x|1, 2)} / 闭包实参）。
     *
     * @param string $s 模板内容
     * @param int $offset 标签体起点（`{|` 之后）
     * @param string $rq VAR 右定界符（原始形态）
     * @return array array('end' => 结束偏移, 'err' => null|'unclosed'|'unbalanced')
     *               err=null：end 含右定界符；unclosed：扫描到 EOF，end=文长；
     *               unbalanced：end=首个失配右括号之后
     * @access private
     * @static
     */
    private static function scanFuncOutputEnd($s, $offset, $rq)
    {
        $len = strlen($s);
        $rLen = strlen($rq);
        $rFirst = $rLen > 0 ? $rq[0] : '';
        $stack = array();
        $quote = null;
        $i = $offset;
        while ($i < $len) {
            $ch = $s[$i];
            if ($quote !== null) {
                if ($ch === '\\') {
                    $i += 2; // 转义序列：引号内的 \x 整体跳过（' 与 " 两种字面量通用）
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                $i++;
                continue;
            }
            // 栈空（顶层）且位于引号外的右定界符 = 标签结束；多字符定界符按
            // 子串匹配（右定界符首字符不限于括号：如 {$ … $} 组合）
            if (empty($stack) && $ch === $rFirst && substr($s, $i, $rLen) === $rq) {
                return array('end' => $i + $rLen, 'err' => null);
            }
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $i++;
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $stack[] = $ch;
                $i++;
                continue;
            }
            if ($ch === ')' || $ch === ']' || $ch === '}') {
                $top = array_pop($stack);
                if ($top === null || $top !== self::funcOutputOpener($ch)) {
                    return array('end' => $i + 1, 'err' => 'unbalanced');
                }
            }
            $i++;
        }
        return array('end' => $len, 'err' => 'unclosed');
    }

    /** 右括号 → 对应左括号（{| 函数输出} 平衡扫描 / 顶层切分共用） */
    private static function funcOutputOpener($closer)
    {
        if ($closer === ')') {
            return '(';
        }
        if ($closer === ']') {
            return '[';
        }
        return '{';
    }

    /**
     * {| 函数输出} 体的顶层 | 切分（引号感知 + 括号栈感知）
     *
     * 首段是调用头，其余是过滤器段。引号内与括号内的 | 不是分隔符
     * （{|str_replace('|', '-', $s)} / {|round($x|1, 2)}）。
     *
     * @param string $body 标签体（已 trim）
     * @return array|null 段列表（原文，未 trim）；null = 引号/括号失配
     * @access private
     * @static
     */
    private static function splitFuncOutputTop($body)
    {
        $parts = array();
        $buf = '';
        $stack = array();
        $quote = null;
        $len = strlen($body);
        for ($i = 0; $i < $len; $i++) {
            $ch = $body[$i];
            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $buf .= $body[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $stack[] = $ch;
                $buf .= $ch;
                continue;
            }
            if ($ch === ')' || $ch === ']' || $ch === '}') {
                $top = array_pop($stack);
                if ($top === null || $top !== self::funcOutputOpener($ch)) {
                    return null;
                }
                $buf .= $ch;
                continue;
            }
            if ($ch === '|' && empty($stack)) {
                $parts[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if ($quote !== null || !empty($stack)) {
            return null;
        }
        $parts[] = $buf;
        return $parts;
    }

    /**
     * {| 函数输出} 体解析（编译与 validate 共用——同一判定，两条路径不漂移）
     *
     * 文法：callee [( 实参 ) | : 实参] [ | 过滤器 [: 参数]]*
     *   callee := [\]name([\name])* [::method]
     *   —— 函数名 / 命名空间函数名 / 静态方法（类名可含命名空间，可带前导 \）
     * - 顶层 | 切分（引号感知 + 括号栈感知）：首段是调用头，其余是过滤器链；
     * - 括号参数原样保留；冒号参数 = 原生 PHP 实参表（字面量/表达式/多实参
     *   逗号分隔），包一层括号即调用。两种形态产物同构：
     *   {|date:'Y-m-d', $ts} ≡ {|date('Y-m-d', $ts)} → date('Y-m-d', $ts)；
     * - 引擎不预检函数/类/方法是否存在（语法合法即编译，运行时错误归用户）。
     *
     * @param string $body {| 与右定界符之间的原文
     * @return array|null array(call, chain, filters)；null = 不符合文法
     * @access private
     * @static
     */
    private static function parseFuncOutputBody($body)
    {
        $body = trim((string)$body);
        if ($body === '') {
            return null;
        }
        $segments = self::splitFuncOutputTop($body);
        if ($segments === null) {
            return null;
        }
        $head = trim($segments[0]);
        if (!preg_match('/^(\\\\?[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:\\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*(?:::[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)?)(?:\s*(?::(.+)|(\(.*\))))?$/s', $head, $hm)) {
            return null;
        }
        if (isset($hm[3]) && $hm[3] !== '') {
            // 括号参数：函数原生括号原样保留
            $call = $hm[1] . $hm[3];
        } elseif (isset($hm[2]) && $hm[2] !== '') {
            // 冒号参数：实参表包一层括号即调用
            $call = $hm[1] . '(' . trim($hm[2]) . ')';
        } else {
            $call = $hm[1] . '()';
        }
        $chain = '';
        $filters = array();
        $count = count($segments);
        for ($i = 1; $i < $count; $i++) {
            $seg = trim($segments[$i]);
            // 过滤器名 = 首个冒号之前的片段（引号参数内的冒号在其后，不影响）
            $colon = strpos($seg, ':');
            $fname = trim($colon === false ? $seg : substr($seg, 0, $colon));
            if ($fname === '') {
                return null; // 空过滤器段（|| 或尾随 |）
            }
            $filters[] = $fname;
            $chain .= ($chain === '' ? '' : '|') . $seg;
        }
        return array('call' => $call, 'chain' => $chain, 'filters' => $filters);
    }

    /** {| 函数输出} 诊断用片段（截断到 60 个字符，防超长标签体刷屏） */
    private static function funcOutputSnippet($body)
    {
        $body = (string)$body;
        if (preg_match_all('/./us', $body) > 60) {
            $body = preg_replace('/^(.{0,60}).*$/su', '\\1…', $body);
        }
        return self::escapeHaltHtml($body);
    }

    /** {| 函数输出} 未闭合 / 括号失配诊断文案（编译 halt 与 validate 同源） */
    private static function funcOutputUnclosedMessage($t)
    {
        $line = $t['line'];
        $snippet = self::funcOutputSnippet($t['func_body']);
        if ($t['func_err'] === 'unbalanced') {
            return '模板语法错误：\'{| 函数输出}\'（第 ' . $line . ' 行）括号不配对——( [ { 与 ) ] } 必须成对、字符串字面量必须闭合；实际：{|' . $snippet;
        }
        return '模板语法错误：\'{| 函数输出}\'（第 ' . $line . ' 行）未闭合——\'{|\' 之后缺少配对的右定界符 '
            . self::escapeHaltHtml(ZPTE_DELIMITER_VAR_RIGHT)
            . '（字符串字面量未闭合或括号未配对会使标签体延伸至文末）；实际：{|' . $snippet;
    }

    /** {| 函数输出} 文法错误诊断文案（编译 halt 与 validate 同源） */
    private static function funcOutputGrammarMessage($body, $line)
    {
        return '模板语法错误：\'{| 函数输出}\' 语法非法（第 ' . $line . ' 行）——正确形态 {|函数[:参数|(参数)]|过滤器[:参数]}，'
            . '如 {|getcwd}、{|date:\'Y-m-d\'}、{|trim("  abc  ")}、{|Helper::shout:\'hi\'}；实际：{|'
            . self::funcOutputSnippet($body) . '}';
    }

    /**
     * 指令名是否为引擎已知的指令（核心内置 + 插件注册）
     *
     * 词法消歧用：包含/同位形态下，LOGIC 候选体首词是已知指令名才按
     * 指令标签处理；未知首词（如 $v、color:red）且输出形态识别成功时
     * 回退 VAR/文本。插件指令名（directives_before/after 注册表）一并
     * 计入——插件标签（when/cache/macro 等）不得被消歧误伤。
     *
     * @param string $name 指令名（已小写）
     * @return bool
     * @access private
     * @static
     */
    private static function isKnownDirective($name)
    {
        static $known = null;
        if ($known === null) {
            // 核心内置名（与 registerDirective 的保留名清单同源）
            $known = array_flip(array(
                'if', 'elseif', 'else', '/if', 'loop', 'loop-else', '/loop',
                'foreach', 'foreach-else', '/foreach', 'for', 'for-else', '/for',
                'switch', 'case', 'default', 'break-case', 'break-default', '/switch',
                'php', '/php', 'literal', '/literal', 'set', 'template',
                'include', 'include_once', 'break', 'continue',
                'autoescape', '/autoescape', 'trans',
            ));
            foreach (array('directives_before', 'directives_after') as $slot) {
                foreach (array_keys(self::$plugins[$slot]) as $pluginName) {
                    $known[strtolower($pluginName)] = true;
                }
            }
        }
        return isset($known[$name]);
    }

    /**
     * 未闭合候选是否"像指令"（消歧兜底判定）
     *
     * 未闭合 LOGIC 候选体首词是已知指令名 → 作者笔误，保持未闭合错误
     * 诊断（if/include 等漏写右定界符需要明确报错）；'*'（模板注释头）与
     * '/'（闭合标签）同样保持诊断。其余（CSS/JS 未配平花括号、任意文本）
     * 兜底为静态文本继续扫描。
     *
     * @param string $rawBodyToEof 未闭合候选体（至文末）
     * @return bool true=保持错误诊断，false=兜底静态文本
     * @access private
     * @static
     */
    private static function unclosedCandidateIsDirective($rawBodyToEof)
    {
        if ($rawBodyToEof === '') {
            return true; // 空体（左定界符紧邻文末）按错误诊断
        }
        $c = $rawBodyToEof[0];
        if ($c === '*' || $c === '/') {
            return true; // 未闭合注释/闭合标签：保持明确诊断
        }
        if (!preg_match('/^\S+/', $rawBodyToEof, $nm)) {
            return true;
        }
        return self::isKnownDirective(strtolower($nm[0]));
    }

    // }}}

    // {{{ 循环处理系统

    /**
     * 提取循环表达式（支持函数调用、对象方法调用等复杂表达式）
     *
     * 使用括号匹配算法准确提取 PHP 表达式，支持嵌套括号、字符串字面量等
     *
     * @param string $text 完整匹配文本
     * @param int $startPos 表达式开始位置
     * @return string|null 提取的表达式，失败返回 null
     * @access private
     * @static
     */
    private static function extractLoopExpression($text, $startPos)
    {
        $len = strlen($text);
        $pos = $startPos;
        $depth = 0; // 括号深度（包括圆括号和方括号）
        $inString = false; // 是否在字符串中
        $stringChar = ''; // 字符串引号字符（' 或 "）
        $escapeNext = false; // 下一个字符是否转义

        // 跳过前导空白
        while ($pos < $len && ctype_space($text[$pos])) {
            $pos++;
        }
        $exprStart = $pos;

        while ($pos < $len) {
            $char = $text[$pos];

            // 处理转义字符
            if ($escapeNext) {
                $escapeNext = false;
                $pos++;
                continue;
            }

            if ($char === '\\') {
                $escapeNext = true;
                $pos++;
                continue;
            }

            // 处理字符串字面量
            if (!$inString && ($char === '"' || $char === "'")) {
                $inString = true;
                $stringChar = $char;
            } elseif ($inString && $char === $stringChar) {
                $inString = false;
                $stringChar = '';
            }

            // 如果不在字符串中，检查括号和结束条件
            if (!$inString) {
                // 检查括号
                if ($char === '(' || $char === '[') {
                    $depth++;
                } elseif ($char === ')' || $char === ']') {
                    $depth--;
                }

                // 如果括号深度为0，检查是否遇到 AS 关键字（作为单词边界）
                if ($depth === 0) {
                    $remaining = substr($text, $pos);
                    // 检查是否遇到 AS 关键字（不区分大小写，必须是单词边界）
                    if (preg_match('/\bAS\b/i', $remaining, $m, PREG_OFFSET_CAPTURE)) {
                        if ($m[0][1] === 0) { // 确保 AS 在当前位置
                            return trim(substr($text, $exprStart, $pos - $exprStart));
                        }
                    }
                    // 检查是否遇到 => 符号
                    if (preg_match('/=>/', $remaining, $m, PREG_OFFSET_CAPTURE)) {
                        if ($m[0][1] === 0) { // 确保 => 在当前位置
                            return trim(substr($text, $exprStart, $pos - $exprStart));
                        }
                    }
                    // 检查是否遇到变量（格式6和格式12：<!--{loop $arr $value}-->）
                    // 当遇到空格后跟着 $ 开头的变量时，说明表达式已结束
                    if (preg_match('/\s+(\$[a-zA-Z_][a-zA-Z0-9_]*)/', $remaining, $m, PREG_OFFSET_CAPTURE)) {
                        if ($m[0][1] === 0) { // 确保变量在当前位置
                            return trim(substr($text, $exprStart, $pos - $exprStart));
                        }
                    }
                    // 检查是否遇到右分隔符（LOGIC 右定界符常量驱动——历史硬编码 }-->）
                    if (preg_match('/^' . preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/') . '/', $remaining, $m, PREG_OFFSET_CAPTURE)) {
                        if ($m[0][1] === 0) { // 确保右定界符在当前位置
                            return trim(substr($text, $exprStart, $pos - $exprStart));
                        }
                    }
                }
            }
            $pos++;
        }
        return trim(substr($text, $exprStart, $pos - $exprStart));
    }

    /**
     * 处理 loop 指令（自动提供 $_zpte_loop 对象）
     *
     * 自动生成 $_zpte_loop 对象（v1.20.1 起单名；旧名 $_zte_loop 已移除），
     * 包含循环索引信息
     * 支持嵌套循环，通过 $_zpte_loop->parent 访问父循环
     *
     * @param array $matches 正则匹配结果
     * @param bool $hasKey 是否有键值
     * @param string $EOB End Of Block 标识符
     * @param string $loopStackVar 循环对象栈变量名
     * @return string 生成的 PHP 代码
     * @access private
     * @static
     */
    private static function processLoopDirective($matches, $hasKey, $EOB, $loopStackVar, $loopSavedVar)
    {
        // 解析参数（根据格式不同，匹配组索引不同）
        // 所有格式：$m[1]='loop', $m[2]=arr
        // 有key的格式：$m[3]=key, $m[4]=val
        // 无key的格式：$m[3]=val
        $arr = $matches[2];

        if ($hasKey) {
            // 有key的格式：$m[3]=key, $m[4]=val
            $key = isset($matches[3]) ? $matches[3] : '';
            $val = isset($matches[4]) ? $matches[4] : '';
        } else {
            // 无key的格式：$m[3]=val
            $key = '';
            $val = isset($matches[3]) ? $matches[3] : '';
        }

        // 每个循环实例生成专属临时变量（序列号保证同模板多次编译确定性）
        // B1（v1.15.0）：变量名缩短（__zpte_loop_ → __zpteL_）——产物体积是
        // 无 opcache 解析成本的主导项，长前缀 × 6 变量 × 每循环实例线性放大
        $seq = self::$compileSeqPrefix . '_' . (self::$compileSeq++);
        $srcVar = '$__zpteL_src_' . $seq . '__';
        $travVar = '$__zpteL_trav_' . $seq . '__';
        $pairVar = '$__zpteL_pair_' . $seq . '__';
        $isPairVar = '$__zpteL_ip_' . $seq . '__';
        $iterKeyVar = '$__zpteL_k_' . $seq . '__';
        $iterValVar = '$__zpteL_v_' . $seq . '__';

        // 物化数据源（M2/M3/M14）：
        //  - 表达式只求值一次（历史实现 is_array/instanceof/iterator_to_array
        //    各求值一遍，副作用函数被调用 2~3 次）；
        //  - Traversable 物化为「键值对列表」而不是 iterator_to_array 直接转数组：
        //    数组键唯一，重复键（Generator 常见）会静默丢元素；
        //  - 非数组且非 Traversable（标量/null）物化为空数组，走 loop-else 分支。
        $travPrep = $srcVar . '=(' . $arr . ');'
            . $travVar . '=array();'
            . $isPairVar . '=false;'
            . 'if(is_array(' . $srcVar . ')){' . $travVar . '=' . $srcVar . ';}'
            . 'elseif(' . $srcVar . ' instanceof Traversable){' . $isPairVar . '=true;'
            . 'foreach(' . $srcVar . ' as ' . $iterKeyVar . '=>' . $iterValVar . '){'
            . $travVar . '[]=array(' . $iterKeyVar . ',' . $iterValVar . ');}}';

        // 栈初始化 + 进入本编译单元时的 $_zpte_loop 快照（M1）：
        // 子模板/片段缓存块使用自己的循环栈，内层循环结束后不得清掉父模板
        // 的循环元数据。仅在栈为空（本单元最外层 loop）时记录进入值。
        // 循环元数据变量 $_zpte_loop（v1.20.1 起单名——旧名 $_zte_loop
        // 兼容已移除：世代戳保证产物与引擎同版本，无新旧产物混合场景）
        $stack_init = "if(!isset(" . '$' . $loopStackVar . "))" . '$' . $loopStackVar . "=array();"
            . "if(count(" . '$' . $loopStackVar . ")===0){"
            . '$' . $loopSavedVar . "=isset(\$_zpte_loop)?\$_zpte_loop:null;}";

        // 每个循环实例生成专属的"当前循环对象"变量。
        // 历史实现共享 $__zpte_loop_current__：嵌套时内层初始化会覆盖它，
        // 外层循环后续迭代会错误地自增内层对象，$_zpte_loop 元数据静默错乱。
        // （B1：变量名同前缀缩短）
        $loopCurrentVar = '__zpteL_cur_' . $seq . '__';

        // 循环对象初始化代码
        // 创建当前循环对象，parent 指向栈顶元素（父循环）。
        // B1：sizeof 只调用一次存入局部量（历史 2 次调用），remaining 初值派生；
        // 局部迭代计数器初始化（见 loop_iter——迭代元数据全部由局部 int 派生，
        // 历史走对象属性依赖链读，局部量读取更快且键无关）
        $loopInitLenVar = '$__zpteL_n_' . $seq . '__';
        $loopIterIdxVar = '$__zpteL_i_' . $seq . '__';
        $loop_init = $loopInitLenVar . "=sizeof(" . $travVar . ");"
            . $loopIterIdxVar . "=-1;"
            . "\$" . $loopCurrentVar . "=(object)array('index'=>-1,'iteration'=>0,'length'=>" . $loopInitLenVar . ",'first'=>false,'last'=>false,'even'=>false,'odd'=>false,'remaining'=>" . $loopInitLenVar . ",'parent'=>(isset(" . '$' . $loopStackVar . ")&&count(" . '$' . $loopStackVar . ")>0)?end(" . '$' . $loopStackVar . "):null);" .
            '$' . $loopStackVar . "[]=\$" . $loopCurrentVar . ";";

        // 循环迭代代码：先还原真实键/值（数组直接取键值；Traversable 取对列表元素）
        $pairUnpack = $hasKey
            ? 'if(' . $isPairVar . '){' . $key . '=' . $iterValVar . '[0];' . $val . '=' . $iterValVar . '[1];}'
                . 'else{' . $key . '=' . $iterKeyVar . ';' . $val . '=' . $iterValVar . ';}'
            : 'if(' . $isPairVar . '){' . $val . '=' . $iterValVar . '[1];}else{' . $val . '=' . $iterValVar . ';}';

        // 更新循环信息并设置全局 $_zpte_loop 变量。
        // B1（v1.15.0）：8 条语句由局部 int 计数器派生（键无关——关联数组键
        // 可为字符串，历史 ->index++ 形态的键无关性由此保持）。属性名与
        // 语义完全不变（$_zpte_loop->xxx 消费契约保持）；odd 由 even 求反
        // （省一次取模）；last/remaining 读局部量替代对象属性读。
        $loop_iter = $pairUnpack .
            $loopIterIdxVar . "++;" .
            "\$" . $loopCurrentVar . "->index=" . $loopIterIdxVar . ";" .
            "\$" . $loopCurrentVar . "->iteration=" . $loopIterIdxVar . "+1;" .
            "\$" . $loopCurrentVar . "->first=(" . $loopIterIdxVar . "===0);" .
            "\$" . $loopCurrentVar . "->last=(" . $loopIterIdxVar . "+1===\$" . $loopCurrentVar . "->length);" .
            "\$" . $loopCurrentVar . "->even=(" . $loopIterIdxVar . "%2===0);" .
            "\$" . $loopCurrentVar . "->odd=!\$" . $loopCurrentVar . "->even;" .
            "\$" . $loopCurrentVar . "->remaining=\$" . $loopCurrentVar . "->length-" . $loopIterIdxVar . "-1;" .
            "\$_zpte_loop=\$" . $loopCurrentVar . ";";

        return self::wrapCodeBlock($EOB, $travPrep .
            "if (sizeof(" . $travVar . ")>0){" .
            $stack_init .
            $loop_init .
            "foreach(" . $travVar . " as " . $iterKeyVar . "=>" . $iterValVar . "){" .
            $loop_iter);
    }

    // }}}

    // {{{ 字符串处理辅助方法

    /**
     * 获取 heredoc 开始标记
     *
     * 用于开始一个 heredoc 输出块
     *
     * @param string $EOB End Of Block 标识符
     * @return string heredoc 开始标记
     * @access private
     * @static
     */
    /**
     * 产物静态块形态：是否使用 nowdoc（tpl_product_syntax='nowdoc'）
     *
     * v1.19.0 开关化（用户裁定）：运行时性能两种形态完全一致（nowdoc 是
     * 单引号串的多行语法糖）；差异仅在编译期转义集——heredoc 需防插值
     * 转义（\ 与 $），nowdoc 零转义（逐字）；插值语义自 v1.14.0 起
     * 已全面退役（{$var} 全部经词法编译为 echo 语句，静态块内无插值）。
     * 默认 heredoc 保持历史产物逐字节一致（零迁移）；缓存键经
     * compileConfigSignature 隔离（切换后不复用旧形态产物）。
     *
     * @return bool true=nowdoc 形态
     * @access private
     * @static
     */
    /**
     * 产物语法形态解析（heredoc / nowdoc / quote 三形态）
     *
     * 优先级：ZPTE_PRODUCT_SYNTAX 环境变量（全套件 × 三形态矩阵测试钩子）
     * > siteConf.tpl_product_syntax > heredoc（默认，BC）。
     * 编译期消费（产物发射路径）+ 插件产物后处理（fragment-cache 等
     * 需按形态选择扫描/重建通道）——public 供插件读取，与引擎判定一致。
     *
     * @return string 'heredoc' | 'nowdoc' | 'quote' | 'native'
     */
    public static function productSyntaxMode()
    {
        $e = getenv('ZPTE_PRODUCT_SYNTAX');
        if (is_string($e)) {
            $e = strtolower(trim($e));
            if ($e === 'nowdoc' || $e === 'quote' || $e === 'heredoc' || $e === 'native') {
                return $e;
            }
        }
        $v = self::siteConfValue('tpl_product_syntax');
        if (is_string($v)) {
            $v = strtolower($v);
            if ($v === 'nowdoc' || $v === 'quote' || $v === 'native' || $v === 'heredoc') {
                return $v;
            }
        }
        // v1.20.0：默认产物形态 heredoc → quote（echo 参数累加器，纯 PHP
        // 产物零模式切换）——并发吞吐 +96%（6 worker 实测 10.1K → 19.8K）、
        // 单 worker 渲染快 2.2×（0.401ms → 0.178ms），渲染输出逐字节不变。
        // 产物字节变化由编译器世代戳 bump 承担（升级全量重编译一次，预期
        // 语义非回归）。heredoc/nowdoc/native 保留为可选形态
        // （docs/specs/2026-12-08-concurrent-codegen-design.md）。
        return 'quote';
    }

    private static function productSyntaxNowdoc()
    {
        return self::productSyntaxMode() === 'nowdoc';
    }

    /**
     * quote 产物语法形态（三形态之一）
     *
     * tpl_product_syntax = 'quote' 时启用：静态文本以单引号串发射进
     * echo 参数累加器（相邻静态+输出表达式合并为单条多参数 echo），
     * 指令 PHP 代码岛直接发射——产物无 heredoc 状态机。
     * 运行时收益（三形态实测，同内容同输出）：单引号 echo 0.178ms vs
     * nowdoc 0.275ms vs heredoc 0.401ms（1196 块静态，opcache 命中）；
     * 产物体积小 ~44%（无标签行）。三形态渲染输出逐字节一致。
     */
    private static function productSyntaxQuote()
    {
        return self::productSyntaxMode() === 'quote';
    }

    /**
     * native 产物语法形态（四形态之一）
     *
     * tpl_product_syntax = 'native' 时启用：静态文本以 PHP 原生内联 HTML
     * 发射（‹php› 标签岛外——Zend 将内联 HTML 编译为常量 echo，与同
     * 字节引号串 echo 相比快 ~23%），指令/输出为 ‹php…› 岛。
     * 静态文本零转义（$ 与 ' 均字面）；含 <? 的内容段切出回退 echo 岛
     * （防被当 PHP 开标签）；岛闭合后的首个换行被 PHP 吞噬——发射层
     * 补一个换行保字节一致。四形态渲染输出逐字节一致。
     */
    private static function productSyntaxNative()
    {
        return self::productSyntaxMode() === 'native';
    }

    public static function getHeredocStart($EOB)
    {
        // quote/native 形态：无 heredoc 状态机——本函数返回空串
        //（遗留调用点自然退化为无操作）
        if (self::productSyntaxQuote() || self::productSyntaxNative()) {
            return '';
        }
        if (self::productSyntaxNowdoc()) {
            return "echo <<<'" . $EOB . "'\r\n";
        }
        return "echo <<<$EOB\r\n";
    }

    /**
     * 获取 heredoc 结束标记
     *
     * 用于结束一个 heredoc 输出块
     *
     * @param string $EOB End Of Block 标识符
     * @return string heredoc 结束标记
     * @access private
     * @static
     */
    public static function getHeredocEnd($EOB)
    {
        // quote/native 形态：无 heredoc 状态机——返回空串
        if (self::productSyntaxQuote() || self::productSyntaxNative()) {
            return '';
        }
        return "\r\n$EOB;";
    }

    /**
     * 代码构建器的静态文本发射（三形态感知）
     *
     * 编译期拼接 PHP 代码串时嵌入静态文本（ICU 分支文本等）：
     *   heredoc/nowdoc：heredoc 岛语句（echo <<<ID\r\n文本\r\nID;）
     *   quote：单引号 echo 语句（echo '文本';）——heredoc 形态函数
     *   在 quote 下返回空串，裸文本落 PHP 上下文即 Parse error
     *
     * @param string $text 静态文本（原始，未转义）
     * @param string $EOB End Of Block 标识符
     * @return string 完整 echo 语句
     */
    private static function staticEchoStatement($text, $EOB)
    {
        // quote/native 形态：单引号 echo 语句（native 的 ICU 分支文本位于
        // PHP 代码岛内部，同样以 echo 语句发射——不走路径 HTML 内联）
        if (self::productSyntaxQuote() || self::productSyntaxNative()) {
            return "echo '" . str_replace(array('\\', "'"), array('\\\\', "\\'"), $text) . "';\r\n";
        }
        return self::getHeredocStart($EOB) . $text . self::getHeredocEnd($EOB);
    }

    /**
     * 插件产物处理契约：关闭当前静态上下文（三形态感知）
     *
     * 插件指令处理器在产物上替换标签时，标签位于静态上下文中——
     * heredoc/nowdoc 形态为 heredoc 岛，quote 形态为单引号 echo 串。
     * 替换契约 = staticIslandClose + PHP 代码 + staticIslandOpen：
     *   heredoc/nowdoc：\r\nEOB;  /  echo <<<'EOB'（岛终止/重开）
     *   quote：';  /  echo '（闭合/重开单引号 echo 串）
     * 与 getHeredocEnd/Start 的差异：后者服务编译器核心（quote 形态
     * 返回空串），本对服务插件产物替换（quote 形态必须显式闭合/重开
     * 单引号串，否则替换进来的 PHP 落进字符串字面量）。
     *
     * @param string $EOB End Of Block 标识符
     * @return string 静态上下文关闭片段
     */
    public static function staticIslandClose($EOB)
    {
        if (self::productSyntaxQuote()) {
            return "';";
        }
        // native 形态：静态上下文 = HTML 模式（PHP 岛外）——「关闭静态
        // 上下文」= 进入 PHP 岛；与 staticIslandOpen 配对成 ‹php…›
        if (self::productSyntaxNative()) {
            return '<?php ';
        }
        return self::getHeredocEnd($EOB);
    }

    /**
     * 插件产物处理契约：重开静态上下文（三形态感知）——与 staticIslandClose 配对
     *
     * @param string $EOB End Of Block 标识符
     * @return string 静态上下文重开片段
     */
    public static function staticIslandOpen($EOB)
    {
        if (self::productSyntaxQuote()) {
            return "echo '";
        }
        // native 形态：「重开静态上下文」= 退出 PHP 岛回到 HTML 模式。
        // H2 复核修复（复验）：闭标签后无条件补 \n——PHP 恒吞噬
        // 闭标签后第一个换行（补的被吞噬、原换行保住），无条件补恒字节安全；
        // 否则插件标签后跟换行时丢一个换行（when/debug-info/fragment-cache
        // 等全中招，插件标签独占一行是主流写法）
        if (self::productSyntaxNative()) {
            return ' ?>' . "\n";
        }
        return self::getHeredocStart($EOB);
    }

    /**
     * quote 产物文本反转义（产物级插件处理专用）
     *
     * quote 形态产物中静态文本经单引号串发射，' 与 \ 已转义（\'、\\）。
     * 产物级插件正则（指令参数/过滤器链）匹配到的是转义形态——编译前
     * 须反转义还原模板原文。逐字符扫描（不用 str_replace 链，避免
     * \\' 序歧义）。仅 quote 形态产物调用；heredoc/nowdoc 产物无此转义。
     *
     * @param string $s 产物文本片段
     * @return string 反转义后文本
     */
    public static function unescapeQuoteProductText($s)
    {
        $out = '';
        $l = strlen($s);
        for ($i = 0; $i < $l; $i++) {
            if ($s[$i] === '\\' && $i + 1 < $l && ($s[$i + 1] === '\\' || $s[$i + 1] === "'")) {
                $out .= $s[$i + 1];
                $i++;
            } else {
                $out .= $s[$i];
            }
        }
        return $out;
    }

    /**
     * 获取代码块包装字符串
     *
     * 用于在模板内容中插入 PHP 代码块，格式为：
     * 结束当前 heredoc 输出 -> 执行 PHP 代码 -> 开始新的 heredoc 输出
     *
     * @param string $EOB End Of Block 标识符
     * @param string $phpCode PHP 代码（可选，如果不提供则只返回包装标记）
     * @return string 代码块包装字符串
     * @access private
     * @static
     */
    private static function wrapCodeBlock($EOB, $phpCode = '')
    {
        // quote/native 形态：无 heredoc 状态机——指令 PHP 代码岛直接发射
        //（恒等；native 由编译主循环的岛发射层补 ‹php› 标签）
        if (self::productSyntaxQuote() || self::productSyntaxNative()) {
            return $phpCode;
        }
        $end = self::getHeredocEnd($EOB);
        $start = self::getHeredocStart($EOB);

        if ($phpCode) {
            return $end . "\r\n" . $phpCode . $start;
        } else {
            return $end . "\r\n" . $start;
        }
    }

    /**
     * 生成唯一的 EOB (End Of Block) 标识符
     *
     * 用于 heredoc 语法的结束标记，确保唯一性以避免冲突
     *
     * @return string 唯一的 EOB 标识符
     * @access private
     * @static
     */
    private static function generateEOB($seed = null)
    {
        // v1.13.0 确定性化：标识符由编译输入派生（同内容 → 同产物）——
        // 可复现构建、产物内容哈希校验、CI 预热一致性；历史实现用
        // microtime+rand，每次编译产物不同。
        // F-04：null 才退回随机——空字符串是合法种子（空模板/空片段缓存块的
        // 嵌套编译），md5('') 确定性派生，两次编译产物逐字节一致
        if ($seed === null) {
            $seed = serialize(microtime()) . mt_rand(0, 999999);
        }
        return 'Z_' . md5($seed) . '_Y';
    }

    /** 编译期临时变量序列号（v1.13.0 确定性命名——同内容编译产物逐字节一致） */
    private static $compileSeq = 0;
    /** 编译期变量名前缀（内容哈希——父子模板同名变量不互相覆盖，v1.14.0 回归修复） */
    private static $compileSeqPrefix = '';
    /** C3：tplBaseDir 未配置的迁移提醒——按天键控（值为 date('Ymd')） */
    private static $tplBaseDirOpenWarned = '';
    /** B3：outCache 路径解析进程内 memo（键 = 调用参数，容量 128 超限全清） */
    private static $cachePathMemo = array();
    /** G1：产物路径串 memo（键含 host 分段实时值；isCachePathSafe/目录自愈不 memo——红线；容量 128 超限全清） */
    private static $cacheArtifactPathMemo = array();
    /**
     * 清空内容指纹验证 memo（M5 复核修复）
     *
     * 部署/请求边界调用：长驻进程在模板部署后调用本方法，强制下一渲染
     * 重新验证内容指纹（避免 memo 陈旧）。常规 FPM 每请求新进程无需调用。
     *
     * @return void
     * @access public
     * @static
     */
    public static function clearFingerprintMemo()
    {
        self::$fingerprintVerified = array();
    }

    /** D-02 内容指纹兜底的进程内验证 memo（键=产物路径|产物 mtime，容量 256 超限全清）——public 供测试反射跨版本访问（7.4-8.0 的 ReflectionProperty getValue 需 public） */
    /** 模板头部指纹 TTL 缓存（v1.20.0 并发批次：path => array(md5, 元数据, 到期时刻)；1s 固定窗，容量 256 超限全清） */
    private static $tplHeadFpCache = array();
    public static $fingerprintVerified = array();
    /** E②：模板静态依赖列表 memo（键=主文件 path|mtime|size|ctime，1s 固定窗 TTL；值=依赖文件路径列表） */
    private static $templateDepsListMemo = array();
    /** E②：依赖文件内容指纹 memo（键=path|mtime|size|ctime，1s 固定窗 TTL，与 tplHeadFingerprint 同契约；容量 256 超限全清） */
    private static $templateDepsFileMd5Memo = array();
    /** 片段缓存模板标识（引擎↔fragment-cache 插件内部契约，@internal——v1.16.0 全局态治理） */
    public static $fragmentTplFile = null;
    public static $fragmentTplFilePrev = null;
    /** outEval 的 parse error 捕获态（引擎↔parse_error 分支文件内部契约，@internal） */
    public static $evalError = null;

    // }}}

    // {{{ 路径处理辅助方法

    /**
     * 规范化路径（统一路径分隔符，内部使用）
     *
     * 将路径中的正斜杠和反斜杠统一为系统默认的分隔符
     * 注意：这是内部方法，与 public normalizePath() 不同（public 方法统一为正斜杠）
     *
     * @param string $path 原始路径
     * @return string 规范化后的路径（使用系统默认分隔符）
     * @access private
     * @static
     */
    private static function normalizePathInternal($path)
    {
        return preg_replace("/[\\\\\\/]+/", DIRECTORY_SEPARATOR, $path);
    }

    /**
     * 模板名校验（V2-13）：NUL 字节 / 超长
     *
     * 模板名可能来自路由参数，进入 `is_readable()`、`realpath()`、路径拼接等
     * 文件系统调用前必须拒绝非法字符——PHP 8 对含 NUL 的路径抛 ValueError
     * （未被既有 halt 契约捕获，表现为 500）。上限 4096 字节与常见文件系统一致。
     *
     * @param string $name 模板名
     * @return void 失败时 halt（不返回）
     * @access private
     * @static
     */
    private static function validateTemplateName($name)
    {
        if (!is_string($name)) {
            return; // 非字符串形态交由既有类型契约处理
        }
        if (strpos($name, "\0") !== false) {
            self::halt('模板名非法：不得包含 NUL 字节', true);
        }
        if (strlen($name) > 4096) {
            self::halt('模板名过长（超过 4096 字节长度上限）', true);
        }
    }

    /**
     * 给目录路径补齐尾部分隔符
     *
     * 保证拼接生成的缓存文件位于目录内部，而不是与目录名拼成同级文件名
     * （如配置 '/path/to/cache' 时，缓存应写入 '/path/to/cache/p.htm' 而非 '/path/to/cachep.htm'）。
     * 空字符串原样返回；已以分隔符结尾的路径原样返回。
     *
     * @param string $dir 目录路径
     * @return string 以目录分隔符结尾的路径（空字符串除外）
     * @access private
     * @static
     */
    private static function appendDirSeparator($dir)
    {
        if ('' === $dir) {
            return $dir;
        }
        $last = substr($dir, -1);
        if ('/' === $last || '\\' === $last) {
            return $dir;
        }
        return $dir . DIRECTORY_SEPARATOR;
    }

    /**
     * 规范化模板目录（F-01：核心与内置插件共用的同一约定）
     *
     * 统一分隔符并补齐尾部分隔符——历史实现 parse() 只对 tplDir 做
     * normalizePath（不补尾斜杠），extends 拼出 "<dir>parent.htm"、
     * include 拼出 "<dir>raw.php" 后误判越界；README 与文档示例正是
     * 无尾斜杠写法。空字符串原样返回（调用方按 cwd 语义处理）。
     *
     * @param string $tplDir 模板目录（原始值）
     * @return string 规范化后以目录分隔符结尾的路径（空字符串除外）
     * @access public（内置插件 template-inheritance 复用同一规范化）
     * @static
     */
    public static function normalizeTplDir($tplDir)
    {
        if (!is_string($tplDir) || '' === $tplDir) {
            return '';
        }
        return self::appendDirSeparator(self::normalizePath($tplDir));
    }

    /**
     * 校验模板文件真实路径是否位于模板目录内部（防模板名路径穿越）
     *
     * 模板名可能来自路由参数（如 ?page=about 拼接 $page . '.htm'），
     * 可能携带 ../ 等穿越分量。文件存在时取 realpath 与模板目录的 realpath 做边界比较。
     *
     * @param string $f 模板文件完整路径
     * @param string $tplDir 模板目录
     * @return bool true = 在模板目录内部（或文件不存在，存在性由调用方判断）；false = 越界
     * @access public（内置插件 template-inheritance 复用同一边界判定）
     * @static
     */
    public static function isTemplatePathInTplDir($f, $tplDir)
    {
        $realFile = realpath($f);
        if ($realFile === false) {
            return true; // 文件不存在：越界与否交由调用方既有的存在性分支处理
        }
        $realDir = realpath($tplDir);
        if ($realDir === false) {
            return false;
        }
        return self::isResolvedPathWithinBase($realFile, $realDir);
    }

    /**
     * 词法路径边界判定（不依赖文件存在）
     *
     * realpath 对"当前不存在、越界后才存在"的目标返回 false，仅靠 realpath
     * 会漏判（如 include ../../../../etc/hosts）。此处按路径分量消解 . 与
     * .. 后做前缀比较，作为静态参数的第二道边界。
     *
     * @param string $path 待判定路径
     * @param string $baseDir 边界目录
     * @return bool true = 词法上不越界（相对路径无法证明时返回 true，交由 realpath 复核）
     * @access private
     * @static
     */
    private static function isLexicalPathInBase($path, $baseDir)
    {
        $path = str_replace('\\', '/', (string)$path);
        $baseDir = str_replace('\\', '/', (string)$baseDir);
        // Windows 绝对路径（盘符 C:/... 与 UNC //server/...）支持——原
        // 「首字符非 / 即 return true」对 Windows 绝对路径是词法盲区
        //（CI run 2316 Windows runner：include C:\ 绝对穿越 PARSE_OK）。
        // 盘符/UNC 路径与 POSIX 绝对路径同样按分量判定
        $pathIsAbs = (bool)preg_match('#^([A-Za-z]:|/)#', $path);
        $baseIsAbs = (bool)preg_match('#^([A-Za-z]:|/)#', $baseDir);
        if (!$pathIsAbs || !$baseIsAbs) {
            return true; // 相对路径：无法证明，交由 realpath 复核
        }
        $baseSegs = array();
        foreach (explode('/', $baseDir) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($baseSegs);
                continue;
            }
            $baseSegs[] = $seg;
        }
        $pathSegs = array();
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                if (empty($pathSegs)) {
                    return false; // 越过文件系统根：必然越界
                }
                array_pop($pathSegs);
                continue;
            }
            $pathSegs[] = $seg;
        }
        if (count($pathSegs) < count($baseSegs)) {
            return false;
        }
        for ($i = 0; $i < count($baseSegs); $i++) {
            $pSeg = $pathSegs[$i];
            $bSeg = $baseSegs[$i];
            // 盘符段归一：Windows 盘符大小写不敏感（C: 与 c: 同盘）——
            // 其余分量保持大小写敏感（从严判定，宁拒绝不放过穿越）
            if (substr($pSeg, -1) === ':' && substr($bSeg, -1) === ':') {
                $pSeg = strtolower($pSeg);
                $bSeg = strtolower($bSeg);
            }
            if ($pSeg !== $bSeg) {
                return false;
            }
        }
        return true;
    }

    /**
     * 验证并解析路径（realpath + 规范化）
     *
     * 如果路径存在，返回 realpath 后的规范化路径（带目录分隔符）
     * 如果路径不存在且 required=true，抛出错误
     * 如果路径不存在且 required=false，返回规范化后的原始路径
     *
     * @param string $path 原始路径
     * @param string|null $errorMessage 错误消息（当路径不存在且 required=true 时使用）
     * @param bool $required 是否必须存在（默认 true）
     * @return string 规范化后的路径（如果存在则带目录分隔符）
     * @access private
     * @static
     */
    private static function validateAndResolvePath($path, $errorMessage = null, $required = true)
    {
        // 空值/非字符串不得进入 realpath：realpath('') 返回当前工作目录，
        // 会静默把缓存写进进程 CWD（可能是 webroot），且路径校验对 CWD 下的一切都放行
        if (!is_string($path) || '' === $path) {
            if ($required) {
                self::halt($errorMessage !== null ? $errorMessage : 'Path is not valid: not set', true);
            }
            return $path;
        }
        // V2-13：目录/缓存路径同样不得包含 NUL 字节或超长
        if (strpos($path, "\0") !== false) {
            self::halt('路径非法：不得包含 NUL 字节', true);
        }
        if (strlen($path) > 4096) {
            self::halt('路径过长（超过 4096 字节长度上限）', true);
        }
        $normalizedPath = self::normalizePathInternal($path);
        $resolvedPath = realpath($normalizedPath);

        if ($resolvedPath === false) {
            if ($required) {
                $errorMsg = $errorMessage ?: 'Path is not valid: ' . $path;
                self::halt($errorMsg, true);
            }
            // 目录尚不存在：向上逐级找到最近的已存在祖先目录再拼接剩余部分。
            // 处理 /var → /private 等符号链接形态与多层新目录——
            // 只锚一层父目录时（历史实现），符号链接根 + 多层新目录会返回未解析形态，
            // 与配置 base 的 realpath 形态不一致，前缀校验误判 halt
            $scan = dirname($normalizedPath);
            for ($i = 0; $i < 64 && $scan !== '/' && $scan !== '' && $scan !== '.' && $scan !== '\\'; $i++) {
                $parentReal = realpath($scan);
                if ($parentReal !== false) {
                    $rest = substr($normalizedPath, strlen($scan));
                    return rtrim($parentReal, '/\\') . '/' . ltrim($rest, '/\\');
                }
                $scan = dirname($scan);
            }
            return $normalizedPath;
        }

        return $resolvedPath . DIRECTORY_SEPARATOR;
    }

    /**
     * 校验模板目录是否位于已配置的 tplBaseDir 内（P0-1）
     *
     * outHTML/outEval 与 outCache 共用同一边界语义：模板目录必须位于
     * 模板根内（docs/security.md 的既有承诺）。tplBaseDir 未配置时返回
     * true（保持历史行为；outCache 仍强制要求 tplBaseDir）。
     * 判定逻辑与 validatePathInBase 一致（realpath + 分隔符前缀），
     * 但失败返回 false 而非 halt——outHTML/outEval 的失败契约是 false。
     *
     * @param string $tplDir 模板目录（已补尾部分隔符）
     * @return bool true = 在模板根内（或未配置模板根）；false = 越界
     * @access private
     * @static
     */
    private static function isTplDirWithinConfiguredBase($tplDir)
    {
        $siteConf = self::getSiteConf();
        $base = isset($siteConf['tplBaseDir']) && is_string($siteConf['tplBaseDir']) ? $siteConf['tplBaseDir'] : '';
        if ('' === $base) {
            // C3：未配置模板根的历史行为（fail-open）——outHTML/outEval 的
            // 边界校验被跳过（outCache 路径仍强制 tplBaseDir，行为差异见
            // security 文档）。保留兼容放行，但做一次性 error_log 提示缺口；
            // siteConf.tplRequireBaseDir=true 可在部署侧主动收紧为强制
            //（配置缺失直接拒绝渲染，与 outCache 契约对齐；默认强制与否后续版本另行评估）
            if (isset($siteConf['tplRequireBaseDir']) && $siteConf['tplRequireBaseDir'] === true) {
                return false;
            }
            // C3 迁移提醒（v1.15.0）：按天键控（date('Ymd')）——每天首条请求告警
            // 一次直至迁移完成（历史一次性形态易被日志滚动淹没）；alarmEmail
            // 配置的部署另发迁移提醒邮件（运维邮箱主动可见，独立于
            // sendAlarmEmail 的分级门控/签名频控——迁移提醒的频控单位是"天"）
            $warnDay = date('Ymd');
            if (self::$tplBaseDirOpenWarned !== $warnDay) {
                self::$tplBaseDirOpenWarned = $warnDay;
                @error_log('Zpte 安全提示（按天提醒）：siteConf.tplBaseDir 未配置，outHTML/outEval 的模板路径边界校验被跳过（fail-open）。'
                    . '建议配置 tplBaseDir，或设置 tplRequireBaseDir=true 强制校验。');
                $alarm = isset($siteConf['alarmEmail']) && is_string($siteConf['alarmEmail']) && $siteConf['alarmEmail'] !== '' ? $siteConf['alarmEmail'] : '';
                if ($alarm !== '' && function_exists('mail')) {
                    @mail($alarm, '[ZPTE] tplBaseDir 未配置——outHTML/outEval 边界校验跳过（迁移提醒）',
                        'siteConf.tplBaseDir 未配置：outHTML/outEval 的模板路径边界校验被跳过（fail-open）。\n'
                        . '迁移建议：\n'
                        . '  1. 配置 $GLOBALS[\'siteConf\'][\'tplBaseDir\']（推荐）\n'
                        . '  2. 或设置 tplRequireBaseDir=true 强制校验（fail-closed）\n'
                        . '本提醒每天发送一次，直至迁移完成。详见 docs/security.md「入口间的边界契约差异」。',
                        'Content-Type: text/plain; charset=UTF-8');
                }
            }
            return true;
        }
        if (!is_string($tplDir) || '' === $tplDir) {
            return false;
        }
        $base = self::validateAndResolvePath($base, null, false);
        $base = self::normalizePathInternal($base);
        $dir = self::validateAndResolvePath($tplDir, null, false);
        $dir = self::normalizePathInternal($dir);
        // 模板根是文件系统根（如 tplDir=/tmp 时 dirname 得 "/"）：
        // 一切目录都在根内——rtrim('/', '/\\') 得空串，realpath('') 会
        // 错误锚定到进程 CWD（与 validatePathInBase 的空 base 短路语义一致）
        if (rtrim($base, '/\\') === '') {
            return true;
        }
        $realBase = realpath(rtrim($base, '/\\'));
        $realDir = realpath(rtrim($dir, '/\\'));
        if ($realBase === false || $realDir === false) {
            return false;
        }
        $realBase = rtrim($realBase, '/\\');
        return self::isResolvedPathWithinBase($realDir, $realBase);
    }

    /**
     * 验证路径是否在基础目录内
     *
     * 检查给定路径是否在指定的基础目录内（安全验证）
     *
     * @param string $path 要验证的路径
     * @param string $baseDir 基础目录路径
     * @param string $errorMessage 错误消息
     * @return void
     * @throws void 如果路径不在基础目录内，调用 halt() 抛出错误
     * @access private
     * @static
     */
    private static function validatePathInBase($path, $baseDir, $errorMessage)
    {
        if (empty($path) || empty($baseDir)) {
            self::halt($errorMessage, true);
        }

        $resolvedPath = realpath($path);
        if ($resolvedPath === false) {
            self::halt($errorMessage, true);
        }

        // 边界判定：$path 等于 base（去尾分隔符）或位于 base 内部（"base + 目录分隔符"前缀）。
        // 历史 stripos 包含判定有两缺陷：① 允许 base 字符串出现在路径中段被构造绕过；
        // ② realpath 令 $path 丢失尾分隔符而 base 带之，导致 tplDir == tplBaseDir 被误判 halt。
        // （A2：双分支比较统一走 isResolvedPathWithinBase；base 用原文——
        // 与 isCachePathSafe 的 realpath(base) 语义差异是历史行为，保持不变）
        if (!self::isResolvedPathWithinBase($resolvedPath, rtrim($baseDir, '/\\'))) {
            self::halt($errorMessage, true);
        }
    }

    // }}}

    // {{{ 模板测试处理系统

    /**
     * is 测试类型清单（单一来源——守卫/链式/组合/单格式注册全部从此拼接，
     * 新增类型只改这一处；v1.12.0 由 4 类型扩到 9 类型，v1.13.0 扩到 11 类型）
     *
     * @return array 类型名列表
     * @access private
     * @static
     */
    private static function testTypeNames()
    {
        return array('empty', 'null', 'array', 'object', 'int', 'string', 'bool', 'float', 'numeric', 'callable', 'scalar');
    }

    /**
     * is 测试类型的正则枚举片段（testTypeNames 的 implode 形态）
     *
     * @return string 如 'empty|null|array|object|int|string|bool|float|numeric'
     * @access private
     * @static
     */
    private static function testTypePattern()
    {
        return implode('|', self::testTypeNames());
    }

    // }}}

    /**
     * 规范化路径格式（统一为正斜杠）
     *
     * 将路径中的反斜杠统一为正斜杠，并合并多个连续的正斜杠为单个正斜杠。
     * 用于模板路径和缓存路径的规范化，确保路径格式一致。
     *
     * @param string $path 路径字符串
     * @return string 规范化后的路径（统一为正斜杠）
     *
     * @example
     * $path = Zpte::normalizePath('path\\to//dir\\subdir');
     * // 结果: 'path/to/dir/subdir'
     */
    public static function normalizePath($path)
    {
        $path = str_replace("\\", "/", $path);
        $path = preg_replace("/[\\/]+/", "/", $path);
        return $path;
    }

    /**
     * 调整目录路径格式
     *
     * 统一路径分隔符，处理路径中的冗余分隔符。
     * 将混合的 / 和 \ 统一为系统默认的分隔符。
     *
     * @param string $dir 目录路径
     * @return string 调整后的目录路径
     *
     * @example
     * $path = Zpte::adjustDir('path/to//dir\\subdir');
     * // 结果: 'path/to/dir/subdir' (Unix) 或 'path\to\dir\subdir' (Windows)
     */
    public static function adjustDir($dir)
    {
        #$dir = preg_replace("/[\\/\\\\]+/", DIRECTORY_SEPARATOR, $dir);
        $dir = preg_replace('/[\/\\\]+/', DIRECTORY_SEPARATOR, $dir);
        $dir = str_replace(array(
            '/./../',
            '/.././'
        ), '/../', $dir);
        return $dir;
    }

    /**
     * 创建目录（支持递归，带进程内存在性 memo）
     *
     * 基于 PHP 5+ 原生 mkdir() 递归创建；已确认存在的目录命中 memo 直接返回 true。
     * 并发冷启动下若目录已被其他进程创建（is_dir 复核通过），同样返回 true。
     *
     * @param string $pathname 要创建的目录路径
     * @param int $mode 目录权限（默认 0755）
     * @param bool|null $recursive 是否递归创建（默认 null，等同 false）
     * @param resource|null $context 流上下文（可选）
     * @return bool 成功返回 true，失败返回 false
     *
     * @example
     * // 创建单层目录
     * Zpte::mkdir('/path/to/dir', 0755);
     *
     * // 递归创建多层目录
     * Zpte::mkdir('/path/to/deep/nested/dir', 0755, true);
     */
    public static function mkdir($pathname, $mode = 0755, $recursive = null, $context = null)
    {
        // 进程内目录存在性 memo（热路径首次确认后跳过 file_exists/递归
        // 检查的 4-5 次 stat/调用——渲染热路径实测 36µs 中此链占大头）。
        // 失效自愈：目录被外部删除（清缓存/部署窗口）时，
        // buildCacheArtifactPath 的 is_dir 复检会重置 self::$dirExistMemo
        // 并重建目录树（15173d2 曾因 memo 跨外部删除失效导致
        // "is not a valid cache path" halt——本机制为其回归锁）。
        if (isset(self::$dirExistMemo[$pathname])) {
            return true;
        }
        if (file_exists($pathname)) {
            self::$dirExistMemo[$pathname] = true;
            return true;
        }
        $pathname = Zpte::adjustDir($pathname);
        // v1.14.0：@ 抑制 + 结果复核——并发冷启动时多进程同时 mkdir
        // 会有一个收到 "File exists" 警告（旧实现无 @ 会打进页面）。
        // 并发递归 mkdir 加固（CI PHP 7.4 CompileLockTest 实证）：
        // 多进程同时自顶向下建多级目录时，中间层被他人抢先创建（EEXIST）会使
        // 原生递归 mkdir 提前中止返回 false；且带尾斜杠路径的 is_dir 负缓存会
        // 让紧随的复核持续误判不存在。清路径 stat 缓存 + 2ms 短退避有限重试（3 次），
        // 待先到进程补齐中间层后即可完成创建（300 轮 × 8 worker 压测零失败）。
        $m = false;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            if ($attempt > 0) {
                usleep(2000);
            }
            clearstatcache(true, $pathname);
            $m = (null != $context ? @mkdir($pathname, $mode, $recursive, $context) : ($recursive ? @mkdir($pathname, $mode, $recursive) : (null != $mode ? @mkdir($pathname, $mode) : @mkdir($pathname))));
            clearstatcache(true, $pathname);
            if ($m || is_dir($pathname)) {
                break;
            }
        }
        if (!$m && !is_dir($pathname)) {
            return false;
        }
        self::$dirExistMemo[$pathname] = true;
        @chmod($pathname, $mode);
        return true;
    }

    /**
     * 规范化路径：处理路径中的 . 和 .. 符号
     *
     * 将类似 "/a/b/c/d/.././e/f" 的路径整理为 "a/b/c/e/f"。
     * 处理路径中的相对路径符号（. 和 ..），生成绝对路径。
     * 支持 Windows 和 Unix 路径格式。
     *
     * @param string $path 原始路径
     * @return string 规范化后的路径
     *
     * @example
     * $path = Zpte::adjustPath('/a/b/c/d/.././e/f');
     * // 结果: '/a/b/c/e/f'
     *
     * $path = Zpte::adjustPath('C:\\a\\b\\c\\..\\d');
     * // 结果: 'C:\a\b\d' (Windows)
     */
    public static function adjustPath($path)
    {
        $b = explode(DIRECTORY_SEPARATOR, Zpte::adjustDir($path));
        $c = array();
        if (substr($b[0], -1) == ':') {
            for ($i = 0; $i < sizeof($b); $i++) {
                $v = $b[$i];
                if ($i > 1 && $v == '.') {
                    continue;
                } elseif ($i > 1 && $v == '..' && sizeof($c) > 1) {
                    array_pop($c);
                } else {
                    $c[] = $v;
                }
            }
        } elseif ($b[0] == '') {
            $b[1] = DIRECTORY_SEPARATOR . $b[1];
            for ($i = 1; $i < sizeof($b); $i++) {
                $v = $b[$i];
                if ($i > 1 && $v == '.') {
                    continue;
                } elseif ($i > 1 && $v == '..' && sizeof($c) > 1) {
                    array_pop($c);
                } else {
                    $c[] = $v;
                }
            }
        } else {
            for ($i = 0; $i < sizeof($b); $i++) {
                $v = $b[$i];
                if ($i > 0 && $v == '.') {
                    continue;
                } elseif ($i > 0 && $v == '..' && sizeof($c) > 0) {
                    array_pop($c);
                } else {
                    $c[] = $v;
                }
            }
        }
        $d = join(DIRECTORY_SEPARATOR, $c);
        return $d;
    }

    /**
     * 发送告警邮件
     *
     * 当模板引擎遇到严重错误时，发送告警邮件通知管理员。
     * 需要系统中有 send_mail() 函数可用。
     * 根据 $GLOBALS['ON_PRODUCT'] 设置不同的告警级别和收件人。
     *
     * @param string $msg 错误信息
     * @return void
     *
     * @example
     * // 通常在 halt() 方法中调用
     * Zpte::sendAlarmEmail('模板编译失败: ' . $error);
     */
    public static function sendAlarmEmail($msg, $level = E_USER_ERROR)
    {
        // 分级门控：仅严重错误发邮件（E_ERROR/E_USER_ERROR/E_PARSE 及 halt 的显式调用），
        // notice/warning 级别只记日志不发邮件（防高频告警邮件轰炸）
        if (!(($level & (E_ERROR | E_USER_ERROR | E_PARSE)) !== 0)) {
            return;
        }
        // 频控去重（v1.10.0）：同一错误签名在窗口期内只发一封——批量升级/坏模板
        // 场景下同一模板每请求 503 + 每请求一封邮件会轰炸告警通道。
        // 窗口 siteConf.alarmEmailThrottle（秒，默认 300；0 = 关闭频控）。
        // 签名取消息正文 md5（不含时间戳/回溯——同一错误的重复触发签名稳定）。
        $siteConf = self::getSiteConf();
        $throttle = isset($siteConf['alarmEmailThrottle']) ? (int)$siteConf['alarmEmailThrottle'] : 300;
        if ($throttle > 0) {
            $signature = md5($msg);
            $now = time();
            if (self::$lastAlarmSignature === $signature && ($now - self::$lastAlarmTime) < $throttle) {
                return; // 窗口期内同签名告警：静默去重（本地日志仍由调用方记录）
            }
            self::$lastAlarmSignature = $signature;
            self::$lastAlarmTime = $now;
        }
        if (function_exists('send_mail')) {
            $title = '<title>[Sev-2]Template Engine Error</title>';
            $alarm_email = 'alarm2@example.com';
            if (self::onProduct()) {
                $title = '<title>[Sev-1]Template Engine Error</title>';
                $alarm_email = 'alarm1@example.com';
            }
            $msg = $title . $msg;
            $timezone = date_default_timezone_get();
            $msg .= "<hr><p>Timezone: {$timezone}, Time: " . date("Y-m-d H:i:s") . "</p><hr>";
            if (file_exists('/var/job/hostname.conf')) {
                $msg .= file_get_contents('/var/job/hostname.conf');
            }
            if (self::serverHost() !== '') {
                $msg .= "<br>" . self::serverHost();
            }

            $msg .= "<br>" . print_r(debug_backtrace(), true);

            // NOTICE_EMAIL 为可选配置：未定义常量在 PHP 8+ 是致命 Error，
            // 历史实现导致"一触发模板告警站点直接 500"
            $cc = defined('NOTICE_EMAIL') ? NOTICE_EMAIL : '';
            @send_mail($alarm_email, $msg, '', $cc, 'SYSTEM', '');
        }
    }

    /**
     * 将 PHP 错误类型常量转换为可读的字符串
     *
     * 将 PHP 错误类型常量（如 E_ERROR, E_WARNING）转换为对应的字符串名称。
     * 用于错误日志和调试信息显示。
     *
     * @param int $type PHP 错误类型常量（如 E_ERROR, E_WARNING, E_NOTICE 等）
     * @return string 错误类型名称（如 'E_ERROR', 'E_WARNING'）
     *
     * @example
     * $errorType = Zpte::friendlyErrorType(E_ERROR);
     * // 结果: 'E_ERROR'
     *
     * $errorType = Zpte::friendlyErrorType(E_WARNING);
     * // 结果: 'E_WARNING'
     */
    public static function friendlyErrorType($type)
    {
        switch ($type) {
            case E_ERROR: // 1 //
                return 'E_ERROR';
            case E_WARNING: // 2 //
                return 'E_WARNING';
            case E_PARSE: // 4 //
                return 'E_PARSE';
            case E_NOTICE: // 8 //
                return 'E_NOTICE';
            case E_CORE_ERROR: // 16 //
                return 'E_CORE_ERROR';
            case E_CORE_WARNING: // 32 //
                return 'E_CORE_WARNING';
            case E_COMPILE_ERROR: // 64 //
                return 'E_COMPILE_ERROR';
            case E_COMPILE_WARNING: // 128 //
                return 'E_COMPILE_WARNING';
            case E_USER_ERROR: // 256 //
                return 'E_USER_ERROR';
            case E_USER_WARNING: // 512 //
                return 'E_USER_WARNING';
            case E_USER_NOTICE: // 1024 //
                return 'E_USER_NOTICE';
            case E_RECOVERABLE_ERROR: // 4096 //
                return 'E_RECOVERABLE_ERROR';
            case E_DEPRECATED: // 8192 //
                return 'E_DEPRECATED';
            case E_USER_DEPRECATED: // 16384 //
                return 'E_USER_DEPRECATED';
            case E_ALL: // 32767 //
                return 'E_ALL';
        }
        return "";
    }

    /**
     * 追加错误日志（带大小上限与单代轮转）
     *
     * D4：历史实现的 zte_error_handler 对每条告警无上限追加同一个日志文件，
     * 单日可增长到数百 MB。这里在写入前检查容量，超过上限时把现有日志
     * 轮转为 `<文件名>.1`（只保留一代），再从头写入；所有 IO 失败静默，
     * 绝不因写日志失败引发二次错误。
     *
     * @param string $filename 日志文件路径
     * @param string $data 待追加内容
     * @param int $limit 单文件大小上限（字节，默认 10MB）
     * @return bool 是否写入成功
     */
    public static function appendErrorLog($filename, $data, $limit = 10485760)
    {
        // 大小检查失败（文件不存在/无权限）时直接尝试追加
        $size = @filesize($filename);
        if ($size !== false && $size + strlen($data) > $limit) {
            $rotated = $filename . '.1';
            // Windows 下 rename 不能覆盖已存在文件，先删旧档
            if (DIRECTORY_SEPARATOR === '\\') {
                @unlink($rotated);
            }
            @rename($filename, $rotated);
        }
        return false !== @file_put_contents($filename, $data, FILE_APPEND | LOCK_EX);
    }

    // {{{ 插件系统方法

    /**
     * 注册自定义指令解析器
     *
     * 允许用户注册自定义指令，用于扩展模板语法。
     * 指令可以是块级语法（如 <!--{custom-loop $items}-->...<!--{/custom-loop}-->）
     * 或单行语法（如 <!--{custom-command $param}-->）。
     *
     * @param string $name 指令名称（如 'custom-loop'），不能与内置指令冲突
     * @param callable $handler 解析器函数，接收以下参数：
     *   - $content: 指令内容（对于块级语法，这是开始和结束标签之间的内容）
     *   - $params: 指令参数（开始标签中的参数部分）
     *   - $context: 上下文信息数组，包含 'tplDir'、'cacheDir' 和 'EOB'
     * @param string $position 执行位置：'before'（核心功能之前）或 'after'（核心功能之后），默认为 'after'
     * @return void
     *
     * @example
     * // 注册一个自定义循环指令（在核心功能之后执行）
     * Zpte::registerDirective('custom-loop', function($content, $params, $context) {
     *     // $params 是 "<!--{custom-loop $items}-->" 中的 "$items"
     *     // $content 是开始和结束标签之间的内容
     *     $EOB = $context['EOB'];
     *     return "\r\n$EOB;\r\nforeach($params as \$item) { echo <<<$EOB\r\n$content\r\n$EOB;\r\n} echo <<<$EOB\r\n";
     * });
     *
     * // 注册一个预处理指令（在核心功能之前执行）
     * Zpte::registerDirective('pre-process', function($content, $params, $context) {
     *     return "<?php pre_process($params); ?>";
     * }, 'before');
     */
    public static function registerDirective($name, callable $handler, $position = 'after', $options = array())
    {
        if (!is_string($name) || empty($name)) {
            trigger_error('Plugin directive name must be a non-empty string', E_USER_WARNING);
            return;
        }

        if (!in_array($position, ['before', 'after'])) {
            trigger_error('Plugin position must be "before" or "after"', E_USER_WARNING);
            $position = 'after'; // 默认值
        }

        // 破坏性变更提示（v1.16.0）：v1.15.0 发布的契约 v2 实验机制
        // （contract=2：handler 第一参收分段数组）已移除——检测到
        // contract 选项即显式告警，防老插件 handler 静默收到字符串
        // 而非分段数组（fail-noisy 优于静默行为变更）
        if (isset($options['contract'])) {
            trigger_error("Plugin option 'contract' was removed in v1.16.0 (contract v2 experimental mechanism retired); the handler now receives string content (contract v1)", E_USER_WARNING);
        }

        // 内置名冲突防护：插件指令若与内置指令同名，会在核心阶段被结构扫描/编译
        // 接管（插件处理器永不执行）——拒绝注册并告警，防潜伏期误配
        $reserved = array(
            'if', 'elseif', 'else', '/if', 'loop', 'loop-else', '/loop',
            'foreach', 'foreach-else', '/foreach', 'for', 'for-else', '/for',
            'switch', 'case', 'default', 'break-case', 'break-default', '/switch',
            'php', '/php', 'literal', '/literal', 'set', 'template',
            'include', 'include_once', 'break', 'continue',
            'autoescape', '/autoescape', 'trans',
        );
        if (in_array(strtolower($name), $reserved, true)) {
            trigger_error("Plugin directive name '{$name}' conflicts with a built-in directive and was rejected", E_USER_WARNING);
            return;
        }

        $key = $position === 'before' ? 'directives_before' : 'directives_after';

        // 防重复注册：如果插件已注册，则跳过（先到先得）——
        // B-15：跳过不再静默，trigger_error 提示（加载顺序决定语义必须可见）
        if (isset(self::$plugins[$key][$name])) {
            trigger_error("Plugin directive '{$name}' ({$position}) is already registered; duplicate registration ignored (first registration wins)", E_USER_WARNING);
            return;
        }

        self::$plugins[$key][$name] = $handler;

        // 弃用标记（ZPTE 错误体系批）：options['deprecated'] = array('since' => 'x.y',
        // 'use' => '替代指令/写法', 'message' => '补充说明')——指令在编译被使用时
        // 触发 E_USER_DEPRECATED 并计入 getDeprecations()（业界通行弃用通知）。
        // L15 复核修复：meta 写入移到所有校验通过、handler 真正落表之后
        // （原在校验前写入——被保留名/重复注册拒绝的注册仍残留 meta）
        if (isset($options['deprecated']) && is_array($options['deprecated'])) {
            self::$plugins['directives_meta'][strtolower($name)] = $options['deprecated'];
        }
    }

    /**
     * 注册自定义函数（用于 { } 语法）
     *
     * 允许用户注册自定义函数，用于扩展变量输出语法。
     * 注意：由于已有 {echo} 语法，此功能为可选。
     * 如果实现，可以将 {$var|upper} 转换为 {echo strtoupper($var)}。
     *
     * @param string $name 函数名称（如 'upper'），不能与内置函数冲突
     * @param callable $handler 处理函数，接收以下参数：
     *   - $value: 变量值表达式（如 '$var'）
     *   - $params: 函数参数（如果有）
     * @param string $position 执行位置：'before'（核心功能之前）或 'after'（核心功能之后），默认为 'after'
     * @return void
     *
     * @example
     * // 注册一个 upper 过滤器（在核心功能之后执行）
     * Zpte::registerFunction('upper', function($value, $params = '') {
     *     return "strtoupper($value)";
     * });
     * // 使用：{$var|upper} 会被解析为 {echo strtoupper($var)}
     *
     * @note 此功能尚未完全实现，当前版本建议使用 {echo} 语法
     */
    public static function registerFunction($name, callable $handler, $position = 'after', $options = array())
    {
        if (!is_string($name) || empty($name)) {
            trigger_error('Plugin function name must be a non-empty string', E_USER_WARNING);
            return;
        }

        if (!in_array($position, ['before', 'after'])) {
            trigger_error('Plugin position must be "before" or "after"', E_USER_WARNING);
            $position = 'after'; // 默认值
        }

        $key = $position === 'before' ? 'functions_before' : 'functions_after';

        // 防重复注册：如果插件已注册，则跳过（先到先得）——
        // B-15：跳过不再静默，trigger_error 提示（加载顺序决定语义必须可见）
        if (isset(self::$plugins[$key][$name])) {
            trigger_error("Plugin function '{$name}' ({$position}) is already registered; duplicate registration ignored (first registration wins)", E_USER_WARNING);
            return;
        }

        self::$plugins[$key][$name] = $handler;

        // 弃用标记（同 registerDirective）
        if (isset($options['deprecated']) && is_array($options['deprecated'])) {
            self::$plugins['functions_meta'][strtolower($name)] = $options['deprecated'];
        }
    }

    /**
     * 设置是否启用指令结构验证
     *
     * 默认启用验证，可以在生产环境中关闭以提高性能。
     * 建议在开发环境中启用，在生产环境中关闭（如果模板已经稳定）。
     *
     * @param bool $enable 是否启用验证，true 启用，false 禁用
     * @return void
     *
     * @example
     * // 禁用验证（生产环境）
     * Zpte::setValidationEnabled(false);
     *
     * // 启用验证（开发环境）
     * Zpte::setValidationEnabled(true);
     */
    public static function setValidationEnabled($enable)
    {
        self::$enableValidation = (bool)$enable;
    }

    /**
     * 获取是否启用指令结构验证
     *
     * @return bool 是否启用验证
     */
    public static function isValidationEnabled()
    {
        return self::$enableValidation;
    }

    /**
     * 注册插件验证回调
     *
     * 允许插件注册验证逻辑，在插件处理之前执行。
     * 验证回调接收模板内容作为参数，如果验证失败，应调用 halt() 终止执行。
     *
     * @param callable $validator 验证回调函数，接收模板内容作为参数
     * @return void
     *
     * @example
     * // 注册验证回调
     * Zpte::registerValidator(function($template) {
     *     // 验证逻辑，如果验证失败，调用 halt() 终止执行
     *     if (strpos($template, 'invalid') !== false) {
     *         Zpte::halt("验证失败", true);
     *     }
     * });
     */
    /**
     * 获取已注册的指令插件列表（扩展协议内省，v1.11.0）
     *
     * @return array array('before' => array(名称 => handler), 'after' => array(...))
     * @access public
     * @static
     */
    public static function getRegisteredDirectives()
    {
        return array(
            'before' => self::$plugins['directives_before'],
            'after' => self::$plugins['directives_after'],
        );
    }

    /**
     * 获取已注册的函数/过滤器插件列表（扩展协议内省，v1.11.0）
     *
     * @return array array('before' => array(名称 => handler), 'after' => array(...))
     * @access public
     * @static
     */
    public static function getRegisteredFunctions()
    {
        return array(
            'before' => self::$plugins['functions_before'],
            'after' => self::$plugins['functions_after'],
        );
    }

    /**
     * 获取已注册的校验器列表（扩展协议内省，v1.11.0）
     *
     * @return array 校验器 callable 列表
     * @access public
     * @static
     */
    public static function getRegisteredValidators()
    {
        return self::$plugins['validators'];
    }

    public static function registerValidator(callable $validator)
    {
        // 确保 validators 数组存在
        if (!isset(self::$plugins['validators'])) {
            self::$plugins['validators'] = [];
        }

        // 防重复注册（简单检查，基于函数对象比较）
        foreach (self::$plugins['validators'] as $existing) {
            if ($existing === $validator) {
                return; // 已注册，跳过
            }
        }
        self::$plugins['validators'][] = $validator;
    }

    /**
     * 三态词法：static / directive / output token 流（解析现代化 2b）
     *
     * 三种 token：
     *   - static：静态文本段。模板注释（<!--{* ... *}-->）在词法层透明剥离
     *     （复刻阶段 3 先剥离语义），相邻静态不被注释劈开
     *   - directive：指令标签（名字统一小写、标签体、偏移、模板行号）；
     *     php 块体原始捕获（内部语法不 token 化，与旧流水线 (.*?) 语义一致）
     *   - output：输出语法 var/pipe/time/now/date/echo/const/lang——分类
     *     优先级与大小写语义同旧流水线阶段 8/9（time/now/date/echo 不分
     *     大小写，CONSTANT 仅大写，{$var} 不含管道、管道形态单独分类）；
     *     另有前缀探测形态 func/func_unclosed（{| 函数输出}，v1.19.0）与
     *     icu/icu_unclosed（ICU 复数/选择块）——平衡扫描取完整体
     *
     * 输出形态用 \G 锚定正则在候选位置直接判定，全程 O(n)。
     * 未闭合指令标签/注释的 halt 诊断与 2a 行为逐字一致。
     *
     * @param string $s 模板内容
     * @return array token 列表
     * @access private
     * @static
     */
    private static function lexTokenStreamGen($s, &$diagnostics = null)
    {
        $collecting = $diagnostics !== null;
        $left = ZPTE_DELIMITER_LOGIC_LEFT;
        $right = ZPTE_DELIMITER_LOGIC_RIGHT;
        $vLeft = ZPTE_DELIMITER_VAR_LEFT;
        $leftLen = strlen($left);
        $rightLen = strlen($right);

        $len = strlen($s);
        $scan = 0;          // 扫描指针（已判定区域之后）
        $staticStart = 0;   // 待刷新静态段的起点
        $staticLine = 1;    // 静态段起点所在行
        $line = 1;          // 当前扫描位置的行号
        $linePos = 0;       // 换行已结算到的位置（增量计数，避免每轮回扫前缀）
        $cuts = array();    // 待剥离区间（模板注释），flush 时从静态文本剔除
        $lNext = -1;        // 缓存的下一处逻辑标签位置（-1 未计算 / false 其后没有）
        $vNext = -1;        // 缓存的下一处花括号位置（同上）
        $hasCr = (strpos($s, "\r") !== false); // M20：纯 LF 模板走单扫描快路径

        while ($scan < $len) {
            // D1：候选位置随扫描指针前进，只对已经越过的缓存重新计算；
            // false 结果永久记忆（文末之后再无候选），整体退化为单遍 O(n)
            if ($lNext === -1 || ($lNext !== false && $lNext < $scan)) {
                $lNext = strpos($s, $left, $scan);
            }
            if ($vNext === -1 || ($vNext !== false && $vNext < $scan)) {
                $vNext = strpos($s, $vLeft, $scan);
            }
            $lPos = $lNext;
            $vPos = $vNext;
            if ($lPos === false && $vPos === false) {
                break;
            }
            // —— 候选归属消歧（定界符任意组合支持，v1.14.x）——
            // 三种形态：
            //   同位（LOGIC_LEFT === VAR_LEFT 或互为前缀，lPos === vPos）：
            //     输出形态优先探测——{$v}/{time}/{CONST}/{|函数} 等识别成功 → 输出 token；
            //     全部不匹配 → LOGIC（{if $x} 走逻辑、CSS {color:red} 走文本）
            //   包含（LOGIC_LEFT 以 VAR_LEFT 结尾，vPos 嵌在 LOGIC_LEFT 内部，如
            //     [[{ 含 {、<!--{ 含 {）：LOGIC 先试——完整配对 + 已知指令名才
            //     成立；body 首词非指令名且输出形态识别成功 → 回退按 VAR 处理
            //   分离（互不重叠）：纯位置判定（原有语义，lPos 更靠前即 LOGIC）
            $preClassified = null; // 同位形态已完成的输出分类（避免二次正则）
            $varFallbackPos = false; // 包含形态回退 VAR 的候选位置
            $useLogic = false;
            if ($lPos !== false && $lPos === $vPos) {
                // 同位形态：输出形态优先
                $preClassified = self::classifyOutputAt($s, $vPos);
                if ($preClassified === null) {
                    $useLogic = true;
                    $varFallbackPos = $vPos; // 未闭合 + 非指令名 body → 静态文本兜底
                }
            } elseif ($lPos !== false && $vPos !== false
                && $vPos > $lPos && $vPos < $lPos + $leftLen
                && self::delimiterShapeAmbiguous()
            ) {
                // 包含形态：LOGIC 先试，失败时回退 VAR（消歧兜底）
                $useLogic = true;
                $varFallbackPos = $vPos;
            } else {
                // 分离形态：指令标签起点总是早于其内部的花括号，取更靠前候选
                //（vPos < lPos 或 lPos 之后无 VAR 候选嵌套 → 原有判定语义）
                $useLogic = ($lPos !== false && ($vPos === false || $lPos < $vPos));
            }

            if ($useLogic) {
                // 静态段行号预结算（未闭合诊断也要用到标签处的最新行号）
                // D2：只结算 [$linePos, $lPos) 的新增区间，连续注释不再反复回扫
                if ($lPos > $linePos) {
                    $line += self::lineDelta($s, $linePos, $lPos, $hasCr);
                    $linePos = $lPos;
                }
                $bodyStart = $lPos + $leftLen;
                $end = strpos($s, $right, $bodyStart);
                if ($end === false) {
                    // 消歧形态（同位/包含）兜底：未闭合候选若不是已知指令——按
                    // 静态文本继续（同位形态下未配平的 CSS/JS 花括号是文本而非
                    // 缺失标签）；已知指令名（if/include 等笔误）仍按未闭合错误
                    // 处理给出明确诊断；'*'（未闭合注释）与 '/'（未闭合闭合标签）
                    // 亦不兜底——默认组合行为不变
                    $rawBodyToEof = substr($s, $bodyStart);
                    if ($varFallbackPos !== false && !self::unclosedCandidateIsDirective($rawBodyToEof)) {
                        $lNext = strpos($s, $left, $lPos + 1);
                        // 同位形态跳过 1 个字符（VAR 候选起点即该位置，与普通
                        // 非输出花括号同语义）；包含形态跳过整个 LOGIC 左定界符
                        $scan = ($lPos === $vPos) ? $lPos + 1 : $lPos + $leftLen;
                        continue;
                    }
                    if (self::$enableValidation) {
                        if ($collecting) {
                            $diagnostics[] = "模板语法错误：第 {$line} 行存在未闭合的指令标签";
                            yield array('type' => 'static', 'text' => self::buildStaticText($s, $staticStart, $len, $cuts), 'line' => $staticLine);
                            return;
                        }
                        if (self::$lexDeferError) {
                            // P3 物化模式：不即时 halt——产 lex_error token，
                            // 编译主循环按 token 顺序处理（L1 诊断顺序保持）
                            yield array('type' => 'lex_error', 'message' => "模板语法错误：第 {$line} 行存在未闭合的指令标签（'" . $left . "' 后未找到 '" . $right . "'）", 'line' => $line);
                            return;
                        }
                        self::halt("模板语法错误：第 {$line} 行存在未闭合的指令标签（'" . $left . "' 后未找到 '" . $right . "'）", true);
                    }
                    // 验证关闭：与旧正则流水线同语义——残缺标签连同余文按字面渲染
                    yield array('type' => 'static', 'text' => self::buildStaticText($s, $staticStart, $len, $cuts), 'line' => $staticLine);
                    return;
                }
                $body = trim(substr($s, $bodyStart, $end - $bodyStart));
                // 空白控制修饰符（v1.12.0）：<!--{- 修剪标签前空白、-}--> 修剪
                // 标签后空白（主流引擎 {%- -%} 能力的定界符适配版）——指令体两端紧邻
                // 定界符的 '-' 剥离为修剪标记（表达式以 '-' 结尾本身是语法错误，
                // 无歧义）；输出语法 {...} 不支持（与减法歧义）
                // F-03：指令体以 '--' 结尾时是自减运算符（for 增量 $i-- 是最常见
                // 写法），不得当作右修剪标记吞掉——仅单个尾随 '-' 才剥离
                $leftTrim = false;
                $rightTrim = false;
                if ($body !== '' && $body[0] === '-') {
                    $leftTrim = true;
                    $body = substr($body, 1);
                }
                if ($body !== '' && substr($body, -1) === '-' && substr($body, -2) !== '--') {
                    $rightTrim = true;
                    $body = substr($body, 0, -1);
                }
                $body = trim($body);
                $tagName = '';
                if ($body !== '' && preg_match('/^\S+/', $body, $nm)) {
                    // 指令名与流水线同语义（/si 大小写不敏感）：统一小写
                    $tagName = strtolower($nm[0]);
                }
                $afterTag = $end + $rightLen;
                if ($body !== '' && $body[0] === '*') {
                    // 模板注释：透明剥离（与阶段 3 剥离语义一致）——记为切口，
                    // flush 时从静态文本剔除，相邻静态合并为一段。
                    // 闭合序列 '*' + LOGIC 右定界符（历史硬编码 '*}-->'，定界符
                    // 任意组合下必须跟随 LOGIC_RIGHT 常量，如 [[{* ... *}]]）
                    $commentCloser = '*' . $right;
                    $commentEnd = strpos($s, $commentCloser, $bodyStart);
                    if ($commentEnd === false) {
                        if (self::$enableValidation) {
                            if ($collecting) {
                                $diagnostics[] = "模板语法错误：第 {$line} 行的模板注释未闭合";
                                yield array('type' => 'static', 'text' => self::buildStaticText($s, $staticStart, $len, $cuts), 'line' => $staticLine);
                                return;
                            }
                            if (self::$lexDeferError) {
                                // P3 物化模式：同未闭合指令标签——lex_error
                                // token 延迟到编译主循环按序处理
                                yield array('type' => 'lex_error', 'message' => "模板语法错误：第 {$line} 行的模板注释未闭合（'" . $left . "*' 后未找到 '" . $commentCloser . "'）", 'line' => $line);
                                return;
                            }
                            self::halt("模板语法错误：第 {$line} 行的模板注释未闭合（'" . $left . "*' 后未找到 '" . $commentCloser . "'）", true);
                        }
                        // 验证关闭：注释头连同余文按字面渲染（旧正则不匹配 → 字面）
                        yield array('type' => 'static', 'text' => self::buildStaticText($s, $staticStart, $len, $cuts), 'line' => $staticLine);
                        return;
                    }
                    $afterTag = $commentEnd + strlen($commentCloser);
                    $cuts[] = array($lPos, $afterTag - $lPos);
                    // D2：注释分支同步推进换行结算位置——历史实现只推进 $scan，
                    // 下一轮从冻结的 $staticStart 重数整段前缀（连续注释 O(n²)）
                    if ($afterTag > $linePos) {
                        $line += self::lineDelta($s, $linePos, $afterTag, $hasCr);
                        $linePos = $afterTag;
                    }
                    $scan = $afterTag;
                    continue;
                }
                // 真指令：刷新其前静态段（行号已预结算，这里只出 token）。
                // D2：文本延迟到此构建——注释分支不产出静态 token，
                // 提前构建会让每个注释都把全部已累积切口重放一遍（O(n²)）
                // ——消歧形态兜底判定（varFallbackPos 非 false 时）：
                //   a) VAR 输出形态识别成功 → 该位置按 VAR 处理、LOGIC 开标签
                //      按文本（[[{$v}]] → [[ + 输出 + ]]；<!--{$v}--> → <!-- +
                //      输出 + -->，v1.14.x 文档化 refinement）；
                //   b) 同位形态且 body 首词非已知指令名（CSS/JS 花括号等）→
                //      静态文本推进 1 字符重扫——渲染逐字节不变，但 region 内
                //      紧邻的 VAR 候选（如 [[ 前缀后的 [[$c]]）重新暴露；
                //   c) 其余（未知指令、输出形态不匹配）→ 指令字面保留——默认
                //      组合行为不变（未知指令 raw 在产物上由插件处理器接管）
                $fallbackHit = null;
                $fallbackStatic = false;
                if ($varFallbackPos !== false && substr($body, 0, 1) !== '/'
                    && !self::isKnownDirective($tagName)
                ) {
                    $fallbackHit = self::classifyOutputAt($s, $varFallbackPos);
                    if ($fallbackHit === null && $lPos === $vPos) {
                        $fallbackStatic = true;
                    }
                }
                if ($fallbackHit !== null) {
                    // 本 LOGIC 候选作废（后续候选重新定位）；scan/staticStart/
                    // linePos 均不动——静态段原样保留，vPos 即 VAR 候选位置
                    $lNext = strpos($s, $left, $lPos + 1);
                    $preClassified = $fallbackHit;
                } elseif ($fallbackStatic) {
                    $lNext = strpos($s, $left, $lPos + 1);
                    $scan = $lPos + 1;
                    continue;
                } else {
                    if ($lPos > $staticStart) {
                        $staticText = self::buildStaticText($s, $staticStart, $lPos, $cuts);
                        if ($staticText !== '') {
                            yield array('type' => 'static', 'text' => $staticText, 'line' => $staticLine);
                        }
                    }
                    $cuts = array();
                    $staticLine = $line;
                    if ($tagName === 'php' || $tagName === 'literal') {
                        // 原始捕获家族：php 块体（原始 PHP）与 literal 块体（字面文本）
                        // 均捕获到首个对应闭合标签——内部语法不 token 化（与旧 (.*?) 语义一致）；
                        // 块栈配对需要成对 token，闭合 token 一并发出
                        $closerSeq = $left . ($tagName === 'php' ? '/php' : '/literal') . $right;
                        $tagEnd = $end + $rightLen;
                        $closer = strpos($s, $closerSeq, $tagEnd);
                        if ($closer !== false) {
                            $afterTag = $closer + strlen($closerSeq);
                            $rawBody = substr($s, $tagEnd, $closer - $tagEnd);
                            $rawSpan = substr($s, $lPos, $afterTag - $lPos);
                            yield array('type' => 'directive', 'name' => $tagName, 'body' => $rawBody, 'offset' => $lPos, 'line' => $staticLine, 'raw' => $rawSpan, 'leftTrim' => $leftTrim, 'rightTrim' => $rightTrim);
                            yield array('type' => 'directive', 'name' => '/' . $tagName, 'body' => '', 'offset' => $tagEnd, 'line' => $staticLine + self::countLineBreaks($rawBody, 0, strlen($rawBody)), 'raw' => '');
                        } else {
                            // 无闭合：只出开 token，块栈按 EOF 未闭合拦截（验证开启时）
                            yield array('type' => 'directive', 'name' => $tagName, 'body' => '', 'offset' => $lPos, 'line' => $staticLine, 'raw' => substr($s, $lPos, $end + $rightLen - $lPos));
                        }
                    } elseif ($tagName !== '') {
                        yield array('type' => 'directive', 'name' => $tagName, 'body' => $body, 'offset' => $lPos, 'line' => $staticLine, 'raw' => substr($s, $lPos, $afterTag - $lPos), 'leftTrim' => $leftTrim, 'rightTrim' => $rightTrim);
                    }
                    if ($afterTag > $linePos) {
                        $line += self::lineDelta($s, $linePos, $afterTag, $hasCr);
                        $linePos = $afterTag;
                    }
                    $scan = $afterTag;
                    $staticStart = $afterTag;
                    $staticLine = $line;
                    continue;
                }
            }

            // 输出语法分类（\G 锚定在候选位置；同位/包含消歧已命中时直接复用）
            if ($preClassified !== null) {
                $kind = $preClassified['kind'];
                $m = $preClassified['m'];
                // ICU 分支经 $hit 取 expr/op/bodyStart/bodyEnd——preClassified
                // 路径下 $hit 未定义（同位形态 ICU 块编译失败，复核发现）
                $hit = $preClassified;
            } else {
                $hit = self::classifyOutputAt($s, $vPos);
                if ($hit === null) {
                    // 非输出形态的花括号：静态文本继续（CSS/JS 等任意花括号）
                    $scan = $vPos + 1;
                    continue;
                }
                $kind = $hit['kind'];
                $m = $hit['m'];
            }
            $raw = $m[0];
            $endPos = $vPos + strlen($raw);
            if ($vPos > $linePos) {
                $line += self::lineDelta($s, $linePos, $vPos, $hasCr);
                $linePos = $vPos;
            }
            if ($vPos > $staticStart) {
                yield array('type' => 'static', 'text' => self::buildStaticText($s, $staticStart, $vPos, $cuts), 'line' => $staticLine);
                $staticLine = $line;
            }
            $cuts = array();
            $tok = array('type' => 'output', 'kind' => $kind, 'raw' => $raw, 'offset' => $vPos, 'line' => $staticLine);
            if ($kind === 'date') {
                $tok['quote'] = $m[1];
                $tok['format'] = $m[2];
            } elseif ($kind === 'echo') {
                $tok['expr'] = $m[1];
            } elseif ($kind === 'var') {
                $tok['expr'] = trim($m[1]);
            } elseif ($kind === 'icu') {
                $tok['icu_expr'] = $hit['expr'];
                $tok['icu_op'] = $hit['op'];
                // 尾部减原始 VAR_RIGHT 长度（bodyEnd 含右定界符；delimiters
                // 缓存是 preg_quote 形态，长度会多减导致 body 尾部污染）
                $tok['icu_body'] = substr($s, $hit['bodyStart'], $hit['bodyEnd'] - $hit['bodyStart'] - strlen(ZPTE_DELIMITER_VAR_RIGHT));
            } elseif ($kind === 'icu_unclosed') {
                $tok['icu_expr'] = $hit['expr'];
                $tok['icu_op'] = $hit['op'];
            } elseif ($kind === 'const') {
                $tok['name'] = $m[1];
            } elseif ($kind === 'lang') {
                $tok['key'] = $m[1];
            } elseif ($kind === 'func' || $kind === 'func_unclosed') {
                // {| 函数输出}：字段取自 $m（classifyOutputAt 的 fm 数组）——
                // 同位/包含消歧的 preClassified 路径与直接分类路径共有载体只有 $m
                $tok['func_body'] = $m[1];
                $tok['func_err'] = $m[2];
            }
            yield $tok;
            // v1.14.0：兼容纯 CR 行尾（历史只数 \n，纯 \r 文件行号全为 1）
            $line += self::lineDelta($s, $vPos, $endPos, $hasCr);
            $linePos = $endPos;
            $scan = $endPos;
            $staticStart = $endPos;
            $staticLine = $line;
        }
        // 尾部静态段
        if ($staticStart < $len) {
            if ($len > $linePos) {
                $line += self::lineDelta($s, $linePos, $len, $hasCr);
                $linePos = $len;
            }
            yield array('type' => 'static', 'text' => self::buildStaticText($s, $staticStart, $len, $cuts), 'line' => $staticLine);
        }
        return;
    }

    /**
     * 词法流物化形态（数组返回）——诊断 API/既有测试/token 复用路径使用。
     *
     * B4（v1.16.0）流式编译：编译主路径已改用 lexTokenStreamGen() 生成器
     * 流式消费（token 不物化，编译内存峰值消除 token 数组驻留）；本方法
     * 保留数组形态兼容既有消费方。
     *
     * @param string $s 模板内容
     * @param array|null &$diagnostics 词法诊断（引用收集）
     * @return array token 数组
     * @access private
     * @static
     */
    private static function lexTokenStream($s, &$diagnostics = null)
    {
        $tokens = array();
        foreach (self::lexTokenStreamGen($s, $diagnostics) as $t) {
            $tokens[] = $t;
        }
        return $tokens;
    }

    /**
     * 剥离模板开头的 UTF-8 BOM（M12）
     *
     * 编辑器/Windows 工具常写入 BOM；BOM 会原样输出并破坏模板继承的
     * "extends 必须第一行"判定（前缀不是空白/注释）。BOM 无渲染意义，
     * 统一在编译入口剥离。
     *
     * @param string $s 模板内容
     * @return string 去除 BOM 的内容
     * @access private
     * @static
     */
    private static function stripUtf8Bom($s)
    {
        $s = (string)$s;
        if (strncmp($s, "\xEF\xBB\xBF", 3) === 0) {
            return substr($s, 3);
        }
        return $s;
    }

    /**
     * 统计区间内的换行数（LF / CRLF / 纯 CR 一致）
     *
     * M20：历史实现只数 "\n"，纯 CR 行尾的模板行号恒为 1；
     * 混合行尾（部分 CRLF + 部分 CR）也会少计。此处按 CRLF 记 1、
     * 单独 CR 记 1、LF 记 1 的统一语义计数（与编辑器显示行号一致）。
     *
     * @param string $s 文本
     * @param int $from 起点偏移
     * @param int $to 终点偏移（不含）
     * @return int 换行数
     * @access private
     * @static
     */
    private static function countLineBreaks($s, $from, $to)
    {
        if ($to <= $from) {
            return 0;
        }
        $len = $to - $from;
        $lf = substr_count($s, "\n", $from, $len);
        // 快路径：区间内没有 CR 时与历史实现同成本（一次原生扫描，无临时串）
        $cr = substr_count($s, "\r", $from, $len);
        if ($cr === 0) {
            return $lf;
        }
        // CRLF 在 LF 与 CR 中各计 1 次：合并为 1 次换行
        $crlf = substr_count($s, "\r\n", $from, $len);
        return $lf + $cr - $crlf;
    }

    /**
     * 行号推进计数（A4 统一：词法器 6 处 $hasCr 三元模式收敛为单一语义）
     *
     * 快路径（区间无 CR，$hasCr=false）：一次 substr_count 原生扫描，与
     * 历史内联实现同成本；慢路径（$hasCr=true）：countLineBreaks 做
     * CRLF 合并计数。返回 [from, to) 区间内的换行数。
     *
     * @param string $s 模板内容
     * @param int $from 区间起点
     * @param int $to 区间终点
     * @param bool $hasCr 区间是否可能含 CR（调用方预探测）
     * @return int 换行数
     * @access private
     * @static
     */
    private static function lineDelta($s, $from, $to, $hasCr)
    {
        return $hasCr ? self::countLineBreaks($s, $from, $to) : substr_count($s, "\n", $from, $to - $from);
    }

    /**
     * 构建静态段文本：拼接 [start, end) 区间并剔除其中的注释切口
     *
     * @param string $s 模板内容
     * @param int $start 静态段起点
     * @param int $end 静态段终点
     * @param array $cuts 待剥离区间列表，每项 array(起点, 长度)
     * @return string 剔除注释后的静态文本
     * @access private
     * @static
     */
    private static function buildStaticText($s, $start, $end, $cuts)
    {
        if (empty($cuts)) {
            return substr($s, $start, $end - $start);
        }
        $text = '';
        $cursor = $start;
        foreach ($cuts as $c) {
            if ($c[0] > $cursor) {
                $text .= substr($s, $cursor, $c[0] - $cursor);
            }
            $cursor = $c[0] + $c[1];
        }
        if ($end > $cursor) {
            $text .= substr($s, $cursor, $end - $cursor);
        }
        return $text;
    }

    // }}}

    // {{{ token 编译器（解析现代化 2b，离线影子模式）

    /**
     * token 编译器：单遍 token 走查生成产物
     *
     * 与旧正则流水线并行（裁决⑦离线影子模式）：对影子语料渲染逐字节
     * 比对，差异清零后才切换默认路径。当前覆盖：static / if 家族 /
     * switch 家族 / php / set / template / include / include_once /
     * LANG / 输出语法（var 守卫两态、pipe 原样、time/now/date/echo/const）。
     * 循环家族（Task 3）与 is 测试、插件/过滤器（独立后续任务）未接入。
     *
     * 前置假设：阶段 1/1.5（继承、宏、片段缓存、before 插件）不涉及——
     * 影子语料不含插件；接入时与旧路径共享同段前置代码。
     *
     * @param string $s 模板内容
     * @param string $tplDir 模板目录
     * @param string $cacheDir 缓存目录
     * @param string $tplFileName 模板文件名
     * @return string 编译产物 PHP 代码
     * @access private
     * @static
     *
     * 测试专用入口：生产编译路径不经过本方法（parse → compileViaTokensCore
     * 直连）。保留它作为「完整 token 编译管线」的唯一编排点（BOM/tplDir
     * 规范化/前置阶段/结构扫描/后置阶段），供影子比对测试反射调用——
     * 删除需同步改造 TokenCompileTest 影子渲染。
     */
    private static function compileViaTokens($s, $tplDir = '', $cacheDir = '', $tplFileName = '')
    {
        // M12：容忍 UTF-8 BOM（与 parse 入口一致）
        $s = self::stripUtf8Bom($s);
        // F-01：tplDir 入口即规范化并补尾部分隔符（与 parse 同一约定）
        $tplDir = self::normalizeTplDir($tplDir);
        self::$compileSeq = 0;
        self::$compileSeqPrefix = substr(md5($s), 0, 8);
        $EOB = self::generateEOB($s);
        // 前置阶段：继承/宏/片段缓存/before 插件（原始目录，与 parse 原顺序一致）
        $zpteFragOwned = false;
        $s = self::applyPreStages($s, $tplDir, $cacheDir, $tplFileName, $EOB, $zpteFragOwned);
        // v1.17.0 诊断单遍融合：同 outCache 链——结构校验已内联编译循环，
        // 词法单遍（诊断遍删除，结构错误在编译循环内 halt 首错）
        $tokGen = self::lexTokenStreamGen($s);
        $cacheDir = self::normalizePath($cacheDir);
        $out = self::compileViaTokensCore($s, $tplDir, $cacheDir, $tplFileName, $EOB, $tokGen);
        return self::applyPostStages($out, $tplDir, $cacheDir, $zpteFragOwned);
    }

    /**
     * token 编译核心：三态词法 + 单遍走查（前置/后置/扫描由调用方编排）
     *
     * @param string $s 已过前置阶段的模板内容
     * @param string $tplDir 模板目录（规范化后）
     * @param string $cacheDir 缓存目录（规范化后）
     * @param string $tplFileName 模板文件名
     * @param string $EOB End Of Block 标识符
     * @return string 编译产物 PHP 代码
     * @access private
     * @static
     */
    private static function compileViaTokensCore($s, $tplDir, $cacheDir, $tplFileName, $EOB, $tokens)
    {
        // 循环对象栈变量（旧阶段 2 同款唯一名，支持嵌套循环互不污染）
        $loopStackVar = '__zpte_loop_stack_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__';
        // M1：本编译单元进入时的 $_zpte_loop 快照变量（子模板/片段缓存块专用）
        $loopSavedVar = '__zpte_loop_saved_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__';
        // 块栈镜像：循环 else 挂靠与闭合形态需要知道当前嵌套的循环家族
        $loopStack = array();
        // P3：token 流可能是生成器（lexTokenStream）——预扫描
        // （foreach 块 else 归属）与主循环需各遍历一次，物化为数组复用。
        // 物化期间置 lexDeferError：词法未闭合错误改产 lex_error token
        //（不即时 halt），由主循环按 token 顺序处理——保持「内核参数
        // 检查先于词法未闭合」的诊断顺序（L1 翻转锁定）
        if (!is_array($tokens)) {
            self::$lexDeferError = true;
            $tokens = iterator_to_array($tokens);
            self::$lexDeferError = false;
        }
        $heredocStart = self::getHeredocStart($EOB);
        $out = $heredocStart;
        $unknownFilters = array();
        // source map 记账（产物行 → 模板行）与沙箱开关（编译期禁用面）
        $prodLine = 1;
        $sourceMap = array();
        $sandbox = self::siteConfValue('tpl_sandbox') !== null && self::siteConfValue('tpl_sandbox');
        // P5-4 策略对象：数组配置自动转对象；未配置时保持 v1.8.0 行为
        $sandboxPolicy = null;
        if ($sandbox && self::siteConfValue('tpl_sandbox_policy') !== null) {
            $policyConfig = self::siteConfValue('tpl_sandbox_policy');
            if ($policyConfig instanceof ZpteSandboxPolicy) {
                $sandboxPolicy = $policyConfig;
            } elseif (is_array($policyConfig)) {
                $sandboxPolicy = ZpteSandboxPolicy::fromArray($policyConfig);
            }
        }
        // P5-2 上下文栈：autoescape 块内变量输出按 js/url/css/html 转义。
        // v1.17.0 默认转义：setDefaultEscape('html')（或 siteConf
        // tpl_default_escape）开启时以该上下文垫底——{$var} 默认转义，
        // |raw 为逐输出豁免口（过滤器链含 raw 即免转义），autoescape
        // 块照常覆盖上下文；关闭时与历史行为逐字节一致
        $escCtx = array();
        $defaultEscapeCtx = self::resolveDefaultEscapeCtx();
        if ($defaultEscapeCtx !== '') {
            $escCtx[] = $defaultEscapeCtx;
        }
        // 空白控制（v1.12.0）：左修剪只裁静态尾（$lastWasStatic 防误裁
        // heredoc 开启标记的换行）；右修剪由下一个静态 token 消费。
        // B4 修复（v1.16.0）：$lastWasStatic 的 guard 不够——rtrim($out)
        // 会把 heredoc 开行 marker（echo <<<EOB\r\n）尾部的 \r\n 当文本
        // 空白裁掉（if/set 体首文本被裁空时触发），阶段 13 的串匹配
        // END marker（\r\nEOB;）随之失配，后续 PHP 段被误当 heredoc 文本
        // 逐 $ 转义 → 产物语法坏 → halt。改为登记最后一个静态段在 $out
        // 中的结束位置，左修剪只在段内 rtrim——结构字节绝不触碰。
        $lastWasStatic = false;
        $lastStaticStart = -1;
        $pendingRightTrim = false;
        $emitRaw = function ($chunk, $tplLine = null) use (&$out, &$prodLine, &$sourceMap) {
            if ($tplLine !== null) {
                $codeLine = (strncmp($chunk, "\r\n", 2) === 0) ? $prodLine + 1 : $prodLine;
                if (!isset($sourceMap[$codeLine])) {
                    $sourceMap[$codeLine] = $tplLine;
                }
            }
            $out .= $chunk;
            $prodLine += substr_count($chunk, "\n");
        };
        // $emitRaw 为基础发射（产物拼接/行号/映射）；$emit 在 native 形态下
        // 包装为 PHP 岛发射（见下方 nativeMode 定义后）——编译主循环的所有
        // PHP 代码发射点零改动获得岛包装；静态 HTML 走 nativeEmitHtml 专用道
        // quote 产物语法形态（三形态之一，tpl_product_syntax='quote'）：
        // 静态文本与输出表达式进 echo 参数累加器，指令/复杂语句前 flush
        // 为单条多参数 echo——产物无 heredoc 状态机；静态文本单引号串
        // 发射（转义仅 \ 与 '，$ 天然安全——阶段 13 的 $ 转义在 quote
        // 形态下退役）。heredoc/nowdoc 形态下累加器恒空、flush 恒空转。
        // 累加器条目：array('s', 原始静态文本, 模板行) | array('e', PHP 表达式, 模板行)
        $quoteMode = self::productSyntaxQuote();
        $echoArgs = array();
        $flushEcho = function () use (&$echoArgs, $emitRaw) {
            if (empty($echoArgs)) {
                return;
            }
            $parts = array();
            $firstLine = null;
            $firstExprLine = null;
            foreach ($echoArgs as $a) {
                $parts[] = ($a[0] === 's')
                    ? "'" . str_replace(array('\\', "'"), array('\\\\', "\\'"), $a[1]) . "'"
                    : $a[1];
                if ($firstLine === null) {
                    $firstLine = $a[2];
                }
                // source map 行号取首个表达式条目：运行期错误发生在表达式
                // 求值（静态文本不报错），合并语句映射到表达式行最精确
                if ($firstExprLine === null && $a[0] === 'e') {
                    $firstExprLine = $a[2];
                }
            }
            $echoArgs = array();
            $emitRaw('echo ' . implode(',', $parts) . ';' . "\n", $firstExprLine !== null ? $firstExprLine : $firstLine);
        };
        // native 产物语法形态（四形态之一，tpl_product_syntax='native'）：
        // 静态文本以 PHP 原生内联 HTML 发射（岛外，零转义），指令/输出为
        // ‹php…› 岛。两个发射闭包共享模式状态：
        //   $nativeInPhp     —— 当前是否在 PHP 岛内（连续 PHP 共用一个岛，
        //                      避免每语句 ‹php› 往返）
        //   $nativeLastClose —— 上一发射是否为岛闭合——PHP 会吞噬
        //                      闭合标签后第一个换行，静态段以换行开头时
        //                      须补一个（被吞噬，保住原文换行）
        // 静态段的 <? 序列切出回退 echo 岛（防被当 PHP 开标签——short_open_tag
        // 开启时 <? 空格形态也可执行，统一按 <? 切分最稳）。
        $nativeMode = self::productSyntaxNative();
        $nativeInPhp = false;
        // H1 复核修复（复验）：起始置 true——产物头（compileAndPersistArtifact
        // 的 PHP 闭标签前缀）与 eval 前缀（evalTemplateScope 的 eval 闭标签前缀）均以
        // 闭标签结束，PHP 恒吞噬闭标签后第一个换行；起始不置 true 时模板以换行
        // 开头会丢首换行（四形态字节不一致）。置 true 后 nativeEmitHtml 的既有
        // 换行补偿覆盖首静态段（补的被吞噬、原文换行保住），outString/outHTML
        // 两路径共享同一 parse 产物，同时生效
        $nativeLastClose = true;
        // PHP 代码发射：不在岛内先开岛（<?php ），代码追加，保持岛内
        $nativeEmitPhp = function ($code, $tplLine = null) use ($emitRaw, &$nativeInPhp, &$nativeLastClose) {
            if (!$nativeInPhp) {
                $emitRaw('<?php ', $tplLine);
                $nativeInPhp = true;
            }
            $emitRaw($code, $tplLine);
            $nativeLastClose = false;
        };
        // 静态 HTML 发射：在岛内先闭岛，换行补偿，<? 切分守护。
        // $lastStaticStart 由本闭包维护（指向最后一个 HTML 游程起点）——
        // 左修剪只裁 HTML 游程尾空白，不得触及岛闭合/补偿换行/echo 岛
        $nativeEmitHtml = function ($text, $tplLine = null) use ($emitRaw, &$nativeInPhp, &$nativeLastClose, &$out, &$lastStaticStart) {
            if ($text === '') {
                return;
            }
            if ($nativeInPhp) {
                $emitRaw(' ?>', null);
                $nativeInPhp = false;
                $nativeLastClose = true;
            }
            if ($nativeLastClose && ($text[0] === "\n" || $text[0] === "\r")) {
                // 岛闭合后首个换行被 PHP 吞噬——补一个（被吞噬，原文保住）
                $emitRaw("\n", null);
            }
            $nativeLastClose = false;
            // <? 守护：切分 HTML 游程，<? 字面量走 echo 岛
            $parts = explode('<?', $text);
            $lastStaticStart = strlen($out);
            $emitRaw(array_shift($parts), $tplLine);
            foreach ($parts as $p) {
                $emitRaw("<?php echo '<'.'?'; ?>", null);
                if ($p !== '' && ($p[0] === "\n" || $p[0] === "\r")) {
                    $emitRaw("\n", null); // echo 岛闭合后的换行补偿（同理）
                }
                $lastStaticStart = strlen($out);
                $emitRaw($p, $tplLine);
            }
        };
        // $emit：编译主循环的统一发射口——native 形态下包装为 PHP 岛发射
        //（空串跳过，防 heredocStart 等空发射点开荒岛）；其余形态即 emitRaw。
        // 静态 HTML 不经此口（走 nativeEmitHtml 专用道）
        $emit = function ($chunk, $tplLine = null) use ($emitRaw, $nativeMode, $nativeEmitPhp) {
            if ($nativeMode) {
                if ($chunk !== '') {
                    $nativeEmitPhp($chunk, $tplLine);
                }
                return;
            }
            $emitRaw($chunk, $tplLine);
        };
        // switch 开标签之后、首个 case/default 之前：空白杂质删除语义（旧阶段 7 清理正则）。
        // M6：用栈记录每个 switch 是否仍在等待首个 case——空 switch 合法化、
        // 首个 case 前的输出/指令给出明确诊断（而非生成非法 PHP）。
        // $switchAwaiting 为标量（热路径每 token 读取，避免数组 count/索引开销）；
        // $switchStack 保存外层 switch 的旧状态，供嵌套 switch 闭合时恢复
        $switchAwaiting = false;
        $switchStack = array();
        // P3：foreach 块预扫描——每个 foreach 开标签的配对块内
        // 是否含 foreach-else（唯一消费者是空态判定）。无 else 的循环走
        // 裸 foreach 形态（跳过 had/src/守卫簿记）。配对扫描按嵌套深度
        // 归属：内层 foreach 的 else 只标记内层开标签。
        // L1 复核修复：for 家族同口径预扫描——无 for-else 的
        // for 循环走裸形态（跳过 had 迭代标志物化，P3 只覆盖了 foreach）
        $foreachHasElse = array();
        $forHasElse = array();
        $feScanStack = array();
        $forScanStack = array();
        foreach ($tokens as $feIdx => $feTok) {
            if ($feTok['type'] !== 'directive') {
                continue;
            }
            if ($feTok['name'] === 'foreach') {
                $feScanStack[] = $feIdx;
            } elseif ($feTok['name'] === 'foreach-else') {
                if (!empty($feScanStack)) {
                    $foreachHasElse[end($feScanStack)] = true;
                }
            } elseif ($feTok['name'] === '/foreach') {
                array_pop($feScanStack);
            } elseif ($feTok['name'] === 'for') {
                $forScanStack[] = $feIdx;
            } elseif ($feTok['name'] === 'for-else') {
                if (!empty($forScanStack)) {
                    $forHasElse[end($forScanStack)] = true;
                }
            } elseif ($feTok['name'] === '/for') {
                array_pop($forScanStack);
            }
        }
        // v1.17.0 诊断单遍融合：块栈校验状态（命名隔离 $block* 前缀——
        // 编译循环已有 $top/$switchStack 等自有栈，互不触碰）
        $blockStackState = array('stack' => array());
        foreach ($tokens as $tokIdx => $t) {
            // 融合内联：块栈结构校验（v1.17.0）——必须位于循环最顶部、
            // 所有提前 continue 之前（switchAwaiting 首输出/literal/autoescape/
            // trans 等分支不得绕过结构校验）；halt($msg, true) 第二参数与
            // 原诊断遍一致（告警邮件 + 503）。单错误模板报错文本与时机
            // 不变（金样/接受集测试守护）；多错误模板首错选择可能翻转
            // （行为契约：接受/拒绝集合不变，见设计文档）。
            if (self::$enableValidation && $t['type'] === 'directive') {
                $fusionViolation = self::blockStackStep($blockStackState, $t);
                if ($fusionViolation !== null) {
                    self::haltStructured($fusionViolation, true);
                }
            }
            if ($t['type'] === 'lex_error') {
                // P3 物化延迟的词法错误——按 token 顺序在此处 halt
                //（内核参数检查先于词法未闭合——L1 翻转锁定保持）
                self::halt($t['message'], true);
            }
            if ($t['type'] === 'static') {
                if ($switchAwaiting) {
                    if (trim($t['text']) === '') {
                        continue;
                    }
                    self::halt('switch 的第一个 case 之前不允许有输出内容（第 ' . $t['line'] . ' 行）', true);
                }
                $staticText = $t['text'];
                // 右修剪消费：前一指令的 -}--> 修剪本静态段的前导空白
                if ($pendingRightTrim) {
                    $staticText = ltrim($staticText);
                    $pendingRightTrim = false;
                }
                // native 形态：静态文本内联 HTML 发射（零转义，<? 守护）；
                // quote 形态：静态文本进 echo 参数累加器（flush 时单引号化）；
                // heredoc/nowdoc 形态：原始文本直出进 heredoc（转义在阶段 13 收尾）
                if ($nativeMode) {
                    $nativeEmitHtml($staticText, $t['line']);
                } elseif ($quoteMode) {
                    $echoArgs[] = array('s', $staticText, $t['line']);
                } else {
                    $lastStaticStart = strlen($out);
                    $emit($staticText);
                }
                $lastWasStatic = true;
            } elseif ($t['type'] === 'output') {
                if ($switchAwaiting) {
                    self::halt('switch 的第一个 case 之前不允许有输出（第 ' . $t['line'] . ' 行）', true);
                }
                // pipe（过滤器）参数在产物中是裸 PHP 表达式，同样属于可执行面
                $outputChecked = in_array($t['kind'], array('var', 'echo', 'pipe'), true);
                // 统一入口：超全局/危险语言构造（沙箱）+ 策略白名单（策略模式）
                if ($outputChecked && ($sandbox || $sandboxPolicy !== null)) {
                    self::enforceSandboxExpression(
                        isset($t['expr']) ? $t['expr'] : $t['raw'],
                        $sandboxPolicy,
                        $t['line']
                    );
                }
                $topCtx = !empty($escCtx) ? $escCtx[count($escCtx) - 1] : null;
                // native 形态：输出为 ‹php echo EXPR;› 岛（可合并表达式）；
                // 复杂语句（icu/func/strict/pipe 已注册链/lang）整段 PHP 岛；
                // 原始透传（守卫形态/未注册过滤器标签）按静态 HTML 发射。
                // quote 形态（P1 合并）：可合并输出（var/time/now/date/echo/
                // const）的表达式进累加器——与相邻静态合并为单条多参数 echo；
                // 复杂语句（icu/func/strict/lang）flush 后独立发射。
                // pipe 特例：已注册链独立发射；未注册过滤器原始标签进累加器
                //（静态透传——阶段 13 在字符串字面量内点名，不得裸发 PHP）。
                // heredoc/nowdoc 形态：保持 compileOutputToken 独立发射
                if ($nativeMode) {
                    if ($t['kind'] === 'pipe') {
                        list($pipeMatched, $pipeCode) = self::compileFilterPipe($t['raw'], $EOB, $topCtx, $t['line']);
                        if ($pipeMatched) {
                            $nativeEmitPhp($pipeCode, $t['line']);
                            $lastWasStatic = false;
                        } else {
                            $nativeEmitHtml($t['raw'], $t['line']);
                            $lastWasStatic = true;
                        }
                    } else {
                        $outExpr = self::compileOutputExpr($t, $EOB, $topCtx);
                        if ($outExpr !== null && $outExpr[0] === 'e') {
                            $nativeEmitPhp('echo ' . $outExpr[1] . ';', $t['line']);
                            $lastWasStatic = false;
                        } elseif ($outExpr !== null) {
                            // 's' 守卫透传：原始标签按静态 HTML 发射
                            $nativeEmitHtml($outExpr[1], $t['line']);
                            $lastWasStatic = true;
                        } else {
                            $nativeEmitPhp(self::compileOutputToken($t, $EOB, $topCtx), $t['line']);
                            $lastWasStatic = false;
                        }
                    }
                } elseif ($quoteMode) {
                    if ($t['kind'] === 'pipe') {
                        list($pipeMatched, $pipeCode) = self::compileFilterPipe($t['raw'], $EOB, $topCtx, $t['line']);
                        if ($pipeMatched) {
                            $flushEcho();
                            $emit($pipeCode, $t['line']);
                            $lastWasStatic = false;
                        } else {
                            $echoArgs[] = array('s', $t['raw'], $t['line']);
                            $lastWasStatic = true;
                        }
                    } else {
                        $outExpr = self::compileOutputExpr($t, $EOB, $topCtx);
                        if ($outExpr !== null) {
                            $echoArgs[] = array($outExpr[0], $outExpr[1], $t['line']);
                            $lastWasStatic = ($outExpr[0] === 's');
                        } else {
                            $flushEcho();
                            $emit(self::compileOutputToken($t, $EOB, $topCtx), $t['line']);
                            $lastWasStatic = false;
                        }
                    }
                } else {
                    $emit(self::compileOutputToken($t, $EOB, $topCtx), $t['line']);
                    $lastWasStatic = false;
                }
                $lastStaticStart = -1;
                $pendingRightTrim = false;
            } else {
                // 空白控制（v1.12.0）：左修剪裁掉紧邻的静态尾空白
                //（仅当上一发射是静态文本——防误裁 heredoc 开启标记的换行）
                if (!empty($t['leftTrim']) && $lastWasStatic) {
                    if ($quoteMode) {
                        // quote 形态：左修剪作用于累加器尾项（静态段）——
                        // rtrim 单段原始文本，O(段长)；B4 的 $out 串裁切
                        // 快慢路径仅 heredoc/nowdoc 形态需要
                        $lastIdx = count($echoArgs) - 1;
                        if ($lastIdx >= 0 && $echoArgs[$lastIdx][0] === 's') {
                            $echoArgs[$lastIdx][1] = rtrim($echoArgs[$lastIdx][1]);
                            if ($echoArgs[$lastIdx][1] === '') {
                                array_pop($echoArgs);
                            }
                        }
                    } else {
                    // B4 修复（v1.16.0）：左修剪不得越过静态段边界裁掉 heredoc
                    // 结构字节（marker echo <<<EOB\r\n 尾部 \r\n 被裁 → 阶段 13
                    // END marker \r\nEOB; 串匹配失配 → 后续 PHP 段被误当 heredoc
                    // 文本逐 $ 转义 → 产物语法坏 → halt）。
                    // 快慢路径：rtrim 从串尾裁连续空白，若裁掉总量未超出静态段
                    // 长度，裁切字节必然全部位于段内——与段内裁字节等价，直接
                    // 采用（C 层单次拷贝，与历史实现同开销）；仅当裁穿段边界
                    // （段为全空白或尾空白不足，贪婪裁切触及段前结构字节）时走
                    // 慢路径精确重裁。性能红线：不得用 substr 前缀拷贝实现段内
                    // 裁切——substr×2+concat 的 3 次全串复制在左修密集语料上
                    // 为 O(N×L) 放大（29.8KB/200 左修实测 0.8ms→63.3ms，
                    // PHP 5.6 CI 139KB 语料 418ms→3925ms，一并引以为戒）。
                    $trimmed = rtrim($out);
                    $cutLen = strlen($out) - strlen($trimmed);
                    $segLen = strlen($out) - $lastStaticStart;
                    if ($cutLen > $segLen) {
                        $out = substr($out, 0, $lastStaticStart)
                            . rtrim(substr($out, $lastStaticStart));
                    } else {
                        $out = $trimmed;
                        // 立即解除 $trimmed 引用：赋值后两变量共享同一串缓冲
                        //（refcount=2），滞留会迫使下一次 $out .= 触发分离
                        // 全串拷贝——左修密集语料实测 ~2× 退化（核实者
                        // 定位，unset 后残余 1.13×）
                        unset($trimmed);
                    }
                    }
                }
                if (!empty($t['rightTrim'])) {
                    $pendingRightTrim = true;
                }
                $lastWasStatic = false;
                $lastStaticStart = -1;
                // quote 形态：指令 PHP 发射前 flush 累加器（含左修剪后的
                // 静态尾）——heredoc/nowdoc 形态恒空转
                $flushEcho();
                // 精确形态 continue/break 在无任何可执行上下文时编译期诊断
                // （fuzz 2026-12 发现）：所有循环都已进入空态分支（else，产物在
                // 循环外）且不在活跃 switch 内 → PHP 顶层 continue/break 非法。
                // 注意嵌套：内层 else 里的 continue/break 可作用于外层未进 else 的
                // 循环（合法），switch 主体内合法（break 退出 switch / continue 等价）
                // ——因此按"最近可执行上下文"判断而非只看栈顶。
                // 仅查精确形态 body === 指令名（与 F-06 字面保留契约对齐：continue N /
                // break N 走字面保留）
                if (($t['name'] === 'continue' || $t['name'] === 'break')
                    && isset($t['body']) && $t['body'] === $t['name']
                    && !empty($loopStack)) {
                    $hasContext = !empty($switchStack);
                    if (!$hasContext) {
                        foreach ($loopStack as $loopFrame) {
                            if (empty($loopFrame['elseSeen'])) {
                                $hasContext = true;
                                break;
                            }
                        }
                    }
                    if (!$hasContext) {
                        self::halt('模板语法错误：\'' . $t['name'] . '\' 指令（第 ' . $t['line'] . ' 行）位于循环的空态分支（else）内，且无指令级外层可继续的循环或 switch（插件或 php 块发射的循环或 switch 不参与此判定，此类上下文内请用原生语句）——该位置不在该循环的迭代体内，按指令级判定 ' . $t['name'] . ' 非法', true);
                    }
                }
                // 表达式承载指令：沙箱检查必须先于任何提前 continue
                //（switch/trans 在下方有各自早退分支，历史位置导致检查不可达）
                if ($sandbox || $sandboxPolicy !== null) {
                    $exprCarrierNames = array('if', 'elseif', 'for', 'foreach', 'loop', 'set', 'switch', 'case', 'break-case', 'trans', 'template');
                    if (in_array($t['name'], $exprCarrierNames, true)) {
                        $checkExpr = $t['name'] === 'trans' ? self::transExpressionSurface($t) : $t['body'];
                        self::enforceSandboxExpression($checkExpr, $sandboxPolicy, $t['line']);
                    }
                }
                if ($switchAwaiting) {
                    if (in_array($t['name'], array('case', 'default', 'break-case', 'break-default'), true)) {
                        // 首个 case/default：旧清理正则把其 heredoc 结束标记一并吃掉，
                        // 净效果 = opener（已以 \r\n 结尾）后直接跟 case 代码 + heredoc 重开
                        $emit(self::switchFamilyCode($t, $EOB, true) . $heredocStart, $t['line']);
                        $switchAwaiting = false;
                        continue;
                    }
                    if ($t['name'] !== '/switch') {
                        self::halt('switch 的第一个 case 之前不允许出现指令 ' . $t['name'] . '（第 ' . $t['line'] . ' 行）', true);
                    }
                }
                if ($t['name'] === 'switch') {
                    $rest = self::directiveArg($t, 7);
                    // F-08：switch 表达式编译期语法校验
                    self::assertExpressionSyntax('switch (' . $rest . '){}', $t['line'], "'switch' 表达式");
                    $emit(self::getHeredocEnd($EOB) . "\r\nswitch(" . $rest . "){\r\n", $t['line']);
                    $switchStack[] = $switchAwaiting;
                    $switchAwaiting = true;
                    continue;
                }
                // P5-2 autoescape 上下文块：块内变量输出按 js/url/css/html 转义
                if ($t['name'] === 'autoescape') {
                    $ctxParam = strtolower(trim(self::directiveArg($t, 11), "\"' "));
                    if (!in_array($ctxParam, array('js', 'url', 'css', 'html'), true)) {
                        self::halt('autoescape 上下文必须是 js/url/css/html（第 ' . $t['line'] . ' 行）', true);
                    }
                    $escCtx[] = $ctxParam;
                    continue;
                }
                if ($t['name'] === '/autoescape') {
                    array_pop($escCtx);
                    continue;
                }
                // P5-3 trans：键查找 + 复数化（%d 占位）
                if ($t['name'] === 'trans') {
                    $tBody = $t['body'];
                    $gk = preg_match('/key\s*=\s*"([^"]*)"/', $tBody, $km) ? $km[1] : '';
                    $gc = preg_match('/count\s*=\s*"([^"]*)"/', $tBody, $cm) ? $cm[1] : '0';
                    // V1.16 回归修复（2026-12-02，审计发现）：B4
                    // 流式编译后诊断遍的 $dirs 缺 type 字段致参数检查静默空转，
                    // count="" 空串在此编译出非法 PHP（$tvn = ();）——恢复
                    // v1.15 的编译期拦截（根因修复：对产物裸表达式做语法校验，
                    // 比诊断遍的窄正则更鲁棒：''/" "/任意非法表达式全拦截）
                    self::assertExpressionSyntax('(' . $gc . ');', $t['line'], "'trans' 的 count 表达式");
                    $gz = preg_match('/zero\s*=\s*"([^"]*)"/', $tBody, $zm) ? $zm[1] : '';
                    $go = preg_match('/one\s*=\s*"([^"]*)"/', $tBody, $om) ? $om[1] : '';
                    $gt = preg_match('/other\s*=\s*"([^"]*)"/', $tBody, $tm) ? $tm[1] : '';
                    // ICU 完整复数（v1.17.0）：locale 属性存在时启用 CLDR 基数类别
                    // 选形——变体属性扩容 two/few/many（zero/one/other 照旧）
                    $tw = preg_match('/two\s*=\s*"([^"]*)"/', $tBody, $twm) ? $twm[1] : '';
                    $gf = preg_match('/few\s*=\s*"([^"]*)"/', $tBody, $fm) ? $fm[1] : '';
                    $gm = preg_match('/many\s*=\s*"([^"]*)"/', $tBody, $gmm) ? $gmm[1] : '';
                    $tLocale = preg_match('/locale\s*=\s*"([^"]*)"/', $tBody, $lm) ? strtolower(trim($lm[1])) : '';
                    // 命名占位符（v1.11.0）：key/count/zero/one/other 之外的属性
                    // 视为占位符绑定——{name} 替换为属性表达式（不透明 PHP 串）
                    // 的运行时求值，如 name="$userName" 替换文本中的 {name}
                    $tPlaceholders = array();
                    if (preg_match_all('/(\w+)\s*=\s*"([^"]*)"/', $tBody, $tAm, PREG_SET_ORDER)) {
                        foreach ($tAm as $tAttr) {
                            if (!in_array($tAttr[1], array('key', 'count', 'zero', 'one', 'other', 'two', 'few', 'many', 'locale'), true)) {
                                $tPlaceholders[$tAttr[1]] = $tAttr[2];
                            }
                        }
                    }
                    $tv = '__zpte_trans_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__';
                    $tCode = '$' . $tv . ' = isset($_LANG[' . var_export($gk, true) . ']) ? $_LANG[' . var_export($gk, true) . '] : "";'
                        . '$' . $tv . 'n = (' . $gc . ');';
                    if ($tLocale !== '') {
                        // ICU 模式：CLDR 基数类别选形（zero/one/two/few/many/other）
                        // 类别变体缺失回退 other；lang 串优先关系不变
                        $tCode .= '$' . $tv . 'cat = Zpte::transPluralCategory(' . var_export($tLocale, true) . ', $' . $tv . 'n);'
                            . '$' . $tv . 's = Zpte::transPickVariant(' . var_export(array('zero' => $gz, 'one' => $go, 'two' => $tw, 'few' => $gf, 'many' => $gm, 'other' => $gt), true) . ', $' . $tv . 'cat);';
                    } else {
                        // 传统三档：zero/one/other（无 locale 属性时产物与历史形态逐字节一致）
                        $tCode .= '$' . $tv . 's = ($' . $tv . 'n == 0 ? ' . var_export($gz, true) . ' : ($' . $tv . 'n == 1 ? ' . var_export($go, true) . ' : ' . var_export($gt, true) . '));';
                    }
                    $tCode .= '$' . $tv . 't = ($' . $tv . ' !== "" ? $' . $tv . ' : $' . $tv . 's);';
                    foreach ($tPlaceholders as $pName => $pExpr) {
                        $tCode .= '$' . $tv . 't = str_replace(' . var_export('{' . $pName . '}', true) . ', (string)(' . $pExpr . '), $' . $tv . 't);';
                    }
                    // M10：autoescape 块内 trans 输出（含占位符动态值）按上下文转义
                    $tEchoExpr = 'str_replace("%d", (string)$' . $tv . 'n, $' . $tv . 't)';
                    $tCtxIdx = count($escCtx) - 1;
                    if ($tCtxIdx >= 0) {
                        $tEchoExpr = self::contextEscapedExpr($tEchoExpr, $escCtx[$tCtxIdx]);
                    }
                    $tCode .= 'echo ' . $tEchoExpr . ';';
                    $emit(self::wrapCodeBlock($EOB, $tCode), $t['line']);
                    continue;
                }
                // 沙箱：编译期禁用危险指令（诊断含模板行号）
                if ($sandbox && in_array($t['name'], array('php', 'include', 'include_once'), true)) {
                    self::halt('沙箱模式：禁用 ' . $t['name'] . ' 指令（第 ' . $t['line'] . ' 行）', true);
                }
                // literal 块：nowdoc 隔离——字面内容零转义损耗、不插值、不参与阶段 13
                if ($t['name'] === 'literal') {
                    // nowdoc 隔离：字面内容零转义损耗、不插值、不参与阶段 13
                    //（nowdoc 闭合标识符不带引号——引号仅在开头 <<<<'ID' 形态）
                    // literal 段用独立标识符（$EOB_LIT）——parsePlugins 的 literal 保护按
                    // _LIT 后缀识别，nowdoc 产物模式下主静态块（同 nowdoc 形态）
                    // 不被误保护（正名批排障：形态混淆曾致插件在 nowdoc 模式失效）
                    $litId = $EOB . '_LIT';
                    $chunk = self::getHeredocEnd($EOB) . "\r\necho <<<'" . $litId . "'\r\n" . $t['body'] . "\r\n" . $litId . ";\r\n" . self::getHeredocStart($EOB);
                    $emit($chunk, $t['line']);
                    $bl = self::countLineBreaks($t['body'], 0, strlen($t['body']));
                    for ($k = 1; $k <= $bl; $k++) {
                        if (!isset($sourceMap[$prodLine + 1 + $k])) {
                            $sourceMap[$prodLine + 1 + $k] = $t['line'] + $k;
                        }
                    }
                    continue;
                }
                if ($t['name'] === '/literal') {
                    continue;
                }
                // 循环家族（旧阶段 5）：开标签物化+栈初始化、else 挂靠、闭合弹栈，
                // 逐字对照旧流水线 5.2/5.3/5.4/5.5 的替换串
                if ($t['name'] === 'loop') {
                    $code = self::compileLoopOpen($t, $EOB, $loopStackVar, $loopSavedVar);
                    if ($code === null) {
                        // F-07：六格式都不匹配时不得静默原样——/loop 闭合仍编译
                        //（弹栈 + 闭括号）会致产物括号失衡，编译期明确拒绝
                        self::halt('模板语法错误：\'loop\' 指令参数无法解析（第 ' . $t['line'] . ' 行）——支持 <!--{loop $arr AS $v}--> / <!--{loop $arr AS $k => $v}--> 等六种格式', true);
                    }
                    $emit($code, $t['line']);
                    $loopStack[] = array('family' => 'loop', 'elseSeen' => false, 'closed' => false);
                    continue;
                }
                if ($t['name'] === 'loop-else') {
                    // 旧 1629：关条件 + 弹栈 + else 开
                    $emit(self::wrapCodeBlock($EOB, '}' . self::loopStackPopCode($loopStackVar, $loopSavedVar) . '}else{'), $t['line']);
                    $loopStack[count($loopStack) - 1]['elseSeen'] = true;
                    continue;
                }
                if ($t['name'] === '/loop') {
                    $top = array_pop($loopStack);
                    if ($top !== null && $top['elseSeen']) {
                        // 旧 1629 尾形态：else 分支闭合后直接重开 heredoc
                        $emit(self::getHeredocEnd($EOB) . "\r\n}" . self::getHeredocStart($EOB), $t['line']);
                    } else {
                        // 旧 1645：闭 foreach{，弹栈恢复父循环，闭 if(sizeof>0){
                        $emit(self::getHeredocEnd($EOB) . "\r\n}" . self::loopStackPopCode($loopStackVar, $loopSavedVar) . "}" . self::getHeredocStart($EOB), $t['line']);
                    }
                    continue;
                }
                if ($t['name'] === 'foreach') {
                    // M2/M5：数据源求值一次 + 引号/括号感知拆分；M4：记录
                    // 迭代标志供 foreach-else 判定空 Traversable。
                    // P3：预扫描确认块内无 foreach-else 时走裸
                    // foreach 形态（had/src/守卫的唯一消费者是空态判定）
                    $hasElse = isset($foreachHasElse[$tokIdx]);
                    $hadVar = '__zpte_fe_had_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__';
                    $code = self::compileForeachOpen($t, $EOB, $hadVar, $hasElse);
                    if ($code === null) {
                        $feCode = self::compileDirectiveToken($t, $EOB, $tplDir, $cacheDir);
                        if ($nativeMode && $feCode === $t['raw']) {
                            $nativeEmitHtml($feCode, $t['line']); // native 透传按静态 HTML
                        } else {
                            $emit($feCode, $t['line']);
                        }
                        $loopStack[] = array('family' => 'foreach', 'elseSeen' => false, 'closed' => false, 'hadVar' => null, 'bare' => false);
                        continue;
                    }
                    $emit($code, $t['line']);
                    $loopStack[] = array('family' => 'foreach', 'elseSeen' => false, 'closed' => false, 'hadVar' => $hasElse ? $hadVar : null, 'bare' => !$hasElse);
                    continue;
                }
                if ($t['name'] === 'foreach-else') {
                    $feTop = end($loopStack);
                    if ($feTop !== null && isset($feTop['hadVar']) && $feTop['hadVar'] !== null) {
                        // 迭代标志判定：空 Traversable 也走空态分支（M4）
                        $emit(self::wrapCodeBlock($EOB, '}}if(!$' . $feTop['hadVar'] . '){'), $t['line']);
                    } else {
                        // 旧 1633：静态判定路径（无法物化时）沿用 }}else{
                        $emit(self::wrapCodeBlock($EOB, '}}else{'), $t['line']);
                    }
                    $loopStack[count($loopStack) - 1]['elseSeen'] = true;
                    continue;
                }
                if ($t['name'] === '/foreach') {
                    $top = array_pop($loopStack);
                    if ($top !== null && !empty($top['bare'])) {
                        // P3 裸形态：只闭 foreach——无守卫 if 可闭
                        $emit(self::wrapCodeBlock($EOB, '}'), $t['line']);
                    } elseif ($top !== null && $top['elseSeen']) {
                        $emit(self::getHeredocEnd($EOB) . "\r\n}" . self::getHeredocStart($EOB), $t['line']);
                    } else {
                        $emit(self::wrapCodeBlock($EOB, '}}'), $t['line']);
                    }
                    continue;
                }
                if ($t['name'] === 'for') {
                    // for-else 空态分支（v1.19.0 语义修正）：迭代标志与 foreach-else
                    // 同机制——标志在循环体首置真，for-else 据「零次迭代」判定空态。
                    // L1 复核修复：无 for-else 的块走裸 for（hadVar=null——
                    // 预扫描按需，与 P3 foreach 同口径；迭代标志唯一消费者是
                    // for-else 空态判定，无 else 时物化是纯浪费）
                    $forHadVar = isset($forHasElse[$tokIdx])
                        ? '__zpte_for_had_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__'
                        : null;
                    $emit(self::compileForOpen($t, $EOB, $forHadVar), $t['line']);
                    $loopStack[] = array('family' => 'for', 'elseSeen' => false, 'closed' => false, 'hadVar' => $forHadVar);
                    continue;
                }
                if ($t['name'] === 'for-else') {
                    // 空态分支（与 loop-else / foreach-else 统一）：闭循环体，按迭代
                    // 标志判定零次迭代。历史实现（旧 1636）把该标签当「循环结束
                    // 标记」——else 体在循环后无条件输出，与另两个兄弟语义相悖，
                    // 属实现偏差；提前跳出有专门方式（{break} 指令 / php 块 break）
                    $forTop = end($loopStack);
                    if ($forTop !== false && isset($forTop['hadVar']) && $forTop['hadVar'] !== null) {
                        $emit(self::wrapCodeBlock($EOB, '}if(!$' . $forTop['hadVar'] . '){'), $t['line']);
                    } else {
                        // 防御位（验证关闭时的孤立 for-else）：无迭代标志可依，
                        // 仅闭合当前块——退化为历史「循环结束标记」行为
                        $emit(self::wrapCodeBlock($EOB, '}'), $t['line']);
                    }
                    if (!empty($loopStack)) {
                        $loopStack[count($loopStack) - 1]['elseSeen'] = true;
                    }
                    continue;
                }
                if ($t['name'] === '/for') {
                    // 空态与否闭合形态相同：闭 for{ 或闭 if(!$had){
                    array_pop($loopStack);
                    $emit(self::wrapCodeBlock($EOB, '}'), $t['line']);
                    continue;
                }
                if ($t['name'] === '/switch') {
                    // M6：空 switch（从未出现 case/default）闭合块并重开 heredoc
                    $awaitFirst = $switchAwaiting;
                    $switchAwaiting = !empty($switchStack) ? array_pop($switchStack) : false;
                    if ($awaitFirst === true) {
                        // 开标签已经结束上一段 heredoc 且未重开：此处只需闭块 + 重开
                        $emit("\r\n}" . self::getHeredocStart($EOB), $t['line']);
                        continue;
                    }
                }
                $dirCode = self::compileDirectiveToken($t, $EOB, $tplDir, $cacheDir);
                if ($nativeMode && $dirCode === $t['raw']) {
                    // native 形态未知指令透传：原始标签按静态 HTML 发射
                    //（岛包装会把 HTML 当 PHP 解析）——parsePlugins 的插件
                    // 处理器按 staticIsland 契约（‹php›）在产物上接管
                    $nativeEmitHtml($dirCode, $t['line']);
                } else {
                    $emit($dirCode, $t['line']);
                }
            }
        }
        // v1.17.0 融合 EOF 检查：词法流消费完毕后栈非空 = 未闭合块——
        // 时机在 lastSourceMap 赋值/产物收尾之前（原诊断遍 EOF 语义等价）
        if (self::$enableValidation) {
            $fusionEofViolation = self::blockStackFinalize($blockStackState);
            if ($fusionEofViolation !== null) {
                self::haltStructured($fusionEofViolation, true);
            }
        }
        // quote 形态：尾部 flush——最后一段静态/输出累加器发射
        //（heredoc/nowdoc 形态累加器恒空，flush 空转）。必须先于
        // lastSourceMap 赋值：flush 发射的 echo 语句携带映射条目，
        // 先赋值会丢掉尾部映射（source map 空/行号缺失）
        $flushEcho();
        // native 形态：尾部闭岛——产物不得停在 PHP 岛内（尾部静态 HTML
        // 需要岛外上下文；且未闭合岛会让插件产物处理/运行时 include 错位）
        if ($nativeMode && $nativeInPhp) {
            $emitRaw(' ?>', null);
            $nativeInPhp = false;
        }
        self::$lastSourceMap = $sourceMap;
        // 产物收尾（旧 wrapContentWithHeredoc 尾部结束标记——终止最后一段 heredoc，
        // 且旧路径在阶段 12/13 之前它已存在于产物；quote 形态无 heredoc，
        // getHeredocEnd 返回空串，此行仅追加一个换行）。
        // native 形态：产物为 HTML+岛自包含序列，尾部换行在 HTML 模式下
        // 会成为字面输出（破坏字节一致）——不追加
        $out .= self::getHeredocEnd($EOB) . (self::productSyntaxNative() ? '' : "\r\n");
        $prodLine += 1;
        // 阶段 12: after 插件（产物字符串级编译，与旧流水线同一 parsePlugins 代码
        // 路径；未知指令 verbatim 后由插件处理器在产物上接管——插件 validators
        // 亦在此执行，执行点/次数与 parse 一致）
        if (!empty(self::$plugins['directives_after']) || !empty(self::$plugins['functions_after'])) {
            $out = self::parsePlugins($out, array(
                'directives' => self::$plugins['directives_after'],
                'functions' => self::$plugins['functions_after']
            ), $tplDir, $cacheDir, $EOB, $tplFileName);
        }
        // 阶段 13: 静态文本段逐字保真转义 + 未注册过滤器收尾诊断（旧代码原样）。
        // 必须在 after 插件之后：旧顺序是 12 插件（匹配未转义标签）→ 13 转义，
        // 走查期转义会破坏插件正则对标签内 $ 的匹配。
        // quote 形态：无 heredoc 状态机——单引号串 $ 天然安全，转义步骤
        // 整体跳过；未注册过滤器诊断保留（扫描产物中的遗留 {$var|filter}
        // 透传形态——raw 文本现位于单引号 echo 串内，正则同样命中）
        $heredocEndMarker = self::getHeredocEnd($EOB);
        $heredocStartMarker = self::getHeredocStart($EOB);
        if (self::productSyntaxNative()) {
            // native 形态：无 heredoc 状态机——静态 HTML 零转义，转义步骤
            // 整体跳过；未注册过滤器诊断保留。诊断范围 = HTML 区域
            //（‹php› 岛外）——岛内的 PHP 表达式（位或 |、数组 {} 等）
            // 不得参与匹配。按 ‹php› 朴素切分 HTML 游程（岛串内的
            // 定界符序列属病态模板，诊断宁可漏报不误报）
            $stage13Lq = preg_quote(ZPTE_DELIMITER_VAR_LEFT, '/');
            $stage13Rq = preg_quote(ZPTE_DELIMITER_VAR_RIGHT, '/');
            $stage13NoDelim = '[^' . preg_quote(ZPTE_DELIMITER_VAR_LEFT[0], '/') . preg_quote(ZPTE_DELIMITER_VAR_RIGHT[0], '/') . ']*';
            $strPat = '/' . $stage13Lq . '\$' . $stage13NoDelim . '\|(' . $stage13NoDelim . '+)' . $stage13Rq . '/';
            // HTML 游程切分：开标签进岛、闭合标签出岛（产物由编译器机器生成，
            // 岛标签形态已知；echo 守护岛字符串内无闭合标签序列）
            $nPos = 0;
            $nLen = strlen($out);
            $inPhp = false;
            $htmlStart = 0;
            while ($nPos < $nLen) {
                if (!$inPhp && substr($out, $nPos, 5) === '<?php') {
                    // 结算 HTML 游程 [htmlStart, nPos)
                    $html = substr($out, $htmlStart, $nPos - $htmlStart);
                    if ($html !== '' && preg_match_all($strPat, $html, $fm)) {
                        foreach ($fm[1] as $fchain) {
                            foreach (explode('|', $fchain) as $fname) {
                                $fname = trim($fname);
                                if ($fname !== '') {
                                    $unknownFilters[$fname] = true;
                                }
                            }
                        }
                    }
                    $inPhp = true;
                    $nPos += 5;
                    continue;
                }
                if ($inPhp && substr($out, $nPos, 2) === '?>') {
                    $inPhp = false;
                    $htmlStart = $nPos + 2;
                    $nPos += 2;
                    continue;
                }
                $nPos++;
            }
            if (!$inPhp && $htmlStart < $nLen) {
                $html = substr($out, $htmlStart);
                if (preg_match_all($strPat, $html, $fm)) {
                    foreach ($fm[1] as $fchain) {
                        foreach (explode('|', $fchain) as $fname) {
                            $fname = trim($fname);
                            if ($fname !== '') {
                                $unknownFilters[$fname] = true;
                            }
                        }
                    }
                }
            }
            if (!empty($unknownFilters)) {
                $firstName = self::escapeHaltHtml((string)key($unknownFilters));
                self::halt('未注册的过滤器: "' . $firstName . '"——需要加载 plugins/filters.php 或注册对应函数插件', true);
            }
            // 片段缓存后处理由调用方编排（applyPostStages），此处返回核心产物
            return $out;
        }
        if ($heredocEndMarker === '' && $heredocStartMarker === '') {
            // quote 形态：跳过 heredoc 拆分转义，仅做未注册过滤器诊断。
            // 诊断范围 = 单引号字符串字面量内容（静态文本所在）——编译
            // 产物 PHP 表达式（htmlspecialchars 位或 |、for 包装 {}）不
            // 得参与匹配（全产物扫描曾把 ENT_QUOTES | ENT_SUBSTITUTE 误
            // 报为过滤器链）。heredoc 形态由分段状态机天然隔离代码段。
            $stage13Lq = preg_quote(ZPTE_DELIMITER_VAR_LEFT, '/');
            $stage13Rq = preg_quote(ZPTE_DELIMITER_VAR_RIGHT, '/');
            $stage13NoDelim = '[^' . preg_quote(ZPTE_DELIMITER_VAR_LEFT[0], '/') . preg_quote(ZPTE_DELIMITER_VAR_RIGHT[0], '/') . ']*';
            $strPat = '/' . $stage13Lq . '\$' . $stage13NoDelim . '\|(' . $stage13NoDelim . '+)' . $stage13Rq . '/';
            $outLen = strlen($out);
            for ($si = 0; $si < $outLen; $si++) {
                if ($out[$si] !== "'") {
                    continue;
                }
                // 提取单引号串内容（\'、\\ 转义感知）
                $bodyStart = $si + 1;
                $si++;
                while ($si < $outLen && $out[$si] !== "'") {
                    if ($out[$si] === '\\') {
                        $si++;
                    }
                    $si++;
                }
                $body = substr($out, $bodyStart, $si - $bodyStart);
                if ($body !== '' && preg_match_all($strPat, $body, $fm)) {
                    foreach ($fm[1] as $fchain) {
                        foreach (explode('|', $fchain) as $fname) {
                            $fname = trim($fname);
                            if ($fname !== '') {
                                $unknownFilters[$fname] = true;
                            }
                        }
                    }
                }
            }
            if (!empty($unknownFilters)) {
                $firstName = self::escapeHaltHtml((string)key($unknownFilters));
                self::halt('未注册的过滤器: "' . $firstName . '"——需要加载 plugins/filters.php 或注册对应函数插件', true);
            }
            // 片段缓存后处理由调用方编排（applyPostStages），此处返回核心产物
            return $out;
        }
        $heredocParts = preg_split(
            '/(' . preg_quote($heredocEndMarker, '/') . '|' . preg_quote($heredocStartMarker, '/') . ')/',
            $out,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        if (count($heredocParts) > 1) {
            $segmentState = 'static'; // 首段必为静态文本
            foreach ($heredocParts as $pi => $part) {
                if ($part === $heredocEndMarker) {
                    $segmentState = 'code'; // 结束标记之后是指令生成的 PHP 代码
                } elseif ($part === $heredocStartMarker) {
                    $segmentState = 'static'; // 开始标记之后重新进入静态文本
                } elseif ('static' === $segmentState && '' !== $part) {
                    // 遗留的 {$var|filter}：未注册过滤器 → 编译期点名诊断
                    //（检测正则由 VAR 定界符常量驱动——历史硬编码 { }，
                    // 自定义 VAR 定界符组合的遗留管道同样要被点名）
                    $stage13Lq = preg_quote(ZPTE_DELIMITER_VAR_LEFT, '/');
                    $stage13Rq = preg_quote(ZPTE_DELIMITER_VAR_RIGHT, '/');
                    $stage13NoDelim = '[^' . preg_quote(ZPTE_DELIMITER_VAR_LEFT[0], '/') . preg_quote(ZPTE_DELIMITER_VAR_RIGHT[0], '/') . ']*';
                    if (preg_match_all('/' . $stage13Lq . '\$' . $stage13NoDelim . '?\|(' . $stage13NoDelim . '+)' . $stage13Rq . '/s', $part, $fm)) {
                        // 诊断准确性（L4 顺手修）：正则贪婪回溯会让链捕获只
                        // 得尾段（{$v|nosuch|lower} 抓 lower）——变量段改非
                        // 贪婪抓完整链；点名只收真正未注册的（查注册表过滤，
                        // 已注册段不再误报——历史对 {$v|nosuch|lower} 误报
                        // lower 而非 nosuch）
                        $registeredLower = array();
                        foreach (self::$plugins['functions_after'] as $regName => $_h) {
                            $registeredLower[strtolower($regName)] = true;
                        }
                        foreach ($fm[1] as $fchain) {
                            // L4 复核修复：统一顶层切分器（引号+括号栈感知）——
                            // 原裸 explode('|') 把回调括号内的位或段（如
                            // ($x | 2) 的 "2)"）误报为未注册过滤器
                            foreach (self::splitFilterChainTop($fchain) as $fname) {
                                $fname = trim($fname);
                                // 过滤器名 = 首个冒号之前（参数不参与点名）
                                $colon = strpos($fname, ':');
                                if ($colon !== false) {
                                    $fname = trim(substr($fname, 0, $colon));
                                }
                                if ($fname !== '' && !isset($registeredLower[strtolower($fname)])) {
                                    $unknownFilters[$fname] = true;
                                }
                            }
                        }
                    }
                    if (self::productSyntaxNowdoc()) {
                        // nowdoc 逐字：零转义（$ 与 \ 均字面；EOB 为内容
                        // 哈希标识，静态文本含 EOB 序列的概率可忽略且由
                        // 唯一性兜底——与 heredoc 同款防护）
                        $heredocParts[$pi] = $part;
                    } else {
                        // heredoc 逐字保真转义：先转义反斜杠再转义 $（防
                        // 插值与转义序列解释）。插值语义自 v1.14.0 起已
                        // 退役——此转义纯为形态保真
                        $escapedPart = str_replace('\\', '\\\\', $part);
                        $heredocParts[$pi] = preg_replace('/\$/', '\\\\$', $escapedPart);
                    }
                }
            }
            $out = implode('', $heredocParts);
        }
        if (!empty($unknownFilters)) {
            $firstName = self::escapeHaltHtml((string)key($unknownFilters));
            self::halt('未注册的过滤器: "' . $firstName . '"——需要加载 plugins/filters.php 或注册对应函数插件', true);
        }
        // 片段缓存后处理由调用方编排（applyPostStages），此处返回核心产物
        return $out;
    }

    /**
     * 提取指令参数：跳过指令名与其后空白（旧流水线 \s+ 语义），保留其余原文
     */
    private static function directiveArg($t, $nameLen)
    {
        $body = $t['body'];
        $rest = substr($body, $nameLen);
        return ltrim($rest);
    }

    /**
     * switch 家族代码：case/default/break-case/break-default
     *
     * @param array $t directive token
     * @param string $EOB End Of Block 标识符
     * @param bool $bare 首个 case 形态（不带 heredoc 结束标记前缀）
     * @return string PHP 代码片段
     */
    private static function switchFamilyCode($t, $EOB, $bare = false)
    {
        $name = $t['name'];
        // M6：switch 体首个分支若是 break-case/break-default，前置 break 非法——
        // 降级为普通 case/default（无前置分支可跳出），语义等价且产物合法
        $lead = $bare ? '' : 'break;';
        if ($name === 'case') {
            $caseExpr = self::directiveArg($t, 5);
            // F-08：case 表达式编译期语法校验
            self::assertExpressionSyntax('switch (0) { case ' . $caseExpr . ': }', $t['line'], "'case' 表达式");
            $code = 'case ' . $caseExpr . ':';
        } elseif ($name === 'default') {
            $code = 'default:';
        } elseif ($name === 'break-case') {
            $caseExpr = self::directiveArg($t, 11);
            self::assertExpressionSyntax('switch (0) { case ' . $caseExpr . ': }', $t['line'], "'break-case' 表达式");
            $code = $lead . 'case ' . $caseExpr . ':';
        } else {
            $code = $lead . 'default:';
        }
        if ($bare) {
            return "\r\n" . $code;
        }
        return self::wrapCodeBlock($EOB, $code);
    }

    /**
     * 循环栈弹栈恢复代码（旧阶段 5.4/5.5 同款 + M1 父级元数据恢复）
     *
     * 弹出当前循环对象并恢复父循环到 $_zpte_loop；本编译单元最外层循环
     * 结束时恢复进入本单元前的 $_zpte_loop（子模板/片段缓存块不得清掉
     * 父模板的循环元数据），进入时不存在才 unset。
     */
    private static function loopStackPopCode($loopStackVar, $loopSavedVar)
    {
        // 单名恢复：$_zpte_loop
        // 快照为 null 时 unset 循环元数据变量
        return 'array_pop($' . $loopStackVar . ');'
            . 'if(count($' . $loopStackVar . ')>0){$_zpte_loop=end($' . $loopStackVar . ');}'
            . 'elseif(isset($' . $loopSavedVar . ')&&$' . $loopSavedVar . '!==null){$_zpte_loop=$' . $loopSavedVar . ';}'
            . 'else{unset($_zpte_loop);}';
    }

    /**
     * loop 开标签格式探测（编译与 validate 共用）
     *
     * M14：格式探测必须作用在「数据源表达式之后」的尾部片段上——
     * 历史实现直接对整段（表达式 + 格式）套正则，字符串字面量里的
     * " as " 会被当成格式分隔符，生成非法或错位的 PHP。
     *
     * @param array $t directive token
     * @return array|null array('expr'=>数据源表达式, 'tail'=>尾部片段,
     *                      'format'=>1..6, 'matches'=>正则捕获) 或 null（六格式都不匹配）
     * @access private
     * @static
     */
    private static function parseLoopOpenParts($t)
    {
        $body = $t['body'];
        $rest = self::directiveArg($t, 4);
        $expr = self::extractLoopExpression($body, 5);
        if ($expr === null || $expr === '') {
            return null;
        }
        // 尾部片段：rest 以表达式开头（directiveArg 已 ltrim），去掉表达式本体
        $tail = '';
        if (strpos($rest, $expr) === 0) {
            $tail = trim(substr($rest, strlen($expr)));
        } else {
            // 兼容历史形态（表达式提取与 rest 起点不完全对齐时按首次出现切分）
            $pos = strpos($rest, $expr);
            if ($pos !== false) {
                $tail = trim(substr($rest, $pos + strlen($expr)));
            }
        }
        if ($tail === '') {
            return null;
        }
        // 格式1: loop X AS $k => $v
        if (preg_match('/^AS\s+(\S+)\s*=>\s*(\S+)$/i', $tail, $m)) {
            return array('expr' => $expr, 'tail' => $tail, 'format' => 1, 'matches' => $m);
        }
        // 格式2: loop X AS $v
        if (preg_match('/^AS\s+(\S+)$/i', $tail, $m)) {
            return array('expr' => $expr, 'tail' => $tail, 'format' => 2, 'matches' => $m);
        }
        // 格式3: loop X AS $k $v
        if (preg_match('/^AS\s+(\S+)\s+(\S+)$/i', $tail, $m)) {
            return array('expr' => $expr, 'tail' => $tail, 'format' => 3, 'matches' => $m);
        }
        // 格式4: loop X $k => $v
        if (preg_match('/^(\S+)\s*=>\s*(\S+)$/', $tail, $m)) {
            return array('expr' => $expr, 'tail' => $tail, 'format' => 4, 'matches' => $m);
        }
        // 格式5: loop X $k $v（键值必须是 $ 变量，旧同款校验）
        if (preg_match('/^(\S+)\s+(\S+)$/', $tail, $m)) {
            if (preg_match('/^\$[a-zA-Z_][a-zA-Z0-9_]*$/', $m[1]) && preg_match('/^\$[a-zA-Z_][a-zA-Z0-9_]*$/', $m[2])) {
                return array('expr' => $expr, 'tail' => $tail, 'format' => 5, 'matches' => $m);
            }
        }
        // 格式6: loop X $v（值必须是 $ 变量，单行）
        if (preg_match('/^(\S+)$/', $tail, $m)) {
            if (preg_match('/^\$[a-zA-Z_][a-zA-Z0-9_]*$/', $m[1])) {
                return array('expr' => $expr, 'tail' => $tail, 'format' => 6, 'matches' => $m);
            }
        }
        return null;
    }

    /**
     * loop 开标签编译：六格式探测 + 表达式提取 + 物化/栈初始化
     *
     * M14：格式探测必须作用在「数据源表达式之后」的尾部片段上——
     * 历史实现直接对整段（表达式 + 格式）套正则，字符串字面量里的
     * " as " 会被当成格式分隔符，生成非法或错位的 PHP。
     * 表达式本身由 extractLoopExpression（字符串/括号感知）提取。
     *
     * @return string|null 生成的 PHP 代码；六格式都不匹配时 null（调用方原样保留）
     */
    private static function compileLoopOpen($t, $EOB, $loopStackVar, $loopSavedVar)
    {
        $parts = self::parseLoopOpenParts($t);
        if ($parts === null) {
            return null;
        }
        $expr = $parts['expr'];
        $m = $parts['matches'];
        $body = $t['body'];
        switch ($parts['format']) {
            case 1:
                return self::processLoopDirective(array($body, 'loop', $expr, $m[1], $m[2]), true, $EOB, $loopStackVar, $loopSavedVar);
            case 2:
                return self::processLoopDirective(array($body, 'loop', $expr, $m[1]), false, $EOB, $loopStackVar, $loopSavedVar);
            case 3:
                return self::processLoopDirective(array($body, 'loop', $expr, $m[1], $m[2]), true, $EOB, $loopStackVar, $loopSavedVar);
            case 4:
                return self::processLoopDirective(array($body, 'loop', $expr, $m[1], $m[2]), true, $EOB, $loopStackVar, $loopSavedVar);
            case 5:
                return self::processLoopDirective(array($body, 'loop', $expr, $m[1], $m[2]), true, $EOB, $loopStackVar, $loopSavedVar);
            case 6:
                return self::processLoopDirective(array($body, 'loop', $expr, $m[1]), false, $EOB, $loopStackVar, $loopSavedVar);
        }
        return null;
    }

    /**
     * for 开标签编译（F-07/F-08 诊断文案与历史实现逐字一致）
     *
     * $hadVar 非 null 时引入迭代标志——for-else 空态分支的判定依据，与
     * foreach-else 的 hadVar 同机制：
     *   $had=false; for(表达式){ $had=true; …循环体… } if(!$had){ …else 体… }
     * 标志在循环体首置真 → 「零次迭代」即空态（首迭代即 {break} 不算空态——
     * 提前跳出不走 else）。
     *
     * @param array $t directive token
     * @param string $EOB End Of Block 标识符
     * @param string|null $hadVar 迭代标志变量名（不含 $）；null = 不带标志
     * @return string 编译产物 PHP 代码
     * @access private
     * @static
     */
    private static function compileForOpen($t, $EOB, $hadVar)
    {
        $body = $t['body'];
        if (!preg_match('/^for\s/i', $body)) {
            // F-07：开标签缺参数不得静默原样
            self::halt('模板语法错误：\'for\' 指令缺少循环表达式（第 ' . $t['line'] . ' 行）——用法 <!--{for $i = 0; $i < $n; $i++}-->...<!--{/for}-->', true);
        }
        $forExpr = substr($body, 4);
        // F-08：for 三段式表达式编译期语法校验
        self::assertExpressionSyntax('for (' . $forExpr . '){}', $t['line'], "'for' 循环表达式");
        if ($hadVar !== null) {
            $had = '$' . $hadVar;
            return self::wrapCodeBlock($EOB, $had . '=false;for(' . $forExpr . '){' . $had . '=true;');
        }
        return self::wrapCodeBlock($EOB, 'for(' . $forExpr . '){');
    }

    /**
     * foreach 开标签编译（M2/M4/M5）
     *
     * - 数据源表达式只求值一次（历史实现守卫里出现 3 次 + foreach 1 次）；
     * - 数据源与 as 目标用引号/括号感知扫描拆分（含空格函数调用、
     *   字符串键 "$a['x y']" 不再被 \S+ 截断）；
     * - 引入迭代标志：空 Traversable 也能正确进入 foreach-else。
     *
     * 无法安全拆分时返回 null（调用方回退旧编译路径）。
     *
     * @param array $t directive token
     * @param string $EOB End Of Block 标识符
     * @param string $hadVar 迭代标志变量名（不含 $）
     * @return string|null
     * @access private
     * @static
     */
    private static function compileForeachOpen($t, $EOB, $hadVar, $hasElse = true)
    {
        $body = $t['body'];
        if (!preg_match('/^foreach\s/i', $body)) {
            return null;
        }
        $expr = trim(substr($body, 8));
        $split = self::splitForeachExpression($expr);
        if ($split === null) {
            return null;
        }
        $source = $split[0];
        $tail = $split[1];
        if ($source === '' || $tail === '') {
            return null;
        }
        if (strpos($tail, '&') !== false) {
            // 引用遍历（as &$v / as $k => &$v）：守卫与 foreach 均用原始
            // 表达式——物化副本会使引用绑定到 COW 副本、写回调用方数组
            // 丢失；循环体首插入迭代标志，foreach-else 空态语义与主路径
            // 统一（空 Traversable 也走 else）。守卫+foreach 双求值为
            // 静态分支既有属性。
            self::assertExpressionSyntax('foreach (' . $source . ' as ' . $tail . '){}', $t['line'], "'foreach' 循环表达式");
            if (!$hasElse) {
                // P3：块内无 foreach-else——裸引用遍历。
                // had 标志/守卫的唯一消费者是 foreach-else 空态判定；
                // PHP 原生 foreach 直接支持数组与 Traversable 的引用绑定
                return self::wrapCodeBlock($EOB, 'foreach (' . $source . ' as ' . $tail . '){');
            }
            $had = '$' . $hadVar;
            return self::wrapCodeBlock($EOB, $had . '=false;'
                . 'if((is_array(' . $source . ')&&sizeof(' . $source . ')>0)||' . $source . ' instanceof Traversable){'
                . 'foreach(' . $source . ' as ' . $tail . '){' . $had . '=true;');
        }
        // F-08：物化形态同样做编译期语法校验（数据源/as 目标非法在此拦截）
        self::assertExpressionSyntax('foreach (' . $source . ' as ' . $tail . '){}', $t['line'], "'foreach' 循环表达式");
        if (!$hasElse) {
            // P3：块内无 foreach-else——裸 foreach。
            // had 标志 + 源物化 + is_array/sizeof/instanceof 守卫的唯一
            // 消费者是 foreach-else 空态判定；PHP 原生 foreach 支持数组
            // 与 Traversable——无谓词时全部省略（200KB 合成模板 239 单元
            // ≈ 2600 条多余语句，实测渲染 -0.1~0.15ms）
            return self::wrapCodeBlock($EOB, 'foreach (' . $source . ' as ' . $tail . '){');
        }
        $srcVar = '$__zpte_fe_src_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__';
        $had = '$' . $hadVar;
        return self::wrapCodeBlock($EOB, $had . '=false;'
            . $srcVar . '=(' . $source . ');'
            . 'if((is_array(' . $srcVar . ')&&sizeof(' . $srcVar . ')>0)||' . $srcVar . ' instanceof Traversable){'
            . 'foreach(' . $srcVar . ' as ' . $tail . '){' . $had . '=true;');
    }

    /**
     * 拆分 foreach 表达式为「数据源」与「as 目标」
     *
     * 顶层（括号深度 0、字符串之外）查找首个 as 关键字；字符串字面量
     * 与括号内的 " as " 不参与切分。无法拆分返回 null。
     *
     * @param string $expr 形如 "$list as $k => $v" 的表达式
     * @return array|null array(数据源, as 目标) 或 null
     * @access private
     * @static
     */
    private static function splitForeachExpression($expr)
    {
        $len = strlen($expr);
        $depth = 0;
        $inString = false;
        $stringChar = '';
        for ($i = 0; $i < $len; $i++) {
            $char = $expr[$i];
            if ($inString) {
                if ($char === '\\') {
                    $i++;
                    continue;
                }
                if ($char === $stringChar) {
                    $inString = false;
                    $stringChar = '';
                }
                continue;
            }
            if ($char === '"' || $char === "'") {
                $inString = true;
                $stringChar = $char;
                continue;
            }
            if ($char === '(' || $char === '[' || $char === '{') {
                $depth++;
                continue;
            }
            if ($char === ')' || $char === ']' || $char === '}') {
                $depth--;
                continue;
            }
            if ($depth === 0 && ($char === ' ' || $char === "\t" || $char === "\r" || $char === "\n")) {
                $m = array();
                if (preg_match('/\G\s+as\s+/i', $expr, $m, 0, $i)) {
                    return array(trim(substr($expr, 0, $i)), trim(substr($expr, $i + strlen($m[0]))));
                }
            }
        }
        return null;
    }

    /**
     * 过滤器管道 token 编译入口（token 编译器专用）
     *
     * @param string $raw 形如 {$var|filter} 的原始 token 文本
     * @param string $EOB End Of Block 标识符
     * @return array array(是否匹配已注册过滤器链, 编译代码)
     * @access private
     * @static
     */
    private static function compileFilterPipe($raw, $EOB, $escCtx = null, $line = 0)
    {
        $functions = self::$plugins['functions_after'];
        if (empty($functions)) {
            return array(false, '');
        }
        // L4 复核修复：链匹配从正则改为统一顶层切分器（splitFilterChainTop）——
        // 原链正则参数部分 [^|}] 排除 |，回调/实参括号内的位运算（如
        // {$v|map:fn($x) => ($x | 2)}）匹配失败被误判"未注册"原文保留，
        // 阶段 13 裸 explode 又误报链尾段为未注册过滤器。
        // 结构：{expr|filter[:params]|filter2...}——expr 到顶层 | 为止
        // （引号/括号感知），链逐段查注册表（与旧正则同语义：首段必须
        // 是注册过滤器，全链注册才接管编译；任一未注册 → 原文保留给
        // 阶段 13 点名）。
        $lq = ZPTE_DELIMITER_VAR_LEFT;
        $rq = ZPTE_DELIMITER_VAR_RIGHT;
        $lLen = strlen($lq);
        $rLen = strlen($rq);
        if (substr($raw, 0, $lLen) !== $lq || substr($raw, -$rLen) !== $rq) {
            return array(false, '');
        }
        $body = substr($raw, $lLen, strlen($raw) - $lLen - $rLen);
        // expr 与链的切分：首个顶层 |（引号/括号感知）
        $segments = self::splitFilterChainTop($body);
        if (count($segments) < 2) {
            return array(false, '');
        }
        // expr 合法性（F-10 同口径：$ / 引号 / 数字开头——裸标识符属静态文本）
        $expr = trim(array_shift($segments));
        if ($expr === '' || !preg_match('/^(?:\$|[\'"]|[0-9])/', $expr)) {
            return array(false, '');
        }
        // 链上每个过滤器的名称必须在注册表（不分大小写，与旧正则 /i 同语义）
        $lowerMap = array();
        foreach ($functions as $fname => $_h) {
            $lowerMap[strtolower($fname)] = true;
        }
        foreach ($segments as $seg) {
            $colon = strpos($seg, ':');
            $fname = trim($colon === false ? $seg : substr($seg, 0, $colon));
            if ($fname === '' || !isset($lowerMap[strtolower($fname)])) {
                return array(false, '');
            }
        }
        return array(true, self::compileFilterMatch($expr, implode('|', $segments), $EOB, array('functions' => $functions), $escCtx, $line));
    }

    /**
     * if/elseif 指令体解析（is 测试转换后形态，编译与 validate 共用）
     *
     * is 测试语法经 convertIsTests 在同一原始标签上转换，再从转换结果
     * 取指令体——逐字一致保证（编译产物与 validate 诊断同一表达式）。
     *
     * @param array $t directive token
     * @return string 最终指令体
     * @access private
     * @static
     */
    private static function resolveIfFamilyBody($t)
    {
        $body = $t['body'];
        $raw = $t['raw'];
        $converted = self::convertIsTests($raw);
        if ($converted !== $raw) {
            $leftC = ZPTE_DELIMITER_LOGIC_LEFT;
            $rightC = ZPTE_DELIMITER_LOGIC_RIGHT;
            if (substr($converted, 0, strlen($leftC)) === $leftC
                && substr($converted, -strlen($rightC)) === $rightC
            ) {
                $body = trim(substr($converted, strlen($leftC), -strlen($rightC)));
            }
        }
        return $body;
    }

    /**
     * 单个指令 token → PHP 代码（逐字对照旧流水线各阶段替换串）
     *
     * 未知指令（含插件指令）原样静态保留——旧流水线不匹配时同样留在
     * heredoc 静态文本中，插件契约不受影响。
     */
    private static function compileDirectiveToken($t, $EOB, $tplDir, $cacheDir)
    {
        $name = $t['name'];
        $body = $t['body'];
        switch ($name) {
            case 'if':
            case 'elseif':
                // is 测试语法：与旧流水线共用 convertIsTests 同一转换代码路径
                //（在原始标签上转换，再从转换结果取表达式——逐字一致保证）
                $body = self::resolveIfFamilyBody($t);
                // body 前缀剥离用 /i（2026-12-03）：lexer 对指令名小写化（/si
                // 流水线），body 保持原样——大写书写（IF $a）此前在这里按小写
                // 匹配失败，开指令 halt「缺少条件表达式」、SET/TEMPLATE/INCLUDE
                // 类静默穿透为字面文本（fail-silent）。同类 11 处已全部加 /i。
                if ($name === 'if' && preg_match('/^if\s/i', $body)) {
                    $ifExpr = substr($body, 3);
                    // F-08：条件表达式编译期语法校验（非法表达式曾直接拼进产物）
                    self::assertExpressionSyntax('if (' . $ifExpr . '){}', $t['line'], "'if' 条件表达式");
                    return self::wrapCodeBlock($EOB, 'if (' . $ifExpr . '){');
                }
                if ($name === 'elseif' && preg_match('/^elseif\s/i', $body)) {
                    $elseifExpr = substr($body, 7);
                    self::assertExpressionSyntax('if (' . $elseifExpr . '){}', $t['line'], "'elseif' 条件表达式");
                    return self::wrapCodeBlock($EOB, '}elseif (' . $elseifExpr . '){');
                }
                // F-07：开标签缺参数不得静默原样——闭合标签仍编译会致括号失衡
                self::halt('模板语法错误：\'' . $name . '\' 指令缺少条件表达式（第 ' . $t['line'] . ' 行）——用法 <!--{' . $name . ' $condition}-->...<!--{/if}-->', true);
                break;
            case 'else':
                // body 大小写不敏感（2026-12-03 补口）：lexer 对指令名小写化、
                // body 保持原样——ELSE/Else 此前在 === 'else' 处按小写匹配
                // 失败，静默穿透为字面文本（同类 11 处 /i 的 === 漏网角）
                if (strtolower($body) === 'else') {
                    // 旧替换串 "}else{"（捕获组 \1 = else 字面量）
                    return self::wrapCodeBlock($EOB, '}else{');
                }
                break;
            case '/if':
                return self::wrapCodeBlock($EOB, '}');
            case 'for':
                // 通用形态（无迭代标志）；编译主循环的 for 走 compileForOpen($hadVar)
                // ——for-else 空态分支依据同一实现的带标志形态
                return self::compileForOpen($t, $EOB, null);
            case '/for':
                return self::wrapCodeBlock($EOB, '}');
            case 'foreach':
                if (preg_match('/^foreach\s/i', $body)) {
                    $foreachExpr = trim(substr($body, 8));
                    // F-08：foreach 表达式编译期语法校验（缺 as 等形态在此拦截）
                    self::assertExpressionSyntax('foreach (' . $foreachExpr . '){}', $t['line'], "'foreach' 循环表达式");
                    if (preg_match('/^(\S+)\s+as\s+/i', $foreachExpr, $arrMatch)) {
                        $arrVar = $arrMatch[1];
                        return self::wrapCodeBlock($EOB, 'if ((is_array(' . $arrVar . ')&&sizeof(' . $arrVar . ')>0)||' . $arrVar . ' instanceof Traversable){foreach(' . $foreachExpr . '){');
                    }
                    return self::wrapCodeBlock($EOB, 'foreach(' . $foreachExpr . '){');
                }
                // F-07：开标签缺参数不得静默原样
                self::halt('模板语法错误：\'foreach\' 指令缺少循环表达式（第 ' . $t['line'] . ' 行）——用法 <!--{foreach $arr as $v}-->...<!--{/foreach}-->', true);
                break;
            case '/foreach':
                return self::wrapCodeBlock($EOB, '}}');
            case 'php':
                return self::wrapCodeBlock($EOB, $t['body'] . ';');
            case 'set':
                if (preg_match('/^set\s/i', $body)) {
                    $setStmt = substr($body, 4);
                    // F-08：set 赋值语句编译期语法校验
                    self::assertExpressionSyntax($setStmt . ';', $t['line'], "'set' 赋值表达式");
                    return self::wrapCodeBlock($EOB, $setStmt . ';');
                }
                break;
            case 'template':
                if (preg_match('/^template\s/i', $body)) {
                    $rest = substr($body, 9);
                    if (preg_match('/([^\}\s]+)/', $rest, $am)) {
                        $arg = $am[1];
                    // 引号文件名剥离（v1.17.0，与 compileIncludeToken 同款）：
                    // 文档规范不引号，带引号书写此前把引号当文件名字面量
                    self::stripTemplateArgQuotes($arg);
                        // V2-13：编译期即拒绝 NUL/超长模板名（运行期 outCache 仍复核）
                        self::validateTemplateName($arg);
                        // with= 传参（v1.12.0）：文件名后的 with= 表达式
                        //（不透明 PHP 串——短数组 ["k"=>v] 无 } 歧义；含 } 的
                        // 表达式如闭包不可用，改用变量传递）
                        // only 修饰（v1.12.0）：尾部 only 关键字——隔离模式，
                        // 不继承调用方上下文（with only 只传 with；裸 only 空上下文）
                        // 必须先剥离再解析 with，否则 only 被吞进 with 表达式
                        $onlyMode = false;
                        if (preg_match('/\s+only\s*$/s', $rest)) {
                            $onlyMode = true;
                            $rest = preg_replace('/\s+only\s*$/s', '', $rest);
                        }
                        $withExpr = null;
                        if (preg_match('/\bwith\s*=\s*(.+)$/is', $rest, $wm)) {
                            $withExpr = trim($wm[1]);
                            // F-08 对齐：with 表达式编译期语法检查——坏表达式
                            // 给指令级诊断（历史静默直达产物，parse 路径连
                            // 产物级检查都不拦，渲染期才 ParseError）。
                            // 注意补分号：TOKEN_PARSE 对未完结语句抛
                            // ParseError，合法形态会被误判非法
                            self::assertExpressionSyntax('(array)(' . $withExpr . ');', $t['line'], "'template' 指令 with 传参表达式");
                        } elseif (preg_match('/\bwith(?=\s|[\[\{\(]|$)/i', substr($rest, strlen($am[1])))) {
                            // 缺等号形态（with [...] / with {...}）：历史静默
                            // 丢失传参 → 渲染期 Undefined 变量（误导诊断）——
                            // 显式 halt（对齐"错就是错"契约：不发明无等号语法
                            // 糖）。扫描范围剔除文件名 token（with.htm 不误
                            // 伤）；前瞻限定独立词形（backup/with.txt 的路径
                            // 词形不误伤——with 后必须跟空白/开括号/行尾）
                            self::halt('模板语法错误：\'template\' 指令 with 传参缺少 "="（第 ' . $t['line'] . ' 行）——正确形态 <!--{template sub.htm with=["k" => $v]}-->；注意 {"k" => $v} 花括号数组不是合法 PHP 语法', true);
                        }
                        $md5 = 'zte' . self::$compileSeqPrefix . '_' . (self::$compileSeq++);
                        // M19：only 模式隔离调用方上下文，但 siteConf 是引擎内部配置；
                        // 非沙箱下保留注入（沙箱下不注入——V2-09 防内部路径泄露）
                        $onlySiteConfExpr = 'array()';
                        if (empty(self::siteConfValue('tpl_sandbox'))) {
                            $onlySiteConfExpr = "array('siteConf'=>isset(\$siteConf)?\$siteConf:(isset(\$GLOBALS['siteConf'])?\$GLOBALS['siteConf']:array()))";
                        }
                        $vExp = var_export($arg, true);
                        $tplDirExp = var_export($tplDir, true);
                        $cacheDirExp = var_export($cacheDir, true);
                        $paramsMsg = var_export($arg . ', ' . $tplDir . ', ' . $cacheDir, true);
                        $includeCode = "\$tpl_{$md5} = Zpte::outCache({$vExp}, {$tplDirExp}, {$cacheDirExp});"
                            . "if(empty(\$tpl_{$md5})){Zpte::halt('template file: ' . \$tpl_{$md5} . '; gettype: ' . gettype(\$tpl_{$md5}) . '; params:' . {$paramsMsg});}"
                            // D-07：产物在 outCache 返回后被并发删除（清缓存窗口）——
                            // require 前 is_file 复检，缺失重编译一次，仍缺失明确 halt
                            //（历史直接 require：E_COMPILE_ERROR 不可捕获，进程终止）。
                            // 复检前 clearstatcache——PHP stat 缓存会让 is_file 对
                            // 已删除文件返回陈旧 true
                            . "clearstatcache(true, \$tpl_{$md5});"
                            . "if(!is_file(\$tpl_{$md5})){\$tpl_{$md5} = Zpte::outCache({$vExp}, {$tplDirExp}, {$cacheDirExp});}"
                            . "if(!is_file(\$tpl_{$md5})){Zpte::halt('模板编译产物缺失（并发清缓存竞态，重试后仍不存在）：' . \$tpl_{$md5}, true);}"
                            // D-08：运行期包含栈（环/深度检测）——push 后 try/finally
                            // 保证异常路径同样出栈（PHP 5.5+ finally，5.6 矩阵可用）
                            . "Zpte::pushTemplateInclude(\$tpl_{$md5}, {$vExp});"
                            . "try{"
                            . ($withExpr !== null
                                // 上下文继承 + with 覆盖（with 优先），独立作用域
                                // include——with 变量不泄漏回调用方作用域；
                                // only 模式不合并上下文（只传 with + siteConf）
                                ? ($onlyMode
                                    ? "\$__zpte_with_{$md5}__ = array_merge(" . $onlySiteConfExpr . ", (array)(" . $withExpr . "));"
                                    : "\$__zpte_with_{$md5}__ = array_merge(get_defined_vars(), (array)(" . $withExpr . "));")
                                . "\${$md5} = Zpte::includeCompiledWithVars(\$tpl_{$md5}, \$__zpte_with_{$md5}__);"
                                : ($onlyMode
                                    // 裸 only：仅站内配置 + 空上下文隔离包含
                                    ? "\${$md5} = Zpte::includeCompiledWithVars(\$tpl_{$md5}, " . $onlySiteConfExpr . ");"
                                    : "\${$md5} = require \$tpl_{$md5};"))
                            . "}finally{Zpte::popTemplateInclude();}"
                            . "if(\${$md5}===false){Zpte::halt('template file: ' . {$tplDirExp} . {$vExp} . '<br><br>include compiled file failed.', true);}";
                        return self::wrapCodeBlock($EOB, $includeCode);
                    }
                }
                break;
            case 'include':
                if (preg_match('/^include\s/i', $body)) {
                    return self::compileIncludeToken($t, $EOB, $tplDir, 'include');
                }
                break;
            case 'include_once':
                if (preg_match('/^include_once\s/', $body)) {
                    return self::compileIncludeToken($t, $EOB, $tplDir, 'include_once');
                }
                break;
            case 'case':
                if (substr($body, 0, 5) === 'case ') {
                    return self::wrapCodeBlock($EOB, 'case ' . substr($body, 5) . ':');
                }
                break;
            case 'default':
                if ($body === 'default') {
                    return self::wrapCodeBlock($EOB, 'default:');
                }
                break;
            case 'break-case':
                if (substr($body, 0, 11) === 'break-case ') {
                    return self::wrapCodeBlock($EOB, 'break;case ' . substr($body, 11) . ':');
                }
                break;
            case 'break-default':
                if ($body === 'break-default') {
                    return self::wrapCodeBlock($EOB, 'break;default:');
                }
                break;
            case 'break':
                if ($body === 'break') {
                    return self::wrapCodeBlock($EOB, 'break;');
                }
                break;
            case 'continue':
                if ($body === 'continue') {
                    return self::wrapCodeBlock($EOB, 'continue;');
                }
                break;
            case '/switch':
                return self::wrapCodeBlock($EOB, '}');
        }
        // 未知/不匹配形态：原样静态保留（旧流水线不匹配时同样留在 heredoc；
        // 转义由阶段 13 收尾统一处理）。
        // quote 形态：无 heredoc 可依附——单引号 echo 发射（$ 天然安全，
        // 转义仅 \ 与 '；阶段 13 的 heredoc 转义在 quote 形态不参与）
        if (self::productSyntaxQuote()) {
            return "echo '" . str_replace(array('\\', "'"), array('\\\\', "\\'"), $t['raw']) . "';\n";
        }
        return $t['raw'];
    }

    /**
     * include / include_once 编译：路径边界校验 + 包含
     *
     * 历史实现直接 `include "tplDir" . 参数`，`../` 可读取并执行模板目录
     * 之外的任意文件（../evil.php、../../../../etc/hosts）。现与 template
     * 指令同一 realpath 边界语义：
     *   - 静态参数编译期校验（越界立即 halt，诊断含模板行号）；
     *   - 运行期再复核一次（缓存产物 + 动态参数 $f 形态仍需防穿越）。
     *
     * @param array $t directive token
     * @param string $EOB End Of Block 标识符
     * @param string $tplDir 模板目录（规范化后）
     * @param string $keyword include / include_once
     * @return string|null 生成的 PHP 代码；参数为空时 null（调用方原样保留）
     * @access private
     * @static
     */
    /**
     * 引号文件名剥离（v1.17.0，引用传递就地修改）
     *
     * 文档规范为不引号形态（include helper.php），但带引号书写
     * （include "helper.php"）自然合理——此前引号被当路径字面量拼进
     * include 路径（tpl/"helper.php"）运行期 include 失败。剥离成对
     * 首尾引号；动态表达式（$ 开头）引号内变量引用语义不变
     *
     * @param string &$arg 指令参数（就地剥离）
     * @access private
     * @static
     */
    private static function stripTemplateArgQuotes(&$arg)
    {
        if (strlen($arg) >= 2 && (($arg[0] === '"' && $arg[strlen($arg) - 1] === '"') || ($arg[0] === "'" && $arg[strlen($arg) - 1] === "'"))) {
            $arg = trim(substr($arg, 1, -1));
        }
    }

    private static function compileIncludeToken($t, $EOB, $tplDir, $keyword)
    {
        $arg = trim(substr($t['body'], strlen($keyword) + 1));
        if ('' === $arg) {
            return null;
        }
        self::stripTemplateArgQuotes($arg);
        // 边界目录：tplDir 为空时以当前工作目录为界（历史相对 cwd 语义）
        $baseDir = '' !== $tplDir ? $tplDir : getcwd() . DIRECTORY_SEPARATOR;
        $var = '__zpte_inc_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__';
        if (strpos($arg, '$') === false) {
            // 静态路径：编译期即判定，越界在编译期点名失败
            $target = $tplDir . $arg;
            if (!self::isTemplatePathInTplDir($target, $baseDir) || !self::isLexicalPathInBase($target, $baseDir)) {
                self::halt('include 路径越界（模板目录之外，第 ' . $t['line'] . ' 行）：' . self::escapeHaltHtml($arg), true);
            }
            $pathExpr = var_export($target, true);
        } else {
            // 动态路径：产物中拼接，交由运行期边界复核；
            // 表达式语法先校验（F-08 同款——fuzz D-1：`{include $a b c}` 的
            // 非法表达式曾直通产物致 PHP Parse error 致命而非引擎诊断）
            self::assertExpressionSyntax('(' . $arg . ');', $t['line'], "'include' 路径表达式");
            $pathExpr = var_export($tplDir, true) . ' . (' . $arg . ')';
        }
        $base = realpath($baseDir);
        if ($base === false) {
            $base = rtrim($baseDir, '/\\');
        }
        $base = rtrim($base, '/\\');
        // 运行期复核：realpath 消解 ../ 与符号链接后，必须位于边界目录内；
        // 目标不存在时保持历史 include 语义（PHP warning，不中断渲染）
        $code = '$' . $var . ' = ' . $pathExpr . ';'
            . '$' . $var . 'real = realpath($' . $var . ');'
            . 'if ($' . $var . 'real !== false) {'
            . 'if (!Zpte::isRuntimePathWithinBase($' . $var . 'real, ' . var_export($base, true) . ')) {'
            . 'Zpte::halt(' . var_export('include 路径越界（模板目录之外，第 ' . $t['line'] . ' 行）：', true) . ' . $' . $var . ', true);}'
            . '$' . $var . ' = $' . $var . 'real;}'
            . $keyword . ' $' . $var . ';';
        return self::wrapCodeBlock($EOB, $code);
    }

    /**
     * 输出 token → PHP 代码（逐字对照旧流水线阶段 8/9）
     */
    /**
     * autoescape 上下文转义表达式（v1.14.0：var/pipe/echo 共用）
     *
     * @param string $expr 表达式串
     * @param string $escCtx js|url|css|html
     * @return string 包裹转义后的表达式
     * @access private
     * @static
     */
    private static function contextEscapedExpr($expr, $escCtx)
    {
        if ($escCtx === 'js') {
            return 'json_encode(' . $expr . ', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)';
        }
        if ($escCtx === 'url') {
            return 'rawurlencode((string)(' . $expr . '))';
        }
        if ($escCtx === 'css') {
            return 'preg_replace(\'/[^a-zA-Z0-9_#%,.\\s-]/\', \'\', (string)(' . $expr . '))';
        }
        return 'htmlspecialchars((string)(' . $expr . '), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')';
    }

    /**
     * ICU 复数/选择块编译（{$expr, plural|select, selector {text} ...}）
     *
     * plural：=N 精确档 if 链（数值松散比较——count 求值可能为数字字符串）
     * 优先，CLDR 类别 elseif 链（复用内核 transPluralCategory，locale 经
     * siteConf tpl_default_locale 运行时读取）；select：精确词匹配 switch
     * + other/default 兜底。分支文本按普通文本编译（heredoc 静态段 +
     * # 段 count 输出经转义管道）。产物 5.6 语法。
     *
     * @param array $t 词法 token（icu_expr/icu_op/icu_body）
     * @param string $EOB heredoc 标识符
     * @param string|null $escCtx autoescape 块上下文（null/空=无）
     * @param int $line 模板行号
     * @return string 产物代码
     * @access private
     * @static
     */
    private static function compileIcuBlock($t, $EOB, $escCtx, $line)
    {
        $expr = trim($t['icu_expr']);
        $op = $t['icu_op'];
        // count 表达式编译期语法校验（对齐 trans count——非法表达式
        // 编译期拦截，不进产物）
        self::assertExpressionSyntax('(' . $expr . ');', $line, "'icu " . $op . "' 的 count 表达式");
        // offset:N 子句（TR35：类别判定与 =N 精确档先减 offset，# 占位符
        // 显示原始值；select 不支持）
        list($icuOffset, $icuBody, $offsetError) = self::parseIcuOffset($t['icu_body'], $line, $op);
        if ($offsetError !== null) {
            self::halt($offsetError, true);
        }
        $branches = self::parseIcuBranches($icuBody, $line, $op);
        $v = '__zpte_icu_' . self::$compileSeqPrefix . '_' . (self::$compileSeq++) . '__';
        $code = '$' . $v . ' = (' . $expr . ');' . "\r\n";
        if ($op === 'plural') {
            $catArg = $icuOffset !== 0 ? ('($' . $v . ' - ' . $icuOffset . ')') : ('$' . $v);
            $code .= '$' . $v . 'c = Zpte::transPluralCategory(Zpte::siteConfValue(\'tpl_default_locale\'), ' . $catArg . ');' . "\r\n";
            // M7 复核修复：=N 精确档优先于类别——生成代码前把分支重排为
            // 「所有 =N 在前、类别/other 在后」（原按源码顺序，=N 写在类别
            // 后面时被类别先匹配，与 ICU 语义/文档冲突）
            $exactBranches = array();
            $categoryBranches = array();
            foreach ($branches as $b) {
                if ($b['selector'][0] === '=') {
                    $exactBranches[] = $b;
                } else {
                    $categoryBranches[] = $b;
                }
            }
            $branches = array_merge($exactBranches, $categoryBranches);
            $first = true;
            foreach ($branches as $b) {
                if ($b['selector'][0] === '=') {
                    // M9 复核修复：= 后必须至少一位十进制数字（=08/= 生成非法
                    // PHP 报内部 Parse error 并泄露编译路径）——(int) 规范化
                    // 避免 08 八进制歧义
                    $digits = substr($b['selector'], 1);
                    if (!preg_match('/^[0-9]+$/', $digits)) {
                        self::halt('模板语法错误：ICU plural 块（第 ' . $line . ' 行）=N 选择器必须是十进制数字（实际：' . self::escapeHaltHtml($b['selector']) . '）', true);
                    }
                    $cond = $icuOffset !== 0
                        ? ('($' . $v . ' - ' . $icuOffset . ') == ' . (int)$digits)
                        : ('$' . $v . ' == ' . (int)$digits);
                } else {
                    $cond = '$' . $v . 'c === ' . var_export($b['selector'], true);
                }
                $code .= ($first ? 'if' : ' elseif') . ' (' . $cond . ") {\r\n" . self::compileIcuBranchText($b['text'], $v, $EOB, $escCtx, $op) . "\r\n}";
                $first = false;
            }
            $code .= "\r\n";
        } else {
            $code .= "switch (\$" . $v . ") {\r\n";
            foreach ($branches as $b) {
                if (strtolower($b['selector']) === 'other') {
                    $code .= "default:\r\n" . self::compileIcuBranchText($b['text'], $v, $EOB, $escCtx, $op) . "\r\nbreak;\r\n";
                } else {
                    $code .= 'case ' . var_export($b['selector'], true) . ":\r\n" . self::compileIcuBranchText($b['text'], $v, $EOB, $escCtx, $op) . "\r\nbreak;\r\n";
                }
            }
            $code .= "}\r\n";
        }
        return self::wrapCodeBlock($EOB, $code);
    }

    /**
     * ICU 分支文本编译（# 占位符切分）
     *
     * 静态段=heredoc（普通文本编译，与模板静态文本同待遇——阶段 13
     * 静态 $ 转义一致）；# 段=count 输出经转义管道（autoescape 块上下
     * 文优先，auto_escape 默认转义次之）。
     *
     * @param string $text 分支文本（# 为占位符）
     * @param string $v 变量前缀（产物变量名主体）
     * @param string $EOB heredoc 标识符
     * @param string|null $escCtx autoescape 块上下文
     * @return string 产物代码
     * @access private
     * @static
     */
    private static function compileIcuBranchText($text, $v, $EOB, $escCtx, $op = 'plural')
    {
        $countExpr = '$' . $v;
        if ($escCtx !== null && $escCtx !== '') {
            $countExpr = self::contextEscapedExpr($countExpr, $escCtx);
        } elseif (self::siteConfValue('auto_escape') !== null && self::siteConfValue('auto_escape')) {
            $countExpr = 'htmlspecialchars((string)(' . $countExpr . '), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')';
        }
        // M8 复核修复：仅 plural 做 # 替换（select 分支文本无 # 语义——
        // C# developer #1 等文本中的 # 不应被替换为 selector 值）
        if ($op !== 'plural') {
            if ($text !== '') {
                $out = self::staticEchoStatement($text, $EOB);
            } else {
                $out = '';
            }
            return $out;
        }
        $parts = explode('#', $text);
        $out = '';
        $last = count($parts) - 1;
        foreach ($parts as $i => $part) {
            if ($part !== '') {
                $out .= self::staticEchoStatement($part, $EOB);
            }
            if ($i !== $last) {
                // 5.6 兼容修复（CI run 2308）：staticEchoStatement 末尾 heredoc
                // 闭合标记（ID;）后必须先换行再拼代码——PHP < 7.3 的 heredoc
                // 闭合行必须独占（同行跟代码则闭合无效、块未闭合 unexpected EOF）
                $out .= "\r\n" . 'echo ' . $countExpr . ";\r\n";
            }
        }
        return $out;
    }

    /**
     * ICU 分支体解析（selector {text} 序列）
     *
     * selector：=N（精确档）或 [A-Za-z0-9_]+ 词（CLDR 类别名/select 词）；
     * text 到配对 }（嵌套 { 容错计数）。语法错误编译期 halt（fail-fast）。
     *
     * @param string $body 分支体
     * @param int $line 模板行号
     * @param string $op plural|select（诊断文案）
     * @return array 分支数组（selector/text）
     * @access private
     * @static
     */
    /**
     * ICU 标签体的 offset:N 子句解析（ICU TR35：plural 专属——类别判定
     * 与 =N 精确档先减 offset，# 占位符显示原始值；select 无数值语义，
     * 出现 offset 即语法错误）
     *
     * @param string $body ICU 标签体
     * @param int $line 模板行号
     * @param string $op plural|select
     * @return array(int $offset, string $strippedBody, string|null $error)
     *         恰一项非 null（error）
     * @access private
     * @static
     */
    private static function parseIcuOffset($body, $line, $op)
    {
        if (!preg_match('/^\\s*offset\\s*:/i', $body)) {
            return array(0, $body, null);
        }
        if ($op !== 'plural') {
            return array(0, $body, '模板语法错误：ICU ' . $op . ' 块（第 ' . $line . ' 行）不支持 offset 子句——ICU 规范中 offset 仅属 plural');
        }
        if (!preg_match('/^\\s*offset\\s*:\\s*(-?[0-9]+)(\\s|$)/', $body, $om)) {
            return array(0, $body, '模板语法错误：ICU plural 块（第 ' . $line . ' 行）offset 必须是整数（offset:N，N 可为负）');
        }
        return array((int)$om[1], substr($body, strlen($om[0])), null);
    }

    private static function parseIcuBranches($body, $line, $op)
    {
        list($branches, $error) = self::parseIcuBranchesSafe($body, $line, $op);
        if ($error !== null) {
            self::halt($error, true);
        }
        return $branches;
    }

    /**
     * parseIcuBranches 的非终止变体（L5 复核修复：编译/validate 共用同一
     * 文法判定，两条路径不漂移——halt 语义由调用方各自决定）
     *
     * @param string $body ICU 标签体
     * @param int $line 模板行号
     * @param string $op plural|select
     * @return array array(分支数组|null, 错误消息|null)——恰一项非 null
     * @access private
     * @static
     */
    private static function parseIcuBranchesSafe($body, $line, $op)
    {
        $branches = array();
        $i = 0;
        $len = strlen($body);
        while ($i < $len) {
            while ($i < $len && ctype_space($body[$i])) {
                $i++;
            }
            if ($i >= $len) {
                break;
            }
            $selStart = $i;
            if ($body[$i] === '=') {
                $i++;
                while ($i < $len && ctype_digit($body[$i])) {
                    $i++;
                }
            } else {
                while ($i < $len && preg_match('/[A-Za-z0-9_]/', $body[$i])) {
                    $i++;
                }
            }
            $selector = substr($body, $selStart, $i - $selStart);
            if ($selector === '') {
                return array(null, '模板语法错误：ICU ' . $op . ' 块（第 ' . $line . ' 行）分支选择器语法错误');
            }
            while ($i < $len && ctype_space($body[$i])) {
                $i++;
            }
            if ($i >= $len || $body[$i] !== '{') {
                return array(null, '模板语法错误：ICU ' . $op . ' 块（第 ' . $line . ' 行）分支 \'' . $selector . '\' 缺少 { 文本体');
            }
            $i++;
            $tStart = $i;
            $depth = 1;
            // L7 复核修复：分支文本扫描引号状态机——引号内的 {/}（如
            // other {He said "}"}）不参与深度计数（与 scanIcuBodyEnd 同款）
            $quote = null;
            while ($i < $len && $depth > 0) {
                $ch = $body[$i];
                if ($quote !== null) {
                    if ($ch === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($ch === $quote) {
                        $quote = null;
                    }
                    $i++;
                    continue;
                }
                if ($ch === "'" || $ch === '"') {
                    $quote = $ch;
                    $i++;
                    continue;
                }
                if ($ch === '{') {
                    $depth++;
                } elseif ($ch === '}') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                }
                $i++;
            }
            if ($depth !== 0) {
                return array(null, '模板语法错误：ICU ' . $op . ' 块（第 ' . $line . ' 行）分支 \'' . $selector . '\' 文本体未闭合');
            }
            $branches[] = array('selector' => $selector, 'text' => substr($body, $tStart, $i - $tStart));
            $i++;
        }
        if (empty($branches)) {
            return array(null, '模板语法错误：ICU ' . $op . ' 块（第 ' . $line . ' 行）缺少任何分支');
        }
        // L6 复核修复：other 分支强制（ICU MessageFormat 规范 mandatory——
        // Java ICU 缺 other 抛 IllegalArgumentException、formatjs 解析错误，
        // 业界同口径）。缺失时未匹配 count/值静默输出空（plural if 链无 else、
        // select switch 无 default）——几乎总是模板笔误，按语法错误 halt。
        // =N 精确档不替代 other（规范口径）；v1.19 未定版零 BC 负担
        $hasOther = false;
        foreach ($branches as $b) {
            if (strtolower($b['selector']) === 'other') {
                $hasOther = true;
                break;
            }
        }
        if (!$hasOther) {
            return array(null, '模板语法错误：ICU ' . $op . ' 块（第 ' . $line . ' 行）缺少必需的 other 分支——ICU 规范要求 other 兜底（未匹配的 count/值将无分支可走）');
        }
        return array($branches, null);
    }

    /**
     * {| 函数输出} token 编译（v1.19.0）
     *
     * 产物语义：
     *   - 无过滤器链：与 {echo 调用;} 完全同级——echo 直出；autoescape 块 /
     *     默认转义上下文内按上下文转义（与 echo 分支同一出口 contextEscapedExpr）；
     *   - 带过滤器链：与 {$var|filter} 完全同构——委托 compileFilterMatch
     *    （管道两条编译路径共用的链式内核：引号感知链拆分 / handler 变换 /
     *     raw·escape 语义 / auto_escape / 上下文转义 / 过滤器参数沙箱复检 /
     *     产物语法断言），调用表达式即链首的"值"。
     *
     * 安全（与 {echo} 同一安全门，由外到内）：
     *   1. 调用表达式（函数名 + 参数）整体经 checkExpressionAllowed——超全局 /
     *      危险语言构造（沙箱开启即拒绝）+ 策略白名单（函数/静态调用逐项校验）；
     *   2. fail-closed：沙箱开启但未配置策略时，{|} 的调用面无白名单可依，整体
     *      拒绝（{echo} 是通用表达式形态，布尔沙箱下放行函数调用属历史行为、
     *      不在本次改动面；{|} 是纯调用面且无历史包袱——新语法不复制宽松面）；
     *   3. 引擎不预检函数/类/方法是否存在：语法合法即编译，运行时错误归用户。
     *
     * 链上未注册的过滤器 → 编译期 halt（与管道形态阶段 13 收尾同一诊断——
     * compileFilterMatch 对未注册名静默跳过，此处前置点名，不得静默丢过滤器）。
     *
     * @param array $t 词法 token（func / func_unclosed）
     * @param string $EOB heredoc 标识符
     * @param string|null $escCtx autoescape 块上下文（null/空=无）
     * @return string 产物代码
     * @access private
     * @static
     */
    private static function compileFuncOutputToken($t, $EOB, $escCtx)
    {
        $line = $t['line'];
        if ($t['kind'] === 'func_unclosed') {
            // fail-fast：未闭合 / 括号失配明确诊断（validate 同源，见 scanDirectiveStructure）
            self::halt(self::funcOutputUnclosedMessage($t), true);
        }
        $parsed = self::parseFuncOutputBody($t['func_body']);
        if ($parsed === null) {
            self::halt(self::funcOutputGrammarMessage($t['func_body'], $line), true);
        }
        $call = $parsed['call'];
        // 安全门 1+2：调用表达式整体送检（沙箱 / 策略白名单；沙箱无策略 fail-closed）
        self::checkExpressionAllowed($call, $line);
        self::enforceFuncOutputSandboxPolicy($call, $line);
        if ($parsed['chain'] !== '') {
            $functions = self::$plugins['functions_after'];
            foreach ($parsed['filters'] as $fname) {
                // 查表口径同 compileFilterMatch（原名 → 小写名回退）
                if (!isset($functions[$fname]) && !isset($functions[strtolower($fname)])) {
                    self::halt('未注册的过滤器: "' . self::escapeHaltHtml($fname) . '"——需要加载 plugins/filters.php 或注册对应函数插件', true);
                }
            }
            return self::compileFilterMatch($call, $parsed['chain'], $EOB, array('functions' => $functions), $escCtx, $line);
        }
        // F-09 同款：调用表达式编译期语法校验（{|foo(bar baz)} 等不进产物）
        self::assertExpressionSyntax('echo ' . $call . ';', $line, "'{| 函数输出} 调用表达式");
        if ($escCtx !== null && $escCtx !== '') {
            return self::wrapCodeBlock($EOB, 'echo ' . self::contextEscapedExpr($call, $escCtx) . ';');
        }
        return self::wrapCodeBlock($EOB, 'echo ' . $call . ';');
    }

    /**
     * {| 函数输出} 的沙箱 fail-closed 规则
     *
     * checkExpressionAllowed 已完成超全局/危险构造 + 策略白名单校验；本方法只
     * 补一条：沙箱开启但未配置 tpl_sandbox_policy 时，{|} 的函数/静态调用
     * 整体拒绝（布尔沙箱不拦截函数调用是 {echo} 的历史行为，不为新语法沿用）。
     *
     * @param string $call 调用表达式（诊断用）
     * @param int $line 模板行号
     * @return void
     * @access private
     * @static
     */
    private static function enforceFuncOutputSandboxPolicy($call, $line)
    {
        $siteConf = self::getSiteConf();
        if (empty($siteConf['tpl_sandbox'])) {
            return;
        }
        if (isset($siteConf['tpl_sandbox_policy'])) {
            $policyConfig = $siteConf['tpl_sandbox_policy'];
            if ($policyConfig instanceof ZpteSandboxPolicy || is_array($policyConfig)) {
                return; // 策略已配置：白名单逐项校验已在 checkExpressionAllowed 内完成
            }
        }
        self::halt('沙箱模式：\'{| 函数输出}\' 的函数/静态调用必须经策略白名单授权（第 ' . $line . ' 行）'
            . '——已开启 tpl_sandbox 但未配置 tpl_sandbox_policy，调用面默认全部拒绝：'
            . self::escapeHaltHtml($call) . '；请配置 tpl_sandbox_policy（allowFunction / allowStatic）白名单', true);
    }

    /**
     * 输出 token 的可合并表达式提取（quote 产物语法形态专用）
     *
     * 返回 array('e', PHP 表达式)——可合并进 echo 参数累加器；
     * 返回 array('s', 原始文本)——守卫透传（按静态段处理）；
     * 返回 null——复杂语句（icu/func/strict/pipe/lang），调用方 flush
     * 累加器后走 compileOutputToken 独立发射。
     * 校验链（语法/转义决策/弃用通知）与 compileOutputToken 完全一致。
     *
     * @param array $t output token
     * @param string $EOB End Of Block 标识符
     * @param string|null $escCtx autoescape 上下文
     * @return array|null
     * @access private
     * @static
     */
    private static function compileOutputExpr($t, $EOB, $escCtx = null)
    {
        $kind = $t['kind'];
        if ($kind === 'var') {
            $expr = $t['expr'];
            // 变量变量守卫（v1.14.0）：{$$x} 动态变量名是注入面——原样保留
            if (strpos($expr, '$$') === 0) {
                return array('s', $t['raw']);
            }
            // 互污染守卫：含赋值/语句形态的"输出"原样保留
            if (strpos($expr, '=') !== false || strpos($expr, ';') !== false) {
                return array('s', $t['raw']);
            }
            // F-09：输出表达式编译期语法校验
            self::assertExpressionSyntax('echo (' . $expr . ');', $t['line'], '输出表达式');
            // P5-2 上下文感知转义：autoescape 块上下文优先于 auto_escape/strict
            if ($escCtx !== null && $escCtx !== '') {
                if ($escCtx === 'js') {
                    return array('e', 'json_encode(' . $expr . ', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)');
                }
                if ($escCtx === 'url') {
                    return array('e', 'rawurlencode((string)(' . $expr . '))');
                }
                if ($escCtx === 'css') {
                    return array('e', 'preg_replace(\'/[^a-zA-Z0-9_#%,.\\s-]/\', \'\', (string)(' . $expr . '))');
                }
                return array('e', 'htmlspecialchars((string)(' . $expr . '), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')');
            }
            $autoEscape = false;
            if (self::siteConfValue('auto_escape') !== null) {
                $autoEscape = (bool)self::siteConfValue('auto_escape');
            }
            // P5-1 strict_variables：复合语句——走独立发射
            $strict = self::siteConfValue('tpl_strict_variables') !== null && self::siteConfValue('tpl_strict_variables');
            if ($strict && preg_match('/^\$[a-zA-Z_][a-zA-Z0-9_]*$/', $expr)) {
                return null;
            }
            if ($autoEscape) {
                return array('e', 'htmlspecialchars(' . $expr . ', ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')');
            }
            return array('e', '(' . $expr . ')');
        }
        if ($kind === 'time') {
            // v1.19.0 弃用通知：改用 {|time}
            self::noticeCoreDeprecation('output:time');
            return array('e', 'time()');
        }
        if ($kind === 'now') {
            // v1.19.0 弃用通知：改用 {|date:'Y-m-d H:i:s'}
            self::noticeCoreDeprecation('output:now');
            return array('e', 'date("Y-m-d H:i:s")');
        }
        if ($kind === 'date') {
            // v1.19.0 弃用通知：改用 {|date:'格式'}
            self::noticeCoreDeprecation('output:date');
            // v1.14.0：强制单引号 + 转义——格式串中的 $ 不得被 PHP 插值
            $formatSafe = addcslashes($t['format'], "\\'");
            return array('e', "date('" . $formatSafe . "')");
        }
        if ($kind === 'echo') {
            // F-09：echo 表达式编译期语法校验
            self::assertExpressionSyntax('echo ' . $t['expr'] . ';', $t['line'], 'echo 表达式');
            // v1.14.0：autoescape 上下文内 {echo} 同样按上下文转义
            if ($escCtx !== null && $escCtx !== '') {
                return array('e', self::contextEscapedExpr($t['expr'], $escCtx));
            }
            return array('e', $t['expr']);
        }
        if ($kind === 'const') {
            // v1.19.0 弃用通知：改用 {|constant:'NAME'} 等
            self::noticeCoreDeprecation('output:const');
            return array('e', "defined('" . $t['name'] . "') ? constant('" . $t['name'] . "') : ''");
        }
        // pipe/icu/func/lang：复杂语句——独立发射
        return null;
    }

    private static function compileOutputToken($t, $EOB, $escCtx = null)
    {
        $kind = $t['kind'];
        if ($kind === 'var') {
            $expr = $t['expr'];
            // 变量变量守卫（v1.14.0）：{$$x} 动态变量名是注入面——原样保留
            if (strpos($expr, '$$') === 0) {
                return $t['raw'];
            }
            // 互污染守卫：含赋值/语句形态的"输出"原样保留
            //（v1.14.0：移除 $_zte 条件——$_zpte_loop 是官方文档用法，
            // 此前被当引擎自产代码原样保留，靠 heredoc 复杂插值兜底；
            // 1.15 修复静态 $ 转义后兜底失效，改为正常编译输出）
            if (strpos($expr, '=') !== false || strpos($expr, ';') !== false) {
                return $t['raw'];
            }
            // F-09：输出表达式编译期语法校验——非法表达式（{$ }/{$a b}/{$--}
            // 等）曾直接拼进产物致 php -l 致命，且换行形态报错位置漂移
            self::assertExpressionSyntax('echo (' . $expr . ');', $t['line'], '输出表达式');
            // P5-2 上下文感知转义：autoescape 块上下文优先于 auto_escape/strict
            if ($escCtx !== null && $escCtx !== '') {
                if ($escCtx === 'js') {
                    return self::wrapCodeBlock($EOB, 'echo json_encode(' . $expr . ', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);');
                }
                if ($escCtx === 'url') {
                    return self::wrapCodeBlock($EOB, 'echo rawurlencode((string)(' . $expr . '));');
                }
                if ($escCtx === 'css') {
                    return self::wrapCodeBlock($EOB, 'echo preg_replace(\'/[^a-zA-Z0-9_#%,.\\s-]/\', \'\', (string)(' . $expr . '));');
                }
                return self::wrapCodeBlock($EOB, 'echo htmlspecialchars((string)(' . $expr . '), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\');');
            }
            $autoEscape = false;
            if (self::siteConfValue('auto_escape') !== null) {
                $autoEscape = (bool)self::siteConfValue('auto_escape');
            }
            // P5-1 strict_variables：简单变量输出编译 isset 检查——未定义时运行期
            // 告警（不中断渲染），与"未定义变量静默输出空"的默认哲学可选切换
            $strict = self::siteConfValue('tpl_strict_variables') !== null && self::siteConfValue('tpl_strict_variables');
            if ($strict && preg_match('/^\$[a-zA-Z_][a-zA-Z0-9_]*$/', $expr)) {
                if ($autoEscape) {
                    return self::wrapCodeBlock($EOB, 'if (!isset(' . $expr . ')) { trigger_error(\'strict_variables: 未定义变量 ' . $expr . '\', E_USER_WARNING); } else { echo htmlspecialchars((string)(' . $expr . '), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\'); }');
                }
                return self::wrapCodeBlock($EOB, 'if (!isset(' . $expr . ')) { trigger_error(\'strict_variables: 未定义变量 ' . $expr . '\', E_USER_WARNING); } else { echo ' . $expr . '; }');
            }
            if ($autoEscape) {
                return self::wrapCodeBlock($EOB, 'echo htmlspecialchars(' . $expr . ', ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\');');
            }
            return self::wrapCodeBlock($EOB, 'echo (' . $expr . ');');
        }
        if ($kind === 'pipe') {
            // 已注册过滤器链：与旧阶段 12 同一编译代码路径（v1.14.0：
            // autoescape 上下文同样生效——此前 pipe 分支忽略 escCtx）
            list($matched, $code) = self::compileFilterPipe($t['raw'], $EOB, $escCtx, $t['line']);
            if ($matched) {
                return $code;
            }
            // 无插件/未注册：原样保留（阶段 13 收尾逐字转义并点名未注册过滤器）
            return $t['raw'];
        }
        if ($kind === 'icu') {
            return self::compileIcuBlock($t, $EOB, $escCtx, $t['line']);
        }
        if ($kind === 'icu_unclosed') {
            // fail-fast：编译遍对未闭合 ICU 块明确诊断（validateDetailed
            // 同源给 ZTE110/ZPTE110 结构码）
            self::halt('模板语法错误：ICU ' . $t['icu_op'] . ' 块（第 ' . $t['line'] . ' 行）分支体未闭合——缺少配对的右花括号', true);
        }
        if ($kind === 'func' || $kind === 'func_unclosed') {
            // {| 函数输出}（v1.19.0）：函数调用组装 + 沙箱门 + 链式
            return self::compileFuncOutputToken($t, $EOB, $escCtx);
        }
        if ($kind === 'time') {
            // v1.19.0 弃用通知（当前版本保留功能，下一个 MINOR 移除）：改用 {|time}
            self::noticeCoreDeprecation('output:time');
            return self::wrapCodeBlock($EOB, 'echo time();');
        }
        if ($kind === 'now') {
            // v1.19.0 弃用通知：改用 {|date:'Y-m-d H:i:s'}
            self::noticeCoreDeprecation('output:now');
            return self::wrapCodeBlock($EOB, 'echo date("Y-m-d H:i:s");');
        }
        if ($kind === 'date') {
            // v1.19.0 弃用通知：改用 {|date:'格式'}
            self::noticeCoreDeprecation('output:date');
            // v1.14.0：强制单引号 + 转义——格式串中的 $ 不得被 PHP 插值；单引号内单引号/反斜杠转义
            $formatSafe = addcslashes($t['format'], "\\'");
            return self::wrapCodeBlock($EOB, "echo date('" . $formatSafe . "');");
        }
        if ($kind === 'echo') {
            // F-09：echo 表达式编译期语法校验
            self::assertExpressionSyntax('echo ' . $t['expr'] . ';', $t['line'], 'echo 表达式');
            // v1.14.0：autoescape 上下文内 {echo} 同样按上下文转义（块语义优先）
            if ($escCtx !== null && $escCtx !== '') {
                return self::wrapCodeBlock($EOB, 'echo ' . self::contextEscapedExpr($t['expr'], $escCtx) . ';');
            }
            return self::wrapCodeBlock($EOB, 'echo ' . $t['expr'] . ';');
        }
        if ($kind === 'const') {
            // v1.19.0 弃用通知（策略②：当前版本保留功能，下一个 MINOR 移除）：
            // 改用 {|constant:'NAME'} / {'NAME'|constant} / {echo constant('NAME')}
            self::noticeCoreDeprecation('output:const');
            return self::wrapCodeBlock($EOB, "echo defined('" . $t['name'] . "') ? constant('" . $t['name'] . "') : '';");
        }
        if ($kind === 'lang') {
            $langKey = $t['key'];
            $langKeySafe = addslashes($langKey);
            // v1.14.0：回退文本走单引号 echo——单引号也需转义（key 含 ' 时
            // 破坏产物字符串，历史只转义 \ 与 $）
            $langKeyText = str_replace(array('\\', '$', "'"), array('\\\\', '\\$', "\\'"), $langKey);
            $end = self::getHeredocEnd($EOB);
            $start = self::getHeredocStart($EOB);
            // v1.14.0：命中/回退分支改用 echo 直出——不再依赖 heredoc 的
            // {$_LANG[...]} 复杂插值（阶段 13 静态 $ 转义会破坏插值，
            // 且插值形态本身是引擎自产代码）
            // M10：autoescape 块内命中值按上下文转义（键名回退文本为静态字面量）
            $langEcho = '$_LANG["' . $langKeySafe . '"]';
            if ($escCtx !== null && $escCtx !== '') {
                $langEcho = self::contextEscapedExpr($langEcho, $escCtx);
            }
            return $end . "\r\nif(isset(\$_LANG[\"{$langKeySafe}\"])){echo " . $langEcho . ";" . $start . $end . "\r\n}elseif(isset(\$GLOBALS['siteConf']['tpl_debug'])&&\$GLOBALS['siteConf']['tpl_debug']){echo '#{$langKeyText}#';" . $start . $end . "\r\n}else{echo '{$langKeyText}';" . $start . $end . "\r\n}\r\n" . $start;
        }
        return '';
    }

    // }}}

        /**
     * is 测试 token 化转换（生产唯一路径）
     *
     * O1 早退 + 标签定位（唯一正则，只圈边界无语义）+ isTokenScanBody
     * 单遍字符扫描器。历史 4 层语义正则（链式/对称双测试/22 单式/
     * 通用兜底）退役——顺序耦合（"链式缺陷类"根源）架构性消失；
     * 字符串感知内建（引号与转义），字面量安全显式化。
     * 差分验证：开发期以旧 4 层实现为 oracle 做过 124 语料对照（该
     * oracle 已于差分通过后删除，无法从仓库复现）；补核发现差分语料
     * 未含大小写混用 NOT——`strtolower` 修复 + ChainedTestSyntaxTest
     * 大小写断言补齐（语义零差异表述修正为"小写语料零差异"）。
     */
    private static function convertIsTests($s)
    {
        if (stripos($s, 'is') === false) {
            return $s;
        }
        $delimiterLeft = ZPTE_DELIMITER_LOGIC_LEFT;
        $delimiterRight = ZPTE_DELIMITER_LOGIC_RIGHT;
        $delimiterLeftPattern = preg_quote($delimiterLeft, '/');
        $delimiterRightPattern = preg_quote($delimiterRight, '/');

        $convertTest = function ($var, $test, $negate = false) {
            static $funcMap = array(
                'empty' => 'empty',
                'array' => 'is_array',
                'object' => 'is_object',
                'int' => 'is_int',
                'string' => 'is_string',
                'bool' => 'is_bool',
                'float' => 'is_float',
                'numeric' => 'is_numeric',
                'callable' => 'is_callable',
                'scalar' => 'is_scalar',
            );
            if ($test === 'null') return $var . ($negate ? ' !== null' : ' === null');
            if (isset($funcMap[$test])) return ($negate ? '!' : '') . $funcMap[$test] . '(' . $var . ')';
            return '';
        };

        return preg_replace_callback(
            "/" . $delimiterLeftPattern . "((?:if|elseif))[ \t]([^}]*?)(" . $delimiterRightPattern . ")/is",
            function ($m) use ($convertTest, $delimiterLeft, $delimiterRight) {
                $body = $m[2];
                if (stripos($body, 'is') === false) {
                    return $m[0];
                }
                $converted = self::isTokenScanBody($body, $convertTest);
                if ($converted === $body) {
                    return $m[0];
                }
                return $delimiterLeft . $m[1] . ' ' . $converted . $m[3];
            },
            $s
        );
    }

    /**
     * is 测试单遍字符扫描器（token 化核心）
     *
     * 字符串感知（引号与转义内建）、显式主语记忆、省略主语续接、
     * 类型词表驱动（testTypeNames 11 类型）。转换闭包同源复用——
     * 产物与历史通道逐字一致（操作符归一 and/&& → &&、or/|| → ||，
     * 与历史链式通道语义相同）。未知类型词不匹配 → 原样保留
     * （守卫兜底语义不变：编译期语法检查明确 halt，非静默）。
     */
    private static function isTokenScanBody($body, $convertTest)
    {
        $types = implode('|', self::testTypeNames());
        $out = '';
        $len = strlen($body);
        $i = 0;
        $lastSubject = null;
        while ($i < $len) {
            $ch = $body[$i];
            // 字符串字面量：整段原样（引号与转义序列不做任何处理）
            if ($ch === '"' || $ch === "'") {
                $j = $i + 1;
                while ($j < $len) {
                    if ($body[$j] === '\\') { $j += 2; continue; }
                    if ($body[$j] === $ch) { $j++; break; }
                    $j++;
                }
                $out .= substr($body, $i, $j - $i);
                $i = $j;
                continue;
            }
            // P1 显式主语测试：$var is [not] TYPE（含尾随操作符归一；
            // not 词形大小写不敏感——IS NOT / Is Not 与小写同义，
            // 严格比较漏 strtolower 会使否定静默反转）
            if ($ch === '$' && preg_match('/\G(\$[a-zA-Z_][a-zA-Z0-9_]*(?:\[[^\]]*\])?)\s+is\s+(not\s+)?(' . $types . ')\b/i', $body, $mm, 0, $i)) {
                $expr = $convertTest($mm[1], strtolower($mm[3]), strtolower(trim($mm[2])) === 'not');
                if ($expr !== '') {
                    if (preg_match('/(?<![\w$])(and|&&|or|\|\|)\s+$/i', $out, $om)) {
                        $opNorm = (stripos($om[1], 'or') !== false || $om[1] === '||') ? '||' : '&&';
                        $out = substr($out, 0, strlen($out) - strlen($om[0])) . $opNorm . ' ' . $expr;
                    } else {
                        $out .= $expr;
                    }
                    $lastSubject = $mm[1];
                    $i += strlen($mm[0]);
                    continue;
                }
            }
            // P2 省略主语续接：and|or is [not] TYPE（主语继承最近显式测试；
            // not 词形大小写不敏感——同 P1）
            if ($lastSubject !== null && preg_match('/\G((?:and|&&|or|\|\|))(\s+)is\s+(not\s+)?(' . $types . ')\b/i', $body, $mm, 0, $i)) {
                $expr = $convertTest($lastSubject, strtolower($mm[4]), strtolower(trim($mm[3])) === 'not');
                if ($expr !== '') {
                    $opNorm = (stripos($mm[1], 'or') !== false || $mm[1] === '||') ? '||' : '&&';
                    $out .= $opNorm . $mm[2] . $expr;
                    $i += strlen($mm[0]);
                    continue;
                }
            }
            $out .= $ch;
            $i++;
        }
        return $out;
    }

/**
     * 定位模板首行的 extends 指令（F-02：线性扫描替代嵌套量词正则）
     *
     * 历史实现用 /^\s*(?:<!--.*?-->\s*)*left extends.../ 判定——
     * (?:<!--.*?-->\s*)* 为嵌套量词，16+ 个 HTML 注释即触发 PCRE 回溯
     * 爆炸（preg_last_error = Backtrack limit exhausted），合法模板被
     * 误判"extends 不在第一行"。改为逐段线性扫描：跳过空白与 HTML
     * 注释后，检查下一个 token 是否为 extends 指令。
     *
     * @param string $s 模板内容（BOM 已在入口剥离）
     * @return array|null array('expr'=>父模板表达式原文, 'end'=>指令结束偏移
     *                      （含右定界符；其前空白/注释一并计入，供移除用）) 或 null
     * @access public（内置插件 template-inheritance 复用同一判定）
     * @static
     */
    public static function matchLeadingExtends($s)
    {
        $left = ZPTE_DELIMITER_LOGIC_LEFT;
        $right = ZPTE_DELIMITER_LOGIC_RIGHT;
        $len = strlen($s);
        $pos = 0;
        while (true) {
            // 跳过前导空白（与 \s 语义对齐：空格 \t \n \r \v \f）
            while ($pos < $len) {
                $c = $s[$pos];
                if ($c === ' ' || $c === "\t" || $c === "\n" || $c === "\r" || $c === "\v" || $c === "\f") {
                    $pos++;
                    continue;
                }
                break;
            }
            // 先尝试 extends 指令——extends 标签本身以 <!-- 开头，
            // 必须先于注释跳过判定（与旧正则回溯优先级净效果一致）
            if (substr($s, $pos, strlen($left)) === $left) {
                $bodyStart = $pos + strlen($left);
                $rightPos = strpos($s, $right, $bodyStart);
                if ($rightPos !== false) {
                    $body = substr($s, $bodyStart, $rightPos - $bodyStart);
                    // 与旧正则同语义：extends 关键字大小写不敏感，后随空白 + 非空表达式
                    if (preg_match('/^extends\s+(.+?)$/is', $body, $m)) {
                        return array('expr' => $m[1], 'end' => $rightPos + strlen($right));
                    }
                }
            }
            // 再按注释分块跳过（<!-- 到首个 -->；HTML 注释/模板注释/其他
            // 指令形态同此规则，与旧正则 (?:<!--.*?-->)* 分块语义一致）
            if (substr($s, $pos, 4) === '<!--') {
                $commentEnd = strpos($s, '-->', $pos + 4);
                if ($commentEnd === false) {
                    // 未闭合注释：不是首行 extends 形态（与旧正则不匹配语义一致）
                    return null;
                }
                $pos = $commentEnd + 3;
                continue;
            }
            return null;
        }
    }

    /**
     * markdown 代码栅栏展示上下文 literal 化（台账 #5：示例文本误报根治）
     *
     * 行首 ``` 或 ~~~ 栅栏（markdown 代码块）内的指令标签是展示文本：
     * 包裹 literal 后走词法原始捕获家族——不执行、不参与结构校验、
     * 继承/越位机制不吞（literal 产物 nowdoc 逐字保真，输出字节不变，
     * 标签零输出且不含换行——行号映射不变）。与既有 literal 区间相交
     * 的栅栏跳过（literal 优先，不双包裹）；未闭合栅栏按 markdown 语义
     * 延伸到 EOF。
     *
     * @param string $s 模板内容
     * @return string
     * @access private
     * @static
     */
    private static function literalizeDisplayFences($s)
    {        if (strpos($s, '```') === false && strpos($s, '~~~') === false) {
            return $s;
        }
        $left = ZPTE_DELIMITER_LOGIC_LEFT;
        $right = ZPTE_DELIMITER_LOGIC_RIGHT;
        $litOpen = $left . 'literal' . $right;
        $litClose = $left . '/literal' . $right;
        $leftQ = preg_quote($left, '/');
        $rightQ = preg_quote($right, '/');

        // 1. 保护区间（literal 块 / 模板注释 / php 代码块）——栅栏整体
        //    落入其中时不包裹：literal 优先不双包裹；注释由词法剥离，
        //    包裹会在剥离后残留孤立 literal 标签；php 块体是代码原文，
        //    行首 ``` 是字符串/heredoc 内容不是 markdown 结构（包裹即
        //    产物污染——原 BC 回归）。判定用**包含关系**（栅栏 ⊆ 保护区）
        //    而非相交：栅栏内含注释/literal 示例时包裹才是正确语义
        //    （保护后注释与示例作为字面文本逐字保留）
        $skipRanges = self::protectedLiteralRanges($s);
        if (preg_match_all('/(' . $leftQ . '\*.*?\*' . $rightQ . ')/s', $s, $cm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($cm as $cm1) {
                $skipRanges[] = array($cm1[0][1], $cm1[0][1] + strlen($cm1[0][0]));
            }
        }
        if (preg_match_all('/(' . $leftQ . 'php' . $rightQ . ').*?(' . $leftQ . '\/php' . $rightQ . ')/is', $s, $pm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($pm as $pm1) {
                $skipRanges[] = array($pm1[0][1], $pm1[0][1] + strlen($pm1[0][0]));
            }
        }

        // 2. 栅栏配对（markdown 语义）：
        //    - 开启：行首 ```/~~~（允许缩进——文档模板列表缩进场景），
        //      信息串不含反引号；CRLF 行尾兼容（\r?$）
        //    - 闭合：同字符、长度≥开启（```` 包 ``` 示例不提前闭合）、
        //      行内栅栏标记后仅空白（```text 形式的信息串行不是闭合）
        //    - 栅栏内容中的 ``` 行不闭合不开启（展示栅栏语法的示例）
        //    - 单活动栅栏：同一时刻只跟踪一个开启栅栏（不按字符分轨）——
        //      ``` 栅栏内的 ~~~ 行是内容（异种标记不开新区间），避免
        //      区间重叠导致的顺序拼接内容重复
        //    - 未闭合延伸到 EOF
        if (!preg_match_all('/^[ \t]*(`{3,}|~{3,})[^`\r\n]*\r?$/m', $s, $fm, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $s;
        }
        $open = null;
        $ranges = array();
        foreach ($fm as $m) {
            $mStart = $m[0][1];
            // 标记级过滤：落入保护区（literal/注释/php 块）的 ``` 行是
            // 代码或被剥离文本，不是 markdown 结构——不开启不闭合
            //（含"开启点在注释内、跨出注释"的撕裂形态）
            $inSkip = false;
            foreach ($skipRanges as $sr) {
                if ($mStart >= $sr[0] && $mStart < $sr[1]) {
                    $inSkip = true;
                    break;
                }
            }
            if ($inSkip) {
                continue;
            }
            $ch = $m[1][0][0];
            $mlen = strlen($m[1][0]);
            $after = substr($m[0][0], strspn($m[0][0], " \t") + $mlen);
            if ($open !== null) {
                // 闭合候选：同字符、长度≥开启、行内栅栏标记后仅空白——
                // 其余（异种字符/长度不足/信息串行）一律是栅栏内容行
                if ($ch === $open['char'] && $mlen >= $open['len'] && ltrim($after, " \t\r") === '') {
                    $ranges[] = array($open['start'], $m[0][1] + strlen($m[0][0]));
                    $open = null;
                }
            } else {
                $open = array('char' => $ch, 'len' => $mlen, 'start' => $m[0][1]);
            }
        }
        if ($open !== null) {
            $ranges[] = array($open['start'], strlen($s));
        }

        // 3. 过滤：整体落入保护区 → 跳过；栅栏体内含 /literal 闭合标记
        //    → 跳过（literal 无法嵌套自身闭合——包裹会提前终结产生孤立
        //    标签，该形态保持原行为，与 literal-in-literal 同源限制）
        $wrap = array();
        foreach ($ranges as $rg) {
            $contained = false;
            foreach ($skipRanges as $sr) {
                if ($sr[0] <= $rg[0] && $rg[1] <= $sr[1]) {
                    $contained = true;
                    break;
                }
            }
            if ($contained) {
                continue;
            }
            if (strpos(substr($s, $rg[0], $rg[1] - $rg[0]), $litClose) !== false) {
                continue;
            }
            $wrap[] = $rg;
        }
        if (count($wrap) === 0) {
            return $s;
        }

        // 4. 单次重建（区间升序——避免逐段 substr 全串重写的 O(n²)）
        $out = '';
        $pos = 0;
        foreach ($wrap as $rg) {
            $out .= substr($s, $pos, $rg[0] - $pos) . $litOpen
                . substr($s, $rg[0], $rg[1] - $rg[0]) . $litClose;
            $pos = $rg[1];
        }
        $out .= substr($s, $pos);
        return $out;
    }

    /**
     * Markdown 代码栅栏展示上下文 literal 化（生态公开形态）
     *
     * 供插件在自行读取模板文件后调用（如继承链父模板、before 插件
     * 拼接的外部内容）——使栅栏内指令标签在插件自身处理前即受展示
     * 上下文保护。与内部 literalizeDisplayFences 同实现（幂等）。
     *
     * @param string $s 模板内容
     * @return string
     * @access public
     * @static
     */
    public static function displayFenceLiteralize($s)
    {
        return self::literalizeDisplayFences($s);
    }

    /**
     * 收集 literal 块受保护区间（[起始字节偏移, 结束字节偏移) 数组）
     *
     * 供验证器第二参使用——验证器可据此跳过展示文本（源文本本身
     * 不变，strlen 契约保持）。
     *
     * @param string $s 模板内容
     * @return array
     * @access private
     * @static
     */
    private static function protectedLiteralRanges($s)
    {
        $ranges = array();
        if (strpos($s, 'literal') === false) {
            return $ranges;
        }
        $leftQ = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
        $rightQ = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');
        if (preg_match_all('/(' . $leftQ . '-?literal-?' . $rightQ . ').*?(' . $leftQ . '-?\/literal-?' . $rightQ . ')/is', $s, $litM, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($litM as $lm) {
                $ranges[] = array($lm[0][1], $lm[0][1] + strlen($lm[0][0]));
            }
        }
        return $ranges;
    }

    /**
     * 前置阶段（解析现代化 2b 提取，parse 与 token 编译器共用）：
     * 阶段 1 继承 → 1.5a 宏 → 1.5b 片段缓存（含全局标识管理）→ 1.5c before 插件。
     * 注意：$tplDir/$cacheDir 传原始值（与 parse 原顺序一致——规范化在其后）。
     *
     * @param string $s 模板内容
     * @param string $tplDir 模板目录（原始值）
     * @param string $cacheDir 缓存目录（原始值）
     * @param string $tplFileName 模板文件名
     * @param string $EOB End Of Block 标识符
     * @param bool &$zpteFragOwned 输出：本层是否拥有片段缓存全局标识（配对 post 清理）
     * @return string 处理后的模板内容
     * @access private
     * @static
     */
    private static function applyPreStages($s, $tplDir, $cacheDir, $tplFileName, $EOB, &$zpteFragOwned)
    {
        // 阶段 0：markdown 代码栅栏展示上下文 literal 化（台账 #5）——
        // 栅栏内指令是展示文本，先于继承/验证器/词法全链路保护
        $s = self::literalizeDisplayFences($s);
        // 说明：模板继承需要在其他处理之前完成，因为它需要读取父模板并合并
        // 注意：extends 指令必须在模板第一行
        // F-02：首行判定改线性扫描（matchLeadingExtends）——嵌套量词正则
        // 在 16+ 个 HTML 注释时回溯爆炸，合法模板被误判"不在第一行"
        $delimiterLeft = self::getDelimiterPattern('logic_left');
        $delimiterRight = self::getDelimiterPattern('logic_right');
        $hasExtends = self::matchLeadingExtends($s) !== null;
        if (!$hasExtends && function_exists('zpte_preprocess_inheritance')
            && preg_match("/" . $delimiterLeft . "extends\\s+(.+?)" . $delimiterRight . "/is", $s, $extendsAny, PREG_OFFSET_CAPTURE)
        ) {
            // C2：越位检测不得命中 literal 保护区内的字面标签——literal 里的
            // <!--{extends}--> 是文档/示例文本，不是继承指令。收集 literal
            // 区间（与 protectLiteralBlocks 同一定位正则），区间外的首个命中
            // 才判定为越位（行号按原文 offset 计算，与历史一致）
            $litRanges = array();
            if (strpos($s, 'literal') !== false) {
                $leftQ = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
                $rightQ = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');
                if (preg_match_all('/(' . $leftQ . '-?literal-?' . $rightQ . ').*?(' . $leftQ . '-?\/literal-?' . $rightQ . ')/is', $s, $litM, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                    foreach ($litM as $lm) {
                        $litRanges[] = array($lm[0][1], $lm[0][1] + strlen($lm[0][0]));
                    }
                }
            }
            if (preg_match_all("/" . $delimiterLeft . "extends\\s+(.+?)" . $delimiterRight . "/is", $s, $extendsAll, PREG_OFFSET_CAPTURE)) {
                foreach ($extendsAll[0] as $hit) {
                    $inLiteral = false;
                    foreach ($litRanges as $rg) {
                        if ($hit[1] >= $rg[0] && $hit[1] < $rg[1]) {
                            $inLiteral = true;
                            break;
                        }
                    }
                    if (!$inLiteral) {
                        // M12：extends 不在首行（前有文本）时明确诊断——历史实现静默失效，
                        // 子模板 block 内容被丢弃且 extends 指令原样泄漏到输出
                        $extendsLine = self::countLineBreaks($s, 0, $hit[1]) + 1;
                        self::halt('模板继承错误：extends 指令必须位于模板第一行（忽略空白与模板注释），'
                            . '第 ' . $extendsLine . ' 行检测到 extends——请把 extends 移到模板最前面，'
                            . '或删除 extends 前的文本内容。', true);
                    }
                }
            }
        }
        if ($hasExtends) {
            // 检测是否有模板继承插件
            if (function_exists('zpte_preprocess_inheritance')) {
                $s = zpte_preprocess_inheritance($s, $tplDir, $cacheDir);
                // I5：父模板合入内容未经阶段 0——父布局内的栅栏示例同样
                // 是展示文本。二道栅栏化幂等（已包裹栅栏落入 literal 保护区
                // 被包含判定跳过，不双包裹）
                $s = self::literalizeDisplayFences($s);
            }
        }
        // }}}

        // {{{ 阶段 1.5: 处理"之前"插件（可选，仅在注册了插件时执行）
        // 说明：在核心功能之前执行用户注册的插件
        // 适用于：预处理、模板转换、语法扩展等
        // 注意：函数插件（过滤器）在阶段 12 处理，直接生成最终 PHP 代码

        // 处理宏定义（如果宏定义插件已加载）
        if (function_exists('zpte_preprocess_macros')) {
            $s = zpte_preprocess_macros($s, $tplDir, $cacheDir);
        }

        // 处理模板片段缓存（如果片段缓存插件已加载）
        // 注意：片段缓存在模板解析之前处理，将 <!--{cache}-->...<!--{/cache}--> 转换为 PHP 代码结构
        // 片段缓存键需要模板文件标识（防不同模板共用 key 时互相覆盖内容）。
        // 所有权模型：仅提供文件名的 parse 层设置与恢复全局；
        // 块内容的递归 parse（无文件名）既不覆盖也不清理，继承外层标识
        $zpteFragOwned = false;
        if (function_exists('zpte_preprocess_fragment_cache')) {
            if ('' !== $tplFileName) {
                self::$fragmentTplFilePrev = self::$fragmentTplFile;
                self::$fragmentTplFile = $tplFileName;
                $zpteFragOwned = true;
            } elseif (self::$fragmentTplFile === null) {
                // V2-08：顶层匿名 parse（无文件名且无外层标识）用模板内容哈希参与
                // 片段缓存键——历史实现 fileId 为空，同 tplDir 下所有匿名模板共用
                // 键盐，cache key 相同即互相串内容。内容哈希确定性且不同内容隔离；
                // 嵌套递归 parse（外层已设置标识）继续继承外层标识。
                self::$fragmentTplFilePrev = null;
                self::$fragmentTplFile = '@content:' . md5($s);
                $zpteFragOwned = true;
            }
            $s = zpte_preprocess_fragment_cache($s, $tplDir, $cacheDir);
        }

        // P0-7：校验器只在源模板上执行一次（前置阶段、before 插件之前）——
        // 历史实现随 parsePlugins 在编译产物上再跑一遍：双倍成本（when/
        // custom-loop 的校验器是全模板 preg_match_all），且同一校验器第二次
        // 看到的是 PHP 代码，基于原文标签的结构校验在产物上会误判/漏判。
        // 执行点固定后，是否执行只取决于 setValidationEnabled 与注册表。
        if (self::$enableValidation && !empty(self::$plugins['validators'])) {
            // 受保护区间（literal 块 + 栅栏 literal 化区间）——验证器可据此
            // 跳过展示文本（单参验证器不受影响：PHP 忽略多余实参）
            $protectedRanges = self::protectedLiteralRanges($s);
            foreach (self::$plugins['validators'] as $validator) {
                $validator($s, $protectedRanges);
            }
        }
        if (!empty(self::$plugins['directives_before']) || !empty(self::$plugins['functions_before'])) {
            $s = self::parsePlugins($s, [
                'directives' => self::$plugins['directives_before'],
                'functions' => self::$plugins['functions_before']
            ], $tplDir, $cacheDir, $EOB, $tplFileName);
        }
        // }}}

        return $s;
    }

    /**
     * 后置阶段（解析现代化 2b 提取，parse 与 token 编译器共用）：
     * 阶段 13 片段缓存后处理 → 片段缓存全局标识恢复/清理。
     *
     * @param string $s 编译产物
     * @param string $tplDir 模板目录（规范化后）
     * @param string $cacheDir 缓存目录（规范化后）
     * @param bool $zpteFragOwned 本层是否拥有片段缓存全局标识
     * @return string 处理后的产物
     * @access private
     * @static
     */
    private static function applyPostStages($s, $tplDir, $cacheDir, $zpteFragOwned)
    {
        // {{{ 阶段 13: 处理模板片段缓存（如果片段缓存插件已加载）
        // 说明：模板片段缓存在预处理阶段用标记包裹块内容，需要在模板解析完成后替换标记为运行时缓存检查代码
        // 注意：必须在模板解析完成后处理，确保块内容已正确解析为 PHP 代码
        // 注意：如果设置了跳过标志，则跳过处理（用于嵌套缓存的递归解析）
        if (function_exists('zpte_postprocess_fragment_cache') &&
            empty(self::$fragmentRuntimeState['__zpte_skip_postprocess_fragment_cache'])) {
            $s = zpte_postprocess_fragment_cache($s, $tplDir, $cacheDir);
        }
        // }}}

        // 恢复/清理片段缓存模板标识（仅由设置它的 parse 层负责）
        if ($zpteFragOwned) {
            if (self::$fragmentTplFilePrev !== null) {
                self::$fragmentTplFile = self::$fragmentTplFilePrev;
                self::$fragmentTplFilePrev = null;
            } else {
                self::$fragmentTplFile = null;
            }
        }

        return $s;
    }

    // v1.17.0 诊断单遍融合：scanDirectiveStructureGen（流式诊断遍，B4 引入）
    // 已删除——结构校验内联进 compileViaTokensCore（blockStackStep 逐 token
    // 执行 + blockStackFinalize EOF 检查），词法单遍。其编译路径的参数检查
    //（scanDirectiveParams）自 B4 起因 $dirs 缺 type 字段本就静默空转
    //（审计发现，trans count 修复 8ecf999 已按根因补回拦截）。
    // 诊断 API 仍用下方物化形态 scanDirectiveStructure（validate/validateDetailed）。

    private static function scanDirectiveStructure($s, &$diagnostics = null)
    {
        // v1.17.0 融合：$tokensOut 死参移除（原 D5"token 流交调用方复用"——
        // 编译路径已内联校验不再复用物化流；仅 validate API 消费本方法）
        $tokens = self::lexTokenStream($s, $diagnostics);
        $dirs = array();
        foreach ($tokens as $t) {
            // ICU 复数/选择块未闭合（{$expr, plural|select, ...} 平衡扫描
            // 到 EOF）——诊断路径收集 ZTE110；编译路径（$diagnostics=null）
            // haltStructured fail-fast（码目录渲染文案）
            if ($t['type'] === 'output' && $t['kind'] === 'icu_unclosed') {
                $entry = array('code' => 'ZTE110', 'line' => $t['line']);
                if ($diagnostics !== null) {
                    $diagnostics[] = $entry;
                } else {
                    self::haltStructured($entry, true);
                }
                continue;
            }
            // {| 函数输出} 未闭合 / 括号失配（平衡扫描到 EOF 或首个失配右括号）
            // ——诊断路径收集 ZTE100 族（raw 文案透传）；编译路径由
            // compileFuncOutputToken fail-fast halt（与编译期同一文案）
            if ($t['type'] === 'output' && $t['kind'] === 'func_unclosed') {
                $entry = array('family' => 'param', 'code' => 'ZTE100', 'line' => $t['line'], 'raw' => self::funcOutputUnclosedMessage($t));
                if ($diagnostics !== null) {
                    $diagnostics[] = $entry;
                } else {
                    self::haltStructured($entry, true);
                }
                continue;
            }
            if ($t['type'] === 'directive') {
                // body 一并下传：break/continue 仅在校验"会被编译的形态"
                //（body 恰为指令名）时才做上下文检查（F-06）
                $dirs[] = array('name' => $t['name'], 'offset' => $t['offset'], 'line' => $t['line'], 'body' => $t['body']);
            }
        }
        self::validateBlockStack($dirs, $diagnostics);
        // M15：参数级语义校验与编译期一致——validate 能报出的问题必须是
        // 编译期会 halt 的同类问题（autoescape 上下文 / trans 参数）
        $paramDiagnostics = self::scanDirectiveParams($tokens);
        foreach ($paramDiagnostics as $paramMessage) {
            // 参数级诊断仍为文案字符串（目录化增量批次）——包装为 ZTE100 族
            // 结构条目（raw 透传，validateDetailed 按族渲染）
            $entry = array('family' => 'param', 'code' => 'ZTE100', 'line' => 0, 'raw' => $paramMessage);
            if (preg_match('/第 (\d+) 行/', $paramMessage, $pm)) {
                $entry['line'] = (int)$pm[1];
            }
            if ($diagnostics !== null) {
                $diagnostics[] = $entry;
            } else {
                self::haltStructured($entry, true);
            }
        }
        return $dirs;
    }

    /**
     * 指令参数级语义校验（M15，validate 与编译期共用）
     *
     * 仅覆盖"参数非法必然导致编译失败"的确定性规则，避免误报：
     *   - autoescape 上下文必须是 js/url/css/html
     *   - trans 的 key / count 显式为空串（产物是非法 PHP）
     *   - F-07：if/elseif/for/foreach/loop 开标签缺参数（编译期 halt 同规则）
     *   - F-08：if/elseif/for/foreach/switch/case/set 表达式语法（编译期 halt 同规则）
     *   - F-09：var/echo 输出表达式语法（编译期 halt 同规则）
     *
     * @param array $tokens 完整 token 流（含指令体）
     * @return array 诊断消息列表
     * @access private
     * @static
     */
    private static function scanDirectiveParams($tokens)
    {
        $messages = array();
        // 沙箱/策略开启时跳过表达式语法诊断——编译内核的沙箱检查
        //（enforceSandboxExpression）必须先于语法校验触发（安全边界优先，
        // 诊断含「沙箱」字样）；语法校验在编译内核沙箱检查之后仍会执行
        $sandboxActive = !empty(self::siteConfValue('tpl_sandbox'));
        foreach ($tokens as $t) {
            // 逐 token 校验逻辑抽取为 scanOneDirectiveParams（v1.16.0 拆分
            // 时曾标注"诊断融合前置"——v1.17.0 融合落地时按行为契约第 3 条
            // 决定不内联参数校验（编译内核已有同类检查，重复内联会改消息
            // 且侵蚀性能）；本方法现仅服务 validate() 物化路径
            foreach (self::scanOneDirectiveParams($t, $sandboxActive) as $m) {
                $messages[] = $m;
            }
        }
        return $messages;
    }

    /**
     * 单 token 参数级语义校验（v1.16.0 诊断融合拆分——scanDirectiveParams
     * 的循环体原样迁移；返回该 token 的诊断消息列表）
     *
     * F-09：输出表达式语法（与 compileOutputToken 同一校验；守卫形态
     * （$$ 变量变量、含 =/; 的互污染形态）按字面保留不校验）
     *
     * @param array $t token
     * @param bool $sandboxActive 沙箱/策略开启（跳过表达式语法诊断）
     * @return array 诊断消息列表
     * @access private
     * @static
     */
    private static function scanOneDirectiveParams($t, $sandboxActive)
    {
        $messages = array();
        if (!isset($t['type'])) {
            return $messages;
        }
            // F-09：输出表达式语法（与 compileOutputToken 同一校验；
            // 守卫形态（$$ 变量变量、含 =/; 的互污染形态）按字面保留不校验）
            if ($t['type'] === 'output') {
                if ($t['kind'] === 'func') {
                    // {| 函数输出}：文法错误恒报（编译期亦先于沙箱门 halt）；
                    // 调用表达式的 PHP 语法校验与 echo 同口径（沙箱开启时跳过）
                    return self::funcOutputParamMessages($t, $sandboxActive);
                }
                // L5 复核修复：ICU 闭合块（count 表达式 + 分支文法 + =N 数字）
                // 与管道（链过滤器注册）覆盖对齐编译期；未闭合形态
                //（icu_unclosed/func_unclosed）由结构扫描（scanDirectiveStructure
                // ZTE110/ZTE100）覆盖，此处不重复报告
                if ($t['kind'] === 'icu') {
                    return self::icuParamMessages($t);
                }
                if ($t['kind'] === 'pipe') {
                    return self::pipeParamMessages($t);
                }
                if ($sandboxActive) {
                    return $messages;
                }
                if ($t['kind'] === 'var') {
                    $expr = $t['expr'];
                    if (strpos($expr, '$$') === 0) {
                        return $messages;
                    }
                    if (strpos($expr, '=') !== false || strpos($expr, ';') !== false) {
                        return $messages;
                    }
                    // 点语法诊断（与编译期 detectDotSyntax 同一判定——validate
                    // 覆盖对齐编译期）；点后纯数字为合法连接，不在检测范围
                    $dotHit = self::detectDotSyntax($expr);
                    if ($dotHit !== null) {
                        $messages[] = '模板语法错误：检测到点语法 "' . $dotHit . '"（第 ' . $t['line'] . ' 行）——PHP 词法陷阱：.5 会被解析为浮点字面量、.键名 是连接裸常量。正确写法：数组键 $item[\'name\'] 或 $item[5]；对象属性 $obj->name；字符串拼接 $item . 5（带空格）';
                        return $messages;
                    }
                    $dotHit = self::detectDotSyntax($expr);
                    if ($dotHit !== null) {
                        $messages[] = '模板语法错误：检测到点语法 "' . $dotHit . '"（第 ' . $t['line'] . ' 行）——点访问不在支持范围：数组键请写 $item[\'name\']，对象属性请写 $obj->name';
                        return $messages;
                    }
                    if (!self::isPhpStatementSyntaxValid('echo (' . $expr . ');')) {
                        $messages[] = '模板语法错误：输出表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                    }
                } elseif ($t['kind'] === 'echo') {
                    if (!self::isPhpStatementSyntaxValid('echo ' . $t['expr'] . ';')) {
                        $messages[] = '模板语法错误：echo 表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                    }
                }
                return $messages;
            }
            if ($t['type'] !== 'directive') {
                return $messages;
            }
            if ($t['name'] === 'autoescape') {
                $ctxValue = strtolower(trim(self::directiveArg($t, 11), "\"' "));
                if (!in_array($ctxValue, array('js', 'url', 'css', 'html'), true)) {
                    $messages[] = '模板语法错误：autoescape 上下文必须是 js/url/css/html（第 ' . $t['line'] . ' 行）';
                }
                return $messages;
            }
            if ($t['name'] === 'trans') {
                if (preg_match('/\bkey\s*=\s*""/', $t['body'])) {
                    $messages[] = '模板语法错误：trans 的 key 不能为空（第 ' . $t['line'] . ' 行）';
                }
                if (preg_match('/\bcount\s*=\s*""/', $t['body'])) {
                    $messages[] = '模板语法错误：trans 的 count 不能为空表达式（第 ' . $t['line'] . ' 行）';
                }
                return $messages;
            }
            // F-07/F-08：if 家族（is 测试经 convertIsTests 转换后校验，与编译同路径）
            if ($t['name'] === 'if' || $t['name'] === 'elseif') {
                $body = self::resolveIfFamilyBody($t);
                $keyword = $t['name'];
                if (!preg_match('/^' . $keyword . '\s/', $body)) {
                    $messages[] = '模板语法错误：\'' . $keyword . '\' 指令缺少条件表达式（第 ' . $t['line'] . ' 行）';
                } elseif (!$sandboxActive) {
                    $expr = substr($body, strlen($keyword));
                    foreach (self::dotSyntaxMessages($expr, $t['line']) as $dm) {
                        $messages[] = $dm;
                    }
                    if (!self::isPhpStatementSyntaxValid('if (' . $expr . '){}')) {
                        $messages[] = '模板语法错误：\'' . $keyword . '\' 条件表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                    }
                }
                return $messages;
            }
            if ($t['name'] === 'for') {
                if (!preg_match('/^for\s/i', $t['body'])) {
                    $messages[] = '模板语法错误：\'for\' 指令缺少循环表达式（第 ' . $t['line'] . ' 行）';
                } elseif (!$sandboxActive) {
                    $forExpr = substr($t['body'], 4);
                    foreach (self::dotSyntaxMessages($forExpr, $t['line']) as $dm) {
                        $messages[] = $dm;
                    }
                    if (!self::isPhpStatementSyntaxValid('for (' . $forExpr . '){}')) {
                        $messages[] = '模板语法错误：\'for\' 循环表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                    }
                }
                return $messages;
            }
            if ($t['name'] === 'foreach') {
                if (!preg_match('/^foreach\s/i', $t['body'])) {
                    $messages[] = '模板语法错误：\'foreach\' 指令缺少循环表达式（第 ' . $t['line'] . ' 行）';
                } elseif (!$sandboxActive) {
                    $feExpr = trim(substr($t['body'], 8));
                    foreach (self::dotSyntaxMessages($feExpr, $t['line']) as $dm) {
                        $messages[] = $dm;
                    }
                    if (!self::isPhpStatementSyntaxValid('foreach (' . $feExpr . '){}')) {
                        $messages[] = '模板语法错误：\'foreach\' 循环表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                    }
                }
                return $messages;
            }
            // F-07：loop 六格式探测（与编译同一 parseLoopOpenParts）
            if ($t['name'] === 'loop') {
                if (self::parseLoopOpenParts($t) === null) {
                    $messages[] = '模板语法错误：\'loop\' 指令参数无法解析（第 ' . $t['line'] . ' 行）';
                }
                return $messages;
            }
            if ($t['name'] === 'switch') {
                if (!$sandboxActive) {
                    foreach (self::dotSyntaxMessages(self::directiveArg($t, 7), $t['line']) as $dm) {
                        $messages[] = $dm;
                    }
                }
                if (!$sandboxActive && !self::isPhpStatementSyntaxValid('switch (' . self::directiveArg($t, 7) . '){}')) {
                    $messages[] = '模板语法错误：\'switch\' 表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                }
                return $messages;
            }
            if ($t['name'] === 'case' || $t['name'] === 'break-case') {
                $caseExpr = self::directiveArg($t, $t['name'] === 'case' ? 5 : 11);
                if (!$sandboxActive) {
                    foreach (self::dotSyntaxMessages($caseExpr, $t['line']) as $dm) {
                        $messages[] = $dm;
                    }
                }
                if (!$sandboxActive && !self::isPhpStatementSyntaxValid('switch (0) { case ' . $caseExpr . ': }')) {
                    $messages[] = '模板语法错误：\'' . $t['name'] . '\' 表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                }
                return $messages;
            }
            if ($t['name'] === 'set') {
                if (!$sandboxActive && preg_match('/^set\s/i', $t['body'])) {
                    foreach (self::dotSyntaxMessages(substr($t['body'], 4), $t['line']) as $dm) {
                        $messages[] = $dm;
                    }
                }
                if (!$sandboxActive && preg_match('/^set\s/i', $t['body'])
                    && !self::isPhpStatementSyntaxValid(substr($t['body'], 4) . ';')) {
                    $messages[] = '模板语法错误：\'set\' 赋值表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）';
                return $messages;
            }
        }
        return $messages;
    }

    /**
     * {| 函数输出} token 的参数级诊断（validate 路径）
     *
     * 与编译期 halt 同一判定（parseFuncOutputBody）、同一文案（文法错误经
     * funcOutputGrammarMessage；调用表达式的 PHP 语法错误与 assertExpressionSyntax
     * 同措辞）——两条路径不漂移。
     *
     * @param array $t output token（kind=func）
     * @param bool $sandboxActive 沙箱/策略开启（跳过表达式语法诊断）
     * @return array 诊断消息列表
     * @access private
     * @static
     */
    private static function funcOutputParamMessages($t, $sandboxActive)
    {
        $messages = array();
        $parsed = self::parseFuncOutputBody($t['func_body']);
        if ($parsed === null) {
            $messages[] = self::funcOutputGrammarMessage($t['func_body'], $t['line']);
            return $messages;
        }
        if (!$sandboxActive && !self::isPhpStatementSyntaxValid('echo ' . $parsed['call'] . ';')) {
            $messages[] = '模板语法错误：\'{| 函数输出}\' 调用表达式不是合法的 PHP 表达式（第 ' . $t['line'] . ' 行）'
                . '——请检查括号/引号配对与表达式完整性。';
        }
        // L5 复核修复：链过滤器注册校验（编译期 compileFuncOutputToken 前置
        // 点名同口径——原 validate 对 {|getcwd|nosuchfilter} 0 条，编译却 halt）。
        // 注册表为空（CLI 等未加载应用插件的独立环境）时跳过——注册状态
        // 依赖运行环境，不知道则不报（与编译期"同环境同判定"一致）
        $functions = self::$plugins['functions_after'];
        if (!empty($functions)) {
            foreach ($parsed['filters'] as $fname) {
                if (!isset($functions[$fname]) && !isset($functions[strtolower($fname)])) {
                    $messages[] = '未注册的过滤器: "' . $fname . '"（第 ' . $t['line'] . ' 行）——需要加载 plugins/filters.php 或注册对应函数插件';
                }
            }
        }
        return $messages;
    }

    /**
     * ICU 块参数级诊断（L5 复核修复：validate 覆盖对齐编译期）
     *
     * 与编译期同一判定：count 表达式语法（isPhpStatementSyntaxValid 同
     * assertExpressionSyntax 语义）+ parseIcuBranchesSafe 分支文法 +
     * =N 十进制数字（M9 同口径）。icu_unclosed 直接报未闭合。
     *
     * @param array $t 词法 token（icu / icu_unclosed）
     * @return array 诊断消息列表
     * @access private
     * @static
     */
    private static function icuParamMessages($t)
    {
        $messages = array();
        $expr = trim($t['icu_expr']);
        if (!self::isPhpStatementSyntaxValid('(' . $expr . ');')) {
            $messages[] = '模板语法错误：ICU ' . $t['icu_op'] . ' 块（第 ' . $t['line'] . ' 行）的 count 表达式不是合法的 PHP 表达式';
            return $messages; // 表达式非法时分支校验无意义
        }
        list($icuOffset, $icuBody, $offsetError) = self::parseIcuOffset($t['icu_body'], $t['line'], $t['icu_op']);
        if ($offsetError !== null) {
            $messages[] = $offsetError;
            return $messages;
        }
        list($branches, $error) = self::parseIcuBranchesSafe($icuBody, $t['line'], $t['icu_op']);
        if ($error !== null) {
            $messages[] = $error;
            return $messages;
        }
        // M9 同口径：=N 选择器必须是十进制数字
        foreach ($branches as $b) {
            if ($b['selector'][0] === '=' && !preg_match('/^[0-9]+$/', substr($b['selector'], 1))) {
                $messages[] = '模板语法错误：ICU ' . $t['icu_op'] . ' 块（第 ' . $t['line'] . ' 行）=N 选择器必须是十进制数字（实际：' . $b['selector'] . '）';
            }
        }
        return $messages;
    }

    /**
     * 管道输出参数级诊断（L5 复核修复：validate 覆盖对齐编译期）
     *
     * 链过滤器注册校验（与 compileFilterPipe 查表 / 阶段 13 点名同口径：
     * 统一顶层切分器 + 原名/小写回退查注册表）。
     *
     * @param array $t 词法 token（pipe）
     * @return array 诊断消息列表
     * @access private
     * @static
     */
    private static function pipeParamMessages($t)
    {
        $messages = array();
        $raw = isset($t['raw']) ? $t['raw'] : '';
        $lq = ZPTE_DELIMITER_VAR_LEFT;
        $rq = ZPTE_DELIMITER_VAR_RIGHT;
        if (substr($raw, 0, strlen($lq)) !== $lq || substr($raw, -strlen($rq)) !== $rq) {
            return $messages;
        }
        $body = substr($raw, strlen($lq), strlen($raw) - strlen($lq) - strlen($rq));
        $segments = self::splitFilterChainTop($body);
        if (count($segments) < 2) {
            return $messages;
        }
        array_shift($segments); // 变量段不校验（expr 语法由 var 分支同口径负责）
        // 注册表为空（CLI 等未加载应用插件的独立环境）时跳过——注册状态
        // 依赖运行环境，不知道则不报（同 funcOutputParamMessages 口径）
        $functions = self::$plugins['functions_after'];
        if (empty($functions)) {
            return $messages;
        }
        foreach ($segments as $seg) {
            $colon = strpos($seg, ':');
            $fname = trim($colon === false ? $seg : substr($seg, 0, $colon));
            if ($fname === '') {
                continue;
            }
            if (!isset($functions[$fname]) && !isset($functions[strtolower($fname)])) {
                $messages[] = '未注册的过滤器: "' . $fname . '"（第 ' . $t['line'] . ' 行）——需要加载 plugins/filters.php 或注册对应函数插件';
            }
        }
        return $messages;
    }

    /**
     * 模板结构诊断（validate）：收集全部结构错误而不中断
     *
     * 与编译期结构扫描同一分析代码路径；诊断内容 = 扫描器 halt 消息
     * （未闭合标签/多余闭合/交错嵌套/顺序违规/循环 else 挂靠）。
     *
     * @param string $template 模板内容
     * @return array 诊断消息列表（合法模板返回空数组）
     * @access public
     * @static
     */
    public static function validate($template)
    {
        $diagnostics = array();
        // 展示上下文先行 + BOM 剥离（与 validateDetailed/parse 入口一致——
        // BOM 紧跟首行栅栏时三条路径行为一致）
        $template = preg_replace('/^\xEF\xBB\xBF/', '', $template);
        $template = self::literalizeDisplayFences($template);
        self::scanDirectiveStructure($template, $diagnostics);
        // 旧契约 = 消息字符串列表：结构条目经目录格式化（语言随
        // tpl_error_lang），参数级 raw 原样透传
        $out = array();
        foreach ($diagnostics as $entry) {
            if (is_array($entry) && isset($entry['code']) && !isset($entry['raw'])) {
                $out[] = self::formatStructMsg($entry['code'], isset($entry['params']) ? $entry['params'] : array());
            } elseif (is_array($entry) && isset($entry['raw'])) {
                $out[] = (string)$entry['raw'];
            } else {
                $out[] = (string)$entry;
            }
        }
        return $out;
    }

    /**
     * 结构化结构诊断（v1.13.0）：validate() 的增强版——每条诊断含
     * 错误码 / 行号 / 修复建议 / 源码片段，便于 IDE 插件与 CI 集成消费。
     *
     * 错误码表（基于结构扫描器诊断消息分类）：
     *   规范码（ZPTE1xx，目录内部键 ZTE1xx 含变体后缀）：
     *   ZPTE101 未闭合块    ZPTE102 多余闭合    ZPTE103 交错嵌套
     *   ZTE104 分支位置     ZTE105 循环空态挂靠 ZTE106 switch 子块位置
     *   ZPTE107 重复 default ZPTE100 其他结构错误
     *
     * @param string $template 模板内容
     * @return array 诊断列表：array(array('code','level','line','message','suggestion','snippet'))
     * @access public
     * @static
     */
    public static function validateDetailed($template)
    {
        $messages = array();
        // 展示上下文先行：栅栏内示例文本不产生结构诊断（台账 #5）；
        // BOM 剥离与 parse() 入口一致（BOM 紧跟首行栅栏时行为一致）
        $template = preg_replace('/^\xEF\xBB\xBF/', '', $template);
        $template = self::literalizeDisplayFences($template);
        self::scanDirectiveStructure($template, $messages);
        $lines = explode("\n", $template);
        $lang = self::errorLang();
        $out = array();
        $seen = array();
        foreach ($messages as $entry) {
            if (!is_array($entry) || !isset($entry['code'])) {
                continue; // 防御：非结构条目（历史调用方直传文案字符串）不分类
            }
            $catalogCode = (string)$entry['code'];            // 目录键（可带变体后缀，如 ZTE105A）
            // 规范码 = 3 位族码（ZTE105A → ZPTE105）：变体后缀仅用于目录内
            // 文案分形，对外契约仍是 8 个族码
            $familyOld = preg_replace('/^ZTE(\d{3})[A-Z]?$/', 'ZTE$1', $catalogCode);
            $zpteCode = 'ZPTE' . substr($familyOld, 3);
            $line = isset($entry['line']) ? (int)$entry['line'] : 0;
            $isParam = isset($entry['raw']);
            $message = $isParam ? (string)$entry['raw'] : self::formatStructMsg($catalogCode, isset($entry['params']) ? $entry['params'] : array());
            // 去重键：码 + 行 + 参数（结构化后无需文案比对——文案随语言变化）
            $dedupKey = $zpteCode . '|' . $line . '|' . ($isParam ? $entry['raw'] : json_encode(isset($entry['params']) ? $entry['params'] : array()));
            if (isset($seen[$dedupKey])) {
                // 同一诊断不重复报告（交错嵌套会触发多轮配对检查）
                continue;
            }
            $seen[$dedupKey] = true;
            // 修复建议：目录按语言取（条目可携带 suggestionCode 覆盖默认映射）
            $sugKey = isset($entry['suggestionCode']) ? (string)$entry['suggestionCode'] : $zpteCode;
            $suggestion = self::suggestionText($sugKey, $lang);
            $snippet = '';
            if ($line > 0 && isset($lines[$line - 1])) {
                $snippet = trim($lines[$line - 1]);
                if (preg_match_all('/./us', $snippet) > 160) {
                    $snippet = preg_replace('/^(.{0,160}).*$/su', '\\1…', $snippet);
                }
            }
            // code = 规范码（ZPTE1xx）——legacy_code 历史码字段已到期移除
            $out[] = array(
                'code' => $zpteCode,
                'level' => 'error',
                'line' => $line,
                'message' => $message,
                'suggestion' => $suggestion,
                'snippet' => $snippet,
            );
        }
        return $out;
    }

    /**
     * 读取最近一次 token 编译的 source map（产物行号 → 模板行号）
     *
     * @return array
     * @access public
     * @static
     */
    public static function getLastSourceMap()
    {
        return self::$lastSourceMap;
    }

    /**
     * 未转义输出点审计（dev DX，未转义输出点审计）
     *
     * 词法走查统计未经转义直出的数据输出点：
     *   - 默认上下文（auto_escape 关闭）的 {$expr} 变量输出 → off态未转义
     *   - {echo expr} 直出 → echo直出
     *   - {|函数} 调用返回值直出（v1.19.0，转义口径同 echo / 管道）→ 函数直出
     *   - raw 过滤器管道 → raw管道
     *   - 守卫形态原样保留 → 守卫原样
     * autoescape 上下文块（js/url/css/html）与 auto_escape 开启的输出已转义，
     * 不计入。审计目的是定位"数据未经转义直出"的 XSS 风险面。
     *
     * @param string $template 模板内容
     * @return array 审计列表，每项 array('line' => int, 'type' => string, 'snippet' => string)
     * @access public
     * @static
     */
    public static function audit($template)
    {
        // 展示上下文先行：栅栏内指令/输出标签是展示文本，不计入审计点
        //（与 validate/validateDetailed 同契约）
        $template = self::literalizeDisplayFences($template);
        $tokens = self::lexTokenStream($template);
        // A.3 复核修复：转义来源补 tpl_default_escape（resolveDefaultEscapeCtx
        // 统一判定——静态属性/siteConf 双通道，与编译期 6610 行同口径）；
        // 原只识别 auto_escape，default_escape 开启时报告偏保守（已转义仍列出）
        $autoEscape = (self::siteConfValue('auto_escape') !== null && self::siteConfValue('auto_escape'))
            || self::resolveDefaultEscapeCtx() !== '';
        $escCtx = array();
        $report = array();
        foreach ($tokens as $t) {
            if ($t['type'] === 'directive') {
                if ($t['name'] === 'autoescape') {
                    $ctxParam = strtolower(trim(self::directiveArg($t, 11), "\"' "));
                    if (in_array($ctxParam, array('js', 'url', 'css', 'html'), true)) {
                        $escCtx[] = $ctxParam;
                    }
                } elseif ($t['name'] === '/autoescape') {
                    array_pop($escCtx);
                }
                continue;
            }
            if ($t['type'] !== 'output') {
                continue;
            }
            $line = isset($t['line']) ? $t['line'] : 0;
            if ($t['kind'] === 'var') {
                $expr = isset($t['expr']) ? $t['expr'] : '';
                // A.3 复核修复：$_zpte_loop（循环元数据，用户模板合法输出）不算
                // 守卫——按普通变量审计（off 态列出）；其余 $_zpte_* 引擎内部变量
                // 归守卫原样。旧名 $_zte_loop 已于 v1.20.1 移除；$_zte_* 前缀
                // 保留守卫口径（历史模板兜底）
                $isInternalGuard = (strpos($expr, '$_zpte') !== false && strpos($expr, '$_zpte_loop') === false)
                    || (strpos($expr, '$_zte') !== false && strpos($expr, '$_zte_loop') === false);
                if (strpos($expr, '=') !== false || strpos($expr, ';') !== false
                    || $isInternalGuard) {
                    $report[] = array('line' => $line, 'type' => '守卫原样', 'snippet' => isset($t['raw']) ? $t['raw'] : '');
                    continue;
                }
                if ($autoEscape || !empty($escCtx)) {
                    continue; // 已转义输出（auto_escape on / tpl_default_escape / autoescape 上下文块）
                }
                $report[] = array('line' => $line, 'type' => 'off态未转义', 'snippet' => isset($t['raw']) ? $t['raw'] : '');
            } elseif ($t['kind'] === 'pipe') {
                $rawPipe = isset($t['raw']) ? $t['raw'] : '';
                if (preg_match('/(^|\|)\s*raw\b/i', $rawPipe)) {
                    $report[] = array('line' => $line, 'type' => 'raw管道', 'snippet' => $rawPipe);
                } elseif (!preg_match('/(^|\|)\s*escape\b/i', $rawPipe) && !$autoEscape && empty($escCtx)) {
                    // A.3 复核修复：无转义声明的管道（{$v|upper}）补报——原只
                    // 标记 |raw 链，此类输出既未转义也未列出（漏报）
                    $report[] = array('line' => $line, 'type' => 'off态未转义', 'snippet' => $rawPipe);
                }
            } elseif ($t['kind'] === 'echo') {
                $report[] = array('line' => $line, 'type' => 'echo直出', 'snippet' => isset($t['raw']) ? $t['raw'] : '');
            } elseif ($t['kind'] === 'func') {
                // {| 函数输出}（v1.19.0）：无链 ≈ {echo} 直出（仅上下文转义时已转义）；
                // 带链按管道口径（escape / auto_escape / 上下文 → 已转义不计；
                // raw → raw管道；其余 → 函数直出）
                $parsed = self::parseFuncOutputBody($t['func_body']);
                $lower = is_array($parsed) ? array_map('strtolower', $parsed['filters']) : array();
                $hasRaw = in_array('raw', $lower, true);
                $hasEscape = in_array('escape', $lower, true);
                $escaped = empty($lower)
                    ? !empty($escCtx)
                    : ($hasEscape || (!$hasRaw && ($autoEscape || !empty($escCtx))));
                if (!$escaped) {
                    $report[] = array('line' => $line, 'type' => $hasRaw ? 'raw管道' : '函数直出', 'snippet' => isset($t['raw']) ? $t['raw'] : '');
                }
            }
        }
        return $report;
    }

    /**
     * 统一块栈校验：配对、家族匹配、跨家族交错
     *
     * 旧实现用三个相互独立的栈分家族校验（if 家族 / loop 家族 / switch
     * 家族各扫一遍），跨家族交错结构（如 if→loop→/if→/loop）两边都判
     * "配对成功"，放行后产物 PHP 损坏。统一栈下任何闭合标签都必须与
     * 最近一次未闭合的开标签家族一致（后开先闭），否则编译期 halt 并
     * 报出开闭标签双方的模板行号。
     *
     * 块家族：if、loop、foreach、for、switch、php、literal、autoescape
     * （8 家族，与 blockStackStep 的 openFamilies/closeFamilies 一致）。
     * 其余指令（含插件指令）一律为不透明单 token，不参与配对——插件
     * 指令契约不变。
     *
     * @param array $tokens scanDirectiveStructure 产出的指令 token 列表
     * @return void 结构错误直接 halt
     * @access private
     * @static
     */
    private static function validateBlockStack($tokens, &$diagnostics = null)
    {
        // 诊断收集模式（validate()）：$diagnostics 非 null 时收集不 halt
        $collecting = $diagnostics !== null;
        $state = array('stack' => array());
        foreach ($tokens as $tok) {
            // v1.17.0 诊断融合抽取：单步状态机双消费者——validate（收集模式）
            // 与编译循环（halt 模式，compileViaTokensCore 内联调用）共享同一
            // 实现，15 条消息构造只有一份（融合前后逐字不变的结构前提）。
            // 下方 halt 分支当前无内部调用方（唯一调用点 scanDirectiveStructure
            // 恒传收集数组；编译路径由 compileViaTokensCore 内联 halt）——保留
            // 为 API 兼容与防御位（未来调用方传 null 时语义仍正确）
            $violation = self::blockStackStep($state, $tok);
            if ($violation !== null) {
                if ($collecting) {
                    $diagnostics[] = $violation;
                } else {
                    self::haltStructured($violation, true);
                }
            }
        }
        $eofViolation = self::blockStackFinalize($state);
        if ($eofViolation !== null) {
            if ($collecting) {
                $diagnostics[] = $eofViolation;
                return; // EOF：全部诊断收集完毕
            }
            self::haltStructured($eofViolation, true);
        }
    }

    /**
     * 块栈单步校验（v1.17.0 诊断融合核心抽取）
     *
     * validateBlockStack 循环体原样迁移：每 token 至多产出一个结构违规
     * （原实现每条 structureFail 后 collect 继续 / halt 退出，单 token 内
     * 不可达第二条），返回消息由调用方决定收集或 halt——语义与原实现
     * 逐分支等价（含收集模式下各违规分支的栈操作跳过语义）。
     *
     * @param array &$state 块栈状态（'stack' 各帧含 family/name/line 与
     *   elseSeen/defaultSeen/loopElseSeen 标记），调用方跨 token 持有
     * @param array $tok 单指令 token（name/line[/body]）
     * @return array|null 结构化违规条目 {code, line, params[, suggestionCode]}
     *   （null=本 token 无违规）；文案由 formatStructMsg 按语言渲染
     * @access private
     * @static
     */
    private static function blockStackStep(&$state, $tok)
    {
        // 家族映射函数级静态：仅初始化一次（融合后逐 token 调用，避免
        // 10 万 token 级模板每 token 重建数组的成本；内容与原实现一致）
        static $openFamilies = array(
            'if' => 'if',
            'loop' => 'loop',
            'foreach' => 'foreach',
            'for' => 'for',
            'switch' => 'switch',
            'php' => 'php',
            'literal' => 'literal',
            'autoescape' => 'autoescape',
        );
        static $closeFamilies = array(
            '/if' => 'if',
            '/loop' => 'loop',
            '/foreach' => 'foreach',
            '/for' => 'for',
            '/switch' => 'switch',
            '/php' => 'php',
            '/literal' => 'literal',
            '/autoescape' => 'autoescape',
        );
        static $loopFamilies = array('loop', 'foreach', 'for');
        static $switchMid = array('case', 'default', 'break-case', 'break-default');
        // 循环空态分支的专用标记 => 所属循环家族
        //（for-else 自 v1.19.0 起为空态分支——与两个兄弟同语义、同挂靠规则）
        static $loopElseMap = array('loop-else' => 'loop', 'foreach-else' => 'foreach', 'for-else' => 'for');
        $stack = &$state['stack'];
        $name = $tok['name'];
        if (isset($openFamilies[$name])) {
            $stack[] = array('family' => $openFamilies[$name], 'name' => $name, 'line' => $tok['line']);
            return null;
        }
        if (isset($closeFamilies[$name])) {
            if (empty($stack)) {
                return array('code' => 'ZTE102', 'line' => $tok['line'], 'params' => array('name' => $name, 'line' => $tok['line']));
            }
            $blockTop = array_pop($stack);
            if ($blockTop['family'] !== $closeFamilies[$name]) {
                return array('code' => 'ZTE103', 'line' => $tok['line'], 'params' => array('name' => $name, 'line' => $tok['line'], 'top' => $blockTop['name'], 'topline' => $blockTop['line']));
            }
            return null;
        }
        if ($name === 'elseif' || $name === 'else') {
            // if 家族中间指令：必须挂在最近的未闭合 if 上，且 else 之后不得再分支
            if (empty($stack)) {
                return array('code' => 'ZTE104A', 'line' => $tok['line'], 'params' => array('name' => $name, 'line' => $tok['line']));
            }
            $blockTop = end($stack);
            if ($blockTop['family'] !== 'if') {
                if (in_array($blockTop['family'], $loopFamilies, true)) {
                    return array('code' => 'ZTE105A', 'line' => $tok['line'], 'suggestionCode' => 'ZPTE105', 'params' => array('name' => $name, 'line' => $tok['line'], 'top' => $blockTop['name'], 'topline' => $blockTop['line']));
                }
                return array('code' => 'ZTE104B', 'line' => $tok['line'], 'params' => array('name' => $name, 'line' => $tok['line'], 'top' => $blockTop['name'], 'topline' => $blockTop['line']));
            }
            if ($name === 'else') {
                if (!empty($blockTop['elseSeen'])) {
                    return array('code' => 'ZTE104C', 'line' => $tok['line'], 'params' => array('line' => $tok['line']));
                }
                $stack[count($stack) - 1]['elseSeen'] = true;
            } elseif (!empty($blockTop['elseSeen'])) {
                return array('code' => 'ZTE104D', 'line' => $tok['line'], 'params' => array('line' => $tok['line']));
            }
            return null;
        }
        if (in_array($name, $switchMid, true)) {
            // switch 家族中间指令：必须是 switch 的直接子块（嵌在 if/loop 里时
            // 产物是非法 PHP，旧实现只查"在 switch 之后"的宽松标记位）
            if (empty($stack)) {
                return array('code' => 'ZTE106A', 'line' => $tok['line'], 'params' => array('name' => $name, 'line' => $tok['line']));
            }
            $blockTop = end($stack);
            if ($blockTop['family'] !== 'switch') {
                return array('code' => 'ZTE106B', 'line' => $tok['line'], 'params' => array('name' => $name, 'line' => $tok['line'], 'top' => $blockTop['name'], 'topline' => $blockTop['line']));
            }
            if ($name === 'default' || $name === 'break-default') {
                if (!empty($blockTop['defaultSeen'])) {
                    return array('code' => 'ZTE107', 'line' => $tok['line'], 'params' => array('name' => $name, 'line' => $tok['line']));
                }
                $stack[count($stack) - 1]['defaultSeen'] = true;
            }
            return null;
        }
        if ($name === 'break' || $name === 'continue') {
            // F-06：break/continue 必须位于 loop/foreach/for/switch 块内——
            // 循环外产物是顶层 break;/continue;，PHP 编译期致命。
            // 仅校验会被编译的形态（body 恰为指令名；break 2 等形态按字面保留）
            $tokBody = isset($tok['body']) ? $tok['body'] : $name;
            if ($tokBody === $name) {
                $inLoopOrSwitch = false;
                foreach ($stack as $frame) {
                    if (in_array($frame['family'], array('loop', 'foreach', 'for', 'switch'), true)) {
                        $inLoopOrSwitch = true;
                        break;
                    }
                }
                if (!$inLoopOrSwitch) {
                    return array('code' => 'ZTE100A', 'line' => $tok['line'], 'suggestionCode' => 'ZPTE100', 'params' => array('name' => $name, 'line' => $tok['line']));
                }
            }
            return null;
        }
        if (isset($loopElseMap[$name])) {
            // 循环空态分支：必须直接挂在对应家族的循环上，且每个循环至多一个
            //（被 if/loop 等块隔开时产物捕获错位，旧实现静默产出损坏 PHP）
            $need = $loopElseMap[$name];
            if (empty($stack)) {
                return array('code' => 'ZTE105B', 'line' => $tok['line'], 'suggestionCode' => 'ZPTE105', 'params' => array('name' => $name, 'line' => $tok['line'], 'need' => $need));
            }
            $blockTop = end($stack);
            if ($blockTop['family'] !== $need) {
                return array('code' => 'ZTE105C', 'line' => $tok['line'], 'suggestionCode' => 'ZPTE105', 'params' => array('name' => $name, 'line' => $tok['line'], 'need' => $need, 'top' => $blockTop['name'], 'topline' => $blockTop['line']));
            }
            $duplicate = !empty($blockTop['loopElseSeen']);
            // 原实现：重复时收集模式下不 continue（消息记录后仍落到标记行）
            // ——标记幂等（已 true），等价迁移为：返回消息，标记保持原值
            if (!$duplicate) {
                $stack[count($stack) - 1]['loopElseSeen'] = true;
            }
            if ($duplicate) {
                return array('code' => 'ZTE105D', 'line' => $tok['line'], 'suggestionCode' => 'ZPTE105', 'params' => array('name' => $name, 'line' => $tok['line'], 'need' => $need));
            }
            return null;
        }
        return null;
    }

    /**
     * 块栈 EOF 检查（v1.17.0 融合抽取）：foreach 结束后调用——栈非空 =
     * 存在未闭合块，聚合消息列出全部未闭合项（列序 = 开启序）。
     *
     * @param array &$state 块栈状态
     * @return string|null EOF 未闭合消息（null=全部闭合）
     * @access private
     * @static
     */
    private static function blockStackFinalize(&$state)
    {
        $stack = &$state['stack'];
        if (empty($stack)) {
            return null;
        }
        $lang = self::errorLang();
        $partTpl = isset(self::$structPartTemplates[$lang]) ? self::$structPartTemplates[$lang] : self::$structPartTemplates['zh'];
        $glue = ($lang === 'en') ? ', ' : '、';
        $parts = array();
        foreach ($stack as $item) {
            $parts[] = strtr($partTpl, array(
                '{name}' => $item['name'],
                '{line}' => $item['line'],
                '{family}' => $item['family'],
            ));
        }
        return array('code' => 'ZTE101', 'line' => (int)$stack[0]['line'], 'params' => array('parts' => implode($glue, $parts)));
    }

    /**
     * 表达式是否在顶层（括号/字符串之外）含三元运算符 ?
     *
     * F-05：过滤器 handler 产出（如 default 的 empty($v) ? '' : $v）作为
     * 下一个过滤器的输入再组合时，无括号嵌套三元在 PHP 8 编译期致命。
     * 只识别顶层 ?（?? 与 ?: 同样命中，包裹无害），字符串与括号内的
     * ? 不参与判定。
     *
     * @param string $expr 表达式
     * @return bool
     * @access private
     * @static
     */
    private static function expressionHasTopLevelTernary($expr)
    {
        $len = strlen($expr);
        $depth = 0;
        $inString = false;
        $stringChar = '';
        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];
            if ($inString) {
                if ($ch === '\\') {
                    $i++;
                    continue;
                }
                if ($ch === $stringChar) {
                    $inString = false;
                    $stringChar = '';
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $inString = true;
                $stringChar = $ch;
                continue;
            }
            if ($ch === '(' || $ch === '[' || $ch === '{') {
                $depth++;
                continue;
            }
            if ($ch === ')' || $ch === ']' || $ch === '}') {
                $depth--;
                continue;
            }
            if ($ch === '?' && $depth === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * 过滤器链编译（旧阶段 12 函数插件闭包体原样提取）
     *
     * parsePlugins 的 preg_replace_callback 与 token 编译器的 pipe token
     * 共用同一编译代码路径——影子逐字节一致的构造性保证。
     * 处理：引号感知的链拆分 → raw 剔除 → 逐过滤器 handler 变换表达式 →
     * auto_escape 追加（无 raw/escape 时）→ wrapCodeBlock("echo ...;")。
     *
    /**
     * 过滤器链统一顶层切分器（L4 复核修复：三处切分同一口径）
     *
     * 按顶层 `|` 切分过滤器链：引号状态机（引号内 `|` 不切）+ 括号栈
     * （()/[]/{} 内的 `|` 不切——回调/实参括号内的位运算、嵌套调用，
     * 如 map:fn($x) => ($x | 2)）。与 splitFuncOutputTop 同口径，但
     * 容错不返回 null（括号不配对时深度计数到 0 为止）——compileFilterMatch
     * 历史无失败路径，调用方（compileFilterMatch/compileFilterPipe/
     * 阶段 13 诊断）共享同一切分。
     *
     * 注意：无括号位或（fn($x) => $x | 2）是语法歧义（| 同时是链分隔
     * 符），模板作者应写括号形态 ($x | 2)（syntax.md 注明）。
     *
     * @param string $chain 过滤器链原文
     * @return array 切分后的过滤器段（各项已 trim，空段剔除）
     * @access private
     * @static
     */
    private static function splitFilterChainTop($chain)
    {
        $filters = array();
        $currentFilter = '';
        $inQuotes = false;
        $quoteChar = '';
        $parenDepth = 0;
        $len = strlen($chain);

        for ($i = 0; $i < $len; $i++) {
            $char = $chain[$i];

            if (!$inQuotes && ($char === '"' || $char === "'")) {
                // 进入引号
                $inQuotes = true;
                $quoteChar = $char;
                $currentFilter .= $char;
            } elseif ($inQuotes && $char === $quoteChar) {
                // 退出引号（检查是否是转义的引号）
                if ($i > 0 && $chain[$i - 1] === '\\') {
                    // 转义的引号，保留转义符
                    $currentFilter .= $char;
                } else {
                    // 真正的结束引号
                    $inQuotes = false;
                    $quoteChar = '';
                    $currentFilter .= $char;
                }
            } elseif (!$inQuotes && ($char === '(' || $char === '[' || $char === '{')) {
                // 括号入栈
                $parenDepth++;
                $currentFilter .= $char;
            } elseif (!$inQuotes && ($char === ')' || $char === ']' || $char === '}')) {
                // 括号出栈（容错：深度不为负）
                if ($parenDepth > 0) {
                    $parenDepth--;
                }
                $currentFilter .= $char;
            } elseif (!$inQuotes && $char === '|' && $parenDepth === 0) {
                // 不在引号内且括号深度 0，遇到 | 分隔符
                if (!empty(trim($currentFilter))) {
                    $filters[] = trim($currentFilter);
                }
                $currentFilter = '';
            } else {
                // 普通字符
                $currentFilter .= $char;
            }
        }

        // 添加最后一个过滤器
        if (!empty(trim($currentFilter))) {
            $filters[] = trim($currentFilter);
        }
        return $filters;
    }

    /**
     * @param string $varExpr 变量表达式（如 $var 或 $arr['key']，已 trim）
     * @param string $filterChain 过滤器链（如 upper|truncate:10|escape）
     * @param string $EOB End Of Block 标识符
     * @param array $plugins 插件表（含 functions）
     * @return string 编译产物 PHP 代码
     * @access private
     * @static
     */
    private static function compileFilterMatch($varExpr, $filterChain, $EOB, $plugins, $escCtx = null, $line = 0, $productLevel = false)
    {

        // 解析过滤器链：按 | 分割（引号 + 括号栈感知，统一顶层切分器）
        $filters = self::splitFilterChainTop($filterChain);

        // 检查过滤器链中是否有 raw 或 escape
        $hasRaw = false;
        $hasEscape = false;
        foreach ($filters as $filter) {
            $filter = trim($filter);
            if (empty($filter)) {
                continue;
            }
            // 解析过滤器名称（不包含参数）
            if (preg_match('/^([^:]+)/', $filter, $filterNameMatch)) {
                $filterName = trim($filterNameMatch[1]);
                if ($filterName === 'raw') {
                    $hasRaw = true;
                } elseif ($filterName === 'escape') {
                    $hasEscape = true;
                }
            }
        }

        // A.4 复核修正：escCtx 参数为空时以 defaultEscape 垫底——产物级通道
        //（{'NAME'|constant} 等字面量管道形态，词法层为静态文本）调本方法时
        // escCtx=null；defaultEscape 场景在末尾统一包装转义（hasEscape/hasRaw
        // 时跳过）。替代 A.4 原方案（constant handler 内联编译期转义）——
        // 该方案与链上 |escape 叠加会双重转义（&amp;lt;）。token 管道 escCtx
        // 非空（autoescape 块/defaultEscape 上游已垫底）时本垫底不改变行为
        if ($escCtx === null || $escCtx === '') {
            $escCtx = self::resolveDefaultEscapeCtx();
        }

        $result = $varExpr; // 从变量表达式开始

        // 如果过滤器链中有 raw，移除 raw（不转义）
        if ($hasRaw) {
            $filters = array_filter($filters, function ($f) {
                $f = trim($f);
                if (empty($f)) {
                    return false;
                }
                if (preg_match('/^([^:]+)/', $f, $match)) {
                    return trim($match[1]) !== 'raw';
                }
                return true;
            });
        }

        // 按顺序应用所有过滤器（从左到右，排除 raw）
        foreach ($filters as $filter) {
            $filter = trim($filter);
            if (empty($filter)) {
                continue;
            }

            // 解析过滤器名称和参数
            // 格式：filterName 或 filterName:param 或 filterName:"param|value" 或 filterName:'param|value'
            if (preg_match('/^([^:]+)(?::(.+))?$/', $filter, $filterMatch)) {
                $filterName = trim($filterMatch[1]);
                $filterParams = isset($filterMatch[2]) ? trim($filterMatch[2]) : '';

                // 移除参数两端的引号（如果存在）
                if (!empty($filterParams)) {
                    if (($filterParams[0] === '"' && substr($filterParams, -1) === '"') ||
                        ($filterParams[0] === "'" && substr($filterParams, -1) === "'")) {
                        $filterParams = substr($filterParams, 1, -1);
                        // 处理转义的引号
                        $filterParams = str_replace(['\\"', "\\'"], ['"', "'"], $filterParams);
                    }
                }

                // 查找对应的函数插件处理器（v1.14.0：匹配正则不分大小写，
                // 查表回退小写名——此前 |UPPER 静默退化为原值）
                $lookupName = isset($plugins['functions'][$filterName]) ? $filterName : strtolower($filterName);
                // 集合管道过滤器（map/filter/reduce/sort/column）：整段参数即
                // PHP 表达式（callable/键/初值）——此处统一过沙箱复检门。
                // 该门必须在本方法内（两条编译路径共用），否则生产 token
                // 路径会绕过沙箱直接把任意函数拼进产物（安全缺口）。
                if (in_array(strtolower($filterName), array('map', 'filter', 'reduce', 'sort', 'column'), true) && $filterParams !== '') {
                    self::checkExpressionAllowed(trim($filterParams));
                }
                if (isset($plugins['functions'][$lookupName])) {
                    // M6 复核修复：过滤器弃用通知移到实际使用处（查表并应用=
                    // 过滤器被使用）——原 parsePlugins 遍历注册时即通知（未使用也误报）
                    if (isset(self::$plugins['functions_meta'][strtolower($filterName)])) {
                        $meta = self::$plugins['functions_meta'][strtolower($filterName)];
                        $msg = '过滤器 ' . strtolower($filterName) . '（自 ' . (isset($meta['since']) ? $meta['since'] : '?') . ' 弃用'
                            . (isset($meta['use']) ? '，改用 ' . $meta['use'] : '') . '）：'
                            . (isset($meta['message']) ? $meta['message'] : '');
                        self::addDeprecation('function:' . strtolower($filterName), $msg);
                    }
                    $handler = $plugins['functions'][$lookupName];
                    // 防御性编程：检查 handler 是否为 callable
                    if (!is_callable($handler)) {
                        trigger_error("Filter handler for '$filterName' is not callable", E_USER_WARNING);
                        continue;
                    }
                    // V2-06：pipe token 检查发生在引号剥离前（字符串内容被跳过），
                    // 剥引号后参数会作为 PHP 表达式拼进产物——此处必须复检。
                    // 已知“参数即表达式”的过滤器检查完整参数；其余过滤器仅在参数
                    // 以 $ 开头（表达式直通约定）时复检；页码型过滤器只查首段。
                    if ($filterParams !== '') {
                        $exprCandidates = array();
                        $lowerFilter = strtolower($filterName);
                        if ($lowerFilter === 'page_links') {
                            $parts = explode(',', $filterParams);
                            $exprCandidates[] = $parts[0];
                        } elseif (in_array($lowerFilter, array('merge', 'query_merge', 'map', 'filter', 'reduce', 'sort', 'column'), true)) {
                            // 集合管道过滤器：整段参数即 PHP 表达式（callable/键）——
                            // 全量过沙箱复检（与表达式直通约定同一安全门）
                            $exprCandidates[] = $filterParams;
                        } elseif ($filterParams[0] === '$') {
                            $exprCandidates[] = $filterParams;
                        }
                        foreach ($exprCandidates as $candidateExpr) {
                            if (trim($candidateExpr) !== '') {
                                self::checkExpressionAllowed(trim($candidateExpr));
                            }
                        }
                    }
                    // 调用函数插件处理，传入当前结果和参数
                    $result = $handler($result, $filterParams);
                    // F-05：过滤器产出为顶层三元时补括号——链式组合出无括号
                    // 嵌套三元（{$v|default|default:'x'}）在 PHP 8 是编译期致命；
                    // 仅顶层含 ? 时包裹，普通函数调用形态产物保持不变
                    if (self::expressionHasTopLevelTernary($result)) {
                        $result = '(' . $result . ')';
                    }
                } else {
                    // 如果找不到对应的过滤器，保持原样（可能是未注册的过滤器）
                    // 这种情况不应该发生，因为正则已经匹配了已注册的过滤器
                    // 但为了安全，我们跳过这个过滤器
                    continue;
                }
            }
        }

        // 检查是否需要自动转义
        // 如果没有 raw 也没有 escape，且 auto_escape=true，自动添加 escape。
        // v1.17.0 让位规则：setDefaultEscape/tpl_default_escape（escCtx 垫底，
        // 覆盖 var+pipe 全形态）激活时，legacy pipe-only auto_escape 跳过——
        // 否则管道输出被引擎包裹两次（htmlspecialchars(htmlspecialchars(...))）
        if (!$hasRaw && !$hasEscape) {
            $autoEscape = false; // 默认值（不自动转义）
            if (self::resolveDefaultEscapeCtx() === '' && self::siteConfValue('auto_escape') !== null) {
                $autoEscape = (bool)self::siteConfValue('auto_escape');
            }
            if ($autoEscape) {
                // ENT_SUBSTITUTE：非法 UTF-8 用替代符而非吞成空串（N4 修复）
                $result = "htmlspecialchars((string)($result), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')";
            }
        }

        // F-09：过滤器链组合结果编译期语法校验——变量段/参数非法
        //（如 {$a b|upper} → strtoupper($a b)）曾直接拼进产物致 php -l 致命
        self::assertExpressionSyntax('echo ' . $result . ';', $line, '过滤器链表达式');

        // 产物级替换（parsePlugins 在编译产物上匹配遗留过滤器标签）：
        // quote 形态下标签位于单引号 echo 串内，替换文本必须闭合/重开
        // 字符串（staticIsland 契约）；token 编译路径在累加器 flush 后的
        // 顶层发射，用 wrapCodeBlock（quote 恒等）。heredoc/nowdoc 形态
        // 两者同构（关岛+PHP+重开岛），统一走 staticIsland 无差异。
        $wrap = function ($php) use ($EOB, $productLevel) {
            if ($productLevel) {
                return self::staticIslandClose($EOB) . "\r\n" . $php . self::staticIslandOpen($EOB);
            }
            return self::wrapCodeBlock($EOB, $php);
        };
        // 直接生成最终 PHP 代码，无需经过 {echo} 中间步骤
        // v1.14.0：autoescape 上下文内过滤器链输出同样按上下文转义。
        // M9：链中已有 escape（显式转义）或 raw（显式豁免）时不再叠加
        // 上下文转义——否则 {$v|escape} 在 autoescape html 块内被转义两次。
        if ($escCtx !== null && $escCtx !== '' && !$hasEscape && !$hasRaw) {
            return $wrap('echo ' . self::contextEscapedExpr($result, $escCtx) . ';');
        }
        return $wrap("echo $result;");
    }

    /**
     * 处理用户自定义插件
     *
     * 内部方法，用于处理注册的插件。
     * 在 parse() 方法中调用，分别在阶段 0（之前插件）和阶段 12（之后插件）执行。
     *
     * @param string $s 模板内容
     * @param array $plugins 插件列表 ['directives' => [...], 'functions' => [...]]
     * @param string $tplDir 模板目录
     * @param string $cacheDir 缓存目录
     * @param string $EOB End Of Block 标识符（用于 heredoc 语法）
     * @return string 处理后的模板内容
     * @access private
     * @static
     */
    private static function parsePlugins($s, $plugins, $tplDir, $cacheDir, $EOB, $tplFileName = '')
    {
        $context = [
            'tplDir' => $tplDir,
            'cacheDir' => $cacheDir,
            'EOB' => $EOB,
            'tplFileName' => $tplFileName,
        ];

        // P0-3：literal 区域保护——插件正则不得穿透 literal 词法语义。
        // after 插件作用于编译产物（literal 已编译为 nowdoc 段），before 插件
        // 作用于模板源（literal 仍是 <!--{literal}--> 原始块），两种形态都
        // 用占位符保护，插件处理完毕后还原（历史实现 literal 内的
        // custom-loop/cache/macro 会被执行，甚至把生成的 PHP 源码打印到页面）。
        // 注意还原顺序：nowdoc 段可能位于 raw literal 块内部（literal 里
        // 写字面 heredoc 文本），后保护的必须先还原。
        // P0-7：校验器不再随 parsePlugins 执行——统一在 applyPreStages
        // 对源模板执行一次（本函数可能在编译产物上被再次调用）。
        $nowdocGuards = array();
        $s = self::protectNowdocLiteralSegments($s, $nowdocGuards);
        $rawGuards = array();
        $s = self::protectLiteralBlocks($s, $rawGuards);

        // 处理自定义指令
        if (!empty($plugins['directives'])) {
            foreach ($plugins['directives'] as $name => $handler) {
                // 块级语法：<!--{name params}-->content<!--{/name}-->
                // v1.15.0 C1：栈式配对 + 迭代分层替代非贪婪 (.*?)——嵌套同名块
                // 曾错位截断（外层在第一个闭合标签提前消费）+ 孤立闭合标签残留。
                // 由内向外逐层替换：外层 handler 收到的 content 中内层标签已是
                // 上一层替换结果（产物代码），heredoc 接管契约（EOB 终止/重开）
                // 数量守恒，嵌套循环产物语法正确；插件 handler 契约零变化。
                $s = self::replaceBlockDirectivesBalanced($s, $name, $handler, $context, $EOB);

                // 匹配单行语法：<!--{name params}--> 或 <!--{name}-->
                // 注意：参数部分是可选的，使用 \s* 而不是 \s+
                $delimiterLeft = self::getDelimiterPattern('logic_left');
                $delimiterRight = self::getDelimiterPattern('logic_right');
                $nameEscaped = preg_quote($name, '/');
                $pattern = "/" . $delimiterLeft .
                    $nameEscaped .
                    "(?:\\s+(.*?))?" .
                    $delimiterRight .
                    "(?!" . $delimiterLeft . "\\/" . $nameEscaped . ")/si";

                $s = preg_replace_callback($pattern, function ($m) use ($handler, $context) {
                    $params = isset($m[1]) && $m[1] !== '' ? trim($m[1]) : '';
                    // quote 形态：产物单引号串内参数引号已转义——还原后
                    // 处理器收到的参数与 heredoc/nowdoc 形态一致
                    if ($params !== '' && self::productSyntaxQuote()) {
                        $params = self::unescapeQuoteProductText($params);
                    }
                    return $handler('', $params, $context);
                }, $s);
            }
        }

        // 处理自定义函数（过滤器）
        // 语法：{$var|function} 或 {$var|function:param} 或 {$var|filter1|filter2|filter3}
        // 功能：将 {$var|upper} 或 {$var|upper|escape} 直接转换为最终的 PHP 代码
        // 说明：函数插件在变量输出阶段之前处理，直接生成 echo 语句，无需经过 {echo} 中间步骤
        if (!empty($plugins['functions'])) {

            // 获取所有已注册的函数插件名称（用于匹配过滤器链）
            $functionNames = array_keys($plugins['functions']);
            $functionNamesPattern = implode('|', array_map('preg_quote', $functionNames));

            // 匹配过滤器链语法：{$var|filter1|filter2:param|filter3}
            // 支持单个过滤器：{$var|upper}
            // 支持过滤器链：{$var|upper|escape} 或 {$var|truncate:50|escape}
            // 支持引号参数：{$var|truncate:"10|20"|escape} 或 {$var|truncate:'10|20'|escape}
            // 注意：需要匹配完整的变量表达式，包括数组访问、对象访问等
            // 注意：正则表达式需要匹配到 } 之前的所有内容（包括引号），然后在回调中处理引号
            // F-10：变量段必须以 $、引号或数字开头（与文档 {$var|filter} /
            // {"path"|asset} / {1536|filesize} 一致）——裸标识符 {color|upper}
            // 属 CSS/JS 静态文本，历史实现编译成 strtoupper(color) 运行期抛
            // Undefined constant
            // quote 形态：产物单引号串内 ' 与 \ 已转义（\'、\\）——变量段
            // 与引号参数允许转义形态，回调编译前统一反转义（原始模板文本
            // 经累加器单引号化，正则须匹配产物实际字节）
            $quoteMode = self::productSyntaxQuote();
            if ($quoteMode) {
                $varStartPat = "(?:\\\$|\"|\\\\'|[0-9])";
                $quotedParamPat = "(?:\"[^\"]*\"|\\\\'(?:[^'\\\\]|\\\\.)*\\\\')";
            } else {
                $varStartPat = "(?:\\$|['\"]|[0-9])";
                $quotedParamPat = "(?:\"[^\"]*\"|'[^']*')";
            }
            $pattern = "/" .
                self::getDelimiterPattern('var_left') .
                "(" . $varStartPat . "[^|" . self::getDelimiterPattern('var_right') . "]+)" .
                "\\|" .
                "((?:$functionNamesPattern)(?::(?:[^|" . self::getDelimiterPattern('var_right') . "]|" . $quotedParamPat . ")+)?(?:" .
                "\\|(?:$functionNamesPattern)(?::(?:[^|" . self::getDelimiterPattern('var_right') . "]|" . $quotedParamPat . ")+)?)*)" .
                self::getDelimiterPattern('var_right') .
                "/i";

            $s = preg_replace_callback($pattern, function ($m) use ($plugins, $EOB, $quoteMode) {
                // 产物级替换（quote 形态需 staticIsland 闭合/重开单引号串）
                $varExpr = trim($m[1]);
                $chain = $m[2];
                if ($quoteMode) {
                    // 反转义产物单引号串（变量段/引号参数的 \'、\\ 还原）
                    $varExpr = self::unescapeQuoteProductText($varExpr);
                    $chain = self::unescapeQuoteProductText($chain);
                }
                return self::compileFilterMatch($varExpr, $chain, $EOB, $plugins, null, 0, true);
            }, $s);
        }

        // P0-3：还原 literal 保护区（插件处理不得触碰的字面内容）——
        // 后保护的 raw 块先还原，再还原 nowdoc 段（嵌套形态见入口注释）
        $s = self::restoreLiteralBlocks($s, $rawGuards);
        return self::restoreLiteralBlocks($s, $nowdocGuards);
    }

    /**
     * 块级插件指令的栈式配对替换（v1.15.0 C1，parsePlugins 专用）
     *
     * 修复历史非贪婪 (.*?) 块匹配的两个嵌套缺陷：
     *   ① 外层块在第一个闭合标签提前消费——content 错位截断；
     *   ② 孤立闭合标签残留（进产物被浏览器当 HTML 注释静默吞掉）。
     *
     * 算法：每轮收集开/闭标签事件 → 栈式配对 → 贪心选取互不相交的配对
     *（嵌套子块留下一轮）→ 倒序替换 → 重复直到无配对。由内向外逐层
     * 替换保证外层 content 中内层标签已是上一层的产物代码；heredoc
     * 接管契约下 EOB 终止/重开数量守恒，嵌套循环产物语法正确。
     *
     * 单层块（无嵌套）一轮完成，与历史 (.*?) 行为逐字节一致。
     *
     * @param string $s 内容（源模板或产物）
     * @param string $name 指令名
     * @param callable $handler 插件处理器（契约不变：($content, $params, $context)）
     * @param array $context 插件上下文
     * @return string 替换后的内容
     * @access private
     * @static
     */
    private static function replaceBlockDirectivesBalanced($s, $name, $handler, $context, $EOB)
    {
        $left = ZPTE_DELIMITER_LOGIC_LEFT;
        $right = ZPTE_DELIMITER_LOGIC_RIGHT;
        $closeSeq = $left . '/' . $name . $right;
        // 开标签正则与历史形态一致（参数可选、si 修饰）；name 前的 '/' 使
        // 闭合标签不会被本正则误匹配
        $openPat = '/' . preg_quote($left . $name, '/') . '(?:\\s+(.*?))?' . preg_quote($right, '/') . '/si';
        // 迭代上限：每轮至少消费一层嵌套/一块独立块；超限视为病态模板
        //（正常模板嵌套深度与块数远低于此），明确报错而非静默截断
        $rounds = 0;
        while (true) {
            if (++$rounds > 200) {
                self::halt('块级插件 "' . self::escapeHaltHtml($name) . '" 嵌套/块数超过处理上限（200）——模板疑似病态', true);
            }
            $opens = array();
            if (!preg_match_all($openPat, $s, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                break;
            }
            foreach ($m as $hit) {
                $hitParams = (isset($hit[1][0]) && $hit[1][0] !== '') ? trim($hit[1][0]) : '';
                // quote 形态：产物单引号串内参数引号已转义——还原后处理器
                // 收到的参数与 heredoc/nowdoc 形态一致
                if ($hitParams !== '' && self::productSyntaxQuote()) {
                    $hitParams = self::unescapeQuoteProductText($hitParams);
                }
                $opens[] = array(
                    'off' => $hit[0][1],
                    'len' => strlen($hit[0][0]),
                    'params' => $hitParams,
                );
            }
            $closes = array();
            $cpos = 0;
            while (($cpos = strpos($s, $closeSeq, $cpos)) !== false) {
                $closes[] = $cpos;
                $cpos += strlen($closeSeq);
            }
            if (empty($closes)) {
                break;
            }
            // 栈式配对：按 offset 归并事件流，闭合弹栈顶开标签（最内层优先配对）
            $events = array();
            foreach ($opens as $op) {
                $events[] = array('t' => 'o', 'off' => $op['off'], 'op' => $op);
            }
            foreach ($closes as $cOff) {
                $events[] = array('t' => 'c', 'off' => $cOff);
            }
            usort($events, function ($a, $b) {
                return $a['off'] === $b['off'] ? ($a['t'] === 'o' ? -1 : 1) : $a['off'] - $b['off'];
            });
            $stack = array();
            $pairs = array();
            foreach ($events as $ev) {
                if ($ev['t'] === 'o') {
                    $stack[] = $ev['op'];
                    continue;
                }
                if (empty($stack)) {
                    continue; // 孤立闭合：结构校验（validateDetailed）负责拦截，此处跳过
                }
                $pairs[] = array('open' => array_pop($stack), 'closeOff' => $ev['off']);
            }
            if (empty($pairs)) {
                break;
            }
            // 贪心选取互不相交的配对（pairs 按闭合触发顺序≈由内向外；嵌套父块
            // 与子块重叠被跳过，留下一轮——保证由内向外分层替换）
            $chosen = array();
            $lastEnd = -1;
            foreach ($pairs as $pr) {
                if ($pr['open']['off'] > $lastEnd) {
                    $chosen[] = $pr;
                    $lastEnd = $pr['closeOff'] + strlen($closeSeq);
                }
            }
            if (empty($chosen)) {
                break;
            }
            // 倒序替换（offset 从大到小，避免前移位）
            usort($chosen, function ($a, $b) {
                return $b['open']['off'] - $a['open']['off'];
            });
            foreach ($chosen as $pr) {
                // M6 复核修复：弃用通知移到实际使用处（handler 被调用=指令
                // 被使用）——原 parsePlugins 遍历注册时即通知（未使用也误报）
                $lname = strtolower($name);
                if (isset(self::$plugins['directives_meta'][$lname])) {
                    $meta = self::$plugins['directives_meta'][$lname];
                    $msg = '指令 ' . $lname . '（自 ' . (isset($meta['since']) ? $meta['since'] : '?') . ' 弃用'
                        . (isset($meta['use']) ? '，改用 ' . $meta['use'] : '') . '）：'
                        . (isset($meta['message']) ? $meta['message'] : '');
                    self::addDeprecation('directive:' . $lname, $msg);
                }
                $content = substr($s, $pr['open']['off'] + $pr['open']['len'], $pr['closeOff'] - $pr['open']['off'] - $pr['open']['len']);
                $repl = $handler($content, $pr['open']['params'], $context);
                $s = substr($s, 0, $pr['open']['off']) . $repl . substr($s, $pr['closeOff'] + strlen($closeSeq));
            }
        }
        return $s;
    }

    /**
     * 保护模板源中的 literal 原始块（P0-3，插件可用）
     *
     * 把 `<!--{literal}-->...<!--{/literal}-->` 整段替换为确定性占位符，
     * 处理方（宏/片段缓存/before 插件等基于正则的预处理器）不会匹配到
     * literal 内的任何指令文本；处理完毕用 restoreLiteralBlocks 还原。
     * 占位符由内容哈希派生（同内容同占位符），不破坏产物确定性。
     *
     * @param string $content 模板内容
     * @param array &$guards 输出：占位符 => 原始片段（还原用，调用方持有）
     * @return string 保护后的内容
     * @access public（内置插件 macros/fragment-cache 复用）
     * @static
     */
    public static function protectLiteralBlocks($content, &$guards)
    {
        if (!is_array($guards)) {
            $guards = array();
        }
        if (strpos($content, 'literal') === false) {
            return $content;
        }
        // literal 开/闭标签正则由 LOGIC 定界符常量驱动（历史硬编码 <!--{...}-->，
        // 定界符任意组合下必须跟随 LOGIC_LEFT/RIGHT，如 [[literal]]...[[/literal]]；
        // -? 为空白控制修饰符适配，与历史语义一致）
        $leftQ = preg_quote(ZPTE_DELIMITER_LOGIC_LEFT, '/');
        $rightQ = preg_quote(ZPTE_DELIMITER_LOGIC_RIGHT, '/');
        return preg_replace_callback(
            '/(' . $leftQ . '-?literal-?' . $rightQ . ').*?(' . $leftQ . '-?\/literal-?' . $rightQ . ')/is',
            function ($m) use (&$guards) {
                $token = '__ZPTE_LIT_GUARD_' . md5($m[0]) . '__';
                $guards[$token] = $m[0];
                return $token;
            },
            $content
        );
    }

    /**
     * 还原 protectLiteralBlocks 保护的 literal 片段（P0-3）
     *
     * @param string $content 处理后的内容
     * @param array $guards protectLiteralBlocks 填充的占位符映射
     * @return string 还原后的内容
     * @access public（内置插件 macros/fragment-cache 复用）
     * @static
     */
    public static function restoreLiteralBlocks($content, $guards)
    {
        if (empty($guards)) {
            return $content;
        }
        return str_replace(array_keys($guards), array_values($guards), $content);
    }

    /**
     * 保护编译产物中的 literal nowdoc 段（P0-3，after 插件阶段用）
     *
     * literal 经 token 编译后为 `echo <<<'EOB' ... EOB;` nowdoc 段；
     * after 插件在产物字符串上做正则，必须跳过这些段。字面定位
     * （strpos + 标识符解析），不对整份产物跑回溯正则。
     *
     * @param string $s 编译产物
     * @param array &$guards 输出：占位符 => 原始片段
     * @return string 保护后的产物
     * @access private
     * @static
     */
    private static function protectNowdocLiteralSegments($s, &$guards)
    {
        $search = "echo <<<'";
        if (strpos($s, $search) === false) {
            return $s;
        }
        $out = '';
        $pos = 0;
        $appendPos = 0; // 输出拼接游标——与扫描游标 $pos 分离：非 _LIT 段
        // 跳过只推进扫描游标（nowdoc 产物模式下主静态块同样匹配
        // echo <<<' 搜索串，若共用游标，已跳过的 echo <<<' 前缀会在
        // 拼接时丢失——主块产物被吃掉前缀直接 Parse error）
        $found = false;
        $len = strlen($s);
        while (($start = strpos($s, $search, $pos)) !== false) {
            // 解析 nowdoc 标识符（echo <<<'ID' 换行）
            if (!preg_match('/\Aecho <<<\'([A-Za-z_][A-Za-z0-9_]*)\'\r?\n/', substr($s, $start, 80), $m)) {
                $pos = $start + strlen($search);
                continue;
            }
            $id = $m[1];
            // 只保护 literal 段（_LIT 后缀）——nowdoc 产物模式下主静态块
            // 与 literal 同形态，不得被误保护（否则插件产物级处理失效）
            if (substr($id, -4) !== '_LIT') {
                $pos = $start + strlen($search);
                continue;
            }
            $bodyStart = $start + strlen($m[0]);
            // nowdoc 闭合标识符顶格（\r\nID; 或 \nID;）
            $close = strpos($s, "\r\n" . $id . ';', $bodyStart);
            $closeLen = 2 + strlen($id) + 1;
            if ($close === false) {
                $close = strpos($s, "\n" . $id . ';', $bodyStart);
                $closeLen = 1 + strlen($id) + 1;
            }
            if ($close === false) {
                $pos = $start + strlen($search);
                continue;
            }
            $end = $close + $closeLen;
            $segment = substr($s, $start, $end - $start);
            $token = '__ZPTE_LIT_GUARD_' . md5($segment) . '__';
            $guards[$token] = $segment;
            $out .= substr($s, $appendPos, $start - $appendPos) . $token;
            $appendPos = $end;
            $pos = $end;
            $found = true;
        }
        if (!$found) {
            return $s;
        }
        return $out . substr($s, $appendPos);
    }
    // }}}

    // {{{ 内置插件加载方法

    /**
     * 加载内置插件
     *
     * 自动加载 plugins/builtin.php 文件中的所有内置插件。
     * 这是一个便捷方法，用户也可以直接 require 插件文件。
     *
     * @return bool 是否成功加载
     *
     * @example
     * // 方式 1：使用自动加载方法
     * Zpte::loadBuiltinPlugins();
     *
     * // 方式 2：直接 require 插件文件
     * require_once __DIR__ . '/plugins/builtin.php';
     *
     * // 方式 3：选择性加载插件
     * require_once __DIR__ . '/plugins/custom-loop.php';
     * @deprecated v1.10.0 静态化调用进入共存期退役段（仅标记不删除）：迁移至实例化 API——new ZpteEngine([...]) 后调用同名实例方法
     */
    public static function loadBuiltinPlugins()
    {
        $pluginFile = __DIR__ . '/plugins/builtin.php';
        if (file_exists($pluginFile)) {
            require_once $pluginFile;
            return true;
        }
        return false;
    }
    // }}}

} // End class


/**
 * 沙箱策略对象（v1.11.0，P5-4）：函数/方法/属性/静态调用四级白名单
 *
 * 编译期沙箱（tpl_sandbox=true）从布尔开关升级为可配置策略：
 * 配置 tpl_sandbox_policy 后，表达式中的函数调用/方法调用/属性访问/
 * 静态调用按白名单逐一校验，未列出的编译期 halt（含模板行号）。
 * PHP 语言构造（isset/empty/array/list/unset）是语法非函数，永远放行。
 *
 * 配置形态（二选一）：
 *   - 策略对象：$policy = new ZpteSandboxPolicy();
 *               $policy->allowFunction('strtoupper')->allowMethod('getName');
 *   - 数组：array('functions' => array('strtoupper'), 'methods' => array('getName'),
 *                'properties' => array('name'), 'statics' => array('Foo'))
 *
 * @access public
 */
/**
 * 模板运行时异常（v1.14.0，tpl_error_map 开启时抛出）
 *
 * 包装模板渲染期间的原始异常，并携带模板源文件的定位信息：
 *   templateFile —— 模板名（outString 的第一个参数）
 *   templateLine —— 对应模板行号（source map 反查；无法定位时为 null）
 */
class ZpteRuntimeException extends RuntimeException
{
    /** @var string 模板名 */
    public $templateFile = '';

    /** @var int|null 模板行号（null = 无法定位） */
    public $templateLine = null;
}

class ZpteSandboxPolicy
{
    /** @var array 函数白名单（小写键） */
    private $functions = array();
    /** @var array 方法白名单（小写键） */
    private $methods = array();
    /** @var array 属性白名单（小写键） */
    private $properties = array();
    /** @var array 静态调用/实例化白名单（小写键） */
    private $statics = array();

    /** 放行函数（链式） */
    public function allowFunction($name)
    {
        $this->functions[strtolower($name)] = true;
        return $this;
    }

    /** 放行方法（链式） */
    public function allowMethod($name)
    {
        $this->methods[strtolower($name)] = true;
        return $this;
    }

    /** 放行属性（链式） */
    public function allowProperty($name)
    {
        $this->properties[strtolower($name)] = true;
        return $this;
    }

    /** 放行静态调用/实例化类（链式） */
    public function allowStatic($name)
    {
        $this->statics[strtolower($name)] = true;
        return $this;
    }

    public function isFunctionAllowed($name)
    {
        return isset($this->functions[strtolower($name)]);
    }

    public function isMethodAllowed($name)
    {
        return isset($this->methods[strtolower($name)]);
    }

    public function isPropertyAllowed($name)
    {
        return isset($this->properties[strtolower($name)]);
    }

    /**
     * 静态调用/实例化是否放行
     *
     * 支持两种白名单条目形态（V2-12，与文档一致）：
     * - 普通条目（`Foo` / `bar`）：类名或方法名单维度命中即放行
     *   （历史数组配置 `array('Foo', 'bar')` 的兼容语义）；
     * - 组合条目（`MyClass::fmt`）：类名段与方法名段分别匹配——
     *   调用方必须同时通过类名与方法名校验，避免只写 `format`
     *   就放行任意类的同名方法（类名未校验）。
     *
     * @param string $name 类名或方法名
     * @return bool
     */
    public function isStaticAllowed($name)
    {
        $key = strtolower($name);
        if (isset($this->statics[$key])) {
            return true;
        }
        foreach ($this->statics as $entry => $unused) {
            $pos = strpos($entry, '::');
            if ($pos === false) {
                continue;
            }
            if (substr($entry, 0, $pos) === $key || substr($entry, $pos + 2) === $key) {
                return true;
            }
        }
        return false;
    }

    /**
     * 策略签名（缓存键盐用）：白名单排序后序列化，声明顺序无关
     *
     * @return string 规范化签名
     */
    public function signature()
    {
        $out = array();
        $groups = array(
            'functions' => $this->functions,
            'methods' => $this->methods,
            'properties' => $this->properties,
            'statics' => $this->statics,
        );
        foreach ($groups as $group => $map) {
            $keys = array_keys($map);
            sort($keys, SORT_STRING);
            $out[$group] = $keys;
        }
        return 'policy:' . serialize($out);
    }

    /** 数组配置 → 策略对象 */
    public static function fromArray($config)
    {
        $policy = new self();
        if (isset($config['functions']) && is_array($config['functions'])) {
            foreach ($config['functions'] as $name) {
                $policy->allowFunction($name);
            }
        }
        if (isset($config['methods']) && is_array($config['methods'])) {
            foreach ($config['methods'] as $name) {
                $policy->allowMethod($name);
            }
        }
        if (isset($config['properties']) && is_array($config['properties'])) {
            foreach ($config['properties'] as $name) {
                $policy->allowProperty($name);
            }
        }
        if (isset($config['statics']) && is_array($config['statics'])) {
            foreach ($config['statics'] as $name) {
                $policy->allowStatic($name);
            }
        }
        return $policy;
    }
}

/**
 * 实例化 API 薄包装（v1.9.0，共存期开始）
 *
 * 配置对象化 + 委托既有静态实现：实例配置叠加到 siteConf（保存/恢复）
 * 后调用静态入口，退出时还原——静态 API 全保留兼容，本类不替代任何
 * 静态入口。配置项与 siteConf 键一致：tplDir / cacheDir / auto_escape /
 * tpl_sandbox / tpl_strict_variables 等。
 *
 * @access public
 */
class ZpteEngine
{
    /** @var array 实例配置（键与 siteConf 一致） */
    private $config = array();

    /**
     * @param array $config 配置：tplDir/cacheDir/auto_escape/tpl_sandbox/tpl_strict_variables 等
     */
    public function __construct($config = array())
    {
        $this->config = is_array($config) ? $config : array();
    }

    /**
     * 实例配置叠加 siteConf 执行回调，退出时还原
     */
    private function withSiteConf($callback)
    {
        $prev = Zpte::siteConfRaw();
        $sc = is_array($prev) ? $prev : array();
        foreach ($this->config as $k => $v) {
            $sc[$k] = $v;
        }
        // 便捷键映射：tplDir/cacheDir 联动 tplBaseDir/tplCacheBaseDir
        //（静态实现的路径校验以 tplBaseDir 为界——取 tplDir 父目录，与
        //  手工配置 siteConf 的惯用法一致）
        if (isset($this->config['tplDir']) && !isset($this->config['tplBaseDir'])) {
            $sc['tplBaseDir'] = dirname(rtrim($this->config['tplDir'], '/'));
        }
        // M18：cacheDir 为空字符串视为"未配置"——历史实现 rtrim('','/').'/' 得到
        // 根目录 "/"，缓存路径被拼成 /zptec/... 并触发误导性的 "is not a valid
        // cache path"。空值应回退既有 siteConf.tplCacheBaseDir（或由 outCache
        // 给出"缺少 tplCacheBaseDir"的明确诊断）。
        if (isset($this->config['cacheDir']) && is_string($this->config['cacheDir'])
            && trim($this->config['cacheDir']) !== '' && !isset($this->config['tplCacheBaseDir'])) {
            $sc['tplCacheBaseDir'] = rtrim($this->config['cacheDir'], '/') . '/';
        }
        $GLOBALS['siteConf'] = $sc;
        try {
            return $callback();
        } finally {
            if ($prev === null) {
                unset($GLOBALS['siteConf']);
            } else {
                $GLOBALS['siteConf'] = $prev;
            }
        }
    }

    /** 读取配置项（带默认值） */
    public function getConfig($key = null, $default = null)
    {
        if ($key === null) {
            return $this->config;
        }
        return isset($this->config[$key]) ? $this->config[$key] : $default;
    }

    /**
     * 静态门面转发（ZPTE 正名批）：Zpte::/Engine:: 的静态便捷入口
     *
     * 未在 Engine 定义为真静态方法的调用，转发到引擎静态层
     * ——Zpte::validate() /
     * Zpte::validateDetailed() / Zpte::registerDirective() /
     * Zpte::registerErrorMessages() 等与 Zpte:: 完全等价。
     *
     * 口径：目标方法在静态层不存在时，由 PHP 原生抛 undefined method
     * （与原生调用语义一致，不做额外包装）。
     *
     * @param string $name 方法名
     * @param array $args 参数
     * @return mixed 引擎静态层返回值
     */
    public static function __callStatic($name, $args)
    {
        return call_user_func_array(array('Zpte', $name), $args);
    }


    /**
     * 实例配置写入（实例通道的"单独设置"——对应静态通道的
     * Zpte::setSiteConfValue / clearSiteConfValue）
     *
     * 写入即对后续渲染生效（配置经叠加机制在渲染回调期合并进
     * siteConf，与构造参数同通道）。$value 传 null = 从实例配置
     * 移除该键（回退 siteConf / 引擎默认）——实例配置天然分层，
     * 无"写 null 怪味"问题。
     *
     * @param string $key 配置键（与 siteConf 键同名，如 tpl_error_lang）
     * @param mixed $value 值（null = 移除）
     * @return $this
     */
    public function setConfig($key, $value)
    {
        $key = (string)$key;
        if ($key === '') {
            return $this;
        }
        if ($value === null) {
            unset($this->config[$key]);
        } else {
            $this->config[$key] = $value;
        }
        return $this;
    }

    /** 编译模板（token 编译内核，含结构校验） */
    public function parse($template)
    {
        return $this->withSiteConf(function () use ($template) {
            return Zpte::parse($template, (string)$this->getConfig('tplDir', ''), (string)$this->getConfig('cacheDir', ''));
        });
    }

    /** 渲染模板文件（委托 outString，实例配置叠加）；
     *  参数序对用户友好：vars 在前，forceRefreshCache 极少用居后 */
    public function outString($tplFileName, $vars = null, $forceRefreshCache = false)
    {
        return $this->withSiteConf(function () use ($tplFileName, $forceRefreshCache, $vars) {
            return Zpte::outString($tplFileName, (string)$this->getConfig('tplDir', ''), (string)$this->getConfig('cacheDir', ''), $forceRefreshCache, $vars);
        });
    }

    /** 编译模板文件为缓存 PHP（委托 outCache，实例配置叠加） */
    public function outCache($tplFileName, $forceRefreshCache = false)
    {
        return $this->withSiteConf(function () use ($tplFileName, $forceRefreshCache) {
            return Zpte::outCache($tplFileName, (string)$this->getConfig('tplDir', ''), (string)$this->getConfig('cacheDir', ''), $forceRefreshCache);
        });
    }

    /** 结构诊断（委托 validate，实例配置叠加） */
    public function validate($template)
    {
        return $this->withSiteConf(function () use ($template) {
            return Zpte::validate($template);
        });
    }

    /** 结构化结构诊断（v1.13.0，委托静态） */
    public function validateDetailed($template)
    {
        return $this->withSiteConf(function () use ($template) {
            return Zpte::validateDetailed($template);
        });
    }

    /** 读取最近一次编译的 source map（委托静态） */
    public function getLastSourceMap()
    {
        return Zpte::getLastSourceMap();
    }

    /** 注册自定义指令（委托静态注册表；L14 复核修复：补 $options 转发——弃用标记等元数据实例层可用） */
    public function registerDirective($name, callable $handler, $position = 'after', $options = array())
    {
        return Zpte::registerDirective($name, $handler, $position, $options);
    }

    /** 注册自定义函数/过滤器（委托静态注册表；L14 复核修复：补 $options 转发） */
    public function registerFunction($name, callable $handler, $position = 'after', $options = array())
    {
        return Zpte::registerFunction($name, $handler, $position, $options);
    }

    /**
     * 统一输出入口（委托静态 out，实例配置叠加）
     *
     * 参数序对用户友好：vars 在前，forceRefreshCache / cacheMod 居后。
     *
     * @param string $tplFileName 模板文件名
     * @param array|null $vars 显式变量
     * @param bool $forceRefreshCache 是否强制刷新缓存
     * @param int $cacheMod 输出模式（ZPTE_CACHE_MOD_*）
     * @return mixed 依模式返回产物路径 / HTML 内容 / PHP 代码
     */
    public function out($tplFileName, $vars = null, $forceRefreshCache = false, $cacheMod = ZPTE_CACHE_MOD_PHPC)
    {
        return $this->withSiteConf(function () use ($tplFileName, $forceRefreshCache, $cacheMod, $vars) {
            return Zpte::out($tplFileName, (string)$this->getConfig('tplDir', ''), (string)$this->getConfig('cacheDir', ''), $forceRefreshCache, $cacheMod, $vars);
        });
    }

    /** 渲染为 HTML 缓存（委托 outHTML，实例配置叠加） */
    public function outHTML($tplFileName, $vars = null, $forceRefreshCache = false, $outMod = ZPTE_CACHE_MOD_HTML)
    {
        return $this->withSiteConf(function () use ($tplFileName, $forceRefreshCache, $outMod, $vars) {
            return Zpte::outHTML($tplFileName, (string)$this->getConfig('tplDir', ''), (string)$this->getConfig('cacheDir', ''), $forceRefreshCache, $outMod, $vars);
        });
    }

    /** 编译模板文件返回可 eval 的 PHP 代码（委托 outEval，实例配置叠加） */
    public function outEval($tplFileName)
    {
        return $this->withSiteConf(function () use ($tplFileName) {
            return Zpte::outEval($tplFileName, (string)$this->getConfig('tplDir', ''));
        });
    }

    /** 直接 include 渲染模板（委托 includeTemplate，实例配置叠加） */
    public function includeTemplate($tplFileName, $vars = null, $forceRefreshCache = false)
    {
        return $this->withSiteConf(function () use ($tplFileName, $forceRefreshCache, $vars) {
            return Zpte::includeTemplate($tplFileName, (string)$this->getConfig('tplDir', ''), (string)$this->getConfig('cacheDir', ''), $forceRefreshCache, $vars);
        });
    }

    /** 取模板变量数组（委托 getTemplateVars，实例配置叠加） */
    public function getTemplateVars($explicitVars = null)
    {
        return $this->withSiteConf(function () use ($explicitVars) {
            return Zpte::getTemplateVars($explicitVars);
        });
    }

    /** 语法检查（委托 check_syntax，实例配置叠加；语法错误 halt，正确返回 true） */
    public function check_syntax($filename, $tplName = '')
    {
        return $this->withSiteConf(function () use ($filename, $tplName) {
            return Zpte::check_syntax($filename, $tplName);
        });
    }

    /** 未转义输出审计（委托 audit，实例配置叠加） */
    public function audit($template)
    {
        return $this->withSiteConf(function () use ($template) {
            return Zpte::audit($template);
        });
    }

    /** 注册校验器（委托静态注册表） */
    public function registerValidator(callable $validator)
    {
        return Zpte::registerValidator($validator);
    }

    /** 带显式变量包含编译产物（委托静态） */
    public function includeCompiledWithVars($compiledFile, $vars)
    {
        return Zpte::includeCompiledWithVars($compiledFile, $vars);
    }

    /** 产物行号 → 模板行号反查（委托静态） */
    public function mapCompiledLine($compiledLine, $sourceMap = null)
    {
        return Zpte::mapCompiledLine($compiledLine, $sourceMap);
    }

    /** 校验总开关（委托静态） */
    public function setValidationEnabled($enable)
    {
        return Zpte::setValidationEnabled($enable);
    }

    /** 校验总开关状态（委托静态） */
    public function isValidationEnabled()
    {
        return Zpte::isValidationEnabled();
    }

    /** 已注册指令内省（委托静态） */
    public function getRegisteredDirectives()
    {
        return Zpte::getRegisteredDirectives();
    }

    /** 已注册函数/过滤器内省（委托静态） */
    public function getRegisteredFunctions()
    {
        return Zpte::getRegisteredFunctions();
    }

    /** 已注册校验器内省（委托静态） */
    public function getRegisteredValidators()
    {
        return Zpte::getRegisteredValidators();
    }

    /** 沙箱表达式检查（委托静态，实例配置叠加） */
    public function checkExpressionAllowed($expr, $line = 0)
    {
        return $this->withSiteConf(function () use ($expr, $line) {
            return Zpte::checkExpressionAllowed($expr, $line);
        });
    }

    /** 加载内置插件（委托静态） */
    public function loadBuiltinPlugins()
    {
        return Zpte::loadBuiltinPlugins();
    }
}

// 品牌正名短别名（ZPTE 正名批）：ZpteEngine / ZpteError 自 v1.21.0 反转批起
// 均为真身（声明见上）；旧名经 compat 区 class_alias 等同可用。
// 静态门面另立 Zpte 类（见下）——静态便捷入口不占用实例类名。



// [COMPAT-BEGIN] Zandy_Template 兼容层（v1.21.0 反转批）——旧名与新名等同使用
//（一等公民，无弃用通知），移除时机另行公告；删除本区块即完成清理。
// 撞名口径：宿主与引擎类名冲突属宿主自理——真身名撞名 include 时 fatal，
// 旧名撞名 class_alias 按 PHP 自带语义警告、宿主保留自己的类。
class_alias('ZpteError', 'Zandy_Template_Error');
class_alias('ZpteRuntimeException', 'Zandy_Template_RuntimeException');
class_alias('ZpteSandboxPolicy', 'Zandy_Template_SandboxPolicy');
class_alias('ZpteEngine', 'Zandy_Template_Engine');
class_alias('Zpte', 'Zandy_Template');

// ── ZANDY_TEMPLATE_* 常量镜像（compat）——旧名同值，宿主已定义时让位 ──
defined('ZANDY_TEMPLATE_CACHE_MOD_PHPC') || define('ZANDY_TEMPLATE_CACHE_MOD_PHPC', ZPTE_CACHE_MOD_PHPC);
defined('ZANDY_TEMPLATE_CACHE_MOD_HTML') || define('ZANDY_TEMPLATE_CACHE_MOD_HTML', ZPTE_CACHE_MOD_HTML);
defined('ZANDY_TEMPLATE_CACHE_MOD_EVAL') || define('ZANDY_TEMPLATE_CACHE_MOD_EVAL', ZPTE_CACHE_MOD_EVAL);
defined('ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS') || define('ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS', ZPTE_CACHE_MOD_HTML_CONTENTS);
defined('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT') || define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', ZPTE_DELIMITER_LOGIC_LEFT);
defined('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT') || define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', ZPTE_DELIMITER_LOGIC_RIGHT);
defined('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT') || define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', ZPTE_DELIMITER_VAR_LEFT);
defined('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT') || define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', ZPTE_DELIMITER_VAR_RIGHT);
defined('ZANDY_TEMPLATE_COMPILER_VERSION') || define('ZANDY_TEMPLATE_COMPILER_VERSION', ZPTE_COMPILER_VERSION);
defined('Zandy_Template') || define('Zandy_Template', true); // compat：旧发射产物与宿主存在性检测（新产物已检查 ZPTE_LOADED）
// [COMPAT-END]
} elseif (!class_exists('Zpte', false)) {
    // 宿主预定义了引擎保留标记（ZPTE_LOADED 是引擎内部常量，非公共 API）——
    // 若放行将静默半加载（类不存在、调用点远处才报 class not found）。
    // 按受控报错口径：绝不静默残废，直接说清该谁改。
    die('ZPTE 致命错误：常量 ZPTE_LOADED 已被外部预定义（该名为引擎保留标记）且引擎类未加载——请移除外部定义后重试');
}
