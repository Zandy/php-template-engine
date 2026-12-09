<?php
/**
 * 性能回归测试（阶段 3）
 *
 * 覆盖四类已确认缺陷的守卫：
 *   D1 词法器 strpos 后缀重扫 O(n²)（静态文本含 `<` 时最坏）
 *   D2 连续注释使行号 substr_count 起点冻结 O(n²)
 *   D3 片段缓存 ≥400 块时大正则触发 PCRE JIT 栈上限 → 产物语法错误
 *   D4 错误日志无上限且忽略 error_reporting/@ 抑制
 *
 * 时间守卫取宽松上限（CI runner 可能慢 5–10 倍），并辅以“规模翻倍耗时比例”
 * 守卫——O(n²) 形态的比例约 16×，线性形态约 4×，比例守卫与机器速度无关。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/fragment-cache.php';

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class PerfRegressionTest extends TestKit
{
    /** @var array 本套件创建的临时目录（改名 perfRoots：基类 TestKit::$roots
     *  为 public static，实例私有同名遮蔽会触发可见性 fatal） */
    private $perfRoots = array();

    private function assert($condition, $message, $detail = '')
    {
        if ($condition) {
            $this->pass++;
            echo "✓ PASS: {$message}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$message}" . ($detail !== '' ? "（{$detail}）" : '') . "\n";
        }
    }

    /** 构造独立临时站点目录 */
    private function makeEnv()
    {
        $root = sys_get_temp_dir() . '/zpte_perf3_' . uniqid() . '/';
        mkdir($root . 'tpl/', 0777, true);
        mkdir($root . 'cache/', 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $root,
            'tplCacheBaseDir' => $root . 'cache/',
            'tplDir' => $root . 'tpl/',
        );
        $this->perfRoots[] = $root;
        return $root;
    }

    /** 中位数耗时（毫秒），rounds 次重复 */
    private function medianMs($fn, $rounds = 3)
    {
        $times = array();
        for ($i = 0; $i < $rounds; $i++) {
            $t0 = microtime(true);
            $fn();
            $times[] = (microtime(true) - $t0) * 1000;
        }
        sort($times);
        return $times[(int)(count($times) / 2)];
    }

    /**
     * 最小值耗时（毫秒）
     *
     * D1 的 4000 规模仅约 25ms，中位数在低配/容器环境易被调度抖动抬高，
     * 导致"规模比例"守卫假阳性（实测同一基线在容器内 6.2×~8.5× 波动）。
     * 取多轮最小值可剔除噪声（最小值反映真实 CPU 成本），O(n²) 形态
     * 仍会稳定给出 ~16× 的比例，守卫灵敏度不受影响。
     */
    private function minMs($fn, $rounds = 7)
    {
        $best = null;
        for ($i = 0; $i < $rounds; $i++) {
            $t0 = microtime(true);
            $fn();
            $t = (microtime(true) - $t0) * 1000;
            if ($best === null || $t < $best) {
                $best = $t;
            }
        }
        return $best;
    }

    private function compile($tpl, $root)
    {
        return Zandy_Template::parse($tpl, $root . 'tpl/', $root . 'cache/');
    }

    private function render($code, array $vars = array())
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        $ok = eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code : $code);
        $out = ob_get_clean();
        return $ok === false ? false : $out;
    }

    private function rmrf($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '*') as $f) {
            is_dir($f) ? $this->rmrf(rtrim($f, '/') . '/') : @unlink($f);
        }
        @rmdir($dir);
    }

    public function run()
    {
        echo "========================================\n";
        echo "性能回归测试（阶段 3：D1/D2/D3/D4）\n";
        echo "========================================\n\n";

        $this->testLexerLinear();
        $this->testCommentLinear();
        $this->testFragmentBlockScaling();
        $this->testErrorLogSuppression();
        $this->testErrorLogRotation();
        $this->testErrorLogWriteFailureSilent();
        $this->testSingleLexPassEquivalent();

        foreach ($this->perfRoots as $root) {
            $this->rmrf($root);
        }

        return $this->summary('性能回归测试');
    }

    /**
     * D1：16000 个输出指令（静态文本含 `<`）编译必须线性增长
     * 历史实现：4000 个约 200ms、16000 个约 3.2s（≈16×），另有逐字节退化
     */
    private function testLexerLinear()
    {
        $root = $this->makeEnv();
        $unit = '<a href="/p/{$id}/s" class="c">t</a>';
        $small = str_repeat($unit, 4000);
        $large = str_repeat($unit, 16000);
        $tSmall = $this->minMs(function () use ($small, $root) {
            $this->compile($small, $root);
        });
        $tLarge = $this->minMs(function () use ($large, $root) {
            $this->compile($large, $root);
        });
        printf("  [D1] 4000 输出 %.2fms；16000 输出 %.2fms；比例 %.1f×（多轮最小值）\n", $tSmall, $tLarge, $tLarge / max($tSmall, 0.01));
        $d1AbsGate = PHP_VERSION_ID < 70100 ? 3000 : 1500;
        $this->assert($tLarge < $d1AbsGate, 'D1 16000 输出编译 < ' . $d1AbsGate . 'ms', sprintf('实际 %.2fms', $tLarge));
        // 线性比例阈值按解释器代际分级：4× 规模线性=4×、O(n²)=16×，8×
        // 意为容忍 2 倍超线性。PHP 5.6 job 跨 4 次 run 实测读数
        // 6.1×/8.4×/7.6×/8.2×（同引擎基线）——8× 在老解释器 + 共享
        // runner 上噪声带贴线（假阴性率 >50%），分级放宽至 12×
        //（噪声带上限 8.4× 的 1.4× 头寸；对 O(n²) 灾难 16× 保留 25%
        // 判别距离）；7.1+ 维持 8×
        $ratioGate = PHP_VERSION_ID < 70100 ? 12 : 8;
        $this->assert($tLarge / max($tSmall, 0.01) < $ratioGate, 'D1 编译耗时随规模线性（16000/4000 比例 < ' . $ratioGate . '×）', sprintf('实际 %.1f×', $tLarge / max($tSmall, 0.01)));

        // 产物正确性：静态文本与输出指令数量不变
        $code = $this->compile($large, $root);
        $out = $this->render($code, array('id' => 7));
        $this->assert(
            $out === str_replace('{$id}', '7', $large),
            'D1 16000 输出渲染结果逐字节正确'
        );
    }

    /**
     * D2：20000 个连续模板注释编译必须线性
     * 历史实现：1250 → 20000 约 4× 每档，20000 个约 8.2s
     */
    private function testCommentLinear()
    {
        $root = $this->makeEnv();
        $small = str_repeat('<!--{* c *}-->x', 5000);
        $large = str_repeat('<!--{* c *}-->x', 20000);
        // B4 批次加固：与 D1 同款——比例守卫改用多轮最小值。中位数形态
        // 在低配/容器环境被调度噪声抬高（实测 5000 注释基线 11.42ms 抬到
        // 比例 9.3× 假阳性）；最小值反映真实 CPU 成本，O(n²) 仍稳定给出
        // 高比例，守卫灵敏度不受影响
        $tSmall = $this->minMs(function () use ($small, $root) {
            $this->compile($small, $root);
        });
        $tLarge = $this->minMs(function () use ($large, $root) {
            $this->compile($large, $root);
        });
        printf("  [D2] 5000 注释 %.2fms；20000 注释 %.2fms；比例 %.1f×（多轮最小值）\n", $tSmall, $tLarge, $tLarge / max($tSmall, 0.01));
        $this->assert($tLarge < 1500, 'D2 20000 连续注释编译 < 1500ms', sprintf('实际 %.2fms', $tLarge));
        $this->assert($tLarge / max($tSmall, 0.01) < 8, 'D2 编译耗时随注释数线性（20000/5000 比例 < 8×）', sprintf('实际 %.1f×', $tLarge / max($tSmall, 0.01)));

        // 注释必须透明剥离，静态文本保留
        $code = $this->compile($large, $root);
        $out = $this->render($code);
        $this->assert($out === str_repeat('x', 20000), 'D2 20000 注释透明剥离且输出正确');
    }

    /**
     * D3：1000 个片段缓存块——产物语法有效、标记不残留、两次渲染一致
     * 历史实现：≥400 块触发 PCRE JIT 栈上限，兜底把 PHP 代码写进 heredoc → 产物 Parse error
     */
    private function testFragmentBlockScaling()
    {
        $root = $this->makeEnv();
        $nb = 1000;
        $bodyLen = 100;
        $tpl = '';
        for ($i = 0; $i < $nb; $i++) {
            $tpl .= '<!--{cache key="perf' . $i . '" time="60"}-->' . str_repeat('x', $bodyLen) . '<!--{/cache}-->';
        }
        $times = array();
        $code = '';
        for ($r = 0; $r < 2; $r++) {
            $t0 = microtime(true);
            $code = $this->compile($tpl, $root);
            $times[] = (microtime(true) - $t0) * 1000;
        }
        sort($times);
        printf("  [D3] 1000 片段块编译 %.2fms；preg_last_error=%d\n", $times[1], preg_last_error());
        $this->assert($times[1] < 8000, 'D3 1000 片段块编译 < 8000ms', sprintf('实际 %.2fms', $times[1]));
        $this->assert(substr_count($code, '__FRAGMENT_CACHE_MARKER_') === 0, 'D3 1000 片段块：产物无标记残留');

        // 产物必须能通过 php -l（历史缺陷在此处报 Parse error）
        // native 产物为 HTML+岛——lint 包装用开闭标签对使 HTML 落 HTML 模式
        $file = sys_get_temp_dir() . '/zpte_perf3_product_' . getmypid() . '.php';
        file_put_contents($file, (Zandy_Template::productSyntaxMode() === 'native' ? "<?php ?>\n" : "<?php\n") . $code);
        $lines = array();
        $status = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
        @unlink($file);
        $this->assert($status === 0, 'D3 1000 片段块：产物通过 php -l', implode(' ', $lines));

        // 两次渲染（缓存未命中 + 命中）内容一致且完整
        $expected = str_repeat('x', $bodyLen * $nb);
        $first = $this->render($code);
        $second = $this->render($code);
        $this->assert($first === $expected, 'D3 1000 片段块：首次渲染内容完整');
        $this->assert($second === $expected, 'D3 1000 片段块：缓存命中渲染内容完整');
    }

    /** D4：@ 抑制 / error_reporting(0) 的告警不得写入日志 */
    private function testErrorLogSuppression()
    {
        $root = $this->makeEnv();
        // 触发 outCache 以定义 zpte_error_handler
        file_put_contents($root . 'tpl/quiet.htm', 'Q');
        Zandy_Template::outCache('quiet.htm', $root . 'tpl/', $root . 'cache/');
        if (!function_exists('zpte_error_handler')) {
            $this->assert(false, 'D4 错误处理器已定义（前置条件）');
            return;
        }
        $log = sys_get_temp_dir() . '/zpte_error_handler.' . date('Ymd') . '.log';
        $before = @filesize($log);
        $before = $before === false ? 0 : $before;

        $oldLevel = error_reporting();
        error_reporting(E_ALL);
        set_error_handler('zpte_error_handler');
        @trigger_error('zpte_perf3 被 @ 抑制的告警', E_USER_WARNING);
        error_reporting(0);
        trigger_error('zpte_perf3 error_reporting(0) 告警', E_USER_WARNING);
        error_reporting($oldLevel);
        restore_error_handler();
        clearstatcache(true, $log);
        $after = @filesize($log);
        $after = $after === false ? 0 : $after;
        $this->assert($after === $before, 'D4 @ 抑制与 error_reporting(0) 的告警不写日志', sprintf('%d → %d 字节', $before, $after));

        // 未被抑制的告警仍应记录（按 error_reporting 过滤后的正常路径）
        error_reporting(E_ALL);
        $displayErrors = ini_set('display_errors', '0');
        set_error_handler('zpte_error_handler');
        trigger_error('zpte_perf3 正常告警', E_USER_WARNING);
        restore_error_handler();
        ini_set('display_errors', $displayErrors);
        clearstatcache(true, $log);
        $written = @filesize($log);
        $written = $written === false ? 0 : $written;
        $this->assert($written > $after, 'D4 未抑制的告警仍写入日志', sprintf('%d → %d 字节', $after, $written));
        error_reporting($oldLevel);
    }

    /** D4：超过上限时轮转为 .1（只保留一代），主文件回到上限以内 */
    private function testErrorLogRotation()
    {
        $dir = sys_get_temp_dir() . '/zpte_perf3_log_' . getmypid() . '/';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        $file = $dir . 'err.log';
        $rotated = $file . '.1';
        @unlink($file);
        @unlink($rotated);
        Zandy_Template::appendErrorLog($file, str_repeat('a', 150), 200);
        Zandy_Template::appendErrorLog($file, str_repeat('b', 150), 200);
        $this->assert(is_file($rotated), 'D4 日志超过上限时轮转出 .1 文件');
        $size = @filesize($file);
        $this->assert($size !== false && $size <= 200, 'D4 轮转后主日志大小回到上限以内', sprintf('实际 %s 字节', var_export($size, true)));
        $rotatedContent = (string)@file_get_contents($rotated);
        $this->assert(strpos($rotatedContent, str_repeat('a', 150)) !== false, 'D4 轮转文件保留旧内容');
        $this->rmrf($dir);
    }

    /** D4：写入失败静默返回 false，不输出告警、不产生二次错误 */
    private function testErrorLogWriteFailureSilent()
    {
        $bad = sys_get_temp_dir() . '/zpte_perf3_missing_' . getmypid() . '/no/err.log';
        ob_start();
        $ok = Zandy_Template::appendErrorLog($bad, 'x', 100);
        $noise = ob_get_clean();
        $this->assert($ok === false, 'D4 日志写入失败返回 false');
        $this->assert(trim($noise) === '', 'D4 日志写入失败不输出告警', '实际输出: ' . $noise);
    }

    /** D5：结构校验与编译共享 token 流后，校验开/关产物逐字节一致 */
    private function testSingleLexPassEquivalent()
    {
        $root = $this->makeEnv();
        $tpl = '';
        for ($i = 0; $i < 200; $i++) {
            $tpl .= '<div><!--{if $ok}-->A{$v}<!--{else}-->B<!--{/if}--><!--{loop $items as $x}-->{$x}<!--{/loop}--></div>';
        }
        Zandy_Template::setValidationEnabled(true);
        $withValidation = $this->compile($tpl, $root);
        Zandy_Template::setValidationEnabled(false);
        $withoutValidation = $this->compile($tpl, $root);
        Zandy_Template::setValidationEnabled(true);
        $this->assert(
            $withValidation === $withoutValidation,
            'D5 校验开/关的编译产物逐字节一致（token 流复用无副作用）'
        );
    }
}

$test = new PerfRegressionTest();
$ok = $test->run();
exit($ok ? 0 : 1);
