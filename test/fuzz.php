<?php
/**
 * ZPTE fuzz 稳健性测试工具（崩溃类缺陷猎捕）
 *
 * 定位：与穷举发布门（scripts/exhaustive-gate.php）互补——穷举覆盖
 * "合法结构空间"，本工具覆盖"非法/恶意/边界输入"：随机噪声、畸形
 * UTF-8、超深嵌套、超长 token、伪造定界符、随机字节流等。目标是抓
 * 编译器的崩溃类缺陷，不关心语义正确性。
 *
 * 要抓的（判废标准）：
 *   crash           —— PHP Fatal Error / Error 异常未包装（引擎设计是
 *                      编译错误走 halt 诊断消息；halt/编译错误提示是
 *                      正常行为，不算 bug）
 *   crash(segfault) —— 子进程段错误 / 异常信号退出
 *   hang            —— 死循环（子进程超时，默认 10s，heavy 20s）
 *   oom             —— memory_limit 内爆内存（非预期诊断消息）
 *   product_syntax  —— parse 成功但产物无法通过 php -l
 *   parser_resource —— php -l 资源上限（解析器内存，非引擎缺陷）
 * 预期/复核行为（不计入缺陷）：
 *   halt_diag       —— 编译期结构/安全诊断（含 exception 模式的
 *                      Zandy_Template_Error 与 halt 直通 exit 255）
 *   render_halt     —— 渲染期运行时引擎诊断（如 include 文件不存在）
 *   render_uncaught —— 渲染期未捕获异常（垃圾表达式语义非法的运行时
 *                      表现，复核类——人工判定）
 *
 * 用法：
 *   php test/fuzz.php [--count=N] [--seed=N] [--parallel=N]
 *                     [--strategy=a,b,...] [--timeout=S] [--no-minimize]
 *                     [--out=DIR]
 *   php test/fuzz.php --task=FILE          # 字节精确重放单任务
 *   php test/fuzz.php --replay-sample=IDX --seed=N
 *                                          # seed 重放第 IDX 号样本
 *   php test/fuzz.php --slice=FILE         # 内部：槽位 worker
 *   php test/fuzz.php --worker=FILE        # 内部：单样本 worker
 *
 * 架构（参照 scripts/exhaustive-gate.php 的批 worker 形态）：
 *   主进程按槽位切分样本序号 → 每槽一个 slice 子进程（内含串行
 *   样本执行，样本间互不依赖）→ slice 再为每个样本派发独立 worker
 *   孙进程（崩溃/挂起/OOM 不污染执行器）→ 逐样本分类 JSON 行回传
 *   → 主进程聚合统计、写报告。发现样本由 slice 进程自动最小化
 *   （delta 删减）后落盘 finds/。
 *
 * 确定性：样本生成是 (seed, index) 的纯函数（mt_srand 显式播种），
 * 同 seed 同 PHP 版本下重放逐字节一致；每个样本记录其衍生 seed。
 * 发现另存字节精确的 task.json，与生成器无关地可复现。
 *
 * 退出码：0 = 无发现；1 = 存在发现；2 = 用法错误。
 * 产物落盘：默认 sys_get_temp_dir()/zpte_fuzz_finds/（不放仓库）。
 */

// ==================== 0. 常量与配置 ====================

/** 结果哨兵：worker stdout 的最后一行（shutdown 兜底保证输出） */
define('ZPTE_FUZZ_SENTINEL', '###ZPTE_FUZZ_RESULT###');

/** slice 回传行前缀（主进程据此解析；其余输出透传显示） */
define('ZPTE_FUZZ_SLICE_PREFIX', '@@');

/** 五大变异策略（生成器函数名后缀一致） */
$GLOBALS['ZPTE_FUZZ_STRATEGIES'] = array('recombine', 'payload', 'heavy', 'fakery', 'noise');

/** 策略权重：合法重组 / 定界符内载荷 / 深嵌套与超长 token / 定界符伪造 / 字节噪声 */
$GLOBALS['ZPTE_FUZZ_STRATEGY_WEIGHTS'] = array(
    'recombine' => 25, 'payload' => 20, 'heavy' => 12, 'fakery' => 23, 'noise' => 20,
);

/** worker 内存上限：512M——普通模板（≤2MB）若在此限额内爆内存即超比例放大 */
define('ZPTE_FUZZ_MEMORY_LIMIT', '512M');

/** 常规样本子进程超时秒；heavy 策略（深嵌套/1MB token）固定翻倍 */
define('ZPTE_FUZZ_TIMEOUT_SEC', 10);
define('ZPTE_FUZZ_TIMEOUT_HEAVY_SEC', 20);

// ==================== 1. 工具函数 ====================

/** 解析 --key=value 形态的命令行参数 */
function zpte_fuzz_parse_args($argv)
{
    $args = array('count' => 5000, 'seed' => null, 'parallel' => null,
        'strategy' => null, 'timeout' => ZPTE_FUZZ_TIMEOUT_SEC,
        'minimize' => true, 'out' => null, 'task' => null,
        'replay_sample' => null, 'worker' => null, 'slice' => null);
    foreach (array_slice($argv, 1) as $arg) {
        if (strpos($arg, '--') !== 0) {
            continue;
        }
        $eq = strpos($arg, '=');
        $key = $eq === false ? substr($arg, 2) : substr($arg, 2, $eq - 2);
        $val = $eq === false ? true : substr($arg, $eq + 1);
        switch ($key) {
            case 'count':         $args['count'] = max(1, (int)$val); break;
            case 'seed':          $args['seed'] = (int)$val; break;
            case 'parallel':      $args['parallel'] = max(1, (int)$val); break;
            case 'strategy':      $args['strategy'] = explode(',', strtolower($val)); break;
            case 'timeout':       $args['timeout'] = max(1, (int)$val); break;
            case 'no-minimize':   $args['minimize'] = false; break;
            case 'out':           $args['out'] = rtrim($val, '/'); break;
            case 'task':          $args['task'] = $val; break;
            case 'replay-sample': $args['replay_sample'] = (int)$val; break;
            case 'worker':        $args['worker'] = $val; break;
            case 'slice':         $args['slice'] = $val; break;
            default:
                fwrite(STDERR, "未知参数: {$arg}\n");
                exit(2);
        }
    }
    return $args;
}

/**
 * JSON 安全化：非法 UTF-8 序列替换为 U+FFFD（json_encode 遇非法序列
 * 会整体失败——哨兵行断裂会导致发现被误分类，必须先清洗）
 */
function zpte_fuzz_utf8_safe($s)
{
    $s = (string)$s;
    if (function_exists('mb_convert_encoding')) {
        $clean = @mb_convert_encoding($s, 'UTF-8', 'UTF-8');
        if (is_string($clean)) {
            $s = $clean;
        }
    }
    if (!preg_match('//u', $s)) {
        // 兜底：仍有非法字节时把高位字节替换为 '?'（消息可读性优先于字节保真）
        $s = preg_replace('/[\x80-\xFF]/', '?', $s);
    }
    return $s;
}

/** 组装哨兵结果行（worker → 主进程判定链路的唯一结构化通道） */
function zpte_fuzz_result_line($result)
{
    $safe = array();
    foreach ($result as $k => $v) {
        $safe[$k] = is_string($v) ? zpte_fuzz_utf8_safe($v) : $v;
    }
    $json = json_encode($safe, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        $json = '"encode_failed"';
    }
    return ZPTE_FUZZ_SENTINEL . $json . "\n";
}

// ==================== 2. 随机模板生成器（纯函数：seed 决定一切） ====================

/**
 * 生成第 $index 号样本
 *
 * 策略分配也由 seed 决定：mt_srand(seed * 1000003 + index) 后首个
 * 随机数选策略，其后全部随机消费都在同一 RNG 流上——同 (seed, index)
 * 的样本（含策略）完全确定。
 *
 * @param int $seed 基础种子
 * @param int $index 样本序号（0 基）
 * @param array|null $onlyStrategy 限定策略清单（null = 全部）
 * @return array{strategy:string, template:string, seed:int}
 */
function zpte_fuzz_generate_sample($seed, $index, $onlyStrategy = null)
{
    $sampleSeed = $seed * 1000003 + $index;
    mt_srand($sampleSeed);
    $pool = $onlyStrategy && count($onlyStrategy) ? array_values($onlyStrategy) : $GLOBALS['ZPTE_FUZZ_STRATEGIES'];
    $weights = $GLOBALS['ZPTE_FUZZ_STRATEGY_WEIGHTS'];
    $sum = 0;
    foreach ($pool as $s) {
        $sum += isset($weights[$s]) ? $weights[$s] : 0;
    }
    if ($sum <= 0) {
        fwrite(STDERR, "无效策略清单: " . implode(',', $pool) . "\n");
        exit(2);
    }
    $roll = mt_rand(1, $sum);
    $strategy = $pool[0];
    $acc = 0;
    foreach ($pool as $s) {
        $acc += isset($weights[$s]) ? $weights[$s] : 0;
        if ($roll <= $acc) {
            $strategy = $s;
            break;
        }
    }
    $fn = 'zpte_fuzz_gen_' . $strategy;
    return array('strategy' => $strategy, 'template' => $fn(), 'seed' => $sampleSeed);
}

// -------------------- 2a. 合法语法 token 的随机重组 --------------------

/**
 * 合法 token 池（含未闭合块 / 错序闭合的天然来源：随机重组必然产生
 * 结构失衡、中间指令悬挂、多余闭合等非法形态）
 */
function zpte_fuzz_token_pool()
{
    $exprs = array('$a', '1', 'true', '$a == "b"', '$i < 3', '($a and $b)',
        'count($list) > 0', '$a != null', '$x', '$list');
    // 15% 概率掺入畸形表达式（考验 assertExpressionSyntax 诊断路径）
    $badExprs = array('$a ??', '"abc', '$1x', 'if', '((', '()');
    $pickExpr = function () use ($exprs, $badExprs) {
        return mt_rand(1, 100) <= 15
            ? $badExprs[mt_rand(0, count($badExprs) - 1)]
            : $exprs[mt_rand(0, count($exprs) - 1)];
    };
    // 定界符内空白形态变体（标准 / 多空格 / 换行 / 空白控制 -）
    $sp = function () {
        $forms = array(' ', '  ', "\n", '', ' -', '- ', '-');
        return $forms[mt_rand(0, count($forms) - 1)];
    };
    // 指令大小写变体（引擎支持 /i）
    $case = function ($name) {
        $n = mt_rand(0, 4);
        if ($n === 0) return strtoupper($name);
        if ($n === 1) return ucfirst($name);
        return $name;
    };
    $tokens = array();
    // 开启族（结构块）
    $opens = array(
        array('if', ' ' . $pickExpr()),
        array('loop', ' $list as $v'), array('loop', ' $list as $k => $v'),
        array('foreach', ' $list as $v'), array('foreach', ' $list as $k => $v'),
        array('for', ' $i = 0; $i < 3; $i++'), array('for', ' $j = 2; $j > 0; $j--'),
        array('switch', ' ' . $pickExpr()),
        array('php', ''), array('literal', ''), array('autoescape', ' html'),
        array('autoescape', ' js'),
        array('block', ' name="b' . mt_rand(1, 9) . '"'),
        array('when', ' ' . $pickExpr()),
        array('custom-loop', ' $list as $v'),
        // v1.19 组件与槽（embed 为 component 同义指令，需 name= 属性 + 闭合）
        array('component', ' name="c' . mt_rand(1, 3) . '"'),
        array('slot', ' name="s' . mt_rand(1, 3) . '"'),
        array('slot', ''),
        array('embed', ' name="f' . mt_rand(1, 3) . '.htm"'),
    );
    foreach ($opens as $o) {
        $tokens[] = '<!--{' . $sp() . $case($o[0]) . $o[1] . $sp() . '}-->';
    }
    // 中间族
    $mids = array('elseif ' . $pickExpr(), 'else', 'case "x"', 'default',
        'break-case', 'break-default', 'loop-else', 'foreach-else', 'for-else',
        'break', 'continue', 'break 2');
    foreach ($mids as $m) {
        $tokens[] = '<!--{' . $sp() . $m . $sp() . '}-->';
    }
    // 闭合族（错位闭合由重组自然产生：/loop 配 if 等）
    $closes = array('/if', '/loop', '/foreach', '/for', '/switch', '/php',
        '/literal', '/autoescape', '/block', '/end-when', '/custom-loop',
        '/component', '/slot', '/embed');
    foreach ($closes as $c) {
        $tokens[] = '<!--{' . $sp() . $c . $sp() . '}-->';
    }
    // 输出形态
    $vars = array('{$a}', '{$a|default:"x"}', '{$a|upper}', '{$list|count}',
        '{ $a }', '{$undefined_var}', '{静态}', '{$a[' . mt_rand(0, 3) . ']}',
        // v1.19/v1.20：ICU plural/select（含 offset）、{| 函数输出}、constant、集合管道、循环元数据
        '{$n, plural, =0 {无} one {一} other {# 个}}',
        '{$n, plural, offset:' . mt_rand(0, 3) . ' one {一} other {# 个}}',
        '{$g, select, male {先生} female {女士} other {保密}}',
        '{|count($list)}', '{|strtoupper($a)}', '{|time}', '{|strtoupper:\'x\'|lower}',
        "{'PHP_VERSION'|constant}",
        '{$list|sort|json}', '{$list|column:"k"|json}',
        '{$list|map:\'strtoupper\'|json}', '{$list|filter:\'is_int\'|json}', '{$list|reduce:\'max\', 0}',
        '{$_zpte_loop->index}', '{$_zpte_loop->first}', '{$_zpte_loop->iteration}',
        '{$_zpte_loop->length}', '{$_zpte_loop->last}', '{$_zpte_loop->parent->index}',
        // 点语法畸形（考验编译期点语法诊断路径）
        '{$item.name}', '{$item.5}');
    foreach ($vars as $v) {
        $tokens[] = $v;
    }
    // 其余指令面
    $tokens[] = '<!--{include f' . mt_rand(1, 3) . '.htm}-->';
    $tokens[] = '<!--{template t' . mt_rand(1, 3) . '.htm}-->';
    $tokens[] = '<!--{extends parent.htm}-->';
    $tokens[] = '<!--{set $x = ' . mt_rand(1, 99) . '}-->';
    $tokens[] = '<!--{set $x = $y + 1}-->';
    $tokens[] = '<!--{trans "key' . mt_rand(1, 5) . '"}-->';
    // 静态文本与定界符字面（重组时泄漏进结构）
    $texts = array('<div>text</div>', "\n\n", 'plain', '{', '}', '<!--{', '}-->', 'a', ' ');
    foreach ($texts as $t) {
        $tokens[] = $t;
    }
    return $tokens;
}

/** S1 合法 token 随机重组（3~30 个 token 拼接） */
function zpte_fuzz_gen_recombine()
{
    $pool = zpte_fuzz_token_pool();
    $n = mt_rand(3, 30);
    $out = '';
    for ($i = 0; $i < $n; $i++) {
        $out .= $pool[mt_rand(0, count($pool) - 1)];
        // 20% 概率插入换行（制造多行结构，触发按行诊断路径）
        if (mt_rand(1, 100) <= 20) {
            $out .= "\n";
        }
    }
    return $out;
}

// -------------------- 2b. 定界符内注入畸形内容 --------------------

/** 生成一段随机字节（指定长度，值域由 $mode 控制） */
function zpte_fuzz_random_bytes($len, $mode)
{
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        if ($mode === 'full') { // 全字节域
            $out .= chr(mt_rand(0, 255));
        } elseif ($mode === 'printable') { // 可打印 ASCII
            $out .= chr(mt_rand(32, 126));
        } else { // binary：高频二进制 + 少量可打印
            $r = mt_rand(1, 100);
            $out .= $r <= 70 ? chr(mt_rand(128, 255)) : chr(mt_rand(32, 126));
        }
    }
    return $out;
}

/** 非法 UTF-8 序列池（过长编码 / 代理对 / 截断序列 / 越界首字节） */
function zpte_fuzz_bad_utf8_pool()
{
    return array(
        "\xE0\x80\x80",        // 过长编码 U+0000
        "\xF0\x80\x80\x80",    // 过长编码 U+0000（四字节）
        "\xED\xA0\x80",        // UTF-8 编码的代理区（非法）
        "\xF4\x90\x80\x80",    // 超出 U+10FFFF
        "\xC0\xAF",            // 过长编码 "/"
        "\xE0\x80",            // 截断序列
        "\xF0\x28\x8C\x28",    // 首字节合法续字节非法
        "\xC2",                // 截断双字节
        "\xFF\xFE\xFD",        // 非法首字节
        "\x80\x81\x82",        // 裸续字节
    );
}

/** S2 定界符内畸形载荷 */
function zpte_fuzz_gen_payload()
{
    // 承载定界符：逻辑定界符 / 变量定界符
    $wrapPair = mt_rand(1, 100) <= 55
        ? array('<!--{', '}-->')
        : array('{', '}');
    $kind = mt_rand(1, 10);
    if ($kind <= 2) { // 超长载荷（1KB~1MB）
        $len = mt_rand(0, 8) === 0 ? 1048576 : mt_rand(1024, 131072);
        $body = str_repeat(chr(mt_rand(65, 90)), $len);
    } elseif ($kind === 3) { // 二进制汤
        $body = zpte_fuzz_random_bytes(mt_rand(256, 65536), mt_rand(0, 1) ? 'binary' : 'full');
    } elseif ($kind <= 6) { // 非法 UTF-8 拼接
        $pool = zpte_fuzz_bad_utf8_pool();
        $body = '';
        for ($i = 0, $n = mt_rand(1, 64); $i < $n; $i++) {
            $body .= $pool[mt_rand(0, count($pool) - 1)];
            if (mt_rand(0, 1)) {
                $body .= 'a';
            }
        }
    } elseif ($kind === 7) { // 控制字符（含 NUL）
        $body = '';
        for ($i = 0, $n = mt_rand(16, 512); $i < $n; $i++) {
            $body .= chr(mt_rand(0, 31));
        }
    } elseif ($kind === 8) { // 合法指令名 + 二进制尾巴
        $names = array('if ', 'include ', 'set ', 'trans ', 'block name="');
        $body = $names[mt_rand(0, count($names) - 1)]
            . zpte_fuzz_random_bytes(mt_rand(8, 4096), 'binary');
    } elseif ($kind === 9) { // 数值怪兽
        $kinds = array('1e999', '0x' . zpte_fuzz_random_bytes(32, 'printable'),
            '-' . mt_rand(1, 999999999) . 'e' . mt_rand(1, 999), '9.9e400');
        $body = $kinds[mt_rand(0, count($kinds) - 1)];
    } else { // 混合一切
        $pool = zpte_fuzz_bad_utf8_pool();
        $body = zpte_fuzz_random_bytes(mt_rand(64, 4096), 'binary')
            . $pool[mt_rand(0, count($pool) - 1)]
            . str_repeat("\x00", mt_rand(1, 64))
            . zpte_fuzz_random_bytes(mt_rand(64, 4096), 'full');
    }
    return $wrapPair[0] . $body . $wrapPair[1];
}

// -------------------- 2c. 超深嵌套与超长单 token --------------------

/** S3 超深嵌套（1000+ 层）与超长单 token（1MB 连续无定界符） */
function zpte_fuzz_gen_heavy()
{
    if (mt_rand(1, 100) <= 60) {
        // 深嵌套：深度 1000~5000，8 个结构家族随机选一
        $depth = array(1000, 1500, 2000, 3000, 5000)[mt_rand(0, 4)];
        $families = array(
            array('if', ' true', '/if'),
            array('loop', ' $list as $v', '/loop'),
            array('foreach', ' $list as $v', '/foreach'),
            array('for', ' $i = 0; $i < 2; $i++', '/for'),
            array('switch', ' $a', '/switch'),
            array('php', '', '/php'),
            array('literal', '', '/literal'),
            array('autoescape', ' html', '/autoescape'),
        );
        $fam = $families[mt_rand(0, count($families) - 1)];
        // 循环家族（loop/foreach/for）深嵌套的渲染为指数复杂度（N^深度）——
        // 深度限 15 防误报 hang：fuzz 渲染传 $list=array(1,2,3)（N=3），
        // 3^15≈1435 万迭代可接受（3^25≈8.5×10^11 必超时）；
        // 非循环家族（if/switch/php 等）保持原深度（无指数问题）
        if (in_array($fam[0], array('loop', 'foreach', 'for'), true)) {
            $depth = min($depth, 15);
        }
        $tpl = str_repeat('<!--{' . $fam[0] . $fam[1] . '}-->', $depth);
        // 尾部闭合错位：少闭 / 多闭 / 错家族闭合（考验栈失衡与 ZTE102/103 路径）
        $mismatch = mt_rand(-3, 3);
        $closeCount = max(0, $depth + $mismatch);
        if (mt_rand(1, 100) <= 15) {
            // 错家族：用另一个家族的闭合标签
            $wrong = $fam[2] === '/if' ? '/loop' : '/if';
            $tpl .= str_repeat('<!--{' . $wrong . '}-->', $closeCount);
        } else {
            $tpl .= str_repeat('<!--{' . $fam[2] . '}-->', $closeCount);
        }
        // 20% 在最底层埋一段二进制载荷
        if (mt_rand(1, 100) <= 20) {
            $tpl .= zpte_fuzz_random_bytes(mt_rand(64, 4096), 'binary');
        }
        return $tpl;
    }
    // 超长单 token：1MB 连续无定界符
    $kind = mt_rand(1, 3);
    if ($kind === 1) {
        $body = str_repeat('A', 1048576);
    } elseif ($kind === 2) {
        $body = zpte_fuzz_random_bytes(1048576, 'printable');
    } else {
        $body = zpte_fuzz_random_bytes(mt_rand(65536, 1048576), 'full');
    }
    // 50% 用一对定界符包住（单 token 极端形态），50% 裸放
    if (mt_rand(0, 1)) {
        return '{$' . $body . '}';
    }
    return $body;
}

// -------------------- 2d. 伪造定界符形态 --------------------

/** S4 伪造定界符形态（半开 / 嵌套 / 泄漏 / 交叠 / 空体 / 跨距） */
function zpte_fuzz_gen_fakery()
{
    $forms = array(
        // 半开：只有左定界符（截断在任意字节处）
        function () {
            $left = '<!--{';
            return substr($left, 0, mt_rand(1, strlen($left)))
                . zpte_fuzz_random_bytes(mt_rand(1, 256), 'printable');
        },
        // 右定界符泄漏：裸 } 与 --> 和 { 配对错位
        function () {
            return '{x' . str_repeat('}', mt_rand(1, 5)) . '-->' . str_repeat('{', mt_rand(1, 4));
        },
        // 嵌套定界符
        function () {
            $kinds = array('{{$a}}', '{${$a}}', '<!--{<!--{if true}-->}-->',
                '{<!--{if 1}-->}', '<!--{if {$a} }-->');
            return $kinds[mt_rand(0, count($kinds) - 1)];
        },
        // 定界符交叠：连续左定界符后接连续右定界符
        function () {
            $n = mt_rand(2, 12);
            $out = '';
            for ($i = 0; $i < $n; $i++) {
                $out .= mt_rand(0, 1) ? '<!--{' : '{';
            }
            $out .= 'x';
            for ($i = 0; $i < $n; $i++) {
                $out .= mt_rand(0, 1) ? '}-->' : '}';
            }
            return $out;
        },
        // 空指令体
        function () {
            $kinds = array('<!---->', '<!--{}-->', '{<!--{', '}-->}', '{}', '{ }',
                '<!--{ }-->', '<!--{   }-->');
            return $kinds[mt_rand(0, count($kinds) - 1)];
        },
        // 定界符字节劈开（断裂形态）
        function () {
            $kinds = array('<!--{-', '-}-->', '{-', '-}', '<!-{', '}-->', '<!-', '--{');
            return $kinds[mt_rand(0, count($kinds) - 1)]
                . zpte_fuzz_random_bytes(mt_rand(1, 128), 'printable');
        },
        // 跨长距离的未配对：左定界符后 1KB~64KB 才出现右定界符
        function () {
            return '<!--{if ' . str_repeat('x', mt_rand(1024, 65536)) . '}-->';
        },
        // 闭合先行 + 重组尾巴
        function () {
            return '<!--{/if}--><!--{/loop}--><!--{else}-->' . zpte_fuzz_gen_recombine();
        },
    );
    $idx = mt_rand(0, count($forms) - 1);
    return $forms[$idx]();
}

// -------------------- 2e. 随机字节流 --------------------

/** S5 真随机噪声模板（字节流 + 定界符碎片播撒） */
function zpte_fuzz_gen_noise()
{
    $len = mt_rand(1024, 131072);
    $kind = mt_rand(1, 10);
    if ($kind <= 4) { // 全字节域真随机
        return zpte_fuzz_random_bytes($len, 'full');
    }
    if ($kind <= 6) { // 可打印 ASCII 噪声
        return zpte_fuzz_random_bytes($len, 'printable');
    }
    // 可打印底噪 + 定界符碎片播撒（保证命中词法层）
    $out = zpte_fuzz_random_bytes($len, 'printable');
    $frags = array('<!--{', '}-->', '{$', '}', '<!--', '-->', '{', '<!--{/if}-->');
    $inserts = mt_rand(8, 200);
    for ($i = 0; $i < $inserts; $i++) {
        $pos = mt_rand(0, strlen($out) - 1);
        $frag = $frags[mt_rand(0, count($frags) - 1)];
        $out = substr($out, 0, $pos) . $frag . substr($out, $pos);
    }
    return $out;
}

// ==================== 3. worker（单样本执行） ====================

/**
 * worker 主流程：parse（异常模式捕获诊断）→ 产物 php -l → eval 渲染
 *
 * 结果以哨兵行 + JSON 输出到 stdout 末尾。halt 直通 exit 255、致命
 * 错误均由 register_shutdown_function 兜底补发哨兵；段错误由主进程
 * 按信号判定。
 *
 * @param string $taskPath 任务 JSON 路径
 * @return never
 */
function zpte_fuzz_worker_main($taskPath)
{
    $task = json_decode(file_get_contents($taskPath), true);
    if (!is_array($task) || !isset($task['tpl_b64'])) {
        echo zpte_fuzz_result_line(array('phase' => 'boot', 'error' => 'task_invalid'));
        exit(2);
    }
    $result = array(
        'id' => isset($task['id']) ? $task['id'] : '',
        'index' => isset($task['index']) ? $task['index'] : -1,
        'seed' => isset($task['seed']) ? $task['seed'] : 0,
        'strategy' => isset($task['strategy']) ? $task['strategy'] : '',
        'phase' => 'parse',   // 当前推进到的阶段
        'done' => false,
        'parse_status' => null, 'diag_code' => null, 'diag_msg' => null,
        'unexpected_class' => null, 'unexpected_msg' => null,
        'lint_status' => null, 'lint_msg' => null,
        'render_status' => null, 'render_msg' => null, 'render_bytes' => 0,
        'fatal_msg' => null, 'product_len' => 0, 'peak_mem' => 0,
        'parse_ms' => 0, 'lint_ms' => 0, 'render_ms' => 0,
    );

    // shutdown 兜底：halt exit / Fatal / 段错误外的任何中途终止都补发哨兵
    register_shutdown_function(function () use (&$result) {
        $last = error_get_last();
        if ($last && in_array($last['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)) {
            $result['fatal_msg'] = $last['message'];
        }
        if (!$result['done']) {
            $result['peak_mem'] = max($result['peak_mem'], memory_get_peak_usage(true));
            echo zpte_fuzz_result_line($result);
        }
    });

    $repoRoot = dirname(__DIR__);
    require_once $repoRoot . '/Template.php';
    require_once $repoRoot . '/plugins/builtin.php';

    // 每样本独立临时根（模板目录 + 缓存目录），退出前清理
    $root = sys_get_temp_dir() . '/zpte_fuzz_w_' . uniqid() . '/';
    @mkdir($root . 'tpl/', 0777, true);
    @mkdir($root . 'cache/', 0777, true);
    Zandy_Template::setSiteConf(array(
        'tplBaseDir' => $root . 'tpl/',
        'tplCacheBaseDir' => $root . 'cache/',
        // 异常模式：编译诊断改抛 Zandy_Template_Error（可捕获、进程可续跑）；
        // 少数 halt 直通路径仍 exit 255——由 shutdown 兜底 + 主进程分类
        'tpl_error_mode' => 'exception',
        'tpl_debug' => true,
    ));

    $tpl = base64_decode($task['tpl_b64']);
    // {|...} 函数输出存在性：渲染期 undefined function 豁免仅限此类样本
    //（直通 PHP 语义的预期错误；引擎自身产物误调不存在函数不含此标志）
    $result['has_func_output'] = (strpos($tpl, '{|') !== false);
    $productPath = isset($task['product_path']) ? $task['product_path'] : null;

    // ---- 阶段 1：parse ----
    $t0 = microtime(true);
    $product = null;
    try {
        $product = Zandy_Template::parse($tpl, $root . 'tpl/', $root . 'cache/');
        $result['parse_status'] = 'ok';
        $result['product_len'] = strlen($product);
    } catch (Zandy_Template_Error $e) {
        // 预期行为：编译期结构化诊断（halt 的异常等价形态）
        $result['parse_status'] = 'diag';
        $result['diag_code'] = (string)$e->zpteCode;
        $result['diag_msg'] = mb_substr($e->getMessage(), 0, 300);
    } catch (Throwable $e) {
        // 发现：非引擎诊断异常逃逸 parse——halt 模式下即未包装的 Fatal
        $result['parse_status'] = 'unexpected';
        $result['unexpected_class'] = get_class($e);
        $result['unexpected_msg'] = mb_substr($e->getMessage(), 0, 300);
    }
    $result['parse_ms'] = (int)round((microtime(true) - $t0) * 1000);
    $result['peak_mem'] = max($result['peak_mem'], memory_get_peak_usage(true));

    // ---- 阶段 2：产物 php -l（parse 成功才执行；巨型产物 lint 跳过——
    //      lint 子进程自身内存有限，巨产物 lint 失败属探测装置限制而非
    //      引擎产物缺陷，记录 skipped 以免误报 product_syntax）----
    if ($result['parse_status'] === 'ok' && $product !== null && $productPath !== null) {
        $result['phase'] = 'lint';
        file_put_contents($productPath, $product);
        if (strlen($product) > 16777216) {
            $result['lint_status'] = 'skipped';
        } else {
            // 产物补 <?php 开标签后 lint（native 形态自带开标签，补空语句防干扰）
            $prefix = Zandy_Template::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ';
            $lintFile = $productPath . '.lint.php';
            file_put_contents($lintFile, $prefix . $product);
            $t1 = microtime(true);
            $lintOut = array();
            $rc = 0;
            exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=' . ZPTE_FUZZ_MEMORY_LIMIT
                . ' -l ' . escapeshellarg($lintFile) . ' 2>&1', $lintOut, $rc);
            $result['lint_ms'] = (int)round((microtime(true) - $t1) * 1000);
            @unlink($lintFile);
            if ($rc === 0) {
                $result['lint_status'] = 'ok';
            } else {
                // 发现：parse 成功但产物语法非法
                $result['lint_status'] = 'fail';
                $result['lint_msg'] = mb_substr(implode("\n", $lintOut), 0, 300);
            }
        }

        // ---- 阶段 3：eval 渲染产物（lint 通过才执行；垃圾表达式语义非法
        //      的运行时异常属复核类，不计缺陷）----
        if ($result['lint_status'] === 'ok' && strlen($product) < 8388608) {
            $result['phase'] = 'render';
            $t2 = microtime(true);
            $vars = array('a' => 'b', 'b' => false, 'list' => array(1, 2, 3),
                'i' => 0, 'x' => 1, 'k' => 'k', 'v' => 'v');
            ob_start();
            try {
                extract($vars);
                eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $product : $product);
                $out = ob_get_clean();
                $result['render_status'] = 'ok';
                $result['render_bytes'] = strlen($out);
            } catch (Zandy_Template_Error $e) {
                ob_end_clean();
                $result['render_status'] = 'diag';
                $result['render_msg'] = mb_substr($e->getMessage(), 0, 300);
            } catch (Throwable $e) {
                ob_end_clean();
                $result['render_status'] = 'unexpected';
                $result['unexpected_class'] = get_class($e);
                $result['render_msg'] = mb_substr($e->getMessage(), 0, 300);
            }
            $result['render_ms'] = (int)round((microtime(true) - $t2) * 1000);
            $result['peak_mem'] = max($result['peak_mem'], memory_get_peak_usage(true));
        }
    }

    $result['phase'] = 'done';
    $result['done'] = true;
    echo zpte_fuzz_result_line($result);
    // 临时根卫生清理（不影响退出码）
    foreach (array('tpl/', 'cache/') as $sub) {
        foreach (glob($root . $sub . '*') ?: array() as $f) {
            @unlink($f);
        }
        @rmdir($root . $sub);
    }
    @rmdir($root);
    exit(0);
}

// ==================== 4. 样本执行与分类 ====================

/**
 * 运行单个样本的 worker 并分类（阻塞式；供 slice 进程与重放模式调用）
 *
 * @param string $phpBin PHP 二进制
 * @param string $taskPath 任务文件
 * @param int $timeoutSec 超时秒
 * @param string|null $memoryLimit 覆盖 worker 内存限额（null = 默认；
 *                                 定向 OOM 战役用小限额复现放大比例）
 * @return array{category:string, detail:string, output:string, exit_code:int,
 *                duration_ms:int, timed_out:bool, result:array|null}
 */
function zpte_fuzz_run_sample($phpBin, $taskPath, $timeoutSec, $memoryLimit = null)
{
    $startedAt = microtime(true);
    $descriptors = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
    $memLimit = $memoryLimit !== null ? $memoryLimit : ZPTE_FUZZ_MEMORY_LIMIT;
    $cmd = escapeshellarg($phpBin)
        . ' -d memory_limit=' . $memLimit
        . ' -d display_errors=stderr'
        . ' -d error_reporting=E_ALL'
        . ' ' . escapeshellarg(__FILE__) . ' --worker=' . escapeshellarg($taskPath);
    $proc = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($proc)) {
        return array('category' => 'crash', 'detail' => 'worker 启动失败',
            'output' => '', 'exit_code' => -1, 'duration_ms' => 0,
            'timed_out' => false, 'result' => null);
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $stdout = '';
    $stderr = '';
    $deadline = $startedAt + $timeoutSec;
    $timedOut = false;
    // 非阻塞读双管道直至进程退出或超时。
    // 注意：非阻塞管道上 feof() 会在"当前无数据"时过早返回 true（PHP 已知
    // 行为陷阱）——存活判定以 proc_get_status()['running'] 为准，管道排干
    // 只在进程退出后执行（此时 EOF 才真实可信）。
    while (true) {
        if (microtime(true) >= $deadline) {
            $timedOut = true;
            proc_terminate($proc, 9);
            break;
        }
        $read = array($pipes[1], $pipes[2]);
        $write = null;
        $except = null;
        $n = stream_select($read, $write, $except, 0, 200000);
        if ($n === false) {
            usleep(10000);
            continue; // select 被中断——重试
        }
        if (in_array($pipes[1], $read, true)) {
            $chunk = fread($pipes[1], 262144);
            if (is_string($chunk) && $chunk !== '') {
                $stdout .= $chunk;
            }
        }
        if (in_array($pipes[2], $read, true)) {
            $chunk = fread($pipes[2], 262144);
            if (is_string($chunk) && $chunk !== '') {
                $stderr .= $chunk;
            }
        }
        $status = proc_get_status($proc);
        if (!empty($status['running'])) {
            continue;
        }
        // 首次观测到进程退出：exitcode/signaled 仅在这次调用准确
        //（PHP 已知行为——proc_get_status 退出态只在首次调用可靠）
        $exitSaved = $status['exitcode'];
        $signaled = !empty($status['signaled']);
        $termsig = isset($status['termsig']) ? $status['termsig'] : 0;
        // 进程已退出：排干管道余量后收尾
        while (true) {
            $chunk = fread($pipes[1], 262144);
            if (!is_string($chunk) || $chunk === '') {
                break;
            }
            $stdout .= $chunk;
        }
        while (true) {
            $chunk = fread($pipes[2], 262144);
            if (!is_string($chunk) || $chunk === '') {
                break;
            }
            $stderr .= $chunk;
        }
        break;
    }
    if (!isset($exitSaved)) {
        // 超时路径：进程被 SIGKILL，退出态无意义（分类以 timedOut 优先）
        $exitSaved = -1;
        $signaled = false;
        $termsig = 0;
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $status = array('exitcode' => $exitSaved, 'signaled' => $signaled, 'termsig' => $termsig);
    $durationMs = (int)round((microtime(true) - $startedAt) * 1000);
    return zpte_fuzz_classify($stdout, $stderr, $status, $durationMs, $timedOut, $timeoutSec);
}

/**
 * 分类：哨兵 JSON + 退出码 + 信号 + 输出内容综合判定
 *
 * 判废优先级：hang > oom > crash（信号 / fatal / 未包装异常）>
 * product_syntax > render_uncaught > 预期（halt_diag / render_halt / ok）
 */
function zpte_fuzz_classify($stdout, $stderr, $status, $durationMs, $timedOut, $timeoutSec)
{
    $exitCode = $status['exitcode'];
    $all = $stdout . "\n" . $stderr;
    // 提取最后一个哨兵 JSON
    $result = null;
    $pos = strrpos($stdout, ZPTE_FUZZ_SENTINEL);
    if ($pos !== false) {
        $tail = substr($stdout, $pos + strlen(ZPTE_FUZZ_SENTINEL));
        $nl = strpos($tail, "\n");
        $line = $nl === false ? $tail : substr($tail, 0, $nl);
        $decoded = json_decode(trim($line), true);
        if (is_array($decoded)) {
            $result = $decoded;
        }
    }
    $excerpt = zpte_fuzz_utf8_safe(mb_substr(preg_replace('/\s+/', ' ', $all), 0, 220));
    $base = array('output' => $excerpt, 'exit_code' => $exitCode,
        'duration_ms' => $durationMs, 'timed_out' => $timedOut, 'result' => $result);

    // ---- 超时：死循环（挂起）----
    if ($timedOut) {
        $phase = $result && isset($result['phase']) ? $result['phase'] : '?';
        return array_merge($base, array('category' => 'hang',
            'detail' => "子进程超时（{$timeoutSec}s，phase={$phase}）"));
    }
    // ---- 信号退出：段错误 / abort ----
    if (!empty($status['signaled'])) {
        $sig = isset($status['termsig']) ? $status['termsig'] : '?';
        return array_merge($base, array('category' => 'crash',
            'detail' => "子进程被信号终止（signal={$sig}）"));
    }
    // ---- 哨兵缺失：进程异常死亡 ----
    if ($result === null) {
        if (strpos($all, 'Allowed memory size') !== false) {
            return array_merge($base, array('category' => 'oom',
                'detail' => '爆内存（无哨兵兜底）: ' . $excerpt));
        }
        if (preg_match('/(PHP Fatal error|PHP Parse error|Uncaught)/', $all)) {
            return array_merge($base, array('category' => 'crash',
                'detail' => '致命错误无哨兵兜底: ' . $excerpt));
        }
        return array_merge($base, array('category' => 'crash',
            'detail' => '子进程无结果哨兵退出（exit=' . $exitCode . '）: ' . $excerpt));
    }
    // ---- 致命错误兜底信息 ----
    $fatal = isset($result['fatal_msg']) ? (string)$result['fatal_msg'] : '';
    if ($fatal !== '') {
        if (strpos($fatal, 'Allowed memory size') !== false) {
            return array_merge($base, array('category' => 'oom', 'detail' => '爆内存: ' . $fatal));
        }
        return array_merge($base, array('category' => 'crash', 'detail' => 'Fatal: ' . $fatal));
    }
    // ---- parse 阶段判定 ----
    $parseStatus = isset($result['parse_status']) ? $result['parse_status'] : null;
    if ($parseStatus === 'unexpected') {
        return array_merge($base, array('category' => 'crash',
            'detail' => 'parse 未包装异常: ' . $result['unexpected_class'] . ': ' . $result['unexpected_msg']));
    }
    if ($parseStatus === null && isset($result['phase']) && $result['phase'] === 'parse') {
        // halt 直通 exit 255（exception 模式不覆盖的 halt 路径）——预期行为
        if ($exitCode === 255 && !preg_match('/(PHP Fatal error|PHP Parse error|Uncaught|Allowed memory size)/', $all)) {
            return array_merge($base, array('category' => 'halt_diag',
                'detail' => 'halt 直通诊断: ' . $excerpt));
        }
    }
    if ($parseStatus === 'diag') {
        return array_merge($base, array('category' => 'halt_diag',
            'detail' => '编译诊断 ' . $result['diag_code'] . ': ' . $result['diag_msg']));
    }
    // ---- lint / 渲染阶段判定（parse 成功才有这两阶段）----
    if ($parseStatus === 'ok') {
        if (isset($result['lint_status']) && $result['lint_status'] === 'fail') {
            // php -l 的「memory exhausted」= PHP 解析器嵌套深度资源上限
            // （纯 PHP 基线同败，G-1 族）——非引擎产物缺陷，独立归类
            if (stripos($result['lint_msg'], 'memory') !== false) {
                return array_merge($base, array('category' => 'parser_resource',
                    'detail' => '解析器资源上限（非引擎缺陷）: ' . $result['lint_msg']));
            }
            return array_merge($base, array('category' => 'product_syntax',
                'detail' => '产物语法错误: ' . $result['lint_msg']));
        }
        // 巨产物（>16MB）lint/渲染跳过：探测装置内存所限，非引擎判定
        if (isset($result['lint_status']) && $result['lint_status'] === 'skipped') {
            return array_merge($base, array('category' => 'ok',
                'detail' => '通过（巨产物 lint/渲染按预算跳过）'));
        }
        $renderStatus = isset($result['render_status']) ? $result['render_status'] : null;
        if ($renderStatus === 'unexpected') {
            // {|func} 函数输出直通 PHP：callee 不存在 → PHP Error 是直通语义的
            // 预期行为（与手写 PHP 一致），非引擎缺陷——归预期而非 render_uncaught。
            // 豁免须限定样本含 {|（has_func_output）——引擎自身产物误调不存在
            // 函数（无 {| 来源）仍归 render_uncaught 红灯，不被掩盖。
            if (!empty($result['has_func_output'])
                && stripos($result['render_msg'], 'Call to undefined function') !== false) {
                return array_merge($base, array('category' => 'render_halt',
                    'detail' => '渲染期直通 PHP 错误（预期，非引擎缺陷）: ' . $result['render_msg']));
            }
            return array_merge($base, array('category' => 'render_uncaught',
                'detail' => '渲染未捕获异常: ' . $result['unexpected_class'] . ': ' . $result['render_msg']));
        }
        if ($renderStatus === null && isset($result['phase']) && $result['phase'] === 'render' && $exitCode === 255) {
            return array_merge($base, array('category' => 'render_halt',
                'detail' => '渲染期引擎 halt: ' . $excerpt));
        }
        if ($renderStatus === 'diag') {
            return array_merge($base, array('category' => 'render_halt',
                'detail' => '渲染期诊断: ' . $result['render_msg']));
        }
        if ($renderStatus === 'ok') {
            return array_merge($base, array('category' => 'ok', 'detail' => '通过'));
        }
    }
    // ---- 兜底：未识别形态按崩溃对待（人工核验）----
    return array_merge($base, array('category' => 'crash',
        'detail' => '未识别形态（exit=' . $exitCode . '）: ' . $excerpt));
}

// ==================== 5. 失败样本最小化（delta 删减） ====================

/** 归一化发现签名：类别 + 消息数字抹平（供最小化前后比对） */
function zpte_fuzz_finding_signature($category, $detail)
{
    return $category . '|' . preg_replace('/\d+/', '#', zpte_fuzz_utf8_safe($detail));
}

/**
 * 最小化：大块截断 → 行组删除 → 字节块删除，逐级收敛
 *
 * 每次删减保结：候选样本跑出的类别一致且（crash/product_syntax 时）
 * 归一化签名一致。预算耗尽即停。
 *
 * @param string $tpl 原始模板
 * @param string $category 发现类别
 * @param string $sig 归一化签名
 * @param string $phpBin PHP 二进制
 * @param string $scratch 探测工作目录
 * @param int $timeoutSec 探测超时
 * @param int $budget 探测预算（次数）
 * @return array{tpl:string|null, probes:int}
 */
function zpte_fuzz_minimize($tpl, $category, $sig, $phpBin, $scratch, $timeoutSec, $budget)
{
    $probes = 0;
    // 候选判定：复现同一发现则删减有效
    $keeps = function ($candidate) use (&$probes, $category, $sig, $phpBin, $scratch, $timeoutSec, $budget) {
        if ($probes >= $budget || strlen($candidate) === 0) {
            return false;
        }
        $probes++;
        $cls = zpte_fuzz_probe($candidate, $phpBin, $scratch, $timeoutSec);
        if ($cls === null || $cls['category'] !== $category) {
            return false;
        }
        // hang/oom 的消息本身带时长与字节数，类别一致即认；其余要求签名一致
        if ($category === 'hang' || $category === 'oom') {
            return true;
        }
        return zpte_fuzz_finding_signature($cls['category'], $cls['detail']) === $sig;
    };
    $cur = $tpl;
    $origLen = strlen($tpl);
    // ---- 第一遍：大块截断（1MB 级样本先砍到可操作规模）----
    if ($origLen > 4096) {
        foreach (array(0.5, 0.25, 0.125, 0.0625, 4096) as $ratio) {
            $size = is_float($ratio) ? (int)max(256, $origLen * $ratio) : (int)$ratio;
            if ($size >= strlen($cur)) {
                continue;
            }
            $prefix = substr($cur, 0, $size);
            $suffix = substr($cur, -$size);
            if ($keeps($prefix)) {
                $cur = $prefix;
            } elseif ($keeps($suffix)) {
                $cur = $suffix;
            }
            if (strlen($cur) <= 4096) {
                break;
            }
        }
    }
    // ---- 第二遍起：行组 / 字节块删除（迭代至无改进或预算耗尽）----
    $improved = true;
    while ($improved && $probes < $budget && strlen($cur) > 16) {
        $improved = false;
        // 行组删除（多行模板优先按行收敛）
        $lines = explode("\n", $cur);
        if (count($lines) >= 3) {
            foreach (array(8, 4, 2, 1) as $group) {
                for ($i = 0; $i + $group <= count($lines) && $probes < $budget; $i++) {
                    $cand = implode("\n", array_merge(
                        array_slice($lines, 0, $i),
                        array_slice($lines, $i + $group)
                    ));
                    if ($cand !== $cur && $keeps($cand)) {
                        $cur = $cand;
                        $lines = explode("\n", $cur);
                        $improved = true;
                        break;
                    }
                }
                if ($improved) {
                    break; // 有改进则回到外层重跑（组号从小到大重试）
                }
            }
        } elseif (strlen($cur) >= 16) {
            // 字节块删除（单行/二进制模板的收敛主力）
            foreach (array(64, 16, 4) as $chunkSize) {
                if (strlen($cur) <= $chunkSize) {
                    continue;
                }
                $i = 0;
                while ($i + $chunkSize <= strlen($cur) && $probes < $budget) {
                    $cand = substr($cur, 0, $i) . substr($cur, $i + $chunkSize);
                    if ($keeps($cand)) {
                        $cur = $cand;
                        $improved = true;
                    } else {
                        $i += $chunkSize;
                    }
                }
                if ($improved) {
                    break;
                }
            }
        }
    }
    return array('tpl' => strlen($cur) < $origLen ? $cur : null, 'probes' => $probes);
}

/** 最小化探测：单样本快速复跑，返回分类 */
function zpte_fuzz_probe($tpl, $phpBin, $scratch, $timeoutSec)
{
    static $probeSeq = 0;
    $probeSeq++;
    $taskPath = $scratch . '/probe_' . uniqid() . '.json';
    $productPath = $scratch . '/probe_' . uniqid() . '.product.php';
    $task = array('id' => 'probe' . $probeSeq, 'index' => -1, 'seed' => 0,
        'strategy' => 'probe', 'tpl_b64' => base64_encode($tpl),
        'product_path' => $productPath);
    file_put_contents($taskPath, json_encode($task, JSON_UNESCAPED_UNICODE));
    $cls = zpte_fuzz_run_sample($phpBin, $taskPath, $timeoutSec);
    @unlink($taskPath);
    @unlink($productPath);
    return $cls;
}

// ==================== 6. 发现落盘与报告 ====================

/** 写发现目录（task.json 字节精确复现 + 原始/最小化模板 + 元数据） */
function zpte_fuzz_save_finding($findDir, $finding, $origTpl, $minTpl, $meta)
{
    @mkdir($findDir, 0777, true);
    $mkTask = function ($tpl) use ($meta) {
        return array('id' => $meta['id'], 'index' => $meta['index'],
            'seed' => $meta['seed'], 'strategy' => $meta['strategy'],
            'tpl_b64' => base64_encode($tpl), 'product_path' => '');
    };
    // 原始任务（字节精确复现：与生成器确定性无关）
    file_put_contents($findDir . '/task_original.json',
        json_encode($mkTask($origTpl), JSON_UNESCAPED_UNICODE));
    file_put_contents($findDir . '/template_orig.tpl', $origTpl);
    // 最小化任务（优先作为复现入口；未收敛则与原始一致）
    $effTpl = $minTpl !== null ? $minTpl : $origTpl;
    file_put_contents($findDir . '/task.json',
        json_encode($mkTask($effTpl), JSON_UNESCAPED_UNICODE));
    file_put_contents($findDir . '/template_min.tpl', $effTpl);
    file_put_contents($findDir . '/finding.json',
        json_encode($finding, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
}

/** 渲染 report.md + summary.json（覆盖写：每次会话独立目录可避免混写） */
function zpte_fuzz_write_report($outDir, $stats, $findings, $args, $elapsedSec)
{
    $cats = array('ok', 'halt_diag', 'render_halt', 'render_uncaught',
        'crash', 'hang', 'oom', 'product_syntax');
    $lines = array();
    $lines[] = '# ZPTE fuzz 稳健性报告';
    $lines[] = '';
    $lines[] = '- 时间: ' . date('Y-m-d H:i:s');
    $lines[] = '- PHP: ' . PHP_VERSION . '（' . PHP_OS . '）';
    $lines[] = '- seed: ' . $args['seed'] . '；样本数: ' . $stats['total']
        . '；并行度: ' . $args['parallel'] . '；超时: ' . $args['timeout'] . 's（heavy ×2）';
    $lines[] = '- memory_limit: ' . ZPTE_FUZZ_MEMORY_LIMIT . '；耗时: ' . round($elapsedSec, 1) . 's';
    $lines[] = '';
    $lines[] = '## 分类统计';
    $lines[] = '';
    $lines[] = '| 分类 | 数量 | 占比 |';
    $lines[] = '|---|---|---|';
    foreach ($cats as $c) {
        $n = isset($stats['by_category'][$c]) ? $stats['by_category'][$c] : 0;
        if ($n === 0) {
            continue;
        }
        $lines[] = '| ' . $c . ' | ' . $n . ' | ' . round($n * 100 / max(1, $stats['total']), 2) . '% |';
    }
    $lines[] = '';
    $lines[] = '## 策略分布';
    $lines[] = '';
    $lines[] = '| 策略 | 总数 | ' . implode(' | ', $cats) . ' |';
    $lines[] = '|---|---|' . str_repeat('---|', count($cats));
    foreach ($GLOBALS['ZPTE_FUZZ_STRATEGIES'] as $s) {
        if (!isset($stats['by_strategy'][$s])) {
            continue;
        }
        $row = array($s, $stats['by_strategy'][$s]['total']);
        foreach ($cats as $c) {
            $row[] = isset($stats['by_strategy'][$s]['cats'][$c]) ? $stats['by_strategy'][$s]['cats'][$c] : 0;
        }
        $lines[] = '| ' . implode(' | ', $row) . ' |';
    }
    $lines[] = '';
    $lines[] = '## 判废发现（' . count(array_filter($findings, function ($f) { return empty($f['review']); })) . ' 条，人工核验后定性）';
    $lines[] = '';
    $judged = array_values(array_filter($findings, function ($f) { return empty($f['review']); }));
    $reviewed = array_values(array_filter($findings, function ($f) { return !empty($f['review']); }));
    if (!count($judged)) {
        $lines[] = '（无判废发现）';
    }
    foreach ($judged as $i => $f) {
        $lines[] = '### ' . ($i + 1) . '. [' . $f['category'] . '] ' . $f['id'];
        $lines[] = '';
        $lines[] = '- 样本: index=' . $f['index'] . ' seed=' . $f['seed'] . ' strategy=' . $f['strategy'];
        $lines[] = '- 现场: ' . $f['detail'];
        $lines[] = '- 模板长度: 原始 ' . $f['orig_len'] . 'B → ' . $f['min_len'] . 'B（最小化探测 ' . $f['min_probes'] . ' 次）';
        $lines[] = '- 最小复现模板（展示前 600 字节，完整字节见 template_min.tpl）:';
        $lines[] = '```';
        $lines[] = $f['min_tpl_display'];
        $lines[] = '```';
        $lines[] = '- 字节精确复现: `php test/fuzz.php --task=' . $f['findDir'] . '/task.json`';
        $lines[] = '- seed 重放: `php test/fuzz.php --replay-sample=' . $f['index'] . ' --seed=' . $args['seed'] . '`';
        $lines[] = '';
    }
    $lines[] = '## 复核类发现（' . count($reviewed) . ' 条，标记 review=true，不计缺陷）';
    $lines[] = '';
    if (!count($reviewed)) {
        $lines[] = '（无复核类）';
    }
    foreach ($reviewed as $i => $f) {
        $lines[] = ($i + 1) . '. [' . $f['category'] . '] ' . $f['id'] . '（index=' . $f['index'] . '）: ' . $f['detail'];
    }
    $lines[] = '';
    file_put_contents($outDir . '/report.md', implode("\n", $lines) . "\n");
    file_put_contents($outDir . '/summary.json', json_encode(array(
        'seed' => $args['seed'], 'total' => $stats['total'],
        'by_category' => $stats['by_category'], 'by_strategy' => $stats['by_strategy'],
        'findings' => count($findings), 'elapsed_sec' => round($elapsedSec, 1),
        'php' => PHP_VERSION, 'date' => date('c'),
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
}

// ==================== 7. slice 槽位进程（样本串行执行 + 回传 JSON 行） ====================

/**
 * slice 主流程：领取自己的序号清单，逐个生成 → 执行 → 分类 →
 * （发现时）最小化落盘 → 回传 @@JSON 行给主进程
 *
 * @param string $slicePath 槽位任务 JSON 路径
 * @return never
 */
function zpte_fuzz_slice_main($slicePath)
{
    $conf = json_decode(file_get_contents($slicePath), true);
    if (!is_array($conf) || !isset($conf['indices']) || !isset($conf['seed'])) {
        fwrite(STDERR, "槽位任务无效\n");
        exit(2);
    }
    $phpBin = PHP_BINARY;
    $scratch = rtrim($conf['out_dir'], '/') . '/scratch/slot' . $conf['slot'];
    @mkdir($scratch, 0777, true);
    $findSeq = 0;
    $localCats = array();
    foreach ($conf['indices'] as $index) {
        $sample = zpte_fuzz_generate_sample($conf['seed'], $index,
            isset($conf['strategy']) ? $conf['strategy'] : null);
        $taskPath = $scratch . '/task_' . $index . '.json';
        $productPath = $scratch . '/product_' . $index . '.php';
        $task = array('id' => 'S' . $index, 'index' => $index,
            'seed' => $sample['seed'], 'strategy' => $sample['strategy'],
            'tpl_b64' => base64_encode($sample['template']),
            'product_path' => $productPath);
        file_put_contents($taskPath, json_encode($task, JSON_UNESCAPED_UNICODE));
        // heavy 策略（深嵌套/1MB token）超时翻倍
        $timeout = $sample['strategy'] === 'heavy'
            ? (int)$conf['timeout'] * 2
            : (int)$conf['timeout'];
        $cls = zpte_fuzz_run_sample($phpBin, $taskPath, $timeout);
        $cat = $cls['category'];
        $localCats[$cat] = isset($localCats[$cat]) ? $localCats[$cat] + 1 : 1;
        $line = array('type' => 'sample', 'index' => $index,
            'strategy' => $sample['strategy'], 'category' => $cat,
            'duration_ms' => $cls['duration_ms'], 'finding' => false);
        // ---- 发现处理（判废类别进清单；render_uncaught 为复核类，一并落盘
        //      供人工核验，标记 review=true 不计缺陷数）----
        $isFinding = in_array($cat, array('crash', 'hang', 'oom', 'product_syntax'), true);
        $isReview = $cat === 'render_uncaught';
        if ($isFinding || $isReview) {
            $findSeq++;
            $findId = sprintf('slot%d_F%03d_%s', $conf['slot'], $findSeq, $cat);
            $origTpl = $sample['template'];
            $sig = zpte_fuzz_finding_signature($cat, $cls['detail']);
            // 最小化预算：hang 探测每次都吃满超时，预算收紧
            $budget = $cat === 'hang' ? 12 : ($cat === 'oom' ? 60 : 150);
            $min = array('tpl' => null, 'probes' => 0);
            if (!empty($conf['minimize'])) {
                $min = zpte_fuzz_minimize($origTpl, $cat, $sig, $phpBin, $scratch, $timeout, $budget);
            }
            $findDir = rtrim($conf['out_dir'], '/') . '/finds/' . $findId;
            $minTpl = $min['tpl'];
            $displayable = $minTpl !== null ? $minTpl : $origTpl;
            $finding = array(
                'id' => $findId,
                'category' => $cat,
                'review' => $isReview && !$isFinding,  // 复核类标记（不计缺陷）
                'detail' => zpte_fuzz_utf8_safe($cls['detail']),
                'output_excerpt' => $cls['output'],
                'index' => $index,
                'seed' => $sample['seed'],
                'strategy' => $sample['strategy'],
                'orig_len' => strlen($origTpl),
                'min_len' => $minTpl !== null ? strlen($minTpl) : strlen($origTpl),
                'min_probes' => $min['probes'],
                'min_tpl_display' => mb_substr(zpte_fuzz_utf8_safe($displayable), 0, 600),
                'duration_ms' => $cls['duration_ms'],
                'worker_result' => $cls['result'],
                'findDir' => $findDir,
                'php' => PHP_VERSION,
                'main_seed' => $conf['seed'],
                'main_seed_slot' => $conf['slot'],
            );
            zpte_fuzz_save_finding($findDir, $finding, $origTpl, $minTpl,
                array('id' => $findId, 'index' => $index, 'seed' => $sample['seed'],
                    'strategy' => $sample['strategy']));
            $line['finding'] = true;
            $line['finding_data'] = $finding;
            fwrite(STDERR, "  ✗ 发现 {$findId}: " . $finding['detail'] . "\n");
        }
        echo ZPTE_FUZZ_SLICE_PREFIX . json_encode($line, JSON_UNESCAPED_UNICODE) . "\n";
        @unlink($taskPath);
        @unlink($productPath);
    }
    // 槽位收尾行
    echo ZPTE_FUZZ_SLICE_PREFIX . json_encode(array('type' => 'done',
        'slot' => $conf['slot'], 'cats' => $localCats), JSON_UNESCAPED_UNICODE) . "\n";
    // scratch 卫生清理
    foreach (glob($scratch . '/*') ?: array() as $f) {
        @unlink($f);
    }
    @rmdir($scratch);
    exit(0);
}

// ==================== 8. 主模式（槽位调度 + 聚合报告） ====================

/** 主流程：切槽 → 并行 slice → 流式聚合 → 报告 */
function zpte_fuzz_main($args)
{
    if ($args['seed'] === null) {
        $args['seed'] = mt_rand(1, 999999999);
        echo "未指定 --seed，本次使用随机种子: {$args['seed']}\n";
    }
    $outDir = $args['out'] !== null ? $args['out'] : sys_get_temp_dir() . '/zpte_fuzz_finds';
    @mkdir($outDir . '/finds', 0777, true);
    @mkdir($outDir . '/scratch', 0777, true);
    // 战役级卫生：清理上一战役的发现与报告（同一输出目录复跑时 findId
    // 序号必须从 1 重排——残留目录会与新发现混淆）
    foreach (glob($outDir . '/finds/*', GLOB_ONLYDIR) ?: array() as $old) {
        foreach (glob($old . '/*') ?: array() as $of) {
            @unlink($of);
        }
        @rmdir($old);
    }
    $parallel = $args['parallel'];
    if ($parallel === null) {
        $ncpu = (int)trim((string)shell_exec('getconf _NPROCESSORS_ONLN 2>/dev/null'));
        $parallel = max(2, min(8, $ncpu > 0 ? $ncpu : 4));
    }

    echo "ZPTE fuzz 稳健性测试\n"
        . "  seed={$args['seed']} count={$args['count']} parallel={$parallel}\n"
        . "  timeout={$args['timeout']}s（heavy ×2） memory_limit=" . ZPTE_FUZZ_MEMORY_LIMIT
        . ' minimize=' . ($args['minimize'] ? '开' : '关') . "\n"
        . "  输出目录: {$outDir}\n\n";

    // ---- 切槽：序号取模分配（重放确定性：同 seed 同序号同样本）----
    $slicePaths = array();
    for ($slot = 0; $slot < $parallel; $slot++) {
        $indices = array();
        for ($i = $slot; $i < $args['count']; $i += $parallel) {
            $indices[] = $i;
        }
        if (!count($indices)) {
            continue;
        }
        $conf = array('slot' => $slot, 'seed' => $args['seed'], 'indices' => $indices,
            'out_dir' => $outDir, 'timeout' => $args['timeout'],
            'minimize' => $args['minimize'], 'strategy' => $args['strategy']);
        $path = $outDir . '/scratch/slice_' . $slot . '.json';
        file_put_contents($path, json_encode($conf, JSON_UNESCAPED_UNICODE));
        $slicePaths[$slot] = $path;
    }

    // ---- 并行派发 slice（非阻塞流聚合）----
    $t0 = microtime(true);
    $processes = array();
    foreach ($slicePaths as $slot => $path) {
        $descriptors = array(1 => array('pipe', 'w'), 2 => array('pipe', 'w'));
        $proc = proc_open(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
            . ' --slice=' . escapeshellarg($path),
            $descriptors, $pipes
        );
        if (!is_resource($proc)) {
            fwrite(STDERR, "槽位 {$slot} 启动失败\n");
            continue;
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $processes[$slot] = array('proc' => $proc, 'pipes' => $pipes,
            'buf' => '', 'errbuf' => '', 'done' => false, 'stderrEchoed' => 0);
    }

    $stats = array('total' => 0, 'by_category' => array(), 'by_strategy' => array());
    $findings = array();
    $durations = array();
    $lastHeartbeat = 0;
    // 单行消费闭包：@@ 行计入统计（样本/收尾两类），供流水与排干两处复用
    $consumeLine = function ($line, $quiet) use (&$stats, &$findings, &$durations, $args, $t0, &$lastHeartbeat) {
        if (strpos($line, ZPTE_FUZZ_SLICE_PREFIX) !== 0) {
            return;
        }
        $msg = json_decode(substr($line, strlen(ZPTE_FUZZ_SLICE_PREFIX)), true);
        if (!is_array($msg) || !isset($msg['type']) || $msg['type'] !== 'sample') {
            return;
        }
        $cat = $msg['category'];
        $stats['total']++;
        $stats['by_category'][$cat] = isset($stats['by_category'][$cat]) ? $stats['by_category'][$cat] + 1 : 1;
        $st = $msg['strategy'];
        if (!isset($stats['by_strategy'][$st])) {
            $stats['by_strategy'][$st] = array('total' => 0, 'cats' => array());
        }
        $stats['by_strategy'][$st]['total']++;
        $stats['by_strategy'][$st]['cats'][$cat] = isset($stats['by_strategy'][$st]['cats'][$cat]) ? $stats['by_strategy'][$st]['cats'][$cat] + 1 : 1;
        $durations[] = $msg['duration_ms'];
        if (!empty($msg['finding']) && isset($msg['finding_data'])) {
            $findings[] = $msg['finding_data'];
        }
        // 心跳：每 100 样本或每 5 秒（quiet 模式下跳过——排干阶段不打日志）
        $now = microtime(true);
        if (!$quiet && ($stats['total'] % 100 === 0 || $now - $lastHeartbeat > 5)) {
            $lastHeartbeat = $now;
            $rate = round($stats['total'] / max(0.001, $now - $t0), 1);
            echo "  … {$stats['total']}/{$args['count']}（{$rate} 样本/s）"
                . ' 崩溃=' . (isset($stats['by_category']['crash']) ? $stats['by_category']['crash'] : 0)
                . ' 挂起=' . (isset($stats['by_category']['hang']) ? $stats['by_category']['hang'] : 0)
                . ' OOM=' . (isset($stats['by_category']['oom']) ? $stats['by_category']['oom'] : 0)
                . ' 产物语法错=' . (isset($stats['by_category']['product_syntax']) ? $stats['by_category']['product_syntax'] : 0)
                . ' 渲染未捕获=' . (isset($stats['by_category']['render_uncaught']) ? $stats['by_category']['render_uncaught'] : 0)
                . "\n";
        }
    };
    // 缓冲消费闭包：处理所有完整行（$quiet=排干模式）
    $consumeBuf = function (&$p, $quiet) use ($consumeLine) {
        while (($nl = strpos($p['buf'], "\n")) !== false) {
            $line = substr($p['buf'], 0, $nl);
            $p['buf'] = substr($p['buf'], $nl + 1);
            $consumeLine($line, $quiet);
        }
    };
    // 非阻塞聚合：读各槽 stdout 的 @@ 行与 stderr 的发现提示
    while (count($processes) > 0) {
        $read = array();
        foreach ($processes as $slot => $p) {
            if (!$p['done']) {
                $read[] = $p['pipes'][1];
                $read[] = $p['pipes'][2];
            }
        }
        if (!count($read)) {
            break;
        }
        $write = null;
        $except = null;
        $n = stream_select($read, $write, $except, 5);
        if ($n === false) {
            break;
        }
        foreach ($processes as $slot => $p) {
            if ($p['done']) {
                continue;
            }
            foreach (array(1, 2) as $pipeIdx) {
                if (!in_array($p['pipes'][$pipeIdx], $read, true)) {
                    continue;
                }
                $chunk = fread($p['pipes'][$pipeIdx], 262144);
                if (!is_string($chunk) || $chunk === '') {
                    continue;
                }
                if ($pipeIdx === 1) {
                    $p['buf'] .= $chunk;
                } else {
                    $p['errbuf'] .= $chunk;
                }
            }
            // 处理完整行
            $consumeBuf($p, false);
            // stderr 增量透传（发现提示）
            $errLen = strlen($p['errbuf']);
            if ($errLen > $p['stderrEchoed']) {
                $emit = substr($p['errbuf'], $p['stderrEchoed']);
                $nlPos = strrpos($emit, "\n");
                if ($nlPos !== false) {
                    echo substr($emit, 0, $nlPos + 1);
                    $p['stderrEchoed'] += $nlPos + 1;
                }
            }
            // 存活判定：非阻塞管道上 feof() 会在"当前无数据"时过早返回 true
            //（与 run_sample 同一陷阱）——以 proc_get_status 为准
            $status = proc_get_status($p['proc']);
            if (!empty($status['running'])) {
                $processes[$slot] = $p;
                continue;
            }
            // 进程已退出：排干残余缓冲后收尾
            $consumeBuf($p, true);
            $p['done'] = true;
            fclose($p['pipes'][1]);
            fclose($p['pipes'][2]);
            proc_close($p['proc']);
            @unlink($slicePaths[$slot]);
            // 写回修改后的槽状态（数组按值迭代，必须显式回写）
            $processes[$slot] = $p;
        }
    }
    $elapsedSec = microtime(true) - $t0;

    // ---- 汇总 ----
    $durCount = count($durations);
    echo "\n===== fuzz 完成 =====\n";
    echo '样本数: ' . $stats['total'] . "；耗时 " . round($elapsedSec, 1) . "s\n";
    if ($durCount) {
        echo '耗时/样本: min=' . min($durations) . 'ms avg='
            . (int)round(array_sum($durations) / $durCount) . 'ms max='
            . max($durations) . "ms\n";
    }
    $catNames = array('ok' => '通过', 'halt_diag' => '编译诊断（预期）',
        'render_halt' => '渲染期引擎诊断', 'render_uncaught' => '渲染未捕获异常（复核）',
        'crash' => '崩溃', 'hang' => '挂起', 'oom' => '爆内存', 'product_syntax' => '产物语法错');
    foreach ($catNames as $c => $name) {
        $n = isset($stats['by_category'][$c]) ? $stats['by_category'][$c] : 0;
        if ($n > 0) {
            echo "  {$name}（{$c}）: {$n}\n";
        }
    }
    zpte_fuzz_write_report($outDir, $stats, $findings, $args, $elapsedSec);
    echo '报告: ' . $outDir . "/report.md\n";
    echo '发现: ' . count($findings) . " 条（明细 " . $outDir . "/finds/）\n";

    // scratch 卫生清理
    foreach (glob($outDir . '/scratch/*') ?: array() as $f) {
        is_dir($f) ? @rmdir($f) : @unlink($f);
    }
    @rmdir($outDir . '/scratch');

    return count($findings) > 0 ? 1 : 0;
}

// ==================== 9. 入口 ====================

function zpte_fuzz_entry($argv)
{
    $args = zpte_fuzz_parse_args($argv);
    // 主/slice 进程内存余量：heavy 策略的 1MB 模板 + base64 + JSON 解码
    // 峰值可观，重放大任务时默认 128M 会先爆在读取侧。
    // worker 模式跳过——worker 限额由 run_sample 的 -d 命令行给定
    //（定向 OOM 战役会压低限额复现放大比例，entry 侧不得覆盖）
    if ($args['worker'] === null) {
        @ini_set('memory_limit', '1536M');
    }
    // ---- worker 模式：单样本执行（由 slice 派发）----
    if ($args['worker'] !== null) {
        zpte_fuzz_worker_main($args['worker']);
    }
    // ---- slice 模式：槽位执行器（由主进程派发）----
    if ($args['slice'] !== null) {
        zpte_fuzz_slice_main($args['slice']);
    }
    // ---- 单任务字节精确重放 ----
    if ($args['task'] !== null) {
        $task = json_decode(file_get_contents($args['task']), true);
        if (!is_array($task)) {
            fwrite(STDERR, "任务文件无效: {$args['task']}\n");
            exit(2);
        }
        if (!isset($task['product_path']) || $task['product_path'] === '') {
            $task['product_path'] = sys_get_temp_dir() . '/zpte_fuzz_replay_' . uniqid() . '.product.php';
        }
        $taskPath = sys_get_temp_dir() . '/zpte_fuzz_replay_' . uniqid() . '.json';
        file_put_contents($taskPath, json_encode($task, JSON_UNESCAPED_UNICODE));
        $memLimit = isset($task['memory_limit']) && is_string($task['memory_limit'])
            ? $task['memory_limit'] : null;
        $cls = zpte_fuzz_run_sample(PHP_BINARY, $taskPath, ZPTE_FUZZ_TIMEOUT_HEAVY_SEC, $memLimit);
        echo '策略: ' . (isset($task['strategy']) ? $task['strategy'] : '?')
            . '  seed: ' . (isset($task['seed']) ? $task['seed'] : '?') . "\n";
        echo '类别: ' . $cls['category'] . "\n现场: " . $cls['detail'] . "\n";
        echo '退出码: ' . $cls['exit_code'] . '  耗时: ' . $cls['duration_ms'] . "ms\n";
        @unlink($taskPath);
        @unlink($task['product_path']);
        $expected = in_array($cls['category'], array('ok', 'halt_diag', 'render_halt', 'render_uncaught'), true);
        exit($expected ? 0 : 1);
    }
    // ---- seed 单样本重放 ----
    if ($args['replay_sample'] !== null) {
        if ($args['seed'] === null) {
            fwrite(STDERR, "--replay-sample 需要配合 --seed\n");
            exit(2);
        }
        $sample = zpte_fuzz_generate_sample($args['seed'], $args['replay_sample'], $args['strategy']);
        $uniq = uniqid();
        $taskPath = sys_get_temp_dir() . '/zpte_fuzz_replay_' . $uniq . '.json';
        $productPath = sys_get_temp_dir() . '/zpte_fuzz_replay_' . $uniq . '.product.php';
        $task = array('id' => 'R' . $args['replay_sample'], 'index' => $args['replay_sample'],
            'seed' => $sample['seed'], 'strategy' => $sample['strategy'],
            'tpl_b64' => base64_encode($sample['template']), 'product_path' => $productPath);
        file_put_contents($taskPath, json_encode($task, JSON_UNESCAPED_UNICODE));
        // 模板落盘可读副本（二进制安全审计用）
        $tplPath = sys_get_temp_dir() . '/zpte_fuzz_replay_' . $uniq . '.tpl';
        file_put_contents($tplPath, $sample['template']);
        $timeout = $sample['strategy'] === 'heavy' ? ZPTE_FUZZ_TIMEOUT_HEAVY_SEC : ZPTE_FUZZ_TIMEOUT_SEC;
        $cls = zpte_fuzz_run_sample(PHP_BINARY, $taskPath, $timeout);
        echo '策略: ' . $sample['strategy'] . '  seed: ' . $sample['seed']
            . '  长度: ' . strlen($sample['template']) . "B\n";
        echo "模板落盘: {$tplPath}\n";
        echo '类别: ' . $cls['category'] . "\n现场: " . $cls['detail'] . "\n";
        $expected = in_array($cls['category'], array('ok', 'halt_diag', 'render_halt', 'render_uncaught'), true);
        exit($expected ? 0 : 1);
    }
    // ---- 主模式 ----
    exit(zpte_fuzz_main($args));
}

zpte_fuzz_entry($argv);
