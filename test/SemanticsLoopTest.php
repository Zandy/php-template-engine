<?php
/**
 * 循环语义边界测试（正确性阶段 4：M1/M2/M3/M4/M5/M13/M14）
 *
 * 覆盖：
 *   M1  子模板内 loop 结束后恢复父级 $_zte_loop
 *   M2  loop/foreach 数据源表达式只求值一次
 *   M3  loop 物化 Traversable 保留重复键的全部元素
 *   M4  空 Traversable 的 foreach-else 与 loop-else 行为一致
 *   M5  foreach 数据源含空格 / 字符串键含空格可正常编译
 *   M13 沙箱策略 allowStatic('Class::method') 的类+方法双重校验（回归验证）
 *   M14 loop 格式探测不被字符串字面量内的 " as " 误切
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/fragment-cache.php';

/**
 * 带副作用的数组数据源（计求值次数）
 */
function zte_sem_src_array()
{
    $GLOBALS['__zte_sem_eval'] = (isset($GLOBALS['__zte_sem_eval']) ? $GLOBALS['__zte_sem_eval'] : 0) + 1;
    return array('a');
}

/**
 * 带副作用的 Traversable 数据源（计求值次数）
 */
function zte_sem_src_trav()
{
    $GLOBALS['__zte_sem_eval'] = (isset($GLOBALS['__zte_sem_eval']) ? $GLOBALS['__zte_sem_eval'] : 0) + 1;
    return new ArrayIterator(array('a'));
}

/**
 * 空 Generator（PHP 5.6 兼容：不使用 IIFE 闭包立即调用）
 */
function zte_sem_empty_gen()
{
    if (false) {
        yield 1;
    }
}

/**
 * 重复键 Generator（物化时不得丢元素）
 */
function zte_sem_dup_keys()
{
    yield 1 => 'a';
    yield 1 => 'b';
    yield 2 => 'c';
}

class SemanticsLoopTest
{
    private $pass = 0;
    private $fail = 0;
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = sys_get_temp_dir() . '/zte_semloop_' . uniqid() . '/';
        $this->cacheDir = $this->tplDir . 'cache/';
        mkdir($this->tplDir, 0777, true);
        mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
        // 未定义变量告警是既有语义的一部分（loop 元数据探测）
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

    /** 写模板并渲染（模板 mtime 回拨，避免同秒缓存判定干扰） */
    private function render($name, $body, array $vars = array())
    {
        file_put_contents($this->tplDir . $name, $body);
        touch($this->tplDir . $name, time() - 3600);
        return Zandy_Template::outString($name, $this->tplDir, $this->cacheDir, false, $vars);
    }

    /**
     * 在独立 PHP 进程中编译模板（用于 halt 断言）
     */
    private function runPhp($template, array $siteConfExtra = array())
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
        $code .= '$GLOBALS["siteConf"] = ' . var_export($siteConf, true) . ";\n";
        $code .= '$tpl = ' . var_export($template, true) . ";\n";
        $code .= "ob_start();\n";
        $code .= 'Zandy_Template::parse($tpl, ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ");\n";
        $code .= "ob_end_clean();\n";
        $code .= "echo 'PARSE_OK';\n";
        $script = sys_get_temp_dir() . '/zte_semloop_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output);
        @unlink($script);
        return implode("\n", $output);
    }

    public function run()
    {
        // ── M1：子模板内的 loop 结束后恢复父级 $_zte_loop ──
        $this->render('child_loop.htm', '<!--{loop $inner $x}-->c<!--{/loop}-->');
        $out = $this->render(
            'parent_loop.htm',
            '<!--{loop $outer $o}-->O[<!--{template child_loop.htm}-->]after={$_zte_loop->index};<!--{/loop}-->',
            array('outer' => array('x', 'y'), 'inner' => array('i'))
        );
        $this->assert($out === 'O[c]after=0;O[c]after=1;', 'M1 子模板 loop 后父级 $_zte_loop 恢复（实际: ' . var_export($out, true) . '）');

        // 片段缓存块内的 loop 同样不得清掉父级元数据（首次未命中执行内层 loop）
        $fragOut = $this->render(
            'parent_frag.htm',
            '<!--{loop $outer $o}-->O<!--{cache key="m1frag" time="60"}--><!--{loop $inner $x}-->c<!--{/loop}--><!--{/cache}-->after={$_zte_loop->index};<!--{/loop}-->',
            array('outer' => array('x', 'y'), 'inner' => array('i'))
        );
        $this->assert($fragOut === 'Ocafter=0;Ocafter=1;', 'M1 片段缓存块内 loop 后父级元数据恢复（实际: ' . var_export($fragOut, true) . '）');

        // ── M2：数据源表达式只求值一次 ──
        $GLOBALS['__zte_sem_eval'] = 0;
        $out = $this->render('m2_loop.htm', '<!--{loop zte_sem_src_array() $v}-->X<!--{/loop}-->');
        $this->assert($out === 'X' && $GLOBALS['__zte_sem_eval'] === 1, 'M2 loop 数组数据源求值 1 次（实际: ' . $GLOBALS['__zte_sem_eval'] . '）');

        $GLOBALS['__zte_sem_eval'] = 0;
        $out = $this->render('m2_loop_trav.htm', '<!--{loop zte_sem_src_trav() $v}-->X<!--{/loop}-->');
        $this->assert($out === 'X' && $GLOBALS['__zte_sem_eval'] === 1, 'M2 loop Traversable 数据源求值 1 次（实际: ' . $GLOBALS['__zte_sem_eval'] . '）');

        $GLOBALS['__zte_sem_eval'] = 0;
        $out = $this->render('m2_foreach.htm', '<!--{foreach zte_sem_src_array() as $v}-->X<!--{/foreach}-->');
        $this->assert($out === 'X' && $GLOBALS['__zte_sem_eval'] === 1, 'M2 foreach 数据源求值 1 次（实际: ' . $GLOBALS['__zte_sem_eval'] . '）');

        // ── M3：重复键 Generator 物化后不丢元素 ──
        $out = $this->render('m3_dup.htm', '<!--{loop zte_sem_dup_keys() $k $v}-->[{$k}={$v}]<!--{/loop}-->');
        $this->assert($out === '[1=a][1=b][2=c]', 'M3 loop 物化 Traversable 保留重复键元素（实际: ' . var_export($out, true) . '）');

        // ── M4：空 Traversable 的空态分支一致 ──
        $cases = array(
            'array' => array(array(), '[]'),
            'arrayiterator' => array(new ArrayIterator(array()), 'ArrayIterator'),
            'arrayobject' => array(new ArrayObject(array()), 'ArrayObject'),
        );
        foreach ($cases as $label => $case) {
            $out = $this->render(
                'm4_' . $label . '.htm',
                '<!--{loop $src $v}-->L<!--{loop-else}-->LE<!--{/loop}-->|<!--{foreach $src as $v}-->F<!--{foreach-else}-->FE<!--{/foreach}-->',
                array('src' => $case[0])
            );
            $this->assert($out === 'LE|FE', 'M4 空 ' . $label . ' 的 loop-else/foreach-else 一致（实际: ' . var_export($out, true) . '）');
        }

        // 空第零代 Generator：loop 与 foreach 使用各自变量
        $out = $this->render(
            'm4_gen.htm',
            '<!--{loop $g1 $v}-->L<!--{loop-else}-->LE<!--{/loop}-->|<!--{foreach $g2 as $v}-->F<!--{foreach-else}-->FE<!--{/foreach}-->',
            array(
                'g1' => zte_sem_empty_gen(),
                'g2' => zte_sem_empty_gen(),
            )
        );
        $this->assert($out === 'LE|FE', 'M4 空 Generator 的 loop-else/foreach-else 一致（实际: ' . var_export($out, true) . '）');

        // ── M5：foreach 数据源含空格 / 字符串键含空格 ──
        $out = $this->render(
            'm5_merge.htm',
            '<!--{foreach array_merge($a, $b) as $v}-->[{$v}]<!--{/foreach}-->',
            array('a' => array('A'), 'b' => array('B'))
        );
        $this->assert($out === '[A][B]', 'M5 foreach 函数调用数据源（含空格）正常编译（实际: ' . var_export($out, true) . '）');

        $out = $this->render(
            'm5_spacekey.htm',
            '<!--{foreach $a["x y"] as $v}-->[{$v}]<!--{/foreach}-->',
            array('a' => array('x y' => array('V1', 'V2')))
        );
        $this->assert($out === '[V1][V2]', 'M5 foreach 字符串键含空格正常编译（实际: ' . var_export($out, true) . '）');

        // ── M14：loop 格式探测不被字符串内的 " as " 误切 ──
        $out = $this->render(
            'm14_value.htm',
            '<!--{loop $a["x as y"] $v}-->[{$v}]<!--{/loop}-->',
            array('a' => array('x as y' => array('A', 'B')))
        );
        $this->assert($out === '[A][B]', 'M14 loop 字符串键含 " as "（单值格式）正确（实际: ' . var_export($out, true) . '）');

        $out = $this->render(
            'm14_key.htm',
            '<!--{loop $a["x as y"] $k $v}-->[{$k}={$v}]<!--{/loop}-->',
            array('a' => array('x as y' => array('k1' => 'V1', 'k2' => 'V2')))
        );
        $this->assert($out === '[k1=V1][k2=V2]', 'M14 loop 字符串键含 " as "（键值格式）正确（实际: ' . var_export($out, true) . '）');

        // ── M13（回归验证）：allowStatic('Class::method') 类+方法双重校验 ──
        $allowed = $this->runPhp(
            '{echo ZteSemFmt::fmt()}',
            array(
                'tpl_sandbox' => 1,
                'tpl_sandbox_policy' => array('statics' => array('ZteSemFmt::fmt')),
            )
        );
        // 通过策略需要类存在：这里只验证编译期未 halt（类在独立进程内不存在也不影响编译）
        $this->assert(strpos($allowed, 'PARSE_OK') !== false, 'M13 allowStatic(Class::method) 放行同方法（实际: ' . substr($allowed, 0, 160) . '）');

        $denied = $this->runPhp(
            '{echo ZteSemFmt::other()}',
            array(
                'tpl_sandbox' => 1,
                'tpl_sandbox_policy' => array('statics' => array('ZteSemFmt::fmt')),
            )
        );
        $this->assert(strpos($denied, 'PARSE_OK') === false && strpos($denied, '静态调用') !== false, 'M13 allowStatic(Class::method) 拒绝同类其他方法（实际: ' . substr($denied, 0, 160) . '）');

        $this->rmdir($this->tplDir);
        echo "\n===== 循环语义测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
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

$test = new SemanticsLoopTest();
exit($test->run() ? 0 : 1);
