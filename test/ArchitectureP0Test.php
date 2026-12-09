<?php
/**
 * 架构 P0 修复回归测试（批次 2，REPORT.md 第 1-9 条）
 *
 * 覆盖：
 *   1. outHTML/outEval 与 outCache 一致的 tplBaseDir 边界校验
 *   2. 沙箱审计 seo 插件参数（seo_jsonld/seo_meta 的 $ 表达式）；
 *      isCachePathSafe 提升为 public（插件可用）
 *   3. 插件正则不得穿透 literal（custom-loop/macro/cache 在 literal 内不执行）
 *   4. HTTP_HOST 磁盘放大：随机 Host 不再无限创建 cache/zptec/<host>/ 目录
 *   5. 配置 fail-open：whitelist 空白名单严格化；未识别 mode halt
 *   6. 片段缓存运行时 ob_start 配 try/finally（异常不泄漏输出缓冲）
 *   7. validator 只在源模板上执行一次（不在编译产物上二次执行）
 *   8. parse() 全局状态（__fragment_cache_blocks 等）异常路径快照恢复
 *   9. 嵌套 parse() 保存/恢复 compileSeq/compileSeqPrefix（编译单元隔离）
 *
 * 编写守则：halt 会 exit(255)，拦截用例一律子进程隔离；插件加载会改变
 * 进程级注册表，渲染用例同样子进程运行，避免跨用例残留。
 */
require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class ArchitectureP0Test extends TestKit
{
    private static function writeFile($path, $content)
    {
        if (!is_dir(dirname($path))) {
            @mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    /**
     * 子进程执行 PHP 片段（$zpte_root 已定义，Template.php 已加载）
     *
     * 套件外壳保留并改名（runSnippet）：stderr 合流进 stdout（2>&1），与
     * TestKit::runPhp 的 stdout/stderr 分流形态不同，按套件现有行为为准；
     * 签名与基类不兼容（无 &$stderr 参数），同名遮蔽会触发 LSP fatal。
     */
    public static function runSnippet($body, $root = null)
    {
        $baseDir = dirname(__DIR__);
        if ($root === null) {
            $root = self::makeRoot('zpte_ap0_');
        }
        $code = "<?php\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . '$zpte_root = ' . var_export($root, true) . ";\n"
            . $body;
        $script = sys_get_temp_dir() . '/zpte_ap0_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    /** 默认 siteConf（tplBaseDir=root/tpl 的父级 root，tplDir=root/tpl/） */
    private static function siteConfCode($extra = '')
    {
        return '$GLOBALS["siteConf"] = array('
            . '"tplDir" => $zpte_root . "/tpl/",'
            . '"tplBaseDir" => $zpte_root,'
            . '"tplCacheBaseDir" => $zpte_root . "/cache/"'
            . $extra
            . ");\n";
    }

    // ─────────────────────────────────────────────
    // P0-1：outHTML/outEval 的 tplBaseDir 边界校验
    // ─────────────────────────────────────────────
    private function testOutHtmlOutEvalBaseBoundary()
    {
        $root = self::makeRoot('zpte_ap0_');
        self::writeFile($root . 'outside/secret.htm', 'SECRET-OUTSIDE-CONTENT');
        self::writeFile($root . 'tpl/ok.htm', 'OK-IN-BASE');

        $saved = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : array();
        // tplBaseDir = root/tpl（模板根），outside 在模板根之外
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root . 'tpl/',
            'tplCacheBaseDir' => $root . 'cache/',
            'tplDir' => $root . 'tpl/',
        );

        $out = Zandy_Template::outHTML('secret.htm', $root . 'outside/', $root . 'cache/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
        $this->assertTrue(false === $out, 'P0-1 outHTML：tplDir 越出 tplBaseDir 返回 false（与 outCache 同边界）');
        $this->assertTrue(!is_string($out) || strpos($out, 'SECRET-OUTSIDE-CONTENT') === false, 'P0-1 outHTML：不得读取模板根外文件内容');

        $code = Zandy_Template::outEval('secret.htm', $root . 'outside/');
        $this->assertTrue(false === $code, 'P0-1 outEval：tplDir 越出 tplBaseDir 返回 false');
        $this->assertTrue(!is_string($code) || strpos($code, 'SECRET-OUTSIDE-CONTENT') === false, 'P0-1 outEval：不得返回模板根外文件的编译代码');

        // 模板根内：正常渲染（回归）
        $out = Zandy_Template::outHTML('ok.htm', $root . 'tpl/', $root . 'cache/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
        $this->assertTrue(is_string($out) && strpos($out, 'OK-IN-BASE') !== false, 'P0-1 outHTML：模板根内正常渲染');
        $code = Zandy_Template::outEval('ok.htm', $root . 'tpl/');
        $this->assertTrue(is_string($code) && strpos($code, 'OK-IN-BASE') !== false, 'P0-1 outEval：模板根内正常返回编译代码');

        // 未配置 tplBaseDir：保持历史行为（outCache 仍强制要求 tplBaseDir）
        $GLOBALS['siteConf'] = array(
            'tplCacheBaseDir' => $root . 'cache/',
            'tplDir' => $root . 'tpl/',
        );
        $out = Zandy_Template::outHTML('secret.htm', $root . 'outside/', $root . 'cache/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
        $this->assertTrue(is_string($out) && strpos($out, 'SECRET-OUTSIDE-CONTENT') !== false, 'P0-1 未配置 tplBaseDir 时 outHTML 保持历史行为');
        $code = Zandy_Template::outEval('secret.htm', $root . 'outside/');
        $this->assertTrue(is_string($code) && strpos($code, 'SECRET-OUTSIDE-CONTENT') !== false, 'P0-1 未配置 tplBaseDir 时 outEval 保持历史行为');

        // 模板根为文件系统根（tplDir=/tmp/xxx 时 dirname 得 "/"）：
        // 一切目录都在根内，不得因 rtrim 空串锚定 CWD 误判越界
        $tmpTpl = sys_get_temp_dir() . '/zpte_ap0_root_' . uniqid() . '/';
        @mkdir($tmpTpl, 0777, true);
        file_put_contents($tmpTpl . 'r.htm', 'ROOT-BASE-OK');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTpl),
            'tplCacheBaseDir' => $root . 'cache/',
            'tplDir' => $tmpTpl,
        );
        $out = Zandy_Template::outHTML('r.htm', $tmpTpl, $root . 'cache/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
        $this->assertTrue(is_string($out) && strpos($out, 'ROOT-BASE-OK') !== false, 'P0-1 模板根为文件系统根时 outHTML 正常（不误判越界）');
        $code = Zandy_Template::outEval('r.htm', $tmpTpl);
        $this->assertTrue(is_string($code) && strpos($code, 'ROOT-BASE-OK') !== false, 'P0-1 模板根为文件系统根时 outEval 正常（不误判越界）');
        @unlink($tmpTpl . 'r.htm');
        @rmdir($tmpTpl);

        $GLOBALS['siteConf'] = $saved;
    }

    // ─────────────────────────────────────────────
    // P0-2：沙箱审计 seo 插件参数 + isCachePathSafe public
    // ─────────────────────────────────────────────
    private function testSeoSandboxAudit()
    {
        $baseDir = dirname(__DIR__);

        // 沙箱下 seo_jsonld 的 $GLOBALS 参数必须被拦截（与核心表达式同一检查）
        $body = self::siteConfCode(',"tpl_sandbox" => true')
            . 'require_once ' . var_export($baseDir . '/plugins/seo.php', true) . ";\n"
            . 'ob_start();'
            . 'Zandy_Template::parse("X<!--{seo_jsonld \$GLOBALS[\"siteConf\"][\"tplBaseDir\"]}-->Y", $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'ob_end_clean();'
            . 'echo "PARSE_OK";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'PARSE_OK') === false && strpos($out, '沙箱') !== false,
            'P0-2 沙箱下 seo_jsonld 的 $GLOBALS 参数被拦截——实际: ' . substr($out, 0, 200));

        // 沙箱下 seo_meta 属性中的 $GLOBALS 表达式同样拦截
        $body = self::siteConfCode(',"tpl_sandbox" => true')
            . 'require_once ' . var_export($baseDir . '/plugins/seo.php', true) . ";\n"
            . 'ob_start();'
            . 'Zandy_Template::parse("<!--{seo_meta title=\"\$GLOBALS[\'siteConf\']\"}-->", $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'ob_end_clean();'
            . 'echo "PARSE_OK";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'PARSE_OK') === false && strpos($out, '沙箱') !== false,
            'P0-2 沙箱下 seo_meta 属性的 $GLOBALS 表达式被拦截——实际: ' . substr($out, 0, 200));

        // 沙箱下正常变量参数放行
        $body = self::siteConfCode(',"tpl_sandbox" => true')
            . 'require_once ' . var_export($baseDir . '/plugins/seo.php', true) . ";\n"
            . 'Zandy_Template::parse("X<!--{seo_jsonld \$data}-->Y", $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'echo "PARSE_OK";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false, 'P0-2 沙箱下 seo_jsonld 普通变量参数放行——实际: ' . substr($out, 0, 200));

        // 非沙箱模式保持既有行为（$ 表达式直通）
        $body = self::siteConfCode()
            . 'require_once ' . var_export($baseDir . '/plugins/seo.php', true) . ";\n"
            . 'Zandy_Template::parse("X<!--{seo_jsonld \$data}-->Y", $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'echo "PARSE_OK";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'PARSE_OK') !== false, 'P0-2 非沙箱模式 seo_jsonld 保持既有行为——实际: ' . substr($out, 0, 200));

        // isCachePathSafe 必须是 public（文档承诺插件可调用）
        $rm = new ReflectionMethod('Zandy_Template', 'isCachePathSafe');
        $this->assertTrue($rm->isPublic(), 'P0-2 isCachePathSafe 为 public（插件可用）');
        if ($rm->isPublic()) {
            $root = self::makeRoot('zpte_ap0_');
            self::writeFile($root . 'cache/in.php', 'x');
            self::writeFile($root . 'tpl/out.htm', 'x');
            $this->assertTrue(true === Zandy_Template::isCachePathSafe($root . 'cache/in.php', $root . 'cache/'), 'P0-2 isCachePathSafe：缓存目录内路径判定安全');
            $this->assertTrue(false === Zandy_Template::isCachePathSafe($root . 'tpl/out.htm', $root . 'cache/'), 'P0-2 isCachePathSafe：缓存目录外路径判定不安全');
        }
    }

    // ─────────────────────────────────────────────
    // P0-3：插件正则不得穿透 literal
    // ─────────────────────────────────────────────
    private function testLiteralProtection()
    {
        $baseDir = dirname(__DIR__);

        // 3.1 custom-loop（after 插件）在 literal 内不得执行
        $body = 'require_once ' . var_export($baseDir . '/plugins/custom-loop.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "<!--{literal}-->A<!--{custom-loop \$x as \$y}-->B<!--{/custom-loop}-->C<!--{/literal}-->";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $out = ob_get_clean();'
            . 'echo "OUT[" . $out . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'OUT[A<!--{custom-loop $x as $y}-->B<!--{/custom-loop}-->C]') !== false,
            'P0-3 literal 内 custom-loop 不执行（标签原样输出）——实际: ' . substr($out, 0, 240));

        // 3.2 macro（预处理插件）在 literal 内不得定义/展开
        $body = 'require_once ' . var_export($baseDir . '/plugins/macros.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "<!--{literal}-->L<!--{macro name=\"m\"}-->XX<!--{/macro}--><!--{call name=\"m\"}-->R<!--{/literal}-->";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $out = ob_get_clean();'
            . 'echo "OUT[" . $out . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'OUT[L<!--{macro name="m"}-->XX<!--{/macro}--><!--{call name="m"}-->R]') !== false,
            'P0-3 literal 内 macro/call 不展开（标签原样输出）——实际: ' . substr($out, 0, 240));

        // 3.2b literal 外的 macro 正常展开（回归）
        $body = 'require_once ' . var_export($baseDir . '/plugins/macros.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "<!--{macro name=\"m\"}-->XX<!--{/macro}-->[<!--{call name=\"m\"}-->]";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $out = ob_get_clean();'
            . 'echo "OUT[" . $out . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'OUT[[XX]]') !== false, 'P0-3 literal 外 macro 正常展开（回归）——实际: ' . substr($out, 0, 200));

        // 3.3 cache（片段缓存预处理）在 literal 内不得转换为运行时代码
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "<!--{literal}-->P<!--{cache key=\"k1\" time=\"60\"}-->Q<!--{/cache}-->S<!--{/literal}-->";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $out = ob_get_clean();'
            . 'ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $out2 = ob_get_clean();'
            . 'echo "OUT[" . $out . "]";'
            . 'echo "OUT2[" . $out2 . "]";'
            . 'echo "LEAK[" . ((strpos($out, "fragmentCache") !== false || strpos($out, "ob_start") !== false || strpos($out, ".cache") !== false) ? "YES" : "NO") . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'OUT[P<!--{cache key="k1" time="60"}-->Q<!--{/cache}-->S]') !== false,
            'P0-3 literal 内 cache 块不转换（标签原样输出）——实际: ' . substr($out, 0, 300));
        $this->assertTrue(strpos($out, 'LEAK[NO]') !== false, 'P0-3 literal 内 cache 不得把生成的 PHP 源码泄漏到页面');
        $this->assertTrue(strpos($out, 'OUT2[P<!--{cache key="k1" time="60"}-->Q<!--{/cache}-->S]') !== false,
            'P0-3 literal 内 cache 二次渲染仍原样');

        // 3.3b literal 外的 cache 块正常缓存（回归）
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "A<!--{cache key=\"k2\" time=\"60\"}-->B<!--{/cache}-->C";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $out = ob_get_clean();'
            . 'ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $out2 = ob_get_clean();'
            . 'echo "OUT[" . $out . "]OUT2[" . $out2 . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'OUT[ABC]OUT2[ABC]') !== false, 'P0-3 literal 外 cache 块正常缓存渲染（回归）——实际: ' . substr($out, 0, 200));
    }

    // ─────────────────────────────────────────────
    // P0-4：HTTP_HOST 磁盘放大
    // ─────────────────────────────────────────────
    private function testHostDiskAmplification()
    {
        // 4.1 默认配置：随机 Host 不得各自创建缓存目录（归入 default），
        //     但 host 仍参与缓存键（同 host 缓存隔离语义保持）
        $body = self::siteConfCode()
            . '$paths = array();'
            . 'foreach (array("rand-a.example", "rand-b.example", "rand-c.example") as $h) {'
            . '    $_SERVER["HTTP_HOST"] = $h;'
            . '    $paths[] = Zandy_Template::outCache("t.htm", $zpte_root . "/tpl/", $zpte_root . "/cache/", true);'
            . '}'
            . 'echo "PATHS[" . implode("|", $paths) . "]\n";'
            . '$dirs = glob($zpte_root . "/cache/zptec/*", GLOB_ONLYDIR);'
            . '$names = array_map("basename", $dirs);'
            . 'sort($names);'
            . 'echo "DIRS[" . implode(",", $names) . "]\n";';
        $root = self::makeRoot('zpte_ap0_');
        self::writeFile($root . 'tpl/t.htm', 'HOST');
        $out = self::runSnippet($body, $root);
        $this->assertTrue(strpos($out, 'DIRS[default]') !== false,
            'P0-4 随机 Host 只归入 zptec/default（不无限创建目录）——实际: ' . substr($out, 0, 300));
        // host 隔离：三个 host 的缓存文件路径互不相同（键隔离）
        if (preg_match('/PATHS\[(.*?)\]\n/s', $out, $pm)) {
            $paths = explode('|', trim($pm[1]));
            $this->assertTrue(count($paths) === 3 && count(array_unique($paths)) === 3,
                'P0-4 不同 Host 缓存键仍隔离（文件路径互不相同）——实际: ' . substr($out, 0, 300));
            // Windows 适配（CI run 2316）：Windows 路径分隔符为 \——
            // 归一为 / 后比对（POSIX 无影响）
            $normalized = str_replace('\\', '/', $paths[0]);
            $this->assertTrue(strpos($normalized, '/zptec/default/') !== false,
                'P0-4 缓存文件位于 zptec/default 目录内——实际: ' . $paths[0]);
        } else {
            $this->assertTrue(false, 'P0-4 子进程未返回缓存路径——实际: ' . substr($out, 0, 300));
            $this->assertTrue(false, 'P0-4 子进程未返回缓存路径（2）');
        }

        // 4.2 白名单配置：名单内 host 独立目录，名单外归入 default
        $body = self::siteConfCode(',"tpl_cache_host_whitelist" => array("good.example")')
            . '$_SERVER["HTTP_HOST"] = "good.example";'
            . 'Zandy_Template::outCache("t.htm", $zpte_root . "/tpl/", $zpte_root . "/cache/", true);'
            . '$_SERVER["HTTP_HOST"] = "evil.example";'
            . 'Zandy_Template::outCache("t.htm", $zpte_root . "/tpl/", $zpte_root . "/cache/", true);'
            . '$dirs = glob($zpte_root . "/cache/zptec/*", GLOB_ONLYDIR);'
            . '$names = array_map("basename", $dirs);'
            . 'sort($names);'
            . 'echo "DIRS[" . implode(",", $names) . "]";';
        $root = self::makeRoot('zpte_ap0_');
        self::writeFile($root . 'tpl/t.htm', 'HOST');
        $out = self::runSnippet($body, $root);
        $this->assertTrue(strpos($out, 'DIRS[default,good.example]') !== false,
            'P0-4 白名单 host 独立目录、名单外归入 default——实际: ' . substr($out, 0, 300));

        // 4.3 PROJECT_NAME 显式配置：仍按项目名分目录（回归）
        $body = 'define("PROJECT_NAME", "mysite");'
            . self::siteConfCode()
            . '$_SERVER["HTTP_HOST"] = "whatever.example";'
            . 'Zandy_Template::outCache("t.htm", $zpte_root . "/tpl/", $zpte_root . "/cache/", true);'
            . '$dirs = glob($zpte_root . "/cache/zptec/*", GLOB_ONLYDIR);'
            . '$names = array_map("basename", $dirs);'
            . 'echo "DIRS[" . implode(",", $names) . "]";';
        $root = self::makeRoot('zpte_ap0_');
        self::writeFile($root . 'tpl/t.htm', 'HOST');
        $out = self::runSnippet($body, $root);
        $this->assertTrue(strpos($out, 'DIRS[mysite]') !== false,
            'P0-4 PROJECT_NAME 显式配置仍按项目名分目录（回归）——实际: ' . substr($out, 0, 300));
    }

    // ─────────────────────────────────────────────
    // P0-5：配置 fail-open
    // ─────────────────────────────────────────────
    private function testConfigFailOpen()
    {
        // 5.1 whitelist + 空白名单 → 严格（只注入 siteConf，不回落 open）
        $saved = $GLOBALS['siteConf'];
        $GLOBALS['siteConf']['template_vars_mode'] = 'whitelist';
        $GLOBALS['siteConf']['template_vars_whitelist'] = array();
        $GLOBALS['zpte_p5_secret'] = 'LEAKED';
        $vars = Zandy_Template::getTemplateVars();
        $this->assertTrue(!isset($vars['zpte_p5_secret']), 'P0-5 whitelist 空白名单：不再回落 open（全局变量不泄漏）');
        $this->assertTrue(isset($vars['siteConf']), 'P0-5 whitelist 空白名单：仍注入 siteConf');
        unset($GLOBALS['zpte_p5_secret']);
        $GLOBALS['siteConf'] = $saved;

        // 5.2 未识别的 mode（拼写错误）→ halt 明确报错（子进程）
        $body = self::siteConfCode(',"template_vars_mode" => "whitelst"')
            . 'Zandy_Template::getTemplateVars();'
            . 'echo "NO_HALT";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'NO_HALT') === false && strpos($out, 'template_vars_mode') !== false,
            'P0-5 未识别 template_vars_mode 值 halt 报错（不静默降级 open）——实际: ' . substr($out, 0, 240));

        // 5.3 合法 mode 回归：open 默认 / whitelist 名单内
        $body = self::siteConfCode(',"template_vars_mode" => "whitelist","template_vars_whitelist" => array("u1")')
            . '$GLOBALS["u1"] = "A"; $GLOBALS["u2"] = "B";'
            . '$vars = Zandy_Template::getTemplateVars();'
            . 'echo "V[" . (isset($vars["u1"]) ? "1" : "0") . (isset($vars["u2"]) ? "1" : "0") . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'V[10]') !== false, 'P0-5 whitelist 正常名单回归（放行 u1 拦截 u2）——实际: ' . substr($out, 0, 200));
    }

    // ─────────────────────────────────────────────
    // P0-6：片段缓存运行时 ob 无 try/finally
    // ─────────────────────────────────────────────
    private function testFragmentObFinally()
    {
        $baseDir = dirname(__DIR__);

        // 6.1 缓存生成分支：块内抛异常不得泄漏输出缓冲、不得写入半成品缓存
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "A<!--{cache key=\"ob1\" time=\"60\"}-->B<!--{php}-->throw new RuntimeException(\"boom\");<!--{/php}-->C<!--{/cache}-->D";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . '$lvl = ob_get_level();'
            . 'try { eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); } catch (Exception $e) { echo "CAUGHT"; }'
            . 'echo "LEAK[" . (ob_get_level() - $lvl) . "]";'
            . '$files = glob($zpte_root . "/cache/fragments/*.cache");'
            . 'echo "FILES[" . count($files) . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'CAUGHT') !== false && strpos($out, 'LEAK[0]') !== false,
            'P0-6 缓存生成分支异常后输出缓冲不泄漏（try/finally）——实际: ' . substr($out, 0, 300));
        $this->assertTrue(strpos($out, 'FILES[0]') !== false, 'P0-6 异常时不得写入半成品片段缓存——实际: ' . substr($out, 0, 300));

        // 6.2 条件不满足分支（if="0"）：块内抛异常同样不得泄漏
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "A<!--{cache key=\"ob2\" time=\"60\" if=\"0\"}-->B<!--{php}-->throw new RuntimeException(\"boom2\");<!--{/php}-->C<!--{/cache}-->D";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . '$lvl = ob_get_level();'
            . 'try { eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); } catch (Exception $e) { echo "CAUGHT"; }'
            . 'echo "LEAK[" . (ob_get_level() - $lvl) . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'CAUGHT') !== false && strpos($out, 'LEAK[0]') !== false,
            'P0-6 条件跳过分支异常后输出缓冲不泄漏（try/finally）——实际: ' . substr($out, 0, 300));

        // 6.3 正常缓存流程回归：生成 + 命中
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "A<!--{cache key=\"ob3\" time=\"60\"}-->B{\$v}C<!--{/cache}-->D";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . '$v = "1"; ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $o1 = ob_get_clean();'
            . '$v = "2"; ob_start(); eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $compiled : $compiled); $o2 = ob_get_clean();'
            . 'echo "O1[" . $o1 . "]O2[" . $o2 . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'O1[AB1CD]O2[AB1CD]') !== false,
            'P0-6 正常片段缓存生成+命中回归（命中用缓存内容）——实际: ' . substr($out, 0, 300));
    }

    // ─────────────────────────────────────────────
    // P0-7：validator 只在源模板上执行一次
    // ─────────────────────────────────────────────
    private function testValidatorRunsOnce()
    {
        $body = '$GLOBALS["__vc"] = 0; $GLOBALS["__vlen"] = array();'
            . 'Zandy_Template::registerValidator(function ($s) { $GLOBALS["__vc"]++; $GLOBALS["__vlen"][] = strlen($s); });'
            . 'Zandy_Template::registerDirective("zz-after", function ($c, $p, $ctx) { return $c; }, "after");'
            . 'Zandy_Template::registerDirective("zz-before", function ($c, $p, $ctx) { return $c; }, "before");'
            . '$tpl = "<b>{\$x}</b>";'
            . 'Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'echo "COUNT[" . $GLOBALS["__vc"] . "]";'
            . 'echo "LENS[" . implode(",", $GLOBALS["__vlen"]) . "]";'
            . 'echo "SRCLEN[" . strlen($tpl) . "]";'
            // 关闭校验后不得执行
            . '$GLOBALS["__vc"] = 0;'
            . 'Zandy_Template::setValidationEnabled(false);'
            . 'Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/");'
            . 'echo "DISABLED[" . $GLOBALS["__vc"] . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'COUNT[1]') !== false,
            'P0-7 注册 before+after 插件时 validator 只执行一次——实际: ' . substr($out, 0, 240));
        if (preg_match('/LENS\[(\d+(?:,\d+)*)\]SRCLEN\[(\d+)\]/', $out, $m)) {
            $lens = explode(',', $m[1]);
            $this->assertTrue(count($lens) === 1 && $lens[0] === $m[2],
                'P0-7 validator 收到的是源模板（非编译产物）——实际: ' . substr($out, 0, 240));
        } else {
            $this->assertTrue(false, 'P0-7 子进程未返回 validator 长度记录——实际: ' . substr($out, 0, 240));
        }
        $this->assertTrue(strpos($out, 'DISABLED[0]') !== false,
            'P0-7 setValidationEnabled(false) 后 validator 不执行（语义保持）——实际: ' . substr($out, 0, 240));
    }

    // ─────────────────────────────────────────────
    // P0-8：parse() 全局状态异常清理
    // ─────────────────────────────────────────────
    private function testParseGlobalsCleanup()
    {
        $baseDir = dirname(__DIR__);

        // 8.1 编译中途异常：__fragment_cache_blocks / __zpte_fragment_tpl_file 不得残留
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . 'Zandy_Template::registerDirective("zz-boom", function ($c, $p, $ctx) { throw new RuntimeException("plugin-boom"); }, "after");'
            . '$tpl = "A<!--{cache key=\"g1\" time=\"60\"}-->B<!--{/cache}--><!--{zz-boom}-->";'
            . '$GLOBALS["__zpte_fragment_tpl_file"] = "outer_sentinel";'
            . 'try { Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/", "g.htm"); } catch (Exception $e) { echo "CAUGHT"; }'
            . 'echo "BLOCKS[" . (isset($GLOBALS["__fragment_cache_blocks"]) ? "RESIDUAL" : "CLEAN") . "]";'
            . 'echo "TPLFILE[" . (isset($GLOBALS["__zpte_fragment_tpl_file"]) ? $GLOBALS["__zpte_fragment_tpl_file"] : "UNSET") . "]";'
            . 'echo "SKIP[" . (isset($GLOBALS["__zpte_skip_postprocess_fragment_cache"]) ? "RESIDUAL" : "CLEAN") . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'CAUGHT') !== false, 'P0-8 插件异常向上传播——实际: ' . substr($out, 0, 240));
        $this->assertTrue(strpos($out, 'BLOCKS[CLEAN]') !== false,
            'P0-8 异常后 __fragment_cache_blocks 不残留（长驻进程不跨模板污染）——实际: ' . substr($out, 0, 240));
        $this->assertTrue(strpos($out, 'TPLFILE[outer_sentinel]') !== false,
            'P0-8 异常后 __zpte_fragment_tpl_file 恢复入口值——实际: ' . substr($out, 0, 240));
        $this->assertTrue(strpos($out, 'SKIP[CLEAN]') !== false,
            'P0-8 异常后 __zpte_skip_postprocess_fragment_cache 不残留——实际: ' . substr($out, 0, 240));

        // 8.2 成功路径回归：片段缓存正常消费、标识恢复
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "A<!--{cache key=\"g2\" time=\"60\"}-->B<!--{/cache}-->";'
            . '$GLOBALS["__zpte_fragment_tpl_file"] = "outer_sentinel";'
            . 'Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/", "g2.htm");'
            . 'echo "BLOCKS[" . (isset($GLOBALS["__fragment_cache_blocks"]) ? "RESIDUAL" : "CLEAN") . "]";'
            . 'echo "TPLFILE[" . (isset($GLOBALS["__zpte_fragment_tpl_file"]) ? $GLOBALS["__zpte_fragment_tpl_file"] : "UNSET") . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'BLOCKS[CLEAN]') !== false && strpos($out, 'TPLFILE[outer_sentinel]') !== false,
            'P0-8 成功路径全局状态同样清理（回归）——实际: ' . substr($out, 0, 240));
    }

    // ─────────────────────────────────────────────
    // P0-9：嵌套 parse() 保存/恢复编译期静态状态
    // ─────────────────────────────────────────────
    private function testNestedParseCompileState()
    {
        $baseDir = dirname(__DIR__);

        // 9.1 片段缓存递归 parse 后，外层循环仍用外层前缀（编译单元隔离）
        $body = 'require_once ' . var_export($baseDir . '/plugins/fragment-cache.php', true) . ";\n"
            . self::siteConfCode()
            . '$tpl = "<!--{loop \$a as \$x}-->A<!--{/loop}--><!--{cache key=\"n1\" time=\"60\"}--><!--{loop \$b as \$y}-->B<!--{/loop}--><!--{/cache}--><!--{loop \$c as \$z}-->C<!--{/loop}-->";'
            . '$compiled = Zandy_Template::parse($tpl, $zpte_root . "/tpl/", $zpte_root . "/cache/", "n.htm");'
            . 'preg_match_all("/__zpte_loop_stack_([0-9a-f]{8})_\\d+__/", $compiled, $m);'
            . '$prefixes = array_values(array_unique($m[1]));'
            . 'echo "NPREFIX[" . count($prefixes) . "]";'
            . '$outer = substr(md5($tpl), 0, 8);'
            . 'echo "OUTER[" . (in_array($outer, $prefixes, true) ? "PRESENT" : "MISSING") . "]";';
        $out = self::runSnippet($body);
        $this->assertTrue(strpos($out, 'NPREFIX[2]') !== false,
            'P0-9 嵌套 parse 后产物含两个编译单元前缀（父子隔离）——实际: ' . substr($out, 0, 240));
        $this->assertTrue(strpos($out, 'OUTER[PRESENT]') !== false,
            'P0-9 外层循环变量使用外层模板前缀（不被子模板覆盖）——实际: ' . substr($out, 0, 240));

        // 9.2 parse 返回后 compileSeq/compileSeqPrefix 恢复入口值（反射直读）
        $rp = new ReflectionProperty('Zandy_Template', 'compileSeqPrefix');
        $rs = new ReflectionProperty('Zandy_Template', 'compileSeq');
        if (PHP_VERSION_ID < 80100) {
            // PHP 8.1 起反射属性默认可访问，setAccessible 在 8.5+ 已弃用
            $rp->setAccessible(true);
            $rs->setAccessible(true);
        }
        // 静态属性统一两参形态（null 对象 + 值）：5.6-8.6 全版本可用
        //（8.6 起单参形态反而弃用）
        $rp->setValue(null, 'sentinelprefix');
        $rs->setValue(null, 42);
        Zandy_Template::parse('X{$a}Y');
        $this->assertTrue($rp->getValue(null) === 'sentinelprefix', 'P0-9 parse 返回后 compileSeqPrefix 恢复入口值');
        $this->assertTrue($rs->getValue(null) === 42, 'P0-9 parse 返回后 compileSeq 恢复入口值');
    }

    /** 递归清理临时目录（A5 公共基建：委托 TestKit::cleanupRoots） */
    private function cleanup()
    {
        TestKit::cleanupRoots();
    }

    public function run()
    {
        echo "== P0-1 outHTML/outEval tplBaseDir 边界 ==\n";
        $this->testOutHtmlOutEvalBaseBoundary();
        echo "\n== P0-2 seo 沙箱审计 + isCachePathSafe public ==\n";
        $this->testSeoSandboxAudit();
        echo "\n== P0-3 插件正则不得穿透 literal ==\n";
        $this->testLiteralProtection();
        echo "\n== P0-4 HTTP_HOST 磁盘放大 ==\n";
        $this->testHostDiskAmplification();
        echo "\n== P0-5 配置 fail-open ==\n";
        $this->testConfigFailOpen();
        echo "\n== P0-6 片段缓存运行时 ob try/finally ==\n";
        $this->testFragmentObFinally();
        echo "\n== P0-7 validator 只执行一次 ==\n";
        $this->testValidatorRunsOnce();
        echo "\n== P0-8 parse() 全局状态异常清理 ==\n";
        $this->testParseGlobalsCleanup();
        echo "\n== P0-9 嵌套 parse() 编译状态保存/恢复 ==\n";
        $this->testNestedParseCompileState();

        $this->cleanup();
        return $this->summary('架构 P0 测试');
    }
}

$test = new ArchitectureP0Test();
$ok = $test->run();
exit($ok ? 0 : 1);
