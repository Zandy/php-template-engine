<?php

/**
 * 渲染输出 raw-md5 golden 测试（并发批次设计稿 v4 问 7 定案项）
 *
 * 目的：bench CHECKSUM 口径「去空白后 md5」抓不到纯空白级回归——本套件
 * 对代表性模板集做**逐字节 raw md5** 比对，任何空白/换行/转义差异即 FAIL。
 *
 * 覆盖：四产物形态（quote 默认/heredoc/nowdoc/native）× 代表性模板集
 * （if/foreach/输出/静态/过滤器/嵌套/边角空白）。同时断言四形态输出
 * 互相逐字节一致（形态只改产物代码，不改渲染字节）。
 *
 * 契约：golden fixture（fixtures/raw_output_golden.json）记录**当前正确
 * 行为**；codegen 有意变更（如形态合并批次）导致字节变化时，须先登记
 * 设计稿，再以 `--record` 重录并在 CHANGELOG 说明。默认渲染的任何计划外
 * 字节变化 = 回归，禁止重录掩盖。
 *
 * 用法：php RawOutputGoldenTest.php [--record]
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class RawOutputGoldenTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_golden_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
        require_once __DIR__ . '/../plugins/filters.php'; // |upper/|length 过滤器链（filters 用例）
    }

    /** 代表性模板集：输出全部确定性（无时间/随机） */
    private function cases()
    {
        $items = array('甲', '乙', '丙');
        $edgeTpl = "\n首行保留\n<!--{if \$a}-->\n\n  缩进行  \n<!--{/if}-->\n尾行无换行";
        return array(
            'basic' => array(
                'tpl' => 'A{$v}B',
                'vars' => array('v' => 'X'),
            ),
            'loop-static' => array(
                'tpl' => '<ul><!--{foreach $items as $it}--><li class="it">{$it}</li><!--{/foreach}--></ul>',
                'vars' => array('items' => $items),
            ),
            'cond-nested' => array(
                'tpl' => '<!--{if $flag}--><!--{foreach $items as $it}--><b>{$it}</b><!--{/foreach}--><!--{else}--><i>空</i><!--{/if}-->',
                'vars' => array('flag' => true, 'items' => $items),
            ),
            'cond-empty' => array(
                'tpl' => '<!--{if $flag}--><b>有</b><!--{else}--><i>空态分支</i><!--{/if}-->',
                'vars' => array('flag' => false),
            ),
            'filters' => array(
                'tpl' => '{$name|upper}|{$name|length}',
                'vars' => array('name' => 'zpte'),
            ),
            'edge-whitespace' => array(
                'tpl' => $edgeTpl,
                'vars' => array('a' => true),
            ),
            'mixed-page' => array(
                'tpl' => '<!doctype html><html><head><title>{$title}</title></head><body>'
                    . '<nav><!--{foreach $nav as $n}--><a href="{$n[\'href\']}">{$n[\'label\']}</a><!--{/foreach}--></nav>'
                    . '<main><!--{foreach $articles as $a}--><article><h2>{$a[\'title\']}</h2><p>{$a[\'body\']}</p></article><!--{/foreach}--></main>'
                    . '<footer>© {$year}</footer></body></html>',
                'vars' => array(
                    'title' => '页面标题',
                    'nav' => array(
                        array('href' => '/', 'label' => '首页'),
                        array('href' => '/a', 'label' => '关于'),
                    ),
                    'articles' => array(
                        array('title' => '标题一', 'body' => '<内容>正文 & 笔记'),
                        array('title' => '标题二', 'body' => '第二篇正文'),
                    ),
                    'year' => '2026',
                ),
            ),
        );
    }

    private function fixtureFile()
    {
        return __DIR__ . '/fixtures/raw_output_golden.json';
    }

    /** 四形态逐形态渲染，返回 array(形态 => raw md5)（四形态必须互相一致） */
    private function renderAllForms($tpl, $vars)
    {
        file_put_contents($this->root . 'tpl/case.htm', $tpl);
        $md5s = array();
        foreach (array('quote', 'heredoc', 'nowdoc', 'native') as $form) {
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => $this->root . 'tpl/',
                'tplCacheBaseDir' => $this->root . 'cache/',
                'tpl_product_syntax' => $form,
            );
            foreach ($vars as $k => $v) {
                $GLOBALS[$k] = $v;
            }
            $out = Zandy_Template::outString('case.htm', $this->root . 'tpl/', $this->root . 'cache/');
            foreach ($vars as $k => $v) {
                unset($GLOBALS[$k]);
            }
            $md5s[$form] = md5($out);
        }
        return $md5s;
    }

    public function runAll()
    {
        $record = in_array('--record', isset($GLOBALS['argv']) ? $GLOBALS['argv'] : array(), true);
        $fixtureFile = $this->fixtureFile();
        $golden = is_file($fixtureFile)
            ? json_decode((string) file_get_contents($fixtureFile), true)
            : null;

        $fail = 0;
        $newGolden = array();
        $caseCount = 0;

        foreach ($this->cases() as $caseName => $case) {
            $caseCount++;
            $md5s = $this->renderAllForms($case['tpl'], $case['vars']);

            // 四形态输出互相逐字节一致（形态只改产物代码，不改渲染字节）
            $uniq = array_unique($md5s);
            if (count($uniq) !== 1) {
                $fail++;
                $this->assertTrue(false, "{$caseName}: 四形态渲染输出不一致（" . implode(',', $md5s) . '）');
                continue;
            }
            $rawMd5 = reset($uniq);
            $newGolden[$caseName] = $rawMd5;

            // golden 比对（raw md5——空白差异也拦截）
            if (is_array($golden) && isset($golden[$caseName])) {
                $this->assertEquals(
                    $golden[$caseName],
                    $rawMd5,
                    "{$caseName}: 渲染输出字节与 golden 不一致（raw md5 回归——含空白级差异，禁止重录掩盖）"
                );
            }
            unset($GLOBALS['siteConf']);
        }

        if ($record) {
            if (!is_dir(dirname($fixtureFile))) {
                mkdir(dirname($fixtureFile), 0777, true);
            }
            file_put_contents(
                $fixtureFile,
                json_encode(
                    array(
                        'note' => 'raw md5 golden——渲染输出逐字节基线（记录于当前正确行为；计划外字节变化=回归，禁止重录掩盖）',
                        'cases' => $newGolden,
                    ),
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                ) . "\n"
            );
            echo "golden 已重录（共 {$caseCount} 案例）→ fixtures/raw_output_golden.json\n";
        }

        $this->assertTrue(count($newGolden) === count($this->cases()), 'golden 案例数与模板集一致（防用例丢失空转，实测 ' . count($newGolden) . '/' . count($this->cases()) . '）');

        $this->summary('渲染输出 raw-md5 golden（逐字节，四形态一致）');
        self::cleanupRoots();
        return $fail === 0;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new RawOutputGoldenTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
