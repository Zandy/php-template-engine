<?php
/**
 * {| 函数输出} 语法测试（v1.19.0）
 *
 * 锁定契约：
 * 1. 词法：`{` 后紧跟 `|` 是零歧义标记——与既有 8 种输出形态前缀互斥；
 *    体内引号感知 + 括号栈平衡扫描（参数字面量里的 } 与 | 不截断标签）；
 * 2. 函数形态：函数名（{|getcwd}）/ 静态方法（含命名空间，{|Helper::shout:'hi'}）；
 * 3. 参数双形态：冒号参数（{|date:'Y-m-d'}，沿用过滤器参数语法）/
 *    括号参数（{|trim("  abc  ")}，函数原生括号）；
 * 4. 过滤器链：{|getcwd|upper|lower} 与 {$var|filter} 完全同构；
 * 5. 安全：调用表达式（函数名 + 参数）经 checkExpressionAllowed——与 {echo}
 *    同一安全门；沙箱下调用面经策略白名单授权；
 * 6. 弃用：{time}/{now}/{date "fmt"}/{CONST_NAME} 编译时触发 getDeprecations()
 *    收集（策略②：当前版本功能保留 + 通知，下个 MINOR 移除）；
 * 7. 静态文本安全：无 {| 前缀的花括号（CSS/JS/字面 {）不误判；
 * 8. PHP 5.6 产物兼容（php -l + 无新语法）；
 * 9. constant 过滤器（同批，内置 28 → 29）：{'PHP_VERSION'|constant} 过滤器通道——
 *    字面量已定义 → 编译期内联；未定义字面量/动态名 → 运行时 constant() 解析；
 *    与 {|constant:'PHP_VERSION'} 函数通道并存（不同语法入口，互不冲突）；
 * 10. 多参数过滤器解析修复（同批）：number_format / slice 改用顶层逗号分割
 *    （感知引号/括号）——千分位 "," 不再被 explode 误拆。
 *
 * 编写守则：渲染/halt 用例一律子进程隔离（编译产物语法错误在 PHP 5.6 下是
 * 不可捕获的 fatal error）；纯编译/词法/校验用例进程内完成。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/filters.php';

class PipeFuncTest extends TestKit
{
    /** 进程内并排比对的分隔符（分隔同一模板里的两个片段） */
    const SEP = '<<|ZTE-PF|>>';

    private $root;
    private $tplDir;
    private $cacheDir;
    private $seq = 0;
    private $notices = array();

    public function __construct()
    {
        $this->root = self::makeRoot('zte_pipefunc_');
        $this->tplDir = $this->root . 'tpl/';
        $this->cacheDir = $this->root . 'cache/';
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        // 子进程渲染用辅助类：全局类 + 命名空间类（静态方法两种形态）
        file_put_contents($this->root . 'helpers.php', <<<'EOP'
<?php
namespace {
    class ZtePipeFuncHelper
    {
        public static function shout($s) { return strtoupper($s); }
        public static function answer() { return 'OK'; }
    }
}
namespace ZtePipeFunc\Support {
    class Str
    {
        public static function shout($s) { return strtoupper($s); }
    }
}
EOP
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    // ==================== 基建 ====================

    /**
     * 子进程渲染：写模板 → 引擎渲染 → 哨兵之间即渲染结果
     *
     * @param string $tpl 模板内容
     * @param array $vars 注入 $GLOBALS 的模板变量
     * @param array $siteConf 覆盖的站点配置键
     * @param string $prelude 引擎加载后、渲染前执行的 PHP 片段（策略对象等）
     * @param string $defines 引擎加载前执行的 PHP 片段（定界符 define）
     * @return array ok=是否完成渲染；out=渲染结果；raw=完整 stdout；stderr
     */
    private function render($tpl, $vars = array(), $siteConf = array(), $prelude = '', $defines = '')
    {
        $name = 'pf_' . ($this->seq++) . '.htm';
        self::writeTemplate($this->root, $name, $tpl);
        $conf = array(
            'tplBaseDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
            'tpl_debug' => true,
        );
        foreach ($siteConf as $k => $v) {
            $conf[$k] = $v;
        }
        $varsCode = '';
        foreach ($vars as $k => $v) {
            $varsCode .= '$GLOBALS[' . var_export($k, true) . '] = ' . var_export($v, true) . ";\n";
        }
        $body = $defines
            . self::bootstrapCode($this->root)
            . '$GLOBALS[\'siteConf\'] = ' . var_export($conf, true) . ";\n"
            . 'require_once ' . var_export(self::baseDir() . '/plugins/filters.php', true) . ";\n"
            . 'require_once ' . var_export($this->root . 'helpers.php', true) . ";\n"
            . $varsCode
            . $prelude
            // 变量同时经 outString 的 $vars 显式传入：沙箱模式下 $GLOBALS 注入
            // 被收紧（V2-09），显式传参是两种模式都成立的注入通道
            . 'echo "\\x01" . Zandy_Template::outString(' . var_export($name, true) . ', '
            . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ', false, ' . var_export($vars, true) . ") . \"\\x02\";\n";
        $stderr = '';
        $raw = self::runPhp($body, $stderr);
        $start = strpos($raw, "\x01");
        $end = strpos($raw, "\x02");
        if ($start === false || $end === false || $end < $start) {
            // 哨兵不完整：编译期 halt 或运行期致命错
            return array('ok' => false, 'out' => null, 'raw' => $raw, 'stderr' => $stderr);
        }
        return array(
            'ok' => true,
            'out' => substr($raw, $start + 1, $end - $start - 1),
            'raw' => $raw,
            'stderr' => $stderr,
        );
    }

    /** 子进程渲染后回传弃用键列表（逗号分隔） */
    private function renderDumpDeprecationKeys($tpl)
    {
        $name = 'pf_' . ($this->seq++) . '.htm';
        self::writeTemplate($this->root, $name, $tpl);
        $conf = array(
            'tplBaseDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        $body = self::bootstrapCode($this->root)
            . '$GLOBALS[\'siteConf\'] = ' . var_export($conf, true) . ";\n"
            . 'Zandy_Template::outString(' . var_export($name, true) . ', '
            . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ");\n"
            . '$__keys = array();' . "\n"
            . 'foreach (Zandy_Template::getDeprecations() as $__d) { $__keys[] = $__d[\'key\']; }' . "\n"
            . 'echo implode(\',\', $__keys);' . "\n";
        return self::runPhp($body);
    }

    /** 失败摘要（断言 detail 用） */
    private function brief($r)
    {
        $text = $r['raw'] !== '' ? $r['raw'] : $r['stderr'];
        return '子进程输出：' . var_export(substr((string)$text, 0, 400), true);
    }

    /** 断言渲染逐字节一致 */
    private function expectOutput($tpl, $expected, $message, $vars = array(), $siteConf = array(), $prelude = '', $defines = '')
    {
        $r = $this->render($tpl, $vars, $siteConf, $prelude, $defines);
        $this->assertTrue($r['ok'] && $r['out'] === $expected, $message,
            '期望 ' . var_export($expected, true) . '，实际 ' . ($r['ok'] ? var_export($r['out'], true) : $this->brief($r)));
    }

    /** 断言渲染未完成且输出含全部指定诊断片段（编译期 halt / 运行期致命错） */
    private function expectHalt($tpl, $needles, $message, $vars = array(), $siteConf = array(), $prelude = '', $defines = '')
    {
        $r = $this->render($tpl, $vars, $siteConf, $prelude, $defines);
        $all = $r['raw'] . "\n" . $r['stderr'];
        $ok = !$r['ok'];
        foreach ((array)$needles as $needle) {
            $ok = $ok && strpos($all, $needle) !== false;
        }
        $this->assertTrue($ok, $message, $this->brief($r));
    }

    /**
     * 断言两个片段在同一进程内渲染结果一致（{|a} 与 {echo …} 同级输出）
     * @param int $tolerance 数值容差（时间戳跨秒：1）
     */
    private function expectParity($left, $right, $message, $vars = array(), $siteConf = array(), $prelude = '', $tolerance = 0)
    {
        $r = $this->render($left . self::SEP . $right, $vars, $siteConf, $prelude);
        $parts = $r['ok'] ? explode(self::SEP, (string)$r['out']) : array();
        $ok = count($parts) === 2;
        if ($ok && $tolerance > 0) {
            $ok = abs((float)$parts[0] - (float)$parts[1]) <= $tolerance;
        } elseif ($ok) {
            $ok = $parts[0] === $parts[1];
        }
        $this->assertTrue($ok, $message, $r['ok']
            ? '左 ' . var_export($parts[0], true) . '，右 ' . var_export(isset($parts[1]) ? $parts[1] : null, true)
            : $this->brief($r));
    }

    /** 进程内编译并捕获 E_USER_DEPRECATED（返回 getDeprecations() 列表） */
    private function compileCollect($tpl)
    {
        $this->notices = array();
        $test = $this;
        set_error_handler(function ($no, $msg) use ($test) {
            if ($no === E_USER_DEPRECATED) {
                $test->notices[] = $msg;
                return true;
            }
            return false;
        });
        try {
            Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
        } finally {
            restore_error_handler();
        }
        return Zandy_Template::getDeprecations();
    }

    /** 弃用键列表 */
    private static function deprecationKeys($deps)
    {
        $keys = array();
        foreach ($deps as $dep) {
            $keys[] = $dep['key'];
        }
        return $keys;
    }

    /** 按键取弃用文案 */
    private static function deprecationMessage($deps, $key)
    {
        foreach ($deps as $dep) {
            if ($dep['key'] === $key) {
                return $dep['message'];
            }
        }
        return '';
    }

    /** 反射调用词法器（三态词法契约） */
    private static function lexTokens($tpl)
    {
        $m = new ReflectionMethod('Zandy_Template', 'lexTokenStream');
        if (PHP_VERSION_ID < 80100) {
            // PHP 8.1 起反射默认可访问私有成员，setAccessible 已弃用（8.5 噪音）
            $m->setAccessible(true);
        }
        return $m->invoke(null, $tpl);
    }

    // ==================== 用例 ====================

    /** 契约 2a：裸函数调用（无参数） */
    public function testBareFunctions()
    {
        $this->expectParity('{|time}', '{echo time()}', '{|time} 与 {echo time()} 输出一致', array(), array(), '', 1);
        $r = $this->render('{|time}');
        $this->assertTrue($r['ok'] && preg_match('/^\d{10}$/', (string)$r['out']) === 1, '{|time} 输出 10 位时间戳', $this->brief($r));

        $r = $this->render('{|getcwd}');
        $this->assertTrue($r['ok'] && $r['out'] === getcwd(), '{|getcwd} 输出当前工作目录', $this->brief($r));

        $r = $this->render('{|memory_get_usage}');
        $this->assertTrue($r['ok'] && preg_match('/^\d+$/', (string)$r['out']) === 1 && (int)$r['out'] > 0,
            '{|memory_get_usage} 输出字节数', $this->brief($r));

        $this->expectOutput('{|phpversion}', PHP_VERSION, '{|phpversion} 输出 PHP 版本');
        $this->expectOutput('{|getcwd()}', getcwd(), '{|getcwd()} 空括号显式形态等价 {|getcwd}');
        $this->expectOutput('{| getcwd | upper }', strtoupper(getcwd()), '体内与链段首尾空白容忍（{| getcwd | upper }）');
    }

    /** 契约 3a：冒号参数（沿用过滤器参数语法） */
    public function testColonArgs()
    {
        $r = $this->render("{|date:'Y-m-d'}");
        $this->assertTrue($r['ok'] && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$r['out']) === 1,
            "{|date:'Y-m-d'} 输出日期", $this->brief($r));
        $this->expectParity("{|date:'Y-m-d'}", "{echo date('Y-m-d')}", "冒号参数与 {echo date('Y-m-d')} 输出一致");

        $r = $this->render("{|date:'Y-m-d H:i:s'}");
        $this->assertTrue($r['ok'] && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$r['out']) === 1,
            "{|date:'Y-m-d H:i:s'} 输出日期时间（{now} 的替代写法）", $this->brief($r));
        $this->expectParity("{|date:'Y-m-d H:i:s'}", '{now}', "{|date:'Y-m-d H:i:s'} 与 {now} 输出一致");

        $this->expectParity('{|date:"Y-m-d"}', "{echo date('Y-m-d')}", '冒号参数：双引号格式串');
        $this->expectParity("{|date: 'Y-m-d'}", "{echo date('Y-m-d')}", '冒号两侧空白容忍');
        $this->expectParity("{|date:'Y-m-d', \$ts}", "{echo date('Y-m-d', \$ts)}",
            '冒号参数多实参（字面量 + 变量）', array('ts' => 1700000000));
        $this->expectOutput('{|round:3.14159, 2}', '3.14', '冒号参数多实参（{|round:3.14159, 2}）');
        $this->expectOutput("{|str_repeat:'ab', 2}", 'abab', "冒号参数（{|str_repeat:'ab', 2}）");
    }

    /** 契约 3b：括号参数（函数原生括号）+ 平衡扫描 */
    public function testParenArgs()
    {
        $this->expectOutput('{|trim("  abc  ")}', 'abc', '括号参数（双引号）：{|trim("  abc  ")}');
        $this->expectOutput("{|trim('  abc  ')}", 'abc', '括号参数（单引号）');
        $this->expectOutput('{|round(3.14159, 2)}', '3.14', '括号参数：{|round(3.14159, 2)}');
        $this->expectOutput('{|round(sqrt(16), 1)}', '4', '括号嵌套（参数内函数调用）');
        $this->expectOutput("{|sprintf('%s-%s', 'a', 'b')}", 'a-b', '括号参数多实参');
        $this->expectOutput('{|trim ( "  abc  " ) }', 'abc', '括号与逗号两侧空白容忍');

        // 平衡扫描：字符串字面量里的 } 与 | 不截断/不切分标签
        $this->expectOutput("{|str_replace('}', '', 'a}b')}", 'ab', '参数字面量含 } 不截断标签');
        $this->expectOutput("{|str_replace('|', '-', 'a|b')}", 'a-b', '参数字面量含 | 不切分过滤器链');
        // 括号内的位运算 | 不是链分隔符
        $this->expectOutput('{|decbin(1|6)}', '111', '括号内的位运算 | 不切分');
        // 数组字面量的方括号参与平衡
        $this->expectOutput("{|json_encode(array('k' => 'v'))}", '{"k":"v"}', '参数含数组字面量（方括号平衡）');
        // 字面量内的花括号不影响平衡
        $this->expectOutput("{|str_replace('{', '', '{x}')}", 'x}', '参数字面量含 { 不影响平衡');
        $this->expectOutput('{|json_encode(array("k" => array(1, 2)))}', '{"k":[1,2]}', '参数字面量含双引号串');
    }

    /** 契约 2b：静态方法调用（含命名空间） */
    public function testStaticMethods()
    {
        $this->expectOutput("{|ZtePipeFuncHelper::shout:'hi'}", 'HI', "静态方法冒号参数：{|Helper::shout:'hi'}");
        $this->expectOutput("{|ZtePipeFuncHelper::shout('hi')}", 'HI', '静态方法括号参数');
        $this->expectOutput("{|ZtePipeFuncHelper::shout:\$name}", 'HI', '静态方法参数为变量', array('name' => 'hi'));
        $this->expectOutput('{|ZtePipeFuncHelper::answer}', 'OK', '静态方法无参数');
        $this->expectOutput("{|ZtePipeFunc\\Support\\Str::shout:'yo'}", 'YO', "命名空间静态方法：{|Ns\\Cls::m:'yo'}");
        $this->expectOutput("{|\\ZtePipeFunc\\Support\\Str::shout:'yo'}", 'YO', "完全限定名：{|\\Ns\\Cls::m:'yo'}");
        $this->expectParity("{|ZtePipeFuncHelper::shout:'hi'}", "{echo ZtePipeFuncHelper::shout('hi')}",
            "静态方法与 {echo Helper::shout('hi')} 输出一致");
    }

    /** 契约 4：过滤器链（与 {$var|filter} 完全同构） */
    public function testFilterChain()
    {
        $this->expectParity('{|getcwd|upper|lower}', '{echo strtolower(strtoupper(getcwd()))}', '{|getcwd|upper|lower} 链式组合');
        $this->expectOutput('{|getcwd|upper|lower}', getcwd(), '{|getcwd|upper|lower} 结果同 getcwd()');
        $this->expectParity("{|date:'Y-m-d'|upper}", "{echo strtoupper(date('Y-m-d'))}", "{|date:'Y-m-d'|upper} 参数 + 链式");
        $this->expectOutput("{|ZtePipeFuncHelper::shout:'hi'|upper}", 'HI', "静态方法 + 链式：{|Helper::shout:'hi'|upper}");
        $this->expectOutput("{|str_repeat:'a', 5|upper|truncate:4}", 'AAAA', '三级链 + 过滤器参数');
        $this->expectOutput("{|trim('  <b>x</b>  ')|escape}", '&lt;b&gt;x&lt;/b&gt;', '链上显式 |escape');
        $this->expectOutput('{|getcwd|raw}', getcwd(), '链上单独 |raw');
        // 过滤器参数为表达式（$ 开头直通——与管道同款沙箱复检门）
        $this->expectOutput("{|str_repeat:'a', 5|truncate:\$n}", 'aaa', '过滤器参数为变量（{|…|truncate:$n}）', array('n' => 3));
        // 链过滤器名大小写不敏感（与管道同款查表回退）
        $this->expectOutput("{|str_repeat:'a', 2|UPPER}", 'AA', '链过滤器名大小写不敏感');
    }

    /** 契约 5：与 {echo} 同级——输出逐字节一致 */
    public function testEchoParity()
    {
        $this->expectParity('{|getcwd}', '{echo getcwd()}', '{|getcwd} 与 {echo getcwd()} 输出一致');
        $this->expectParity("{|date:'Y-m-d'}", "{echo date('Y-m-d')}", "{|date:'Y-m-d'} 与 {echo date('Y-m-d')} 输出一致");
        $this->expectParity('{|trim("  abc  ")}', '{echo trim("  abc  ")}', '括号参数与 {echo} 输出一致');
        $this->expectParity("{|ZtePipeFuncHelper::shout:'hi'|upper}", "{echo strtoupper(ZtePipeFuncHelper::shout('hi'))}",
            '静态方法 + 链式与 {echo} 输出一致');
        // autoescape 块内：与 {echo} 同款上下文转义
        $this->expectOutput("<!--{autoescape html}-->{|trim('  <i>  ')}<!--{/autoescape}-->", '&lt;i&gt;',
            'autoescape html 块内 {|} 按 {echo} 同款转义');
        $this->expectOutput("<!--{autoescape url}-->{|trim('  a b  ')}<!--{/autoescape}-->", 'a%20b',
            'autoescape url 块内 {|} 按 {echo} 同款转义');
        $this->expectParity("<!--{autoescape js}-->{|json_encode(array('k' => 'v'))}<!--{/autoescape}-->",
            "<!--{autoescape js}-->{echo json_encode(array('k' => 'v'))}<!--{/autoescape}-->",
            'autoescape js 块内 {|} 与 {echo} 输出一致');
    }

    /** 契约 5b：转义语义——无链 ≡ {echo}（直出），带链 ≡ {$var|filter}（auto_escape/raw/escape） */
    public function testEscapingSemantics()
    {
        $this->expectOutput("{|trim('  <b>  ')}", '<b>', '默认口径：无链 {|} 直出（同 {echo}）');
        $this->expectOutput("{|trim('  <b>  ')}", '<b>', 'auto_escape 开启：无链 {|} 仍直出（同 {echo}）',
            array(), array('auto_escape' => true));
        $this->expectOutput("{|trim('  <b>  ')|upper}", '&lt;B&gt;', 'auto_escape 开启：带链 {|} 追加转义（同管道）',
            array(), array('auto_escape' => true));
        $this->expectOutput("{|trim('  <b>  ')|raw}", '<b>', 'auto_escape 开启：链上 raw 豁免',
            array(), array('auto_escape' => true));
        $this->expectOutput("{|trim('  <b>  ')|escape}", '&lt;b&gt;', '链上显式 escape');
        $this->expectOutput("{|trim('  <b>  ')}", '&lt;b&gt;', '默认转义（setDefaultEscape html）：无链 {|} 按上下文转义（同 {echo}）',
            array(), array(), "Zandy_Template::setDefaultEscape('html');\n");
        $this->expectOutput("{|trim('  <b>  ')|upper}", '&lt;B&gt;', '默认转义：带链 {|} 按上下文转义（同管道）',
            array(), array(), "Zandy_Template::setDefaultEscape('html');\n");
        // 产物语法开关（nowdoc）下输出一致
        $this->expectOutput("{|trim('  abc  ')}", 'abc', 'tpl_product_syntax=nowdoc 下 {|} 输出一致',
            array(), array('tpl_product_syntax' => 'nowdoc'));
    }

    /** 契约 5c：沙箱——调用面经策略白名单授权 */
    public function testSandbox()
    {
        $sandbox = array('tpl_sandbox' => true);
        // 布尔沙箱（未配策略）：{|} 是纯调用面，无白名单可依 → fail-closed
        $this->expectHalt("{|system:'ls'}", 'tpl_sandbox_policy', "沙箱（tpl_sandbox=true）：{|system:'ls'} 被拦截", array(), $sandbox);
        // 策略白名单：date 放行 / system 拒绝
        $policy = "\$__p = new Zandy_Template_SandboxPolicy(); \$__p->allowFunction('date');"
            . " \$GLOBALS['siteConf']['tpl_sandbox_policy'] = \$__p;\n";
        $r = $this->render("{|date:'Y-m-d'}", array(), $sandbox, $policy);
        $this->assertTrue($r['ok'] && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$r['out']) === 1,
            "沙箱策略：白名单函数 date 放行（{|date:'Y-m-d'}）", $this->brief($r));
        $this->expectHalt("{|system:'ls'}", '禁止调用函数 system', "沙箱策略：{|system:'ls'} 被拦截（禁止调用函数 system）",
            array(), $sandbox, $policy);
        // 静态方法：类名/方法名经 allowStatic 授权
        $this->expectHalt("{|ZtePipeFuncHelper::shout:'hi'}", '禁止静态调用/实例化', '沙箱策略：未授权静态方法被拦截',
            array(), $sandbox, $policy);
        $staticPolicy = "\$__p = new Zandy_Template_SandboxPolicy(); \$__p->allowStatic('ZtePipeFuncHelper::shout');"
            . " \$GLOBALS['siteConf']['tpl_sandbox_policy'] = \$__p;\n";
        $this->expectOutput("{|ZtePipeFuncHelper::shout:'hi'}", 'HI', '沙箱策略：授权静态方法放行',
            array(), $sandbox, $staticPolicy);
        // 参数同样送检：超全局在布尔沙箱即拒绝
        $this->expectHalt("{|date:\$GLOBALS['ts']}", '超全局', '沙箱：参数含超全局被拦截', array(), $sandbox, $policy);
        // 与 {echo} 同一安全门：同一策略下两者裁决一致
        $this->expectHalt("{echo system('ls')}", '禁止调用函数 system', "同一策略下 {echo system('ls')} 同样被拦截",
            array(), $sandbox, $policy);
        $this->expectHalt('{|getcwd}', '禁止调用函数 getcwd', '沙箱策略：非白名单函数 {|getcwd} 被拦截',
            array(), $sandbox, $policy);
        $this->expectHalt('{echo getcwd()}', '禁止调用函数 getcwd', '同一策略下 {echo getcwd()} 同样被拦截',
            array(), $sandbox, $policy);
    }

    /** 契约 6：{time}/{now}/{date}/{CONST_NAME} 弃用通知（编译即收集，键 output:*） */
    public function testDeprecationNotices()
    {
        Zandy_Template::clearDeprecations();
        $deps = $this->compileCollect('{time}');
        $this->assertTrue(in_array('output:time', self::deprecationKeys($deps), true), '{time} 触发弃用收集（output:time）',
            '实际键 ' . var_export(self::deprecationKeys($deps), true));
        $this->assertTrue(strpos(self::deprecationMessage($deps, 'output:time'), '{|time}') !== false,
            '{time} 弃用文案含替代写法 {|time}');
        $this->assertTrue(count($this->notices) > 0, '{time} 触发 E_USER_DEPRECATED');

        Zandy_Template::clearDeprecations();
        $deps = $this->compileCollect('{now}');
        $this->assertTrue(in_array('output:now', self::deprecationKeys($deps), true), '{now} 触发弃用收集（output:now）',
            '实际键 ' . var_export(self::deprecationKeys($deps), true));
        $this->assertTrue(strpos(self::deprecationMessage($deps, 'output:now'), "{|date:'Y-m-d H:i:s'}") !== false,
            "{now} 弃用文案含替代写法 {|date:'Y-m-d H:i:s'}");

        Zandy_Template::clearDeprecations();
        $deps = $this->compileCollect('{date "Y-m-d"}');
        $this->assertTrue(in_array('output:date', self::deprecationKeys($deps), true), '{date "Y-m-d"} 触发弃用收集（output:date）',
            '实际键 ' . var_export(self::deprecationKeys($deps), true));
        $this->assertTrue(strpos(self::deprecationMessage($deps, 'output:date'), '{|date:') !== false,
            '{date} 弃用文案含替代写法 {|date:…}');

        Zandy_Template::clearDeprecations();
        $deps = $this->compileCollect('{PHP_EOL}');
        $this->assertTrue(in_array('output:const', self::deprecationKeys($deps), true), '{CONST_NAME} 触发弃用收集（output:const）',
            '实际键 ' . var_export(self::deprecationKeys($deps), true));
        $this->assertTrue(strpos(self::deprecationMessage($deps, 'output:const'), "{|constant:") !== false,
            '{CONST_NAME} 弃用文案含替代写法 {|constant:…}');

        // 去重：同键每进程只收集一次（同模板多次出现 / 二次编译）
        Zandy_Template::clearDeprecations();
        $this->compileCollect('{time}{time}');
        $countAfterFirst = count(Zandy_Template::getDeprecations());
        $this->compileCollect('{time}');
        $this->assertTrue($countAfterFirst === 1 && count(Zandy_Template::getDeprecations()) === 1,
            '弃用同键去重（多次编译只收集一次）', '实际 ' . $countAfterFirst . '/' . count(Zandy_Template::getDeprecations()));

        // 无误报：{LANG}/{echo}/{|time}/{|constant:…}/管道不触发
        Zandy_Template::clearDeprecations();
        $this->compileCollect("{LANG greet}{|time}{|constant:'PHP_VERSION'}{echo time()}{\$v|upper}");
        $this->assertTrue(Zandy_Template::getDeprecations() === array(), '{LANG}/{echo}/{|time}/{|constant:…}/管道不触发弃用',
            '实际 ' . var_export(Zandy_Template::getDeprecations(), true));
        Zandy_Template::clearDeprecations();
    }

    /** 契约 6b：弃用形态当前版本功能保留（渲染结果不变）+ 渲染进程同样收集 */
    public function testDeprecationRetained()
    {
        $r = $this->render('{time}');
        $this->assertTrue($r['ok'] && preg_match('/^\d{10}$/', (string)$r['out']) === 1, '{time} 弃用后仍输出时间戳', $this->brief($r));
        $r = $this->render('{now}');
        $this->assertTrue($r['ok'] && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$r['out']) === 1,
            '{now} 弃用后仍输出日期时间', $this->brief($r));
        $r = $this->render('{date "Y-m-d"}');
        $this->assertTrue($r['ok'] && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$r['out']) === 1,
            '{date "Y-m-d"} 弃用后仍输出格式化日期', $this->brief($r));
        $this->expectParity('{now}', "{|date:'Y-m-d H:i:s'}", '{now} 与替代写法 {|date:\'Y-m-d H:i:s\'} 输出一致');
        $r = $this->render('{PHP_VERSION}');
        $this->assertTrue($r['ok'] && $r['out'] === PHP_VERSION, '{CONST_NAME} 弃用后仍输出常量值', $this->brief($r));

        $keys = $this->renderDumpDeprecationKeys('{time}{now}{date "Y"}{PHP_VERSION}');
        $this->assertTrue(strpos($keys, 'output:time') !== false && strpos($keys, 'output:now') !== false
            && strpos($keys, 'output:date') !== false && strpos($keys, 'output:const') !== false,
            '渲染进程（outString）编译时同样收集四键', '实际 ' . var_export($keys, true));
    }

    /** 契约 7：静态文本安全——无 {| 前缀的花括号不误判 */
    public function testStaticTextSafety()
    {
        $cases = array(
            'CSS 花括号' => '<style>.a{color: red}</style>',
            'CSS 多规则' => '<style>.a{color:red}.b{display:none}</style>',
            'JS 花括号' => '<script>if(x){y()}</script>',
            'JS 对象字面量' => '<script>function f(a) { return a ? {"k": 1} : {}; }</script>',
            '字面 {' => '字面 { 大括号',
            '配对花括号文本' => 'a { b } c',
            '{ 与 | 之间有空格（标记要求紧邻）' => '{ |getcwd}',
        );
        foreach ($cases as $label => $tpl) {
            $this->expectOutput($tpl, $tpl, $label . '：原样输出');
        }
        $this->expectOutput('<!--{literal}-->{|getcwd}<!--{/literal}-->', '{|getcwd}', 'literal 块内 {|} 逐字输出');
        $this->expectOutput('A<!--{* {|getcwd} *}-->B', 'AB', '模板注释内的 {|} 随注释剥离');
        $this->expectOutput("<!--{php}-->echo '{|getcwd}';<!--{/php}-->", '{|getcwd}', 'php 块体内的 {|} 不 token 化');
        $this->expectOutput("```\n{|getcwd}\n```", "```\n{|getcwd}\n```", 'markdown 代码栅栏内 {|} 逐字输出（展示上下文）');
        $this->expectOutput("{{|str_repeat:'x', 2}}", '{xx}', '{{ … }}：内层 {|} 仍按函数输出识别');
        $this->expectOutput("{\$v}{|str_repeat:'x', 2}{\$v}", 'axxa', '与 {$var} 紧邻共存', array('v' => 'a'));
    }

    /** 契约 7b：编译期诊断（halt 子进程验证）——不预检函数存在性，语法错误 fail-fast */
    public function testSyntaxErrors()
    {
        $this->expectHalt("A\n{|getcwd", array('未闭合', '第 2 行'), '{| 未闭合 → 编译期 halt（含行号）');
        $this->expectHalt("A\n{|trim('abc'", array('未闭合', '第 2 行'), '引号未闭合致标签体延伸至文末 → 未闭合诊断');
        $this->expectHalt('{|trim("abc"}', array("'{| 函数输出}'", '括号'), '括号不配对 → 编译期 halt');
        $this->expectHalt('{|getcwd)}', array("'{| 函数输出}'", '括号'), '多余右括号 → 编译期 halt');
        $this->expectHalt('{|}', '语法非法', '空体 → 语法非法');
        $this->expectHalt('{| }', '语法非法', '纯空白体 → 语法非法');
        $this->expectHalt('{|$x}', '语法非法', '函数名位置是变量 → 语法非法');
        $this->expectHalt('{|getcwd:}', '语法非法', '冒号后缺参数 → 语法非法');
        $this->expectHalt('{|getcwd||upper}', '语法非法', '空过滤器段 → 语法非法');
        $this->expectHalt('{|getcwd|}', '语法非法', '尾随 | → 语法非法');
        $this->expectHalt('{|foo bar}', '语法非法', '函数名后多余词 → 语法非法');
        $this->expectHalt('{|getcwd|nosuchfilter_zte}', '未注册的过滤器: "nosuchfilter_zte"', '未注册过滤器 → 编译期 halt（与管道同款诊断）');
        // 不预检函数存在性：语法合法即编译，运行期才报未定义函数
        $this->expectHalt('{|zte_nosuch_function_123}', 'Call to undefined function', '未定义函数不在编译期拦截（运行期错误归用户）');
        $r = $this->render('{|zte_nosuch_function_123}');
        $this->assertTrue(!$r['ok'] && strpos($r['raw'] . $r['stderr'], '模板语法错误') === false,
            '未定义函数：编译期无语法错误诊断');
    }

    /** 契约 7c：validate / validateDetailed 与编译期同源诊断 */
    public function testValidation()
    {
        $diags = Zandy_Template::validateDetailed("A\n{|getcwd");
        $this->assertTrue(count($diags) === 1 && $diags[0]['line'] === 2 && $diags[0]['code'] === 'ZPTE100'
            && strpos($diags[0]['message'], '未闭合') !== false,
            'validateDetailed：{| 未闭合 → ZPTE100 诊断（行号 2）',
            '实际 ' . var_export($diags, true));
        $diags = Zandy_Template::validateDetailed('{|$x}');
        $this->assertTrue(count($diags) === 1 && $diags[0]['line'] === 1 && strpos($diags[0]['message'], '语法非法') !== false,
            'validateDetailed：{| 语法非法 → 诊断', '实际 ' . var_export($diags, true));
        $this->assertTrue(Zandy_Template::validateDetailed('{|getcwd}') === array(), 'validateDetailed：合法 {|} 零诊断');
        $this->assertTrue(Zandy_Template::validateDetailed("{|trim('  abc  ')|upper}") === array(), 'validateDetailed：链式 {|} 零诊断');
        $msgs = Zandy_Template::validate("A\n{|getcwd");
        $this->assertTrue(count($msgs) === 1 && strpos($msgs[0], '未闭合') !== false, 'validate：消息列表含 {| 未闭合');
        $this->assertTrue(Zandy_Template::validate('{|getcwd}') === array(), 'validate：合法 {|} 零诊断');
    }

    /** 契约 1b：定界符矩阵抽样——标记 = VAR_LEFT + |（多字符定界符/同位形态/非括号右定界符） */
    public function testCustomDelimiters()
    {
        // 多字符 VAR 定界符（[[{ … }]]）：字面量里的 } 不终止标签
        $d1 = "define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '[['); define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', ']]');\n"
            . "define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '[[{'); define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '}]]');\n";
        $this->expectOutput("[[if \$ok]]X[[/if]][[{|str_repeat:'ab', 2}]]", 'Xabab', '定界符 [[{ }]]：{|} 标记跟随 VAR_LEFT',
            array('ok' => true), array(), '', $d1);
        $this->expectOutput("[[{|str_replace('}', '', 'a}b')}]]", 'ab', '定界符 [[{ }]]：字面量里的 } 不截断标签',
            array(), array(), '', $d1);
        // 同位形态（逻辑与输出都是 { }）：{|} 与 {if}、CSS 花括号三态并存
        $d2 = "define('ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT', '{'); define('ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT', '}');\n";
        $this->expectOutput('{if $ok}{|str_repeat:\'ab\', 2}{/if}{color:red}', 'abab{color:red}',
            '同位形态：{|} / {if} / CSS 花括号三态并存', array('ok' => true), array(), '', $d2);
        // 右定界符以非括号字符开头（{$ … $}）
        $d3 = "define('ZANDY_TEMPLATE_DELIMITER_VAR_LEFT', '{\$'); define('ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT', '\$}');\n";
        $this->expectOutput("A{\$|str_repeat:'ab', 2\$}B", 'AababB', '定界符 {$ $}：标记为 {$|',
            array(), array(), '', $d3);
    }

    /** 契约 1：词法契约（token kind / 字段 / 行号） */
    public function testLexContract()
    {
        $tokens = self::lexTokens('{|getcwd}');
        $this->assertTrue(count($tokens) === 1 && $tokens[0]['type'] === 'output' && $tokens[0]['kind'] === 'func'
            && $tokens[0]['raw'] === '{|getcwd}' && $tokens[0]['func_body'] === 'getcwd' && $tokens[0]['line'] === 1,
            '词法：{|getcwd} → output/func（func_body/行号）', var_export($tokens, true));

        $tokens = self::lexTokens('A{|trim("}")}B');
        $this->assertTrue(count($tokens) === 3 && $tokens[0]['type'] === 'static' && $tokens[0]['text'] === 'A'
            && $tokens[1]['kind'] === 'func' && $tokens[1]['func_body'] === 'trim("}")'
            && $tokens[2]['type'] === 'static' && $tokens[2]['text'] === 'B',
            '词法：字面量内的 } 不终止标签（静态段 A/B 正确切分）', var_export($tokens, true));

        $tokens = self::lexTokens('{|getcwd');
        $this->assertTrue(count($tokens) === 1 && $tokens[0]['kind'] === 'func_unclosed' && $tokens[0]['func_err'] === 'unclosed',
            '词法：未闭合 → func_unclosed/unclosed', var_export($tokens, true));

        $tokens = self::lexTokens('{|trim("abc"}');
        $this->assertTrue(count($tokens) === 1 && $tokens[0]['kind'] === 'func_unclosed' && $tokens[0]['func_err'] === 'unbalanced',
            '词法：括号不配对 → func_unclosed/unbalanced', var_export($tokens, true));

        $tokens = self::lexTokens('{ |getcwd}');
        $this->assertTrue(count($tokens) === 1 && $tokens[0]['type'] === 'static' && $tokens[0]['text'] === '{ |getcwd}',
            '词法：{ 与 | 不紧邻 → 静态文本', var_export($tokens, true));

        $tokens = self::lexTokens("A\n\nB{|getcwd}\n{|time}");
        $this->assertTrue(count($tokens) === 4 && $tokens[1]['line'] === 3 && $tokens[3]['line'] === 4,
            '词法：{|} 行号随换行推进', var_export($tokens, true));
    }

    /** 契约 8a：产物语义（规格表逐条） */
    public function testProductShape()
    {
        $shape = array(
            '{|getcwd}' => 'echo getcwd();',
            "{|date:'Y-m-d'}" => "echo date('Y-m-d');",
            '{|trim("  abc  ")}' => 'echo trim("  abc  ");',
            "{|ZtePipeFuncHelper::shout:'hi'|upper}" => "echo strtoupper(ZtePipeFuncHelper::shout('hi'));",
            '{|getcwd|upper|lower}' => 'echo strtolower(strtoupper(getcwd()));',
        );
        $last = '';
        foreach ($shape as $tpl => $expected) {
            $last = Zandy_Template::parse($tpl, $this->tplDir, $this->cacheDir);
            $this->assertTrue(strpos($last, $expected) !== false, '产物语义：' . $tpl . ' → ' . $expected, var_export($last, true));
        }
        $this->assertTrue(strpos($last, '{|') === false, '产物不残留 {| 原文');
    }

    /** 契约 8b：产物 PHP 5.6 兼容（php -l + 无新语法形态） */
    public function testProductPhp56Compat()
    {
        $code = Zandy_Template::parse(
            "{|getcwd}{|date:'Y-m-d'}{|trim(\"  abc  \")}{|round(3.14159, 2)}"
            . "{|ZtePipeFuncHelper::shout:'hi'|upper}{|getcwd|upper|lower}{|str_repeat:'a', 5|truncate:2}"
            . "<!--{autoescape html}-->{|trim('  <b>  ')}<!--{/autoescape}-->",
            $this->tplDir,
            $this->cacheDir
        );
        $tmp = tempnam(sys_get_temp_dir(), 'zte_pf_prod_') . '.php';
        file_put_contents($tmp, (Zandy_Template::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ') . $code);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $o, $c);
        @unlink($tmp);
        $this->assertTrue($c === 0, '产物 php -l 通过（5.6 兼容语法形态）', implode("\n", $o));
        $this->assertTrue(strpos($code, '??') === false && strpos($code, '?->') === false
            && preg_match('/\bfn\s*\(/', $code) === 0, '产物无 5.6 后新语法（空合并/箭头函数/nullsafe）');
    }

    /** 契约 5d：未转义输出点审计覆盖 {|}（无链 ≡ echo 直出；带链按管道口径） */
    public function testAudit()
    {
        $report = Zandy_Template::audit("{|trim:\$s}{|getcwd|escape}{|getcwd|raw}<!--{autoescape html}-->{|getcwd}<!--{/autoescape}-->{|getcwd|upper}");
        $types = array();
        foreach ($report as $item) {
            $types[] = $item['type'];
        }
        $this->assertTrue($types === array('函数直出', 'raw管道', '函数直出'),
            'audit：{|} 无链按函数直出计入，escape/上下文转义不计，raw 归 raw管道', var_export($types, true));

        $GLOBALS['siteConf']['auto_escape'] = true;
        $report = Zandy_Template::audit('{|getcwd}{|getcwd|upper}{|getcwd|raw}');
        unset($GLOBALS['siteConf']['auto_escape']);
        $types = array();
        foreach ($report as $item) {
            $types[] = $item['type'];
        }
        $this->assertTrue($types === array('函数直出', 'raw管道'),
            'audit：auto_escape 开启时带链 {|} 已转义不计，无链仍直出计入', var_export($types, true));
    }

    /** 契约 9：constant 过滤器——过滤器通道 {'PHP_VERSION'|constant}（内置 28 → 29） */
    public function testConstantFilter()
    {
        // a. 字面量 + 编译期已定义 → 内联常量值（编译期已知、常量不可重定义、最快）
        $this->expectOutput("{'PHP_VERSION'|constant}", PHP_VERSION, "{'PHP_VERSION'|constant} 输出常量值（编译期内联路径）");
        $this->expectParity("{'PHP_VERSION'|constant}", "{echo constant('PHP_VERSION')}", "{'PHP_VERSION'|constant} 与 {echo constant('PHP_VERSION')} 输出一致");
        $this->expectParity("{'PHP_VERSION'|constant}", '{PHP_VERSION}', "{'PHP_VERSION'|constant} 与 {PHP_VERSION} 输出一致");
        $this->expectOutput('{"PHP_VERSION"|constant}', PHP_VERSION, '双引号字面量同样内联');
        $code = Zandy_Template::parse("{'PHP_VERSION'|constant}", $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($code, 'echo ' . var_export(PHP_VERSION, true) . ';') !== false && strpos($code, 'constant(') === false,
            '内联产物：echo <var_export 的常量值>，产物无运行时 constant() 调用', var_export($code, true));

        // c. 动态常量名 → 运行时 constant() 解析
        $this->expectOutput('{$c|constant}', PHP_VERSION, '动态常量名 {$c|constant} 运行时解析', array('c' => 'PHP_VERSION'));
        $this->expectOutput('{$c|constant|upper}', strtoupper(PHP_VERSION), '动态常量名 + 过滤器链', array('c' => 'PHP_VERSION'));
        $code = Zandy_Template::parse('{$c|constant}', $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($code, 'echo constant($c);') !== false, '动态产物：echo constant($c)', var_export($code, true));

        // b. 字面量但编译期未定义 → 运行时 constant()（渲染前 define 即可取到）
        $code = Zandy_Template::parse("{'ZTE_PF_RT_CONST'|constant}", $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($code, "echo constant('ZTE_PF_RT_CONST');") !== false,
            '编译期未定义字面量产物：constant(\'NAME\')（运行时解析）', var_export($code, true));
        $this->expectOutput("{'ZTE_PF_RT_CONST'|constant}", 'RT', '编译期未定义字面量：渲染前 define 后运行时取到',
            array(), array(), "define('ZTE_PF_RT_CONST', 'RT');\n");

        // 未定义常量兜底：不在编译期拦截，遵循 PHP 语义——constant('未定义') 在
        // PHP 8+ 抛 Error（"Undefined constant"）；PHP 5.6–7.x 仅告警
        // "Couldn't find constant" 并返回 null（抛 Error 是 PHP 8.0 起的行为）
        $r = $this->render("{'ZTE_TEST_UNDEFINED_CONST_XYZ'|constant}");
        $all = $r['raw'] . "\n" . $r['stderr'];
        $this->assertTrue(strpos($all, '模板语法错误') === false, '未定义常量：编译期不拦截（与 {echo} 同哲学）', $this->brief($r));
        if (PHP_VERSION_ID >= 80000) {
            $this->assertTrue(!$r['ok'] && strpos($all, 'Undefined constant') !== false,
                '未定义常量兜底：运行时 Error（PHP 8+）', $this->brief($r));
        } else {
            $this->assertTrue(strpos($all, "Couldn't find constant") !== false,
                '未定义常量兜底：运行时告警并返回 null（PHP 5.6–7.x）', $this->brief($r));
        }

        // 数组常量内联（var_export）后接过滤器链（数组常量依赖 define() 的数组值——PHP 7.0+）
        if (PHP_VERSION_ID >= 70000) {
            $this->expectOutput("{'ZTE_PF_ARR'|constant|json}", '{"k":"v"}', '数组常量内联 + 过滤器链',
                array(), array(), "define('ZTE_PF_ARR', array('k' => 'v'));\n");
        } else {
            echo "○ [跳过] 数组常量内联（PHP 5.6 的 define() 不支持数组值）\n";
        }

        // 内联值可含花括号（位于产物代码段；替换发生在 after 插件通道最后一步，不被二次匹配），输出不变
        define('ZTE_PF_BRACE', '{x}');
        $code = Zandy_Template::parse("{'ZTE_PF_BRACE'|constant}", $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($code, "echo '{x}';") !== false, '内联值含 { 仍内联（defined() 为真即内联）', var_export($code, true));
        $this->expectOutput("{'ZTE_PF_BRACE'|constant}", '{x}', '内联值含 { 输出不变',
            array(), array(), "define('ZTE_PF_BRACE', '{x}');\n");

        // 对象常量不可内联（var_export 依赖类实现 __set_state）→ 退回运行时 constant()，输出等价
        // define() 第二参行为分版本：7.0-7.4 与 8.1+ 允许对象，**8.0 全系
        // TypeError**（Argument #2 cannot be an object）——对象常量用例仅在
        // 8.0 跳过，其余版本执行
        if (PHP_VERSION_ID >= 70000 && (PHP_VERSION_ID < 80000 || PHP_VERSION_ID >= 80100)) {
            define('ZTE_PF_OBJ', (object) array('k' => 'v'));
            $code = Zandy_Template::parse("{'ZTE_PF_OBJ'|constant|json}", $this->tplDir, $this->cacheDir);
            $this->assertTrue(strpos($code, "constant('ZTE_PF_OBJ')") !== false && strpos($code, '__set_state') === false,
                '对象常量不内联（运行时 constant() 解析）', var_export($code, true));
        }
    }

    /** 契约 9b：两条通道并存——{|constant:'NAME'}（函数通道）与 {'NAME'|constant}（过滤器通道）互不冲突 */
    public function testConstantOutput()
    {
        // 函数通道：{|constant:'PHP_VERSION'} 直接调用 PHP 内置 constant()
        $this->expectParity("{|constant:'PHP_VERSION'}", '{PHP_VERSION}', "{|constant:'PHP_VERSION'} 与 {PHP_VERSION} 输出一致");
        $this->expectOutput("{|constant:'PHP_VERSION'|upper}", strtoupper(PHP_VERSION), "{|constant:'PHP_VERSION'|upper} 常量输出 + 过滤器链");
        $this->expectOutput('{|constant:$c}', PHP_VERSION, '动态常量名（{|constant:$c}）', array('c' => 'PHP_VERSION'));
        // 三种写法输出一致：{|constant:…} ≡ {'…'|constant} ≡ {echo constant(…)}
        $this->expectParity("{|constant:'PHP_VERSION'}", "{'PHP_VERSION'|constant}", "函数通道 {|constant:'PHP_VERSION'} 与过滤器通道 {'PHP_VERSION'|constant} 输出一致");
        $this->expectParity("{|constant:'PHP_VERSION'}", "{echo constant('PHP_VERSION')}", "{|constant:'PHP_VERSION'} 与 {echo constant('PHP_VERSION')} 输出一致");
    }

    /** 契约 9c：constant 过滤器沙箱口径——内联与运行时形态同样送检（M1 复核修复：内联不再豁免） */
    public function testConstantFilterSandbox()
    {
        $sandbox = array('tpl_sandbox' => true);
        $policyDate = "\$__p = new Zandy_Template_SandboxPolicy(); \$__p->allowFunction('date');"
            . " \$GLOBALS['siteConf']['tpl_sandbox_policy'] = \$__p;\n";
        // M1 复核修复：内联形态同样过沙箱策略门（原豁免——沙箱模板可经内联读任意已定义常量）
        $this->expectHalt("{'PHP_VERSION'|constant}", '禁止调用函数 constant', '沙箱策略：内联形态同样送检（策略无 constant → 拦截）',
            array(), $sandbox, $policyDate);
        $this->expectHalt('{$c|constant}', '禁止调用函数 constant', '沙箱策略：动态形态的 constant() 调用面须白名单授权',
            array('c' => 'PHP_VERSION'), $sandbox, $policyDate);
        $policyConstant = "\$__p = new Zandy_Template_SandboxPolicy(); \$__p->allowFunction('constant');"
            . " \$GLOBALS['siteConf']['tpl_sandbox_policy'] = \$__p;\n";
        $this->expectOutput("{'PHP_VERSION'|constant}", PHP_VERSION, '沙箱策略：allowFunction(constant) 后内联形态放行',
            array(), $sandbox, $policyConstant);
        $this->expectOutput('{$c|constant}', PHP_VERSION, '沙箱策略：allowFunction(constant) 后动态形态放行',
            array('c' => 'PHP_VERSION'), $sandbox, $policyConstant);
    }

    /** 契约 10（同批修复）：number_format / slice 多参数解析——顶层逗号分割感知引号与括号 */
    public function testFilterQuotedMultiParams()
    {
        $vars = array('v' => 1234.567);
        $this->expectOutput('{$v|number_format:2}', '1,234.57', 'number_format 单参数（行为不变）', $vars);
        $this->expectOutput('{$v|number_format:2,".",","}', '1,234.57', 'number_format 多参数含引号逗号（千分位 "," 不被误拆）', $vars);
        $this->expectOutput("{\$v|number_format:2,'.',','}", '1,234.57', 'number_format 多参数单引号形态', $vars);
        $this->expectOutput('{$v|number_format:2,".",""}', '1234.57', 'number_format 千分位显式空', $vars);
        $this->expectOutput('{$v|number_format:2,","," "}', '1 234,57', 'number_format 自定义小数点 + 空格千分位', $vars);
        $this->expectOutput('{$v|number_format:0}', '1,235', 'number_format 零小数位', $vars);
        $this->expectOutput('{$v|number_format}', '1,234.57', 'number_format 无参数（默认 2 位）', $vars);

        // {|…} 函数形态：实参原样直达 PHP 函数（与过滤器通道联动验证）
        $this->expectOutput('{|number_format:$v, 2, ".", ","}', '1,234.57', '{|number_format:$v, 2, ".", ","} 函数形态多参数', $vars);
        $this->expectParity('{$v|number_format:2,".",","}', '{|number_format:$v, 2, ".", ","}', '过滤器通道与函数通道输出一致', $vars);

        // 产物形态：千分位实参为 ','（而非被误拆后的空串）
        $code = Zandy_Template::parse('{$v|number_format:2,".",","}', $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($code, "number_format((float)\$v, 2, '.', ',')") !== false,
            'number_format 产物：number_format((float)$v, 2, \'.\', \',\')', var_export($code, true));

        // slice 同款改用顶层逗号分割：既有形态行为不变
        $this->expectOutput('{$s|slice:1,2}', 'bc', 'slice 字符串（行为不变）', array('s' => 'abcdef'));
        $this->expectOutput('{$s|slice:4}', 'ef', 'slice 仅偏移（行为不变）', array('s' => 'abcdef'));
        $this->expectOutput('{$a|slice:1,2|json}', '["b","c"]', 'slice 数组（行为不变）', array('a' => array('a', 'b', 'c', 'd')));
        $this->expectOutput('{$s|slice:$o,$l}', 'bc', 'slice 表达式参数直通（行为不变）', array('s' => 'abcdef', 'o' => 1, 'l' => 2));
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template {| 函数输出} 语法测试\n";
        echo "========================================\n\n";

        $this->testBareFunctions();
        $this->testColonArgs();
        $this->testParenArgs();
        $this->testStaticMethods();
        $this->testFilterChain();
        $this->testEchoParity();
        $this->testEscapingSemantics();
        $this->testSandbox();
        $this->testDeprecationNotices();
        $this->testDeprecationRetained();
        $this->testStaticTextSafety();
        $this->testSyntaxErrors();
        $this->testValidation();
        $this->testCustomDelimiters();
        $this->testLexContract();
        $this->testProductShape();
        $this->testProductPhp56Compat();
        $this->testAudit();
        $this->testConstantFilter();
        $this->testConstantOutput();
        $this->testConstantFilterSandbox();
        $this->testFilterQuotedMultiParams();

        $ok = $this->summary('{| 函数输出} 语法');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new PipeFuncTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
