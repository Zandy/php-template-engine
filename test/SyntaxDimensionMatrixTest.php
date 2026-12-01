<?php
/**
 * 语法维度嵌套矩阵测试（v1.16.0——发版前加固）
 *
 * 设计目标：按**语法维度**做跨文件/插件/作用域的嵌套矩阵验证——
 * v1.15.0 的 NestCombMatrix 只覆盖单模板内块级指令两两组合，
 * 本套件补齐维度化盲区，为流式编译重构护住行为。
 *
 * 覆盖维度：
 *   1. include/template 跨文件嵌套（子模板 loop/if/链/子目录/
 *      缺失文件 halt 语义/include PHP 语义/with 传参）
 *   2. fragment-cache 缓存块 × 内置块两两矩阵（8 组合 + 嵌套缓存，
 *      命中两态逐字节一致断言）
 *   3. macro 定义 + 调用嵌套（体内嵌指令/迭代调用/嵌套调用/参数注入）
 *   4. set 变量作用域交叉（loop 内/条件/表达式形态/× cache）
 *   5. 表达式形态 × 宿主指令矩阵（6 形态 × 6 宿主 = 36 组合，程序化生成）
 *   6. 随机 fuzz v2（固定种子：块指令 + cache + macro 调用 + set 混入，
 *      深度 1-6 × 30 轮）
 *
 * 实测锁定的语义（先探针实测再写断言，防止未来无声变化）：
 *   - set 在 loop 体内：每迭代覆盖生效，循环结束后保持最后一次值
 *     （set 编译为普通 PHP 赋值，与循环同一变量作用域）
 *   - template 指令缺失文件：渲染中断 halt（exit 255，输出
 *     "does not exists" 诊断页）
 *   - include 指令缺失文件：PHP warning 语义——渲染继续（exit 0），
 *     warning 仅进 stderr 不混 stdout
 *   - include 是原始 PHP 语义：目标 .htm 模板标签不解析（原样输出），
 *     与 template（编译渲染子模板）语义不同
 *   - loop 体 cache（迭代同 key）：第一次迭代写缓存，后续迭代命中
 *     首迭代内容（输出 [L1][L1]）
 *   - 嵌套 cache（key 不同）：输出正确、两态一致，但仅外层生成独立
 *     缓存文件（内层无独立 fragments 文件——与文档"内层缓存独立"
 *     矛盾，疑似 bug 已单独报告，此处按现状锁定）
 *   - 宏体内嵌套 call：单趟预处理不递归展开（call 标签字面残留）；
 *     引号内表达式参数（x="$y"）替换产物引号叠加（x=""YY""）——
 *     均按现状锁定，疑似 bug 已单独报告
 *   - call 先于 macro 定义：预处理两趟收集（先全量收集定义再替换调用），
 *     顶层 call 在定义之前也可展开
 *
 * 渲染一律子进程隔离（PHP 5.6 下编译产物 fatal 不可捕获）——批处理
 * 控制总时长，stderr 分离（include 缺失 warning 不混入 stdout 判定）。
 */

require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../Template.php';

class SyntaxDimensionMatrixTest extends TestKit
{
    public function run()
    {
        echo "=== 语法维度嵌套矩阵 ===\n";
        $this->testIncludeTemplateMatrix();
        $this->testFragmentCacheCross();
        $this->testMacroNesting();
        $this->testSetScopeCross();
        $this->testExpressionHostMatrix();
        $this->testRandomFuzzV2();
        return $this->summary('语法维度嵌套矩阵测试');
    }

    // ---------- 批处理渲染基建 ----------

    /** 写文件到根目录 tpl/ 下（自动建子目录，PHP/模板文件共用） */
    private static function writeTpl($root, $name, $content)
    {
        $path = $root . 'tpl/' . $name;
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        file_put_contents($path, $content);
    }

    /**
     * 单子进程渲染一个场景（stderr 分离 + 退出码）
     *
     * 用于 halt/静默语义场景（批处理内 halt exit(255) 会终止整批）。
     *
     * @param string $root 隔离根目录
     * @param string $main 主模板文件名
     * @param array $files 额外文件（模板与 PHP 文件，键为 tpl/ 相对路径）
     * @param array $vars 渲染变量
     * @param array $plugins 需要 require 的插件名清单
     * @return array array('out' => stdout, 'err' => stderr, 'exit' => 退出码)
     */
    private static function runScenario($root, $main, array $files, $vars, array $plugins)
    {
        foreach ($files as $name => $content) {
            self::writeTpl($root, $name, $content);
        }
        $code = self::bootstrapCode($root);
        foreach ($plugins as $p) {
            $code .= "require_once " . var_export(self::baseDir() . '/plugins/' . $p . '.php', true) . ";\n";
        }
        $code .= 'ob_start();' . "\n"
            . 'Zandy_Template::outString(' . var_export($main, true) . ', '
            . var_export($root . 'tpl/', true) . ', ' . var_export($root . 'cache/', true)
            . ', false, ' . var_export($vars, true) . ');' . "\n"
            . 'ob_end_flush();';
        $script = tempnam(sys_get_temp_dir(), 'zte_sdm_run_') . '.php';
        $errFile = tempnam(sys_get_temp_dir(), 'zte_sdm_err_') . '.log';
        file_put_contents($script, "<?php\n" . $code);
        $lines = array();
        $exit = 0;
        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
            . ' 2> ' . escapeshellarg($errFile),
            $lines,
            $exit
        );
        @unlink($script);
        $stderr = is_file($errFile) ? file_get_contents($errFile) : '';
        @unlink($errFile);
        return array('out' => implode("\n", $lines), 'err' => $stderr, 'exit' => $exit);
    }

    /**
     * 子进程渲染一批场景（stderr 分离；fatal/Throwable 逐场景隔离）
     *
     * 场景结构：
     *   name     场景名（结果索引键）
     *   main     主模板内容
     *   files    额外文件（tpl/ 相对路径 => 内容，可含子目录/PHP 文件）
     *   vars     渲染变量（缺省 pairs => L1/L2）
     *   renders  渲染次数（cache 命中两态断言用 2，缺省 1）
     *   plugins  需要 require 的插件名清单
     *
     * @param array $cases 场景清单
     * @return array 结果清单 array('name', 'outs' => 输出数组(null=渲染失败), 'err')
     */
    private static function renderBatch(array $cases)
    {
        $root = self::makeRoot('zte_sdm_');
        $manifest = array();
        $idx = 0;
        foreach ($cases as $name => $c) {
            $files = isset($c['files']) ? $c['files'] : array();
            self::writeTpl($root, 'm' . $idx . '.htm', $c['main']);
            foreach ($files as $fn => $fc) {
                self::writeTpl($root, $fn, $fc);
            }
            $entry = array(
                'name' => $name,
                'file' => 'm' . $idx . '.htm',
                'renders' => isset($c['renders']) ? (int)$c['renders'] : 1,
                'vars' => isset($c['vars']) ? $c['vars'] : array('pairs' => array('L1', 'L2')),
            );
            $manifest[] = $entry;
            $idx++;
        }
        $code = self::bootstrapCode($root);
        // 批处理统一加载三插件（幂等；宏注册表每模板预处理清空，场景间隔离）
        foreach (array('filters', 'fragment-cache', 'macros') as $p) {
            $code .= "require_once " . var_export(self::baseDir() . '/plugins/' . $p . '.php', true) . ";\n";
        }
        $code .= '$manifest = ' . var_export($manifest, true) . ";\n";
        $code .= '$results = array();' . "\n";
        $code .= 'foreach ($manifest as $m) {' . "\n"
            . "    \$outs = array();\n"
            . "    \$err = '';\n"
            . "    for (\$i = 0; \$i < \$m['renders']; \$i++) {\n"
            . "        ob_start();\n"
            . "        try {\n"
            . "            Zandy_Template::outString(\$m['file'], " . var_export($root . 'tpl/', true) . ', '
            . var_export($root . 'cache/', true) . ", false, \$m['vars']);\n"
            . "            \$outs[] = ob_get_clean();\n"
            . "        } catch (Throwable \$e) {\n"
            . "            ob_end_clean();\n"
            . "            \$outs[] = null;\n"
            . "            \$err = \$e->getMessage();\n"
            . "        }\n"
            . "    }\n"
            . "    \$results[] = array('name' => \$m['name'], 'outs' => \$outs, 'err' => \$err);\n"
            . "}\n";
        $code .= 'echo json_encode($results, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);';
        $script = tempnam(sys_get_temp_dir(), 'zte_sdm_run_') . '.php';
        $errFile = tempnam(sys_get_temp_dir(), 'zte_sdm_err_') . '.log';
        file_put_contents($script, "<?php\n" . $code);
        $lines = array();
        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
            . ' 2> ' . escapeshellarg($errFile),
            $lines
        );
        @unlink($script);
        @unlink($errFile);
        $raw = implode("\n", $lines);
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) && getenv('ZTE_DUMP_RAW')) {
            echo 'RAW[' . substr($raw, 0, 400) . ']';
        }
        return is_array($decoded) ? $decoded : array(array('name' => 'BATCH', 'outs' => array(null), 'err' => substr($raw, 0, 300)));
    }

    /** 批结果按场景名索引 */
    private static function indexResults(array $results)
    {
        $byName = array();
        foreach ($results as $r) {
            $byName[$r['name']] = $r;
        }
        return $byName;
    }

    /** 断言单场景输出：无 fatal + 期望子串出现 + 无标签泄漏（expect 含标签时跳过泄漏检查） */
    private function assertScenario($r, $expect, $message, $checkLeak = true)
    {
        $ok = !empty($r) && isset($r['outs'][0]) && $r['outs'][0] !== null;
        $detail = '';
        if (!$ok) {
            $detail = '渲染失败: ' . (isset($r['err']) ? substr($r['err'], 0, 120) : '未执行');
        } else {
            $out = $r['outs'][0];
            if (strpos($out, $expect) === false) {
                $ok = false;
                $detail = '期望 [' . $expect . '] 实际 [' . substr($out, 0, 120) . ']';
            } elseif ($checkLeak && strpos($out, '<!--{') !== false) {
                $ok = false;
                $detail = '标签泄漏: ' . substr($out, 0, 120);
            }
        }
        $this->assertTrue($ok, $message, $detail);
    }

    /** 断言两态逐字节一致（cache 命中语义） */
    private function assertTwoStateEqual($r, $message)
    {
        $ok = !empty($r) && isset($r['outs'][0], $r['outs'][1]) && $r['outs'][0] !== null
            && $r['outs'][0] === $r['outs'][1];
        $detail = '';
        if (!$ok) {
            $detail = '两次渲染输出不一致或渲染失败'
                . (isset($r['err']) && $r['err'] !== '' ? '（' . substr($r['err'], 0, 100) . '）' : '');
        }
        $this->assertTrue($ok, $message, $detail);
    }

    /**
     * 独立子进程执行 PHP 片段（stderr 分离 + 退出码）
     *
     * 用于需要精确输出比对/文件计数的专项场景（嵌套 cache 等）。
     *
     * @param string $code PHP 代码（不含 <?php 前缀）
     * @return array array('out' => stdout, 'err' => stderr, 'exit' => 退出码)
     */
    private static function runPhpCapture($code)
    {
        $script = tempnam(sys_get_temp_dir(), 'zte_sdm_run_') . '.php';
        $errFile = tempnam(sys_get_temp_dir(), 'zte_sdm_err_') . '.log';
        file_put_contents($script, "<?php\n" . $code);
        $lines = array();
        $exit = 0;
        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
            . ' 2> ' . escapeshellarg($errFile),
            $lines,
            $exit
        );
        @unlink($script);
        $stderr = is_file($errFile) ? file_get_contents($errFile) : '';
        @unlink($errFile);
        return array('out' => implode("\n", $lines), 'err' => $stderr, 'exit' => $exit);
    }

    // ---------- 维度一：include/template 跨文件嵌套 ----------

    private function testIncludeTemplateMatrix()
    {
        // 批处理场景（子模板文件名带场景前缀避免批内冲突）
        $cases = array(
            't01 主template子模板含loop-if' => array(
                'main' => 'M[<!--{template t1_sub.htm}-->]',
                'files' => array(
                    't1_sub.htm' => 'S[<!--{loop $pairs as $p}-->({$p})<!--{/loop}--><!--{if $flag}-->F<!--{/if}-->]',
                ),
                'vars' => array('pairs' => array('a', 'b'), 'flag' => 1),
                'expect' => 'M[S[(a)(b)F]]',
            ),
            't02 loop体template每迭代包含' => array(
                'main' => '[<!--{loop $pairs as $p}--><!--{template t1_item.htm}--><!--{/loop}-->]',
                'files' => array('t1_item.htm' => 'I({$p})'),
                'vars' => array('pairs' => array('x', 'y', 'z')),
                'expect' => '[I(x)I(y)I(z)]',
            ),
            't03 template链A-B-C' => array(
                'main' => 'A[<!--{template t1_b.htm}-->]',
                'files' => array(
                    't1_b.htm' => 'B[<!--{template t1_c.htm}-->]',
                    't1_c.htm' => 'C',
                ),
                'expect' => 'A[B[C]]',
            ),
            't04 template深链含loop变量继承' => array(
                'main' => 'M3[<!--{template t1_mid.htm}-->]',
                'files' => array(
                    't1_mid.htm' => 'M2[<!--{template t1_leaf.htm}-->]',
                    't1_leaf.htm' => 'L[<!--{loop $pairs as $p}-->({$p})<!--{/loop}-->]',
                ),
                'vars' => array('pairs' => array('d1', 'd2')),
                'expect' => 'M3[M2[L[(d1)(d2)]]]',
            ),
            't05 template嵌include(子模板含PHP包含)' => array(
                'main' => 'M[<!--{template t1_sub5.htm}-->]',
                'files' => array(
                    't1_sub5.htm' => 'T[<!--{include t1_helper.php}-->]',
                    't1_helper.php' => '<?php echo "PHPX";',
                ),
                'expect' => 'M[T[PHPX]]',
            ),
            't06 include嵌template(PHP内调引擎渲染子模板)' => array(
                'main' => 'M[<!--{include t1_wrap.php}-->]',
                'files' => array(
                    't1_wrap.php' => '<?php echo Zandy_Template::outString("t1_inner.htm", $GLOBALS["siteConf"]["tplBaseDir"], $GLOBALS["siteConf"]["tplCacheBaseDir"]);',
                    't1_inner.htm' => 'C5',
                ),
                'expect' => 'M[C5]',
            ),
            't07 loop体include-PHP每迭代执行' => array(
                'main' => '[<!--{loop $pairs as $p}--><!--{include t1_cnt.php}--><!--{/loop}-->]',
                'files' => array('t1_cnt.php' => '<?php echo "E";'),
                'vars' => array('pairs' => array('a', 'b', 'c')),
                'expect' => '[EEE]',
            ),
            't08 include_once同文件幂等' => array(
                'main' => 'A<!--{include_once t1_once.php}-->B<!--{include_once t1_once.php}-->C',
                'files' => array('t1_once.php' => '<?php echo "ONCE";'),
                'expect' => 'AONCEBC',
            ),
            't09 include动态变量路径' => array(
                'main' => 'A<!--{set $f = "t1_dyn.php"}--><!--{include $f}-->B',
                'files' => array('t1_dyn.php' => '<?php echo "DYN";'),
                'expect' => 'ADYNB',
            ),
            't10 template相对子目录' => array(
                'main' => 'M[<!--{template sub/x.htm}-->]',
                'files' => array('sub/x.htm' => 'SUBX={$sv}'),
                'vars' => array('sv' => 'V8'),
                'expect' => 'M[SUBX=V8]',
            ),
            't13 include-htm原始PHP语义标签不解析' => array(
                'main' => 'M[<!--{include t1_fake.htm}-->]',
                'files' => array('t1_fake.htm' => 'RAW{$nov}<!--{if true}-->IFT<!--{/if}-->'),
                // 契约锁定：include 目标按 PHP 语义执行，模板标签原样输出（不解析）
                'expect' => 'M[RAW{$nov}<!--{if true}-->IFT<!--{/if}-->]',
            ),
            't14 template-with传参' => array(
                'main' => 'M[<!--{template t1_kid.htm with=["k"=>"W11"]}-->]',
                'files' => array('t1_kid.htm' => 'K={$k}'),
                'expect' => 'M[K=W11]',
            ),
        );
        $results = self::renderBatch($cases);
        $byName = self::indexResults($results);
        foreach ($cases as $name => $c) {
            $r = isset($byName[$name]) ? $byName[$name] : array('outs' => array(null), 'err' => '未执行');
            $this->assertScenario($r, $c['expect'], '维度一 ' . $name);
        }

        // halt/静默语义场景：独立子进程（批内 halt 会终止整批）
        $root = self::makeRoot('zte_sdm_t11_');
        $r = self::runScenario(
            $root,
            'main.htm',
            array('main.htm' => 'M[<!--{template nothere.htm}-->]AFTER'),
            array(),
            array()
        );
        $this->assertTrue($r['exit'] === 255,
            '维度一 template缺失文件渲染中断（exit 255）',
            '实际退出码 ' . $r['exit']);
        $this->assertTrue(strpos($r['out'], 'does not exists') !== false && strpos($r['out'], 'AFTER') === false,
            '维度一 template缺失文件输出诊断页且中断后续内容',
            '实际输出 [' . substr($r['out'], 0, 120) . ']');

        $root = self::makeRoot('zte_sdm_t12_');
        $r = self::runScenario(
            $root,
            'main.htm',
            array('main.htm' => 'M[<!--{include nothere.php}-->]AFTER'),
            array(),
            array()
        );
        $this->assertTrue($r['exit'] === 0 && $r['out'] === 'M[]AFTER',
            '维度一 include缺失文件warning静默继续渲染（stdout 干净）',
            '退出码 ' . $r['exit'] . ' 输出 [' . substr($r['out'], 0, 120) . ']');
        $this->assertTrue(strpos($r['err'], 'Warning') !== false,
            '维度一 include缺失文件warning仅进stderr',
            'stderr [' . substr($r['err'], 0, 120) . ']');
    }

    // ---------- 维度二：fragment-cache 缓存块交叉 ----------

    private function testFragmentCacheCross()
    {
        $pairs = array('L1', 'L2');
        // 两两矩阵：cache × 内置块（8 组合）——全部渲染两次做两态断言
        $cases = array(
            'c_cache>loop' => array(
                'main' => '<!--{cache key="x1c" time="60"}-->X<!--{loop $pairs as $ip}-->({$ip})<!--{/loop}--><!--{/cache}-->',
                'renders' => 2,
                'expect' => 'X(L1)(L2)',
            ),
            'c_loop>cache' => array(
                // 实测锁定：迭代同 key——首迭代写缓存，后续迭代命中首迭代内容
                'main' => '<!--{loop $pairs as $op}--><!--{cache key="x2c" time="60"}-->[{$op}]<!--{/cache}--><!--{/loop}-->',
                'renders' => 2,
                'expect' => '[L1][L1]',
            ),
            'c_cache>foreach' => array(
                'main' => '<!--{cache key="x3c" time="60"}-->X<!--{foreach $pairs as $ip}--><{$ip}><!--{/foreach}--><!--{/cache}-->',
                'renders' => 2,
                'expect' => 'X<L1><L2>',
            ),
            'c_foreach>cache' => array(
                'main' => '<!--{foreach $pairs as $op}--><!--{cache key="x4c" time="60"}-->[{$op}]<!--{/cache}--><!--{/foreach}-->',
                'renders' => 2,
                'expect' => '[L1][L1]',
            ),
            'c_cache>if' => array(
                'main' => '<!--{cache key="x5c" time="60"}-->X<!--{if true}-->IF<!--{/if}--><!--{/cache}-->',
                'renders' => 2,
                'expect' => 'XIF',
            ),
            'c_if>cache' => array(
                'main' => '<!--{if true}--><!--{cache key="x6c" time="60"}-->ICK<!--{/cache}--><!--{/if}-->',
                'renders' => 2,
                'expect' => 'ICK',
            ),
            'c_cache>autoescape' => array(
                'main' => '<!--{cache key="x7c" time="60"}-->X<!--{autoescape html}-->AE{$plain}<!--{/autoescape}--><!--{/cache}-->',
                'vars' => array('pairs' => $pairs, 'plain' => 'ok'),
                'renders' => 2,
                'expect' => 'XAEok',
            ),
            'c_autoescape>cache' => array(
                'main' => '<!--{autoescape html}--><!--{cache key="x8c" time="60"}-->ACK<!--{/cache}--><!--{/autoescape}-->',
                'renders' => 2,
                'expect' => 'ACK',
            ),
        );
        $results = self::renderBatch($cases);
        $byName = self::indexResults($results);
        foreach ($cases as $name => $c) {
            $r = isset($byName[$name]) ? $byName[$name] : array('outs' => array(null), 'err' => '未执行');
            $this->assertScenario($r, $c['expect'], '维度二 ' . $name . ' 输出正确');
            $this->assertTwoStateEqual($r, '维度二 ' . $name . ' 命中两态逐字节一致');
        }

        // 嵌套缓存块专项（key 不同）：输出正确 + 两态一致 + 缓存文件现状锁定
        $nested = array(
            'c_cache>cache嵌套不同key' => array(
                'main' => '<!--{cache key="nc_out" time="60"}-->O[<!--{cache key="nc_in" time="60"}-->I<!--{/cache}-->]<!--{/cache}-->',
                'renders' => 2,
                'expect' => 'O[I]',
            ),
        );
        $root = self::makeRoot('zte_sdm_nc_');
        self::writeTpl($root, 'main.htm', $nested['c_cache>cache嵌套不同key']['main']);
        $code = self::bootstrapCode($root);
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ";\n";
        $code .= '$o1 = Zandy_Template::outString("main.htm", ' . var_export($root . 'tpl/', true) . ', '
            . var_export($root . 'cache/', true) . ', false, array());' . "\n"
            . '$o2 = Zandy_Template::outString("main.htm", ' . var_export($root . 'tpl/', true) . ', '
            . var_export($root . 'cache/', true) . ', false, array());' . "\n"
            . '$fragCount = count((array)glob(' . var_export($root . 'cache/fragments/*.cache', true) . '));' . "\n"
            . 'echo json_encode(array($o1, $o2, $fragCount), JSON_UNESCAPED_SLASHES);';
        $r = self::runPhpReturn($code);
        $decoded = json_decode($r['out'], true);
        $this->assertTrue(is_array($decoded) && $decoded[0] === 'O[I]' && $decoded[1] === 'O[I]',
            '维度二 嵌套cache不同key 输出正确且两态一致',
            '实际 [' . substr($r['out'], 0, 120) . ']');
        // 实测锁定：嵌套 cache 仅外层生成独立缓存文件（内层无 fragments 文件）
        // ——与文档"内层缓存独立"矛盾，疑似 bug 已报告；此处锁定现状防无声变化
        $this->assertTrue(is_array($decoded) && $decoded[2] === 1,
            '维度二 嵌套cache缓存文件数现状锁定（仅外层独立文件）',
            '实际 fragCount [' . (is_array($decoded) ? var_export($decoded[2], true) : '解析失败') . ']');

        // 同 key 嵌套（重名）：输出正确 + 两态一致 + 单缓存文件
        $root = self::makeRoot('zte_sdm_ck_');
        self::writeTpl($root, 'main.htm', '<!--{cache key="same" time="60"}-->O[<!--{cache key="same" time="60"}-->I<!--{/cache}-->]<!--{/cache}-->');
        $code = self::bootstrapCode($root);
        $code .= "require_once " . var_export(self::baseDir() . '/plugins/fragment-cache.php', true) . ";\n";
        $code .= '$o1 = Zandy_Template::outString("main.htm", ' . var_export($root . 'tpl/', true) . ', '
            . var_export($root . 'cache/', true) . ', false, array());' . "\n"
            . '$o2 = Zandy_Template::outString("main.htm", ' . var_export($root . 'tpl/', true) . ', '
            . var_export($root . 'cache/', true) . ', false, array());' . "\n"
            . '$fragCount = count((array)glob(' . var_export($root . 'cache/fragments/*.cache', true) . '));' . "\n"
            . 'echo json_encode(array($o1, $o2, $fragCount), JSON_UNESCAPED_SLASHES);';
        $r = self::runPhpReturn($code);
        $decoded = json_decode($r['out'], true);
        $this->assertTrue(is_array($decoded) && $decoded[0] === 'O[I]' && $decoded[1] === 'O[I]' && $decoded[2] === 1,
            '维度二 嵌套cache同key 输出正确两态一致单缓存文件',
            '实际 [' . substr($r['out'], 0, 120) . ']');
    }

    // ---------- 维度三：macro 定义+调用嵌套 ----------

    private function testMacroNesting()
    {
        $cases = array(
            'm01 macro定义含loop-if' => array(
                'main' => '<!--{macro name="ml1" items="" flag=""}--><!--{loop $items as $it}-->[{$it}]<!--{/loop}--><!--{if $flag}-->F<!--{/if}--><!--{/macro}--><!--{call name="ml1" items="$myItems" flag="1"}-->',
                'vars' => array('myItems' => array('m1', 'm2')),
                'expect' => '[m1][m2]F',
            ),
            'm02 loop体call迭代调用' => array(
                'main' => '<!--{macro name="mi1" p=""}--><{$p}><!--{/macro}--><!--{loop $pairs as $p}--><!--{call name="mi1" p="$p"}--><!--{/loop}-->',
                'vars' => array('pairs' => array('q1', 'q2')),
                'expect' => '<q1><q2>',
            ),
            'm03 macro参数注入与默认值' => array(
                'main' => '<!--{macro name="mp1" a="" b=""}-->A={$a};B={$b}<!--{/macro}--><!--{call name="mp1" a="AV" b="BV"}--><!--{call name="mp1"}-->',
                'expect' => 'A=AV;B=BVA=;B=',
            ),
            'm04 call实参变量直通表达式' => array(
                'main' => '<!--{macro name="me1" v=""}-->E=[{$v}]<!--{/macro}--><!--{call name="me1" v="$ctxVar"}-->',
                'vars' => array('ctxVar' => 'CTX'),
                'expect' => 'E=[CTX]',
            ),
            'm05 call先于macro定义(两趟收集)' => array(
                'main' => '<!--{call name="late1" v="LV"}--><!--{macro name="late1" v=""}-->L({$v})<!--{/macro}-->',
                'expect' => 'L(LV)',
            ),
            'm06 宏定义体不输出仅call展开' => array(
                'main' => 'BEFORE<!--{macro name="mm6" p="v"}-->M6({$p})<!--{/macro}-->MID<!--{call name="mm6" p="PV"}-->AFTER',
                'expect' => 'BEFOREMIDM6(PV)AFTER',
            ),
            // 以下三条为实测锁定的现状行为（疑似 bug 已单独报告，防未来无声变化）
            'm07 宏体内call不递归展开(现状锁定)' => array(
                'main' => '<!--{macro name="in7" x=""}-->I({$x})<!--{/macro}--><!--{macro name="out7"}-->O[<!--{call name="in7" x="CC"}-->]<!--{/macro}--><!--{call name="out7"}-->',
                // 契约锁定：宏体展开为文本后不再二次预处理，call 标签字面残留
                'expect' => 'O[<!--{call name="in7" x="CC"}-->]',
            ),
            'm08 宏体内call无引号表达式参数替换(现状锁定)' => array(
                'main' => '<!--{macro name="in8" x=""}-->I({$x})<!--{/macro}--><!--{macro name="out8" y=""}-->O[<!--{call name="in8" x=$y}-->]<!--{/macro}--><!--{call name="out8" y="YY"}-->',
                // 契约锁定：外层参数 $y 替换为带引号字面量 "YY"，内层 call 残留
                'expect' => 'O[<!--{call name="in8" x="YY"}-->]',
            ),
            'm09 宏体内call引号内表达式引号叠加(现状锁定)' => array(
                'main' => '<!--{macro name="in9" x=""}-->I({$x})<!--{/macro}--><!--{macro name="out9" y=""}-->O[<!--{call name="in9" x="$y"}-->]<!--{/macro}--><!--{call name="out9" y="YY"}-->',
                // 契约锁定：x="$y" 中 $y 替换为 "YY"（带引号）→ 引号叠加 x=""YY""
                'expect' => 'O[<!--{call name="in9" x=""YY""}-->]',
            ),
        );
        $results = self::renderBatch($cases);
        $byName = self::indexResults($results);
        foreach ($cases as $name => $c) {
            $r = isset($byName[$name]) ? $byName[$name] : array('outs' => array(null), 'err' => '未执行');
            $this->assertScenario($r, $c['expect'], '维度三 ' . $name);
        }
    }

    // ---------- 维度四：set 变量作用域交叉 ----------

    private function testSetScopeCross()
    {
        $cases = array(
            's01 set表达式形态矩阵' => array(
                // 字符串/数字/count()/算术/拼接 五形态（实测全部支持）
                'main' => 'A<!--{set $v = "SV"}-->[{$v}]B<!--{set $n = 42}-->[{$n}]C<!--{set $c = count($items)}-->[{$c}]D<!--{set $x = 1 + 2}-->[{$x}]E<!--{set $t = "a" . "b"}-->[{$t}]',
                'vars' => array('items' => array(1, 2, 3, 4)),
                'expect' => 'A[SV]B[42]C[4]D[3]E[ab]',
            ),
            's02 set数组字面量与多维下标' => array(
                'main' => '<!--{set $arr = array("k1" => "V1", "k2" => "V2")}-->[{$arr["k1"]}][{$arr["k2"]}]<!--{set $deep = array("a" => array("b" => "DD"))}-->[{$deep["a"]["b"]}]',
                'expect' => '[V1][V2][DD]',
            ),
            's03 set后loop内使用' => array(
                'main' => '<!--{set $v = "PRE"}--><!--{loop $pairs as $p}-->[{$v}-{$p}]<!--{/loop}-->',
                'vars' => array('pairs' => array('a', 'b')),
                'expect' => '[PRE-a][PRE-b]',
            ),
            's04 set在loop体内覆盖与保持(实测锁定)' => array(
                // 实测锁定：迭代中赋值生效，循环结束后保持最后一次值
                'main' => '<!--{loop $pairs as $p}--><!--{set $acc = $p}-->[{$acc}]<!--{/loop}-->END[{$acc}]',
                'vars' => array('pairs' => array('1st', '2nd', '3rd')),
                'expect' => '[1st][2nd][3rd]END[3rd]',
            ),
            's05 set跨迭代累加' => array(
                'main' => '<!--{set $acc = 0}--><!--{loop $pairs as $p}--><!--{set $acc = $acc + 1}-->[{$acc}]<!--{/loop}-->FIN[{$acc}]',
                'vars' => array('pairs' => array('a', 'b', 'c')),
                'expect' => '[1][2][3]FIN[3]',
            ),
            's06 set后if条件使用' => array(
                'main' => '<!--{set $v = "OK"}--><!--{if $v}-->Y[{$v}]<!--{else}-->N<!--{/if}--><!--{set $z = 0}--><!--{if $z}-->Z<!--{else}-->NZ<!--{/if}--><!--{set $c = count($items)}--><!--{if $c > 2}-->BIG<!--{else}-->SMALL<!--{/if}-->',
                'vars' => array('items' => array(1, 2, 3)),
                'expect' => 'Y[OK]NZBIG',
            ),
            's07 set后cache块内使用' => array(
                'main' => '<!--{set $v = "SET5"}--><!--{cache key="s7c" time="60"}-->C[{$v}]<!--{/cache}-->',
                'renders' => 2,
                'expect' => 'C[SET5]',
            ),
            's08 loop内set与cache交叉(实测锁定)' => array(
                // 实测锁定：迭代同 key——第二迭代命中首迭代缓存内容
                'main' => '<!--{loop $pairs as $p}--><!--{set $cap = "CAP"}--><!--{cache key="s8c" time="60"}-->[{$cap}]<!--{/cache}--><!--{/loop}-->',
                'vars' => array('pairs' => array('a', 'b')),
                'renders' => 2,
                'expect' => '[CAP][CAP]',
            ),
        );
        $results = self::renderBatch($cases);
        $byName = self::indexResults($results);
        foreach ($cases as $name => $c) {
            $r = isset($byName[$name]) ? $byName[$name] : array('outs' => array(null), 'err' => '未执行');
            $this->assertScenario($r, $c['expect'], '维度四 ' . $name);
            if (!empty($c['renders']) && $c['renders'] > 1) {
                $this->assertTwoStateEqual($r, '维度四 ' . $name . ' 命中两态逐字节一致');
            }
        }
    }

    // ---------- 维度五：表达式形态 × 宿主指令矩阵（36 组合） ----------

    private function testExpressionHostMatrix()
    {
        // 6 形态（{$} 插值/数组/多维/管道链/带参管道/echo）
        $forms = array(
            'var' => array('{$v}', 'hello world'),
            'arr' => array('{$arr["k"]}', 'AK'),
            'deep' => array('{$a["x"]["y"]}', 'DEEP'),
            'pipe' => array('{$v|upper|truncate:5}', 'HELLO'),
            'pipearg' => array('{$long|truncate:4}', 'abcd'),
            'echo' => array('{echo strtoupper($v)}', 'HELLO WORLD'),
        );
        // 6 宿主（KEY 占位缓存键、EXPR 占位表达式）
        $hosts = array(
            'bare' => '[EXPR]',
            'if' => '<!--{if true}-->[EXPR]<!--{/if}-->',
            'loop' => '<!--{loop $pairs as $lp}-->[EXPR]<!--{/loop}-->',
            'autoescape' => '<!--{autoescape html}-->[EXPR]<!--{/autoescape}-->',
            'cache' => '<!--{cache key="KEY" time="60"}-->[EXPR]<!--{/cache}-->',
            'foreach' => '<!--{foreach $pairs as $fp}-->[EXPR]<!--{/foreach}-->',
        );
        $vars = array(
            'pairs' => array('L1', 'L2'),
            'v' => 'hello world',
            'arr' => array('k' => 'AK'),
            'a' => array('x' => array('y' => 'DEEP')),
            'long' => 'abcdef',
        );
        $cases = array();
        // 各组合期望出现次数：迭代宿主 2 次（pairs 两元素），其余 1 次
        $hostTimes = array('bare' => 1, 'if' => 1, 'loop' => 2, 'autoescape' => 1, 'cache' => 1, 'foreach' => 2);
        foreach ($forms as $fName => $fSpec) {
            foreach ($hosts as $hName => $hTpl) {
                $key = $fName . '>' . $hName;
                $tpl = str_replace('EXPR', $fSpec[0], $hTpl);
                $tpl = str_replace('KEY', 'ex_' . $fName . '_' . $hName, $tpl);
                $cases[$key] = array(
                    'main' => $tpl,
                    'vars' => $vars,
                    'expect' => '[' . $fSpec[1] . ']',
                    'times' => $hostTimes[$hName],
                    'renders' => $hName === 'cache' ? 2 : 1,
                );
            }
        }
        $results = self::renderBatch($cases);
        $byName = self::indexResults($results);
        foreach ($cases as $name => $c) {
            $r = isset($byName[$name]) ? $byName[$name] : array('outs' => array(null), 'err' => '未执行');
            $ok = !empty($r) && isset($r['outs'][0]) && $r['outs'][0] !== null;
            $detail = '';
            if (!$ok) {
                $detail = '渲染失败: ' . (isset($r['err']) ? substr($r['err'], 0, 120) : '未执行');
            } else {
                $out = $r['outs'][0];
                $count = substr_count($out, $c['expect']);
                if ($count !== $c['times']) {
                    $ok = false;
                    $detail = '期望出现 ' . $c['times'] . ' 次实际 ' . $count . ' 次，输出 [' . substr($out, 0, 120) . ']';
                } elseif (strpos($out, '<!--{') !== false) {
                    $ok = false;
                    $detail = '标签泄漏: ' . substr($out, 0, 120);
                } elseif ($c['renders'] > 1 && (!isset($r['outs'][1]) || $r['outs'][1] !== $r['outs'][0])) {
                    $ok = false;
                    $detail = 'cache 宿主两态不一致';
                }
            }
            $this->assertTrue($ok, '维度五 表达式×宿主 ' . $name, $detail);
        }
    }

    // ---------- 维度六：随机 fuzz v2（固定种子） ----------

    private function testRandomFuzzV2()
    {
        mt_srand(20261202); // 固定种子：可复现
        $dirs = array('if', 'foreach', 'loop', 'autoescape', 'cache', 'when');
        $cases = array();
        $meta = array(); // 轮次 => 深度/标记清单（断言用）
        for ($round = 0; $round < 30; $round++) {
            $depth = mt_rand(1, 6);
            // 宏定义前置（宏体纯标记文本，体不含指令——避免嵌套 call 现状行为干扰）
            $tpl = '<!--{macro name="fzM' . $round . '" x=""}-->MA' . $round . '[{$x}]<!--{/macro}-->';
            $stack = array();
            $setMarks = array();
            $callMarks = array();
            for ($d = 0; $d < $depth; $d++) {
                $dir = $dirs[mt_rand(0, count($dirs) - 1)];
                // when 体内嵌 when 非法——when 仅作栈顶外层（与 NestComb 同策略）
                if ($dir === 'when' && !empty($stack)) {
                    $dir = 'if';
                }
                $vName = 'fz' . $round . '_' . $d;
                if ($dir === 'if') {
                    $tpl .= '<!--{if true}-->';
                    $stack[] = '/if';
                } elseif ($dir === 'when') {
                    $tpl .= '<!--{when true}-->';
                    $stack[] = '/when';
                } elseif ($dir === 'autoescape') {
                    $tpl .= '<!--{autoescape html}-->';
                    $stack[] = '/autoescape';
                } elseif ($dir === 'foreach') {
                    $tpl .= '<!--{foreach $pairs as $' . $vName . '}-->';
                    $stack[] = '/foreach';
                } elseif ($dir === 'loop') {
                    $tpl .= '<!--{loop $pairs as $' . $vName . '}-->';
                    $stack[] = '/loop';
                } else {
                    $tpl .= '<!--{cache key="fz' . $round . '_d' . $d . '" time="60"}-->';
                    $stack[] = '/cache';
                }
                $tpl .= 'L' . $d;
                // set 注入（赋值 + 输出标记）
                if (mt_rand(0, 1) === 1) {
                    $tpl .= '<!--{set $' . $vName . 's = \'S' . $round . 'D' . $d . '\'}-->[{$' . $vName . 's}]';
                    $setMarks[] = '[S' . $round . 'D' . $d . ']';
                }
                // macro call 注入（展开标记 MA{round}[X{round}D{d}]）
                if (mt_rand(0, 1) === 1) {
                    $tpl .= '<!--{call name="fzM' . $round . '" x="X' . $round . 'D' . $d . '"}-->';
                    $callMarks[] = 'MA' . $round . '[X' . $round . 'D' . $d . ']';
                }
            }
            while (!empty($stack)) {
                $tpl .= '<!--{' . array_pop($stack) . '}-->';
            }
            $cases['fuzz' . $round] = array(
                'main' => $tpl,
                'vars' => array('pairs' => array('p1', 'p2')),
            );
            $meta['fuzz' . $round] = array(
                'depth' => $depth,
                'setMarks' => $setMarks,
                'callMarks' => $callMarks,
            );
        }
        $results = self::renderBatch($cases);
        $byName = self::indexResults($results);
        $failCount = 0;
        foreach ($cases as $name => $c) {
            $m = $meta[$name];
            $r = isset($byName[$name]) ? $byName[$name] : array('outs' => array(null), 'err' => '未执行');
            $ok = !empty($r) && isset($r['outs'][0]) && $r['outs'][0] !== null;
            $detail = '';
            if (!$ok) {
                $detail = '渲染失败: ' . (isset($r['err']) ? substr($r['err'], 0, 120) : '未执行');
            } else {
                $out = $r['outs'][0];
                if (strpos($out, '<!--{') !== false) {
                    $ok = false;
                    $detail = '标签泄漏: ' . substr($out, 0, 120);
                }
                if ($ok) {
                    foreach ($m['setMarks'] as $mark) {
                        if (strpos($out, $mark) === false) {
                            $ok = false;
                            $detail = 'set 标记缺失 [' . $mark . ']';
                            break;
                        }
                    }
                }
                if ($ok) {
                    foreach ($m['callMarks'] as $mark) {
                        if (strpos($out, $mark) === false) {
                            $ok = false;
                            $detail = 'call 展开标记缺失 [' . $mark . ']';
                            break;
                        }
                    }
                }
            }
            if (!$ok) {
                $failCount++;
            }
            $this->assertTrue($ok,
                '维度六 fuzz v2 轮次 ' . substr($name, 4) . '（深度 ' . $m['depth'] . '）零 fatal 零泄漏 标记齐全',
                $detail);
        }
        $this->assertTrue($failCount === 0,
            "维度六 fuzz v2 30 轮聚合（固定种子 20261202，深度 1-6）零失败",
            "失败 {$failCount} 轮");
    }
}

/**
 * 独立子进程执行 PHP 片段（返回 stdout/stderr/退出码）
 *
 * 与 TestKit::runPhp 的差异：带退出码 + stderr 分离返回（嵌套 cache
 * 专项需要精确的输出比对与文件计数，不用 exec 行数组拼合）。
 */
function zte_sdm_run_php($code)
{
    $script = tempnam(sys_get_temp_dir(), 'zte_sdm_run_') . '.php';
    $errFile = tempnam(sys_get_temp_dir(), 'zte_sdm_err_') . '.log';
    file_put_contents($script, "<?php\n" . $code);
    $out = '';
    $exit = 0;
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
        . ' 2> ' . escapeshellarg($errFile);
    $out = shell_exec($cmd);
    $exit = isset($GLOBALS['_zte_sdm_last_exit']) ? $GLOBALS['_zte_sdm_last_exit'] : 0;
    $stderr = is_file($errFile) ? file_get_contents($errFile) : '';
    @unlink($script);
    @unlink($errFile);
    return array('out' => (string)$out, 'err' => $stderr, 'exit' => $exit);
}

/** 兼容包装：exec 第三参取退出码（PHP 5.6 引用传参形态） */
function zte_sdm_run_php_with_code($code)
{
    $script = tempnam(sys_get_temp_dir(), 'zte_sdm_run_') . '.php';
    $errFile = tempnam(sys_get_temp_dir(), 'zte_sdm_err_') . '.log';
    file_put_contents($script, "<?php\n" . $code);
    $lines = array();
    $exit = 0;
    exec(
        escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script)
        . ' 2> ' . escapeshellarg($errFile),
        $lines,
        $exit
    );
    @unlink($script);
    $stderr = is_file($errFile) ? file_get_contents($errFile) : '';
    @unlink($errFile);
    return array('out' => implode("\n", $lines), 'err' => $stderr, 'exit' => $exit);
}

$t = new SyntaxDimensionMatrixTest();
$ok = $t->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
