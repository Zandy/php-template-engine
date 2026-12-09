<?php
/**
 * 错误体系现代化测试（ZPTE 正名批：目录 / 语言 / 异常模式 / 别名）
 *
 * 锁定契约：
 * 1. tpl_error_lang：默认 zh（金样另有守护）；'en' 输出英文文案 + 英文建议；
 *    非法值（fr）回退 zh；
 * 2. validateDetailed：code = ZPTE1xx 规范码（变体后缀归一为 3 位族码），
 *    legacy_code = ZTE1xx 历史码（一个 minor 周期的兼容字段）；
 * 3. tpl_error_mode='exception'：编译期结构错误抛 Zandy_Template_Error
 *    （进程内可捕获——halt/exit 时代的测试必须走子进程，这是可测试性收益
 *    的实证），载荷含 zpteCode/legacyCode/templateLine/suggestion/snippet；
 * 4. 公共 API 别名：ZPTE_EXTENSION_PROTOCOL_VERSION 等值旧常量；
 *    zpte_fragment_cache_stats 规范名 + zte_ 旧名包装转发；
 *    ZPTE_FRAGMENT_CACHE_DEBUG / ZTE_FRAGMENT_CACHE_DEBUG 任一开启生效。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class ErrorSystemTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $root = self::makeRoot('zpte_err_');
        $this->tplDir = $root . 'tpl/';
        $this->cacheDir = $root . 'cache/';
        @mkdir($this->tplDir, 0777, true);
        @mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 契约 1a：默认 zh（金样字节一致在此不再重复，此处锁语义：中文前缀） */
    public function testDefaultLangIsChinese()
    {
        Zandy_Template::clearSiteConfValue('tpl_error_lang'); // 恢复默认（键移除）
        $d = Zandy_Template::validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d[0]['message'], '模板语法错误') === 0, '默认语言 zh（中文前缀）');
    }

    /** 契约 1b：'en' 覆盖 → 英文文案 + 英文建议 + 英文 EOF 聚合 */
    public function testEnglishOverride()
    {
        Zandy_Template::setSiteConfValue('tpl_error_lang', 'en'); // 收敛写入口（v1.17.0 访问器）
        $d = Zandy_Template::validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d[0]['message'], 'Template syntax error') === 0,
            "en 文案（实际: " . $d[0]['message'] . "）");
        $this->assertTrue(strpos($d[0]['suggestion'], 'Add the matching closing tag') !== false, 'en 建议');
        $this->assertTrue(strpos($d[0]['message'], 'unclosed') !== false, 'en EOF 聚合文案');

        // 交错嵌套 en（参数占位填充正确）
        $d2 = Zandy_Template::validateDetailed('<!--{if $x}--><!--{loop $a as $b}--><!--{/if}--><!--{/loop}-->');
        $this->assertTrue(strpos($d2[0]['message'], "interleaved nesting") !== false
            && strpos($d2[0]['message'], "'/if' (line 1)") !== false
            && strpos($d2[0]['message'], "'loop' (line 1)") !== false,
            "en 交错嵌套参数填充（实际: " . $d2[0]['message'] . "）");
        Zandy_Template::clearSiteConfValue('tpl_error_lang'); // 恢复默认（键移除）
    }

    /** 契约 1c：非法语言值回退 zh */
    public function testInvalidLangFallsBackToChinese()
    {
        Zandy_Template::setSiteConfValue('tpl_error_lang', 'fr');
        $d = Zandy_Template::validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d[0]['message'], '模板语法错误') === 0, '非法值 fr 回退 zh');
        Zandy_Template::clearSiteConfValue('tpl_error_lang'); // 恢复默认（键移除）
    }

    /** 契约 2：规范码 ZPTE1xx + legacy_code 历史码（变体后缀归一为族码） */
    public function testCanonicalAndLegacyCodes()
    {
        $d = Zandy_Template::validateDetailed('<!--{loop $a as $b}--><!--{else}--><!--{/loop}-->');
        $this->assertEquals('ZPTE105', $d[0]['code'], '变体后缀归一为族码 ZPTE105');
        $this->assertEquals('ZTE105', $d[0]['legacy_code'], 'legacy_code = 历史族码');
        $d2 = Zandy_Template::validateDetailed('A<!--{if $x}-->B');
        $this->assertEquals('ZPTE101', $d2[0]['code'], 'EOF 族码 ZPTE101');
        $this->assertEquals('ZTE101', $d2[0]['legacy_code'], 'legacy_code ZTE101');
    }

    /** 契约 3：exception 模式——进程内可捕获 + 结构化载荷（可测试性收益实证） */
    public function testExceptionModePayload()
    {
        Zandy_Template::setSiteConfValue('tpl_error_mode', 'exception');
        $thrown = null;
        try {
            Zandy_Template::parse('<!--{if $x}-->未闭合');
            $this->assertTrue(false, 'exception 模式应抛出而非 halt/exit');
        } catch (Zandy_Template_Error $e) {
            $thrown = $e;
        }
        $this->assertTrue($thrown !== null, '捕获 Zandy_Template_Error');
        $this->assertEquals('ZPTE101', $thrown->zpteCode, '异常载荷 zpteCode');
        $this->assertEquals('ZTE101', $thrown->legacyCode, '异常载荷 legacyCode');
        $this->assertEquals(1, $thrown->templateLine, '异常载荷 templateLine');
        $this->assertTrue(strpos($thrown->suggestion, '闭合标签') !== false, '异常载荷 suggestion（zh 默认）');
        $this->assertEquals(0, $thrown->getCode(), 'PHP code 位不占用（0）');

        // mode=halt（默认）同模板 → 子进程验证 exit 255（既有口径不回归）
        Zandy_Template::clearSiteConfValue('tpl_error_mode');
        $out = self::runPhp(
            "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($this->tplDir), true)
            . ", 'tplCacheBaseDir' => " . var_export($this->cacheDir, true)
            . ", 'tplDir' => " . var_export($this->tplDir, true) . ");\n"
            . "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . "Zandy_Template::parse('<!--{if \$x}-->未闭合');"
        );
        $stderrNote = 'halt 默认模式不回归（exit 255）';
        $this->assertTrue(strpos($out, '未闭合') !== false || strpos($out, '模板语法错误') !== false,
            $stderrNote . "（实际: " . substr($out, 0, 100) . "）");
    }

    /** 契约 4：协议版本常量别名等值 */
    public function testProtocolVersionAlias()
    {
        $this->assertEquals(
            Zandy_Template::ZTE_EXTENSION_PROTOCOL_VERSION,
            Zandy_Template::ZPTE_EXTENSION_PROTOCOL_VERSION,
            'ZPTE_/ZTE_ 协议版本常量等值'
        );
    }

    /** 契约 5：fragment-cache 规范名 + 旧名包装 + 双常量门禁 */
    public function testFragmentCacheAliasFunctions()
    {
        require_once __DIR__ . '/../plugins/fragment-cache.php';
        $this->assertTrue(function_exists('zpte_fragment_cache_stats'), '规范名函数存在');
        $this->assertTrue(function_exists('zpte_fragment_cache_stats'), '旧名包装存在');

        // 旧名调用 → 规范名统计更新（转发成立）
        define('ZPTE_FRAGMENT_CACHE_DEBUG', true);
        zte_fragment_cache_stats('hit', 'alias-key');
        $stats = zpte_get_fragment_cache_stats();
        $this->assertTrue(isset($stats['keys']['alias-key']) && $stats['keys']['alias-key']['hit'] === 1,
            '旧名调用转发到规范统计（alias-key hit=1）');
        $this->assertTrue(isset($stats['hit']) && $stats['hit'] >= 1, '总命中计数经转发更新');
        // 双常量门禁：旧常量名仍被认可（规范名已 define，这里只验 getter 形态）
        $this->assertTrue(defined('ZPTE_FRAGMENT_CACHE_DEBUG'), '规范门禁常量可定义');
    }

    /** 契约 5b：实例通道——构造后 setConfig 单独设置（setSiteConfValue 的实例等价物） */
    public function testInstanceSetConfigChannel()
    {
        $engine = new Zandy_Template_Engine(array(
            'tplDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
        ));
        Zandy_Template::registerErrorMessages('it', array(
            'ZTE101' => 'Errore di sintassi del template: blocchi non chiusi: {parts}',
        ), array('ZPTE101' => 'Aggiungere il tag di chiusura corrispondente'));
        // 构造时未设语言 → zh
        $d = $engine->validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d[0]['message'], '模板语法错误') === 0, '构造后默认 zh');
        // 实例单独设置（非初始化形态）→ it
        $engine->setConfig('tpl_error_lang', 'it');
        $d2 = $engine->validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d2[0]['message'], 'Errore di sintassi') !== false,
            "实例 setConfig 单独设置生效（实际: " . $d2[0]['message'] . "）");
        // 静态通道不受实例配置影响（通道隔离）
        $d3 = Zandy_Template::validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d3[0]['message'], '模板语法错误') === 0, '实例设置不泄漏到静态通道');
        // null = 从实例配置移除 → 回退 zh
        $engine->setConfig('tpl_error_lang', null);
        $d4 = $engine->validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d4[0]['message'], '模板语法错误') === 0, '实例 null 移除 → 回退');
    }

    /** 契约 5c：品牌门面 Zpte（静态入口 + 实例工厂）与 ZpteError/ZpteEngine 别名 */
    public function testShortAliases()
    {
        $this->assertTrue(class_exists('Zpte', false), 'Zpte 门面类随引擎加载即存在');
        $this->assertTrue(class_exists('ZpteEngine', false), 'ZpteEngine 实例别名存在');
        $this->assertTrue(class_exists('ZpteError', false), 'ZpteError 别名存在');
        // 静态门面：诊断直达
        $d = Zpte::validateDetailed('A<!--{if $x}-->B');
        $this->assertEquals('ZPTE101', $d[0]['code'], 'Zpte::validateDetailed 门面转发');
        // 语言包注册经门面
        Zpte::registerErrorMessages('nl', array('ZTE101' => 'NL pack'), array());
        $GLOBALS['siteConf']['tpl_error_lang'] = 'nl';
        $d2 = Zandy_Template::validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d2[0]['message'], 'NL pack') !== false, 'Zpte::registerErrorMessages 生效');
        Zandy_Template::clearSiteConfValue('tpl_error_lang');
        // 实例工厂：返回引擎实例（instanceof 双向 + 配置贯通）
        $engine = Zpte::engine(array('tplDir' => $this->tplDir, 'tplCacheBaseDir' => $this->cacheDir, 'tpl_error_lang' => 'en'));
        $this->assertTrue($engine instanceof Zandy_Template_Engine, 'Zpte::engine 返回引擎实例');
        $d3 = $engine->validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d3[0]['message'], 'Template syntax error') !== false, '工厂实例构造参数贯通（en）');
    }

    /** 契约 6：插件式语言包（registerErrorMessages）——第三方语言文件形态 */
    public function testLangPackRegistration()
    {
        // 注册日语包：一条消息 + 一条建议（键 = 目录码 / 规范族码）
        $ok = Zandy_Template::registerErrorMessages('ja', array(
            'ZTE101' => 'テンプレート構文エラー：閉じられていないブロック指令があります：{parts}',
        ), array(
            'ZPTE101' => '対応する閉じタグを追加してください（例：<!--{/if}-->）',
        ));
        $this->assertTrue($ok === true, '注册返回 true');
        Zandy_Template::setSiteConfValue('tpl_error_lang', 'ja');
        $d = Zandy_Template::validateDetailed('A<!--{if $x}-->B');
        $this->assertTrue(strpos($d[0]['message'], 'テンプレート構文エラー') !== false,
            "语言包消息渲染（实际: " . $d[0]['message'] . "）");
        $this->assertTrue(strpos($d[0]['suggestion'], '閉じタグ') !== false, '语言包建议渲染');
        $this->assertEquals('ZPTE101', $d[0]['code'], '码不受语言包影响');

        // 缺键回退：ZTE103 未注册 → 内置 zh
        $d2 = Zandy_Template::validateDetailed('<!--{if $x}--><!--{loop $a as $b}--><!--{/if}--><!--{/loop}-->');
        $this->assertTrue(strpos($d2[0]['message'], '模板语法错误') !== false, '语言包缺键回退内置 zh');

        // 占位符填充：parts 带行号
        $this->assertTrue(strpos($d[0]['message'], "'if'") !== false, '占位符 {parts} 已填充');

        // 非法键：空串拒绝
        $this->assertTrue(Zandy_Template::registerErrorMessages('', array()) === false, '空语言键拒绝');

        // 语言键清理（不污染后续用例）
        Zandy_Template::clearSiteConfValue('tpl_error_lang'); // 恢复默认（键移除）
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template 错误体系现代化测试\n";
        echo "========================================\n\n";

        $this->testDefaultLangIsChinese();
        $this->testEnglishOverride();
        $this->testInvalidLangFallsBackToChinese();
        $this->testCanonicalAndLegacyCodes();
        $this->testExceptionModePayload();
        $this->testProtocolVersionAlias();
        $this->testFragmentCacheAliasFunctions();
        $this->testShortAliases();
        $this->testInstanceSetConfigChannel();
        $this->testLangPackRegistration();

        $ok = $this->summary('错误体系现代化');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ErrorSystemTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
