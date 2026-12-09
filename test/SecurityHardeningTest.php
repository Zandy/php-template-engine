<?php
/**
 * 安全加固回归测试（v1.14.x）
 *
 * 覆盖探测报告确认可复现的 8 项沙箱/路径穿越缺陷：
 *   1.1 过滤器参数执行任意 PHP（sandbox/policy 均不拦截）
 *   1.2 template with= 表达式绕过沙箱检查
 *   1.3 policy 白名单下变量函数（$fn()）直接执行
 *   1.4 policy 白名单下动态方法调用（$o->$m()）
 *   1.5 超全局黑名单遗漏 $GLOBALS
 *   1.6 switch / trans 沙箱检查不可达
 *   1.7 include / include_once 无路径边界校验
 *   1.8 extends 父模板路径穿越
 *
 * 编写守则：halt 会 exit(255)，拦截用例一律子进程隔离；
 * 放行/渲染用例同样子进程运行，避免沙箱策略对象在进程内跨用例残留。
 */
require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class SecurityHardeningTest extends TestKit
{
    /** @var array 本套件创建的临时根目录（run 结束时递归清理；
     *  改名 localRoots：基类 TestKit::$roots 为 public static，私有同名遮蔽会触发
     *  可见性 fatal，本套件 makeRoot 保留本地注册故独立存放） */
    private static $localRoots = array();

    /**
     * 创建隔离沙箱根目录：root/tpl/ 为模板目录，root/ 为目录外区域
     *
     * 套件外壳保留并改名（makeSandboxRoot）：缓存目录在 root/tpl/cache/，
     * 与 TestKit::makeRoot 的 root/cache/ 布局不同，不委托基类；无参签名
     * 与基类 makeRoot($prefix) 不兼容，同名遮蔽会触发 LSP fatal。
     */
    public static function makeSandboxRoot()
    {
        $root = sys_get_temp_dir() . '/zpte_sh_' . uniqid() . '/';
        @mkdir($root . 'tpl/', 0777, true);
        @mkdir($root . 'tpl/cache/', 0777, true);
        self::$localRoots[] = $root;
        return $root;
    }

    private static function writeFile($path, $content)
    {
        if (!is_dir(dirname($path))) {
            @mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    /**
     * 子进程编译（可选再渲染），返回子进程 stdout（含 halt 诊断）
     *
     * 套件外壳保留并改名（runTemplate）：编译+渲染一步构造，与
     * TestKit::runPhp 的裸片段执行形态不同；签名亦不兼容（无 &$stderr），
     * 同名遮蔽会触发 LSP fatal。
     *
     * @param string $template 模板原文
     * @param array $opts root/tplDir/sandbox/policy/plugins/vars/render
     * @return string
     */
    public static function runTemplate($template, array $opts = array())
    {
        $baseDir = dirname(__DIR__);
        $root = isset($opts['root']) ? $opts['root'] : self::makeSandboxRoot();
        $tplDir = isset($opts['tplDir']) ? $opts['tplDir'] : $root . 'tpl/';
        $cacheDir = rtrim($tplDir, '/\\') . '/cache/';
        @mkdir($cacheDir, 0777, true);
        $siteConf = array(
            'tplDir' => $tplDir,
            'tplBaseDir' => dirname(rtrim($tplDir, '/\\')) . '/',
            'tplCacheBaseDir' => rtrim($tplDir, '/\\') . '/cachebase/',
        );
        if (!empty($opts['sandbox'])) {
            $siteConf['tpl_sandbox'] = true;
            if (array_key_exists('policy', $opts) && $opts['policy'] !== null) {
                $siteConf['tpl_sandbox_policy'] = $opts['policy'];
            }
        }

        $code = "<?php\n";
        $code .= 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n";
        $plugins = isset($opts['plugins']) ? $opts['plugins'] : array();
        foreach ($plugins as $plugin) {
            $code .= 'require_once ' . var_export($baseDir . '/plugins/' . $plugin, true) . ";\n";
        }
        $code .= '$GLOBALS["siteConf"] = ' . var_export($siteConf, true) . ";\n";
        $code .= '$tpl = ' . var_export($template, true) . ";\n";
        $code .= "ob_start();\n";
        $code .= '$compiled = Zandy_Template::parse($tpl, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n";
        $code .= "\$noise = ob_get_clean();\n";
        $code .= "echo \$noise;\n";
        $code .= "echo \"PARSE_OK\";\n";
        if (!empty($opts['render'])) {
            $vars = isset($opts['vars']) ? $opts['vars'] : array();
            $code .= "ob_start();\n";
            $code .= 'extract(' . var_export($vars, true) . ");\n";
            $code .= "eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . \$compiled : \$compiled);\n";
            $code .= "\$rendered = ob_get_clean();\n";
            $code .= "echo \"OUT[\" . \$rendered . \"]\";\n";
        }

        $script = sys_get_temp_dir() . '/zpte_sh_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    /** 断言编译被拦截（未产出编译结果，且诊断含关键字） */
    private function assertHalts($label, $template, array $opts, $keyword = '沙箱')
    {
        $out = self::runTemplate($template, $opts);
        $ok = strpos($out, 'PARSE_OK') === false && strpos($out, $keyword) !== false;
        $this->assertTrue($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 220)));
    }

    /** 断言编译放行 */
    private function assertCompiles($label, $template, array $opts)
    {
        $out = self::runTemplate($template, $opts);
        $ok = strpos($out, 'PARSE_OK') !== false;
        $this->assertTrue($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 220)));
    }

    /** 断言渲染结果含期望片段 */
    private function assertRenders($label, $template, array $opts, $expected)
    {
        $out = self::runTemplate($template, $opts + array('render' => true));
        $ok = strpos($out, 'OUT[') !== false && strpos($out, $expected) !== false;
        $this->assertTrue($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 220)));
    }

    /** 断言编译放行但渲染期被拦截（运行期边界复核用例） */
    private function assertRenderHalts($label, $template, array $opts, $keyword, $forbidden = '')
    {
        $out = self::runTemplate($template, $opts + array('render' => true));
        $ok = strpos($out, $keyword) !== false;
        if ($forbidden !== '' && strpos($out, $forbidden) !== false) {
            $ok = false;
        }
        $this->assertTrue($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 220)));
    }

    /** 空函数/方法/属性白名单策略（"配置了策略但全部禁止"） */
    private static function emptyPolicy()
    {
        return array('functions' => array(), 'methods' => array(), 'properties' => array(), 'statics' => array());
    }

    public function run()
    {
        $this->testFilterParamExecution();
        $this->testTemplateWithExpression();
        $this->testVariableFunction();
        $this->testDynamicMethodCall();
        $this->testGlobalsSuperglobal();
        $this->testSwitchAndTrans();
        $this->testIncludePathTraversal();
        $this->testExtendsPathTraversal();
        $this->cleanup();

        return $this->summary('安全加固测试');
    }

    // ---------- 1.1 过滤器参数执行任意 PHP ----------

    private function testFilterParamExecution()
    {
        $root = self::makeSandboxRoot();
        $opts = array(
            'root' => $root,
            'sandbox' => true,
            'policy' => self::emptyPolicy(),
            'plugins' => array('filters.php'),
        );
        $this->assertHalts('1.1 过滤器参数内函数调用被沙箱拦截', '{$a|merge:print("ZPTE_PWNED")}', $opts);
        $this->assertHalts('1.1 过滤器参数内超全局访问被沙箱拦截', '{$x|merge:$_SERVER["PATH"]}', $opts);

        $this->assertCompiles('1.1 过滤器参数为普通变量时放行', '{$a|merge:$b}', $opts);
        $allow = $opts;
        $allow['policy'] = array('functions' => array('strtoupper'));
        $this->assertCompiles('1.1 过滤器参数内的白名单函数放行', '{$a|merge:strtoupper($b)}', $allow);
        $this->assertCompiles(
            '1.1 非沙箱模式过滤器参数保持既有行为',
            '{$a|merge:print("OK")}',
            array('root' => $root, 'plugins' => array('filters.php'))
        );
    }

    // ---------- 1.2 template with= 表达式 ----------

    private function testTemplateWithExpression()
    {
        $root = self::makeSandboxRoot();
        self::writeFile($root . 'tpl/child.htm', 'CHILD');
        $opts = array(
            'root' => $root,
            'sandbox' => true,
            'policy' => self::emptyPolicy(),
        );
        $this->assertHalts(
            '1.2 template with= 内函数调用被沙箱拦截',
            '<!--{template child.htm with=["w"=>shell_exec("id")]}-->',
            $opts
        );
        $this->assertHalts(
            '1.2 template with= 内超全局访问被沙箱拦截',
            '<!--{template child.htm with=["w"=>$_SERVER["PATH"]]}-->',
            $opts
        );
        $this->assertCompiles(
            '1.2 template with= 内普通变量放行',
            '<!--{template child.htm with=["w"=>$x]}-->',
            $opts
        );
        $allow = $opts;
        $allow['policy'] = array('functions' => array('strtoupper'));
        $this->assertCompiles(
            '1.2 template with= 内白名单函数放行',
            '<!--{template child.htm with=["w"=>strtoupper($x)]}-->',
            $allow
        );
    }

    // ---------- 1.3 变量函数 ----------

    private function testVariableFunction()
    {
        $opts = array('sandbox' => true, 'policy' => self::emptyPolicy());
        $this->assertHalts(
            '1.3 set 赋值的变量函数调用被策略拦截',
            '<!--{set $fn = "sys" . "tem"}-->{$fn("echo ZPTE_FN")}',
            $opts
        );
        $this->assertHalts(
            '1.3 echo 形态的变量函数调用被策略拦截',
            '{echo $fn("echo ZPTE_FN")}',
            $opts
        );
        $allow = array(
            'sandbox' => true,
            'policy' => array('methods' => array('getName')),
        );
        $this->assertCompiles('1.3 普通方法调用不受动态判定影响', '{$obj->getName()}', $allow);
    }

    // ---------- 1.4 动态方法调用 ----------

    private function testDynamicMethodCall()
    {
        $opts = array('sandbox' => true, 'policy' => self::emptyPolicy());
        $this->assertHalts('1.4 动态方法名调用被策略拦截', '{$o->$m()}', $opts);
        $this->assertHalts('1.4 动态属性访问被策略拦截', '{$o->$p}', $opts);
        $this->assertHalts(
            '1.4 echo 形态的动态方法调用被策略拦截',
            '{echo $o->$m()}',
            $opts
        );
        $allow = array(
            'sandbox' => true,
            'policy' => array('methods' => array('getName'), 'properties' => array('name')),
        );
        $this->assertCompiles('1.4 白名单方法名调用放行', '{$obj->getName()}', $allow);
    }

    // ---------- 1.5 $GLOBALS ----------

    private function testGlobalsSuperglobal()
    {
        $opts = array('sandbox' => true, 'policy' => self::emptyPolicy());
        $this->assertHalts(
            '1.5 $GLOBALS 在条件指令中被沙箱拦截',
            '<!--{if $GLOBALS["siteConf"]["tplDir"]}-->LEAK<!--{/if}-->',
            $opts
        );
        $this->assertHalts('1.5 $GLOBALS 在输出中被沙箱拦截', '{$GLOBALS["x"]}', $opts);
        $this->assertCompiles('1.5 普通变量条件不受影响', '<!--{if $config}-->A<!--{/if}-->', $opts);
    }

    // ---------- 1.6 switch / trans ----------

    private function testSwitchAndTrans()
    {
        $opts = array('sandbox' => true, 'policy' => self::emptyPolicy());
        $this->assertHalts(
            '1.6 switch 表达式中的超全局被沙箱拦截',
            '<!--{switch $_SERVER["PHP_SELF"]}--><!--{case "x"}-->LEAK<!--{/switch}-->',
            $opts
        );
        $this->assertHalts(
            '1.6 trans 占位符中的超全局被沙箱拦截',
            '<!--{trans key="zz" count="0" zero="Hi {name}" name="$_SERVER[\'PHP_SELF\']"}-->',
            $opts
        );
        $this->assertHalts(
            '1.6 switch 表达式中的函数调用被策略拦截',
            '<!--{switch shell_exec("x")}--><!--{case "x"}-->LEAK<!--{/switch}-->',
            $opts
        );
        $this->assertHalts(
            '1.6 trans 占位符中的函数调用被策略拦截',
            '<!--{trans key="zz" count="0" zero="Hi {name}" name="shell_exec(\'id\')"}-->',
            $opts
        );
        $this->assertHalts(
            '1.6 trans count 表达式中的函数调用被策略拦截',
            '<!--{trans key="zz" count="strtoupper($n)" zero="a" other="b"}-->',
            $opts
        );
        $this->assertCompiles(
            '1.6 普通 switch 在空策略下放行',
            '<!--{switch $x}--><!--{case "a"}-->A<!--{/switch}-->',
            $opts
        );
        $this->assertCompiles(
            '1.6 普通 trans 在空策略下放行',
            '<!--{trans key="zz" count="0" zero="Hi {name}" name="$x"}-->',
            $opts
        );
    }

    // ---------- 1.7 include 路径穿越 ----------

    private function testIncludePathTraversal()
    {
        $root = self::makeSandboxRoot();
        self::writeFile($root . 'evil.php', '<?php echo "EXECUTED";');
        self::writeFile($root . 'tpl/helper.php', '<?php echo "INC-OK";');

        $opts = array('root' => $root);
        $this->assertHalts(
            '1.7 include ../ 路径穿越被拒绝',
            '<!--{include ../evil.php}-->',
            $opts,
            '越界'
        );
        $this->assertHalts(
            '1.7 include 绝对目录穿越被拒绝',
            '<!--{include ../../../../etc/hosts}-->',
            $opts,
            '越界'
        );
        $this->assertHalts(
            '1.7 include_once ../ 路径穿越被拒绝',
            '<!--{include_once ../evil.php}-->',
            $opts,
            '越界'
        );
        $this->assertRenders(
            '1.7 include 模板目录内文件正常执行',
            '<!--{include helper.php}-->',
            $opts,
            'INC-OK'
        );
        $this->assertRenders(
            '1.7 include_once 模板目录内文件正常执行',
            '<!--{include_once helper.php}-->',
            $opts,
            'INC-OK'
        );
        $this->assertRenders(
            '1.7 动态 include 在目录内正常执行',
            '<!--{include $f}-->',
            $opts + array('vars' => array('f' => 'helper.php')),
            'INC-OK'
        );
        $this->assertRenderHalts(
            '1.7 动态 include 越界时运行期拒绝',
            '<!--{include $f}-->',
            $opts + array('vars' => array('f' => '../evil.php')),
            '越界',
            'EXECUTED'
        );
    }

    // ---------- 1.8 extends 路径穿越 ----------

    private function testExtendsPathTraversal()
    {
        $root = self::makeSandboxRoot();
        self::writeFile($root . 'outside.txt', '<!--{block name="x"}-->OUTSIDE<!--{/block}-->');
        self::writeFile($root . 'tpl/parent.htm', '<!--{block name="x"}-->PARENT<!--{/block}-->');
        $opts = array('root' => $root, 'plugins' => array('template-inheritance.php'));
        $this->assertHalts(
            '1.8 extends ../ 父模板路径穿越被拒绝',
            '<!--{extends ../outside.txt}--><!--{block name="x"}-->CHILD<!--{/block}-->',
            $opts,
            '模板继承错误'
        );
        $this->assertCompiles(
            '1.8 extends 模板目录内父模板正常',
            '<!--{extends parent.htm}--><!--{block name="x"}-->CHILD<!--{/block}-->',
            $opts
        );
    }

    /** 递归清理本套件临时目录 */
    private function cleanup()
    {
        foreach (self::$localRoots as $root) {
            self::removeDir($root);
        }
        self::$localRoots = array();
    }

    // 可见性升为 public：基类 TestKit::removeDir 为 public static，私有同名遮蔽会触发
    // 可见性 fatal；本套件实现用 scandir+is_link 处理符号链接，保留不委托
    public static function removeDir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                self::removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

$test = new SecurityHardeningTest();
$ok = $test->run();
exit($ok ? 0 : 1);
