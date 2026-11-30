<?php
/**
 * 运行时错误 → 模板行映射测试（v1.14.0）
 *
 * 覆盖：mapCompiledLine 精确/向前查找/空映射；tpl_error_map 开启时
 * 异常包装（异常类/模板行号/原始异常保留）；关闭时原始异常冒出。
 */

require_once __DIR__ . '/../Template.php';

class RuntimeErrorMapTest
{
    private $pass = 0;
    private $fail = 0;
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = sys_get_temp_dir() . '/zte_errmap_' . uniqid() . '/';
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

    public function run()
    {
        // ── mapCompiledLine 基本 ──
        $map = array(1 => 1, 3 => 2, 10 => 9);
        $this->assert(Zandy_Template::mapCompiledLine(1, $map) === 1, 'mapCompiledLine 精确命中');
        $this->assert(Zandy_Template::mapCompiledLine(3, $map) === 2, 'mapCompiledLine 中间命中');
        $this->assert(Zandy_Template::mapCompiledLine(5, $map) === 2, 'mapCompiledLine 未命中向前找最近（5→2）');
        $this->assert(Zandy_Template::mapCompiledLine(0, $map) === null, 'mapCompiledLine 越界返回 null');
        $this->assert(Zandy_Template::mapCompiledLine(3, array()) === null, 'mapCompiledLine 空映射返回 null');

        // ── 编译产物映射到模板行（真实编译） ──
        $tplFile = $this->tplDir . 'map.htm';
        file_put_contents($tplFile, "line1\nline2\n<p>{\$x}</p>\nline4\n");
        touch($tplFile, time() - 3600);
        $code = Zandy_Template::parse(file_get_contents($tplFile), $this->tplDir, $this->cacheDir);
        $mapReal = Zandy_Template::getLastSourceMap();
        $this->assert(!empty($mapReal), '编译后 source map 非空');
        // 找产物中 echo $x 的行，映射应回到模板第 3 行
        $lines = explode("\n", $code);
        $found = false;
        foreach ($lines as $i => $l) {
            if (strpos($l, 'echo ($x)') !== false || strpos($l, 'echo $x') !== false) {
                $tplLine = Zandy_Template::mapCompiledLine($i + 1, $mapReal);
                $found = ($tplLine === 3);
                break;
            }
        }
        $this->assert($found, '真实编译：{$x} 产物行映射回模板第 3 行');

        // ── tpl_error_map 开启：异常包装 ──
        $throwTpl = $this->tplDir . 'boom.htm';
        file_put_contents($throwTpl, "<p>before</p>\n<!--{php}-->throw new Exception('boom-marker');<!--{/php}-->\n<p>after</p>\n");
        touch($throwTpl, time() - 3600);
        $GLOBALS['siteConf']['tpl_error_map'] = true;

        $wrapped = null;
        try {
            Zandy_Template::outString('boom.htm', $this->tplDir, $this->cacheDir);
        } catch (Zandy_Template_RuntimeException $e) {
            $wrapped = $e;
        } catch (Exception $e) {
            $wrapped = 'RAW:' . get_class($e);
        }
        if (PHP_VERSION_ID >= 70000) {
            $this->assert($wrapped instanceof Zandy_Template_RuntimeException, '开启时抛出 Zandy_Template_RuntimeException');
            if ($wrapped instanceof Zandy_Template_RuntimeException) {
                $this->assert($wrapped->templateFile === 'boom.htm', '异常携带模板名');
                $this->assert($wrapped->templateLine === 2, '异常携带模板行号（第 2 行 php 块）');
                $this->assert(strpos($wrapped->getMessage(), '模板第 2 行') !== false, '消息含模板行号前缀');
                $this->assert(strpos($wrapped->getMessage(), 'boom-marker') !== false, '消息保留原始内容');
                $this->assert($wrapped->getPrevious() instanceof Exception, '原始异常保留在 previous');
            }
        } else {
            // PHP 5.6 无 Throwable，tpl_error_map 按设计不启用（引擎内有版本守卫）
            echo "  [跳过] tpl_error_map 包装断言（PHP 5.6 无 Throwable）\n";
        }

        // ── 关闭时：原始异常冒出（不被包装） ──
        $GLOBALS['siteConf']['tpl_error_map'] = false;
        $raw = null;
        try {
            Zandy_Template::outString('boom.htm', $this->tplDir, $this->cacheDir);
        } catch (Exception $e) {
            $raw = $e;
        }
        $this->assert($raw !== null && !($raw instanceof Zandy_Template_RuntimeException), '关闭时不包装（原始异常冒出）');
        $this->assert($raw !== null && strpos($raw->getMessage(), 'boom-marker') !== false, '关闭时消息保持原始');

        // ── 合法模板不受影响 ──
        $GLOBALS['siteConf']['tpl_error_map'] = true;
        $okTpl = $this->tplDir . 'ok.htm';
        file_put_contents($okTpl, '<p>{$v}</p>');
        touch($okTpl, time() - 3600);
        $GLOBALS['v'] = 'ok';
        $out = Zandy_Template::outString('ok.htm', $this->tplDir, $this->cacheDir);
        $this->assert($out === '<p>ok</p>', '开启映射时合法模板正常渲染');
        unset($GLOBALS['v']);
        $GLOBALS['siteConf']['tpl_error_map'] = false;

        // 清理
        $this->rmdir($this->tplDir);

        echo "\n===== 运行时错误映射测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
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

$test = new RuntimeErrorMapTest();
exit($test->run() ? 0 : 1);
