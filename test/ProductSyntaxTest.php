<?php
/**
 * 产物语法开关测试（tpl_product_syntax：quote 默认（v1.20.0）/ heredoc、
 * nowdoc、native 可选）
 *
 * 锁定契约（v1.19.0 用户裁定 heredoc 默认；v1.20.0 用户拍板并发批次
 * 方案 a + 并发实测（默认形态为四形态最慢、quote 并发 +96%/单 worker
 * 2.2×）→ 默认切 quote）：
 * 1. 默认 quote——echo 参数累加器形态（纯 PHP 产物零模式切换）；
 *    产物字节变化由编译器世代戳承担（升级全量重编译一次，预期语义）；
 * 2. nowdoc 模式——静态块 `echo <<<'EOB'` 字面形式；各模式**渲染输出
 *    逐字节一致**（运行时性能：quote 最优，heredoc/nowdoc 保留可选）；
 * 3. 转义集差异：heredoc `\`→`\\` + `$`→`\$`；nowdoc 零转义（逐字）；
 * 4. 缓存键经 compileConfigSignature 隔离——切换开关不复用旧形态产物
 *    （产物文件名签名段变化）；
 * 5. 插值语义自 v1.14.0 起已退役——nowdoc 模式无插值损失；
 * 6. 组件/片段缓存插件在两模式均工作。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/builtin.php';

class ProductSyntaxTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_psyn_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 渲染（指定模式） */
    private function render($name, $siteConf = array())
    {
        foreach ($siteConf as $k => $v) {
            $GLOBALS['siteConf'][$k] = $v;
        }
        $tplFile = $this->root . 'tpl/' . $name;
        $out = Zandy_Template::outString($name, $this->root . 'tpl/', $this->root . 'cache/');
        unset($GLOBALS['siteConf']['tpl_product_syntax']);
        return $out;
    }

    /** 取某模板的编译产物文件内容（两模式各取最新产物的路径与源码） */
    /** 取某模板的全部编译产物（路径 => 源码；两模式产物共存——按内容集合断言，mtime 同秒排序不可靠） */
    private function productOf($name)
    {
        $out = array();
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root . 'cache', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && preg_match('/^' . preg_quote($name, '/') . '/', $f->getFilename()) === 1 && substr($f->getFilename(), -4) === '.php' && strpos($f->getFilename(), '.lock') === false) {
                $out[$f->getPathname()] = file_get_contents($f->getPathname());
            }
        }
        return $out;
    }

    /** 契约 1+2+3：两模式渲染输出逐字节一致 + 转义语义保真 */
    public function testDualModeEquivalence()
    {
        // 覆盖逐字保真边角：字面 \n \$ \\' {$x} 序列、真实换行、引号、$ 字面
        $cases = array(
            'p1.htm' => '字面 \\n 与 \\$100 与 $ 与 \' 引号',
            'p2.htm' => "真实换行\n第二行\n\n第三行",
            'p3.htm' => '{$x} 字面与 { 花括号',
            'p4.htm' => '{$v} 变量与 {$n, plural, other {# 项}}',
        );
        foreach ($cases as $f => $tpl) {
            self::writeTemplate($this->root, $f, $tpl);
        }
        $GLOBALS['v'] = 'VAL';
        $GLOBALS['n'] = 3;
        $GLOBALS['x'] = 'X';

        $mismatch = 0;
        foreach ($cases as $f => $tpl) {
            $h = $this->render($f);                                          // 默认 heredoc
            $n = $this->render($f, array('tpl_product_syntax' => 'nowdoc')); // nowdoc
            if ($h !== $n) {
                $mismatch++;
                echo "  [差异] {$f}: heredoc=" . bin2hex($h) . " nowdoc=" . bin2hex($n) . "\n";
            }
        }
        $this->assertEquals(0, $mismatch, '两模式渲染输出逐字节一致（' . count($cases) . ' 边角用例）');
        unset($GLOBALS['v'], $GLOBALS['n'], $GLOBALS['x']);
    }

    /** 契约 2：产物形态断言（quote 默认开标记 vs nowdoc 开标记 vs 显式 heredoc） */
    public function testProductShape()
    {
        self::writeTemplate($this->root, 'shape.htm', 'A{$v}B');
        $GLOBALS['v'] = 'X';
        // v1.20.0：默认产物形态 heredoc → quote（echo 参数累加器，纯 PHP 产物）
        $this->render('shape.htm');
        $hasQ = false;
        foreach ($this->productOf('shape.htm') as $src) {
            if (strpos($src, "echo 'A", 8) !== false || preg_match("/echo 'A/", $src)) {
                $hasQ = true;
            }
        }
        $this->assertTrue($hasQ, '默认模式产物为 quote 形态（echo 参数累加器）');

        // 显式 heredoc 仍可选（形态保留，非默认）
        $this->render('shape.htm', array('tpl_product_syntax' => 'heredoc'));
        $hasH = false;
        foreach ($this->productOf('shape.htm') as $src) {
            if (strpos($src, 'echo <<<Z_') !== false) {
                $hasH = true;
            }
        }
        $this->assertTrue($hasH, '显式 heredoc 形态保留可选');

        $this->render('shape.htm', array('tpl_product_syntax' => 'nowdoc'));
        $hasN = false;
        foreach ($this->productOf('shape.htm') as $src) {
            if (strpos($src, "echo <<<'Z_") !== false) {
                $hasN = true;
            }
        }
        $this->assertTrue($hasN, 'nowdoc 模式产物为 nowdoc 形态');

        $this->render('shape.htm', array('tpl_product_syntax' => 'quote'));
        $hasQ = false;
        foreach ($this->productOf('shape.htm') as $src) {
            // quote 形态：单引号 echo 发射，产物无 heredoc/nowdoc 标签
            if (strpos($src, "echo '") !== false && strpos($src, 'echo <<<') === false) {
                $hasQ = true;
            }
        }
        $this->assertTrue($hasQ, 'quote 模式产物为单引号 echo 形态（无 heredoc 标签）');

        $this->render('shape.htm', array('tpl_product_syntax' => 'native'));
        $hasN = false;
        foreach ($this->productOf('shape.htm') as $src) {
            // native 形态：内联 HTML + PHP 岛，产物无 heredoc 标签、无单引号 echo 包装
            if (strpos($src, '<?php') !== false && strpos($src, 'echo <<<') === false && strpos($src, "echo '") === false) {
                $hasN = true;
            }
        }
        $this->assertTrue($hasN, 'native 模式产物为内联 HTML + PHP 岛形态（无 heredoc 标签）');
        unset($GLOBALS['v']);
    }

    /** 契约 4：缓存键隔离（切换开关产物文件名签名段变化） */
    public function testCacheKeyIsolation()
    {
        self::writeTemplate($this->root, 'iso.htm', 'ISO{$v}');
        $GLOBALS['v'] = '1';
        $this->render('iso.htm');
        $this->render('iso.htm', array('tpl_product_syntax' => 'nowdoc'));
        $all = $this->productOf('iso.htm');
        $this->assertTrue(count($all) >= 2, '切换开关产物文件不同（缓存键经编译配置摘要隔离，实际 ' . count($all) . ' 个）');
        unset($GLOBALS['v']);
    }

    /** 契约 6：组件与片段缓存在 nowdoc 模式工作 */
    public function testPluginsInNowdocMode()
    {
        self::writeTemplate($this->root, 'card.htm',
            '<div class="c-{$tone}"><!--{slot}-->（空）<!--{/slot}--></div>');
        self::writeTemplate($this->root, 'comp.htm',
            '<!--{component name="card.htm" tone="red"}-->内容<!--{/component}-->');
        $out = $this->render('comp.htm', array('tpl_product_syntax' => 'nowdoc'));
        $this->assertEquals('<div class="c-red">内容</div>', $out, 'nowdoc 模式组件渲染正确（与 heredoc 模式逐字节一致）');

        self::writeTemplate($this->root, 'frag.htm',
            '前<!--{cache key="k1" time="60"}-->片段内容<!--{/cache}-->后');
        $out2 = $this->render('frag.htm', array('tpl_product_syntax' => 'nowdoc'));
        $this->assertTrue(strpos($out2, '片段内容') !== false, 'nowdoc 模式片段缓存块渲染正确');
    }

    /** 契约 5：插值退役注记——nowdoc 模式含 $ 的静态文本不执行 */
    public function testNoInterpolationInNowdoc()
    {
        self::writeTemplate($this->root, 'nointerp.htm', '价格 $100 与 {$v}');
        $GLOBALS['v'] = 'OK';
        $out = $this->render('nointerp.htm', array('tpl_product_syntax' => 'nowdoc'));
        $this->assertEquals('价格 $100 与 OK', $out, '静态 $ 字面保真 + 变量经 echo 通道执行（插值退役）');
        unset($GLOBALS['v']);
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zandy_Template 产物语法开关测试\n";
        echo "========================================\n\n";
        // ZPTE_PRODUCT_SYNTAX 环境变量（全套件×三形态矩阵钩子）会覆盖
        // siteConf——本套件的形态解析断言只在无覆盖时有效，覆盖下整体
        // 跳过（三形态语义等价由 ThreeFormConsistencyTest 独立锁定）
        $envOverride = getenv('ZPTE_PRODUCT_SYNTAX');
        if (is_string($envOverride) && trim($envOverride) !== '') {
            echo "（ZPTE_PRODUCT_SYNTAX={$envOverride} 覆盖生效——形态解析断言跳过）\n";
            $ok = $this->summary('产物语法开关（env 覆盖跳过）');
            self::cleanupRoots();
            return $ok;
        }
        $this->testDualModeEquivalence();
        $this->testProductShape();
        $this->testCacheKeyIsolation();
        $this->testPluginsInNowdocMode();
        $this->testNoInterpolationInNowdoc();
        $ok = $this->summary('产物语法开关');
        self::cleanupRoots();
        return $ok;
    }
}

if (php_sapi_name() === 'cli') {
    $test = new ProductSyntaxTest();
    exit($test->runAll() ? 0 : 1);
}
