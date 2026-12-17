<?php
/**
 * 基本功能单元测试
 *
 * 测试模板引擎的基本功能：
 * - 变量输出
 * - 时间函数
 * - PHP 常量
 * - echo 表达式
 * - 语言包
 * - 循环（loop, for, foreach）
 * - 条件判断（if, elseif, else）
 * - Switch 语句
 * - 模板包含
 * - 文件包含
 * - PHP 代码块
 * - set 变量
 * - 模板注释
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

// 抑制预期的 PHP Warning（未定义变量是测试的一部分）
// 这些警告不影响测试结果，但会让输出更清晰
$oldErrorReporting = error_reporting(E_ALL & ~E_WARNING);

class BasicFeaturesTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        // 使用 realpath 规范化路径，避免相对路径问题
        $this->tplDir = realpath(__DIR__ . '/../examples/templates/') . '/';
        // 缓存目录被 git 忽略：干净检出时不存在，realpath 会返回 false 导致缓存写到 '/'
        $cacheDirRaw = __DIR__ . '/../examples/cachezptec/';
        if (!is_dir($cacheDirRaw)) {
            mkdir($cacheDirRaw, 0777, true);
        }
        $this->cacheDir = realpath($cacheDirRaw) . '/';

        // 设置必要的配置
        $tplBaseDir = dirname($this->tplDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    /**
     * 测试变量输出
     */
    public function testVariableOutput()
    {
        $GLOBALS['test_var'] = '测试变量';
        $GLOBALS['test_array'] = array('key' => 'value');

        $template = '{$test_var}';
        $result = $this->parseTemplate($template);

        $this->assertTrue($result === '测试变量', '变量输出测试');
        unset($GLOBALS['test_var'], $GLOBALS['test_array']);
    }

    /**
     * 测试时间函数
     */
    public function testTimeFunctions()
    {
        $template = '{time}';
        $result = $this->parseTemplate($template);

        $this->assertTrue(is_numeric($result) && $result > 0, 'time 函数测试');

        $template = '{now}';
        $result = $this->parseTemplate($template);

        $this->assertTrue(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $result), 'now 函数测试');

        $template = '{date "Y-m-d"}';
        $result = $this->parseTemplate($template);

        $this->assertTrue(preg_match('/^\d{4}-\d{2}-\d{2}$/', $result), 'date 函数测试');
    }

    /**
     * 测试 PHP 常量
     */
    public function testConstants()
    {
        $template = '{PHP_VERSION}';
        $result = $this->parseTemplate($template);

        $this->assertTrue(!empty($result), 'PHP 常量测试');
    }

    /**
     * 测试 PHP 常量 - 未定义常量安全降级为空输出
     *
     * 历史缺陷：{UNDEFINED_XYZ} 生成 echo UNDEFINED_XYZ;，
     * PHP 8 起未定义常量是致命 Error（历史仅 notice），模板手滑即 503。
     * 修复后生成 defined() 防御代码，未定义输出空（与未定义变量的容错哲学一致）。
     */
    public function testConstantUndefinedSafe()
    {
        // 已定义常量正常输出
        $result1 = $this->parseTemplate('{PHP_VERSION}');
        $this->assertTrue(strpos($result1, PHP_VERSION) !== false, '已定义常量正常输出；实际: ' . var_export($result1, true));

        // 未定义常量安全降级
        $threw = null;
        $result2 = '';
        try {
            $result2 = $this->parseTemplate('{UNDEFINED_CONSTANT_XYZ}');
        } catch (Throwable $e) {
            $threw = $e;
        }
        $this->assertTrue($threw === null, '未定义常量不得抛出 PHP 8 Error；异常: ' . ($threw ? $threw->getMessage() : '无'));
        $this->assertTrue($result2 === '', '未定义常量安全降级为空输出；实际: ' . var_export($result2, true));
    }

    /**
     * 测试 echo 表达式
     */
    public function testEchoExpression()
    {
        $GLOBALS['test_num'] = 10;
        $template = '{echo $test_num * 2}';
        $result = $this->parseTemplate($template);

        $this->assertTrue($result === '20', 'echo 表达式测试');
        unset($GLOBALS['test_num']);
    }

    /**
     * 测试语言包
     */
    public function testLang()
    {
        $GLOBALS['_LANG'] = array('welcome' => '欢迎');
        $template = '{LANG welcome}';
        $result = $this->parseTemplate($template);

        $this->assertTrue($result === '欢迎', '语言包测试');
        unset($GLOBALS['_LANG']);
    }

    /**
     * 测试 loop 循环
     */
    public function testLoop()
    {
        // 确保 siteConf 已设置（可能被之前的测试清理了）
        // 检查 siteConf 是否存在且包含正确的 tplBaseDir
        $needReset = !isset($GLOBALS['siteConf']) ||
            empty($GLOBALS['siteConf']) ||
            !isset($GLOBALS['siteConf']['tplBaseDir']) ||
            $GLOBALS['siteConf']['tplBaseDir'] !== dirname($this->tplDir);
        if ($needReset) {
            $tplBaseDir = dirname($this->tplDir);
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => $tplBaseDir,
                'tplCacheBaseDir' => $this->cacheDir,
                'tplDir' => $this->tplDir,
            );
        }

        // loops.zpte.htm 模板需要 $users 变量
        $GLOBALS['users'] = array(
            array('name' => '张三', 'age' => 25),
            array('name' => '李四', 'age' => 30)
        );
        $GLOBALS['products'] = array('产品1' => '价格1', '产品2' => '价格2');
        $GLOBALS['emptyArray'] = array();
        $GLOBALS['categories'] = array();
        $GLOBALS['categoriesWithEmpty'] = array();

        $html = Zpte::outString('loops.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, '张三') !== false || strpos($html, '李四') !== false, 'loop 循环测试');
        unset($GLOBALS['users'], $GLOBALS['products'], $GLOBALS['emptyArray'], $GLOBALS['categories'], $GLOBALS['categoriesWithEmpty']);
    }

    /**
     * 测试 for 循环
     */
    public function testForLoop()
    {
        $template = '<!--{for $i = 0; $i < 3; $i++}-->{$i}<!--{/for}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, '0') !== false && strpos($result, '1') !== false && strpos($result, '2') !== false, 'for 循环测试');
        if (strpos($result, '0') === false) {
            echo "\n[诊断5.6] $name 输出: ", var_export($result, true), "\n";
        }
    }

    /**
     * 测试 for-else
     *
     * v1.19.0 语义修正：<!--{for-else}--> 是 for 循环的空态分支（与
     * loop-else / foreach-else 统一）——for 条件初始不满足（零次迭代）时执行
     * else 体；循环至少迭代一次则 else 体不输出（提前跳出用 {break} 指令）。
     * 历史实现把该标签当「循环结束标记」（else 体在循环后无条件输出），属实现偏差。
     */
    public function testForElse()
    {
        // 循环非空：else 体不输出
        $template = '<!--{for $i = 0; $i < 2; $i++}-->N{$i}<!--{for-else}-->E<!--{/for}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue($result === 'N0N1', 'for-else 测试（循环非空：else 体不输出）；实际: ' . var_export($result, true));

        // 循环空态（零次迭代）：输出 else 体
        $template = '<!--{for $i = 0; $i < 0; $i++}-->N{$i}<!--{for-else}-->E<!--{/for}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue($result === 'E', 'for-else 测试（循环空态：输出 else 体）；实际: ' . var_export($result, true));
    }

    /**
     * 测试 foreach 循环
     */
    public function testForeachLoop()
    {
        // 确保 siteConf 已设置（可能被之前的测试清理了）
        $needReset = !isset($GLOBALS['siteConf']) ||
            empty($GLOBALS['siteConf']) ||
            !isset($GLOBALS['siteConf']['tplBaseDir']) ||
            $GLOBALS['siteConf']['tplBaseDir'] !== dirname($this->tplDir);
        if ($needReset) {
            $tplBaseDir = dirname($this->tplDir);
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => $tplBaseDir,
                'tplCacheBaseDir' => $this->cacheDir,
                'tplDir' => $this->tplDir,
            );
        }

        $GLOBALS['items'] = array('x', 'y', 'z');
        $html = Zpte::outString('foreach_demo.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, 'x') !== false && strpos($html, 'y') !== false, 'foreach 循环测试');
        unset($GLOBALS['items']);
    }

    /**
     * 测试条件判断
     */
    public function testIfCondition()
    {
        // parseTemplate 会设置和清理 siteConf，不影响后续测试
        $GLOBALS['condition'] = true;
        $template = '<!--{if $condition}-->true<!--{else}-->false<!--{/if}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, 'true') !== false, 'if 条件测试');
        unset($GLOBALS['condition']);
    }

    /**
     * 测试 Switch 语句
     */
    public function testSwitch()
    {
        // 确保 siteConf 已设置（可能被之前的测试清理了）
        $needReset = !isset($GLOBALS['siteConf']) ||
            empty($GLOBALS['siteConf']) ||
            !isset($GLOBALS['siteConf']['tplBaseDir']) ||
            $GLOBALS['siteConf']['tplBaseDir'] !== dirname($this->tplDir);
        if ($needReset) {
            $tplBaseDir = dirname($this->tplDir);
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => $tplBaseDir,
                'tplCacheBaseDir' => $this->cacheDir,
                'tplDir' => $this->tplDir,
            );
        }

        $GLOBALS['status'] = 1;
        $html = Zpte::outString('switch_demo.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, '状态为 1') !== false, 'Switch 语句测试');
        unset($GLOBALS['status']);
    }

    /**
     * 测试模板包含
     */
    public function testTemplateInclude()
    {
        $GLOBALS['pageTitle'] = '测试';
        $html = Zpte::outString('page.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, 'header') !== false || strpos($html, 'footer') !== false, '模板包含测试');
        unset($GLOBALS['pageTitle']);
    }

    /**
     * 旧 .htm 后缀向后兼容守护：运行期在 sys_get_temp_dir() 创建 .htm 模板，
     * 验证 outString / template / includeTemplate / extends 均正常（仓库不落盘 .htm 模板）
     */
    public function testLegacyHtmSuffixCompatibility()
    {
        require_once dirname(__DIR__) . '/plugins/template-inheritance.php';

        $root = sys_get_temp_dir() . '/zpte_legacy_htm_' . uniqid() . '/';
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        mkdir($tplDir, 0777, true);
        mkdir($cacheDir, 0777, true);
        file_put_contents($tplDir . 'child.htm', '<i>{$v}</i>');
        file_put_contents($tplDir . 'inc.php', '<?php echo "[PHP]";');
        file_put_contents($tplDir . 'main.htm', '<!--{template child.htm}--><!--{include inc.php}-->');
        file_put_contents($tplDir . 'base.htm', '<main><!--{block name="body"}-->BASE<!--{/block}--></main>');
        file_put_contents($tplDir . 'page.htm', '<!--{extends base.htm}--><!--{block name="body"}-->CHILD-{$v}<!--{/block}-->');

        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $cacheDir,
            'tplDir' => $tplDir,
        );

        try {
            $html = Zpte::outString('main.htm', $tplDir, $cacheDir, true, array('v' => 'X'));
            $this->assertTrue($html === '<i>X</i>[PHP]', '旧 .htm 后缀 outString + template + include .php 兼容', '实际: ' . var_export($html, true));

            ob_start();
            Zpte::includeTemplate('child.htm', $tplDir, $cacheDir, true, array('v' => 'Y'));
            $included = ob_get_clean();
            $this->assertTrue($included === '<i>Y</i>', '旧 .htm 后缀 includeTemplate 兼容', '实际: ' . var_export($included, true));

            $inherited = Zpte::outString('page.htm', $tplDir, $cacheDir, true, array('v' => 'Z'));
            $this->assertTrue($inherited === '<main>CHILD-Z</main>', '旧 .htm 后缀 extends .htm 兼容', '实际: ' . var_export($inherited, true));
        } finally {
            if ($originalSiteConf !== null) {
                $GLOBALS['siteConf'] = $originalSiteConf;
            } else {
                unset($GLOBALS['siteConf']);
            }
            $this->rmdir($root);
        }
    }

    /**
     * 纯 .zpte 后缀原生解析：outString / outCache / template / includeTemplate / extends
     * 均直接识别 .zpte（含大小写不敏感），无后缀名仍按原逻辑补 .htm。
     * 子进程隔离执行：后缀解析回归触发 halt 时不会中断整个套件。
     */
    public function testZpteSuffixNativeResolution()
    {
        $root = self::makeRoot('zpte_native_ext_');
        try {
            $tplDir = $root . 'tpl/';
            $cacheDir = $root . 'cache/';
            file_put_contents($tplDir . 'child.zpte', '<b>{$v}</b>');
            file_put_contents($tplDir . 'inc.php', '<?php echo "[OK]";');
            file_put_contents($tplDir . 'page.zpte', '<!--{template child.zpte}--><!--{include inc.php}-->');
            file_put_contents($tplDir . 'base.zpte', '<section><!--{block name="body"}-->BASE<!--{/block}--></section>');
            file_put_contents($tplDir . 'inherit.zpte', '<!--{extends base.zpte}--><!--{block name="body"}-->EXT-{$v}<!--{/block}-->');
            file_put_contents($tplDir . 'upper.ZPTE', 'UPPER-{$v}');
            file_put_contents($tplDir . 'plain.htm', 'PLAIN-{$v}');
            file_put_contents($tplDir . 'plain.zpte.htm', 'DECOY-{$v}');

            $engineFile = var_export(dirname(__DIR__) . '/Template.php', true);
            $inheritPlugin = var_export(dirname(__DIR__) . '/plugins/template-inheritance.php', true);
            $tplDirExp = var_export($tplDir, true);
            $cacheDirExp = var_export($cacheDir, true);
            $rootExp = var_export($root, true);

            $stderr = '';
            $raw = self::runPhp(
                "require_once {$engineFile};\n"
                . "require_once {$inheritPlugin};\n"
                . "\$root = {$rootExp};\n"
                . "\$tplDir = {$tplDirExp};\n"
                . "\$cacheDir = {$cacheDirExp};\n"
                . "\$GLOBALS['siteConf'] = array('tplBaseDir' => \$root, 'tplCacheBaseDir' => \$cacheDir, 'tplDir' => \$tplDir);\n"
                . "\$r = array();\n"
                . "\$r['outString'] = Zpte::outString('page.zpte', \$tplDir, \$cacheDir, true, array('v' => 'P'));\n"
                . "\$cacheFile = Zpte::outCache('page.zpte', \$tplDir, \$cacheDir, true);\n"
                . "\$r['outCacheBase'] = is_string(\$cacheFile) ? basename(\$cacheFile) : '';\n"
                . "\$r['outCacheExists'] = is_string(\$cacheFile) && is_file(\$cacheFile);\n"
                . "\$r['outCacheHeader'] = is_string(\$cacheFile) && is_file(\$cacheFile) ? (strpos(file_get_contents(\$cacheFile), 'ZPTE-TPL-NAME: page.zpte ') !== false) : false;\n"
                . "ob_start();\n"
                . "Zpte::includeTemplate('child.zpte', \$tplDir, \$cacheDir, true, array('v' => 'I'));\n"
                . "\$r['includeTemplate'] = ob_get_clean();\n"
                . "\$r['extends'] = Zpte::outString('inherit.zpte', \$tplDir, \$cacheDir, true, array('v' => 'X'));\n"
                . "\$r['upper'] = Zpte::outString('upper.ZPTE', \$tplDir, \$cacheDir, true, array('v' => 'U'));\n"
                . "\$r['noExt'] = Zpte::outString('plain', \$tplDir, \$cacheDir, true, array('v' => 'N'));\n"
                . "\$plainCache = Zpte::outCache('plain', \$tplDir, \$cacheDir, true);\n"
                . "\$r['noExtCacheBase'] = is_string(\$plainCache) ? basename(\$plainCache) : '';\n"
                . "echo json_encode(\$r);\n",
                $stderr
            );
            $data = json_decode(trim($raw), true);
            $this->assertTrue(is_array($data), '纯 .zpte 子进程全流程未中断（halt 即无 JSON 输出）', 'stdout=' . var_export($raw, true) . ' stderr=' . var_export($stderr, true));
            if (!is_array($data)) {
                return;
            }
            $this->assertTrue($data['outString'] === '<b>P</b>[OK]', 'outString(.zpte) + template child.zpte + include .php 正常', '实际: ' . var_export($data['outString'], true));
            $this->assertTrue(
                $data['outCacheExists'] === true && preg_match('/^page\.zpte\.[0-9a-f]{12}\.[0-9a-f]{32}\.php$/', $data['outCacheBase']) === 1 && $data['outCacheHeader'] === true,
                'outCache(.zpte) 产物对应 .zpte 而非 .zpte.htm',
                '实际: ' . var_export($data['outCacheBase'], true)
            );
            $this->assertTrue($data['includeTemplate'] === '<b>I</b>', 'includeTemplate(.zpte) 正常', '实际: ' . var_export($data['includeTemplate'], true));
            $this->assertTrue($data['extends'] === '<section>EXT-X</section>', 'extends base.zpte 正常', '实际: ' . var_export($data['extends'], true));
            $this->assertTrue($data['upper'] === 'UPPER-U', '大写 .ZPTE 后缀大小写不敏感识别', '实际: ' . var_export($data['upper'], true));
            $this->assertTrue($data['noExt'] === 'PLAIN-N', '无后缀名仍补 .htm（不误取 .zpte.htm）', '实际: ' . var_export($data['noExt'], true));
            $this->assertTrue(
                preg_match('/^plain\.htm\.[0-9a-f]{12}\.[0-9a-f]{32}\.php$/', $data['noExtCacheBase']) === 1,
                '无后缀名 outCache 产物仍对应 .htm',
                '实际: ' . var_export($data['noExtCacheBase'], true)
            );
        } finally {
            $this->rmdir($root);
        }
    }

    /**
     * 临时目录用例在入口无 siteConf 时，finally 不得残留指向已删目录的配置
     */
    public function testTempTplTestsLeaveNoSiteConfWhenInitiallyUnset()
    {
        $hadSiteConf = isset($GLOBALS['siteConf']);
        $savedSiteConf = $hadSiteConf ? $GLOBALS['siteConf'] : null;
        unset($GLOBALS['siteConf']);
        try {
            $this->testClearCache();
            $afterClear = isset($GLOBALS['siteConf']);
            $this->testLegacyHtmSuffixCompatibility();
            $afterLegacy = isset($GLOBALS['siteConf']);
            $this->assertTrue(!$afterClear && !$afterLegacy, '入口无 siteConf 时 finally 恢复为未设置状态', 'clearCache 后残留=' . var_export($afterClear, true) . '，legacy 后残留=' . var_export($afterLegacy, true));
        } finally {
            if ($hadSiteConf) {
                $GLOBALS['siteConf'] = $savedSiteConf;
            } else {
                unset($GLOBALS['siteConf']);
            }
        }
    }

    /**
     * 测试模板注释
     */
    public function testTemplateComment()
    {
        $template = '<!--{*这是注释*}-->内容';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, '这是注释') === false && strpos($result, '内容') !== false, '模板注释测试');
    }

    /**
     * 测试 PHP 代码块
     */
    public function testPhpBlock()
    {
        $template = '<!--{php}-->$test = "PHP代码块";echo $test;<!--{/php}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, 'PHP代码块') !== false, 'PHP 代码块测试');
    }

    /**
     * 测试 set 变量
     */
    public function testSetVariable()
    {
        $GLOBALS['items'] = array('a', 'b', 'c');
        $template = '<!--{set $count = count($items)}-->数量: {$count}';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, '数量: 3') !== false, 'set 变量测试');
        unset($GLOBALS['items']);
    }

    /**
     * 测试 include
     */
    public function testInclude()
    {
        // 创建一个临时 PHP 文件（与模板在同一目录）
        $tempDir = sys_get_temp_dir() . '/zpte_include_test_' . uniqid() . '/';
        mkdir($tempDir, 0777, true);
        $tempPhpFile = $tempDir . 'test_include.php';
        file_put_contents($tempPhpFile, '<?php echo "包含的文件内容";');

        $template = '<!--{include test_include.php}-->';
        $tempTplFile = $tempDir . 'test_template.htm';
        file_put_contents($tempTplFile, $template);

        // 设置配置
        $tplBaseDir = dirname($tempDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => sys_get_temp_dir() . '/zpte_cache_' . uniqid() . '/',
            'tplDir' => $tempDir,
        );

        $code = Zpte::outEval('test_template.htm', $tempDir);

        ob_start();
        extract($this->extractTemplateVarsForTest());
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $result = ob_get_clean();

        unlink($tempPhpFile);
        unlink($tempTplFile);
        rmdir($tempDir);
        unset($GLOBALS['siteConf']);

        $this->assertTrue(strpos($result, '包含的文件内容') !== false, 'include 测试');
    }

    /**
     * 测试 include_once
     */
    public function testIncludeOnce()
    {
        // 创建一个临时 PHP 文件（与模板在同一目录）
        $tempDir = sys_get_temp_dir() . '/zpte_include_once_test_' . uniqid() . '/';
        mkdir($tempDir, 0777, true);
        $tempPhpFile = $tempDir . 'test_include_once.php';
        // 使用静态变量确保只执行一次
        file_put_contents($tempPhpFile, '<?php static $included = false; if (!$included) { echo "包含的文件内容（只执行一次）"; $included = true; }');

        $template = '<!--{include_once test_include_once.php}--><!--{include_once test_include_once.php}-->';
        $tempTplFile = $tempDir . 'test_template.htm';
        file_put_contents($tempTplFile, $template);

        // 设置配置
        $tplBaseDir = dirname($tempDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => sys_get_temp_dir() . '/zpte_cache_' . uniqid() . '/',
            'tplDir' => $tempDir,
        );

        $code = Zpte::outEval('test_template.htm', $tempDir);

        ob_start();
        extract($this->extractTemplateVarsForTest());
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $result = ob_get_clean();

        unlink($tempPhpFile);
        unlink($tempTplFile);
        rmdir($tempDir);
        unset($GLOBALS['siteConf']);

        // include_once 应该只包含一次
        $this->assertTrue(strpos($result, '包含的文件内容（只执行一次）') !== false, 'include_once 测试');
    }

    /**
     * 测试语言包（lang_demo.zpte.htm）
     */
    public function testLangDemo()
    {
        // 确保 siteConf 已设置（可能被之前的测试清理了）
        if (!isset($GLOBALS['siteConf']) || empty($GLOBALS['siteConf'])) {
            $tplBaseDir = dirname($this->tplDir);
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => $tplBaseDir,
                'tplCacheBaseDir' => $this->cacheDir,
                'tplDir' => $this->tplDir,
            );
        }

        $GLOBALS['_LANG'] = array(
            'welcome' => '欢迎使用 Zpte',
            'hello' => '你好',
            'goodbye' => '再见',
            'title' => '语言包示例',
        );

        $html = Zpte::outString('lang_demo.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, '欢迎使用') !== false || strpos($html, '你好') !== false, '语言包测试');

        unset($GLOBALS['_LANG']);
    }

    /**
     * 测试循环索引（使用内联模板测试 $_zpte_loop 对象）
     */
    public function testLoopIndexDemo()
    {
        $GLOBALS['items'] = array('A', 'B', 'C');

        // 使用内联模板测试循环索引信息
        $template = '<!--{loop $items AS $item}-->索引: {$_zpte_loop->index}, 迭代: {$_zpte_loop->iteration}, 总数: {$_zpte_loop->length}<!--{/loop}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, '索引: 0') !== false && strpos($result, '迭代: 1') !== false && strpos($result, '总数: 3') !== false, '循环索引测试');

        unset($GLOBALS['items']);
    }

    /**
     * 测试 loop-else
     */
    public function testLoopElse()
    {
        $GLOBALS['emptyArray'] = array();
        $template = '<!--{loop $emptyArray as $v}-->{$v}<!--{loop-else}-->数组为空<!--{/loop}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, '数组为空') !== false, 'loop-else 测试');
        unset($GLOBALS['emptyArray']);
    }

    /**
     * 测试静态文本逐字保真：$ 不被插值、反斜杠序列不被转义
     *
     * 编译产物用可插值 heredoc 输出静态文本，模板文本中的 $total 会被当作变量
     * 插值（未定义时输出空 + 警告），\n、\t 会被转义成换行/制表符（C:\new\tab.txt 损坏），
     * ${user}（JS 模板字面量常见写法）会触发 PHP 8.2+ 弃用通知。
     * 静态文本必须逐字输出。
     */
    public function testStaticTextDollarAndBackslashPreserved()
    {
        $template = '价格 $total 元 C:\\new\\tab.txt JS模板 ${user} 结束';
        $expected = '价格 $total 元 C:\\new\\tab.txt JS模板 ${user} 结束';
        $result = $this->parseTemplate($template);

        $this->assertTrue($result === $expected, '静态文本逐字保真（$ 与反斜杠不被处理）'
            . '；实际: ' . var_export($result, true) . ' 期望: ' . var_export($expected, true));
    }

    /**
     * 测试 foreach-else
     */
    public function testForeachElse()
    {
        $GLOBALS['emptyArray'] = array();
        $template = '<!--{foreach $emptyArray as $v}-->{$v}<!--{foreach-else}-->数组为空<!--{/foreach}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, '数组为空') !== false, 'foreach-else 测试');
        unset($GLOBALS['emptyArray']);
    }

    /**
     * 测试 break-case 和 break-default
     */
    public function testBreakCase()
    {
        // 测试 value=1：匹配 case 1，输出"值为1"，然后 break，不会执行后续 case
        $GLOBALS['value'] = 1;
        $template = '<!--{switch $value}--><!--{case 1}-->值为1<!--{break-case 2}-->值为2<!--{break-default}-->默认值<!--{/switch}-->';
        $result = $this->parseTemplate($template);

        // break 会跳出 switch，所以只应该包含 "值为1"
        $this->assertTrue(strpos($result, '值为1') !== false && strpos($result, '值为2') === false && strpos($result, '默认值') === false, 'break-case 测试：value=1');

        // 测试 value=2：匹配 case 2（通过 break-case 2），输出"值为2"，然后 break，不会执行 default
        $GLOBALS['value'] = 2;
        $result2 = $this->parseTemplate($template);
        $this->assertTrue(strpos($result2, '值为2') !== false && strpos($result2, '默认值') === false, 'break-case 测试：value=2');

        // 测试 value=999：不匹配任何 case，执行 default，输出"默认值"
        $GLOBALS['value'] = 999;
        $result3 = $this->parseTemplate($template);
        $this->assertTrue(strpos($result3, '默认值') !== false, 'break-case 测试：value=999（default）');

        unset($GLOBALS['value']);
    }

    /**
     * 测试 Switch 支持表达式（switch_demo.zpte.htm 场景2）
     */
    public function testSwitchWithExpression()
    {
        $GLOBALS['value'] = 5;
        $template = '<!--{switch $value * 2}--><!--{case 10}-->值为 10 (5 * 2)<!--{break}--><!--{case 20}-->值为 20<!--{break}--><!--{default}-->其他值<!--{/switch}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, '值为 10 (5 * 2)') !== false, 'Switch 表达式测试');
        unset($GLOBALS['value']);
    }

    /**
     * 测试 Switch 表达式含函数调用（嵌套括号）
     *
     * 历史缺陷：switch 与第一个 case 之间的清理正则用 [^)]+ 匹配参数，
     * 表达式含嵌套括号（如 strtolower($x)）时清理失败，
     * heredoc 终止标记残留在 switch 与 case 之间导致编译失败。
     */
    public function testSwitchWithParenExpression()
    {
        $GLOBALS['title'] = 'ABC';
        $template = '<!--{switch strtolower($title)}--><!--{case "abc"}-->A<!--{break}--><!--{default}-->D<!--{/switch}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue(strpos($result, 'A') !== false && strpos($result, 'D') === false, 'Switch 括号表达式测试（strtolower 匹配 case）；实际: ' . var_export($result, true));
        unset($GLOBALS['title']);
    }

    /**
     * 测试 Switch break-case fall-through（switch_demo.zpte.htm 场景3）
     */
    public function testSwitchBreakCaseFallThrough()
    {
        $GLOBALS['day'] = 3;
        $template = '<!--{switch $day}--><!--{case 1}-->星期一<!--{break-case 2}-->星期二<!--{break-case 3}-->星期三<!--{case 4}-->星期四<!--{break}--><!--{default}-->周末<!--{/switch}-->';
        $result = $this->parseTemplate($template);

        // day=3 时，匹配 case 3，输出"星期三"，然后因为没有 break，继续执行 case 4，输出"星期四"
        $this->assertTrue(strpos($result, '星期三') !== false && strpos($result, '星期四') !== false, 'Switch break-case fall-through 测试');
        unset($GLOBALS['day']);
    }

    /**
     * 测试 Switch break-default fall-through（switch_demo.zpte.htm 场景4）
     */
    public function testSwitchBreakDefaultFallThrough()
    {
        $GLOBALS['value'] = 1;
        $template = '<!--{switch $value}--><!--{case 1}-->值为 1<!--{break-default}-->默认值（fall-through）<!--{/switch}-->';
        $result = $this->parseTemplate($template);

        // value=1 时，匹配 case 1，输出"值为 1"
        // break-default 的实现是 break;default:，但 break 会跳出 switch，所以不会执行 default
        // 因此只应该包含"值为 1"，不包含"默认值（fall-through）"
        $this->assertTrue(strpos($result, '值为 1') !== false, 'Switch break-default fall-through 测试');

        // 测试 value=999（不匹配任何 case）时，应该执行 default
        $GLOBALS['value'] = 999;
        $result2 = $this->parseTemplate($template);
        $this->assertTrue(strpos($result2, '默认值（fall-through）') !== false, 'Switch break-default：不匹配时执行 default');

        unset($GLOBALS['value']);
    }

    /**
     * 测试 Switch 只有 case（switch_case_only.zpte.htm）
     */
    public function testSwitchCaseOnly()
    {
        $GLOBALS['value'] = 1;
        $html = Zpte::outString('switch_case_only.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, '只有 case 1') !== false, 'Switch 只有 case 测试');

        $GLOBALS['value'] = 2;
        $html = Zpte::outString('switch_case_only.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, '只有 case 2') !== false, 'Switch 只有 case 测试（case 2）');

        $GLOBALS['value'] = 999;
        $html = Zpte::outString('switch_case_only.zpte.htm', $this->tplDir, $this->cacheDir);

        // 没有匹配的 case 且没有 default，应该不输出任何内容
        $this->assertTrue(strpos($html, '只有 case') === false, 'Switch 只有 case 测试（无匹配）');

        unset($GLOBALS['value']);
    }

    /**
     * 测试 Switch 只有 default（switch_default_only.zpte.htm）
     */
    public function testSwitchDefaultOnly()
    {
        $GLOBALS['value'] = 999;
        $html = Zpte::outString('switch_default_only.zpte.htm', $this->tplDir, $this->cacheDir);

        $this->assertTrue(strpos($html, '只有 default') !== false, 'Switch 只有 default 测试');

        unset($GLOBALS['value']);
    }

    /**
     * 测试 continue 在循环中使用（switch_demo.zpte.htm 场景5）
     */
    public function testContinueInLoop()
    {
        $GLOBALS['items'] = array('item1', 'item2', 'item3', 'item4', 'item5');
        $template = '<!--{loop $items AS $item}--><!--{if $_zpte_loop->index == 1}--><!--{continue}--><!--{/if}-->项目 {$_zpte_loop->index}: {$item}<!--{/loop}-->';
        $result = $this->parseTemplate($template);

        // index=1 时应该跳过，所以不应该包含 "项目 1: item2"
        $this->assertTrue(strpos($result, '项目 0:') !== false, 'continue 在循环中：正确输出 index 0');
        $this->assertTrue(strpos($result, '项目 1:') === false, 'continue 在循环中：正确跳过 index 1');
        $this->assertTrue(strpos($result, '项目 2:') !== false, 'continue 在循环中：正确输出 index 2');

        unset($GLOBALS['items']);
    }

    /**
     * 测试 truncate 过滤器 - 中文按字符截断（不产生非法 UTF-8 字节序列）
     *
     * 历史缺陷：substr 按字节截断，多字节中文被拦腰截断产生乱码。
     */
    public function testTruncateUtf8()
    {
        // 过滤器由插件提供（与过滤器链测试一致）
        require_once __DIR__ . '/../plugins/builtin.php';

        // 断言无环境条件：truncate 必须在所有环境（含无 mbstring）按 UTF-8 字符截断
        $GLOBALS['cnTitle'] = '五个中文字符测试';
        $template = '{$cnTitle|truncate:5}';
        $result = $this->parseTemplate($template);

        $this->assertTrue($result === '五个中文字', 'truncate 中文按字符截断；实际: ' . var_export($result, true));
        $this->assertTrue(preg_match('//u', $result) === 1, 'truncate 截断结果必须是合法 UTF-8');

        unset($GLOBALS['cnTitle']);
    }

    /**
     * 测试过滤器链（filter_chain_demo 场景）
     * 需要加载 builtin 插件
     */
    public function testFilterChain()
    {
        // 加载内置插件
        require_once __DIR__ . '/../plugins/builtin.php';

        // 测试场景1：单个过滤器
        $GLOBALS['name'] = 'hello world';
        $template1 = '{$name|upper}';
        $result1 = $this->parseTemplate($template1);
        $this->assertTrue(strpos($result1, 'HELLO WORLD') !== false, '过滤器链：单个过滤器');

        // 测试场景2：过滤器链（两个过滤器）
        $GLOBALS['name'] = 'hello <script>alert("XSS")</script> world';
        $template2 = '{$name|upper|escape}';
        $result2 = $this->parseTemplate($template2);
        // 应该输出转义后的内容，包含 &lt; 或 &gt; 等转义字符
        $this->assertTrue(strpos($result2, 'HELLO') !== false && (strpos($result2, '&lt;') !== false || strpos($result2, '&gt;') !== false), '过滤器链：两个过滤器');

        // 测试场景3：过滤器链（带参数）
        $GLOBALS['text'] = 'This is a long text that will be truncated';
        $template3 = '{$text|truncate:10|upper|escape}';
        $result3 = $this->parseTemplate($template3);
        $this->assertTrue(strpos($result3, 'THIS IS A') !== false, '过滤器链：带参数');

        // 测试场景4：过滤器链（多个过滤器）
        $GLOBALS['text'] = 'HELLO WORLD THIS IS A TEST';
        $template4 = '{$text|lower|truncate:15|escape}';
        $result4 = $this->parseTemplate($template4);
        $this->assertTrue(strpos($result4, 'hello world thi') !== false, '过滤器链：多个过滤器');

        // 测试场景5：数组变量过滤器链
        $GLOBALS['user'] = array('name' => 'john doe');
        $template5 = '{$user[\'name\']|upper|escape}';
        $result5 = $this->parseTemplate($template5);
        $this->assertTrue(strpos($result5, 'JOHN DOE') !== false, '过滤器链：数组变量');

        // 测试场景6：引号参数（参数中包含 | 字符）
        $GLOBALS['name'] = 'hello world';
        $template6 = '{$name|truncate:"10|20"|upper|escape}';
        $result6 = $this->parseTemplate($template6);
        // 参数 "10|20" 应该被正确解析，只取 10
        $this->assertTrue(strpos($result6, 'HELLO WORL') !== false, '过滤器链：引号参数');

        unset($GLOBALS['name'], $GLOBALS['text'], $GLOBALS['user']);
    }

    /**
     * 测试 continue
     */
    public function testContinue()
    {
        $GLOBALS['items'] = array(1, 2, 3, 4, 5);
        $template = '<!--{loop $items as $item}--><!--{if $item == 3}--><!--{continue}--><!--{/if}-->{$item}<!--{/loop}-->';
        $result = $this->parseTemplate($template);

        // continue 会跳过 3，所以不应该包含 3
        $this->assertTrue(strpos($result, '1') !== false && strpos($result, '2') !== false && strpos($result, '4') !== false && strpos($result, '5') !== false, 'continue 测试');
        unset($GLOBALS['items']);
    }

    /**
     * 辅助方法：解析模板字符串
     */
    private function parseTemplate($template)
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'zpte_test_') . '.htm';
        file_put_contents($tempFile, $template);

        // 使用 realpath 规范化路径，避免相对路径问题
        $tplDir = realpath(dirname($tempFile)) . '/';
        $cacheDir = realpath(sys_get_temp_dir()) . '/zpte_cache_' . uniqid() . '/';
        mkdir($cacheDir, 0777, true);

        // 保存原有的 siteConf（如果存在）
        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;

        // 设置必要的配置
        // tplBaseDir 应该是包含 tplDir 的父目录
        $tplBaseDir = dirname($tplDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => $cacheDir,
            'tplDir' => $tplDir,
        );

        $code = Zpte::outEval(basename($tempFile), $tplDir);

        ob_start();
        extract($this->extractTemplateVarsForTest());
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $result = ob_get_clean();

        unlink($tempFile);
        if (file_exists($cacheDir)) {
            $this->rmdir($cacheDir);
        }

        // 恢复原有的 siteConf（如果存在），否则清理
        if ($originalSiteConf !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf;
        } else {
            unset($GLOBALS['siteConf']);
        }

        return $result;
    }

    /**
     * 测试模板测试（Tests）功能
     */
    public function testTemplateTests()
    {
        // 准备测试数据
        $GLOBALS['emptyVar'] = '';
        $GLOBALS['nullVar'] = null;
        $GLOBALS['arrayVar'] = array(1, 2, 3);
        $GLOBALS['nonEmptyVar'] = 'hello';
        $GLOBALS['nonNullVar'] = 'world';
        $GLOBALS['nonArrayVar'] = 'string';
        $GLOBALS['emptyArray'] = array();
        $GLOBALS['objectVar'] = new stdClass();
        $GLOBALS['stringVar'] = 'hello';

        // 测试 is empty
        $template = '<!--{if $emptyVar is empty}-->EMPTY<!--{/if}--><!--{if $nonEmptyVar is empty}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'EMPTY') !== false && strpos($result, 'WRONG') === false, 'is empty 测试');

        // 测试 is not empty
        $template = '<!--{if $nonEmptyVar is not empty}-->NOT_EMPTY<!--{/if}--><!--{if $emptyVar is not empty}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'NOT_EMPTY') !== false && strpos($result, 'WRONG') === false, 'is not empty 测试');

        // 测试 is null
        $template = '<!--{if $nullVar is null}-->NULL<!--{/if}--><!--{if $nonNullVar is null}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'NULL') !== false && strpos($result, 'WRONG') === false, 'is null 测试');

        // 测试 is not null
        $template = '<!--{if $nonNullVar is not null}-->NOT_NULL<!--{/if}--><!--{if $nullVar is not null}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'NOT_NULL') !== false && strpos($result, 'WRONG') === false, 'is not null 测试');

        // 测试 is array
        $template = '<!--{if $arrayVar is array}-->ARRAY<!--{/if}--><!--{if $nonArrayVar is array}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'ARRAY') !== false && strpos($result, 'WRONG') === false, 'is array 测试');

        // 测试 is not array
        $template = '<!--{if $nonArrayVar is not array}-->NOT_ARRAY<!--{/if}--><!--{if $arrayVar is not array}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'NOT_ARRAY') !== false && strpos($result, 'WRONG') === false, 'is not array 测试');

        // 测试 is object
        $template = '<!--{if $objectVar is object}-->OBJECT<!--{/if}--><!--{if $arrayVar is object}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'OBJECT') !== false && strpos($result, 'WRONG') === false, 'is object 测试');

        // 测试 is not object
        $template = '<!--{if $stringVar is not object}-->NOT_OBJECT<!--{/if}--><!--{if $objectVar is not object}-->WRONG<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'NOT_OBJECT') !== false && strpos($result, 'WRONG') === false, 'is not object 测试');

        // 测试链式语法：and
        $template = '<!--{if $arrayVar is array and is not empty}-->CHAIN_AND<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'CHAIN_AND') !== false, '链式语法 and 测试');

        // 测试链式语法：&&
        $template = '<!--{if $arrayVar is array && is not empty}-->CHAIN_AND2<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'CHAIN_AND2') !== false, '链式语法 && 测试');

        // 测试链式语法：or
        $template = '<!--{if $emptyArray is array or is empty}-->CHAIN_OR<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'CHAIN_OR') !== false, '链式语法 or 测试');

        // 测试链式语法：||
        $template = '<!--{if $emptyArray is array || is empty}-->CHAIN_OR2<!--{/if}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue(strpos($result, 'CHAIN_OR2') !== false, '链式语法 || 测试');

        // 测试混合写法：is 测试 + 函数调用（守卫修复后正确转换，rest 原样拼接）
        // 历史行为：整句放弃原样保留 → 非法 PHP；现应转换为 is_array(...) && !empty(...)
        $template = '<!--{if $arrayVar is array && !empty($arrayVar)}-->MIXED<!--{/if}-->';
        $code = Zpte::parse($template, $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($code, 'is_array($arrayVar) && !empty($arrayVar)') !== false, '混合写法（is 测试 + 函数调用）应正确转换');

        // 清理
        foreach (array('emptyVar', 'nullVar', 'arrayVar', 'nonEmptyVar', 'nonNullVar', 'nonArrayVar', 'emptyArray', 'objectVar', 'stringVar') as $key) {
            unset($GLOBALS[$key]);
        }
    }

    /**
     * 测试宏定义功能
     * 需要加载 macros 插件
     */
    public function testMacros()
    {
        // 加载宏定义插件
        require_once __DIR__ . '/../plugins/macros.php';

        // 测试场景1：基本宏定义和调用（字符串参数）
        $template = '<!--{macro name="formatDate" date="" format="Y-m-d"}-->{echo date($format, strtotime($date))}<!--{/macro}--><!--{call name="formatDate" date="2026-01-15" format="Y-m-d H:i:s"}-->';
        $result = $this->parseTemplate($template);
        // 应该包含格式化后的日期（date() 函数已执行）
        $this->assertTrue(strpos($result, '2026-01-15') !== false, '宏定义：基本调用（字符串参数）');

        // 测试场景2：变量参数
        $GLOBALS['postDate'] = '2026-01-15';
        $template = '<!--{macro name="formatDate2" date="" format="Y-m-d"}-->{echo date($format, strtotime($date))}<!--{/macro}--><!--{call name="formatDate2" date="$postDate" format="Y-m-d H:i:s"}-->';
        $code = Zpte::parse($template, $this->tplDir, $this->cacheDir);
        // 应该包含变量引用（在 PHP 代码中）
        $this->assertTrue(strpos($code, '$postDate') !== false, '宏定义：变量参数');
        unset($GLOBALS['postDate']);

        // 测试场景3：多个参数
        $template = '<!--{macro name="userCard" user="" showEmail="true"}--><div class="user-card"><h3>{$user[\'name\']}</h3><!--{if $showEmail == "true"}--><p>{$user[\'email\']}</p><!--{/if}--></div><!--{/macro}--><!--{call name="userCard" user="$currentUser" showEmail="false"}-->';
        $GLOBALS['currentUser'] = array('name' => 'Test User', 'email' => 'test@example.com');
        $result = $this->parseTemplate($template);
        // 应该包含用户卡片代码
        $this->assertTrue(strpos($result, 'user-card') !== false, '宏定义：多个参数');
        unset($GLOBALS['currentUser']);

        // 测试场景4：使用默认参数
        $template = '<!--{macro name="greet" name="Guest"}-->Hello, {$name}!<!--{/macro}--><!--{call name="greet"}-->';
        $result = $this->parseTemplate($template);
        // 应该包含默认参数值
        $this->assertTrue(strpos($result, 'Guest') !== false, '宏定义：使用默认参数');

        // 测试场景5：覆盖默认参数
        $template = '<!--{macro name="greet2" name="Guest"}-->Hello, {$name}!<!--{/macro}--><!--{call name="greet2" name="World"}-->';
        $result = $this->parseTemplate($template);
        // 应该包含覆盖的参数值
        $this->assertTrue(strpos($result, 'World') !== false && strpos($result, 'Guest') === false, '宏定义：覆盖默认参数');

        // 测试场景6：宏定义被移除（不输出到最终模板）
        $template = 'BEFORE<!--{macro name="test" param="value"}-->MACRO_CONTENT<!--{/macro}-->AFTER';
        $result = $this->parseTemplate($template);
        // 宏定义应该被移除
        $this->assertTrue(strpos($result, 'MACRO_CONTENT') === false, '宏定义：宏定义被移除');
        $this->assertTrue(strpos($result, 'BEFORE') !== false && strpos($result, 'AFTER') !== false, '宏定义：宏定义移除后保留其他内容');
    }

    /**
     * 测试宏 - 字符串参数在输出位置 {$param} 直接输出字面值
     *
     * 历史缺陷：字符串参数统一替换为带引号的 PHP 字面量，
     * 输出位置 {$title} 变成 {"Hi"}（连引号一起输出）。
     */
    public function testMacroStringParamOutput()
    {
        $template = '<!--{macro name="m3" title="Hi"}-->{$title}<!--{/macro}--><!--{call name="m3" title="Hi"}-->';
        $result = $this->parseTemplate($template);
        $this->assertTrue($result === 'Hi', '宏定义：字符串参数输出位置直接输出字面值；实际: ' . var_export($result, true));
    }

    /**
     * 测试宏 - 调用未定义的宏保留原样
     *
     * 历史缺陷：返回 $matches[0][0]（把整个标签替换成单个字符 "<"）。
     */
    public function testMacroUndefinedPreserved()
    {
        $template = 'BEFORE<!--{call name="not_exist"}-->AFTER';
        $result = $this->parseTemplate($template);
        $this->assertTrue($result === 'BEFORE<!--{call name="not_exist"}-->AFTER', '宏定义：未定义的宏调用保留原样；实际: ' . var_export($result, true));
    }

    /**
     * 测试 foreach-else - 非空数组（循环栈不得被 foreach 触碰）
     *
     * 历史缺陷（评审 S2）：foreach-else 复用了 loop-else 的弹栈代码，
     * 但 foreach 从不压栈——非空数组触发 array_pop(null) TypeError（PHP 8 致命）。
     */
    public function testForeachElseNonEmpty()
    {
        $GLOBALS['feItems'] = array('a', 'b');
        $template = '<!--{foreach $feItems AS $fi}-->[{$fi}]<!--{foreach-else}-->EMPTY<!--{/foreach}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue($result === '[a][b]', 'foreach-else 非空数组正常遍历；实际: ' . var_export($result, true));
        unset($GLOBALS['feItems']);
    }

    /**
     * 测试宏 - 变量参数在输出位置 {$param} 正常插值
     *
     * 历史缺陷（评审 S3）：变量参数拼进输出位置时多加了一个 $（{$$user}），编译 ParseError。
     */
    public function testMacroVariableParamOutput()
    {
        require_once __DIR__ . '/../plugins/macros.php';

        $GLOBALS['testTom'] = 'Tom';
        $template = '<!--{macro name="mv" user="$testTom"}-->Hello {$user}<!--{/macro}--><!--{call name="mv" user="$testTom"}-->';
        $result = $this->parseTemplate($template);

        $this->assertTrue($result === 'Hello Tom', '宏定义：变量参数输出位置正常插值；实际: ' . var_export($result, true));
        unset($GLOBALS['testTom']);
    }

    /**
     * 测试片段缓存 - 编译器世代失效（评审 #12 落地）
     *
     * 编译缓存有世代盐（引擎升级自动失效），片段缓存此前没有：升级引擎后
     * 片段缓存的渲染输出可能是旧编译逻辑生成的，只能靠 TTL 自然过期。
     * 现在片段缓存数据嵌入 compiler_version 字段：
     * - 世代不匹配（引擎升级）→ 失效重渲染并写入新世代
     * - 旧格式（无字段，升级前产物）→ 失效重渲染补齐
     * - 世代匹配 → 正常命中，不重渲染
     */
    /**
     * 测试 clearCache 编译产物缓存清理（v1.20.2 双门面 API）
     */
    public function testClearCache()
    {
        // 运行期临时模板目录（不往 examples/templates/ 落盘临时模板）
        $ccRoot = sys_get_temp_dir() . '/zpte_cc_tpl_' . uniqid() . '/';
        $ccTplDir = $ccRoot . 'tpl/';
        mkdir($ccTplDir, 0777, true);
        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $ccRoot,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $ccTplDir,
        );

        try {
            // 准备：两个模板各编译出产物
            file_put_contents($ccTplDir . 'cc_a.zpte.htm', 'A{$x}');
            file_put_contents($ccTplDir . 'cc_b.zpte.htm', 'B{$x}');
            Zpte::outString('cc_a.zpte.htm', $ccTplDir, $this->cacheDir, true, array('x' => 1));
            Zpte::outString('cc_b.zpte.htm', $ccTplDir, $this->cacheDir, true, array('x' => 2));

            $countArtifacts = function ($prefix) {
                $n = 0;
                $root = $this->cacheDir . 'zptec/';
                if (!is_dir($root)) {
                    return 0;
                }
                $rii = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
                );
                foreach ($rii as $f) {
                    if ($f->isFile() && strpos($f->getFilename(), $prefix) === 0) {
                        $n++;
                    }
                }
                return $n;
            };

            // 1. 按模板名清：只清 cc_a.zpte.htm 产物，cc_b 保留
            $beforeA = $countArtifacts('cc_a.zpte.htm.');
            $beforeB = $countArtifacts('cc_b.zpte.htm.');
            $n1 = Zpte::clearCache($this->cacheDir, 'cc_a.zpte.htm');
            $this->assertTrue($beforeA > 0 && $beforeB > 0, 'clearCache 前置：两模板均有产物');
            $this->assertTrue($n1 > 0, 'clearCache 按名清返回清除数 > 0');
            $this->assertTrue($countArtifacts('cc_a.zpte.htm.') === 0, 'clearCache 按名清后 cc_a 产物为 0');
            $this->assertTrue($countArtifacts('cc_b.zpte.htm.') === $beforeB, 'clearCache 按名清后 cc_b 产物保留');

            // 2. 全清
            $n2 = Zpte::clearCache($this->cacheDir);
            $this->assertTrue($n2 > 0 && $countArtifacts('cc_') === 0, 'clearCache 全清后 cc_ 产物为 0');

            // 3. 不存在目录返回 0
            $this->assertTrue(Zpte::clearCache('/nonexistent_zpte_dir_xyz/') === 0, 'clearCache 不存在目录返回 0');

            // 4. cacheDir 空回退 siteConf.tplCacheBaseDir
            file_put_contents($ccTplDir . 'cc_c.zpte.htm', 'C{$x}');
            Zpte::outString('cc_c.zpte.htm', $ccTplDir, $this->cacheDir, true, array('x' => 3));
            $n4 = Zpte::clearCache('');
            $this->assertTrue($n4 > 0 && $countArtifacts('cc_c.zpte.htm.') === 0, 'clearCache 空 cacheDir 回退 siteConf 清理');

            // 5. 双门面：Zpte::clearCache 同能
            file_put_contents($ccTplDir . 'cc_d.zpte.htm', 'D{$x}');
            Zpte::outString('cc_d.zpte.htm', $ccTplDir, $this->cacheDir, true, array('x' => 4));
            $n5 = Zpte::clearCache($this->cacheDir, 'cc_d.zpte.htm');
            $this->assertTrue($n5 > 0 && $countArtifacts('cc_d.zpte.htm.') === 0, 'Zpte::clearCache 双门面同能');
        } finally {
            if ($originalSiteConf !== null) {
                $GLOBALS['siteConf'] = $originalSiteConf;
            } else {
                unset($GLOBALS['siteConf']);
            }
            $this->rmdir($ccRoot);
        }
    }

    public function testFragmentCacheGenerationInvalidation()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';

        $testCacheDir = sys_get_temp_dir() . '/zpte_frag_gen_' . uniqid() . '/';
        mkdir($testCacheDir, 0777, true);

        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $testCacheDir,
            'tplDir' => $this->tplDir,
        );

        $template = '<!--{cache key="gen1" time="60"}-->G1<!--{/cache}-->';
        $code = Zpte::parse($template, $this->tplDir, $testCacheDir);

        // 首次渲染：miss，写入缓存
        ob_start();
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        ob_get_clean();

        // 找到片段缓存文件
        $fragDir = $testCacheDir . 'fragments/';
        $fragFiles = glob($fragDir . '*.cache');
        if (empty($fragFiles)) {
            $fragFiles = glob($fragDir . '*');
        }
        $this->assertTrue(!empty($fragFiles), '片段缓存文件应已生成');
        $fragFile = $fragFiles[0];

        // 断言 1：缓存数据嵌入 compiler_version 字段且为当前世代
        $data = zpte_fragment_unserialize(file_get_contents($fragFile));
        $this->assertTrue(is_array($data) && isset($data['compiler_version']) && $data['compiler_version'] === ZPTE_COMPILER_VERSION,
            '片段缓存数据应嵌入当前编译器世代');

        // 二次渲染：世代匹配，正常命中
        ob_start();
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        ob_get_clean();

        // 断言 2：模拟引擎升级（世代改为旧值）→ 应失效重渲染并写入当前世代
        $data = zpte_fragment_unserialize(file_get_contents($fragFile));
        $data['compiler_version'] = '0.0.0-legacy';
        file_put_contents($fragFile, serialize($data));
        ob_start();
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $out = ob_get_clean();
        $this->assertTrue(strpos($out, 'G1') !== false, '世代不匹配时应失效重渲染（输出正确内容）');
        $data2 = zpte_fragment_unserialize(file_get_contents($fragFile));
        $this->assertTrue(isset($data2['compiler_version']) && $data2['compiler_version'] === ZPTE_COMPILER_VERSION,
            '失效重渲染后应写入当前世代');

        // 断言 3：模拟升级前旧格式（无 compiler_version 字段）→ 应失效重渲染补齐
        $data3 = zpte_fragment_unserialize(file_get_contents($fragFile));
        unset($data3['compiler_version']);
        file_put_contents($fragFile, serialize($data3));
        ob_start();
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        ob_get_clean();
        $data4 = zpte_fragment_unserialize(file_get_contents($fragFile));
        $this->assertTrue(isset($data4['compiler_version']) && $data4['compiler_version'] === ZPTE_COMPILER_VERSION,
            '旧格式缓存（无世代字段）应失效重渲染并补齐世代字段');

        if ($originalSiteConf !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf;
        } else {
            unset($GLOBALS['siteConf']);
        }
        $this->rmdir($testCacheDir . 'fragments');
        $this->rmdir($testCacheDir);
    }

    /**
     * 测试片段缓存 - 块后紧跟指令时正常渲染
     *
     * 历史缺陷（评审 S4）：静态文本转义发生在片段缓存后处理之后，
     * 后处理替换出的运行时代码被当作静态文本转义，编译 ParseError。
     */
    public function testFragmentCacheFollowedByDirective()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';

        $testCacheDir = sys_get_temp_dir() . '/zpte_frag_s4_' . uniqid() . '/';
        mkdir($testCacheDir, 0777, true);

        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $testCacheDir,
            'tplDir' => $this->tplDir,
        );

        $template = '<!--{cache key="s4" time="60"}-->FRAG<!--{/cache}--><!--{if true}-->A<!--{/if}-->';
        $code = Zpte::parse($template, $this->tplDir, $testCacheDir);

        $parseOk = true;
        $out = '';
        try {
            ob_start();
            eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
            $out = ob_get_clean();
        } catch (Throwable $e) {
            $parseOk = false;
            ob_end_clean();
        }

        $this->assertTrue($parseOk, '片段缓存：块后紧跟指令编译产物语法合法');
        $this->assertTrue(strpos($out, 'FRAG') !== false && strpos($out, 'A') !== false, '片段缓存：块后指令正常渲染；实际: ' . var_export($out, true));

        if ($originalSiteConf !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf;
        } else {
            unset($GLOBALS['siteConf']);
        }
        $this->rmdir($testCacheDir . 'fragments');
        $this->rmdir($testCacheDir);
    }

    /**
     * 测试模板片段缓存功能
     * 需要加载 fragment-cache 插件
     */
    public function testFragmentCache()
    {
        // 加载片段缓存插件
        require_once __DIR__ . '/../plugins/fragment-cache.php';

        // 测试场景1：基本缓存功能（字符串 key）
        // 使用固定的缓存目录，确保两次调用使用同一个目录
        $testCacheDir = realpath(sys_get_temp_dir()) . '/zpte_fragment_cache_test_' . uniqid() . '/';
        mkdir($testCacheDir, 0777, true);
        $fragmentCacheDir = $testCacheDir . 'fragments/';

        // 设置固定的缓存目录
        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $testCacheDir,
            'tplDir' => $this->tplDir,
        );

        $template = '<!--{cache key="test1" time="60"}--><p>Cache Content: {$testVar}</p><!--{/cache}-->';

        // 第一次执行，应该生成缓存并输出内容
        $tempFile = tempnam(sys_get_temp_dir(), 'zpte_test_') . '.htm';
        file_put_contents($tempFile, $template);
        $tplDir = realpath(dirname($tempFile)) . '/';
        $GLOBALS['testVar'] = 'Value1';
        $code1 = Zpte::parse($template, $tplDir, $testCacheDir);
        ob_start();
        extract($this->extractTemplateVarsForTest());
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code1 : $code1);
        $result1 = ob_get_clean();
        unlink($tempFile);
        $this->assertTrue(strpos($result1, 'Cache Content: Value1') !== false, '片段缓存：基本功能（第一次执行）');

        // 第二次执行，应该从缓存读取
        $tempFile2 = tempnam(sys_get_temp_dir(), 'zpte_test_') . '.htm';
        file_put_contents($tempFile2, $template);
        $tplDir2 = realpath(dirname($tempFile2)) . '/';
        $GLOBALS['testVar'] = 'Value2';
        $code2 = Zpte::parse($template, $tplDir2, $testCacheDir);
        ob_start();
        extract($this->extractTemplateVarsForTest());
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code2 : $code2);
        $result2 = ob_get_clean();
        unlink($tempFile2);
        // 应该还是 Value1（从缓存读取）
        $this->assertTrue(strpos($result2, 'Cache Content: Value1') !== false, '片段缓存：从缓存读取');
        $this->assertTrue(strpos($result2, 'Value2') === false, '片段缓存：缓存生效，不执行新内容');

        // 清理缓存
        if (is_dir($fragmentCacheDir)) {
            $this->rmdir($fragmentCacheDir);
        }
        if (is_dir($testCacheDir)) {
            $this->rmdir($testCacheDir);
        }
        unset($GLOBALS['testVar']);

        // 恢复原有的 siteConf
        if ($originalSiteConf !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf;
        } else {
            unset($GLOBALS['siteConf']);
        }

        // 测试场景2：变量 key
        $GLOBALS['cacheKey'] = 'dynamic_key';
        $GLOBALS['testVar'] = 'Value3';
        $template = '<!--{cache key="$cacheKey" time="60"}--><p>Dynamic Key: {$testVar}</p><!--{/cache}-->';
        $result = $this->parseTemplate($template);
        // 应该包含内容
        $this->assertTrue(strpos($result, 'Dynamic Key: Value3') !== false, '片段缓存：变量 key');
        unset($GLOBALS['cacheKey'], $GLOBALS['testVar']);

        // 测试场景3：变量 time
        $GLOBALS['cacheTime'] = 120;
        $GLOBALS['testVar'] = 'Value4';
        $template = '<!--{cache key="test3" time="$cacheTime"}--><p>Variable Time: {$testVar}</p><!--{/cache}-->';
        $code = Zpte::parse($template, $this->tplDir, $this->cacheDir);
        // 应该包含变量 time
        $this->assertTrue(strpos($code, '$cacheTime') !== false, '片段缓存：变量 time');
        unset($GLOBALS['cacheTime'], $GLOBALS['testVar']);

        // 测试场景4：默认 time（3600秒）
        $template = '<!--{cache key="test4"}--><p>Default Time</p><!--{/cache}-->';
        $code = Zpte::parse($template, $this->tplDir, $this->cacheDir);
        // 应该包含默认时间 3600
        $this->assertTrue(strpos($code, '3600') !== false, '片段缓存：默认 time');

        // 测试场景5：缓存目录自动创建
        $testCacheDir5 = realpath(sys_get_temp_dir()) . '/zpte_fragment_cache_test5_' . uniqid() . '/';
        // 确保目录不存在
        if (is_dir($testCacheDir5)) {
            $this->rmdir($testCacheDir5);
        }
        $fragmentCacheDir5 = $testCacheDir5 . 'fragments/';

        // 设置缓存目录
        $originalSiteConf5 = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $testCacheDir5,
            'tplDir' => $this->tplDir,
        );

        $template = '<!--{cache key="test5" time="60"}--><p>Auto Create Dir</p><!--{/cache}-->';
        $tempFile = tempnam(sys_get_temp_dir(), 'zpte_test_') . '.htm';
        file_put_contents($tempFile, $template);
        $tplDir = realpath(dirname($tempFile)) . '/';
        $code = Zpte::parse($template, $tplDir, $testCacheDir5);
        ob_start();
        extract($this->extractTemplateVarsForTest());
        eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        ob_get_clean();
        unlink($tempFile);

        // 缓存目录应该被创建
        $this->assertTrue(is_dir($fragmentCacheDir5), '片段缓存：自动创建缓存目录');

        // 清理
        if (is_dir($fragmentCacheDir5)) {
            $this->rmdir($fragmentCacheDir5);
        }
        if (is_dir($testCacheDir5)) {
            $this->rmdir($testCacheDir5);
        }

        // 恢复原有的 siteConf
        if ($originalSiteConf5 !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf5;
        } else {
            unset($GLOBALS['siteConf']);
        }
    }

    /**
     * 测试片段缓存 - 不同模板共用 key 不得串内容
     *
     * 历史缺陷：缓存键只含 md5($tplDir) 不含模板标识，
     * 两个模板用相同 key="shared" 时 B 页面会渲染出 A 页面的片段内容。
     */
    public function testFragmentCacheKeyIsolatedPerTemplate()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';

        $testCacheDir = sys_get_temp_dir() . '/zpte_frag_iso_' . uniqid() . '/';
        mkdir($testCacheDir, 0777, true);

        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $testCacheDir,
            'tplDir' => $this->tplDir,
        );

        $renderOne = function ($tpl) use ($testCacheDir) {
            $tempFile = tempnam(sys_get_temp_dir(), 'zpte_frag_') . '.htm';
            file_put_contents($tempFile, $tpl);
            $tplDir = realpath(dirname($tempFile)) . '/';
            $GLOBALS['siteConf']['tplDir'] = $tplDir;
            $GLOBALS['siteConf']['tplBaseDir'] = dirname($tplDir);
            $code = Zpte::parse($tpl, $tplDir, $testCacheDir, basename($tempFile));
            ob_start();
            eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
            $out = ob_get_clean();
            unlink($tempFile);
            return $out;
        };

        $outA = $renderOne('A<!--{cache key="shared" time="60"}-->内容A<!--{/cache}-->');
        $outB = $renderOne('B<!--{cache key="shared" time="60"}-->内容B<!--{/cache}-->');

        $this->assertTrue(strpos($outB, '内容B') !== false, '片段缓存：不同模板共用 key 不得串内容（B 应输出自己的内容）；实际: ' . var_export($outB, true));

        // 清理
        if ($originalSiteConf !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf;
        } else {
            unset($GLOBALS['siteConf']);
        }
        $this->rmdir($testCacheDir . 'fragments');
        $this->rmdir($testCacheDir);
    }

    /**
     * 测试片段缓存 - 前置文本含大写 Z 时运行时代码仍作为 PHP 执行
     *
     * 历史缺陷：后处理定位 heredoc 的正则用 [^Z]*? 限制跨段，
     * 同一 heredoc 段内标记之前出现大写字母 Z（如 "Zandy"）时匹配失败，
     * 回退为在 heredoc 内部直接替换标记——运行时缓存代码变成字面文本输出，
     * 片段缓存完全不工作（缓存文件永远不会生成）。
     * 行为断言：渲染后 fragments 目录必须出现缓存文件。
     */
    public function testFragmentCacheContentWithUppercaseZ()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';

        $testCacheDir = sys_get_temp_dir() . '/zpte_frag_z_' . uniqid() . '/';
        mkdir($testCacheDir, 0777, true);

        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $testCacheDir,
            'tplDir' => $this->tplDir,
        );

        // 缓存块之前的静态文本含大写 Z（同一 heredoc 段内）
        $template = 'Zandy 站点标题<!--{cache key="ztest" time="60"}-->片段X内容<!--{/cache}-->';
        $code = Zpte::parse($template, $this->tplDir, $testCacheDir);

        $out = '';
        try {
            ob_start();
            eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
            $out = ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            $this->assertTrue(false, '片段缓存：含 Z 文本编译产物语法合法；异常: ' . $e->getMessage());
        }

        $this->assertTrue(strpos($out, 'Zandy 站点标题') !== false && strpos($out, '片段X内容') !== false, '片段缓存：含 Z 文本完整渲染；实际: ' . var_export($out, true));

        // 行为断言：片段缓存运行时代码必须作为 PHP 执行（生成缓存文件），而不是字面输出
        $fragFiles = glob($testCacheDir . 'fragments/*');
        $this->assertTrue(!empty($fragFiles), '片段缓存：渲染后必须生成缓存文件（运行时代码不得沦为字面文本）；实际生成: ' . count($fragFiles) . ' 个');

        // 清理
        if ($originalSiteConf !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf;
        } else {
            unset($GLOBALS['siteConf']);
        }
        foreach ($fragFiles as $ff) {
            unlink($ff);
        }
        $this->rmdir($testCacheDir . 'fragments');
        $this->rmdir($testCacheDir);
    }

    /**
     * 测试片段缓存 - 块内含 loop 等指令时正常编译渲染
     *
     * 历史缺陷：块内容解析后是"静态文本 + PHP 代码"混合段，
     * 后处理对非 echo <<< 开头的内容二次包装 heredoc，导致编译必然 Parse error（整页 halt）。
     */
    public function testFragmentCacheWithDirectiveInside()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';

        $testCacheDir = sys_get_temp_dir() . '/zpte_frag_loop_' . uniqid() . '/';
        mkdir($testCacheDir, 0777, true);

        $originalSiteConf = isset($GLOBALS['siteConf']) ? $GLOBALS['siteConf'] : null;
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $testCacheDir,
            'tplDir' => $this->tplDir,
        );

        $GLOBALS['fragItems'] = array('1', '2');
        $template = 'Y<!--{cache key="k1" time="60"}-->Z<!--{loop $fragItems AS $fi}-->[{$fi}]<!--{/loop}--><!--{/cache}-->';
        $code = Zpte::parse($template, $this->tplDir, $testCacheDir);

        $parseOk = true;
        $out = '';
        try {
            ob_start();
            extract($this->extractTemplateVarsForTest());
            eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
            $out = ob_get_clean();
        } catch (Throwable $e) {
            $parseOk = false;
            ob_end_clean();
        }

        $this->assertTrue($parseOk, '片段缓存：块内含指令时编译产物语法合法');
        $this->assertTrue(strpos($out, '[1]') !== false && strpos($out, '[2]') !== false, '片段缓存：块内 loop 正常渲染；实际: ' . var_export($out, true));

        unset($GLOBALS['fragItems']);
        if ($originalSiteConf !== null) {
            $GLOBALS['siteConf'] = $originalSiteConf;
        } else {
            unset($GLOBALS['siteConf']);
        }
        $this->rmdir($testCacheDir . 'fragments');
        $this->rmdir($testCacheDir);
    }

    /**
     * 辅助方法：提取测试用的模板变量
     */
    private function extractTemplateVarsForTest()
    {
        // 提取所有全局变量（用于测试）
        $vars = array();
        foreach ($GLOBALS as $key => $value) {
            if ($key !== 'GLOBALS' && $key !== '_SERVER' && $key !== '_GET' && $key !== '_POST' &&
                $key !== '_FILES' && $key !== '_COOKIE' && $key !== '_SESSION' && $key !== '_ENV' &&
                $key !== 'HTTP_RAW_POST_DATA' && $key !== 'http_response_header' &&
                $key !== 'argc' && $key !== 'argv' && $key !== 'siteConf') {
                $vars[$key] = $value;
            }
        }
        return $vars;
    }

    /**
     * 辅助方法：递归删除目录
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
     * 断言方法
     */
    /**
     * 运行所有测试
     */
    public function runAll()
    {
        echo "========================================\n";
        echo "Zpte 基本功能单元测试\n";
        echo "========================================\n\n";

        // 确保 siteConf 已设置（可能被之前的测试清理了）
        $tplBaseDir = dirname($this->tplDir);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $tplBaseDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );

        $this->testVariableOutput();
        $this->testTimeFunctions();
        $this->testConstants();
        $this->testConstantUndefinedSafe();
        $this->testEchoExpression();
        $this->testLang();
        $this->testLoop();
        $this->testForLoop();
        $this->testForElse();
        $this->testForeachLoop();
        $this->testIfCondition();
        $this->testSwitch();
        $this->testClearCache();
        $this->testTemplateInclude();
        $this->testLegacyHtmSuffixCompatibility();
        $this->testZpteSuffixNativeResolution();
        $this->testTempTplTestsLeaveNoSiteConfWhenInitiallyUnset();
        $this->testTemplateComment();
        $this->testPhpBlock();
        $this->testSetVariable();
        $this->testInclude();
        $this->testIncludeOnce();
        $this->testLangDemo();
        $this->testLoopIndexDemo();
        $this->testLoopElse();
        $this->testStaticTextDollarAndBackslashPreserved();
        $this->testForeachElse();
        $this->testForeachElseNonEmpty();
        $this->testMacroVariableParamOutput();
        $this->testFragmentCacheFollowedByDirective();
        $this->testFragmentCacheGenerationInvalidation();
        $this->testBreakCase();
        $this->testContinue();
        $this->testSwitchWithExpression();
        $this->testSwitchWithParenExpression();
        $this->testSwitchBreakCaseFallThrough();
        $this->testSwitchBreakDefaultFallThrough();
        $this->testSwitchCaseOnly();
        $this->testSwitchDefaultOnly();
        $this->testContinueInLoop();
        $this->testTruncateUtf8();
        $this->testFilterChain();
        $this->testTemplateTests();
        $this->testMacros();
        $this->testMacroStringParamOutput();
        $this->testMacroUndefinedPreserved();
        $this->testFragmentCache();
        $this->testFragmentCacheKeyIsolatedPerTemplate();
        $this->testFragmentCacheContentWithUppercaseZ();
        $this->testFragmentCacheWithDirectiveInside();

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
    $test = new BasicFeaturesTest();
    $result = $test->runAll();
    // 恢复 error_reporting
    error_reporting($oldErrorReporting);
    exit($result ? 0 : 1);
}
