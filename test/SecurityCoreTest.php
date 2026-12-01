<?php
/**
 * 安全核心回归测试（阶段 1）
 *
 * 覆盖探测报告确认的安全核心缺陷：
 *   1. 调用面提取绕过（token 扫描器手写实现的 5 类绕过）
 *      - 函数名与括号间空白/注释：system/**\/("cmd")、system\n("cmd")、system//x\n("cmd")
 *      - 字符串字面量可调用：{echo "system"("cmd")}
 *      - 变量变量/注释：${"system"}("cmd")、$fn/**\/("cmd")、$$fn(...)
 *      - 反引号、include/include_once/require/require_once/eval 等语言构造
 *      - 动态静态/实例化/数组可调用等不可静态判定面
 *   2. 插件指令参数未过策略（C1）：when / custom-loop / fragment-cache
 *   3. 参数覆盖防护（C2/C3/H1）：outString / includeTemplate / outHTML
 *   4. 过滤器参数剥引号后复检（V2-06）：{$a|merge:"system('cmd')"}
 *   5. 缓存键含编译配置（H2/H3）：outCache / outHTML
 *
 * 编写守则：halt 会 exit(255)，拦截用例一律子进程隔离；放行/渲染用例
 * 同样子进程运行，避免沙箱策略对象与 siteConf 在进程内跨用例残留。
 */
require_once __DIR__ . '/../Template.php';

class SecurityCoreTest
{
    private $pass = 0;
    private $fail = 0;
    private $skip = 0;
    /** @var array 本套件创建的临时根目录 */
    private static $roots = array();

    private function assert($condition, $message)
    {
        if ($condition) {
            $this->pass++;
            echo "✓ PASS: {$message}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$message}\n";
        }
    }

    private function skip($message)
    {
        $this->skip++;
        echo "- SKIP: {$message}\n";
    }

    /** 创建隔离根目录：root/tpl/ 为模板目录，root/cache/ 为缓存目录 */
    private static function makeRoot()
    {
        $root = sys_get_temp_dir() . '/zte_sc_' . uniqid() . '/';
        @mkdir($root . 'tpl/', 0777, true);
        @mkdir($root . 'cache/', 0777, true);
        self::$roots[] = $root;
        return $root;
    }

    private static function writeFile($path, $content)
    {
        if (!is_dir(dirname($path))) {
            @mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    /** 空策略：配置了策略但全部禁止 */
    private static function emptyPolicy()
    {
        return array(
            'functions' => array(),
            'methods' => array(),
            'properties' => array(),
            'statics' => array(),
        );
    }

    /** 子进程执行 PHP 片段（模板编译/渲染通用外壳） */
    private static function runPhp($body, $root = null)
    {
        $baseDir = dirname(__DIR__);
        if ($root === null) {
            $root = self::makeRoot();
        }
        $code = "<?php\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$zte_root = ' . var_export($root, true) . ";\n"
            . $body;
        $script = sys_get_temp_dir() . '/zte_sc_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    /**
     * 子进程编译模板
     *
     * @param string $template 模板原文
     * @param array $opts root/sandbox/policy/plugins/render/vars
     * @return string 子进程 stdout
     */
    private static function runTemplate($template, array $opts = array())
    {
        $baseDir = dirname(__DIR__);
        $root = isset($opts['root']) ? $opts['root'] : self::makeRoot();
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        @mkdir($tplDir, 0777, true);
        @mkdir($cacheDir, 0777, true);
        $siteConf = array(
            'tplDir' => $tplDir,
            'tplBaseDir' => rtrim($root, '/\\') . '/',
            'tplCacheBaseDir' => $cacheDir,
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
            $code .= "eval(\$compiled);\n";
            $code .= "\$rendered = ob_get_clean();\n";
            $code .= "echo \"OUT[\" . \$rendered . \"]\";\n";
        }

        $script = sys_get_temp_dir() . '/zte_sc_tpl_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    /** 断言编译被沙箱拦截 */
    private function assertHalts($label, $template, array $opts)
    {
        $out = self::runTemplate($template, $opts);
        $ok = strpos($out, 'PARSE_OK') === false && strpos($out, '沙箱') !== false;
        $this->assert($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 240)));
    }

    /** 断言编译被拦截（自定义关键字） */
    private function assertHaltsKeyword($label, $template, array $opts, $keyword)
    {
        $out = self::runTemplate($template, $opts);
        $ok = strpos($out, 'PARSE_OK') === false && strpos($out, $keyword) !== false;
        $this->assert($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 240)));
    }

    /** 断言编译放行 */
    private function assertCompiles($label, $template, array $opts)
    {
        $out = self::runTemplate($template, $opts);
        $ok = strpos($out, 'PARSE_OK') !== false;
        $this->assert($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 240)));
    }

    public function run()
    {
        $this->testCallSurfaceBypassesPolicy();
        $this->testSandboxOnlyForbidden();
        $this->testFilterParamRecheck();
        $this->testPluginDirectiveParams();
        $this->testParamOverrideProtection();
        $this->testCacheKeys();
        $this->cleanup();

        echo "\n===== 安全核心测试：{$this->pass} 通过 / {$this->fail} 失败"
            . ($this->skip > 0 ? " / {$this->skip} 跳过" : '') . " =====\n";
        return $this->fail === 0;
    }

    // ---------- 1. 调用面提取绕过（策略模式） ----------

    private function testCallSurfaceBypassesPolicy()
    {
        $opts = array('sandbox' => true, 'policy' => self::emptyPolicy());

        $halts = array(
            '1.1 函数名与括号间块注释：system/**/()' => '{echo system/**/("echo ZTE")}',
            '1.1 函数名与括号间行注释：system//x 换行 ()'
                => "<!--{if system//x\n(\"echo ZTE\")}-->X<!--{/if}-->",
            '1.1 函数名与括号间换行：system 换行 ()'
                => "<!--{if system\n(\"echo ZTE\")}-->X<!--{/if}-->",
            '1.1 条件指令内块注释：if system/**/()'
                => '<!--{if system/**/("echo ZTE")}-->X<!--{/if}-->',
            '1.2 字符串字面量可调用："system"()' => '{echo "system"("echo ZTE")}',
            '1.2 字符串拼接可调用："sys"."tem"()' => '{echo ("sys" . "tem")("echo ZTE")}',
            '1.3 变量变量调用：${"system"}()' => '{echo ${"system"}("echo ZTE")}',
            '1.3 变量变量调用：$$fn()' => '{echo $$fn("echo ZTE")}',
            '1.3 变量函数 + 注释：$fn/**/()' => '{echo $fn/**/("echo ZTE")}',
            '1.3 变量函数：$fn()' => '{echo $fn("echo ZTE")}',
            '1.4 数组可调用：["system","x"]()' => '{echo array("system", "x")("echo ZTE")}',
            '1.4 反引号命令执行' => '{echo `echo ZTE`}',
            '1.5 include 语言构造' => '{echo include "/etc/passwd"}',
            '1.5 include_once 语言构造' => '{echo include_once "/etc/passwd"}',
            '1.5 require 语言构造' => '{echo require "/etc/passwd"}',
            '1.5 require_once 语言构造' => '{echo require_once "/etc/passwd"}',
            '1.5 eval 语言构造' => '{echo eval("phpinfo()")}',
            '1.6 动态方法：$o->$m()' => '{$o->$m()}',
            '1.6 动态方法：$o->{$m}()' => '{$o->{$m}()}',
            '1.6 动态静态：Foo::$m()' => '{echo Foo::$m()}',
            '1.6 静态调用 Foo::bar()' => '{echo Foo::bar()}',
            '1.6 实例化 new Foo()' => '{echo new Foo()}',
            '1.6 命名空间函数 \\system()' => '{echo \system("echo ZTE")}',
        );
        foreach ($halts as $label => $tpl) {
            $this->assertHalts($label, $tpl, $opts);
        }

        $allows = array(
            '1.7 语言构造 isset/empty 放行' => '{echo isset($x) ? "y" : "n"}',
            '1.7 普通变量输出放行' => '{$x}',
            '1.7 普通属性访问放行（空白名单仅属性访问不在检查面）' => '{$x["k"]}',
        );
        foreach ($allows as $label => $tpl) {
            $this->assertCompiles($label, $tpl, $opts);
        }

        $allowPolicy = array(
            'functions' => array('strtoupper'),
            'methods' => array('getName'),
            'properties' => array('name'),
            'statics' => array('Foo', 'bar'),
        );
        $allowOpts = array('sandbox' => true, 'policy' => $allowPolicy);
        $this->assertCompiles('1.7 白名单函数放行', '{echo strtoupper($s)}', $allowOpts);
        $this->assertCompiles('1.7 白名单方法放行', '{$obj->getName()}', $allowOpts);
        $this->assertCompiles('1.7 白名单属性放行', '{$obj->name}', $allowOpts);
        $this->assertCompiles('1.7 白名单静态调用（类名+方法名）放行', '{echo Foo::bar()}', $allowOpts);
        $this->assertCompiles('1.7 白名单实例化放行', '{echo new Foo()}', $allowOpts);
        $this->assertCompiles('1.7 白名单命名空间函数放行', '{echo \strtoupper($s)}', $allowOpts);
    }

    // ---------- 1b. 仅沙箱（无策略）基线 ----------

    private function testSandboxOnlyForbidden()
    {
        $opts = array('sandbox' => true, 'policy' => null);
        $halts = array(
            '1.8 仅沙箱：反引号拒绝' => '{echo `echo ZTE`}',
            '1.8 仅沙箱：include 拒绝' => '{echo include "/etc/passwd"}',
            '1.8 仅沙箱：require 拒绝' => '{echo require "/etc/passwd"}',
            '1.8 仅沙箱：eval 拒绝' => '{echo eval("phpinfo()")}',
            '1.8 仅沙箱：$GLOBALS 拒绝' => '{$GLOBALS["siteConf"]}',
            '1.8 仅沙箱：$_SERVER 拒绝' => '{$_SERVER["PATH"]}',
            '1.8 仅沙箱：条件指令内 include 拒绝' => '<!--{if include "/etc/passwd"}-->X<!--{/if}-->',
        );
        foreach ($halts as $label => $tpl) {
            $this->assertHalts($label, $tpl, $opts);
        }
        $this->assertCompiles('1.8 仅沙箱：普通函数调用保持既有行为', '{echo strtoupper($s)}', $opts);
    }

    // ---------- 4. 过滤器参数剥引号后复检（V2-06） ----------

    private function testFilterParamRecheck()
    {
        $opts = array(
            'sandbox' => true,
            'policy' => self::emptyPolicy(),
            'plugins' => array('filters.php'),
        );
        $this->assertHalts(
            '1.9 过滤器 merge 引号参数内函数调用被拦截',
            '{$a|merge:"system(\'echo ZTE\')"}',
            $opts
        );
        $this->assertHalts(
            '1.9 过滤器 merge 单引号参数内函数调用被拦截',
            '{$a|merge:\'system("id")\'}',
            $opts
        );
        $this->assertHalts(
            '1.9 过滤器 merge 引号参数内超全局被拦截',
            '{$a|merge:"$GLOBALS"}',
            $opts
        );
        $this->assertCompiles('1.9 过滤器 merge 普通变量放行', '{$a|merge:$b}', $opts);
        $allow = $opts;
        $allow['policy'] = array('functions' => array('strtoupper'));
        $this->assertCompiles(
            '1.9 过滤器 merge 白名单函数放行',
            '{$a|merge:strtoupper($b)}',
            $allow
        );
        $this->assertCompiles(
            '1.9 过滤器 merge 带引号字面量参数放行',
            '{$a|merge:"literal"}',
            $opts
        );

        // 其它“参数即表达式”的过滤器同样复检
        $nav = array(
            'sandbox' => true,
            'policy' => self::emptyPolicy(),
            'plugins' => array('nav.php'),
        );
        $this->assertHalts(
            '1.9 过滤器 query_merge 引号参数内函数调用被拦截',
            '{$a|query_merge:"system(\'echo ZTE\')"}',
            $nav
        );
    }

    // ---------- 2. 插件指令参数过策略（C1） ----------

    private function testPluginDirectiveParams()
    {
        $when = array(
            'sandbox' => true,
            'policy' => self::emptyPolicy(),
            'plugins' => array('when-directive.php'),
        );
        $this->assertHalts(
            '2.1 when 参数内函数调用被拦截',
            '<!--{when system("echo ZTE")}-->A<!--{end-when}-->',
            $when
        );
        $this->assertHalts(
            '2.1 when 参数内注释绕过被拦截',
            '<!--{when system/**/("echo ZTE")}-->A<!--{end-when}-->',
            $when
        );
        $this->assertHalts(
            '2.1 else-when 参数内函数调用被拦截',
            '<!--{when $a}-->A<!--{else-when system("echo ZTE")}-->B<!--{end-when}-->',
            $when
        );
        $this->assertCompiles(
            '2.1 when 普通条件放行',
            '<!--{when $a}-->A<!--{else-when $b}-->B<!--{end-when}-->',
            $when
        );

        $loop = array(
            'sandbox' => true,
            'policy' => self::emptyPolicy(),
            'plugins' => array('custom-loop.php'),
        );
        $this->assertHalts(
            '2.2 custom-loop 数组表达式内函数调用被拦截',
            '<!--{custom-loop system("echo ZTE") as $x}-->A<!--{/custom-loop}-->',
            $loop
        );
        $this->assertHalts(
            '2.2 custom-loop 简单格式函数调用被拦截',
            '<!--{custom-loop system("echo ZTE")}-->A<!--{/custom-loop}-->',
            $loop
        );
        $this->assertHalts(
            '2.2 custom-loop 超全局被拦截',
            '<!--{custom-loop $GLOBALS as $x}-->A<!--{/custom-loop}-->',
            $loop
        );
        $this->assertCompiles(
            '2.2 custom-loop 普通变量放行',
            '<!--{custom-loop $rows as $row}-->[{$row}]<!--{/custom-loop}-->',
            $loop
        );

        $frag = array(
            'sandbox' => true,
            'policy' => self::emptyPolicy(),
            'plugins' => array('fragment-cache.php'),
        );
        $this->assertHalts(
            '2.3 fragment-cache if 属性内函数调用被拦截',
            '<!--{cache key="k" if="shell_exec($cmd)"}-->x<!--{/cache}-->',
            $frag
        );
        $this->assertHalts(
            '2.3 fragment-cache time 属性内函数调用被拦截',
            '<!--{cache key="k" time="$t; system($cmd)"}-->x<!--{/cache}-->',
            $frag
        );
        $this->assertHalts(
            '2.3 fragment-cache depends 属性内函数调用被拦截',
            '<!--{cache key="k" depends="$d; system($cmd)"}-->x<!--{/cache}-->',
            $frag
        );
        $this->assertHalts(
            '2.3 fragment-cache key 属性内超全局被拦截',
            '<!--{cache key="$GLOBALS"}-->x<!--{/cache}-->',
            $frag
        );
        $this->assertCompiles(
            '2.3 fragment-cache 普通变量属性放行',
            '<!--{cache key="k" time="60" if="$x"}-->x<!--{/cache}-->',
            $frag
        );
        // 属性换行会破坏注释/语句边界（key 值会嵌入 // 注释行）——直接拒绝
        $this->assertHaltsKeyword(
            '2.3 fragment-cache 属性含换行被拒绝（注释逃逸）',
            "<!--{cache key=\"k\nsystem(\$x)\" time=\"60\"}-->x<!--{/cache}-->",
            $frag,
            'fragment-cache'
        );
    }

    // ---------- 3. 参数覆盖防护（H1/C2/C3） ----------

    private function testParamOverrideProtection()
    {
        $root = self::makeRoot();
        self::writeFile($root . 'tpl/a.htm', 'TPL-A');
        self::writeFile($root . 'decoy/secret.htm', 'SECRET-TEMPLATE');
        @mkdir($root . 'cache/', 0777, true);

        // H1：vars 覆盖 tplDir/tplFileName 不得切换模板来源
        $body = '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zte_root . "/tpl/",'
            . '"tplBaseDir" => $zte_root,'
            . '"tplCacheBaseDir" => $zte_root . "/cache/"'
            . ");\n"
            . '$out = Zandy_Template::outString("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true, '
            . 'array("tplDir" => $zte_root . "/decoy/", "tplFileName" => "secret.htm"));'
            . 'echo "OUT[" . $out . "]";';
        $out = self::runPhp($body, $root);
        $this->assert(
            strpos($out, 'SECRET-TEMPLATE') === false && strpos($out, 'OUT[TPL-A]') !== false,
            '3.1 outString 的 vars 不得覆盖 tplDir/tplFileName —— 实际: ' . substr($out, 0, 200)
        );

        // H1：includeTemplate 同样不得被覆盖
        $body = '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zte_root . "/tpl/",'
            . '"tplBaseDir" => $zte_root,'
            . '"tplCacheBaseDir" => $zte_root . "/cache/"'
            . ");\n"
            . 'ob_start();'
            . 'Zandy_Template::includeTemplate("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true, '
            . 'array("tplDir" => $zte_root . "/decoy/", "tplFileName" => "secret.htm"));'
            . '$out = ob_get_clean();'
            . 'echo "OUT[" . $out . "]";';
        $out = self::runPhp($body, $root);
        $this->assert(
            strpos($out, 'SECRET-TEMPLATE') === false,
            '3.1 includeTemplate 的 vars 不得覆盖 tplDir/tplFileName —— 实际: ' . substr($out, 0, 200)
        );

        // C3：模板覆盖 $__zte_compiled_file 后抛 ParseError 不得删除任意文件
        if (PHP_VERSION_ID < 70000) {
            $this->skip('3.2 C3 需要 PHP 7+ 的 ParseError（PHP 5.6 跳过）');
        } else {
            $marker = $root . 'c3_marker.txt';
            file_put_contents($marker, 'KEEP');
            $tpl = '<!--{php}-->$__zte_compiled_file = ' . var_export($marker, true)
                . '; throw new ParseError("zte");<!--{/php}-->';
            self::writeFile($root . 'tpl/c3.htm', $tpl);
            $body = '$GLOBALS["siteConf"] = array('
                . '"tplDir" => $zte_root . "/tpl/",'
                . '"tplBaseDir" => $zte_root,'
                . '"tplCacheBaseDir" => $zte_root . "/cache/"'
                . ");\n"
                . 'Zandy_Template::outString("c3.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);';
            self::runPhp($body, $root);
            $this->assert(
                file_exists($marker) && file_get_contents($marker) === 'KEEP',
                '3.2 outString 异常路径不得删除模板指定的任意文件（C3）'
            );
        }

        // C2：模板覆盖 $cacheRealFilename 不得把 HTML 缓存写到任意路径
        $target = $root . 'c2_target.htm';
        self::writeFile(
            $root . 'tpl/c2.htm',
            '<!--{php}-->$cacheRealFilename = ' . var_export($target, true)
            . ';<!--{/php}-->C2-OUT'
        );
        $body = '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zte_root . "/tpl/",'
            . '"tplBaseDir" => $zte_root,'
            . '"tplCacheBaseDir" => $zte_root . "/cache/",'
            . '"cacheHTMLDir" => $zte_root . "/cache/"'
            . ");\n"
            . 'Zandy_Template::outHTML("c2.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true, ZANDY_TEMPLATE_CACHE_MOD_HTML);';
        $out = self::runPhp($body, $root);
        $this->assert(
            !file_exists($target),
            '3.3 outHTML 模板覆盖 cacheRealFilename 不得写入任意文件（C2）'
        );

        // 3.4 缓存目标为符号链接时必须拒绝写入（realpath 边界 + 符号链接校验）
        $victim = $root . 'outside_victim.txt';
        file_put_contents($victim, 'VICTIM-ORIGINAL');
        $body = '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zte_root . "/tpl/",'
            . '"tplBaseDir" => $zte_root,'
            . '"tplCacheBaseDir" => $zte_root . "/cache/"'
            . ");\n"
            . '$cache = Zandy_Template::outCache("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . '@unlink($cache);'
            . '@symlink(' . var_export($victim, true) . ', $cache);'
            . '$again = Zandy_Template::outCache("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . 'echo "AGAIN[" . var_export($again, true) . "]";';
        $out = self::runPhp($body, $root);
        $this->assert(
            file_get_contents($victim) === 'VICTIM-ORIGINAL',
            '3.4 缓存目标符号链接不得导致外部文件被写入'
        );
        $this->assert(
            strpos($out, 'AGAIN[false]') !== false || strpos($out, '沙箱') !== false || strpos($out, '缓存') !== false,
            '3.4 缓存目标为符号链接时编译应失败（拒绝写入）—— 实际: ' . substr($out, 0, 200)
        );
    }

    // ---------- 5. 缓存键含编译配置（H2/H3） ----------

    private function testCacheKeys()
    {
        $root = self::makeRoot();
        self::writeFile($root . 'tpl/a.htm', 'A-{$x}');
        self::writeFile($root . 'tplB/a.htm', 'B-{$x}');
        @mkdir($root . 'tplB/', 0777, true);
        @mkdir($root . 'cache/', 0777, true);

        // H2：auto_escape / sandbox / policy 变化生成不同缓存键
        $body = '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zte_root . "/tpl/",'
            . '"tplBaseDir" => $zte_root,'
            . '"tplCacheBaseDir" => $zte_root . "/cache/",'
            . '"auto_escape" => false'
            . ");\n"
            . '$p1 = Zandy_Template::outCache("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . '$GLOBALS["siteConf"]["auto_escape"] = true;'
            . '$p2 = Zandy_Template::outCache("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . 'echo "ESC[" . ($p1 === $p2 ? "SAME" : "DIFF") . "]";'
            . '$GLOBALS["siteConf"]["tpl_sandbox"] = true;'
            . '$GLOBALS["siteConf"]["tpl_sandbox_policy"] = array("functions" => array("strtoupper"));'
            . '$p3 = Zandy_Template::outCache("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . 'echo "SBX[" . ($p2 === $p3 ? "SAME" : "DIFF") . "]";'
            . '$GLOBALS["siteConf"]["tpl_sandbox_policy"] = array("functions" => array("strtolower"));'
            . '$p4 = Zandy_Template::outCache("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . 'echo "POL[" . ($p3 === $p4 ? "SAME" : "DIFF") . "]";'
            . '$GLOBALS["siteConf"]["tpl_strict_variables"] = true;'
            . '$p5 = Zandy_Template::outCache("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . 'echo "STR[" . ($p4 === $p5 ? "SAME" : "DIFF") . "]";';
        $out = self::runPhp($body, $root);
        $this->assert(strpos($out, 'ESC[DIFF]') !== false, '5.1 outCache 缓存键纳入 auto_escape');
        $this->assert(strpos($out, 'SBX[DIFF]') !== false, '5.1 outCache 缓存键纳入 tpl_sandbox');
        $this->assert(strpos($out, 'POL[DIFF]') !== false, '5.1 outCache 缓存键纳入 tpl_sandbox_policy');
        $this->assert(strpos($out, 'STR[DIFF]') !== false, '5.1 outCache 缓存键纳入 tpl_strict_variables');

        // H2：先无沙箱编译，再开沙箱不得复用旧产物
        $root2 = self::makeRoot();
        self::writeFile($root2 . 'tpl/s.htm', '{echo system("echo ZTE")}');
        $body = '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zte_root . "/tpl/",'
            . '"tplBaseDir" => $zte_root,'
            . '"tplCacheBaseDir" => $zte_root . "/cache/"'
            . ");\n"
            . '$p = Zandy_Template::outCache("s.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true);'
            . 'echo "FIRST_OK";'
            // 让缓存 mtime 严格新于模板，排除 mtime 失效的干扰
            . '@touch(' . var_export($root2 . 'tpl/s.htm', true) . ', time() - 60);'
            . '$GLOBALS["siteConf"]["tpl_sandbox"] = true;'
            . '$GLOBALS["siteConf"]["tpl_sandbox_policy"] = array("functions" => array(), "methods" => array(), "properties" => array(), "statics" => array());'
            . '$p2 = Zandy_Template::outCache("s.htm", $zte_root . "/tpl/", $zte_root . "/cache/", false);'
            . 'echo "PARSE_OK";';
        $out = self::runPhp($body, $root2);
        $this->assert(
            strpos($out, 'FIRST_OK') !== false && strpos($out, 'PARSE_OK') === false && strpos($out, '沙箱') !== false,
            '5.2 开启沙箱后不得复用无沙箱编译产物（H2）—— 实际: ' . substr($out, 0, 240)
        );

        // H3：outHTML 缓存键纳入 tplDir 与 host
        $body = '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zte_root . "/tpl/",'
            . '"tplBaseDir" => $zte_root,'
            . '"tplCacheBaseDir" => $zte_root . "/cache/",'
            . '"cacheHTMLDir" => $zte_root . "/cache/"'
            . ");\n"
            . '$p1 = Zandy_Template::outHTML("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true, ZANDY_TEMPLATE_CACHE_MOD_HTML);'
            . '$p2 = Zandy_Template::outHTML("a.htm", $zte_root . "/tplB/", $zte_root . "/cache/", true, ZANDY_TEMPLATE_CACHE_MOD_HTML);'
            . 'echo "DIR[" . ($p1 === $p2 ? "SAME" : "DIFF") . "]";'
            . '$_SERVER["HTTP_HOST"] = "a.example.com";'
            . '$p3 = Zandy_Template::outHTML("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true, ZANDY_TEMPLATE_CACHE_MOD_HTML);'
            . '$_SERVER["HTTP_HOST"] = "b.example.com";'
            . '$p4 = Zandy_Template::outHTML("a.htm", $zte_root . "/tpl/", $zte_root . "/cache/", true, ZANDY_TEMPLATE_CACHE_MOD_HTML);'
            . 'echo "HOST[" . ($p3 === $p4 ? "SAME" : "DIFF") . "]";';
        $out = self::runPhp($body, $root);
        $this->assert(strpos($out, 'DIR[DIFF]') !== false, '5.3 outHTML 缓存键纳入 tplDir（H3）');
        $this->assert(strpos($out, 'HOST[DIFF]') !== false, '5.3 outHTML 缓存键纳入 host（H3）');
    }

    /** 递归清理临时目录 */
    private function cleanup()
    {
        foreach (self::$roots as $root) {
            self::removeDir($root);
        }
        self::$roots = array();
    }

    private static function removeDir($dir)
    {
        if (!is_dir($dir)) {
            @unlink($dir);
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
            if (is_link($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                self::removeDir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}

$test = new SecurityCoreTest();
$ok = $test->run();
exit($ok ? 0 : 1);
