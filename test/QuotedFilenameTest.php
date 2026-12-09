<?php
/**
 * 引号文件名回归测试（v1.17.0）
 *
 * 缺陷史：include/template 的文件名提取不剥引号——文档规范为不引号
 * 形态（include helper.php），带引号书写（include "helper.php"）把
 * 引号当路径字面量拼进 include 路径（tpl/"helper.php"）运行期失败。
 *
 * 修复：stripTemplateArgQuotes（compileIncludeToken 与 template 分支
 * 共用）——成对首尾引号剥离，动态 $ 表达式语义不变；路径边界安全
 * 面不弱化（引号剥离后 compile 期词法检查 + 运行期 realpath 复核
 * 双层防线照常，../ 穿越运行期拦截）。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class QuotedFilenameTest extends TestKit
{
    public function run()
    {
        $n = 0;
        $root = self::makeRoot('zpte_qf_');
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        $GLOBALS['siteConf'] = array(
            'tplDir' => $tplDir,
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $cacheDir,
        );
        file_put_contents($tplDir . 'sub.htm', '子模板内容');
        file_put_contents($tplDir . 'dyn.htm', '<!--{include $pageFile}-->');

        // ── 各引号形态渲染 ──
        $cases = array(
            'include 双引号' => array('<!--{include "sub.htm"}-->', 'sub.htm'),
            'include 单引号' => array("<!--{include 'sub.htm'}-->", 'sub.htm'),
            'include 不引号（对照）' => array('<!--{include sub.htm}-->', 'sub.htm'),
            'template 双引号' => array('<!--{template "sub.htm"}-->', 'sub.htm'),
            '引号 + 内外空白' => array('<!--{include  "sub.htm"  }-->', 'sub.htm'),
        );
        foreach ($cases as $name => $case) {
            file_put_contents($tplDir . 'q.htm', $case[0]);
            $html = Zandy_Template::outString('q.htm', $tplDir, $cacheDir, true, array());
            $this->assertTrue(strpos($html, '子模板内容') !== false, $name . ' 渲染子模板内容');
            $n++;
        }

        // ── 动态表达式路径不受剥离影响（相对 tplDir 语义）──
        $html = Zandy_Template::outString('dyn.htm', $tplDir, $cacheDir, true, array('pageFile' => 'sub.htm'));
        $this->assertTrue(strpos($html, '子模板内容') !== false, '动态 $ 路径语义不变');
        $n++;

        // ── 引号形态的 ../ 穿越：运行期边界复核拦截（纵深防御回归锚）──
        file_put_contents($root . 'evil.htm', '越界内容');
        file_put_contents($tplDir . 'trav.htm', '<!--{include "../evil.htm"}-->');
        // halt = exit(255) 不可 catch——子进程隔离，断言输出含越界诊断
        $code = 'chdir(' . var_export(dirname(__DIR__), true) . '); require "Template.php";'
            . '$root = ' . var_export($root, true) . ';'
            . '$GLOBALS["siteConf"] = array("tplDir" => $root."tpl/", "tplBaseDir" => $root, "tplCacheBaseDir" => $root."cache/");'
            . 'Zandy_Template::outString("trav.htm", $root."tpl/", $root."cache/", true, array(), null);';
        $tFile = sys_get_temp_dir() . '/zpte_qf_trav_' . uniqid() . '.php';
        // 本文件是完整 PHP 脚本（chdir+require+outString），非模板产物——
        // 恒以开标签前缀进 PHP 模式（不做产物形态模式化）
        file_put_contents($tFile, '<?php ' . $code);
        $travOut = shell_exec('php ' . escapeshellarg($tFile) . ' 2>&1');
        @unlink($tFile);
        $this->assertTrue(strpos((string)$travOut, '越界') !== false, '引号形态 ../ 穿越：运行期边界复核拦截');
        $n++;

        $this->summary('QuotedFilenameTest（引号文件名 ' . $n . ' 例）');
    }
}

$test = new QuotedFilenameTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
