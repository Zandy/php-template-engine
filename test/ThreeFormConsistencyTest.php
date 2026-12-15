<?php
/**
 * 四形态产物语法一致性测试（heredoc / nowdoc / quote / native）
 *
 * 锁定契约：
 * 1. 同一模板在三种产物语法形态下渲染输出**逐字节一致**——形态是
 *    产物编译策略，不是语义开关；
 * 2. 覆盖批 B（发射模型重构）的四处历史破坏面：片段缓存后处理 /
 *    ICU trans 块 / 未知指令透传 / debug-bar（单独断言，输出含
 *    非确定性统计不做字节比对）；
 * 3. 片段缓存 MISS/HIT 两路径在每形态下输出一致；
 * 4. quote 形态产物无 heredoc 标签（形态专属断言见 EmitModelTest）。
 *
 * 场景集覆盖主要语法面：静态+变量 / foreach+else / if-elseif /
 * 过滤器链 / ICU 复数 / 片段缓存 / literal / 未知指令透传 /
 * autoescape 上下文 / set+嵌套。
 */

require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../Template.php';

class ThreeFormConsistencyTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_3form_');
        @mkdir($this->root . 'tpl', 0777, true);
        require_once __DIR__ . '/../plugins/builtin.php'; // 全插件（cache/trans/filters）
        // 组件模板（component 场景用——与形态无关，预置一次；
        // 含具名槽与默认槽落点）
        file_put_contents(
            $this->root . 'tpl/comp.htm',
            '<div class="comp"><!--{slot name="title"}-->默认标题<!--{/slot}-->|<!--{slot}-->默认体<!--{/slot}--></div>'
        );
    }

    /** 场景模板集（覆盖批 B 破坏面 + 主要语法面） */
    private function scenarios()
    {
        return array(
            'basic' => '<div>{$title}</div><!--{foreach $items as $it}--><span>{$it}</span><!--{/foreach}-->',
            'foreach-else' => '<!--{foreach $items as $it}-->[{$it}]<!--{foreach-else}-->空<!--{/foreach}-->',
            'if-elseif' => '<!--{if $n > 5}-->大<!--{elseif $n > 2}-->中<!--{else}-->小<!--{/if}-->',
            'filters' => '{$name|upper} {$price|number_format:2}',
            'icu' => '<!--{trans key="apples" count="$n" zero="无" one="1 个" other="%d 个"}-->',
            'fragment-cache' => '<!--{cache key="fc1" time="60"}-->缓存段 {$v}<!--{/cache}-->',
            'literal' => '<!--{literal}-->{$raw} \\保持<!--{/literal}-->',
            'unknown-directive' => '<!--{my-custom-tag attr="1"}-->内容<!--{/my-custom-tag}-->',
            'autoescape' => '<!--{autoescape "html"}-->{$html}<!--{/autoescape}-->',
            'set-nesting' => '<!--{set $x = 1}--><!--{foreach $items as $it}--><!--{if $it > "a"}-->{$it}<!--{/if}--><!--{/foreach}-->',
            // native 专属行为面（四形态字节一致约束下尤其要锁定）：
            'lt-guard' => '<p>价格 $100 与 {$v} 与 </?php 字样与 <?= 与 <?xml 声明</p>',
            'newline-after-directive' => "<!--{if \$n}-->\n换行起始段 {\$v}\n<!--{/if}-->\n尾部",
            'crlf-content' => "<div>段落一</div>\r\n<!--{if \$n}-->条件<!--{/if}-->\r\n<div>段落二</div>",
            // H1 盲区（复验）：模板以换行开头——产物头/eval 前缀
            // 闭标签吞噬首换行（编译起始 $nativeLastClose=true 修复锁定）
            'leading-newline' => "\nHello {\$v}",
            'leading-crlf' => "\r\nHello {\$v}",
            'only-newline' => "\n",
            'leading-double-newline' => "\n\nHello",
            // H2 盲区（复验）：产物级插件替换插入的闭标签吞噬
            // 后续换行（staticIslandOpen native 分支补 \n 修复锁定）——
            // 插件标签独占一行是主流写法
            'plugin-tag-trailing-newline' => "<!--{when \$n > 2}-->优秀<!--{end-when}-->\n尾部 {\$v}",
            'plugin-content-leading-newline' => "<!--{when \$n > 2}-->\n优秀<!--{end-when}-->",
            'fragment-cache-trailing' => "头\n<!--{cache key=\"fc2\" time=\"60\"}-->缓存段 {\$v}<!--{/cache}-->\n尾 {\$v}",
            // 组件场景（H2 修复面回归锁）：staticIsland 契约插件——
            // 组件标签后跟换行 + 具名槽注入 + 默认槽
            'component-slots' => "<!--{component name=\"comp.htm\"}--><!--{slot name=\"title\"}-->注入标题<!--{/slot}-->主体<!--{/component}-->\n尾 {\$v}",
            'component-cache' => "<!--{component name=\"comp.htm\" cache=\"60\"}-->静态缓存体<!--{/component}-->",
        );
    }

    /** 场景渲染数据 */
    private function scenarioData()
    {
        return array(
            'title' => '标题',
            'items' => array('a', 'b', 'c'),
            'n' => 3,
            'name' => 'zpte',
            'price' => 1234.5,
            'html' => '<b>&</b>',
            'v' => 'V',
        );
    }

    /** 单形态渲染（独立缓存目录，MISS+HIT 两路径） */
    private function renderMode($tpl, $mode, $data)
    {
        $cacheDir = $this->root . 'cache-' . $mode . '/';
        @mkdir($cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplDir' => $this->root . 'tpl/',
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $cacheDir,
            'tpl_product_syntax' => $mode,
        );
        file_put_contents($this->root . 'tpl/t.htm', $tpl);
        foreach ($data as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        $out1 = Zpte::outString('t.htm', $this->root . 'tpl/', $cacheDir);
        $out2 = Zpte::outString('t.htm', $this->root . 'tpl/', $cacheDir);
        foreach ($data as $k => $v) {
            unset($GLOBALS[$k]);
        }
        return array($out1, $out2);
    }

    public function runAll()
    {
        $this->testThreeFormConsistency();
        $this->testDebugBarRenders();

        $ok = $this->summary('三形态产物语法一致性');
        self::cleanupRoots();
        return $ok;
    }

    /** 主契约：三形态 × 全场景输出逐字节一致 */
    public function testThreeFormConsistency()
    {
        $scenarios = $this->scenarios();
        $data = $this->scenarioData();
        foreach ($scenarios as $name => $tpl) {
            $outs = array();
            foreach (array('heredoc', 'nowdoc', 'quote', 'native') as $mode) {
                list($out1, $out2) = $this->renderMode($tpl, $mode, $data);
                $this->assertEquals($out1, $out2, "场景 {$name}（{$mode}）：片段缓存 MISS/HIT 输出一致");
                $outs[$mode] = $out1;
            }
            $this->assertEquals($outs['heredoc'], $outs['nowdoc'], "场景 {$name}：heredoc ≡ nowdoc 输出一致");
            $this->assertEquals($outs['heredoc'], $outs['quote'], "场景 {$name}：heredoc ≡ quote 输出一致");
            $this->assertEquals($outs['heredoc'], $outs['native'], "场景 {$name}：heredoc ≡ native 输出一致");
        }
    }

    /** debug-bar：输出含非确定性统计（耗时/内存），不做字节比对——
     *  断言三形态均渲染出非空调试栏（heredoc 耦合适配验证） */
    public function testDebugBarRenders()
    {
        $tpl = '<p>页面</p><!--{debug-bar}-->';
        foreach (array('heredoc', 'nowdoc', 'quote', 'native') as $mode) {
            list($out1) = $this->renderMode($tpl, $mode, array());
            $this->assertTrue(strlen($out1) > 20 && strpos($out1, '<p>页面</p>') === 0, "debug-bar（{$mode}）：渲染出调试栏且页面内容在前");
        }
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new ThreeFormConsistencyTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
