<?php
/**
 * 编译产物确定性测试（v1.13.0 D）
 *
 * 同内容 → 逐字节一致产物（可复现构建 / 产物内容哈希校验 / CI 预热一致性）；
 * 不同内容 → 不同产物；含循环/trans/template 的复杂模板同样确定。
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/filters.php'; // escape/upper 过滤器（复杂模板用例）

$GLOBALS['siteConf'] = array(
    'tplBaseDir' => sys_get_temp_dir(),
    'tplCacheBaseDir' => sys_get_temp_dir() . '/zpte_det_cache/',
    'tplDir' => sys_get_temp_dir() . '/',
);

class DeterminismTest extends TestKit
{
    public function run()
    {
        $cacheDir = $GLOBALS['siteConf']['tplCacheBaseDir'];
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0777, true);
        }

        $compile = function ($tpl) use ($cacheDir) {
            return Zandy_Template::parse($tpl, sys_get_temp_dir() . '/', $cacheDir);
        };

        // ── 基础：同内容两次编译逐字节一致 ──
        $tpl = '<h1>{$title}</h1><p>{$body}</p>';
        $a = $compile($tpl);
        $b = $compile($tpl);
        $this->assertTrue($a === $b, '同内容两次编译产物逐字节一致');

        // ── 复杂模板（循环 + trans + if + 过滤器） ──
        $complex = '<h1>{$title|escape}</h1>'
            . '<!--{if $show}-->'
            . '<!--{loop $items as $k => $i}--><li>{$i|upper}</li><!--{/loop}-->'
            . '<!--{trans key="k" count="$n" zero="z" one="o" other="%d"}-->'
            . '<!--{/if}-->';
        $c1 = $compile($complex);
        $c2 = $compile($complex);
        $this->assertTrue($c1 === $c2, '含循环/trans/条件/过滤器的复杂模板产物确定');

        // ── 不同内容 → 不同产物（heredoc 标识符由内容派生） ──
        $this->assertTrue($compile($tpl) !== $compile($tpl . 'x'), '不同内容产物不同');

        // ── 产物无随机标识符残留（无 microtime 派生的不可复现成分） ──
        // quote/native 形态无 heredoc 状态机（产物无 Z_ 标识符）——形态专属断言按形态门控
        if (Zandy_Template::productSyntaxMode() !== 'quote' && Zandy_Template::productSyntaxMode() !== 'native') {
            $this->assertTrue(preg_match('/Z_[a-f0-9]{32}_Y/', $a) === 1, 'heredoc 标识符为 32 位哈希形态');
        }

        // ── 渲染结果不受确定性化影响 ──
        $tmpFile = tempnam(sys_get_temp_dir(), 'zpte_det_') . '.htm';
        file_put_contents($tmpFile, $tpl);
        touch($tmpFile, time() - 3600);
        $GLOBALS['title'] = 'T';
        $GLOBALS['body'] = 'B';
        $out = Zandy_Template::outString(basename($tmpFile), sys_get_temp_dir() . '/', $cacheDir);
        $this->assertTrue($out === '<h1>T</h1><p>B</p>', '确定性化后渲染输出正确');
        unlink($tmpFile);
        unset($GLOBALS['title'], $GLOBALS['body']);

        // ── validateDetailed/validate 不受影响（同一分析路径回归） ──
        $this->assertTrue(Zandy_Template::validate('<!--{if $x}-->ok<!--{/if}-->') === array(), '结构诊断回归：合法模板零诊断');

        return $this->summary('产物确定性测试');
    }
}

$test = new DeterminismTest();
exit($test->run() ? 0 : 1);
