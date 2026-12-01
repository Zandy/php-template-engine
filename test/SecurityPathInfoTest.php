<?php
/**
 * 安全阶段 2：路径 / 信息泄露 / 权限类缺陷回归测试（V2-08 ~ V2-13）
 *
 * 覆盖探测报告确认可复现的 7 项缺陷：
 *   V2-08 无文件名的 parse() 片段缓存跨模板串内容
 *   V2-09 沙箱内可读 $siteConf 与全部全局变量
 *   V2-10 错误页泄露绝对路径 / 编译产物行内容
 *   V2-11 缓存目录 0777 / 临时文件可预测
 *   V2-12 statics 白名单语义（类名 + 方法名 / Class::method 组合条目）
 *   V2-13 模板名 NUL 字节与超长名字导致未捕获 ValueError
 *
 * 编写守则：halt 会 exit(255)，失败路径一律子进程隔离；
 * 渲染用例同样子进程运行，避免全局变量与静态配置跨用例残留。
 */
require_once __DIR__ . '/../Template.php';

class SecurityPathInfoTest
{
    /** @var int 通过数 */
    private $pass = 0;
    /** @var int 失败数 */
    private $fail = 0;
    /** @var array 本套件创建的临时根目录（run 结束时递归清理） */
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

    /** 项目根目录 */
    private static function baseDir()
    {
        return dirname(__DIR__);
    }

    /** 创建隔离根目录：root/tpl/ 模板目录，root/cache/ 缓存目录 */
    private static function makeRoot()
    {
        $root = sys_get_temp_dir() . '/zte_pi_' . uniqid() . '/';
        @mkdir($root . 'tpl/', 0777, true);
        @mkdir($root . 'cache/', 0777, true);
        self::$roots[] = $root;
        return $root;
    }

    /**
     * 子进程执行 PHP 片段（不包含 <?php 前缀），返回页面输出（stdout）
     *
     * 生产模式下错误详情写入 error_log（CLI 默认 stderr），不属于页面输出；
     * 因此 stderr 单独返回，避免把日志内容误判为响应体泄露。
     *
     * @param string $body PHP 代码
     * @param string|null $stderr 返回 stderr 内容
     * @return string stdout
     */
    private static function runPhp($body, &$stderr = null)
    {
        $script = sys_get_temp_dir() . '/zte_pi_run_' . uniqid() . '.php';
        $errFile = sys_get_temp_dir() . '/zte_pi_err_' . uniqid() . '.log';
        file_put_contents($script, "<?php\n" . $body);
        $lines = array();
        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
            . ' 2> ' . escapeshellarg($errFile),
            $lines
        );
        $stderr = is_file($errFile) ? file_get_contents($errFile) : '';
        @unlink($script);
        @unlink($errFile);
        return implode("\n", $lines);
    }

    /** 生成 siteConf 初始化代码 */
    private static function siteConfCode($root, $extra = '')
    {
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        return '$GLOBALS["siteConf"] = array('
            . '"tplDir" => ' . var_export($tplDir, true) . ', '
            . '"tplBaseDir" => ' . var_export($root, true) . ', '
            . '"tplCacheBaseDir" => ' . var_export($cacheDir, true)
            . ($extra !== '' ? ', ' . $extra : '')
            . ');';
    }

    /** 递归清理临时目录 */
    private static function removeDir($dir)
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

    public function run()
    {
        $this->testAnonymousParseFragmentCache();
        $this->testSandboxVariableInjection();
        $this->testErrorPagePathLeak();
        $this->testCachePermissions();
        $this->testStaticsWhitelist();
        $this->testTemplateNameValidation();
        $this->testTplBaseDirFailOpen();

        foreach (self::$roots as $root) {
            self::removeDir($root);
        }
        self::$roots = array();

        echo "\n===== 安全路径/信息泄露测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    // ---------- C3：outHTML/outEval 未配 tplBaseDir 的 fail-open 契约 ----------

    /**
     * 未配置 tplBaseDir 时：outHTML/outEval 保持历史放行（兼容）+
     * 一次性 error_log 提示；tplRequireBaseDir=true 收紧为拒绝渲染。
     */
    private function testTplBaseDirFailOpen()
    {
        // 1. 未配置 tplBaseDir：outEval 放行（历史行为）且 stderr 有一次性提示
        $root = self::makeRoot();
        file_put_contents($root . 'tpl/c3_open.htm', 'C3OK');
        $body = "\$GLOBALS['siteConf'] = array('tplDir' => " . var_export($root . 'tpl/', true)
            . ", 'tplCacheBaseDir' => " . var_export($root . 'cache/', true) . ");\n"
            . 'require ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$r = Zandy_Template::outEval('c3_open.htm', " . var_export($root . 'tpl/', true) . ");\n"
            . 'echo "R[" . var_export($r, true) . "]";';
        $stderr = null;
        $out = self::runPhp($body, $stderr);
        // outEval 返回编译产物字符串（多行——var_export 输出为拼接形态，
        // 断言用模板字面内容判定而非 R[" 引号形态）
        $this->assert(strpos($out, 'C3OK') !== false && strpos($out, 'false') === false,
            'C3 未配 tplBaseDir 时 outEval 保持历史放行（返回编译产物）');
        $this->assert(strpos($stderr, 'tplBaseDir 未配置') !== false,
            'C3 未配 tplBaseDir 时输出一次性 error_log 提示');
        $this->assert(strpos($stderr, 'tplBaseDir 未配置') !== false,
            'C3 未配 tplBaseDir 时输出一次性 error_log 提示');

        // 2. tplRequireBaseDir=true：收紧为拒绝渲染（失败契约 false）
        $body2 = "\$GLOBALS['siteConf'] = array('tplDir' => " . var_export($root . 'tpl/', true)
            . ", 'tplCacheBaseDir' => " . var_export($root . 'cache/', true) . ", 'tplRequireBaseDir' => true);\n"
            . 'require ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$r = Zandy_Template::outEval('c3_open.htm', " . var_export($root . 'tpl/', true) . ");\n"
            . 'echo "R[" . var_export($r, true) . "]";';
        $out2 = self::runPhp($body2);
        $this->assert(strpos($out2, 'R[false]') !== false,
            'C3 tplRequireBaseDir=true 时 outEval 拒绝渲染（fail-closed）');

        // 3. 配置了 tplBaseDir：tplRequireBaseDir=true 不影响正常渲染（边界内）
        $body3 = "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export($root . 'tpl/', true)
            . ", 'tplDir' => " . var_export($root . 'tpl/', true)
            . ", 'tplCacheBaseDir' => " . var_export($root . 'cache/', true) . ", 'tplRequireBaseDir' => true);\n"
            . 'require ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "\$r = Zandy_Template::outEval('c3_open.htm', " . var_export($root . 'tpl/', true) . ");\n"
            . 'echo "R[" . var_export($r, true) . "]";';
        $out3 = self::runPhp($body3);
        $this->assert(strpos($out3, 'C3OK') !== false && strpos($out3, 'false') === false,
            'C3 配置了 tplBaseDir 后 tplRequireBaseDir=true 不影响正常渲染');
    }

    // ---------- V2-08：无文件名 parse() 片段缓存跨模板串内容 ----------

    private function testAnonymousParseFragmentCache()
    {
        $root = self::makeRoot();
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        $body = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . 'require_once ' . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode($root) . "\n"
            . '$t1 = ' . var_export('<!--{cache key="shared_key" time="60"}-->FIRST<!--{/cache}-->', true) . ";\n"
            . '$t2 = ' . var_export('<!--{cache key="shared_key" time="60"}-->SECOND<!--{/cache}-->', true) . ";\n"
            . '$c1 = Zandy_Template::parse($t1, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "ob_start(); eval(\$c1); \$o1 = ob_get_clean();\n"
            . '$c2 = Zandy_Template::parse($t2, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "ob_start(); eval(\$c2); \$o2 = ob_get_clean();\n"
            . "echo 'R1[' . \$o1 . ']R2[' . \$o2 . ']';\n";
        $out = self::runPhp($body);
        $ok = strpos($out, 'R1[FIRST]R2[SECOND]') !== false;
        $this->assert($ok, 'V2-08 无文件名 parse()：不同内容模板共用 key 时不得串内容' . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 200)));

        // 确定性：同一内容重复 parse，片段缓存键必须稳定（不得引入随机盐导致永不命中）
        $body2 = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . 'require_once ' . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode($root) . "\n"
            . '$t = ' . var_export('<!--{cache key="det" time="60"}-->DET<!--{/cache}-->', true) . ";\n"
            . '$a = Zandy_Template::parse($t, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . '$b = Zandy_Template::parse($t, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "echo (\$a === \$b) ? 'DETERMINISTIC' : 'RANDOM';\n";
        $out2 = self::runPhp($body2);
        $this->assert(strpos($out2, 'DETERMINISTIC') !== false, 'V2-08 无文件名 parse()：同内容编译产物确定（内容哈希而非随机盐）');
    }

    // ---------- V2-09：沙箱内不得注入 siteConf / 全局变量 ----------

    private function testSandboxVariableInjection()
    {
        $root = self::makeRoot();
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        $sandboxTpl = $tplDir . 'sandbox.htm';
        file_put_contents($sandboxTpl, 'A{$siteConf["tplDir"]}B{$marker_secret}C');
        $sandboxBody = "error_reporting(0);\nini_set('display_errors', '0');\n"
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . self::siteConfCode($root, '"tpl_sandbox" => true') . "\n"
            . '$GLOBALS["marker_secret"] = "ZTE_SECRET";' . "\n"
            . '$render = Zandy_Template::outString("sandbox.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "\$v = Zandy_Template::getTemplateVars();\n"
            . "\$e = Zandy_Template::getTemplateVars(array('user' => 'U'));\n"
            . "echo 'RENDER[' . \$render . ']VARS[' . implode(',', array_keys(\$v)) . ']EXP[' . implode(',', array_keys(\$e)) . ']';\n";
        $out = self::runPhp($sandboxBody);
        $renderOk = strpos($out, 'RENDER[ABC]') !== false;
        $this->assert($renderOk, 'V2-09 沙箱渲染：$siteConf 与普通全局变量均不可见' . ($renderOk ? '' : ' —— 实际输出: ' . substr($out, 0, 200)));
        $varsOk = strpos($out, 'VARS[]') !== false;
        $this->assert($varsOk, 'V2-09 沙箱变量提取：未显式传递时不注入任何全局变量' . ($varsOk ? '' : ' —— 实际输出: ' . substr($out, 0, 200)));
        $expOk = strpos($out, 'EXP[user]') !== false;
        $this->assert($expOk, 'V2-09 沙箱变量提取：显式 vars 原样注入且不含 siteConf' . ($expOk ? '' : ' —— 实际输出: ' . substr($out, 0, 200)));

        // 非沙箱保持现状：open 模式仍包含 siteConf 与全部全局变量
        $openBody = "error_reporting(0);\nini_set('display_errors', '0');\n"
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . self::siteConfCode($root) . "\n"
            . '$GLOBALS["marker_secret"] = "ZTE_SECRET";' . "\n"
            . "\$v = Zandy_Template::getTemplateVars();\n"
            . "\$e = Zandy_Template::getTemplateVars(array('user' => 'U'));\n"
            . "echo 'V[' . implode(',', array_keys(\$v)) . ']E[' . implode(',', array_keys(\$e)) . ']';\n";
        $outOpen = self::runPhp($openBody);
        $openOk = strpos($outOpen, 'siteConf') !== false
            && strpos($outOpen, 'marker_secret') !== false
            && preg_match('/E\[[^\]]*siteConf[^\]]*\]/', $outOpen) === 1
            && preg_match('/E\[[^\]]*user[^\]]*\]/', $outOpen) === 1;
        $this->assert($openOk, 'V2-09 非沙箱模式：保持 siteConf/全局变量注入语义（向后兼容）' . ($openOk ? '' : ' —— 实际输出: ' . substr($outOpen, 0, 200)));
    }

    // ---------- V2-10：错误页不得泄露绝对路径 / 产物行内容 ----------

    private function testErrorPagePathLeak()
    {
        $root = self::makeRoot();
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        $rootTag = basename(rtrim($root, '/'));

        // 10a 模板缺失：只显示模板名，不得出现绝对路径；完整路径写 error_log
        $missingLog = $root . 'missing_error.log';
        $missingBody = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . 'ini_set("error_log", ' . var_export($missingLog, true) . ");\n"
            . self::siteConfCode($root) . "\n"
            . 'Zandy_Template::outCache("missing.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "echo 'NO_HALT';\n";
        $missingJustErr = null;
        $missingOut = self::runPhp($missingBody, $missingJustErr);
        $missingOk = strpos($missingOut, $rootTag) === false
            && strpos($missingOut, $tplDir) === false
            && strpos($missingOut, 'missing.htm') !== false
            && is_file($missingLog) && strpos(file_get_contents($missingLog), $tplDir) !== false;
        $this->assert($missingOk, 'V2-10 模板缺失错误页：不含绝对路径且完整路径写入 error_log' . ($missingOk ? '' : ' —— 页面: ' . substr($missingOut, 0, 200) . ' / 日志: ' . ($missingJustErr === null ? '' : $missingJustErr)));

        // 10b 语法错误：生产模式输出通用错误页，不含产物路径与错误行代码
        $syntaxFile = $cacheDir . 'bad_compiled.php';
        file_put_contents($syntaxFile, "<?php\n\$x = array(1,2;\n");
        $syntaxLog = $root . 'syntax_error.log';
        $syntaxBody = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . 'ini_set("error_log", ' . var_export($syntaxLog, true) . ");\n"
            . self::siteConfCode($root) . "\n"
            . 'Zandy_Template::check_syntax(' . var_export($syntaxFile, true) . ", 'demo.htm');\n"
            . "echo 'NO_HALT';\n";
        $syntaxJustErr = null;
        $syntaxOut = self::runPhp($syntaxBody, $syntaxJustErr);
        $syntaxOk = strpos($syntaxOut, $cacheDir) === false
            && strpos($syntaxOut, '$x = array(1,2;') === false
            && strpos($syntaxOut, 'demo.htm') !== false
            && strpos($syntaxOut, 'Compiled file') === false
            && is_file($syntaxLog) && strpos(file_get_contents($syntaxLog), $cacheDir) !== false;
        $this->assert($syntaxOk, 'V2-10 语法错误页（生产）：不含路径/产物行内容，详情写 error_log' . ($syntaxOk ? '' : ' —— 页面: ' . substr($syntaxOut, 0, 300) . ' / 日志: ' . ($syntaxJustErr === null ? '' : $syntaxJustErr)));

        // 10c tpl_debug 开启：保持详细诊断（开发便利）
        $debugBody = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . self::siteConfCode($root, '"tpl_debug" => true') . "\n"
            . 'Zandy_Template::check_syntax(' . var_export($syntaxFile, true) . ", 'demo.htm');\n"
            . "echo 'NO_HALT';\n";
        $debugOut = self::runPhp($debugBody);
        $debugOk = strpos($debugOut, 'Compiled file') !== false
            && strpos($debugOut, $cacheDir) !== false;
        $this->assert($debugOk, 'V2-10 tpl_debug 开启：保留 Compiled file/完整路径等详细诊断' . ($debugOk ? '' : ' —— 实际输出: ' . substr($debugOut, 0, 300)));
    }

    // ---------- V2-11：缓存目录/文件权限 ----------

    private function testCachePermissions()
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->assert(true, 'V2-11 Windows 平台跳过权限位断言（chmod 近似 no-op）');
            return;
        }

        $root = self::makeRoot();
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        file_put_contents($tplDir . 'perm.htm', 'PERM');
        $GLOBALS['siteConf'] = array(
            'tplDir' => $tplDir,
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $cacheDir,
        );
        $compiled = Zandy_Template::outCache('perm.htm', $tplDir, $cacheDir);

        $this->assert(is_string($compiled) && is_file($compiled), 'V2-11 缓存编译产物正常生成');
        if (!is_string($compiled) || !is_file($compiled)) {
            return;
        }

        $leafDir = dirname($compiled);
        $dirPerm = fileperms($leafDir) & 0777;
        $filePerm = fileperms($compiled) & 0777;
        $this->assert($dirPerm === 0755, 'V2-11 缓存叶子目录权限为 0755（实际 ' . decoct($dirPerm) . '）');
        $this->assert($filePerm === 0644, 'V2-11 编译产物权限为 0644（实际 ' . decoct($filePerm) . '）');

        // 引擎创建的整棵缓存目录树都不得组/其他可写
        $badDirs = array();
        $walk = function ($dir) use (&$walk, &$badDirs) {
            $items = @scandir($dir);
            if ($items === false) {
                return;
            }
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . DIRECTORY_SEPARATOR . $item;
                if (is_dir($path) && !is_link($path)) {
                    $perm = fileperms($path) & 0777;
                    if (($perm & 0022) !== 0) {
                        $badDirs[] = $path . '=' . decoct($perm);
                    }
                    $walk($path);
                }
            }
        };
        $walk($cacheDir);
        $this->assert(empty($badDirs), 'V2-11 缓存目录树无组/其他可写目录（0777 已收敛）' . (empty($badDirs) ? '' : ' —— ' . implode(', ', $badDirs)));
    }

    // ---------- V2-12：statics 白名单语义 ----------

    /**
     * 在沙箱策略下编译模板，返回子进程输出
     *
     * @param string $template 模板原文
     * @param string $policyCode 策略初始化 PHP 代码（$policy 变量）
     * @return string
     */
    private static function compileWithPolicy($template, $policyCode)
    {
        $root = self::makeRoot();
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        $body = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . '$policy = null;' . "\n"
            . $policyCode . "\n"
            . self::siteConfCode($root, '"tpl_sandbox" => true, "tpl_sandbox_policy" => $policy') . "\n"
            . 'ob_start();' . "\n"
            . 'Zandy_Template::parse(' . var_export($template, true) . ', ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "\$noise = ob_get_clean();\n"
            . "echo \$noise . 'PARSE_OK';\n";
        return self::runPhp($body);
    }

    private function assertPolicyHalts($label, $template, $policyCode, $keyword = '沙箱策略')
    {
        $out = self::compileWithPolicy($template, $policyCode);
        $ok = strpos($out, 'PARSE_OK') === false && strpos($out, $keyword) !== false;
        $this->assert($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 220)));
    }

    private function assertPolicyCompiles($label, $template, $policyCode)
    {
        $out = self::compileWithPolicy($template, $policyCode);
        $ok = strpos($out, 'PARSE_OK') !== false;
        $this->assert($ok, $label . ($ok ? '' : ' —— 实际输出: ' . substr($out, 0, 220)));
    }

    private function testStaticsWhitelist()
    {
        // 文档约定：allowStatic('MyClass::fmt') 以 类名::方法名 形式声明静态调用白名单
        $combined = '$policy = new Zandy_Template_SandboxPolicy();' . "\n"
            . '$policy->allowStatic("MyClass::fmt");';
        $this->assertPolicyCompiles('V2-12 Class::method 组合条目放行对应静态调用', '{$x = MyClass::fmt()}', $combined);
        $this->assertPolicyHalts('V2-12 Class::method 组合条目不越权到同类其他方法', '{$x = MyClass::other()}', $combined);
        $this->assertPolicyHalts('V2-12 Class::method 组合条目不越权到其他类的同名方法', '{$x = Other::fmt()}', $combined);
        $this->assertPolicyCompiles('V2-12 Class::method 组合条目放行该类实例化', '{$x = new MyClass()}', $combined);
        $this->assertPolicyHalts('V2-12 Class::method 组合条目不越权到其他类实例化', '{$x = new Other()}', $combined);

        // 数组形态：statics 同时按类名与方法名双维度校验
        $arrayPolicy = '$policy = array("functions" => array(), "methods" => array(), "properties" => array(), "statics" => array("format"));';
        $this->assertPolicyHalts('V2-12 statics=[format] 时 Evil::format() 因类名未授权被拦截', '{$x = Evil::format()}', $arrayPolicy);
        $this->assertPolicyHalts('V2-12 new SplFileObject 按静态调用/实例化维度拦截（非函数名）', '{$x = new SplFileObject("/etc/passwd")}', $arrayPolicy, '静态调用/实例化');

        $plain = '$policy = array("functions" => array(), "methods" => array(), "properties" => array(), "statics" => array("Foo", "bar"));';
        $this->assertPolicyCompiles('V2-12 既有数组语义（类名+方法名的普通条目）保持放行', '{$x = Foo::bar()}', $plain);
    }

    // ---------- V2-13：模板名 NUL 字节 / 超长名字 ----------

    private function testTemplateNameValidation()
    {
        $root = self::makeRoot();
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';

        // 13a outCache NUL：PHP 8 的 is_readable() 会抛未捕获 ValueError
        $nulBody = "error_reporting(E_ALL);\n"
            . 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . self::siteConfCode($root) . "\n"
            . 'Zandy_Template::outCache("a" . chr(0) . "b.htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "echo 'NO_HALT';\n";
        $nulErr = null;
        $nulOut = self::runPhp($nulBody, $nulErr);
        $nulOk = strpos($nulOut, 'ValueError') === false
            && strpos($nulErr, 'ValueError') === false
            && strpos($nulErr, 'must not contain any null bytes') === false
            && (strpos($nulOut, '非法') !== false || strpos($nulOut, 'NUL') !== false);
        $this->assert($nulOk, 'V2-13 模板名含 NUL 字节：友好 halt，不抛未捕获 ValueError' . ($nulOk ? '' : ' —— 实际输出: ' . substr($nulOut, 0, 220)));

        // 13b template 指令运行期同样不得把 NUL 名字送进文件系统
        $dirBody = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . self::siteConfCode($root) . "\n"
            . '$tpl = ' . var_export('<!--{template a' . "\0" . 'b.htm}-->', true) . ";\n"
            . '$code = Zandy_Template::parse($tpl, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "ob_start(); eval(\$code); echo ob_get_clean();\n"
            . "echo 'NO_HALT';\n";
        $dirErr = null;
        $dirOut = self::runPhp($dirBody, $dirErr);
        $dirOk = strpos($dirOut, 'ValueError') === false
            && strpos($dirErr, 'ValueError') === false
            && strpos($dirErr, 'must not contain any null bytes') === false
            && strpos($dirOut, 'NO_HALT') === false;
        $this->assert($dirOk, 'V2-13 template 指令的 NUL 文件名：运行期友好 halt' . ($dirOk ? '' : ' —— 实际输出: ' . substr($dirOut, 0, 220)));

        // 13c 超长模板名（4096 上限）
        $longBody = 'require_once ' . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . self::siteConfCode($root) . "\n"
            . 'Zandy_Template::outCache(str_repeat("a", 5000) . ".htm", ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ");\n"
            . "echo 'NO_HALT';\n";
        $longOut = self::runPhp($longBody);
        $longOk = strpos($longOut, '过长') !== false;
        $this->assert($longOk, 'V2-13 超长模板名（>4096）：友好 halt 并提示长度上限' . ($longOk ? '' : ' —— 实际输出: ' . substr($longOut, 0, 220)));
    }
}

$test = new SecurityPathInfoTest();
$ok = $test->run();
exit($ok ? 0 : 1);
