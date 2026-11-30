<?php
/**
 * 结构化诊断测试（v1.13.0）
 *
 * 覆盖 validateDetailed()：错误码分类 / 行号 / 修复建议 / 源码片段 /
 * 去重 / 合法模板零诊断 / 实例化 API 转发。
 */

require_once __DIR__ . '/../Template.php';

$GLOBALS['siteConf'] = array(
    'tplBaseDir' => sys_get_temp_dir(),
    'tplCacheBaseDir' => sys_get_temp_dir() . '/zte_diag_cache/',
    'tplDir' => sys_get_temp_dir() . '/',
);
if (!is_dir($GLOBALS['siteConf']['tplCacheBaseDir'])) {
    mkdir($GLOBALS['siteConf']['tplCacheBaseDir'], 0777, true);
}

class DiagnosticsTest
{
    private $pass = 0;
    private $fail = 0;

    private function assert($cond, $msg)
    {
        if ($cond) {
            $this->pass++;
            echo "✓ PASS: {$msg}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$msg}\n";
        }
    }

    public function run()
    {
        // ── 错误码分类 ──
        $cases = array(
            'A<!--{if $x}-->B' => 'ZTE101',                                  // 未闭合
            'A<!--{/loop}-->B' => 'ZTE102',                                  // 多余闭合
            '<!--{if $x}--><!--{loop $a as $b}--><!--{/if}--><!--{/loop}-->' => 'ZTE103', // 交错嵌套
            '<!--{loop $a as $b}--><!--{else}--><!--{/loop}-->' => 'ZTE105',  // 循环空态挂靠
            '<!--{if $x}--><!--{case 1}--><!--{/if}-->' => 'ZTE106',          // switch 子块位置
            '<!--{switch $x}--><!--{default}--><!--{default}--><!--{/switch}-->' => 'ZTE107', // 重复 default
        );
        foreach ($cases as $tpl => $expectCode) {
            $d = Zandy_Template::validateDetailed($tpl);
            $this->assert(count($d) >= 1 && $d[0]['code'] === $expectCode, "错误码分类 → {$expectCode}");
        }

        // ── 字段完整性 ──
        $d = Zandy_Template::validateDetailed("A<!--{if \$x}-->B");
        $this->assert(count($d) === 1, '未闭合产生单条诊断');
        $this->assert($d[0]['level'] === 'error', 'level 字段为 error');
        $this->assert($d[0]['line'] === 1, '行号提取正确');
        $this->assert(strpos($d[0]['suggestion'], '闭合') !== false, '建议含闭合指引');
        $this->assert($d[0]['snippet'] === 'A<!--{if $x}-->B', '源码片段逐字节一致');
        $this->assert(strpos($d[0]['message'], '未闭合') !== false, '原始消息保留');

        // ── 多行行号与片段 ──
        $d = Zandy_Template::validateDetailed("line1\nline2\n<!--{if \$x}-->");
        $this->assert($d[0]['line'] === 3, '多行模板行号正确');
        $this->assert($d[0]['snippet'] === '<!--{if $x}-->', '多行模板片段为出错行');

        // ── 交错嵌套：两个不匹配对各自报告（消息不同，非重复） ──
        $d = Zandy_Template::validateDetailed('<!--{if $x}--><!--{loop $a as $b}--><!--{/if}--><!--{/loop}-->');
        $this->assert(count($d) === 2, '交错嵌套报告两个不匹配对');
        $this->assert($d[0]['code'] === 'ZTE103' && $d[1]['code'] === 'ZTE103', '两条均为 ZTE103');

        // ── 同消息去重 ──
        $d = Zandy_Template::validateDetailed('<!--{if $x}-->');
        $msgs = array();
        foreach ($d as $x) {
            $msgs[] = $x['message'];
        }
        $this->assert(count($msgs) === count(array_unique($msgs)), '同消息不重复报告');

        // ── 合法模板零诊断 ──
        $this->assert(Zandy_Template::validateDetailed('<!--{if $x}-->ok<!--{/if}-->') === array(), '合法模板零诊断');
        $this->assert(Zandy_Template::validateDetailed('') === array(), '空模板零诊断');

        // ── 与 validate() 消息一致（同一分析路径） ──
        $tpl = 'A<!--{if $x}-->B';
        $plain = Zandy_Template::validate($tpl);
        $detail = Zandy_Template::validateDetailed($tpl);
        $this->assert(count($plain) === count($detail) && $plain[0] === $detail[0]['message'], 'validate 与 validateDetailed 消息一致');

        // ── 实例化 API 转发 ──
        $engine = new Zandy_Template_Engine(array(
            'tplDir' => $GLOBALS['siteConf']['tplDir'],
            'cacheDir' => $GLOBALS['siteConf']['tplCacheBaseDir'],
        ));
        $d2 = $engine->validateDetailed('A<!--{/if}-->B');
        $this->assert(count($d2) === 1 && $d2[0]['code'] === 'ZTE102', '实例化 API validateDetailed 转发');

        echo "\n===== 结构化诊断测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }
}

$test = new DiagnosticsTest();
exit($test->run() ? 0 : 1);
