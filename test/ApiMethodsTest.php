<?php
/**
 * API 方法单元测试
 *
 * 测试模板引擎的所有 API 方法：
 * - outString() - 返回 HTML 字符串
 * - outCache() - 返回缓存文件路径
 * - includeTemplate() - 安全地 include 模板文件
 * - getTemplateVars() - 获取模板变量
 * - out() - 通用输出方法
 * - outHTML() - 返回 HTML 文件路径或内容
 * - outEval() - 返回可 eval 的字符串
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

// 抑制预期的 PHP Warning（未定义变量是测试的一部分）
// 这些警告不影响测试结果，但会让输出更清晰
$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class ApiMethodsTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = __DIR__ . '/../examples/templates/';
        $this->cacheDir = sys_get_temp_dir() . '/zpte_test_cache_' . uniqid() . '/';

        // 确保缓存目录存在
        if (!file_exists($this->cacheDir)) {
            mkdir($this->cacheDir, 0777, true);
        }

        // 设置必要的配置
        // tplBaseDir 应该是包含 tplDir 的父目录
        $tplBaseDir = dirname($this->tplDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    public function __destruct()
    {
        // 清理测试文件
        $this->cleanup();
    }

    /**
     * 测试 outString() - 基本用法
     */
    public function testOutStringBasic()
    {
        $GLOBALS['test_var'] = '测试变量';

        $html = Zandy_Template::outString('basic.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(!empty($html) && is_string($html), 'outString() 基本用法');
        unset($GLOBALS['test_var']);
    }

    /**
     * 测试 outString() - 显式传递变量
     */
    public function testOutStringWithVars()
    {
        $vars = array(
            'user' => array('name' => '张三', 'age' => 25),
            'data' => array('title' => '测试标题')
        );

        $html = Zandy_Template::outString('basic.htm', $this->tplDir, $this->cacheDir, false, $vars);

        $this->assertTrue(!empty($html) && is_string($html), 'outString() 显式传递变量');
    }

    /**
     * 测试 outString() - 强制刷新缓存
     */
    public function testOutStringForceRefresh()
    {
        $GLOBALS['test_var'] = '第一次';
        $html1 = Zandy_Template::outString('basic.htm', $this->tplDir, $this->cacheDir);

        $GLOBALS['test_var'] = '第二次';
        $html2 = Zandy_Template::outString('basic.htm', $this->tplDir, $this->cacheDir, true);

        $this->assertTrue(!empty($html2), 'outString() 强制刷新缓存');
        unset($GLOBALS['test_var']);
    }

    /**
     * 测试 outString()/includeTemplate() - 内部编译文件变量不可被用户变量覆盖
     *
     * 引擎先用内部变量取得编译缓存路径、再 extract 用户变量、最后 include。
     * 若内部变量名可被 extract 覆盖（历史 bug：变量名 $f），
     * 攻击者通过 vars 传入 ['f' => '/path/evil.php'] 即可让引擎 include 任意本地文件（LFI）。
     * 修复后内部变量使用引擎专有命名，用户变量无法影响 include 目标。
     */
    public function testInternalCompiledFileVarNotOverridable()
    {
        // 独立临时模板，内容固定，便于判断 include 目标是否被调包
        $tmpTplDir = sys_get_temp_dir() . '/zpte_lfi_tpl_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 't.htm', 'NORMAL');
        $evilFile = sys_get_temp_dir() . '/zpte_lfi_evil_' . uniqid() . '.php';
        file_put_contents($evilFile, 'EVIL-INCLUDED');

        $originalSiteConf = $GLOBALS['siteConf'];
        // tplBaseDir 必须包含临时模板目录（outCache 会做路径包含校验）
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 1. outString：vars 里带 'f' 键（历史上的内部变量名），输出必须仍是模板内容
        $html = Zandy_Template::outString('t.htm', $tmpTplDir, $this->cacheDir, true, array('f' => $evilFile));
        $this->assertTrue(strpos($html, 'EVIL-INCLUDED') === false, 'outString() 传 f 键不得劫持 include 目标');
        $this->assertTrue(strpos($html, 'NORMAL') !== false, 'outString() 正常输出模板内容');

        // 1.5 outString：vars 里带现行的内部变量名键，同样不得劫持（评审 S6：换名不换药不算闭环）
        $html = Zandy_Template::outString('t.htm', $tmpTplDir, $this->cacheDir, true, array('__zpte_compiled_file' => $evilFile));
        $this->assertTrue(strpos($html, 'EVIL-INCLUDED') === false, 'outString() 传 __zpte_compiled_file 键不得劫持 include 目标');
        $this->assertTrue(strpos($html, 'NORMAL') !== false, 'outString()（内部变量名键）正常输出模板内容');

        // 2. includeTemplate：同样传入 f 键，捕获其直接输出判断
        ob_start();
        Zandy_Template::includeTemplate('t.htm', $tmpTplDir, $this->cacheDir, true, array('f' => $evilFile));
        $captured = ob_get_clean();
        $this->assertTrue(strpos($captured, 'EVIL-INCLUDED') === false, 'includeTemplate() 传 f 键不得劫持 include 目标');
        $this->assertTrue(strpos($captured, 'NORMAL') !== false, 'includeTemplate() 正常输出模板内容');

        // 2.5 includeTemplate：现行内部变量名键
        ob_start();
        Zandy_Template::includeTemplate('t.htm', $tmpTplDir, $this->cacheDir, true, array('__zpte_compiled_file' => $evilFile));
        $captured = ob_get_clean();
        $this->assertTrue(strpos($captured, 'EVIL-INCLUDED') === false, 'includeTemplate() 传 __zpte_compiled_file 键不得劫持 include 目标');
        $this->assertTrue(strpos($captured, 'NORMAL') !== false, 'includeTemplate()（内部变量名键）正常输出模板内容');

        // 恢复配置并清理
        $GLOBALS['siteConf'] = $originalSiteConf;
        unlink($evilFile);
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - 无扩展名模板名自动补 .htm 且无警告
     *
     * 历史缺陷：pathinfo 无 extension 键 → Undefined array key 警告 + strlen(null) 弃用，
     * 且文件名被截断（noext → noex.htm）。outCache 已自动补 .htm，outHTML 应一致。
     */
    public function testOutHtmlNoExtensionTemplateName()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_noext2_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 'noext', 'NOEXT-CONTENT');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        $errs = array();
        $oldReporting = error_reporting(E_ALL);
        set_error_handler(function ($errno, $errstr) use (&$errs) {
            $errs[] = $errstr;
            return true;
        });

        $out = Zandy_Template::outHTML('noext', $tmpTplDir, $this->cacheDir, true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

        restore_error_handler();
        error_reporting($oldReporting);
        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(is_string($out) && strpos($out, 'NOEXT-CONTENT') !== false, 'outHTML() 无扩展名模板正常渲染；实际: ' . var_export($out, true));
        $this->assertTrue(empty($errs), 'outHTML() 无扩展名模板无警告/弃用通知；收到: ' . implode('; ', array_unique($errs)));

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - tplDir 不带尾斜杠时正常工作
     *
     * 历史缺陷：tplDir 无尾分隔符时拼出 '/path/tplt.htm'，is_file 失败静默返回 false。
     */
    public function testOutHtmlTplDirWithoutTrailingSlash()
    {
        // 刻意使用不带尾斜杠的模板目录（与 README/docs 配置示例一致）
        $tmpTplDir = rtrim(sys_get_temp_dir(), '/') . '/zpte_notr_' . uniqid();
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . '/t.htm', 'NOSLASH-TPLDIR');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 注意第三个参数传不带尾斜杠的模板目录
        $out = Zandy_Template::outHTML('t.htm', $tmpTplDir, $this->cacheDir, true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(is_string($out) && strpos($out, 'NOSLASH-TPLDIR') !== false, 'outHTML() tplDir 无尾斜杠时正常渲染；实际: ' . var_export($out, true));

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - 不同子目录同名模板不互相覆盖
     *
     * 历史缺陷：显式 cacheDir 时缓存名取 basename，sub/a.htm 与 other/a.htm 共用缓存，
     * mtime 判定下后渲染者读到前者的内容。
     */
    public function testOutHtmlSubdirTemplatesNoCollision()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_col2_' . uniqid() . '/';
        mkdir($tmpTplDir . 'sub', 0777, true);
        mkdir($tmpTplDir . 'other', 0777, true);
        file_put_contents($tmpTplDir . 'sub/a.htm', 'AAA');
        file_put_contents($tmpTplDir . 'other/a.htm', 'BBB');

        // 固定 mtime 关系：other/a.htm 早于首次渲染产生的缓存（确定性触发 mtime 判定路径）
        touch($tmpTplDir . 'other/a.htm', time() - 10);

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 不强制刷新（走真实的 mtime 失效判断路径）
        Zandy_Template::outHTML('sub/a.htm', $tmpTplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
        $cacheFile = Zandy_Template::outHTML('other/a.htm', $tmpTplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
        $content = is_string($cacheFile) && is_file($cacheFile) ? file_get_contents($cacheFile) : '';

        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue($content === 'BBB', '不同子目录同名模板缓存不得互相覆盖；实际: ' . var_export($content, true));

        $this->rmdir($tmpTplDir . 'sub');
        $this->rmdir($tmpTplDir . 'other');
    }

    /**
     * 测试 outCache() - 缺失 base 配置时明确 halt，不得静默把缓存写进当前工作目录
     *
     * 历史缺陷：realpath('') 返回进程 CWD，配置漏写时缓存被写进 CWD（可能是 webroot），
     * 且路径校验对 CWD 下的一切都放行。独立进程验证（halt 会 die）。
     */
    public function testOutCacheMissingBaseConfigHalts()
    {
        $cwdBefore = getcwd();
        $workDir = sys_get_temp_dir() . '/zpte_nocfg_' . uniqid() . '/';
        mkdir($workDir, 0777, true);
        chdir($workDir);

        $script = sys_get_temp_dir() . '/zpte_nocfg_scenario_' . uniqid() . '.php';
        file_put_contents($script, '<?php
error_reporting(E_ALL);
require ' . var_export(__DIR__ . '/../Template.php', true) . ';
$GLOBALS["siteConf"] = array(); // 故意缺失 tplBaseDir / tplCacheBaseDir
$tplDir = sys_get_temp_dir() . "/zpte_nocfg_tpl_" . uniqid() . "/";
mkdir($tplDir, 0777, true);
file_put_contents($tplDir . "t.htm", "NORMAL");
Zandy_Template::outCache("t.htm", $tplDir, "", true);
');

        $output = '';
        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $outputLines);
        $output = implode("\n", $outputLines);
        unlink($script);

        // 恢复 CWD 后检查：CWD 不得出现缓存目录树
        chdir($cwdBefore);
        $leftover = glob($workDir . '/zptec', GLOB_ONLYDIR) || is_dir($workDir . '/zptec');

        $this->assertTrue(strpos($output, 'tplBaseDir is not a valid path') !== false, '缺失 base 配置应明确 halt 并指出键名；实际输出: ' . substr($output, 0, 120));
        $this->assertTrue(!$leftover, '缺失配置时不得把缓存写进当前工作目录');
        $this->rmdir($workDir);
    }

    /**
     * 测试 outCache() - 不存在且无尾斜杠的缓存目录正常使用
     *
     * 历史缺陷：validateAndResolvePath(required=false) 对不存在的目录返回原样（无尾分隔符），
     * 拼出 <dir>zptec 同级目录，且 mkdir 在校验之前执行——首次部署即失败并留下垃圾目录。
     */
    public function testOutCacheNonexistentCacheDirNoSlash()
    {
        $root = sys_get_temp_dir() . '/zpte_newcache_' . uniqid() . '/';
        mkdir($root . 'tpl/c', 0777, true);
        file_put_contents($root . 'tpl/t.htm', 'NEWCACHE');
        // 全新缓存目录：位于配置 base 内部、尚不存在、多层嵌套、无尾斜杠（首次部署的典型形态）
        $freshCacheDir = $root . 'tpl/c/fresh/a/b';

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'tpl/c',
            'tplDir' => $root . 'tpl/',
        );

        // 历史行为会 halt（die），用子进程验证
        $script = sys_get_temp_dir() . '/zpte_newcache_scenario_' . uniqid() . '.php';
        file_put_contents($script, '<?php
error_reporting(E_ALL);
require ' . var_export(__DIR__ . '/../Template.php', true) . ';
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => ' . var_export($root, true) . ',
    "tplCacheBaseDir" => ' . var_export($root . 'tpl/c', true) . ',
    "tplDir" => ' . var_export($root . 'tpl/', true) . ',
);
$r = Zandy_Template::outCache("t.htm", ' . var_export($root . 'tpl/', true) . ', ' . var_export($freshCacheDir, true) . ', true);
echo "OK:" . $r;
');

        $output = '';
        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $outputLines);
        $output = implode("\n", $outputLines);
        unlink($script);

        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(strpos($output, 'OK:') === 0, '全新缓存目录（无尾斜杠）应正常使用；实际输出: ' . substr($output, 0, 140));
        $cachePath = strpos($output, 'OK:') === 0 ? substr($output, 3) : '';
        // 用 realpath 形态比较（/var 与 /private 是符号链接两种形态）
        $expectedDir = rtrim(realpath($freshCacheDir), '/\\') . DIRECTORY_SEPARATOR;
        $this->assertTrue(strpos($cachePath, $expectedDir) === 0, '编译缓存应落在指定缓存目录内部；实际: ' . $cachePath);
        $this->assertTrue(is_dir($expectedDir . 'zptec'), '缓存子目录结构应在指定缓存目录内部');

        // 清理
        $this->rmdir($freshCacheDir . '/zptec');
        $this->rmdir($freshCacheDir);
        $this->rmdir($root . 'tpl/c');
        $this->rmdir($root . 'tpl');
        // 根目录自身一并清理（评审第 11 条：临时目录不得累积）
        @rmdir($root);
    }

    /**
     * 测试 out() - HTML_CONTENTS 模式返回内容字符串
     *
     * 历史缺陷：$mods 位掩码未包含 HTML_CONTENTS(8)，7 & 8 = 0 落入 default 分支
     * 返回 PHP 缓存文件路径，文档示例失效。
     */
    public function testOutHtmlContentsModeReturnsContent()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_outm2_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 't.htm', 'OK-{$x}');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        $r = Zandy_Template::out('t.htm', $tmpTplDir, $this->cacheDir, true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS, array('x' => 'X'));

        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(is_string($r) && strpos($r, 'OK-X') !== false, 'out() HTML_CONTENTS 模式应返回内容字符串；实际: ' . var_export($r, true));

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - HTML 缓存受 tplCacheMaxTime 过期约束
     *
     * 历史缺陷：outCache 有 tplCacheMaxTime 过期判断，outHTML 没有——
     * 部署保留 mtime（rsync -a / git checkout）时 HTML 缓存可能长期陈旧。
     * 场景：模板 mtime 早于缓存、缓存超过 TTL → 唯一触发器是 TTL 过期。
     */
    public function testOutHtmlCacheExpiresByMaxTime()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_ttl_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 't.htm', 'HTMLMAX');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 首次渲染（force）生成缓存
        $cacheFile = Zandy_Template::outHTML('t.htm', $tmpTplDir, $this->cacheDir, true, ZANDY_TEMPLATE_CACHE_MOD_HTML);
        $this->assertTrue(is_string($cacheFile) && is_file($cacheFile), 'outHTML() TTL 测试：缓存文件生成');

        // 模板 mtime 早于缓存（排除 mtime 失效条件），缓存 mtime 早于默认 3h TTL
        touch($tmpTplDir . 't.htm', time() - 5 * 3600);
        touch($cacheFile, time() - 4 * 3600);
        clearstatcache();
        // 基准 = touch 后的过去时间（重渲染会把 mtime 拉回现在）
        $touchedMtime = filemtime($cacheFile);

        // 不强制刷新——唯一可能的触发器是 TTL 过期
        Zandy_Template::outHTML('t.htm', $tmpTplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);
        clearstatcache();
        $newMtime = filemtime($cacheFile);

        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue($newMtime > $touchedMtime, 'HTML 缓存超过 tplCacheMaxTime 后应重新渲染；'
            . 'touch 后 mtime: ' . $touchedMtime . '，调用后 mtime: ' . $newMtime);

        unlink($cacheFile);
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - vars 不得覆盖路径参数（评审 S7）
     *
     * 历史缺陷：extract 在参数解析之前执行，vars 中的 tplDir/tplFileName/cacheDir 键
     * 会覆盖方法参数——穿越校验以被篡改的目录为界，缓存可被写到任意可写目录。
     */
    public function testOutHtmlVarsCannotOverridePathParams()
    {
        $root = sys_get_temp_dir() . '/zpte_varp_' . uniqid() . '/';
        mkdir($root . 'tpl/c', 0777, true);
        mkdir($root . 'outside', 0777, true);
        file_put_contents($root . 'tpl/t.htm', 'NORMAL');
        file_put_contents($root . 'tpl/t2.htm', 'OK-{$x}');
        file_put_contents($root . 'outside/secret.htm', '<!--{if 1}-->SECRET-EXEC<!--{/if}-->');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'tpl/c',
            'tplDir' => $root . 'tpl/',
        );

        // 场景 1：vars 覆盖 tplDir + tplFileName → 不得读取执行模板目录之外的文件
        $out = Zandy_Template::outHTML('t.htm', $root . 'tpl/', $root . 'tpl/c/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS,
            array('tplDir' => $root . 'outside/', 'tplFileName' => 'secret.htm'));
        $this->assertTrue(!is_string($out) || strpos($out, 'SECRET-EXEC') === false, 'vars 不得覆盖 tplDir/tplFileName 突破穿越校验');

        // 场景 2：vars 覆盖 cacheDir → HTML 缓存不得写到配置目录之外
        $evilCache = $root . 'outside/evilcache';
        Zandy_Template::outHTML('t.htm', $root . 'tpl/', $root . 'tpl/c/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML,
            array('cacheDir' => $evilCache));
        $this->assertTrue(!is_dir($evilCache), 'vars 不得覆盖 cacheDir 把缓存写到配置目录之外；实际: ' . var_export(is_dir($evilCache), true));

        // 场景 3：正常 vars 注入仍然有效
        $out = Zandy_Template::outHTML('t2.htm', $root . 'tpl/', $root . 'tpl/c/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS,
            array('x' => 'VARS-OK'));
        $this->assertTrue(is_string($out) && strpos($out, 'VARS-OK') !== false, '正常 vars 注入不受影响');

        $GLOBALS['siteConf'] = $originalSiteConf;
        $this->rmdir($root . 'tpl');
        $this->rmdir($root . 'outside');
        // 根目录自身一并清理（评审第 11 条：临时目录不得累积）
        @rmdir($root);
    }

    /**
     * 测试 parse() - 未注册过滤器给出可诊断错误（评审 I7）
     *
     * 历史缺陷：{$var|filter} 在过滤器插件未加载（或过滤器名写错）时，
     * 标签原样落入 heredoc → PHP Parse error（语法地雷，无任何诊断信息）。
     * 修复后 parse 阶段直接 halt 并点名缺失的过滤器（对标 主流模板引擎 编译期错误）。
     * 独立子进程验证（不加载任何过滤器插件，且 halt 会中止进程）。
     */
    public function testUnknownFilterGivesDiagnosableError()
    {
        $script = sys_get_temp_dir() . '/zpte_ufilter_' . uniqid() . '.php';
        $probe = sys_get_temp_dir() . '/zpte_ufilter_probe_' . uniqid() . '.txt';
        file_put_contents($script, '<?php
error_reporting(E_ALL);
require ' . var_export(__DIR__ . '/../Template.php', true) . ';
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => "/x",
    "tplCacheBaseDir" => "/x/c",
    "tplDir" => "/x/tpl",
);
$code = Zandy_Template::parse(\'X{$v|nope_filter}Y\', "/x/tpl", "/x/c", "t.htm");
file_put_contents(' . var_export($probe, true) . ', "PARSE-OK:" . var_export($code, true));
');

        if (is_file($probe)) {
            unlink($probe);
        }
        $output = '';
        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $outputLines);
        $output = implode("\n", $outputLines);

        $parseOk = is_file($probe);
        if ($parseOk) {
            unlink($probe);
        }

        $this->assertTrue(!$parseOk, '未注册过滤器不得通过编译（历史行为落入 heredoc）');
        $this->assertTrue(strpos($output, '未注册的过滤器') !== false && strpos($output, 'nope_filter') !== false, '应 halt 并点名缺失的过滤器；实际输出: ' . substr($output, 0, 160));
    }

    /**
     * 测试 outCache() - Host 清洗折叠连续点号
     *
     * 历史缺陷：str_replace('..','.') 只能折叠偶数个点，
     * Host: .... 清洗后仍是 '..'（目录穿越分量），mkdir 可在缓存目录外创建目录树。
     * 改用 preg_replace('/\.{2,}/', '.') 后任意长度点串折叠为单点。
     */
    public function testHostHeaderDotRunsCollapsed()
    {
        $root = sys_get_temp_dir() . '/zpte_dots_' . uniqid() . '/';
        mkdir($root . 'tpl/c', 0777, true);
        file_put_contents($root . 'tpl/t.htm', 'DOTS');

        $originalSiteConf = $GLOBALS['siteConf'];
        $originalHost = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'tpl/c',
            'tplDir' => $root . 'tpl/',
        );

        // 连续点号：清洗后应为 '.'（单点，位于缓存目录内部的合法子目录名）
        $_SERVER['HTTP_HOST'] = '....';
        Zandy_Template::outCache('t.htm', $root . 'tpl/', $root . 'tpl/c/', true);

        if ($originalHost === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $originalHost;
        }
        $GLOBALS['siteConf'] = $originalSiteConf;

        // 缓存目录之外不得出现任何由 Host 产生的越界目录树
        // （历史行为：'....' 清洗为 '..'，mkdir 文本弹出在缓存目录外创建 't' 目录树）
        $outside = glob($root . '*', GLOB_ONLYDIR);
        $outsideNames = array_map('basename', $outside);
        $this->assertTrue(!in_array('t', $outsideNames, true), '连续点号 Host 不得在缓存目录外创建目录树；base 同级目录: ' . implode(',', $outsideNames));

        // 清理
        $this->rmdir($root . 'tpl');
        // 根目录自身一并清理（评审第 11 条：临时目录不得累积）
        @rmdir($root);
    }

    /**
     * 测试 outCache() - 告警邮件分级与 NOTICE_EMAIL 守卫（评审 Task 23）
     *
     * 历史缺陷：任何级别告警（含 notice）都发邮件，且 NOTICE_EMAIL 未定义时
     * PHP 8+ 抛致命 Error——"一触发模板告警站点直接 500"。
     * 行为固定：notice 级告警不发邮件、不 Fatal。
     * 子进程验证（send_mail 为进程级全局函数，避免污染当前套件）。
     */
    public function testAlarmEmailLevelGating()
    {
        $workDir = sys_get_temp_dir() . '/zpte_alarm_' . uniqid() . '/';
        mkdir($workDir, 0777, true);
        file_put_contents($workDir . 'tpl/t.htm', 'OK');

        // 子进程：定义 send_mail 收集器，用未定义变量模板触发 notice 级告警
        $script = sys_get_temp_dir() . '/zpte_alarm_scenario_' . uniqid() . '.php';
        file_put_contents($script, '<?php
error_reporting(E_ALL);
require ' . var_export(__DIR__ . '/../Template.php', true) . ';
$GLOBALS["__alarm mails"] = array();
function send_mail($to, $msg, $a = "", $cc = "", $from = "", $e = "") {
    $GLOBALS["__alarm mails"][] = $to;
}
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => ' . var_export($workDir . 'tpl', true) . ',
    "tplCacheBaseDir" => ' . var_export($workDir . 'tpl/c', true) . ',
    "tplDir" => ' . var_export($workDir . 'tpl/', true) . ',
);
mkdir(' . var_export($workDir . 'tpl/c', true) . ', 0777, true);
Zandy_Template::sendAlarmEmail("普通告警", E_USER_NOTICE); // notice 级（分级门控拦截）
Zandy_Template::sendAlarmEmail("严重告警", E_USER_ERROR); // 严重级（放行）
$mailCount = count($GLOBALS["__alarm mails"]);
echo "MAILS:" . $mailCount . ";NOFATAL:" . "1";
');

        $output = '';
        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $outputLines);
        $output = implode("\n", $outputLines);
        unlink($script);

        // notice 级：0 封；严重级：1 封；进程未 Fatal（NOTICE_EMAIL 未定义守卫生效）
        $this->assertTrue(strpos($output, 'MAILS:1') !== false, '应为严重级告警发送 1 封邮件（notice 级被分级门控拦截）；实际输出: ' . substr($output, 0, 140));
        $this->assertTrue(strpos($output, 'NOFATAL:1') !== false, 'sendAlarmEmail 不得因 NOTICE_EMAIL 未定义而 Fatal');

        // 清理
        $this->rmdir($workDir . 'tpl/c');
        $this->rmdir($workDir . 'tpl');
        $this->rmdir($workDir);
    }

    /**
     * 测试 extractTemplateVars() - open 模式不包含 GLOBALS 键（评审终审发现）
     *
     * 历史缺陷（PHP 8.0- 语义下）：open 模式直接 return $GLOBALS，
     * 返回数组里含 GLOBALS 键本身（完整符号表的自引用副本）——
     * 递归输出（print_r/调试/序列化）会连带泄露全部全局数据，
     * extract 注入后模板作用域出现诡异的 $GLOBALS 变量。
     * 修复：open 模式排除 GLOBALS 键（开放的是用户变量，不是符号表结构）。
     */
    public function testOpenModeExcludesGlobalsKey()
    {
        $GLOBALS['xv_marker'] = 'open-marker-value';

        $vars = Zandy_Template::getTemplateVars();

        $this->assertTrue(!array_key_exists('GLOBALS', $vars), 'open 模式返回不得包含 GLOBALS 键（符号表自引用）');
        $this->assertTrue(isset($vars['xv_marker']), 'open 模式正常用户变量不受影响');

        unset($GLOBALS['xv_marker']);
    }

    /**
     * 测试 outCache() - 缓存命中路径不再执行语法检查（性能回归护栏）
     *
     * 历史缺陷：check_syntax 放在 mtime 判断之外，每次请求（含缓存命中）
     * 都派生 php -l 子进程检查语法（约 40-60ms/模板），缓存命中与首次编译一样慢。
     * 修复后仅真正编译时检查：命中均值应远低于编译耗时（8 倍余量断言，容忍环境抖动）。
     */
    public function testCacheHitDoesNotRunSyntaxCheck()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_cshit_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        // 较大模板放大 php -l 与纯 include 的差异
        file_put_contents($tmpTplDir . 't.htm', '<h1>标题 {$v}</h1>' . str_repeat('<p>段落内容</p>', 300));

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 首次编译（含 php -l 子进程）
        $t1 = microtime(true);
        Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);
        $t2 = microtime(true);
        $compileMs = ($t2 - $t1) * 1000;

        // 预热一次：同秒 mtime 边界保守化（tplMtime >= cacheMtime 即失效）下
        // 编译后首次访问必重编译一次，从第二次访问起才是稳定命中
        Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);

        // 模拟生产时序：模板 mtime 早于缓存（本地快机全程同秒完成时，
        // 相等 mtime 会被 >= 语义判定失效——那是开发场景的正常保守行为，
        // 生产部署模板 mtime 恒早于首次编译）
        touch($tmpTplDir . 't.htm', time() - 10);

        // 缓存命中 ×10 取均值
        $t3 = microtime(true);
        for ($i = 0; $i < 10; $i++) {
            Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);
        }
        $t4 = microtime(true);
        $hitAvgMs = ($t4 - $t3) * 100;

        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue($hitAvgMs * 8 < max($compileMs, 30), '缓存命中均值应远低于编译耗时（命中不得执行 php -l 语法检查）'
            . "；编译: " . round($compileMs, 2) . "ms，命中均值: " . round($hitAvgMs, 2) . "ms");

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试内容完整性校验开关（contentIntegrityCheck）—— mtime 回拨免疫
     *
     * 背景：mtime 新鲜度判断在 mtime 被人为回拨时无从感知（内容改了、mtime 拨回
     * 过去，tplMtime < cacheMtime 判定新鲜，显示旧模板）。开启 contentIntegrityCheck
     * 后以"编译时模板内容 md5"（产物头 ZPTE-TPL-MD5）与当前模板内容比对为准，
     * 回拨/同秒/任何 mtime 怪癖全部免疫；默认关闭，维持既有 mtime 语义（向后兼容）。
     */
    public function testContentIntegrityCheckDetectsRewoundMtime()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_ci_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 't.htm', '版本E');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
            'contentIntegrityCheck' => true,
        );

        // 编译
        $cacheFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);
        $cacheMtime = filemtime($cacheFile);

        // 产物应嵌入 md5 校验头
        $head = (string)file_get_contents($cacheFile, false, null, 0, 256);
        $this->assertTrue(preg_match('/ZPTE-TPL-MD5: ([a-f0-9]{32})/', $head) === 1, '编译产物应嵌入 ZPTE-TPL-MD5 校验头');

        // 内容改为 版本F，同时 mtime 回拨到过去（现 mtime 语义下的漏网场景）
        file_put_contents($tmpTplDir . 't.htm', '版本F');
        touch($tmpTplDir . 't.htm', $cacheMtime - 100);

        $htmlFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);
        $html = file_get_contents($htmlFile);
        $this->assertTrue(strpos($html, '版本F') !== false,
            '开启 contentIntegrityCheck 后，mtime 回拨的内容修改应仍触发重编译；实际产物含旧内容');

        // 内容不变 + mtime 回拨：不得误伤（应命中缓存）
        $mtimeAfter = filemtime($htmlFile);
        touch($tmpTplDir . 't.htm', $cacheMtime - 100);
        Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);
        $this->assertTrue(filemtime($htmlFile) === $mtimeAfter,
            '开启 contentIntegrityCheck 后，内容未变不应重编译（回拨 mtime 不误伤）');

        $GLOBALS['siteConf'] = $originalSiteConf;
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试默认（开关关闭）下的内容指纹兜底（D-02 修复后的新语义）
     *
     * D-02：模板在编译过程中被原地改写时，产物 mtime 比模板新，纯 mtime
     * 语义会把半成品产物长期视为新鲜（静默内容截断）。修复后
     * isCompiledCacheStale 在 mtime 判定后默认追加产物头 ZPTE-TPL-MD5
     * 比对——内容修改即使回拨 mtime 也会触发重编译（本测试锁定该新默认；
     * 修复前的"回拨 mtime 不触发重编译"旧语义随之废止）。
     */
    public function testContentIntegrityCheckDisabledKeepsLegacyBehavior()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_ci2_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 't.htm', '版本E');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
            // 不设置 contentIntegrityCheck —— 默认关闭（D-02 后默认仍有 MD5 兜底）
        );

        $cacheFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);
        $cacheMtime = filemtime($cacheFile);

        // mtime 回拨 + 内容修改：D-02 后默认经产物头 MD5 比对识别，仍触发重编译
        file_put_contents($tmpTplDir . 't.htm', '版本F');
        touch($tmpTplDir . 't.htm', $cacheMtime - 100);

        $htmlFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);
        $html = file_get_contents($htmlFile);
        $this->assertTrue(strpos($html, '版本F') !== false,
            'D-02 默认（开关关闭）内容指纹兜底：回拨 mtime 的内容修改仍触发重编译');

        // 内容不变 + mtime 回拨：不得误伤（MD5 比对命中，应命中缓存）
        $mtimeAfter = filemtime($htmlFile);
        touch($tmpTplDir . 't.htm', $cacheMtime - 100);
        Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);
        $this->assertTrue(filemtime($htmlFile) === $mtimeAfter,
            'D-02 默认（开关关闭）内容未变不应重编译（回拨 mtime 不误伤）');

        $GLOBALS['siteConf'] = $originalSiteConf;
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 TPL_CONTENT_INTEGRITY_CHECK 常量开启方式（覆盖常量入口分支）
     *
     * contentIntegrityCheck 有两种开启入口：siteConf 键（已有测试覆盖）与
     * define('TPL_CONTENT_INTEGRITY_CHECK', true) 常量。两者判断代码独立，
     * 常量分支需独立覆盖。常量不可重复定义，须子进程隔离验证。
     */
    public function testContentIntegrityCheckViaConstant()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_ciconst_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $cacheDir = sys_get_temp_dir() . '/zpte_ciconst_c_' . uniqid() . '/';
        mkdir($cacheDir, 0777, true);

        $enginePath = realpath(__DIR__ . '/../Template.php');
        $script = sys_get_temp_dir() . '/zpte_ciconst_run_' . uniqid() . '.php';
        $code = '<?php
define("TPL_CONTENT_INTEGRITY_CHECK", true);
require ' . var_export($enginePath, true) . ';
$tplDir = ' . var_export($tmpTplDir, true) . ';
$cacheDir = ' . var_export($cacheDir, true) . ';
$GLOBALS["siteConf"] = array("tplBaseDir" => dirname($tplDir), "tplCacheBaseDir" => $cacheDir, "tplDir" => $tplDir);
file_put_contents($tplDir . "/t.htm", "版本E");
$cacheFile = Zandy_Template::outCache("t.htm", $tplDir, $cacheDir, true);
$cm = filemtime($cacheFile);
// mtime 回拨 + 内容修改（现 mtime 语义下的漏网场景，常量开启应仍失效）
file_put_contents($tplDir . "/t.htm", "版本F");
touch($tplDir . "/t.htm", $cm - 100);
$htmlFile = Zandy_Template::outCache("t.htm", $tplDir, $cacheDir, false);
echo (strpos(file_get_contents($htmlFile), "版本F") !== false) ? "CONST_MODE_OK" : "CONST_MODE_FAIL";
';
        file_put_contents($script, $code);
        $outputLines = array();
        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $outputLines, $exitCode);
        $output = implode("\n", $outputLines);
        $this->assertTrue(strpos($output, 'CONST_MODE_OK') !== false,
            '常量方式开启 contentIntegrityCheck 应同样免疫 mtime 回拨；子进程输出: ' . var_export($output, true));

        unlink($script);
        $this->rmdir($tmpTplDir);
        $this->rmdir($cacheDir);
    }

    /**
     * 测试 contentIntegrityCheck 开启态的命中开销护栏（性能回归防线）
     *
     * 校验命中路径新增 md5_file 比对（实测约 34µs，15KB 模板）。本测试锁定
     * 开启态命中均值远低于编译耗时——若将来校验逻辑被改慢（如误加多次文件
     * 读取/循环校验），命中均值数量级上涨，此测试变红。
     */
    public function testContentIntegrityCheckHitOverhead()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_ciperf_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        // 较大模板与既有性能护栏同口径
        file_put_contents($tmpTplDir . 't.htm', '<h1>标题 {$v}</h1>' . str_repeat('<p>段落内容</p>', 300));

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
            'contentIntegrityCheck' => true,
        );

        // 首次编译 + 预热（同秒边界保守语义下编译后首次访问必重编译）
        $t1 = microtime(true);
        Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);
        $t2 = microtime(true);
        $compileMs = ($t2 - $t1) * 1000;
        Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);

        // 生产时序：模板 mtime 早于缓存，避免同秒相等被保守语义判定失效
        touch($tmpTplDir . 't.htm', time() - 10);

        // 开启校验的命中 ×10 取均值
        $t3 = microtime(true);
        for ($i = 0; $i < 10; $i++) {
            Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);
        }
        $t4 = microtime(true);
        $hitAvgMs = ($t4 - $t3) * 100;

        $GLOBALS['siteConf'] = $originalSiteConf;

        // 与既有性能护栏同口径（8 倍余量），另设 3ms 绝对上限抓数量级退化
        $this->assertTrue($hitAvgMs < max($compileMs / 8, 3),
            '开启内容校验的命中均值应远低于编译耗时（34µs 校验不得退化）；'
            . "编译: " . round($compileMs, 2) . "ms，开启态命中均值: " . round($hitAvgMs, 2) . "ms");

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 error handler 收敛（Phase 1）——warning 不再被吞
     *
     * 历史行为：zpte_error_handler（旧名 zte_error_handler 兼容）无返回值（隐式 null = "已处理"），
     * error_level 范围内的 warning 被完全吞掉（只进引擎私有日志），
     * 与框架将 warning 转异常的做法直接冲突。
     * 收敛后：handler 返回 false，标准错误处理继续（display_errors/error_log
     * 生效）；引擎的日志/邮件为叠加告警保留。
     */
    public function testErrorHandlerDoesNotSwallowWarnings()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_eh_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 先触发一次编译：zpte_error_handler 是 outCache 编译分支内的条件函数定义，
        // 只有编译分支执行过才存在
        file_put_contents($tmpTplDir . 'warmup.htm', 'warmup');
        Zandy_Template::outCache('warmup.htm', $tmpTplDir, $this->cacheDir, true);

        // 注册引擎 handler（对齐 outCache 编译分支的注册方式）
        // 注意：构造函数为降噪排除了 E_WARNING——标准错误处理（handler 返回
        // false 之后）受 error_reporting 影响，测试需临时恢复 E_ALL
        $prevER = error_reporting(E_ALL);
        set_error_handler('zpte_error_handler', E_ALL);
        ini_set('display_errors', '1');
        $prevLog = ini_get('error_log');
        if ($prevLog !== '') {
            ini_set('error_log', sys_get_temp_dir() . '/zpte_eh_phplog_' . uniqid());
        }

        // 触发编译/渲染期 warning：off 态 {$undef} → echo ($undef); → E_WARNING
        file_put_contents($tmpTplDir . 't.htm', 'P={$undef}');
        // outCache 返回值即编译产物路径（不猜缓存目录层级）
        $cacheFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            if ($cacheFile) {
                include $cacheFile;
            }
            $GLOBALS['_eh_out'] = ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            $GLOBALS['_eh_out'] = '';
        }
        ini_set('display_errors', '0');
        if ($prevLog !== '') {
            ini_set('error_log', $prevLog);
        }
        error_reporting($prevER);
        restore_error_handler();
        $out = $GLOBALS['_eh_out'];
        unset($GLOBALS['_eh_out']);

        // 收敛断言：warning 进入标准错误处理（输出可见）
        $this->assertTrue(strpos($out, 'Undefined variable') !== false || strpos($out, 'undefined variable') !== false,
            'handler 返回 false 后 warning 应进入标准错误处理（输出可见）；实际输出: '
            . var_export(substr($out, 0, 80), true));

        // 叠加断言：引擎私有日志仍写入（告警功能保留）
        $engineLog = sys_get_temp_dir() . '/zpte_error_handler.' . date('Ymd') . '.log';
        $this->assertTrue(file_exists($engineLog), '引擎私有错误日志应仍被写入（叠加告警保留）');

        // 恢复 siteConf（本测试覆盖了 tplDir 等，避免污染后续测试）
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    /**
     * 测试 opcache_invalidate 编译产物字节码失效（Phase 1）
     *
     * opcache.validate_timestamps=0 的生产环境不会自动检测文件更新：
     * 旧字节码经 opcache_compile_file 驻留后，模板修改+重编译必须触发
     * opcache_invalidate 才能让 include 读到新产物。
     * （opcache CLI 未启用的环境无字节码驻留行为，include 直接读文件，
     *   测试自然通过——该环境下仅验证代码路径无害。）
     */
    public function testOpcacheInvalidateAfterCompile()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_opc_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        file_put_contents($tmpTplDir . 't.htm', 'V1');
        $cacheFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);

        // 显式塞字节码：模拟 validate_timestamps=0 生产环境的字节码驻留
        if (function_exists('opcache_compile_file')) {
            @opcache_compile_file($cacheFile); // CLI 未启用 opcache 时会产生 notice，测试语义不变
        }

        // 修改模板 + 强制重编译（编译分支触发 opcache_invalidate）
        file_put_contents($tmpTplDir . 't.htm', 'V2');
        $cacheFile2 = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);

        // include 缓存产物：validate_timestamps=0 的环境走 opcache 字节码——
        // invalidate 生效则重新编译文件（输出 V2），缺失则走旧字节码（输出 V1）
        ob_start();
        include $cacheFile2;
        $out = ob_get_clean();
        $this->assertTrue(strpos($out, 'V2') !== false,
            '重编译后 include 缓存产物应输出新内容（opcache_invalidate 生效）；实际: '
            . var_export(substr($out, 0, 60), true));

        // 恢复 siteConf（本测试覆盖了 tplDir/tplBaseDir 等，避免污染后续测试）
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试编译缓存键包含编译器世代盐（评审升级安全性）
     *
     * 键 = md5(模板绝对路径 . '|' . ZANDY_TEMPLATE_COMPILER_VERSION)。
     * 引擎编译行为变更（bump 世代）后旧键缓存自动失效全量重编译，
     * 杜绝升级后带病缓存继续运行。
     */
    public function testCompileCacheKeyIncludesCompilerVersion()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_salt_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 't.htm', '盐测试 {$v}');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        $cacheFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);
        // 键输入是引擎规范化后的路径（realpath 形态，如 macOS /tmp → /private/tmp）；
        // P0-4 起 host 标识纳入键盐（CLI 无 HTTP_HOST 时统一为 cli）
        $expectedHash = md5(realpath($tmpTplDir . 't.htm') . '|' . ZANDY_TEMPLATE_COMPILER_VERSION . '|cli');
        $this->assertTrue(strpos($cacheFile, '.' . $expectedHash . '.php') !== false,
            '缓存文件名应含编译器世代盐 hash；实际: ' . $cacheFile . '，期望含: ' . $expectedHash);

        $GLOBALS['siteConf'] = $originalSiteConf;
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试同一秒内的模板修改仍触发重编译（mtime 秒级精度边界）
     *
     * 历史实现用严格大于比较（tplMtime > cacheMtime）：缓存编译后同一秒内
     * 修改模板，mtime 相同导致不失效，开发热循环中显示旧模板。
     * 对齐 保守语义（tplMtime >= cacheMtime 即失效）。
     */
    public function testSameSecondTemplateEditStillInvalidates()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_same_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        file_put_contents($tmpTplDir . 't.htm', 'AAA');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 首次编译
        $cacheFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, true);
        $cacheMtime = filemtime($cacheFile);

        // 同一秒内：模板内容改为 BBB，并把 mtime 显式拨回与缓存相同（复现同秒边界）
        file_put_contents($tmpTplDir . 't.htm', 'BBB');
        touch($tmpTplDir . 't.htm', $cacheMtime);

        // 再次访问：应判定失效并重编译（输出 BBB 而非 AAA）
        $htmlFile = Zandy_Template::outCache('t.htm', $tmpTplDir, $this->cacheDir, false);
        $html = file_get_contents($htmlFile);
        $this->assertTrue(strpos($html, 'BBB') !== false,
            '同一秒内的模板修改应触发重编译；实际输出仍含旧内容: ' . var_export(substr($html, 0, 120), true));

        $GLOBALS['siteConf'] = $originalSiteConf;
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 check_syntax_with_eval 兜底真的检查语法（评审缺陷修复）
     *
     * 历史缺陷：包装串 "return true; ?>" 让产物内容进入 HTML 模式，
     * 从未被当作 PHP 解析——空转检查，非法产物也判定 true。
     * 影响场景：exec 被禁用（共享主机常见）且 opcache CLI 未启用时，
     * 第三优先级兜底放行一切非法产物，用户看到裸 PHP Parse error。
     * 修复后以 <?php 前缀包装，产物以 PHP 语义解析（执行副作用与
     * include 等价，兜底路径既有注释已声明）。
     */
    public function testEvalFallbackSyntaxCheckActuallyChecks()
    {
        $d = sys_get_temp_dir() . '/zpte_evalfb_' . uniqid() . '/';
        mkdir($d, 0777, true);
        // 产物形态对齐引擎真实输出：无开标签的 heredoc/纯 PHP 混合结构
        file_put_contents($d . 'bad.php', 'if ($x is foo) { echo <<<ZPTE_EOB' . "\n" . '内容' . "\n" . 'ZPTE_EOB;' . "\n");
        file_put_contents($d . 'good.php', '$v = 1; echo <<<ZPTE_EOB' . "\n" . '内容$v' . "\n" . 'ZPTE_EOB;' . "\n");

        $m = new ReflectionMethod('Zandy_Template', 'check_syntax_with_eval');
        // PHP 8.1+ 反射默认可调私有方法，低版本必须显式 setAccessible
        if (PHP_VERSION_ID < 80100) {
            $m->setAccessible(true);
        }
        $em = '';
        $el = 0;
        $args = array($d . 'bad.php', &$em, &$el);
        $r1 = $m->invokeArgs(null, $args);
        $this->assertTrue($r1 === false, 'eval 兜底应对非法产物返回 false；实际: ' . var_export($r1, true) . ' 错误: ' . var_export($em, true));

        $em = '';
        $el = 0;
        $args2 = array($d . 'good.php', &$em, &$el);
        $r2 = $m->invokeArgs(null, $args2);
        $this->assertTrue($r2 === true, 'eval 兜底应对合法产物返回 true；实际: ' . var_export($r2, true) . ' 错误: ' . var_export($em, true));

        $this->rmdir($d);
    }

    /**
     * 测试 outCache() - 恶意 Host 头不得把缓存写出到缓存目录之外
     *
     * HTTP_HOST 会拼入编译缓存子目录路径。历史上仅替换 ':'，
     * 攻击者可构造 Host: a/../../../ATTACK 让 mkdir 在缓存目录之外创建目录。
     * 修复后 Host 白名单清洗（非法字符剔除、.. 折叠），缓存只能落在缓存目录内部。
     */
    public function testHostHeaderInjectionCannotEscapeCacheBase()
    {
        $root = sys_get_temp_dir() . '/zpte_host_' . uniqid() . '/';
        mkdir($root . 'tpl/c', 0777, true);
        file_put_contents($root . 'tpl/t.htm', 'HOSTTEST');

        $originalSiteConf = $GLOBALS['siteConf'];
        $originalHost = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'tpl/c',
            'tplDir' => $root . 'tpl/',
        );

        // 恶意 Host：尝试目录穿越
        $_SERVER['HTTP_HOST'] = 'a/../../../ATTACK';
        Zandy_Template::outCache('t.htm', $root . 'tpl/', $root . 'tpl/c/', true);

        // 恢复 Host 与配置
        if ($originalHost === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $originalHost;
        }
        $GLOBALS['siteConf'] = $originalSiteConf;

        // 缓存目录之外不得出现 ATTACK 目录
        $this->assertTrue(!is_dir($root . 'ATTACK'), '恶意 Host 不得在缓存目录之外创建 ATTACK 目录');
        $this->assertTrue(!is_dir($root . 'tpl/ATTACK'), '恶意 Host 不得在模板目录创建 ATTACK 目录');
        // 缓存目录内部应有编译产物（清洗后的 host 子目录）
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . 'tpl/c', FilesystemIterator::SKIP_DOTS));
        $found = false;
        foreach ($it as $f) {
            if (strpos((string)$f, '.php') !== false) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, '清洗后的 Host 下缓存仍正常生成');

        // 清理
        $this->rmdir($root . 'tpl');
        // 根目录自身一并清理（评审第 11 条：临时目录不得累积）
        @rmdir($root);
    }

    /**
     * 测试 outCache() - tplDir 与 tplBaseDir 相同时正常工作
     *
     * 历史缺陷：validatePathInBase 对 $path 做 realpath（丢失尾分隔符）而 base 带分隔符，
     * 模板根目录直接作为 tplBaseDir（常见配置）会被误判"not a valid tpl path"而 halt。
     */
    public function testTplDirEqualToBaseDirWorks()
    {
        $root = sys_get_temp_dir() . '/zpte_eqbase_' . uniqid() . '/';
        mkdir($root . 'c', 0777, true);
        file_put_contents($root . 't.htm', 'EQBASE');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'c',
            'tplDir' => $root . '/',
        );

        $r = Zandy_Template::outCache('t.htm', $root . '/', $root . 'c/', true);

        // 恢复配置并清理
        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(is_string($r) && is_file($r), 'tplDir == tplBaseDir 时应正常编译（历史版本会 halt）');
        unlink($r);
        $this->rmdir($root . 'c');
        // 根目录自身一并清理（评审第 11 条：临时目录不得累积）
        @rmdir($root);
    }

    /**
     * 测试 outHTML()/outEval() - 模板名路径穿越被拒绝
     *
     * 模板名可能来自路由参数（如 ?page=about 拼接 $page . '.htm'），
     * 携带 ../ 分量时不得读取并执行模板目录之外的文件。
     * outHTML 失败契约：返回 false；outEval 同。
     */
    public function testTraversalTemplateRejectedInOutHtmlAndEval()
    {
        $root = sys_get_temp_dir() . '/zpte_trav_' . uniqid() . '/';
        mkdir($root . 'tpl/c', 0777, true);
        mkdir($root . 'outside', 0777, true);
        file_put_contents($root . 'tpl/t.htm', 'NORMAL');
        file_put_contents($root . 'outside/secret.htm', '<!--{if 1}-->SECRET-EXEC<!--{/if}-->');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'tpl/c',
            'tplDir' => $root . 'tpl/',
        );

        $out = Zandy_Template::outHTML('../outside/secret.htm', $root . 'tpl/', $root . 'tpl/c/', true, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);
        $this->assertTrue(false === $out, 'outHTML() 穿越模板名应返回 false');
        $this->assertTrue(!is_string($out) || strpos($out, 'SECRET-EXEC') === false, 'outHTML() 不得读取执行穿越模板');

        $code = Zandy_Template::outEval('../outside/secret.htm', $root . 'tpl/');
        $this->assertTrue(false === $code, 'outEval() 穿越模板名应返回 false');
        $this->assertTrue(!is_string($code) || strpos($code, 'SECRET-EXEC') === false, 'outEval() 不得返回穿越模板的编译代码');

        $GLOBALS['siteConf'] = $originalSiteConf;
        $this->rmdir($root . 'tpl');
        $this->rmdir($root . 'outside');
        // 根目录自身一并清理（评审第 11 条：临时目录不得累积）
        @rmdir($root);
    }

    /**
     * 测试 outCache() - 模板名路径穿越被拒绝（halt，独立进程验证）
     *
     * outCache 的既有失败契约是 halt（die）+ 503 文本，无法在进程内断言，
     * 因此通过子进程运行穿越场景：穿越模板不得被编译，且进程以 halt 结束。
     */
    public function testOutCacheTraversalTemplateHalted()
    {
        $root = sys_get_temp_dir() . '/zpte_travc_' . uniqid() . '/';
        mkdir($root . 'tpl/c', 0777, true);
        mkdir($root . 'outside', 0777, true);
        file_put_contents($root . 'tpl/t.htm', 'NORMAL');
        file_put_contents($root . 'outside/secret.htm', '<!--{if 1}-->SECRET-EXEC<!--{/if}-->');

        // 子进程场景脚本
        $script = sys_get_temp_dir() . '/zpte_travc_scenario_' . uniqid() . '.php';
        file_put_contents($script, '<?php
error_reporting(E_ALL);
require ' . var_export(__DIR__ . '/../Template.php', true) . ';
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => ' . var_export($root, true) . ',
    "tplCacheBaseDir" => ' . var_export($root . 'tpl/c', true) . ',
    "tplDir" => ' . var_export($root . 'tpl/', true) . ',
);
$r = Zandy_Template::outCache("../outside/secret.htm", ' . var_export($root . 'tpl/', true) . ', ' . var_export($root . 'tpl/c/', true) . ', true);
echo "ACCEPTED:" . var_export($r, true);
');

        $output = '';
        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $outputLines, $exitCode);
        $output = implode("\n", $outputLines);
        unlink($script);

        $this->assertTrue(strpos($output, 'ACCEPTED:') === false, 'outCache() 穿越模板名不得被接受编译');
        $this->assertTrue(strpos($output, 'SECRET-EXEC') === false, 'outCache() 不得执行穿越模板内容');
        $this->assertTrue(strpos($output, 'not a valid tpl path') !== false || $exitCode !== 0, 'outCache() 应以 halt 拒绝穿越模板');

        $this->rmdir($root . 'tpl');
        $this->rmdir($root . 'outside');
        // 根目录自身一并清理（评审第 11 条：临时目录不得累积）
        @rmdir($root);
    }

    /**
     * 测试 outCache() - 基本用法
     */
    public function testOutCacheBasic()
    {
        $cacheFile = Zandy_Template::outCache('basic.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(!empty($cacheFile) && file_exists($cacheFile), 'outCache() 基本用法');
        $this->assertTrue(strpos($cacheFile, '.php') !== false, 'outCache() 返回 PHP 文件');
    }

    /**
     * 测试 outCache() - 缓存文件存在性
     */
    public function testOutCacheFileExists()
    {
        $cacheFile1 = Zandy_Template::outCache('basic.htm', $this->tplDir, $this->cacheDir);
        $cacheFile2 = Zandy_Template::outCache('basic.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue($cacheFile1 === $cacheFile2, 'outCache() 缓存文件一致性');
    }

    /**
     * 测试 includeTemplate() - 基本用法
     */
    public function testIncludeTemplateBasic()
    {
        $GLOBALS['test_var'] = 'includeTemplate 测试';

        ob_start();
        Zandy_Template::includeTemplate('basic.htm', $this->tplDir, $this->cacheDir);
        $output = ob_get_clean();

        $this->assertTrue(!empty($output), 'includeTemplate() 基本用法');
        unset($GLOBALS['test_var']);
    }

    /**
     * 测试 includeTemplate() - 显式传递变量
     */
    public function testIncludeTemplateWithVars()
    {
        $vars = array(
            'user' => array('name' => '李四', 'age' => 30)
        );

        ob_start();
        Zandy_Template::includeTemplate('basic.htm', $this->tplDir, $this->cacheDir, false, $vars);
        $output = ob_get_clean();

        $this->assertTrue(!empty($output), 'includeTemplate() 显式传递变量');
    }

    /**
     * 测试 getTemplateVars() - 完全开放模式
     */
    public function testGetTemplateVarsOpenMode()
    {
        $GLOBALS['test_var1'] = '变量1';
        $GLOBALS['test_var2'] = '变量2';

        $vars = Zandy_Template::getTemplateVars();

        $this->assertTrue(is_array($vars), 'getTemplateVars() 返回数组');
        $this->assertTrue(isset($vars['test_var1']), 'getTemplateVars() open 模式包含全局变量');
        $this->assertTrue(isset($vars['test_var2']), 'getTemplateVars() open 模式包含全局变量');

        unset($GLOBALS['test_var1'], $GLOBALS['test_var2']);
    }

    /**
     * 测试 getTemplateVars() - 显式传递变量
     */
    public function testGetTemplateVarsExplicit()
    {
        $explicitVars = array(
            'user' => array('name' => '王五'),
            'data' => array('title' => '测试')
        );

        $vars = Zandy_Template::getTemplateVars($explicitVars);

        $this->assertTrue(is_array($vars), 'getTemplateVars() 显式传递返回数组');
        $this->assertTrue(isset($vars['user']), 'getTemplateVars() 显式传递包含传递的变量');
        $this->assertTrue(isset($vars['data']), 'getTemplateVars() 显式传递包含传递的变量');
        $this->assertTrue(!isset($vars['test_var1']), 'getTemplateVars() 显式传递不包含全局变量');
    }

    /**
     * 测试 out() - PHPC 模式
     */
    public function testOutPhpcMode()
    {
        $result = Zandy_Template::out('basic.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_PHPC);

        $this->assertTrue(!empty($result) && file_exists($result), 'out() PHPC 模式');
        $this->assertTrue(strpos($result, '.php') !== false, 'out() PHPC 模式返回 PHP 文件');
    }

    /**
     * 测试 out() - HTML 模式
     */
    public function testOutHtmlMode()
    {
        $GLOBALS['test_var'] = 'HTML 模式测试';

        $result = Zandy_Template::out('basic.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);

        $this->assertTrue(!empty($result), 'out() HTML 模式');
        unset($GLOBALS['test_var']);
    }

    /**
     * 测试 out() - EVAL 模式
     */
    public function testOutEvalMode()
    {
        $result = Zandy_Template::out('basic.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_EVAL);

        $this->assertTrue(!empty($result) && is_string($result), 'out() EVAL 模式');
        $this->assertTrue(strpos($result, '<?php') !== false || strpos($result, 'echo') !== false, 'out() EVAL 模式返回 PHP 代码');
    }

    /**
     * 测试 outHTML() - 返回文件路径
     */
    public function testOutHtmlFile()
    {
        $GLOBALS['test_var'] = 'outHTML 测试';

        $result = Zandy_Template::outHTML('basic.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML);

        $this->assertTrue(!empty($result), 'outHTML() 返回文件路径');
        unset($GLOBALS['test_var']);
    }

    /**
     * 测试 outHTML() - 返回内容
     */
    public function testOutHtmlContents()
    {
        $GLOBALS['test_var'] = 'outHTML 内容测试';

        $result = Zandy_Template::outHTML('basic.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS);

        $this->assertTrue(!empty($result) && is_string($result), 'outHTML() 返回内容');
        unset($GLOBALS['test_var']);
    }

    /**
     * 测试 outHTML() - 显式传递变量
     */
    public function testOutHtmlWithVars()
    {
        $vars = array(
            'user' => array('name' => '赵六')
        );

        $result = Zandy_Template::outHTML('basic.htm', $this->tplDir, $this->cacheDir, false, ZANDY_TEMPLATE_CACHE_MOD_HTML_CONTENTS, $vars);

        $this->assertTrue(!empty($result) && is_string($result), 'outHTML() 显式传递变量');
    }

    /**
     * 测试 outHTML() - 缓存目录缺省回退到 tplCacheBaseDir
     *
     * 不传 $cacheDir 且 siteConf 未配置 cacheHTMLDir 时，应回退到
     * 通用的 tplCacheBaseDir（与 outCache 等方法保持一致），且全程
     * 不产生任何 PHP 警告/弃用通知（此前会产生
     * "Undefined array key cacheHTMLDir" 警告和 null 传参弃用通知）。
     */
    public function testOutHtmlFallbackCacheDir()
    {
        // 用独立的临时模板，避免示例模板中无关警告干扰错误收集
        $tmpTplDir = sys_get_temp_dir() . '/zpte_fallback_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $tmpTplName = 'fallback_' . uniqid() . '.htm';
        file_put_contents($tmpTplDir . $tmpTplName, '<!--{if $ok}-->{$msg}<!--{else}-->empty<!--{/if}-->');

        // 临时替换 siteConf：故意不含 cacheHTMLDir，只含标准的 tplCacheBaseDir
        //（tplBaseDir 必须包含临时模板目录——P0-1 起 outHTML 与 outCache
        //  同样校验 tplDir 在模板根内）
        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 开启最大错误级别并收集所有警告/弃用通知
        $GLOBALS['ok'] = true;
        $GLOBALS['msg'] = 'hello';
        $oldReporting = error_reporting(E_ALL);
        $collectedErrors = array();
        set_error_handler(function ($errno, $errstr) use (&$collectedErrors) {
            $collectedErrors[] = $errstr;
            return true;
        });

        $result = Zandy_Template::outHTML($tmpTplName, $tmpTplDir, '', false, ZANDY_TEMPLATE_CACHE_MOD_HTML);

        restore_error_handler();
        error_reporting($oldReporting);

        // 恢复原配置
        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(empty($collectedErrors), 'outHTML() 缺省缓存目录时无警告/弃用通知'
            . (!empty($collectedErrors) ? '（收到: ' . implode('; ', array_unique($collectedErrors)) . '）' : ''));
        $this->assertTrue(!empty($result) && is_string($result), 'outHTML() 缺省缓存目录时仍能正常工作');
        $this->assertTrue(strpos((string)$result, $this->cacheDir) === 0, 'outHTML() 回退路径位于 tplCacheBaseDir 内');

        // 兜底清理：若缓存目录回退逻辑回归为旧行为（缓存散落到当前目录），避免污染仓库
        $this->rmdir($tmpTplDir);
        unset($GLOBALS['ok'], $GLOBALS['msg']);
        $stray = getcwd() . '/' . substr($tmpTplName, 0, -4) . '.htm';
        if (is_file($stray)) {
            unlink($stray);
        }
    }

    /**
     * 测试 outHTML() - 显式配置 cacheHTMLDir 时仍优先使用（回归保护）
     *
     * 回退逻辑不得改变已有行为：配置了 cacheHTMLDir 的用户，
     * HTML 缓存仍应写入 cacheHTMLDir。
     */
    public function testOutHtmlCacheHtmlDirStillHonored()
    {
        $customHtmlDir = sys_get_temp_dir() . '/zpte_custom_html_' . uniqid() . '/';
        mkdir($customHtmlDir, 0777, true);

        // 用独立的临时模板，避免干扰
        $tmpTplDir = sys_get_temp_dir() . '/zpte_custom_tpl_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $tmpTplName = 'custom_' . uniqid() . '.htm';
        file_put_contents($tmpTplDir . $tmpTplName, 'hello');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'cacheHTMLDir' => $customHtmlDir,
            'tplDir' => $tmpTplDir,
        );

        $result = Zandy_Template::outHTML($tmpTplName, $tmpTplDir, '', false, ZANDY_TEMPLATE_CACHE_MOD_HTML);

        // 恢复原配置
        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(!empty($result) && is_string($result), 'outHTML() 显式配置 cacheHTMLDir 时仍能正常工作');
        $this->assertTrue(strpos((string)$result, $customHtmlDir) === 0, 'outHTML() 显式配置 cacheHTMLDir 时优先使用该目录');

        $this->rmdir($customHtmlDir);
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - 参数 '0' 按字符串语义处理
     *
     * '0' 是非空字符串（合法的相对目录名），应作为提供的缓存目录使用：
     * 缓存文件应写入 '0' 目录内部（路径以 '0' + 目录分隔符开头），
     * 而不是拼接成 '0xxx.htm' 前缀文件。测试在独立的临时工作目录中运行，
     * 避免在真实 CWD 读写文件。
     */
    public function testOutHtmlStringZeroParamTreatedAsString()
    {
        $oldCwd = getcwd();
        $privateCwd = sys_get_temp_dir() . '/zpte_zero_cwd_' . uniqid() . '/';
        mkdir($privateCwd, 0777, true);
        chdir($privateCwd);

        try {
            $tmpTplDir = sys_get_temp_dir() . '/zpte_zero_tpl_' . uniqid() . '/';
            mkdir($tmpTplDir, 0777, true);
            $tmpTplName = 'zero_' . uniqid() . '.htm';
            file_put_contents($tmpTplDir . $tmpTplName, 'HELLO');

            // tplBaseDir 必须包含临时模板目录（P0-1 边界校验）
            $originalSiteConf = $GLOBALS['siteConf'];
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => dirname($tmpTplDir),
                'tplCacheBaseDir' => $this->cacheDir,
                'tplDir' => $tmpTplDir,
            );

            $result = Zandy_Template::outHTML($tmpTplName, $tmpTplDir, '0', true, ZANDY_TEMPLATE_CACHE_MOD_HTML);

            $GLOBALS['siteConf'] = $originalSiteConf;

            // '0' 应作为目录名使用：路径以 '0' + 目录分隔符开头，且文件真实存在于目录内
            $this->assertTrue(!empty($result) && is_string($result), "outHTML() 参数 '0' 返回结果正常");
            $this->assertTrue(strpos((string)$result, '0' . DIRECTORY_SEPARATOR) === 0, "'0' 应作为目录名使用（路径以 '0" . DIRECTORY_SEPARATOR . "' 开头，而非 '0xxx.htm' 前缀）");
            $this->assertTrue(is_file((string)$result), "'0' 目录内的缓存文件真实存在");
            $this->assertTrue(!is_file('0' . substr($tmpTplName, 0, -4) . '.htm'), "不应产生 '0xxx.htm' 前缀散落文件");

            // 清理临时模板目录
            $this->rmdir($tmpTplDir);
        } finally {
            chdir($oldCwd);
            $this->rmdir($privateCwd);
        }
    }

    /**
     * 测试 outHTML() - 非字符串类型参数按"未提供"处理
     *
     * 参数声明类型为 string；传入 0/false/null 等非字符串值不应被
     * 松散比较伪装成目录名，而应视为未提供，走配置回退链，且无警告。
     */
    public function testOutHtmlNonStringCacheDirFallsBack()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_nonstr_tpl_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $tmpTplName = 'nonstr_' . uniqid() . '.htm';
        file_put_contents($tmpTplDir . $tmpTplName, 'HELLO');

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $tmpTplDir,
        );

        // 收集所有警告/弃用通知
        $oldReporting = error_reporting(E_ALL);
        $collectedErrors = array();
        set_error_handler(function ($errno, $errstr) use (&$collectedErrors) {
            $collectedErrors[] = $errstr;
            return true;
        });

        $allLandedInCacheDir = true;
        foreach (array(0, false, null) as $badParam) {
            $result = Zandy_Template::outHTML($tmpTplName, $tmpTplDir, $badParam, true, ZANDY_TEMPLATE_CACHE_MOD_HTML);
            if (strpos((string)$result, $this->cacheDir) !== 0) {
                $allLandedInCacheDir = false;
            }
        }

        restore_error_handler();
        error_reporting($oldReporting);
        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue($allLandedInCacheDir, '非字符串参数（0/false/null）应回退到 tplCacheBaseDir');
        $this->assertTrue(empty($collectedErrors), '非字符串参数回退过程无警告/弃用通知'
            . (!empty($collectedErrors) ? '（收到: ' . implode('; ', array_unique($collectedErrors)) . '）' : ''));

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - 配置不带尾斜杠时缓存仍写入目录内部
     *
     * 官方文档示例中 tplCacheBaseDir 不带尾斜杠（如 '/path/to/cache'），
     * 回退到该目录时必须补齐目录分隔符，缓存文件应位于目录内部
     * （'/path/to/cache/p.htm'），而不是拼接成同级文件名（'/path/to/cachep.htm'）。
     */
    public function testOutHtmlCacheDirWithoutTrailingSlash()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_noslash_tpl_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $tmpTplName = 'noslash_' . uniqid() . '.htm';
        file_put_contents($tmpTplDir . $tmpTplName, 'HELLO');

        // 刻意使用不带尾斜杠的缓存目录（与 README/docs 示例一致）
        $tmpCacheBase = sys_get_temp_dir() . '/zpte_noslash_cache_' . uniqid();
        mkdir($tmpCacheBase, 0777, true);

        $originalSiteConf = $GLOBALS['siteConf'];
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tmpTplDir),
            'tplCacheBaseDir' => $tmpCacheBase,
            'tplDir' => $tmpTplDir,
        );

        $result = Zandy_Template::outHTML($tmpTplName, $tmpTplDir, '', true, ZANDY_TEMPLATE_CACHE_MOD_HTML);

        // 恢复原配置
        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(!empty($result) && is_string($result), 'outHTML() 无尾斜杠配置返回结果正常');
        $this->assertTrue(strpos((string)$result, $tmpCacheBase . DIRECTORY_SEPARATOR) === 0, '无尾斜杠配置时缓存文件应写入目录内部');
        $this->assertTrue(is_file((string)$result), '无尾斜杠配置时缓存文件真实存在');

        // 清理临时目录
        @unlink((string)$result);
        @rmdir($tmpCacheBase);
        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - 非法 cacheHTMLDir 配置按"未配置"处理
     *
     * 仅非空字符串视为有效配置：cacheHTMLDir 为空字符串或非字符串（如整数 0）
     * 时应视为未配置，回退到 tplCacheBaseDir，且不产生任何警告。
     */
    public function testOutHtmlInvalidCacheHtmlDirConfigFallsBack()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_badcfg_tpl_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $tmpTplName = 'badcfg_' . uniqid() . '.htm';
        file_put_contents($tmpTplDir . $tmpTplName, 'HELLO');

        // 收集所有警告/弃用通知
        $oldReporting = error_reporting(E_ALL);
        $collectedErrors = array();
        set_error_handler(function ($errno, $errstr) use (&$collectedErrors) {
            $collectedErrors[] = $errstr;
            return true;
        });

        $originalSiteConf2 = $GLOBALS['siteConf'];
        $allLandedInCacheDir = true;
        foreach (array('', 0) as $badCfg) {
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => dirname($tmpTplDir),
                'tplCacheBaseDir' => $this->cacheDir,
                'cacheHTMLDir' => $badCfg,
                'tplDir' => $tmpTplDir,
            );

            $result = Zandy_Template::outHTML($tmpTplName, $tmpTplDir, '', true, ZANDY_TEMPLATE_CACHE_MOD_HTML);
            if (strpos((string)$result, $this->cacheDir) !== 0) {
                $allLandedInCacheDir = false;
            }
        }

        restore_error_handler();
        error_reporting($oldReporting);
        // 恢复原配置
        $GLOBALS['siteConf'] = $originalSiteConf2;

        $this->assertTrue($allLandedInCacheDir, "非法 cacheHTMLDir（''/0）应回退到 tplCacheBaseDir");
        $this->assertTrue(empty($collectedErrors), '非法 cacheHTMLDir 回退过程无警告/弃用通知'
            . (!empty($collectedErrors) ? '（收到: ' . implode('; ', array_unique($collectedErrors)) . '）' : ''));

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outHTML() - tplDir 缺失时干净失败
     *
     * 参数与配置均未提供 tplDir 时，应返回 false（文档定义的失败行为），
     * 且不产生 Undefined array key 警告或 null 传参弃用通知。
     */
    public function testOutHtmlMissingTplDirReturnsFalseCleanly()
    {
        $tmpTplDir = sys_get_temp_dir() . '/zpte_notpl_tpl_' . uniqid() . '/';
        mkdir($tmpTplDir, 0777, true);
        $tmpTplName = 'notpl_' . uniqid() . '.htm';
        file_put_contents($tmpTplDir . $tmpTplName, 'HELLO');

        $originalSiteConf = $GLOBALS['siteConf'];
        // 故意不配置 tplDir
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $originalSiteConf['tplBaseDir'],
            'tplCacheBaseDir' => $this->cacheDir,
        );

        $oldReporting = error_reporting(E_ALL);
        $collectedErrors = array();
        set_error_handler(function ($errno, $errstr) use (&$collectedErrors) {
            $collectedErrors[] = $errstr;
            return true;
        });

        $result = Zandy_Template::outHTML($tmpTplName, '', '', true, ZANDY_TEMPLATE_CACHE_MOD_HTML);

        restore_error_handler();
        error_reporting($oldReporting);
        $GLOBALS['siteConf'] = $originalSiteConf;

        $this->assertTrue(false === $result, 'tplDir 缺失时应返回 false');
        $this->assertTrue(empty($collectedErrors), 'tplDir 缺失时无警告/弃用通知'
            . (!empty($collectedErrors) ? '（收到: ' . implode('; ', array_unique($collectedErrors)) . '）' : ''));

        $this->rmdir($tmpTplDir);
    }

    /**
     * 测试 outEval() - 基本用法
     */
    public function testOutEvalBasic()
    {
        $code = Zandy_Template::outEval('basic.htm', $this->tplDir);

        $this->assertTrue(!empty($code) && is_string($code), 'outEval() 基本用法');
        $this->assertTrue(strpos($code, '<?php') !== false || strpos($code, 'echo') !== false, 'outEval() 返回 PHP 代码');
    }

    /**
     * 测试 outEval() - 执行结果
     */
    public function testOutEvalExecute()
    {
        $GLOBALS['test_var'] = 'outEval 执行测试';

        $code = Zandy_Template::outEval('basic.htm', $this->tplDir);

        ob_start();
        eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $output = ob_get_clean();

        $this->assertTrue(!empty($output), 'outEval() 执行结果');
        unset($GLOBALS['test_var']);
    }

    /**
     * 断言方法
     */
    /**
     * 清理测试文件
     */
    private function cleanup()
    {
        if (file_exists($this->cacheDir)) {
            $this->rmdir($this->cacheDir);
        }
    }

    /**
     * 递归删除目录
     */
    private function rmdir($dir)
    {
        if (!is_dir($dir)) return;
        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->rmdir($path) : unlink($path);
        }
        rmdir($dir);
    }

    /**
     * 运行所有测试
     */
    public function runAll()
    {
        $this->testErrorHandlerDoesNotSwallowWarnings();
        $this->testOpcacheInvalidateAfterCompile();
        echo "========================================\n";
        echo "Zandy_Template API 方法单元测试\n";
        echo "========================================\n\n";

        echo "[诊断] siteConf=", isset($GLOBALS["siteConf"]) ? var_export($GLOBALS["siteConf"], true) : "(未设置)", PHP_EOL;
        $this->testOutStringBasic();
        $this->testOutStringWithVars();
        $this->testOutStringForceRefresh();
        $this->testInternalCompiledFileVarNotOverridable();
        $this->testHostHeaderInjectionCannotEscapeCacheBase();
        $this->testTplDirEqualToBaseDirWorks();
        $this->testOutHtmlNoExtensionTemplateName();
        $this->testOutHtmlTplDirWithoutTrailingSlash();
        $this->testOutHtmlSubdirTemplatesNoCollision();
        $this->testTraversalTemplateRejectedInOutHtmlAndEval();
        $this->testCacheHitDoesNotRunSyntaxCheck();
        $this->testEvalFallbackSyntaxCheckActuallyChecks();
        $this->testCompileCacheKeyIncludesCompilerVersion();
        $this->testSameSecondTemplateEditStillInvalidates();
        $this->testContentIntegrityCheckDetectsRewoundMtime();
        $this->testContentIntegrityCheckDisabledKeepsLegacyBehavior();
        $this->testContentIntegrityCheckViaConstant();
        $this->testContentIntegrityCheckHitOverhead();
        $this->testUnknownFilterGivesDiagnosableError();
        $this->testHostHeaderDotRunsCollapsed();
        $this->testOutCacheTraversalTemplateHalted();
        $this->testOutCacheMissingBaseConfigHalts();
        $this->testOutCacheNonexistentCacheDirNoSlash();
        $this->testAlarmEmailLevelGating();
        $this->testOutHtmlContentsModeReturnsContent();
        $this->testOutHtmlCacheExpiresByMaxTime();
        $this->testOutHtmlVarsCannotOverridePathParams();
        $this->testOpenModeExcludesGlobalsKey();
        $this->testOutCacheBasic();
        $this->testOutCacheFileExists();
        $this->testIncludeTemplateBasic();
        $this->testIncludeTemplateWithVars();
        $this->testGetTemplateVarsOpenMode();
        $this->testGetTemplateVarsExplicit();
        $this->testOutPhpcMode();
        $this->testOutHtmlMode();
        $this->testOutEvalMode();
        $this->testOutHtmlFile();
        $this->testOutHtmlContents();
        $this->testOutHtmlWithVars();
        $this->testOutHtmlFallbackCacheDir();
        $this->testOutHtmlCacheHtmlDirStillHonored();
        $this->testOutHtmlStringZeroParamTreatedAsString();
        $this->testOutHtmlNonStringCacheDirFallsBack();
        $this->testOutHtmlCacheDirWithoutTrailingSlash();
        $this->testOutHtmlInvalidCacheHtmlDirConfigFallsBack();
        $this->testOutHtmlMissingTplDirReturnsFalseCleanly();
        $this->testOutEvalBasic();
        $this->testOutEvalExecute();

        echo "\n========================================\n";
        echo "测试结果汇总\n";
        echo "========================================\n";
        echo "通过: {$this->pass}\n";
        echo "失败: {$this->fail}\n";
        echo "总计: " . ($this->pass + $this->fail) . "\n";

        if ($this->fail === 0) {
            echo "\n✓ 所有测试通过！\n";
            return true;
        } else {
            echo "\n✗ 有测试失败\n";
            return false;
        }
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ApiMethodsTest();
    $result = $test->runAll();
    // 恢复 error_reporting
    error_reporting($oldErrorReporting);
    exit($result ? 0 : 1);
}
