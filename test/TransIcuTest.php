<?php
/**
 * 模板 trans ICU 复数指令单元测试
 *
 * 覆盖：
 * - CLDR 基数类别矩阵（ru/ar/pl/fr/en/zh，含小数/零值边界）
 * - 类别变体缺失回退 other
 * - 语言包（$_LANG）键查找优先
 * - 命名占位符与类别选形共存
 * - BC：无 locale 属性的传统三档（zero/one/other）
 * - 未知 locale 回落英文式
 *
 * 断言口径（2026-12-09 强化）：**全文严格相等**——此前为 strpos 包含
 * 断言，对「未知指令原样保留」的 {/trans} 泄漏与占位符失配完全失明
 * （夹具曾误写块形态 <!--{trans}-->...<!--{/trans}-->，实指令为 standalone
 * 单标签：块内容按静态文本透传、{/trans} 按未知指令原样保留——均为
 * 文档化行为，错的是夹具）。%d 计入各变体后，全文相等同时验证
 * 类别选形、计数替换、占位符替换、零泄漏四个维度。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class TransIcuTest extends TestKit
{
    public function run()
    {
        echo "========================================\n";
        echo "Zandy_Template trans ICU 复数指令单元测试\n";
        echo "========================================\n\n";

        $n = 0;
        $dir = sys_get_temp_dir() . '/zpte_icu_' . uniqid() . '/';
        mkdir($dir . 'tpl', 0777, true);
        mkdir($dir . 'cache', 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplDir' => $dir . 'tpl/',
            'tplBaseDir' => $dir,
            'tplCacheBaseDir' => $dir . 'cache/',
        );

        /* ── CLDR 规则矩阵（ru/ar/pl/fr/en/zh）──
        变体形态「词·%d」：全文严格相等同时验证选形 + 计数替换 + 零泄漏 */
        $matrixTpl = '<!--{trans key="items" locale="LOCALE" count="COUNT" zero="零·%d" one="一·%d" two="二·%d" few="少·%d" many="多·%d" other="其他·%d"}-->';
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
        foreach ($matrix as $case) {
            list($loc, $cnt, $want) = $case;
            file_put_contents($dir . 'tpl/c.htm', str_replace(array('LOCALE', 'COUNT'), array($loc, $cnt), $matrixTpl));
            $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array(), null);
            $this->assertTrue($html === $want . '·' . $cnt, "CLDR $loc count=$cnt → {$want}·{$cnt}（实际 " . $html . '）');
            $n++;
        }

        /* ── 变体回退链：ru 的 two/few/many 缺失 → other ── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="items" locale="ru" count="2" zero="零·%d" one="一·%d" other="其他·%d"}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array(), null);
        $this->assertTrue($html === '其他·2', '类别变体缺失回退 other（实际 ' . $html . '）');
        $n++;

        /* ── 语言包串优先 ── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="items" locale="ru" count="2" zero="零·%d" one="一·%d" other="其他·%d"}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array('_LANG' => array('items' => '语言包串')), null);
        $this->assertTrue($html === '语言包串', 'locale 模式：语言包串优先于变体（实际 ' . $html . '）');
        $n++;

        /* ── 占位符共存：命名占位符声明 + 类别选形 + %d 同串 ── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="items" locale="ru" count="2" user="$u" zero="零·%d" one="一·%d" few="少 {user}·%d" many="多·%d" other="其他·%d"}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array('u' => '乙'), null);
        $this->assertTrue($html === '少 乙·2', 'locale 模式：占位符替换与 few 类别共存（实际 ' . $html . '）');
        $n++;

        /* ── BC：无 locale 属性 → 传统三档（zero/one/other）── */
        foreach (array(array('0', '零'), array('1', '一'), array('3', '其他')) as $case) {
            file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="k" count="' . $case[0] . '" zero="零·%d" one="一·%d" other="其他·%d"}-->');
            $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array(), null);
            $this->assertTrue($html === $case[1] . '·' . $case[0], 'BC 传统三档 count=' . $case[0] . ' → ' . $case[1] . '·' . $case[0] . '（实际 ' . $html . '）');
            $n++;
        }

        /* ── 未知 locale 回落英文式（n=1 → one）── */
        file_put_contents($dir . 'tpl/c.htm', '<!--{trans key="k" locale="xx-YY" count="1" one="一·%d" other="其他·%d"}-->');
        $html = Zandy_Template::outString('c.htm', $dir . 'tpl/', $dir . 'cache/', true, array(), null);
        $this->assertTrue($html === '一·1', '未知 locale 回落英文式（n=1 → one）（实际 ' . $html . '）');
        $n++;

        $this->summary('TransIcuTest（trans ICU 完整复数 ' . $n . ' 例）');
    }
}

$test = new TransIcuTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
