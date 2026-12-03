<?php
/**
 * 指令大小写不敏感回归测试（2026-12-03 修复守护）
 *
 * 缺陷史：lexer 对指令名小写化（/si 流水线语义），但内核各分支对 body
 * 前缀的剥离用大小写敏感正则（/^if\s/ 等 11 处）——大写书写形态：
 *   - IF/ELSEIF/FOR/FOREACH → halt「缺少条件/循环表达式」（误导性拦截）
 *   - SET/TEMPLATE/INCLUDE → **静默穿透**（指令标签原样漏进产物 HTML，
 *     fail-silent——违反引擎 fail-noisy 哲学，比 halt 更严重）
 * 修复：11 处前缀正则全部加 /i（小写行为零变化——/i 只新增大写命中）。
 *
 * 本文件守护：① 9 类大写指令编译通过 ② SET/INCLUDE/TEMPLATE 大写
 * 语义正确（真赋值/真加载——穿透回归会在此变红）③ 小写对照组不变。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class CaseInsensitiveDirectiveTest extends TestKit
{
    public function run()
    {
        $n = 0;
        $root = self::makeRoot('zte_ci_');
        $tplDir = $root . 'tpl/';
        $cacheDir = $root . 'cache/';
        mkdir($tplDir, 0777, true);
        mkdir($cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplDir' => $tplDir,
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $cacheDir,
        );
        file_put_contents($tplDir . 'sub.htm', '子模板内容');

        // ── 编译通过矩阵（9 类指令大写形态——修复前 IF/ELSEIF/FOR/FOREACH halt） ──
        $compileCases = array(
            'IF'       => '<!--{IF $a}-->X<!--{/if}-->',
            'ELSE'     => '<!--{if $a}-->X<!--{ELSE}-->Y<!--{/if}-->',
            'ELSEIF'   => '<!--{if $a}-->X<!--{ELSEIF $b}-->Y<!--{else}-->Z<!--{/if}-->',
            'FOR'      => '<!--{FOR $i = 0; $i < 2; $i++}-->X<!--{/for}-->',
            'FOREACH'  => '<!--{FOREACH $items AS $it}-->X<!--{/foreach}-->',
            'SET'      => '<!--{SET $v = 1}-->X',
            'TEMPLATE' => '<!--{TEMPLATE "sub.htm"}-->X<!--{/template}-->',
            'INCLUDE'  => '<!--{INCLUDE "sub.htm"}-->X',
            'LOOP'     => '<!--{LOOP $items AS $it}-->X<!--{/loop}-->',
            'SWITCH'   => '<!--{SWITCH $a}--><!--{CASE 1}-->X<!--{break-case 1}--><!--{/switch}-->',
        );
        foreach ($compileCases as $name => $tpl) {
            $ok = self::parses($tpl);
            $this->assertTrue($ok, '大写指令编译通过：' . $name . '（修复前 halt 或静默穿透）');
            $n++;
        }

        // ── 语义验证（穿透回归在此变红：产物无赋值/无加载内容） ──
        // SET 大写真赋值
        file_put_contents($tplDir . 'set_up.htm', '<!--{SET $v = 7}-->值={$v}');
        $html = Zandy_Template::outString('set_up.htm', $tplDir, $cacheDir, true, array());
        $this->assertTrue(strpos($html, '值=7') !== false, 'SET 大写语义：真赋值渲染');
        $n++;
        // INCLUDE 大写真加载（不引号规范形态）
        file_put_contents($tplDir . 'inc_up.htm', '<!--{INCLUDE sub.htm}-->');
        $html = Zandy_Template::outString('inc_up.htm', $tplDir, $cacheDir, true, array());
        $this->assertTrue(strpos($html, '子模板内容') !== false, 'INCLUDE 大写语义：真加载子模板');
        $n++;
        // TEMPLATE 大写真加载
        file_put_contents($tplDir . 'tpl_up.htm', '<!--{TEMPLATE sub.htm}-->');
        $html = Zandy_Template::outString('tpl_up.htm', $tplDir, $cacheDir, true, array());
        $this->assertTrue(strpos($html, '子模板内容') !== false, 'TEMPLATE 大写语义：真加载子模板');
        $n++;
        // IF 大写条件渲染
        file_put_contents($tplDir . 'if_up.htm', '<!--{IF $flag}-->YES<!--{else}-->NO<!--{/if}-->');
        $html = Zandy_Template::outString('if_up.htm', $tplDir, $cacheDir, true, array('flag' => true));
        $this->assertTrue(strpos($html, 'YES') !== false, 'IF 大写语义：真分支渲染');
        $n++;
        // ELSE 大写语义渲染（修复前 body === 'else' 严格比较——ELSE 静默穿透字面文本）
        file_put_contents($tplDir . 'else_up.htm', '<!--{IF $flag}-->YES<!--{ELSE}-->NO<!--{/if}-->');
        $html = Zandy_Template::outString('else_up.htm', $tplDir, $cacheDir, true, array('flag' => false));
        $this->assertTrue(strpos($html, 'NO') !== false, 'ELSE 大写语义：假分支渲染（修复前 ELSE 穿透字面）');
        $n++;
        // Else 混合大小写
        file_put_contents($tplDir . 'else_mix.htm', '<!--{IF $flag}-->YES<!--{Else}-->NO<!--{/if}-->');
        $html = Zandy_Template::outString('else_mix.htm', $tplDir, $cacheDir, true, array('flag' => false));
        $this->assertTrue(strpos($html, 'NO') !== false, 'Else 混合大小写语义：假分支渲染');
        $n++;

        // ── 小写对照组（/i 不得改变既有行为） ──
        file_put_contents($tplDir . 'set_lo.htm', '<!--{set $v = 7}-->值={$v}');
        $html = Zandy_Template::outString('set_lo.htm', $tplDir, $cacheDir, true, array());
        $this->assertTrue(strpos($html, '值=7') !== false, '小写 set 对照：行为不变');
        $n++;
        file_put_contents($tplDir . 'if_lo.htm', '<!--{if $flag}-->YES<!--{else}-->NO<!--{/if}-->');
        $html = Zandy_Template::outString('if_lo.htm', $tplDir, $cacheDir, true, array('flag' => true));
        $this->assertTrue(strpos($html, 'YES') !== false, '小写 if 对照：行为不变');
        $n++;

        $this->summary('CaseInsensitiveDirectiveTest（大小写不敏感 ' . $n . ' 例）');
    }

    /** 子进程 parse（halt 隔离） */
    private static function parses($template)
    {
        $baseDir = dirname(__DIR__);
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . 'ob_start();' . "\n"
            . 'Zandy_Template::parse(' . var_export($template, true) . ");\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK";' . "\n";
        $testFile = sys_get_temp_dir() . '/zte_ci_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output, $rc);
        @unlink($testFile);
        return $rc === 0 && in_array('PARSE_OK', $output, true);
    }
}

$test = new CaseInsensitiveDirectiveTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
