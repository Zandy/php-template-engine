<?php
/**
 * 输出安全/健壮性测试（v1.14.0 bug 修复批次）
 *
 * 覆盖探测报告中的非安全类缺陷：
 *   1.13 autoescape 上下文对带过滤器的输出不生效
 *   1.15 静态文本中的 {$ 未转义 → 编译失败
 *   1.16 {date "..."} 格式串中的 $ 被 PHP 插值
 *   1.19 outString 异常时泄漏输出缓冲（tpl_error_map 关闭时）
 *   1.20 过滤器名大小写不一致静默退化为原值
 *   1.21 合法模板名含 .. 被一律拒绝
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/filters.php';

class OutputSafetyTest
{
    private $pass = 0;
    private $fail = 0;
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = sys_get_temp_dir() . '/zte_osafety_' . uniqid() . '/';
        $this->cacheDir = $this->tplDir . 'cache/';
        mkdir($this->tplDir, 0777, true);
        mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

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

    private function render($body, array $vars = array())
    {
        $name = 'os_' . uniqid() . '.htm';
        file_put_contents($this->tplDir . $name, $body);
        touch($this->tplDir . $name, time() - 3600);
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        $out = Zandy_Template::outString($name, $this->tplDir, $this->cacheDir);
        foreach (array_keys($vars) as $k) {
            unset($GLOBALS[$k]);
        }
        return $out;
    }

    public function run()
    {
        // ── 1.13 autoescape 上下文 + 过滤器 ──
        $GLOBALS['s'] = 'a"b';
        $out = $this->render('<!--{autoescape js}-->{$s|upper}<!--{/autoescape}-->');
        $this->assert($out !== 'A"B' && strpos($out, '\\u') !== false, 'autoescape js + 过滤器应做上下文转义（实际: ' . var_export($out, true) . '）');
        $out = $this->render('<!--{autoescape html}-->{$s|upper}<!--{/autoescape}-->');
        $this->assert($out === 'A&quot;B', 'autoescape html + 过滤器应做 HTML 转义');
        unset($GLOBALS['s']);

        // ── 1.15 静态文本中的 {$ 不应编译失败 ──
        $out = $this->render('X{$x');
        $this->assert($out === 'X{$x', '静态文本 {$x 原样输出（不编译失败）');
        $out = $this->render('A {$} B');
        $this->assert($out === 'A {$} B', '静态文本 {$} 原样输出');

        // ── 1.16 date 格式串 $ 不被插值 ──
        $GLOBALS['m'] = 'XX';
        $out = $this->render('{date "Y$m"}');
        $this->assert($out !== '2026+2026+2026' && strpos($out, 'YYYY') === false, 'date 格式串的 $ 不插值（实际: ' . var_export($out, true) . '）');
        unset($GLOBALS['m']);

        // ── 1.19 outString 异常不泄漏输出缓冲 ──
        $levelBefore = ob_get_level();
        $bad = 'os_boom_' . uniqid() . '.htm';
        file_put_contents($this->tplDir . $bad, '<!--{php}-->throw new Exception("x");<!--{/php}-->');
        touch($this->tplDir . $bad, time() - 3600);
        for ($i = 0; $i < 3; $i++) {
            try {
                Zandy_Template::outString($bad, $this->tplDir, $this->cacheDir);
            } catch (Exception $e) {
                // 预期
            }
        }
        $this->assert(ob_get_level() === $levelBefore, 'outString 异常后输出缓冲级别不增长（实际 ' . ob_get_level() . ' vs ' . $levelBefore . '）');

        // ── 1.20 过滤器名大小写 ──
        $out = $this->render('{$s|UPPER}', array('s' => 'ab'));
        $this->assert($out === 'AB', '过滤器名大小写不敏感或明确报错（实际: ' . var_export($out, true) . '）');

        // ── 1.21 模板名含 .. ──
        $name = 'a..b_' . uniqid() . '.htm';
        file_put_contents($this->tplDir . $name, 'OK21');
        try {
            $out = Zandy_Template::outString($name, $this->tplDir, $this->cacheDir);
            $this->assert($out === 'OK21', '合法模板名含 .. 可正常渲染');
        } catch (Exception $e) {
            $this->assert(false, '合法模板名含 .. 被拒绝: ' . $e->getMessage());
        }
        unlink($this->tplDir . $name);

        // ── 1.14 过滤器参数 $ 表达式（文档承诺）──
        $out = $this->render('{$x|default:$fb}', array('x' => '', 'fb' => 'FALLBACK'));
        $this->assert($out === 'FALLBACK', '过滤器参数 $ 表达式：default 返回 fallback 值');
        $out = $this->render('{$s2|truncate:$n2}', array('s2' => 'abcdefgh', 'n2' => 3));
        $this->assert($out === 'abc', '过滤器参数 $ 表达式：truncate 按变量截断');
        $out = $this->render('{$s2|slice:$o2,$l2}', array('s2' => 'abcdef', 'o2' => 1, 'l2' => 2));
        $this->assert($out === 'bc', '过滤器参数 $ 表达式：slice 按变量切片');
        $out = $this->render('{$x|default:"lit"}', array('x' => ''));
        $this->assert($out === 'lit', '过滤器参数字面量仍按字符串处理');

        // ── 1.11 指令关键字后换行/制表 ──
        $out = $this->render("<!--{set\n\$nv = \"NL\"}-->V={\$nv}");
        $this->assert($out === 'V=NL', '指令关键字后换行可解析（set\\n）');
        $out = $this->render("<!--{if\t\$cond2}-->Y<!--{/if}-->", array('cond2' => true));
        $this->assert($out === 'Y', '指令关键字后制表可解析（if\\t）');

        // ── 1.22 无参插件块指令 ──
        Zandy_Template::registerDirective('ztest_shout', function ($content, $params, $context) {
            return strtoupper($content);
        }, 'before');
        $out = $this->render('<!--{ztest_shout}-->hi<!--{/ztest_shout}-->');
        $this->assert($out === 'HI', '无参插件块指令正确替换（闭合标签不残留）');

        $this->rmdir($this->tplDir);
        echo "\n===== 输出安全测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    private function rmdir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}

$test = new OutputSafetyTest();
exit($test->run() ? 0 : 1);
