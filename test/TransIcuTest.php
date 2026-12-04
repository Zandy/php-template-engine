<?php
/**
 * trans ICU 完整复数测试（locale 属性 + CLDR 基数类别选形）
 *
 * 覆盖：
 *   1. CLDR 规则正确性：ru 四档/ar 六档/pl 三档/fr 0 含 one/en-zh 简单档
 *   2. 小数与整数区分（ru 1.5 → other）
 *   3. 变体回退链：类别变体缺失 → other → 语言包串
 *   4. BC：无 locale 属性 → 传统三档产物形态（zero/one/other）
 *   5. locale 模式与占位符、lang 串优先共存
 *   6. 未知 locale 回落英文式（n=1 → one）
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class TransIcuTest extends TestKit
{
    public function run()
    {
        $n = 0;
        $dir = sys_get_temp_dir() . '/zte_icu_' . uniqid() . '/';
        mkdir($dir . 'tpl', 0777, true);
        mkdir($dir . 'cache', 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplDir' => $dir . 'tpl/',
            'tplBaseDir' => $dir,
            'tplCacheBaseDir' => $dir . 'cache/',
        );
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="items" locale="LOCALE" count="COUNT" zero="零" one="一" two="二" few="少" many="多" other="其他"}-->你将以 {n} 件<!--{/trans}-->');

        /* ── CLDR 规则矩阵（ru/ar/pl/fr/en/zh）── */
        $matrix = array(
            array('ru', '1', '一'), array('ru', '2', '少'), array('ru', '5', '多'),
            array('ru', '11', '多'), array('ru', '21', '一'), array('ru', '22', '少'),
            array('ru', '25', '多'), array('ru', '0', '多'), array('ru', '1.5', '其他'),
            array('ar', '0', '零'), array('ar', '1', '一'), array('ar', '2', '二'),
            array('ar', '5', '少'), array('ar', '11', '多'), array('ar', '100', '其他'),
            array('pl', '1', '一'), array('pl', '2', '少'), array('pl', '5', '多'), array('pl', '22', '少'),
            array('fr', '0', '一'), array('fr', '1', '一'), array('fr', '2', '其他'),
            array('en', '1', '一'), array('en', '2', '其他'),
            array('zh', '5', '其他'),
        );
        $matrixBase = file_get_contents($dir . 'tpl/c.htm'); // 基串：LOCALE/COUNT 占位形态
        foreach ($matrix as $case) {
            list($loc, $cnt, $want) = $case;
            $tpl = str_replace(array('LOCALE', 'COUNT'), array($loc, $cnt), $matrixBase);
            file_put_contents($dir . 'tpl/c.htm', $tpl);
            $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array('n' => $cnt), null);
            $this->assertTrue(strpos($html, $want) !== false, "CLDR $loc count=$cnt → {$want}（实际 " . trim($html) . '）');
            $n++;
        }

        /* ── 变体回退链：ru 的 two 缺失（模板未给 two）→ other ── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="items" locale="ru" count="2" zero="零" one="一" other="其他"}-->X<!--{/trans}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array(), null);
        $this->assertTrue(strpos($html, '其他') !== false, '类别变体缺失回退 other');
        $n++;

        /* ── 语言包串优先 ── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="items" locale="ru" count="2" zero="零" one="一" other="其他"}-->X<!--{/trans}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array('_LANG' => array('items' => '语言包串')), null);
        $this->assertTrue(strpos($html, '语言包串') !== false, 'locale 模式：语言包串优先于变体');
        $n++;

        /* ── 占位符共存 ── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="items" locale="ru" count="2" user="$u" zero="零" one="一" few="少 {user}" many="多" other="其他"}-->X<!--{/trans}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array('u' => '乙'), null);
        $this->assertTrue(strpos($html, '少 乙') !== false, 'locale 模式：占位符替换与 few 类别共存');
        $n++;

        /* ── BC：无 locale 属性 → 传统三档（zero/one/other）── */
        $bcBase = '<!--{trans key="k" count="C" zero="零" one="一" other="其他"}-->X<!--{/trans}-->';
        foreach (array(array('0', '零'), array('1', '一'), array('3', '其他')) as $case) {
            $tpl = str_replace('C', $case[0], $bcBase);
            file_put_contents($dir . 'tpl/c.htm', $tpl);
            $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array(), null);
            $this->assertTrue(strpos($html, $case[1]) !== false, 'BC 传统三档 count=' . $case[0] . ' → ' . $case[1]);
            $n++;
        }

        /* ── 未知 locale 回落英文式 ── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="k" locale="xx-YY" count="1" one="一" other="其他"}-->X<!--{/trans}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array(), null);
        $this->assertTrue(strpos($html, '一') !== false, '未知 locale 回落英文式（n=1 → one）');
        $n++;

        $this->summary('TransIcuTest（trans ICU 完整复数 ' . $n . ' 例）');
    }
}

$test = new TransIcuTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
