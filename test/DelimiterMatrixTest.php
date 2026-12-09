<?php
/**
 * 定界符组合矩阵回归测试（定界符任意可配置特性）
 *
 * 4 个定界符常量（ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT/RIGHT、
 * ZANDY_TEMPLATE_DELIMITER_VAR_LEFT/RIGHT）在任意合理值组合下，引擎
 * 全部语法面必须正常工作。覆盖三类消歧形态：
 *   - 分离形态：LOGIC 与 VAR 左定界符互不重叠（默认 <!--{ }--> 等）
 *   - 同位形态：两者相同或互为前缀（{ }、[[ ]]）——输出形态优先探测
 *   - 包含形态：LOGIC_LEFT 以 VAR_LEFT 结尾（[[{ }]]、<!--{ }-->）——
 *     LOGIC 需完整配对 + 已知指令名，否则回退 VAR/文本
 *
 * 每组组合在独立 PHP 子进程中「先 define 后 require」引擎（define 守卫
 * 允许外部预定义覆盖），跑同一套核心语法电池：if/elseif/else、两层嵌套
 * loop、VAR 输出、常量、time、echo、过滤器链、trans、literal、CSS 不误吞、
 * 混合模板、同位/包含消歧形态、空白控制修饰符、模板注释、php 块、switch、
 * template/include。
 *
 * 另含：常量守卫与校验测试（空串/NUL halt、外部预定义生效、包含形态
 * 允许配置）与随机组合 fuzz（固定种子，编译/产物 lint/渲染确定性不变量）。
 *
 * 编写守则：halt 会 die 的用例一律子进程验证；模板片段一律单引号拼接。
 */

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class DelimiterMatrixTest extends TestKit
{
    private $baseDir;
    /** 夹具目录（惰性创建，template/include 用例的子模板所在） */
    private $fixtureDir;

    public function __construct()
    {
        $this->baseDir = dirname(__DIR__);
    }

    public function run()
    {
        $this->testMatrixBatteries();
        $this->testConstantGuards();
        $this->testRandomFuzz();

        return $this->summary('定界符组合矩阵测试');
    }

    // ==================== 组合矩阵 ====================

    /**
     * 8 组定界符组合：默认 / 方括号同位 / 前缀包含 / 花括号同位 /
     * 双横线 / 百分号 + 定界 VAR / 纯 HTML 注释形态 / 花括号井号。
     * sharevar = 消歧形态用例 array(模板, 期望输出)，模板中 LOGIC 体
     * 直接是 $v（无指令名）——各组合按自身消歧规则给出期望。
     */
    private function getCombos()
    {
        return array(
            'default' => array(
                'delims' => array('<!--{', '}-->', '{', '}'),
                // 包含形态：LOGIC_LEFT 尾部 { 与 VAR 标记共享——{$v} 按输出生效（v1.14.x 消歧 refinement）
                'sharevar' => array('{L}$v{R}', '<!--hello-->'),
            ),
            'bracket' => array(
                'delims' => array('[[', ']]', '[[', ']]'),
                // 同位形态：LOGIC=VAR 同定界符——输出形态优先探测
                'sharevar' => array('{L}$v{R}', 'hello'),
            ),
            'innerbrace' => array(
                'delims' => array('[[{', '}]]', '{', '}'),
                // 包含形态：[[{$v}]]——body 首词非指令名且输出形态匹配 → 回退 VAR，[[ ]] 保持静态
                'sharevar' => array('[[{$v}]]', '[[hello]]'),
            ),
            'samebrace' => array(
                'delims' => array('{', '}', '{', '}'),
                // 同位形态：{$v} 输出 / {if $x} 逻辑 / CSS 文本三态并存
                'sharevar' => array('{L}$v{R}', 'hello'),
            ),
            'dash' => array(
                'delims' => array('{--', '--}}', '{{', '}}'),
                // 分离形态：LOGIC 体首词非指令名 → 未知指令字面保留（无包含关系，不回退）
                'sharevar' => array('{L}$v{R}', '{--$v--}}'),
            ),
            'percent' => array(
                'delims' => array('[%', '%]', '{$', '$}'),
                'sharevar' => array('{L}$v{R}', '[%$v%]'),
            ),
            'htmlcomment' => array(
                'delims' => array('<!--', '-->', '{{', '}}'),
                'sharevar' => array('{L}$v{R}', '<!--$v-->'),
            ),
            'bracehash' => array(
                'delims' => array('{#', '#}', '{{', '}}'),
                'sharevar' => array('{L}$v{R}', '{#$v#}'),
            ),
        );
    }

    /** 核心语法电池：模板含 {L}{R}{VL}{VR} 占位符；期望值含 {V}{PV} 标记或正则匹配器 */
    private function getCases()
    {
        return array(
            // if / elseif / else 分支
            'if' => array(
                '{L}if $x{R}A{L}elseif $y{R}B{L}else{R}C{L}/if{R}',
                'A',
            ),
            // 两层嵌套 loop（内层输出用本组合 VAR 形态）
            'loop2' => array(
                '{L}loop $rows as $r{R}({L}loop $r as $c{R}[{VL}$c{VR}]{L}/loop{R}){L}/loop{R}',
                '([a][b])([c][d])',
            ),
            // VAR 输出
            'var' => array('X{VL}$v{VR}Y', 'XhelloY'),
            // PHP 常量输出
            'const' => array('K{VL}PHP_VERSION{VR}!', 'K{PV}!'),
            // time 输出（正则匹配器）
            'time' => array('T{VL}time{VR}!', array('/^T\d+!$/')),
            // echo 表达式输出
            'echo' => array('E{VL}echo strtoupper($v){VR}!', 'EHELLO!'),
            // 过滤器链（filters.php 提供 upper）
            'pipe' => array('P{VL}$v|upper{VR}', 'PHELLO'),
            // trans 语言键
            'trans' => array('TR~{L}trans key="greet"{R}~', 'TR~你好~'),
            // literal 原始捕获：内部输出/指令形态原样保留
            'literal' => array(
                '{L}literal{R}keep {VL}$x{VR} {L}if $z{R}raw{L}/literal{R}end',
                'keep {VL}$x{VR} {L}if $z{R}rawend',
            ),
            // CSS 花括号不误吞（静态文本不含本组合定界符序列，全部组合通用）
            'css' => array(
                '<style>.a{color:red}#b{margin:0}</style>',
                '<style>.a{color:red}#b{margin:0}</style>',
            ),
            // 混合模板：逻辑 + 输出同页
            'mixed' => array('H{L}if $x{R}{VL}$v{VR}{L}/if{R}T', 'HhelloT'),
            // 消歧形态（每组合专属模板与期望，见 getCombos 的 sharevar）
            'sharevar' => null,
            // 空白控制修饰符（紧邻定界符内侧的 -）
            'ws' => array('A  {L}if $x-{R}   X{L}-/if-{R}  Y', 'A  XY'),
            // 模板注释（适配形态：{L}* ... *{R}）
            'comment' => array('C~{L}* hidden note *{R}~D', 'C~~D'),
            // php 块原始捕获
            'phpblock' => array('PH~{L}php{R} echo "P1"; {L}/php{R}~', 'PH~P1~'),
            // switch 家族（$n=2 命中 default——switch 无隐式 break，不用 $n=1 防直落）
            'switch' => array(
                'S~{L}switch $n{R}{L}case 1{R}one{L}default{R}other{L}/switch{R}~',
                'S~other~',
            ),
            // template 指令（子模板产物嵌入，夹具用本组合 VAR 形态）
            'withtemplate' => array('W~{L}template m_tpl.htm{R}~', 'W~hello~'),
            // include 指令（历史语义：运行期原始包含，.htm 内容原样直出）
            'include' => array('N~{L}include m_inc.htm{R}~', 'N~I={VL}$v{VR}~'),
        );
    }

    private function testMatrixBatteries()
    {
        foreach ($this->getCombos() as $name => $combo) {
            $d = $combo['delims'];
            // 组装本组合的用例表（sharevar 为组合专属条目）
            $cases = array();
            foreach ($this->getCases() as $cn => $cv) {
                $cases[$cn] = ($cv === null) ? $combo['sharevar'] : $cv;
            }
            $this->writeFixtures($d[2], $d[3]);
            $results = $this->runBattery($d, $cases);
            foreach ($cases as $cn => $cv) {
                $tpl = str_replace(
                    array('{L}', '{R}', '{VL}', '{VR}'),
                    array($d[0], $d[1], $d[2], $d[3]),
                    $cv[0]
                );
                $label = strtoupper($name) . "/{$cn}";
                if (!isset($results[$cn])) {
                    $this->assertTrue(false, "{$label}：子进程无结果（模板: " . $this->clip($tpl) . '）');
                    continue;
                }
                $r = $results[$cn];
                if ($r['status'] !== 'OK') {
                    $this->assertTrue(false, "{$label}：编译/渲染失败——" . $this->clip($r['msg']) . '（模板: ' . $this->clip($tpl) . '）');
                    continue;
                }
                $label .= '（' . $this->clip($tpl, 46) . '）';
                if (is_array($cv[1])) {
                    // 正则匹配器
                    $this->assertTrue((bool)preg_match($cv[1][0], $r['out']), "{$label}：输出匹配 {$cv[1][0]}（实际: " . $this->clip($r['out']) . '）');
                } else {
                    $expect = str_replace(
                        array('{L}', '{R}', '{VL}', '{VR}', '{V}', '{PV}'),
                        array($d[0], $d[1], $d[2], $d[3], 'hello', phpversion()),
                        $cv[1]
                    );
                    $this->assertTrue($r['out'] === $expect, "{$label}：输出一致（实际: " . $this->clip($r['out']) . '，期望: ' . $this->clip($expect) . '）');
                }
            }
        }
    }

    // ==================== 常量守卫与校验 ====================

    private function testConstantGuards()
    {
        // 空 LOGIC_LEFT：首次使用（parse）时 halt 明确报错
        $r = $this->runGuardEx(array('', '}-->', '{', '}'));
        $this->assertTrue($r['halted'] && strpos($r['msg'], '定界符') !== false, '守卫：LOGIC_LEFT 为空串 → halt 明确报错（' . $this->clip($r['msg']) . '）');

        // 空 VAR_RIGHT：halt
        $r = $this->runGuardEx(array('<!--{', '}-->', '{', ''));
        $this->assertTrue($r['halted'] && strpos($r['msg'], '定界符') !== false, '守卫：VAR_RIGHT 为空串 → halt 明确报错（' . $this->clip($r['msg']) . '）');

        // NUL 字节：halt（NUL 可绕过文件系统/协议层校验，属安全面）
        $r = $this->runGuardEx(array("{\0", "\0}", '{', '}'));
        $this->assertTrue($r['halted'] && strpos($r['msg'], '定界符') !== false, '守卫：LOGIC 定界符含 NUL → halt（' . $this->clip($r['msg']) . '）');

        // 包含形态（LOGIC_LEFT 以 VAR_LEFT 结尾）允许配置——消歧兜底生效
        $r = $this->runGuardEx(array('[[{', '}]]', '{', '}'), '[[{$v}]]', '[[hello]]');
        $this->assertTrue(!$r['halted'] && $r['msg'] === 'OK', '守卫：LOGIC_LEFT 以 VAR_LEFT 结尾 → 允许配置且消歧正确（' . $this->clip($r['msg']) . '）');

        // require 前外部预定义：引擎守卫不覆盖既有常量
        $script = 'define("ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT", "[[");
define("ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT", "]]");
define("ZANDY_TEMPLATE_DELIMITER_VAR_LEFT", "[[");
define("ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT", "]]");
require_once ' . var_export($this->baseDir . '/Template.php', true) . ';
$tplDir = $GLOBALS["__mtx_tplDir"];
$cache = $GLOBALS["__mtx_cache"] . uniqid("g") . "/";
@mkdir($cache, 0777, true);
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => dirname($tplDir),
    "tplCacheBaseDir" => $cache,
    "tplDir" => $tplDir,
);
$okConst = constant("ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT") === "[["
    && constant("ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT") === "]]"
    && constant("ZANDY_TEMPLATE_DELIMITER_VAR_LEFT") === "[["
    && constant("ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT") === "]]";
$v = "hello";
$code = Zandy_Template::parse("[[\$v]]", $tplDir, $cache);
ob_start();
eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $code : $code);
$out = ob_get_clean();
echo ($okConst && $out === "hello") ? "GUARD_OK" : "GUARD_FAIL:" . $out;
';
        $r = $this->runScriptRaw($this->wrapScript($script));
        $this->assertTrue($r['code'] === 0 && strpos($r['out'], 'GUARD_OK') !== false, '守卫：require 前外部预定义 4 常量生效且不被引擎覆盖（' . $this->clip($r['out']) . '）');
    }

    // ==================== 随机组合 fuzz（固定种子） ====================

    private function testRandomFuzz()
    {
        mt_srand(20261201);
        // 左定界符字符池与右定界符字符池分离：右定界符字符绝不出现在左定界符
        // 内部，保证生成的模板配对永远可完成（compile 成功是硬不变量）
        $leftChars = array('{', '[', '<', '#', '~', '@', '!');
        $rightChars = array('}', ']', '>', '%', '^', '&', '*');
        $failures = 0;
        $ran = 0;
        for ($i = 0; $i < 16; $i++) {
            $L = $this->randDelim($leftChars);
            $R = $this->randDelim($rightChars);
            $VL = $this->randDelim($leftChars);
            $VR = $this->randDelim($rightChars);
            $tpl = $this->randTemplate($L, $R, $VL, $VR);
            $r = $this->runFuzzOne(array($L, $R, $VL, $VR), $tpl);
            $ran++;
            $ok = $r['status'] === 'OK' && $r['lint'] && $r['render1'] === $r['render2'];
            if (!$ok) {
                $failures++;
                echo "  fuzz #{$i} LOGIC=[{$L}|{$R}] VAR=[{$VL}|{$VR}] tpl=" . $this->clip($tpl, 90) . "\n";
                echo "    status={$r['status']} lint=" . var_export($r['lint'], true) . ' det=' . var_export($r['render1'] === $r['render2'], true) . ' ' . $this->clip($r['msg'], 90) . "\n";
            }
        }
        $this->assertTrue($failures === 0, "fuzz：16 组随机定界符组合 × 随机模板——编译/产物 lint/渲染确定性全部成立（{$ran} 执行）");
    }

    /** 从字符池随机生成 1~3 字符定界符 */
    private function randDelim($pool)
    {
        $n = mt_rand(1, 3);
        $s = '';
        for ($i = 0; $i < $n; $i++) {
            $s .= $pool[mt_rand(0, count($pool) - 1)];
        }
        return $s;
    }

    /** 随机模板：静态词（不含任何定界符字符）+ VAR 输出 + if 块 + loop，随机拼接 */
    private function randTemplate($L, $R, $VL, $VR)
    {
        $words = array('alpha', 'beta', 'gamma', 'delta', 'omega');
        $pieces = array();
        $count = mt_rand(3, 8);
        for ($i = 0; $i < $count; $i++) {
            switch (mt_rand(0, 4)) {
                case 0:
                    $pieces[] = $words[mt_rand(0, count($words) - 1)];
                    break;
                case 1:
                    $pieces[] = $VL . '$v' . $VR;
                    break;
                case 2:
                    $pieces[] = $VL . '$v|upper' . $VR;
                    break;
                case 3:
                    $pieces[] = $L . 'if $x' . $R . $words[mt_rand(0, count($words) - 1)] . $L . '/if' . $R;
                    break;
                case 4:
                    $pieces[] = $L . 'loop $rows as $r' . $R . $VL . '$c' . $VR . $L . '/loop' . $R;
                    break;
            }
        }
        return implode(' ', $pieces);
    }

    // ==================== 子进程基础设施 ====================

    /**
     * 组合电池：单个子进程按给定 4 定界符跑全部用例（先 define 后 require）。
     * 返回 array(用例名 => array('status'=>OK|FAIL, 'out'=>string, 'msg'=>string))
     */
    private function runBattery($delims, $cases)
    {
        $payload = array();
        foreach ($cases as $cn => $cv) {
            $payload[$cn] = str_replace(
                array('{L}', '{R}', '{VL}', '{VR}'),
                array($delims[0], $delims[1], $delims[2], $delims[3]),
                $cv[0]
            );
        }
        $script = 'define("ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT", ' . var_export($delims[0], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT", ' . var_export($delims[1], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_VAR_LEFT", ' . var_export($delims[2], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT", ' . var_export($delims[3], true) . ');
chdir(' . var_export($this->baseDir, true) . ');
require_once ' . var_export($this->baseDir . '/Template.php', true) . ';
require_once ' . var_export($this->baseDir . '/plugins/builtin.php', true) . ';
$tplDir = $GLOBALS["__mtx_tplDir"];
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => dirname($tplDir),
    "tplCacheBaseDir" => $GLOBALS["__mtx_cache"],
    "tplDir" => $tplDir,
    "tpl_debug" => true,
);
$v = "hello"; $x = true; $y = false; $n = 2; $z = 1;
$rows = array(array("a", "b"), array("c", "d"));
$_LANG = array("greet" => "你好");
$cases = unserialize(base64_decode(' . var_export(base64_encode(serialize($payload)), true) . '));
foreach ($cases as $name => $tpl) {
    $cache = $GLOBALS["__mtx_cache"] . uniqid("c") . "/";
    @mkdir($cache, 0777, true);
    ob_start();
    $code = Zandy_Template::parse($tpl, $tplDir, $cache);
    ob_end_clean();
    ob_start();
    eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $code : $code);
    $out = ob_get_clean();
    echo "RESULT\t" . $name . "\tOK\t" . base64_encode($out) . "\n";
}
echo "BATTERY_DONE\n";
';
        $out = $this->runScriptRaw($this->wrapScript($script));
        $out = $out['out'];
        $results = array();
        foreach (explode("\n", $out) as $line) {
            if (strpos($line, "RESULT\t") === 0) {
                $parts = explode("\t", $line);
                $results[$parts[1]] = array('status' => 'OK', 'out' => base64_decode($parts[3]), 'msg' => '');
            }
        }
        // 未产出的用例：提取 halt 消息（die 前的最后一行错误文本）
        if (count($results) < count($payload)) {
            $haltMsg = '';
            foreach (array_reverse(explode("\n", $out)) as $line) {
                $t = trim($line);
                if ($t !== '' && $t !== 'BATTERY_DONE' && strpos($line, 'RESULT') !== 0) {
                    $haltMsg = $t;
                    break;
                }
            }
            foreach ($payload as $cn => $tpl) {
                if (!isset($results[$cn])) {
                    $results[$cn] = array('status' => 'FAIL', 'out' => '', 'msg' => $haltMsg);
                }
            }
        }
        return $results;
    }

    /**
     * 校验守卫：$override 四元组在 require 前定义——非法组合必须 halt。
     * $renderTpl/$expect 非空时附加渲染断言（输出 OK）。
     * 返回 array('halted'=>bool, 'msg'=>string)
     */
    private function runGuardEx($override, $renderTpl = null, $expect = null)
    {
        if ($renderTpl !== null) {
            $renderPart = '
$tplDir = $GLOBALS["__mtx_tplDir"];
$cache = $GLOBALS["__mtx_cache"] . uniqid("g") . "/";
@mkdir($cache, 0777, true);
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => dirname($tplDir),
    "tplCacheBaseDir" => $cache,
    "tplDir" => $tplDir,
);
$v = "hello";
$code = Zandy_Template::parse(' . var_export($renderTpl, true) . ', $tplDir, $cache);
ob_start();
eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $code : $code);
$out = ob_get_clean();
echo ($out === ' . var_export($expect, true) . ') ? "OK" : "RENDER_FAIL:" . $out;
';
        } else {
            $renderPart = '
$tplDir = $GLOBALS["__mtx_tplDir"];
$cache = $GLOBALS["__mtx_cache"];
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => dirname($tplDir),
    "tplCacheBaseDir" => $cache,
    "tplDir" => $tplDir,
);
$code = Zandy_Template::parse("A", $tplDir, $cache);
echo "PARSE_OK";
';
        }
        $script = 'define("ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT", ' . var_export($override[0], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT", ' . var_export($override[1], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_VAR_LEFT", ' . var_export($override[2], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT", ' . var_export($override[3], true) . ');
chdir(' . var_export($this->baseDir, true) . ');
require_once ' . var_export($this->baseDir . '/Template.php', true) . ';
' . $renderPart . '
';
        $r = $this->runScriptRaw($this->wrapScript($script));
        return array('halted' => $r['code'] !== 0, 'msg' => trim($r['out']));
    }

    /**
     * fuzz 单例：编译 + 产物 lint + 双次渲染确定性。
     * 返回 array('status'=>OK|FAIL, 'lint'=>bool, 'render1'=>string, 'render2'=>string, 'msg'=>string)
     */
    private function runFuzzOne($delims, $tpl)
    {
        $result = array('status' => 'FAIL', 'lint' => false, 'render1' => null, 'render2' => null, 'msg' => '');
        $script = 'define("ZANDY_TEMPLATE_DELIMITER_LOGIC_LEFT", ' . var_export($delims[0], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_LOGIC_RIGHT", ' . var_export($delims[1], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_VAR_LEFT", ' . var_export($delims[2], true) . ');
define("ZANDY_TEMPLATE_DELIMITER_VAR_RIGHT", ' . var_export($delims[3], true) . ');
chdir(' . var_export($this->baseDir, true) . ');
require_once ' . var_export($this->baseDir . '/Template.php', true) . ';
require_once ' . var_export($this->baseDir . '/plugins/builtin.php', true) . ';
$tplDir = $GLOBALS["__mtx_tplDir"];
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => dirname($tplDir),
    "tplCacheBaseDir" => $GLOBALS["__mtx_cache"],
    "tplDir" => $tplDir,
);
$v = "hello"; $x = true;
$rows = array(array("a", "b"), array("c", "d"));
$tpl = base64_decode(' . var_export(base64_encode($tpl), true) . ');
foreach (array(1, 2) as $round) {
    $cache = $GLOBALS["__mtx_cache"] . uniqid("f") . "/";
    @mkdir($cache, 0777, true);
    $code = Zandy_Template::parse($tpl, $tplDir, $cache);
    ob_start();
    eval(Zandy_Template::productSyntaxMode() === "native" ? "?>" . $code : $code);
    $out = ob_get_clean();
    echo "R1\t" . base64_encode($code) . "\t" . base64_encode($out) . "\n";
}
echo "FUZZ_DONE\n";
';
        $r = $this->runScriptRaw($this->wrapScript($script));
        $out = $r['out'];
        $renders = array();
        foreach (explode("\n", $out) as $line) {
            if (strpos($line, "R1\t") === 0) {
                $parts = explode("\t", $line);
                $renders[] = array('code' => base64_decode($parts[1]), 'out' => base64_decode($parts[2]));
            }
        }
        if (count($renders) < 2) {
            $result['msg'] = $this->clip($out, 160);
            return $result;
        }
        $result['render1'] = $renders[0]['out'];
        $result['render2'] = $renders[1]['out'];
        $result['lint'] = $this->lintProduct($renders[0]['code']);
        $result['status'] = 'OK';
        return $result;
    }

    /** 包一层引导：准备夹具目录与全局定位变量，再执行业务代码 */
    private function wrapScript($code)
    {
        $boot = '<?php
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
$GLOBALS["__mtx_tplDir"] = ' . var_export($this->getFixtureDir(), true) . ';
$GLOBALS["__mtx_cache"] = ' . var_export(sys_get_temp_dir() . '/zpte_mtx_cache_' . uniqid() . '/', true) . ';
@mkdir($GLOBALS["__mtx_cache"], 0777, true);
';
        return $boot . $code;
    }

    /** 夹具目录：子模板文件（template/include 用例），内容按组合 VAR 形态重写 */
    private function getFixtureDir()
    {
        if ($this->fixtureDir === null) {
            $this->fixtureDir = sys_get_temp_dir() . '/zpte_mtx_fix_' . uniqid() . '/';
            mkdir($this->fixtureDir, 0777, true);
        }
        return $this->fixtureDir;
    }

    /** 按组合 VAR 定界符写子模板夹具（template/include 用例） */
    private function writeFixtures($varLeft, $varRight)
    {
        $dir = $this->getFixtureDir();
        file_put_contents($dir . 'm_tpl.htm', $varLeft . '$v' . $varRight);
        file_put_contents($dir . 'm_inc.htm', 'I=' . $varLeft . '$v' . $varRight);
    }

    /** 运行独立 PHP 脚本，返回全部输出与退出码 */
    private function runScriptRaw($code)
    {
        $script = sys_get_temp_dir() . '/zpte_mtx_run_' . uniqid() . '.php';
        file_put_contents($script, $code);
        $output = array();
        $rc = 0;
        exec('php ' . escapeshellarg($script) . ' 2>&1', $output, $rc);
        @unlink($script);
        return array('out' => implode("\n", $output), 'code' => $rc);
    }

    /** 产物 php -l（补 <?php 开标签后 lint） */
    private function lintProduct($code)
    {
        $f = sys_get_temp_dir() . '/zpte_mtx_lint_' . uniqid() . '.php';
        file_put_contents($f, (Zandy_Template::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ') . $code);
        $output = array();
        $rc = 0;
        exec('php -l ' . escapeshellarg($f) . ' 2>&1', $output, $rc);
        @unlink($f);
        return $rc === 0;
    }

    /** 输出裁剪（断言消息可读性） */
    private function clip($s, $n = 70)
    {
        $s = (string)$s;
        if (strlen($s) <= $n) {
            return $s;
        }
        return substr($s, 0, $n) . '…';
    }
}

require_once dirname(__DIR__) . '/Template.php';
$test = new DelimiterMatrixTest();
exit($test->run() ? 0 : 1);
