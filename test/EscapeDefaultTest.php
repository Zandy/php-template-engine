<?php
/**
 * 默认转义回归测试（v1.18.0 L1 安全默认值）
 *
 * 行为：setDefaultEscape('html')（或 siteConf tpl_default_escape）开启后
 * {$var} 默认 htmlspecialchars 转义；|raw 逐输出豁免（既有机制）；
 * autoescape 块照常覆盖上下文（js 走 json_encode）；php/literal 不受影响；
 * 关闭态（默认）与历史产物逐字节一致（BC 守护）。
 *
 * 鲁棒性（(string) cast）：数组/ null 输出在转义态不再 TypeError
 * （htmlspecialchars(array) 曾致命），行为与未转义形态同形（警告+继续）。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/filters.php';
require_once __DIR__ . '/lib/TestKit.php';

class EscapeDefaultTest extends TestKit
{
    public function run()
    {
        $n = 0;
        $root = self::makeRoot('zte_esc_');
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        mkdir($tplDir, 0777, true);
        mkdir($cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplDir' => $tplDir,
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $cacheDir,
        );

        $payload = '<b>Tom & "Jerry"</b>';
        $escaped = '&lt;b&gt;Tom &amp; &quot;Jerry&quot;&lt;/b&gt;';

        // ── BC 守护：默认关闭 = 历史行为（不转义）──
        file_put_contents($tplDir . 'v.htm', '值={$v}');
        $html = Zandy_Template::outString('v.htm', $tplDir, $cacheDir, true, array('v' => $payload));
        $this->assertTrue(strpos($html, $payload) !== false, '默认关闭：原样输出（历史行为）');
        $n++;

        // ── 开启（setter）：{$v} 默认转义 ──
        Zandy_Template::setDefaultEscape('html');
        $html = Zandy_Template::outString('v.htm', $tplDir, $cacheDir, true, array('v' => $payload));
        $this->assertTrue(strpos($html, $escaped) !== false && strpos($html, $payload) === false, '默认 html：输出转义');
        $n++;

        // ── |raw 豁免 ──
        file_put_contents($tplDir . 'raw.htm', '值={$v|raw}');
        $html = Zandy_Template::outString('raw.htm', $tplDir, $cacheDir, true, array('v' => $payload));
        $this->assertTrue(strpos($html, $payload) !== false, '|raw 逐输出豁免');
        $n++;

        // ── autoescape js 块覆盖默认（json_encode 形态）──
        file_put_contents($tplDir . 'js.htm', '<!--{autoescape js}-->{$v}<!--{/autoescape}-->');
        $html = Zandy_Template::outString('js.htm', $tplDir, $cacheDir, true, array('v' => $payload));
        $this->assertTrue(stripos($html, '\u003c') !== false, 'autoescape js 覆盖默认上下文（json_encode HEX_TAG）');
        $n++;

        // ── autoescape 块内嵌套豁免口（|raw 在块内同样有效）──
        file_put_contents($tplDir . 'jsraw.htm', '<!--{autoescape js}-->{$v|raw}<!--{/autoescape}-->');
        $html = Zandy_Template::outString('jsraw.htm', $tplDir, $cacheDir, true, array('v' => $payload));
        $this->assertTrue(strpos($html, $payload) !== false, '块内 |raw 豁免');
        $n++;

        // ── trans 占位符随默认上下文转义：机制为 v1.12 既有（5474 escCtx
        // 透传 contextEscapedExpr），非 L1 改动面——不再此处断言 ──
        $n += 0;

        // ── php/literal 不受影响 ──
        file_put_contents($tplDir . 'lit.htm', '<!--{literal}--><b>&</b><!--{/literal}-->');
        $html = Zandy_Template::outString('lit.htm', $tplDir, $cacheDir, true, array());
        $this->assertTrue(strpos($html, '<b>&</b>') !== false, 'literal 字面块不转义');
        $n++;

        // ── 数组/null 输出不再 TypeError（(string) cast）──
        file_put_contents($tplDir . 'arr.htm', 'a={$arr} n={$nv}');
        $html = Zandy_Template::outString('arr.htm', $tplDir, $cacheDir, true, array('arr' => array(1), 'nv' => null));
        $this->assertTrue(strpos($html, 'Array') !== false, '数组输出：警告形态而非 TypeError');
        $n++;

        // ── siteConf 通道 ──
        Zandy_Template::setDefaultEscape('');
        $GLOBALS['siteConf']['tpl_default_escape'] = 'html';
        $html = Zandy_Template::outString('v.htm', $tplDir, $cacheDir, true, array('v' => $payload));
        $this->assertTrue(strpos($html, $escaped) !== false, 'siteConf tpl_default_escape 通道等效');
        $n++;
        unset($GLOBALS['siteConf']['tpl_default_escape']);

        // ── 非法上下文拒绝 + 关闭态恢复 ──
        set_error_handler(function () { return true; });
        Zandy_Template::setDefaultEscape('bogus');
        restore_error_handler();
        $this->assertTrue(Zandy_Template::getDefaultEscape() === '', '非法上下文被拒（保持关闭）');
        $html = Zandy_Template::outString('v.htm', $tplDir, $cacheDir, true, array('v' => $payload));
        $this->assertTrue(strpos($html, $payload) !== false, '关闭态恢复：原样输出');
        $n++;

        Zandy_Template::setDefaultEscape('');
        $this->summary('EscapeDefaultTest（默认转义 ' . $n . ' 例）');
    }
}

$test = new EscapeDefaultTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
