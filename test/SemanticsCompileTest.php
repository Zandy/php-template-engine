<?php
/**
 * 编译语义边界测试（正确性阶段 4：M6/M9/M10/M11/M12/M15/M18/M19/M20）
 *
 * 覆盖：
 *   M6  空 switch / 首个 case 前内容 / 首 break-case 的产物合法性
 *   M9  autoescape 块内已显式 escape 时不双重转义
 *   M10 trans / LANG 输出在 autoescape 块内按上下文转义
 *   M11 嵌套子模板运行时错误标注子模板文件与行号
 *   M12 BOM 兼容 + extends 前有文本时明确诊断
 *   M15 validate 与编译期语义一致（autoescape 上下文 / trans 参数）
 *   M18 Engine cacheDir='' 不映射为根目录
 *   M19 template only 在非沙箱下保留 $siteConf
 *   M20 纯 CR 行尾的指令/运行时行号
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/filters.php';
require_once __DIR__ . '/../plugins/template-inheritance.php';

class SemanticsCompileTest
{
    private $pass = 0;
    private $fail = 0;
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = sys_get_temp_dir() . '/zte_semcompile_' . uniqid() . '/';
        $this->cacheDir = $this->tplDir . 'cache/';
        mkdir($this->tplDir, 0777, true);
        mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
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

    private function render($name, $body, $vars = array(), array $conf = array())
    {
        file_put_contents($this->tplDir . $name, $body);
        touch($this->tplDir . $name, time() - 3600);
        $prev = $GLOBALS['siteConf'];
        foreach ($conf as $k => $v) {
            $GLOBALS['siteConf'][$k] = $v;
        }
        try {
            return Zandy_Template::outString($name, $this->tplDir, $this->cacheDir, false, $vars);
        } catch (Exception $e) {
            return 'EXCEPTION:' . $e->getMessage();
        } finally {
            $GLOBALS['siteConf'] = $prev;
        }
    }

    /**
     * 在独立 PHP 进程中编译/渲染模板（用于 halt 断言）
     *
     * @param string $template 模板内容
     * @param array $siteConfExtra 附加配置
     * @param array $plugins 需加载的插件文件名
     * @return string 进程输出
     */
    private function runPhp($template, array $siteConfExtra = array(), array $plugins = array())
    {
        $siteConf = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        foreach ($siteConfExtra as $k => $v) {
            $siteConf[$k] = $v;
        }
        $code = "<?php\n";
        $code .= 'require_once ' . var_export(dirname(__DIR__) . '/Template.php', true) . ";\n";
        foreach ($plugins as $plugin) {
            $code .= 'require_once ' . var_export(dirname(__DIR__) . '/plugins/' . $plugin, true) . ";\n";
        }
        $code .= '$GLOBALS["siteConf"] = ' . var_export($siteConf, true) . ";\n";
        $code .= '$tpl = ' . var_export($template, true) . ";\n";
        $code .= "ob_start();\n";
        $code .= 'Zandy_Template::parse($tpl, ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ");\n";
        $code .= "ob_end_clean();\n";
        $code .= "echo 'PARSE_OK';\n";
        $script = sys_get_temp_dir() . '/zte_semcompile_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    public function run()
    {
        // ── M6：空 switch ──
        $out = $this->render('m6_empty.htm', 'S<!--{switch $x}--><!--{/switch}-->E', array('x' => 1));
        $this->assert($out === 'SE', 'M6 空 switch 输出前后静态文本（实际: ' . var_export($out, true) . '）');

        // ── M6：首个分支为 break-case（合法降级为 case） ──
        $body = 'S<!--{switch $x}--><!--{break-case 1}-->A<!--{break}--><!--{case 2}-->B<!--{/switch}-->E';
        $out = $this->render('m6_breakcase1.htm', $body, array('x' => 1));
        $this->assert($out === 'SAE', 'M6 首 break-case 作为 case 1 生效（实际: ' . var_export($out, true) . '）');
        $out = $this->render('m6_breakcase2.htm', $body, array('x' => 2));
        $this->assert($out === 'SBE', 'M6 首 break-case 后续 case 正常（实际: ' . var_export($out, true) . '）');

        // ── M6：首个 case 前有输出内容 → 明确诊断（而非 ParseError 错误页） ──
        $bad = $this->runPhp('S<!--{switch $x}-->plain<!--{case 1}-->A<!--{break}--><!--{/switch}-->E');
        $this->assert(strpos($bad, 'PARSE_OK') === false && stripos($bad, 'case') !== false && stripos($bad, 'switch') !== false, 'M6 首 case 前有内容给出明确诊断（实际: ' . substr($bad, 0, 200) . '）');

        // ── M9：autoescape 块内显式 escape 不双重转义 ──
        $out = $this->render('m9_escape.htm', '<!--{autoescape html}-->{$v|escape}<!--{/autoescape}-->', array('v' => 'a<b>&"\''));
        $this->assert($out === 'a&lt;b&gt;&amp;&quot;&#039;', 'M9 autoescape html + escape 单次转义（实际: ' . var_export($out, true) . '）');
        $out = $this->render('m9_escape_chain.htm', '<!--{autoescape html}-->{$v|upper|escape}<!--{/autoescape}-->', array('v' => 'a<b'));
        $this->assert($out === 'A&lt;B', 'M9 autoescape html + 链式过滤器末尾 escape 单次转义（实际: ' . var_export($out, true) . '）');

        // ── M10：trans 占位符 / LANG 在 autoescape 块内转义 ──
        $_LANG = array(
            'greet' => 'Hi {name}',
            'g2' => '<b>x</b>',
        );
        $prevLang = isset($GLOBALS['_LANG']) ? $GLOBALS['_LANG'] : null;
        $GLOBALS['_LANG'] = $_LANG;
        $GLOBALS['user'] = '<script>alert(1)</script>';
        $out = $this->render(
            'm10_trans.htm',
            '<!--{autoescape html}--><!--{trans key="greet" name="$user"}--><!--{/autoescape}-->',
            null
        );
        unset($GLOBALS['user']);
        $this->assert(strpos($out, '<script>') === false && strpos($out, '&lt;script&gt;') !== false, 'M10 autoescape 块内 trans 占位符被转义（实际: ' . var_export($out, true) . '）');
        $out = $this->render('m10_lang.htm', '<!--{autoescape html}-->{LANG g2}<!--{/autoescape}-->', null);
        $this->assert($out === '&lt;b&gt;x&lt;/b&gt;', 'M10 autoescape 块内 LANG 输出被转义（实际: ' . var_export($out, true) . '）');
        if ($prevLang === null) {
            unset($GLOBALS['_LANG']);
        } else {
            $GLOBALS['_LANG'] = $prevLang;
        }

        // ── M11：嵌套子模板运行时错误定位到子模板 ──
        // PHP 5.6 无 Throwable/errorMap（文档声明 7+），未定义方法为不可捕获 fatal
        if (PHP_VERSION_ID < 70000) {
            echo "  [跳过] M11 嵌套错误定位 / getLastSourceMap 恢复（PHP 5.6 不支持 tpl_error_map）\n";
        } else {
        file_put_contents($this->tplDir . 'm11_child.htm', "c1\nc2\n{echo \$obj->boom()}\n");
        touch($this->tplDir . 'm11_child.htm', time() - 3600);
        file_put_contents($this->tplDir . 'm11_parent.htm', "p1\n<!--{template m11_child.htm}-->\np4\n");
        touch($this->tplDir . 'm11_parent.htm', time() - 3600);
        $GLOBALS['siteConf']['tpl_error_map'] = 1;
        $msg = '';
        $line = null;
        $file = null;
        try {
            Zandy_Template::outString('m11_parent.htm', $this->tplDir, $this->cacheDir, true, array('obj' => new stdClass()));
        } catch (Exception $e) {
            $msg = $e->getMessage();
            if (isset($e->templateLine)) {
                $line = $e->templateLine;
            }
            if (isset($e->templateFile)) {
                $file = $e->templateFile;
            }
        }
        unset($GLOBALS['siteConf']['tpl_error_map']);
        $this->assert($file === 'm11_child.htm' && $line === 3, 'M11 嵌套错误标注子模板文件名与行号（实际 file=' . var_export($file, true) . ' line=' . var_export($line, true) . ' msg=' . substr($msg, 0, 160) . '）');
        $map = Zandy_Template::getLastSourceMap();
        $maxLine = 0;
        foreach ($map as $k => $v) {
            if ($v > $maxLine) {
                $maxLine = $v;
            }
        }
        $this->assert($maxLine <= 3 && $maxLine >= 1, 'M11 渲染结束后 getLastSourceMap 恢复为父模板映射（最大模板行: ' . $maxLine . '）');
        }

        // ── M12：BOM + extends 继承正常 ──
        file_put_contents($this->tplDir . 'm12_base.htm', 'BASE[<!--{block name="content"}-->DEF<!--{/block}-->]');
        touch($this->tplDir . 'm12_base.htm', time() - 3600);
        $bomChild = "\xEF\xBB\xBF" . '<!--{extends m12_base.htm}--><!--{block name="content"}-->CHILD<!--{/block}-->';
        $out = $this->render('m12_bom.htm', $bomChild);
        $this->assert($out === 'BASE[CHILD]', 'M12 BOM 前缀不影响 extends 继承（实际: ' . var_export($out, true) . '）');

        // ── M12：extends 前有文本 → 明确诊断（不再静默丢内容） ──
        $bad = $this->runPhp('TEXT<!--{extends m12_base.htm}--><!--{block name="content"}-->CHILD<!--{/block}-->', array(), array('template-inheritance.php'));
        $this->assert(strpos($bad, 'PARSE_OK') === false && stripos($bad, 'extends') !== false, 'M12 extends 前有文本给出明确诊断（实际: ' . substr($bad, 0, 200) . '）');

        // ── M15：validate 与编译期语义一致 ──
        $diag = Zandy_Template::validate('<!--{autoescape raw}-->X<!--{/autoescape}-->');
        $this->assert(!empty($diag), 'M15 validate 报告非法 autoescape 上下文（实际: ' . var_export($diag, true) . '）');
        $diag = Zandy_Template::validate('<!--{trans key="k" count="" other="x"}-->');
        $this->assert(!empty($diag), 'M15 validate 报告空 trans count 参数（实际: ' . var_export($diag, true) . '）');
        $diag = Zandy_Template::validate('<!--{trans key="" count="0" other="x"}-->');
        $this->assert(!empty($diag), 'M15 validate 报告空 trans key（实际: ' . var_export($diag, true) . '）');

        // ── M18：Engine cacheDir='' 回退而非映射到根目录 ──
        $engine = new Zandy_Template_Engine(array('tplDir' => $this->tplDir, 'cacheDir' => ''));
        file_put_contents($this->tplDir . 'm18.htm', 'M18OK');
        touch($this->tplDir . 'm18.htm', time() - 3600);
        $fallbackOk = false;
        try {
            $out = $engine->outString('m18.htm', array());
            $fallbackOk = ($out === 'M18OK');
        } catch (Exception $e) {
            $fallbackOk = false;
        }
        $this->assert($fallbackOk, 'M18 Engine cacheDir=\'\' 回退到 siteConf.tplCacheBaseDir');

        $code = "<?php\n";
        $code .= 'require_once ' . var_export(dirname(__DIR__) . '/Template.php', true) . ";\n";
        $code .= '$e = new Zandy_Template_Engine(array("tplDir" => ' . var_export($this->tplDir, true) . ', "cacheDir" => ""));' . "\n";
        $code .= '$e->outString("m18.htm", array());' . "\n";
        $script = sys_get_temp_dir() . '/zte_semcompile_m18_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        $msg = implode("\n", $output);
        $this->assert(strpos($msg, 'tplCacheBaseDir') !== false && strpos($msg, '"/" is not a valid cache path') === false, 'M18 未配置缓存目录时给出明确配置诊断（实际: ' . substr($msg, 0, 200) . '）');

        // ── M19：template only 非沙箱保留 siteConf ──
        file_put_contents($this->tplDir . 'm19_child.htm', '{$siteConf["tplDir"]}');
        touch($this->tplDir . 'm19_child.htm', time() - 3600);
        $out = $this->render('m19_parent.htm', '<!--{template m19_child.htm only}-->');
        $this->assert(is_string($out) && strpos($out, 'zte_semcompile_') !== false, 'M19 template only 保留 $siteConf（实际: ' . var_export($out, true) . '）');
        $out = $this->render('m19_parent2.htm', '<!--{template m19_child.htm with=["x"=>1] only}-->');
        $this->assert(is_string($out) && strpos($out, 'zte_semcompile_') !== false, 'M19 template with only 保留 $siteConf（实际: ' . var_export($out, true) . '）');

        // ── M20：纯 CR 行尾的指令行号 ──
        $diag = Zandy_Template::validateDetailed("L1\rL2\r<!--{if 1}-->\rL4");
        $line = isset($diag[0]['line']) ? $diag[0]['line'] : 0;
        $this->assert($line === 3, 'M20 validateDetailed 纯 CR 行尾行号正确（实际: ' . $line . '）');

        if (PHP_VERSION_ID < 70000) {
            echo "  [跳过] M20 纯 CR 运行时错误行号（PHP 5.6 不支持 tpl_error_map）\n";
        } else {
            file_put_contents($this->tplDir . 'm20_cr.htm', "L1\rL2\rL3 {echo \$obj->boom()}\rL5");
            touch($this->tplDir . 'm20_cr.htm', time() - 3600);
            $GLOBALS['siteConf']['tpl_error_map'] = 1;
            $line = null;
            try {
                Zandy_Template::outString('m20_cr.htm', $this->tplDir, $this->cacheDir, true, array('obj' => new stdClass()));
            } catch (Exception $e) {
                $line = isset($e->templateLine) ? $e->templateLine : null;
            }
            unset($GLOBALS['siteConf']['tpl_error_map']);
            $this->assert($line === 3, 'M20 纯 CR 行尾运行时错误行号正确（实际: ' . var_export($line, true) . '）');
        }

        $this->rmdir($this->tplDir);
        echo "\n===== 编译语义测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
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

$test = new SemanticsCompileTest();
exit($test->run() ? 0 : 1);
