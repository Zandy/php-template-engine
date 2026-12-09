<?php
/**
 * 结构化诊断测试（v1.13.0）
 *
 * 覆盖 validateDetailed()：错误码分类 / 行号 / 修复建议 / 源码片段 /
 * 去重 / 合法模板零诊断 / 实例化 API 转发。
 */

require_once __DIR__ . '/../Template.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

$GLOBALS['siteConf'] = array(
    'tplBaseDir' => sys_get_temp_dir(),
    'tplCacheBaseDir' => sys_get_temp_dir() . '/zpte_diag_cache/',
    'tplDir' => sys_get_temp_dir() . '/',
);
if (!is_dir($GLOBALS['siteConf']['tplCacheBaseDir'])) {
    mkdir($GLOBALS['siteConf']['tplCacheBaseDir'], 0777, true);
}

class DiagnosticsTest extends TestKit
{
    public function run()
    {
        // ── 错误码分类 ──
        $cases = array(
            'A<!--{if $x}-->B' => 'ZPTE101',                                  // 未闭合
            'A<!--{/loop}-->B' => 'ZPTE102',                                  // 多余闭合
            '<!--{if $x}--><!--{loop $a as $b}--><!--{/if}--><!--{/loop}-->' => 'ZPTE103', // 交错嵌套
            '<!--{loop $a as $b}--><!--{else}--><!--{/loop}-->' => 'ZPTE105',  // 循环空态挂靠
            '<!--{if $x}--><!--{case 1}--><!--{/if}-->' => 'ZPTE106',          // switch 子块位置
            '<!--{switch $x}--><!--{default}--><!--{default}--><!--{/switch}-->' => 'ZPTE107', // 重复 default
        );
        foreach ($cases as $tpl => $expectCode) {
            $d = Zandy_Template::validateDetailed($tpl);
            $this->assertTrue(count($d) >= 1 && $d[0]['code'] === $expectCode, "错误码分类 → {$expectCode}");
        }

        // ── 字段完整性 ──
        $d = Zandy_Template::validateDetailed("A<!--{if \$x}-->B");
        $this->assertTrue(count($d) === 1, '未闭合产生单条诊断');
        $this->assertTrue($d[0]['level'] === 'error', 'level 字段为 error');
        $this->assertTrue($d[0]['line'] === 1, '行号提取正确');
        $this->assertTrue(strpos($d[0]['suggestion'], '闭合') !== false, '建议含闭合指引');
        $this->assertTrue($d[0]['snippet'] === 'A<!--{if $x}-->B', '源码片段逐字节一致');
        $this->assertTrue(strpos($d[0]['message'], '未闭合') !== false, '原始消息保留');

        // ── 多行行号与片段 ──
        $d = Zandy_Template::validateDetailed("line1\nline2\n<!--{if \$x}-->");
        $this->assertTrue($d[0]['line'] === 3, '多行模板行号正确');
        $this->assertTrue($d[0]['snippet'] === '<!--{if $x}-->', '多行模板片段为出错行');

        // ── 交错嵌套：两个不匹配对各自报告（消息不同，非重复） ──
        $d = Zandy_Template::validateDetailed('<!--{if $x}--><!--{loop $a as $b}--><!--{/if}--><!--{/loop}-->');
        $this->assertTrue(count($d) === 2, '交错嵌套报告两个不匹配对');
        $this->assertTrue($d[0]['code'] === 'ZPTE103' && $d[1]['code'] === 'ZPTE103', '两条均为 ZPTE103');
        $this->assertTrue($d[0]['legacy_code'] === 'ZTE103' && $d[1]['legacy_code'] === 'ZTE103', 'legacy_code 保留历史码 ZTE103');

        // ── 同消息去重 ──
        $d = Zandy_Template::validateDetailed('<!--{if $x}-->');
        $msgs = array();
        foreach ($d as $x) {
            $msgs[] = $x['message'];
        }
        $this->assertTrue(count($msgs) === count(array_unique($msgs)), '同消息不重复报告');

        // ── 合法模板零诊断 ──
        $this->assertTrue(Zandy_Template::validateDetailed('<!--{if $x}-->ok<!--{/if}-->') === array(), '合法模板零诊断');
        $this->assertTrue(Zandy_Template::validateDetailed('') === array(), '空模板零诊断');

        // ── 与 validate() 消息一致（同一分析路径） ──
        $tpl = 'A<!--{if $x}-->B';
        $plain = Zandy_Template::validate($tpl);
        $detail = Zandy_Template::validateDetailed($tpl);
        $this->assertTrue(count($plain) === count($detail) && $plain[0] === $detail[0]['message'], 'validate 与 validateDetailed 消息一致');

        // ── 实例化 API 转发 ──
        $engine = new Zandy_Template_Engine(array(
            'tplDir' => $GLOBALS['siteConf']['tplDir'],
            'cacheDir' => $GLOBALS['siteConf']['tplCacheBaseDir'],
        ));
        $d2 = $engine->validateDetailed('A<!--{/if}-->B');
        $this->assertTrue(count($d2) === 1 && $d2[0]['code'] === 'ZPTE102', '实例化 API validateDetailed 转发');

        // ── 去重分支返回结构守护（既有缺陷修复：去重命中曾 return $messages
        // 逃逸分类——裸字符串穿透公开 API 契约；修复后应跳过重复并继续分类） ──
        $dupTpl = '<!--{/if}--><!--{/if}--><!--{/loop}--><!--{/loop}-->';
        $d3 = Zandy_Template::validateDetailed($dupTpl);
        $allArrays = true;
        foreach ($d3 as $d) {
            if (!is_array($d) || !isset($d['code'], $d['message'], $d['suggestion'])) {
                $allArrays = false;
            }
        }
        $this->assertTrue(count($d3) > 0 && $allArrays, '去重命中后仍返回分类结构（裸字符串穿透 = 回归）');
        // 去重语义：同文本诊断不重复出现
        $msgs = array();
        foreach ($d3 as $d) {
            $msgs[] = $d['message'];
        }
        $this->assertTrue(count($msgs) === count(array_unique($msgs)), '去重生效：同文本诊断不重复报告');

        return $this->summary('结构化诊断测试');
    }
}

$test = new DiagnosticsTest();
exit($test->run() ? 0 : 1);
