<?php
/**
 * 延迟交付进阶模式（script / event / esi）测试
 *
 * 守护 v1.22.0 Task 3：
 * - script：默认禁用；显式开启 + CSP nonce 转义；防 </script> / <!-- / U+2028 / U+2029 逃逸；
 *   非法 UTF-8（json_encode===false）fail-closed 不输出脚本；
 * - event：强制 emitHead=false（独立 SSE 端点）；SSE 帧格式 + zpte-done 结束帧；
 * - esi：HMAC 含 exp 签名 URL 发射（ENT_QUOTES 转义），源站零入队；验签通过/篡改/过期/白名单拒绝；
 * - 非白名单 defer 值保持旧自定义属性语义，不进入延迟编译。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/component.php';
require_once __DIR__ . '/../plugins/component-defer.php';

class ComponentDeferModesTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_dm_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
            'tplDir' => $this->root . 'tpl/',
        );
    }

    public function run()
    {
        $this->assertTrue(function_exists('zpte_defer_sign_esi_params') && function_exists('zpte_defer_verify_esi_params'),
            'ESI 签名与验签函数已定义');
        if (!function_exists('zpte_defer_sign_esi_params')) {
            return $this->summary('延迟交付进阶模式');
        }

        // ① script 默认禁用：不输出 <script>
        self::writeTemplate($this->root, 'slow_s.htm', '<b>SAFE</b>');
        self::writeTemplate($this->root, 'p_s.htm', '<div id="zpte-defer-x">旧</div><!--{component name="slow_s.htm" defer="script"}--><!--{/component}-->');
        $chunksOff = array();
        foreach (Zpte::stream('p_s.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $chunksOff[] = $c;
        }
        $this->assertTrue(strpos(implode('', $chunksOff), '<script') === false,
            'script 模式未显式开启 tpl_defer_allow_script 时零脚本输出');

        // ② script 显式开启 + XSS 负面对照（</script> / <!-- / U+2028 / U+2029 / nonce 转义）
        $GLOBALS['siteConf']['tpl_defer_allow_script'] = true;
        $GLOBALS['siteConf']['tpl_defer_csp_nonce'] = 'abc"<>123';
        self::writeTemplate($this->root, 'xss_s.htm', '</script><script>alert(1)</script><!--' . "\xe2\x80\xa8" . "\xe2\x80\xa9" . '尾');
        self::writeTemplate($this->root, 'p_xss.htm', '<!--{component name="xss_s.htm" defer="script"}-->默认<!--{/component}-->');
        $chunksX = array();
        foreach (Zpte::stream('p_xss.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $chunksX[] = $c;
        }
        $scriptBlock = isset($chunksX[1]) ? $chunksX[1] : '';
        preg_match('/<div id="([^"]+)">/', $chunksX[0], $mDiv);
        preg_match('/getElementById\("([^"]+)"\)/', $scriptBlock, $mJs);
        $this->assertTrue(isset($mDiv[1], $mJs[1]) && $mDiv[1] === $mJs[1],
            'P1：编译器真实首屏占位 id 与回填脚本 domId 严格一致（div=' . (isset($mDiv[1]) ? $mDiv[1] : '?') . '；js=' . (isset($mJs[1]) ? $mJs[1] : '?') . '）');
        $this->assertTrue(strpos($scriptBlock, '<script') === 0, 'script 开启后阶段 2 产出 script 块');
        $inner = preg_replace('/^<script[^>]*>|<\/script>$/', '', $scriptBlock);
        $this->assertTrue(strpos($inner, '</script>') === false && strpos($inner, '<!--') === false,
            'script 块内 </script> 与 <!-- 已全 HEX 转义无逃逸');
        $this->assertTrue(strpos($scriptBlock, "\xe2\x80\xa8") === false && strpos($scriptBlock, "\xe2\x80\xa9") === false
            && strpos($scriptBlock, '\\u2028') !== false && strpos($scriptBlock, '\\u2029') !== false,
            'script 块内 U+2028/U+2029 已转义为 \\u2028/\\u2029（兼容 5.6/7.0）');
        $this->assertTrue(strpos($scriptBlock, 'abc&quot;&lt;&gt;123') !== false && strpos($scriptBlock, 'abc"') === false,
            'CSP nonce 经 ENT_QUOTES 转义');
        unset($GLOBALS['siteConf']['tpl_defer_csp_nonce']);

        // ③ script 非法 UTF-8：json_encode===false → fail-closed 不输出脚本
        self::writeTemplate($this->root, 'bad_utf.htm', "\xff\xfe\xfd");
        self::writeTemplate($this->root, 'p_badutf.htm', '<!--{component name="bad_utf.htm" defer="script"}-->默认<!--{/component}-->');
        $chunksBad = array();
        foreach (Zpte::stream('p_badutf.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $chunksBad[] = $c;
        }
        $this->assertTrue(strpos(implode('', $chunksBad), '<script') === false,
            '非法 UTF-8 时 fail-closed 不输出脚本');

        // ④ event 模式：强制 emitHead=false；SSE 帧 + zpte-done 结束帧
        self::writeTemplate($this->root, 'p_ev.htm', '<!--{component name="slow_s.htm" defer="event"}--><!--{/component}-->');
        $evChunks = array();
        foreach (Zpte::stream('p_ev.htm', $this->root . 'tpl/', $this->root . 'cache/', null, array('emitHead' => false)) as $c) {
            $evChunks[] = $c;
        }
        $evJoined = implode('', $evChunks);
        $this->assertTrue(strpos($evJoined, 'data: {') !== false && strpos($evJoined, '"html"') !== false
            && strpos($evJoined, 'event: zpte-done') !== false && substr($evJoined, -2) === "\n\n",
            'event 模式 emitHead=false 时输出 SSE 数据帧与 zpte-done 结束帧');

        // ⑤ esi 模式：HMAC 签名 URL 发射 + 源站零入队 + 验签通过/篡改/过期/白名单
        $GLOBALS['siteConf']['tpl_defer_secret'] = 'test-secret-key-32bytes-padding!';
        self::writeTemplate($this->root, 'p_esi.htm', 'A<!--{component name="slow_s.htm" with=["k" => "v"] defer="esi"}--><!--{/component}-->B');
        $esiChunks = array();
        foreach (Zpte::stream('p_esi.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $esiChunks[] = $c;
        }
        $this->assertEquals(1, count($esiChunks), 'esi 模式源站零入队（仅单块首屏）');
        $this->assertTrue(strpos($esiChunks[0], '<!--esi:include src="') !== false && substr($esiChunks[0], -1) === 'B',
            'esi 模式首屏输出 ESI include 注释');
        $signed = zpte_defer_sign_esi_params(array('tpl' => 'slow_s.htm', 'k' => 'v'), 'test-secret-key-32bytes-padding!', 60);
        $this->assertTrue(zpte_defer_verify_esi_params($signed, 'test-secret-key-32bytes-padding!', function ($tpl) {
            return $tpl === 'slow_s.htm';
        }) !== false, '有效签名 + 未过期 + 白名单命中验签通过');
        $tampered = $signed;
        $tampered['k'] = 'evil';
        $this->assertTrue(zpte_defer_verify_esi_params($tampered, 'test-secret-key-32bytes-padding!') === false,
            '篡改参数验签拒绝');
        $expired = zpte_defer_sign_esi_params(array('tpl' => 'slow_s.htm'), 'test-secret-key-32bytes-padding!', -10);
        $this->assertTrue(zpte_defer_verify_esi_params($expired, 'test-secret-key-32bytes-padding!') === false,
            '过期 token 验签拒绝');
        $this->assertTrue(zpte_defer_verify_esi_params($signed, 'wrong-secret') === false,
            '错误密钥验签拒绝');
        $this->assertTrue(zpte_defer_verify_esi_params($signed, 'test-secret-key-32bytes-padding!', function ($tpl) {
            return false;
        }) === false, '白名单外模板验签拒绝');
        unset($GLOBALS['siteConf']['tpl_defer_secret'], $GLOBALS['siteConf']['tpl_defer_allow_script']);

        // ⑧ event + cache 同写：未命中与命中（第二次）均输出合法 SSE 帧，命中零骨架执行且不因首屏非空 halt
        self::writeTemplate($this->root, 'evc.htm', 'EVC');
        self::writeTemplate($this->root, 'p_evc.htm', '<!--{component name="evc.htm" cache="60" defer="event"}--><!--{/component}-->');
        $runEvc = function () {
            $out = '';
            foreach (Zpte::stream('p_evc.htm', $this->root . 'tpl/', $this->root . 'cache/', null, array('emitHead' => false)) as $c) {
                $out .= $c;
            }
            return $out;
        };
        $evc1 = $runEvc();
        $evc2 = $runEvc();
        $this->assertTrue(strpos($evc1, '"html":"EVC"') !== false && strpos($evc2, '"html":"EVC"') !== false
            && strpos($evc2, 'event: zpte-done') !== false && strpos($evc2, 'EVC') !== false,
            'event+cache 第二次命中仍输出合法 SSE 帧而非裸 HTML/ halt');


        // ⑤b tpl_defer_event_format=jsonl：输出合法 JSONL 单行与 {"done":true} 结束行
        $GLOBALS['siteConf']['tpl_defer_event_format'] = 'jsonl';
        $jsonlOut = '';
        foreach (Zpte::stream('p_ev.htm', $this->root . 'tpl/', $this->root . 'cache/', null, array('emitHead' => false)) as $c) {
            $jsonlOut .= $c;
        }
        unset($GLOBALS['siteConf']['tpl_defer_event_format']);
        $jsonlLines = array_values(array_filter(explode("\n", trim($jsonlOut))));
        $decodedLines = array_map(function ($l) { return json_decode($l, true); }, $jsonlLines);
        $this->assertTrue(count($jsonlLines) === 2 && strpos($jsonlOut, 'data:') === false
            && is_array($decodedLines[0]) && $decodedLines[0]['html'] === '<b>SAFE</b>'
            && isset($decodedLines[1]['done']) && $decodedLines[1]['done'] === true,
            'jsonl 格式输出合法 JSONL 数据行与 {"done":true} 结束行（实际: ' . trim($jsonlOut) . '）');

        // ⑥ P2：宿主 ini arg_separator.output 非 & 时 ESI 签名与 URL 仍正常
        $prevSep = ini_get('arg_separator.output');
        ini_set('arg_separator.output', '&amp;');
        $sAmp = zpte_defer_sign_esi_params(array('tpl' => 'slow_s.htm', 'a' => '1'), 'sec', 60);
        ini_set('arg_separator.output', $prevSep);
        $this->assertTrue(isset($sAmp['sig']) && zpte_defer_verify_esi_params($sAmp, 'sec') !== false,
            'arg_separator.output=&amp; 下 ESI 签名与验签仍一致');
        ini_set('arg_separator.output', '&amp;');
        $GLOBALS['siteConf']['tpl_defer_secret'] = 'sec';
        $ampUrlOut = '';
        foreach (Zpte::stream('p_esi.htm', $this->root . 'tpl/', $this->root . 'cache/') as $c) {
            $ampUrlOut .= $c;
        }
        ini_set('arg_separator.output', $prevSep);
        unset($GLOBALS['siteConf']['tpl_defer_secret']);
                $this->assertTrue(strpos($ampUrlOut, '&amp;amp;') === false && strpos($ampUrlOut, '?exp=') !== false && strpos($ampUrlOut, '&amp;tpl=') !== false,
            'arg_separator.output=&amp; 下 ESI 发射 URL 分隔符正常无双重转义');

        // ⑦ P2/P3：emitHead=false 非空首屏 halt；非流式 event halt；非白名单 defer 值按旧属性透传
        self::writeTemplate($this->root, 'p_ev_dirty.htm', 'LEAK-HTML<!--{component name="slow_s.htm" defer="event"}--><!--{/component}-->');
        $baseSub = 'chdir(' . var_export(self::baseDir(), true) . ');require_once ' . var_export(self::baseDir() . '/Template.php', true)
            . ';require_once ' . var_export(self::baseDir() . '/plugins/component.php', true)
            . ';require_once ' . var_export(self::baseDir() . '/plugins/component-defer.php', true)
            . ';$GLOBALS["siteConf"] = ' . var_export(array('tplBaseDir' => $this->root . 'tpl/', 'tplCacheBaseDir' => $this->root . 'cache/'), true) . ';';
        $mkRun = function ($code) {
            $f = tempnam(sys_get_temp_dir(), 'zpte_evm_');
            file_put_contents($f, "<?php\n" . $code);
            $out = self::runScriptFile($f, array(), $rc);
            @unlink($f);
            return array($rc, $out);
        };
        list($rc1, $o1) = $mkRun($baseSub . 'foreach (Zpte::stream("p_ev_dirty.htm", ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ', null, array("emitHead" => false)) as $c) { echo $c; }');
        $this->assertTrue($rc1 !== 0 && strpos($o1, 'emitHead') !== false, 'emitHead=false 含非空首屏 HTML 时明确 halt');

        self::writeTemplate($this->root, 'p_ev_manual.htm', '<!--{component name="slow_s.htm" defer="event"}--><!--{/component}-->');
        list($rc2, $o2) = $mkRun($baseSub . 'Zpte::outString("p_ev_manual.htm", ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $this->assertTrue($rc2 !== 0, '非流式上下文使用 defer="event" 明确 halt（禁止 SSE 帧倒入普通 HTML）');

        self::writeTemplate($this->root, 'p_unknown.htm', '<!--{component name="slow_s.htm" defer="bogus"}--><!--{/component}-->');
        list($rc3, $o3) = $mkRun($baseSub . 'echo Zpte::outString("p_unknown.htm", ' . var_export($this->root . 'tpl/', true) . ', ' . var_export($this->root . 'cache/', true) . ');');
        $this->assertTrue($rc3 === 0 && $o3 === '<b>SAFE</b>', '非白名单 defer 值保持旧自定义属性语义，不进入延迟编译');


        return $this->summary('延迟交付进阶模式');
    }
}

$test = new ComponentDeferModesTest();
$ok = $test->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
