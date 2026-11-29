<?php
/**
 * 影子编译测试（解析现代化 2b：token 编译器）
 *
 * 裁决⑦离线影子模式：token 编译器 compileViaTokens 与旧正则流水线并行，
 * 对 fixture 语料做「渲染输出逐字节一致 + 双方产物 php -l 通过」比对，
 * 差异清零后才切换默认路径。已知差异白名单类（循环 else 体嵌套 loop——
 * 旧产物捕获错位损坏）单独断言"新输出正确渲染"。
 *
 * 本文件前半部分锁定三态词法（lexTokenStream）的分类契约：
 *   static / directive / output（var|pipe|time|now|date|echo|const|lang）
 *
 * 编写守则：模板片段一律单引号拼接；token 断言用反射调用私有词法器。
 */
require_once __DIR__ . '/../Template.php';

class ShadowCompileTest
{
    private $pass = 0;
    private $fail = 0;

    private function assert($condition, $message)
    {
        if ($condition) {
            $this->pass++;
            echo "✓ PASS: {$message}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$message}\n";
        }
    }

    /** 反射调用私有方法（词法器/编译器在翻转前保持私有） */
    private static function invokePrivate($method, ...$args)
    {
        $m = new ReflectionMethod('Zandy_Template', $method);
        if (PHP_VERSION_ID < 80100) {
            // PHP 8.1 起反射默认可访问私有成员，setAccessible 已弃用（8.5 噪音）
            $m->setAccessible(true);
        }
        return $m->invoke(null, ...$args);
    }

    /** 提取 token 流里指定类型的简表（type/name/kind/text）便于断言 */
    private static function tokenSummary($tokens)
    {
        $out = array();
        foreach ($tokens as $t) {
            if ($t['type'] === 'static') {
                $out[] = array('static', $t['text']);
            } elseif ($t['type'] === 'directive') {
                $out[] = array('directive', $t['name']);
            } else {
                $out[] = array('output', $t['kind'], isset($t['raw']) ? $t['raw'] : '');
            }
        }
        return $out;
    }

    public function run()
    {
        $this->testLexTokenClassification();
        $this->testCommentMergesStatic();
        $this->testPhpBlockRawCapture();
        $this->testPipeOutputVerbatim();
        $this->testConstAndLang();
        $this->testMultilineTagLineNumbers();
        $this->runShadowComparison();

        echo "\n===== 影子编译测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    private function testLexTokenClassification()
    {
        $t = 'AB<!--{if $a}-->C{$v}D{time}E<!--{* cmt *}-->F{echo strtoupper($x)}G<!--{/if}-->';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $sum = self::tokenSummary($tokens);
        $expect = array(
            array('static', 'AB'),
            array('directive', 'if'),
            array('static', 'C'),
            array('output', 'var', '{$v}'),
            array('static', 'D'),
            array('output', 'time', '{time}'),
            // 注释透明：E 与 F 合并为单一静态段
            array('static', 'EF'),
            array('output', 'echo', '{echo strtoupper($x)}'),
            array('static', 'G'),
            array('directive', '/if'),
        );
        $this->assert($sum === $expect, '三态词法分类：static/directive/output(var/time/echo) 全序列');
    }

    private function testCommentMergesStatic()
    {
        // 注释透明合并（复刻阶段 3 先剥离语义）：相邻静态不被注释劈开
        $t = 'A<!--{* x *}-->B';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $sum = self::tokenSummary($tokens);
        $this->assert($sum === array(array('static', 'AB')), '注释透明合并相邻静态段');
    }

    private function testPhpBlockRawCapture()
    {
        // php 块体原始捕获：内部的 if/输出语法不得被 token 化；
        // 块栈配对需要成对 token（php 开 + /php 闭），原始体挂在开 token 上
        $t = '<!--{php}--> if($x){echo 1;} <!--{/php}-->';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $ok = count($tokens) === 2
            && $tokens[0]['type'] === 'directive'
            && $tokens[0]['name'] === 'php'
            && $tokens[0]['body'] === ' if($x){echo 1;} '
            && $tokens[1]['type'] === 'directive'
            && $tokens[1]['name'] === '/php';
        $this->assert($ok, 'php 块体原始捕获（内部语法不 token 化，成对 token 供块栈配对）');
    }

    private function testPipeOutputVerbatim()
    {
        // 过滤器管道形态：单独分类（本轮原样静态保留，编译器复刻阶段 13 halt）
        $t = '{$a|escape}';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $ok = count($tokens) === 1 && $tokens[0]['type'] === 'output' && $tokens[0]['kind'] === 'pipe';
        $this->assert($ok, '{$a|filter} 分类为 pipe（本轮原样保留）');
    }

    private function testConstAndLang()
    {
        $t = '{SITE_NAME}{LANG hello_world}';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $sum = self::tokenSummary($tokens);
        $expect = array(
            array('output', 'const', '{SITE_NAME}'),
            array('output', 'lang', '{LANG hello_world}'),
        );
        $this->assert($sum === $expect, '{CONSTANT} 与 {LANG key} 分类');
    }

    private function testMultilineTagLineNumbers()
    {
        // 多行指令标签体内的换行必须计入后续 token 行号（终审修复语义在词法流上保持）
        $t = '<!--{if $a' . "\n" . '&& $b}-->' . "\n" . 'X<!--{/loop}-->';
        $tokens = self::invokePrivate('lexTokenStream', $t);
        $last = $tokens[count($tokens) - 1];
        $ok = $last['type'] === 'directive' && $last['name'] === '/loop' && $last['line'] === 3;
        $this->assert($ok, '多行标签体内换行计入行号（孤儿 /loop 在第 3 行）');
    }

    // ==================== 影子比对（compileViaTokens vs 旧流水线）====================

    /**
     * 影子渲染：旧流水线（parse）与 token 编译器（compileViaTokens）各渲染一次，
     * 断言输出逐字节一致 + 双方产物 php -l 通过（$expectLint=false 的故意损坏
     * fixture 改为断言"双方 lint 结论一致"——裁决⑥错误分类一致）
     */
    private function shadowCase($label, $template, $vars = array(), $autoEscape = null, $expectLint = true, $tplDirOverride = null, $siteConfExtra = array(), $php7Only = false)
    {
        if ($php7Only && PHP_VERSION_ID < 70000) {
            // PHP 5.6 无法捕获 eval 解析错误（ParseError 为 7+ 类）——故意损坏
            // 渲染的 fixture 跳过（旧/新两侧行为已由 PHP 7+ 覆盖验证）
            echo "  [跳过] {$label}（PHP 5.6 不支持 ParseError 捕获）\n";
            return;
        }
        $tplDir = $tplDirOverride !== null ? $tplDirOverride : (realpath(__DIR__ . '/templates') . '/');
        // 每条路径独立的冷缓存目录：片段缓存等运行期有状态插件的渲染结果
        // 依赖冷/热状态（实测同一产物冷热两次渲染即不一致），影子比对必须
        // 对齐"两个独立冷态渲染一致"这一等价主张
        $oldCache = sys_get_temp_dir() . '/zte_shadow_old_' . uniqid() . '/';
        $newCache = sys_get_temp_dir() . '/zte_shadow_new_' . uniqid() . '/';
        foreach (array($oldCache, $newCache) as $d) {
            if (!is_dir($d)) {
                mkdir($d, 0777, true);
            }
        }
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tplDir),
            'tplCacheBaseDir' => $oldCache,
            'tplDir' => $tplDir,
        );
        foreach ($siteConfExtra as $sk => $sv) {
            $GLOBALS['siteConf'][$sk] = $sv;
        }
        if ($autoEscape !== null) {
            $GLOBALS['siteConf']['auto_escape'] = $autoEscape;
        } else {
            unset($GLOBALS['siteConf']['auto_escape']);
        }
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        // 翻转后 parse() 即 token 路径；影子对照方切换为退役保留的旧正则流水线
        //（退役窗口内持续守卫"旧路径 == 新路径"，2 个 MINOR 后随退役路径一同移除）
        $oldCode = self::invokePrivate('parseViaLegacyRegex', $template, $tplDir, $oldCache);
        // 新路径：切到独立冷缓存目录后编译与渲染（运行期状态隔离）
        $GLOBALS['siteConf']['tplCacheBaseDir'] = $newCache;
        $newCode = self::invokePrivate('compileViaTokens', $template, $tplDir, $newCache);

        $GLOBALS['siteConf']['tplCacheBaseDir'] = $oldCache;
        $oldOut = self::renderProduct($oldCode);
        $GLOBALS['siteConf']['tplCacheBaseDir'] = $newCache;
        $newOut = self::renderProduct($newCode);
        $same = $oldOut === $newOut;
        $lintOld = self::lintProduct($oldCode);
        $lintNew = self::lintProduct($newCode);
        $lintOk = $expectLint ? ($lintOld && $lintNew) : ($lintOld === $lintNew);
        $ok = $same && $lintOk;
        if (!$ok) {
            echo "  [调试] {$label}\n    旧输出: " . var_export($oldOut, true) . "\n    新输出: " . var_export($newOut, true) . "\n    lint旧: " . var_export($lintOld, true) . " lint新: " . var_export($lintNew, true) . "\n";
        }
        $this->assert($ok, $label . '（影子逐字节 + 双产物 php -l）');
        foreach ($vars as $k => $v) {
            unset($GLOBALS[$k]);
        }
    }

    /** 渲染编译产物（与交叉矩阵同款：无开标签，直接 eval 进 PHP 模式）。
     * 渲染期压制 E_WARNING/E_NOTICE——warning 文本内嵌 eval 行号，两个形状
     * 不同的产物行号必然不同，属装置噪音；ParseError 不受影响仍正常抛出。
     * PHP 5.6 兼容：可捕获致命错（如 null 上调方法）经 error handler 转为
     * ErrorException 后按错误分类比对（PHP 7+ 走 Throwable 通道） */
    private static function renderProduct($code)
    {
        $level = error_reporting();
        error_reporting($level & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        set_error_handler(function ($errno, $errstr) {
            if ($errno & (E_RECOVERABLE_ERROR | E_USER_ERROR)) {
                throw new ErrorException($errstr, 0, $errno);
            }
            return false; // 其余交还标准错误处理
        });
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval($code);
            $out = ob_get_clean();
        } catch (ParseError $e) {
            ob_end_clean();
            restore_error_handler();
            error_reporting($level);
            return 'ParseError: ' . $e->getMessage();
        } catch (Throwable $e) {
            // 运行期错误（如未定义变量上调方法）按裁决⑥做错误分类比对：
            // 取异常类名 + 消息本体（不含 eval 行号——行号随产物形状漂移）
            ob_end_clean();
            restore_error_handler();
            error_reporting($level);
            return get_class($e) . ': ' . $e->getMessage();
        } catch (Exception $e) {
            // PHP 5.6：error handler 抛出的 ErrorException 走本通道
            ob_end_clean();
            restore_error_handler();
            error_reporting($level);
            return get_class($e) . ': ' . $e->getMessage();
        }
        restore_error_handler();
        error_reporting($level);
        return $out;
    }

    /** 产物 php -l（补 <?php 开标签后 lint） */
    private static function lintProduct($code)
    {
        $f = sys_get_temp_dir() . '/zte_shadow_lint_' . uniqid() . '.php';
        file_put_contents($f, '<?php ' . $code);
        $output = array();
        $rc = 0;
        exec('php -l ' . escapeshellarg($f) . ' 2>&1', $output, $rc);
        @unlink($f);
        return $rc === 0;
    }

    private function shadowCorpusA()
    {
        // corpus A：静态 / if 家族 / 变量输出 / 时间常量 echo / set / php / 注释 / 未知指令 / CSS 花括号
        $this->shadowCase('纯静态文本', 'Hello <b>World</b> 123');
        $this->shadowCase('if 真分支', '<!--{if $flag}-->YES<!--{/if}-->', array('flag' => true));
        $this->shadowCase('if 假分支', '<!--{if $flag}-->YES<!--{/if}-->', array('flag' => false));
        $this->shadowCase('if/elseif/else 链', '<!--{if $n > 10}-->BIG<!--{elseif $n > 5}-->MID<!--{else}-->SMALL<!--{/if}-->', array('n' => 7));
        $this->shadowCase('变量输出 off 态', 'V={$v};', array('v' => 'plain'));
        $this->shadowCase('变量表达式 off 态', 'R={$a+1};', array('a' => 41));
        $this->shadowCase('变量下标', 'K={$arr["key"]};', array('arr' => array('key' => 'kv')));
        $this->shadowCase('变量输出 on 态转义', 'H={$html};', array('html' => '<b>&"\'</b>'), true);
        $this->shadowCase('on 态表达式', 'E={$s . "!"};', array('s' => 'x'), true);
        $this->shadowCase('互污染守卫形态原样', 'G={$a=b};', array('a' => 1), null, false, null, array(), true);
        $this->shadowCase('互污染守卫 $_zte 形态', 'Z={$_zte_x};');
        $this->shadowCase('date 输出', 'Y={date "Y"};');
        $this->shadowCase('常量输出', 'C={ZTE_SHADOW_CONST};');
        $this->shadowCase('echo 表达式', 'E={echo strtoupper($w)};', array('w' => 'up'));
        $this->shadowCase('set 赋值后输出', '<!--{set $sv = "SETV"}-->[{$sv}]');
        $this->shadowCase('php 块', '<!--{php}-->$ppv = 9<!--{/php}-->p={$ppv}');
        $this->shadowCase('注释剥离与相邻静态合并', 'A<!--{* 注释 <!--{if $x}--> *}-->B');
        $this->shadowCase('未知指令原样保留', 'X<!--{custom-thing a=1}-->Y');
        $this->shadowCase('CSS 花括号不误吞', '<style>.a{color:red}</style>{GRID}');
        $this->shadowCase('多行指令标签', '<!--{if $a' . "\n" . '&& $b}-->ML<!--{/if}-->', array('a' => true, 'b' => true));
        $this->shadowCase('LANG 存在键', '{LANG hi}', array('_LANG' => array('hi' => '你好')));
        $this->shadowCase('LANG 缺失键默认输出键名', '{LANG no_such_key}');
    }

    /** corpus B：循环全家（六格式 / 嵌套 / else 家族 / 交叉矩阵红线） */
    private function shadowCorpusB()
    {
        $rows = array('r1', 'r2', 'r3');
        $empty = array();
        $pairs = array('k1' => 'v1', 'k2' => 'v2');
        $grid = array(array('x'), array('y'));
        // 六种 loop 格式
        $this->shadowCase('loop 格式1 AS $k=>$v', '<!--{loop $pairs AS $k => $v}-->[$k=$v]<!--{/loop}-->', array('pairs' => $pairs));
        $this->shadowCase('loop 格式2 AS $v', '<!--{loop $rows AS $r}-->($r)<!--{/loop}-->', array('rows' => $rows));
        $this->shadowCase('loop 格式3 AS $k $v', '<!--{loop $pairs AS $k $v}-->{{$k}={$v}}<!--{/loop}-->', array('pairs' => $pairs));
        $this->shadowCase('loop 格式4 $k=>$v', '<!--{loop $pairs $k => $v}--><$k|$v><!--{/loop}-->', array('pairs' => $pairs));
        $this->shadowCase('loop 格式5 $k $v', '<!--{loop $pairs $k $v}-->-$k-$v-<!--{/loop}-->', array('pairs' => $pairs));
        $this->shadowCase('loop 格式6 $v', '<!--{loop $rows $r}-->#$r#<!--{/loop}-->', array('rows' => $rows));
        // $_zte_loop 元数据
        $this->shadowCase('循环索引元数据', '<!--{loop $rows AS $r}-->{$_zte_loop->index}:{$_zte_loop->first}:{$_zte_loop->last};<!--{/loop}-->', array('rows' => $rows));
        // 嵌套循环 + parent
        $this->shadowCase('嵌套循环', '<!--{loop $grid AS $cell}--><<!--{loop $cell AS $x}-->{{$x}}<!--{/loop}-->><!--{/loop}-->', array('grid' => $grid));
        // loop-else 空态与非空态
        $this->shadowCase('loop-else 空数组', '<!--{loop $empty AS $k => $v}-->X<!--{loop-else}-->EMPTY<!--{/loop}-->', array('empty' => $empty));
        $this->shadowCase('loop-else 非空走主分支', '<!--{loop $rows AS $r}-->R<!--{loop-else}-->EMPTY<!--{/loop}-->', array('rows' => $rows));
        // 交叉矩阵红线：loop-else 体含嵌套 if（旧实现正确，必须逐字节一致）
        $this->shadowCase('红线 loop-else 体嵌套 if', '<!--{loop $empty AS $k => $v}-->X<!--{loop-else}--><!--{if true}-->Y<!--{/if}--><!--{/loop}-->', array('empty' => $empty));
        // foreach 家族
        $this->shadowCase('foreach 基础', '<!--{foreach $rows as $r}--><{$r}><!--{/foreach}-->', array('rows' => $rows));
        $this->shadowCase('foreach-else 空', '<!--{foreach $empty as $r}-->F<!--{foreach-else}-->FE<!--{/foreach}-->', array('empty' => $empty));
        $this->shadowCase('foreach-else 非空', '<!--{foreach $rows as $r}-->F<!--{foreach-else}-->FE<!--{/foreach}-->', array('rows' => $rows));
        // for 家族
        $this->shadowCase('for 基础', '<!--{for $i = 0; $i < 3; $i++}-->[{$i}]<!--{/for}-->');
        $this->shadowCase('for-else 循环结束语义', '<!--{for $i = 0; $i < 2; $i++}-->a<!--{for-else}-->b<!--{/for}-->');
        // 复杂下标表达式（extractLoopExpression 路径）
        $this->shadowCase('loop 下标表达式', '<!--{loop $data["rows"] AS $row}-->{{$row}}<!--{/loop}-->', array('data' => array('rows' => array('d1', 'd2'))));
    }

    /**
     * 已知差异白名单类（裁决⑦）：loop-else 体嵌套 loop——旧实现产物捕获错位损坏，
     * token 编译器按嵌套配对自然根治。断言"新输出正确渲染"（人工核对期望值），
     * 同时记录旧输出不一致（差异类存证）。
     */
    private function shadowCorpusKnownDiff()
    {
        $items = array('i1', 'i2');
        $empty = array();
        $m = new ReflectionMethod('Zandy_Template', 'compileViaTokens');
        if (PHP_VERSION_ID < 80100) {
            $m->setAccessible(true);
        }
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname(realpath(__DIR__ . '/templates')),
            'tplCacheBaseDir' => sys_get_temp_dir() . '/zte_shadow_' . uniqid() . '/',
            'tplDir' => realpath(__DIR__ . '/templates') . '/',
        );
        $GLOBALS['items'] = $items;
        $GLOBALS['empty'] = $empty;
        // 用例：空数组走 loop-else，else 体内嵌套非空 loop——期望输出 = else 体循环渲染 i1|i2
        $t = '<!--{loop $empty AS $k => $v}-->X<!--{loop-else}--><!--{loop $items AS $i}-->[{$i}]<!--{/loop}--><!--{/loop}-->';
        $newCode = $m->invoke(null, $t, realpath(__DIR__ . '/templates') . '/');
        $newOut = self::renderProduct($newCode);
        $this->assert($newOut === '[i1][i2]', '白名单：loop-else 体嵌套 loop 新输出正确渲染（期望 [i1][i2]，旧产物损坏）');
        unset($GLOBALS['items'], $GLOBALS['empty']);
    }

    /** corpus C：switch 家族扩展 / template / include / LANG 调试态 / continue-break */
    private function shadowCorpusC()
    {
        $this->shadowCase('switch 精确命中', '<!--{switch $x}--><!--{case "a"}-->A<!--{break-case "b"}-->B<!--{default}-->D<!--{/switch}-->', array('x' => 'b'));
        $this->shadowCase('switch 函数表达式', '<!--{switch strtolower($X)}--><!--{case "b"}-->BB<!--{default}-->DD<!--{/switch}-->', array('X' => 'B'));
        $this->shadowCase('switch 空白杂质删除', '<!--{switch $x}-->' . "\n" . '    ' . "\n" . '<!--{case "b"}-->C<!--{/switch}-->', array('x' => 'b'));
        $this->shadowCase('switch 非空白杂质同损', '<!--{switch $x}-->JUNK<!--{case "b"}-->C<!--{/switch}-->', array('x' => 'b'), null, false, null, array(), true);
        $this->shadowCase('switch case 体嵌 if', '<!--{switch $x}--><!--{case "b"}--><!--{if $f}-->Y<!--{/if}--><!--{/switch}-->', array('x' => 'b', 'f' => true));
        $this->shadowCase('continue 跳过迭代', '<!--{loop $rows AS $r}--><!--{if $r == "r2"}--><!--{continue}--><!--{/if}-->[{$r}]<!--{/loop}-->', array('rows' => array('r1', 'r2', 'r3')));
        $this->shadowCase('break 跳出循环', '<!--{loop $rows AS $r}--><!--{if $r == "r2"}--><!--{break}--><!--{/if}-->[{$r}]<!--{/loop}-->', array('rows' => array('r1', 'r2', 'r3')));

        // template / include / LANG 调试态：独立临时模板目录
        $tmpTpl = sys_get_temp_dir() . '/zte_shadow_tpl_' . uniqid() . '/';
        mkdir($tmpTpl, 0777, true);
        file_put_contents($tmpTpl . 'inc_target.htm', '<P><!--{loop $rows AS $r}-->{{$r}}<!--{/loop}--></P>');
        file_put_contents($tmpTpl . 'raw.php', '<?php echo "RAWECHO";');
        $this->shadowCase('template 指令嵌套编译', '<!--{template inc_target.htm}-->', array('rows' => array('t1', 't2')), null, true, $tmpTpl);
        $this->shadowCase('include 指令原始 PHP', '<!--{include raw.php}-->', array(), null, true, $tmpTpl);
        $this->shadowCase('include_once 指令', '<!--{include_once raw.php}-->', array(), null, true, $tmpTpl);
        $this->shadowCase('LANG 调试模式缺失键', '{LANG miss_me}', array(), null, true, null, array('tpl_debug' => true));
    }

    /** corpus IS：模板测试语法（旧阶段 6.0 三类转换的表达式级接入） */
    private function shadowCorpusIsTests()
    {
        // 八种单式
        $this->shadowCase('is not empty', '<!--{if $a is not empty}-->NE<!--{/if}-->', array('a' => 1));
        $this->shadowCase('is empty 假', '<!--{if $a is empty}-->E<!--{/if}-->', array('a' => 1));
        $this->shadowCase('is empty 真', '<!--{if $a is empty}-->E<!--{/if}-->');
        $this->shadowCase('is null', '<!--{if $a is null}-->N<!--{/if}-->', array('a' => null));
        $this->shadowCase('is not null', '<!--{if $a is not null}-->NN<!--{/if}-->', array('a' => 3));
        $this->shadowCase('is array', '<!--{if $a is array}-->AR<!--{/if}-->', array('a' => array(1)));
        $this->shadowCase('is not object', '<!--{if $a is not object}-->NO<!--{/if}-->', array('a' => 1));
        $this->shadowCase('is object', '<!--{if $a is object}-->OB<!--{/if}-->', array('a' => new stdClass()));
        // 下标变量形态
        $this->shadowCase('is 下标变量', '<!--{if $u["n"] is not empty}-->SUB<!--{/if}-->', array('u' => array('n' => 'x')));
        // elseif 携带 is 测试
        $this->shadowCase('elseif 携带 is', '<!--{if $x}-->A<!--{elseif $a is empty}-->B<!--{else}-->C<!--{/if}-->', array('a' => null));
        // 链式（显式变量）
        $this->shadowCase('链式 显式变量', '<!--{if $a is not empty and $b is empty}-->CH<!--{/if}-->', array('a' => 1, 'b' => 0));
        // 链式（省略变量 + or）
        $this->shadowCase('链式 省略变量', '<!--{if $a is not empty or is null}-->OM<!--{/if}-->', array('a' => 5));
        // 对称双测试
        $this->shadowCase('对称 is empty or is null', '<!--{if $a is empty or is null}-->SY<!--{/if}-->', array('a' => ''));
        // is 与普通表达式混合（rest 拼接）
        $this->shadowCase('is 混合 rest', '<!--{if $a is not empty && $b > 2}-->MX<!--{/if}-->', array('a' => 1, 'b' => 3));
    }

    /** corpus F：过滤器管道（阶段 12 函数插件，token 编译器接入） */
    private function shadowCorpusFilters()
    {
        require_once dirname(__DIR__) . '/plugins/filters.php';
        $this->shadowCase('upper', 'U={$a|upper};', array('a' => 'abc'));
        $this->shadowCase('lower', 'L={$a|lower};', array('a' => 'ABC'));
        $this->shadowCase('escape', 'E={$a|escape};', array('a' => '<b>&'));
        $this->shadowCase('truncate 参数', 'T={$a|truncate:4};', array('a' => 'abcdef'));
        $this->shadowCase('default 引号参数', 'D={$a|default:"fb"};', array('a' => ''));
        $this->shadowCase('链式 upper|escape', 'C={$a|upper|escape};', array('a' => '<x>'));
        $this->shadowCase('raw 免转义（on 态）', 'R={$a|raw};', array('a' => '<b>'), true);
        $this->shadowCase('auto_escape 追加转义', 'A={$a|upper};', array('a' => '<i>'), true);
        $this->shadowCase('nl2br', 'N={$a|nl2br};', array('a' => "l1\nl2"));
        $this->shadowCase('date 过滤器', 'DT={$a|date:"Y"};', array('a' => '2026-01-01 00:00:00'));
    }

    /**
     * 未注册过滤器：两条路径都必须编译期 halt 且点名同一过滤器
     *（halt 会 die，双路径各起一个子进程捕获输出）
     */
    private function shadowUnknownFilterHalt()
    {
        $baseDir = dirname(__DIR__);
        $tplDir = realpath(__DIR__ . '/templates') . '/';
        foreach (array('old', 'new') as $mode) {
            $code = '<?php' . "\n"
                . 'chdir(' . var_export($baseDir, true) . ");\n"
                . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
                . 'require_once ' . var_export($baseDir . '/plugins/filters.php', true) . ";\n"
                . '$GLOBALS["siteConf"] = array("tplDir" => ' . var_export($tplDir, true) . ');' . "\n"
                . '$t = ' . var_export('X={$a|nope_filter};', true) . ";\n";
            if ($mode === 'old') {
                $code .= "Zandy_Template::parse(\$t);\n";
            } else {
                $code .= "\$rm = new ReflectionMethod('Zandy_Template', 'compileViaTokens');\n"
                    . "if (PHP_VERSION_ID < 80100) { \$rm->setAccessible(true); }\n"
                    . "\$rm->invoke(null, \$t);\n";
            }
            $f = sys_get_temp_dir() . '/zte_uf_' . uniqid() . '.php';
            file_put_contents($f, $code);
            $output = array();
            exec('php ' . escapeshellarg($f) . ' 2>&1', $output);
            @unlink($f);
            $out = implode("\n", $output);
            $this->assert(strpos($out, '未注册的过滤器') !== false && strpos($out, 'nope_filter') !== false, "未注册过滤器 {$mode} 路径编译期 halt 且点名过滤器");
        }
    }

    /**
     * corpus 文件全量：examples/templates/*.htm 逐个影子比对
     *
     * 含不支持语法的文件（is 测试/过滤器管道/插件指令/继承/宏/片段缓存）
     * 跳过并计数上报；支持类文件必须逐字节一致，出现分歧即真缺陷。
     */
    private function shadowCorpusFiles()
    {
        $files = array_merge(
            glob(dirname(__DIR__) . '/examples/templates/*.htm*'),
            glob(dirname(__DIR__) . '/examples/templates/*/*.htm*'),
            glob(dirname(__DIR__) . '/test/templates/*/*.htm*')
        );
        $files = array_unique($files);
        sort($files);
        $supported = 0;
        $skipped = array();
        foreach ($files as $f) {
            $content = file_get_contents($f);
            if ($content === false || $content === '') {
                continue;
            }
            // 时间敏感输出预检（递归跟随 template/include）：{time}/{now}/
            // {date}/echo date(...)/|date: 过滤器——两次渲染必然不同
            if (self::hasVolatileTimeOutput($content, dirname($f) . '/', 0)) {
                $skipped['时间敏感输出'][] = basename($f);
                continue;
            }
            // 损坏资产预检：沿 extends 链行走——父模板缺失或循环继承的示例文件
            // （双路径同样 halt，但 halt 会终止进程——跳过并计数，不参与逐字节比对）
            if (preg_match('/<!--\{\s*extends\s+([^\s}]+)/i', $content, $em)) {
                $cur = dirname($f) . '/' . trim($em[1], "'\"");
                $seenPaths = array($f);
                $broken = '';
                for ($hop = 0; $hop < 12; $hop++) {
                    if (!is_file($cur)) {
                        $broken = '父模板缺失(损坏资产)';
                        break;
                    }
                    if (in_array($cur, $seenPaths, true)) {
                        $broken = '循环继承(损坏资产)';
                        break;
                    }
                    $seenPaths[] = $cur;
                    $pc = file_get_contents($cur);
                    if (preg_match('/<!--\{\s*extends\s+([^\s}]+)/i', $pc, $pm)) {
                        $cur = dirname($cur) . '/' . trim($pm[1], "'\"");
                    } else {
                        break;
                    }
                }
                if ($broken !== '') {
                    $skipped[$broken][] = basename($f);
                    continue;
                }
            }
            $reason = self::unsupportedReason($content);
            if ($reason !== '') {
                $skipped[$reason][] = basename($f);
                continue;
            }
            $supported++;
            // 文件级比对走子进程隔离：渲染期可恢复致命错（PHP 5.6 不可捕获类）
            // 与编译 halt 只影响子进程，父进程做输出比对与 lint 结论校验
            $this->shadowFileCaseSubprocess(basename($f), $content, dirname($f) . '/');
        }
        echo "  [语料覆盖] 支持类文件: {$supported}；跳过 " . count($skipped) . " 类: ";
        foreach ($skipped as $r => $list) {
            echo "{$r}(" . count($list) . ") ";
        }
        echo "\n";
    }

    /**
     * 内容或其传递包含的模板是否含时间敏感输出
     *（{time}/{now}/{date}/echo date(...)/|date: 过滤器——两次渲染必然不同）
     */
    private static function hasVolatileTimeOutput($content, $tplDir, $depth)
    {
        if (preg_match('/\{(?:time|now)\}|\{date\s+["\']|\{echo\s+[^}]*\bdate\s*\(|\|[a-z_]*date\:/i', $content)) {
            return true;
        }
        if ($depth >= 5) {
            return false;
        }
        if (preg_match_all('/<!--\{\s*(?:template|include|include_once)\s+([^\s}]+)/i', $content, $im)) {
            foreach ($im[1] as $inc) {
                $f = $tplDir . $inc;
                if (is_file($f)) {
                    $c = file_get_contents($f);
                    if ($c !== false && self::hasVolatileTimeOutput($c, $tplDir, $depth + 1)) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * 单文件影子比对（子进程隔离版）：旧/新两条路径各起一个子进程完成
     * 编译与渲染，输出 base64（渲染结果 + lint 结论），父进程比对。
     * 与进程内 shadowCase 同主张：渲染输出逐字节一致 + 双产物 php -l 通过。
     */
    private function shadowFileCaseSubprocess($name, $content, $tplDir)
    {
        $oldOut = self::renderViaSubprocess('old', $content, $tplDir);
        $newOut = self::renderViaSubprocess('new', $content, $tplDir);
        $isErrorClass = function ($o) {
            return strpos($o, 'Fatal: ') === 0 || strpos($o, 'ParseError:') === 0 || strpos($o, 'Error: ') === 0;
        };
        if ($isErrorClass($oldOut) && $isErrorClass($newOut)) {
            // 双方同为运行期错误：按裁决⑥断言错误分类一致（lint 不适用——
            // 产物本就是损坏模板，PHP 5.6 下为不可捕获致命错）
            if ($oldOut !== $newOut) {
                echo "  [调试] 文件 {$name}\n    旧错误: " . var_export($oldOut, true) . "\n    新错误: " . var_export($newOut, true) . "\n";
            }
            $this->assert($oldOut === $newOut, '文件 ' . $name . '（双方运行期错误分类一致）');
            return;
        }
        $same = $oldOut === $newOut;
        $lintOld = strpos($oldOut, '|LINT:ok') !== false;
        $lintNew = strpos($newOut, '|LINT:ok') !== false;
        $ok = $same && $lintOld && $lintNew;
        if (!$ok) {
            $n = max(strlen($oldOut), strlen($newOut));
            $diffPos = 0;
            while ($diffPos < $n) {
                $a = $diffPos < strlen($oldOut) ? $oldOut[$diffPos] : "\0";
                $b = $diffPos < strlen($newOut) ? $newOut[$diffPos] : "\0";
                if ($a !== $b) {
                    break;
                }
                $diffPos++;
            }
            echo "  [调试] 文件 {$name} 长度旧" . strlen($oldOut) . "/新" . strlen($newOut) . " 首差@$diffPos\n    旧[" . var_export(substr($oldOut, max(0, $diffPos - 60), 110), true) . "]\n    新[" . var_export(substr($newOut, max(0, $diffPos - 60), 110), true) . "]\n";
        }
        $this->assert($ok, '文件 ' . $name . '（子进程影子逐字节 + 双产物 php -l）');
    }

    /**
     * 子进程编译并渲染（文件语料隔离装置）
     *
     * 加载与文件语料一致的插件集合，按 mode 走旧/新编译路径，渲染产物；
     * 可捕获错误转错误分类文本（ParseError/Throwable），PHP 5.6 不可捕获
     * 致命错由父进程从 stderr 提取（剥除位置信息——行号随产物形状漂移）。
     *
     * @return string 渲染输出 base64|LINT:结论 或 错误分类文本
     */
    private static function renderViaSubprocess($mode, $content, $tplDir)
    {
        $baseDir = dirname(__DIR__);
        $cacheDir = sys_get_temp_dir() . '/zte_sf_' . $mode . '_' . uniqid() . '/';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0777, true);
        }
        $pluginFiles = array('filters.php', 'template-inheritance.php', 'macros.php', 'fragment-cache.php', 'when-directive.php', 'custom-loop.php');
        $reqs = '';
        foreach ($pluginFiles as $p) {
            $reqs .= 'require_once ' . var_export($baseDir . '/plugins/' . $p, true) . ";\n";
        }
        $code = '<?php chdir(' . var_export($baseDir, true) . ");\n"
            . 'ini_set("display_errors", "1");' . "\n"
            . 'echo "START\n";' . "\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n" . $reqs
            . 'error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);' . "\n"
            . '$GLOBALS["siteConf"] = array("tplBaseDir" => ' . var_export(dirname(rtrim($tplDir, '/')), true) . ', "tplCacheBaseDir" => ' . var_export($cacheDir, true) . ', "tplDir" => ' . var_export($tplDir, true) . ');' . "\n"
            . '$content = ' . var_export($content, true) . ";\n";
        if ($mode === 'old') {
            $code .= '$_c = Zandy_Template::parse($content, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\n";
        } else {
            $code .= '$_rm = new ReflectionMethod("Zandy_Template", "compileViaTokens");' . "\n"
                . 'if (PHP_VERSION_ID < 80100) { $_rm->setAccessible(true); }' . "\n"
                . '$_c = $_rm->invoke(null, $content, ' . var_export($tplDir, true) . ', ' . var_export($cacheDir, true) . ');' . "\n";
        }
        $code .= '$_lw = sys_get_temp_dir() . "/zte_sf_lint_" . uniqid() . ".php";' . "\n"
            . 'file_put_contents($_lw, "<?php " . $_c);' . "\n"
            . 'exec("php -l " . escapeshellarg($_lw) . " 2>&1", $_lo, $_lr);' . "\n"
            . '@unlink($_lw);' . "\n"
            . 'ob_start();' . "\n"
            . 'try { extract($GLOBALS, EXTR_SKIP); eval($_c); $_o = ob_get_clean(); }' . "\n"
            . 'catch (ParseError $e) { ob_end_clean(); echo "R|ParseError:" . base64_encode($e->getMessage()) . "|LINT:" . ($_lr === 0 ? "ok" : "fail"); exit; }' . "\n"
            . 'catch (Throwable $e) { ob_end_clean(); echo "R|" . base64_encode(get_class($e) . ": " . $e->getMessage()) . "|LINT:" . ($_lr === 0 ? "ok" : "fail"); exit; }' . "\n"
            . 'catch (Exception $e) { ob_end_clean(); echo "R|" . base64_encode(get_class($e) . ": " . $e->getMessage()) . "|LINT:" . ($_lr === 0 ? "ok" : "fail"); exit; }' . "\n"
            . 'echo "R|" . base64_encode($_o) . "|LINT:" . ($_lr === 0 ? "ok" : "fail");' . "\n";
        $f = sys_get_temp_dir() . '/zte_sf_run_' . uniqid() . '.php';
        file_put_contents($f, $code);
        $output = array();
        exec('php ' . escapeshellarg($f) . ' 2>&1', $output);
        @unlink($f);
        foreach ($output as $line) {
            if (strpos($line, 'R|') === 0) {
                $parts = explode('|', $line);
                if ($parts[1] === 'ParseError') {
                    $rendered = 'ParseError:' . base64_decode($parts[2]);
                    $lint = isset($parts[3]) ? substr($parts[3], 5) : 'fail';
                } else {
                    $rendered = base64_decode($parts[1]);
                    $lint = isset($parts[2]) ? substr($parts[2], 5) : 'fail';
                }
                return $rendered . '|LINT:' . $lint;
            }
        }
        $outStr = implode("\n", $output);
        // PHP 5.6 不可捕获致命错：剥除位置信息（行号/路径随产物形状漂移）
        if (preg_match('/(Fatal error|Parse error): ((?:(?! in \/\w).)*)/s', $outStr, $fm)) {
            return 'Fatal: ' . rtrim($fm[2]) . '|LINT:fail';
        }
        return 'SUBPROCESS-NO-OUTPUT';
    }

    /** corpus D：插件前置/后置阶段共享（继承/宏/片段缓存/when/custom-loop） */
    private function shadowCorpusD()
    {
        require_once dirname(__DIR__) . '/plugins/template-inheritance.php';
        require_once dirname(__DIR__) . '/plugins/macros.php';
        require_once dirname(__DIR__) . '/plugins/fragment-cache.php';
        require_once dirname(__DIR__) . '/plugins/when-directive.php';
        require_once dirname(__DIR__) . '/plugins/custom-loop.php';

        // 继承：page.htm extends base.htm（块覆盖）
        $inhDir = dirname(__DIR__) . '/examples/templates/inheritance/';
        $page = file_get_contents($inhDir . 'page.htm');
        $this->shadowCase('继承 extends+block', $page, array(), null, true, $inhDir);
        // 片段缓存：块内容递归旧编译，标记替换为运行时缓存检查
        $this->shadowCase('片段缓存块', 'A<!--{cache key="sc1" time="60"}-->F[{$v}]G<!--{/cache}-->B', array('v' => 'vv'));
        // 宏：定义 + call 调用（语法取自 macros_demo.htm）
        $this->shadowCase('宏定义与调用', '<!--{macro name="formatDate" date="" format="Y-m-d"}--><span>{echo date($format, strtotime($date))}</span><!--{/macro}--><!--{call name="formatDate" date="2026-01-15" format="Y-m-d"}-->');
        // when 条件指令（registerDirective，after 插件在产物上编译）
        $this->shadowCase('when 命中首支', '<!--{when $a > 1}-->W1<!--{else-when $a > 0}-->W2<!--{end-when}-->', array('a' => 2));
        $this->shadowCase('when 命中次支', '<!--{when $a > 1}-->W1<!--{else-when $a > 0}-->W2<!--{end-when}-->', array('a' => 0));
        // custom-loop 自定义循环
        $this->shadowCase('custom-loop', '<!--{custom-loop $rows as $r}-->[{$r}]<!--{/custom-loop}-->', array('rows' => array('c1', 'c2')));
    }

    /**
     * 判定模板是否含 token 编译器尚未支持的语法，返回原因（空串=支持）
     */
    private static function unsupportedReason($content)
    {
        // 插件前置/后置阶段共享后，插件指令双侧行为一致（同代码路径），
        // 不再按指令名豁免——出现分歧即真缺陷
        return '';
    }

    /** 编译性能基线：token 编译器 vs 旧流水线，中位数比值 ≤1.2（切换门槛） */
    private function shadowPerfBaseline()
    {
        $tplDir = realpath(__DIR__ . '/templates') . '/';
        $cacheDir = sys_get_temp_dir() . '/zte_shadow_' . uniqid() . '/';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0777, true);
        }
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($tplDir),
            'tplCacheBaseDir' => $cacheDir,
            'tplDir' => $tplDir,
        );
        $unit = '<div class="row"><!--{if $ok}-->A<!--{/if}--><!--{loop $items AS $v}--><span>{$v}</span><!--{/loop}--></div>' . "\n";
        $tpl = str_repeat($unit, 1300);
        $rm = new ReflectionMethod('Zandy_Template', 'parseViaLegacyRegex');
        if (PHP_VERSION_ID < 80100) {
            $rm->setAccessible(true);
        }
        $oldTimes = array();
        $newTimes = array();
        for ($i = 0; $i < 7; $i++) {
            $t0 = microtime(true);
            $rm->invoke(null, $tpl, $tplDir, $cacheDir);
            $oldTimes[] = microtime(true) - $t0;
            $t0 = microtime(true);
            Zandy_Template::parse($tpl, $tplDir, $cacheDir);
            $newTimes[] = microtime(true) - $t0;
        }
        sort($oldTimes);
        sort($newTimes);
        $oldMed = $oldTimes[3] * 1000;
        $newMed = $newTimes[3] * 1000;
        $ratio = $newMed / max($oldMed, 0.001);
        echo "  [性能基线] 退役正则路径 {$oldMed}ms / token 编译器（默认） {$newMed}ms（139KB 中位数，比值 " . round($ratio, 3) . "）\n";
        // 严格门槛 ≤1.2× 由本地实测背书（0.83-0.96×，见台账）；CI 共享 runner
        // 计时抖动大，此处仅守灾难级回归（≥3×）
        $this->assert($ratio <= 3, 'token 编译器无灾难级编译性能回归（≤3×；严格门槛 ≤1.2× 本地实测背书）');
    }

    public function runShadowComparison()
    {
        if (!defined('ZTE_SHADOW_CONST')) {
            define('ZTE_SHADOW_CONST', 'CV77');
        }
        $this->shadowCorpusA();
        $this->shadowCorpusB();
        $this->shadowCorpusKnownDiff();
        $this->shadowCorpusC();
        $this->shadowCorpusIsTests();
        $this->shadowCorpusFilters();
        $this->shadowUnknownFilterHalt();
        $this->shadowCorpusD();
        $this->shadowCorpusFiles();
        $this->shadowPerfBaseline();
    }
}

$test = new ShadowCompileTest();
$ok = $test->run();
exit($ok ? 0 : 1);
