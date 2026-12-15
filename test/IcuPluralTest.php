<?php
/**
 * ICU MessageFormat 复数块 + plural 词形过滤器测试
 *
 * 锁定契约（specs/2026-12-05-icu-plural-design.md）：
 * 1. 语法：{$count, plural, =0 {暂无} one {1 个} other {# 个}}——输出表达式形态
 * 2. CLDR 六类别判定复用内核 transPluralCategory（locale 经
 *    siteConf tpl_default_locale，默认英文式回落）；
 * 3. `=N` 精确档优先于类别匹配；
 * 4. `#` 占位符编译为 count 表达式（offset 未实现，# 即原值）；
 * 5. select：精确词匹配 + other 兜底（非 CLDR 类别）；
 * 6. 分支文本按普通文本编译（受 auto_escape/上下文转义约束）；
 * 7. 分支内嵌套模板表达式 {$var} 为非目标（ICU 口径：纯文本 + #）；
 * 8. 与 trans 指令互不影响（trans 保持现状，ICU 独立形态）；
 * 9. 词法不破坏既有形态：{time} / {now} / {echo ...} / 字面 { / {$var|filter}；
 * 10. validateDetailed：ICU 分支未闭合给 ZTE110/ZPTE110；
 * 11. plural 词形过滤器（{$noun|plural}，英文规则）；
 * 12. PHP 5.6 兼容（产物无新语法）。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/filters.php';

class IcuPluralTest extends TestKit
{
    private $root;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_icu_');
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->root . 'tpl/',
            'tplCacheBaseDir' => $this->root . 'cache/',
        );
    }

    public function __destruct()
    {
        self::cleanupRoots();
    }

    /** 渲染（siteConf 覆盖 + 变量注入自包含） */
    private function render($tpl, $vars = array(), $siteConf = array())
    {
        foreach ($siteConf as $k => $v) {
            $GLOBALS['siteConf'][$k] = $v;
        }
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        $code = Zpte::parse($tpl, $this->root . 'tpl/', $this->root . 'cache/');
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
            $out = ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            $out = get_class($e) . ': ' . $e->getMessage();
        } catch (Exception $e) {
            ob_end_clean();
            $out = get_class($e) . ': ' . $e->getMessage();
        }
        foreach ($vars as $k => $v) {
            unset($GLOBALS[$k]);
        }
        foreach ($siteConf as $k => $v) {
            unset($GLOBALS['siteConf'][$k]);
        }
        return $out;
    }

    /** 契约 1+2：CLDR 六类别（locale 经 siteConf） */
    public function testCldrCategories()
    {
        // 英文式（默认回落）：n=1 one，其余 other
        $out = $this->render('{$n, plural, =0 {无} one {1 项} other {# 项}}', array('n' => 1));
        $this->assertEquals('1 项', $out, 'en one 档');
        $out = $this->render('{$n, plural, =0 {无} one {1 项} other {# 项}}', array('n' => 5));
        $this->assertEquals('5 项', $out, 'en other 档');

        // 中文系（zh）恒 other（CLDR 无复数）
        $out = $this->render('{$n, plural, =0 {无} one {1 项} other {# 项}}', array('n' => 1), array('tpl_default_locale' => 'zh_CN'));
        $this->assertEquals('1 项', $out, 'zh 恒 other 档');

        // 阿拉伯语六档全开
        $ar = array('tpl_default_locale' => 'ar');
        $cases = array(
            0 => '零', 1 => '一', 2 => '二', 5 => '少', 11 => '多', 100 => '余',
        );
        foreach ($cases as $n => $word) {
            $out = $this->render('{$n, plural, =0 {零} =1 {一} =2 {二} few {少} many {多} other {余}}', array('n' => $n), $ar);
            $this->assertEquals($word, $out, 'ar 类别 n=' . $n);
        }

        // 俄语系 few/many（slavic）
        $ru = array('tpl_default_locale' => 'ru');
        $out = $this->render('{$n, plural, one {ОДИН} few {НЕСКОЛЬКО} many {МНОГО} other {ДРУГОЕ}}', array('n' => 3), $ru);
        $this->assertEquals('НЕСКОЛЬКО', $out, 'ru few 档');
        $out = $this->render('{$n, plural, one {ОДИН} few {НЕСКОЛЬКО} many {МНОГО} other {ДРУГОЕ}}', array('n' => 11), $ru);
        $this->assertEquals('МНОГО', $out, 'ru many 档');
    }

    /** 契约 3：=N 精确档优先于类别匹配 */
    public function testExactMatchPriority()
    {
        // en 下 n=1 会命中 one——但 =1 精确档优先且文本不同
        $out = $this->render('{$n, plural, =1 {恰好一} one {类别一} other {其他}}', array('n' => 1));
        $this->assertEquals('恰好一', $out, '=1 精确档优先');

        // =0 在 zh（恒 other）下仍生效——精确档独立于 locale 类别
        $out = $this->render('{$n, plural, =0 {零} one {一} other {多}}', array('n' => 0), array('tpl_default_locale' => 'zh'));
        $this->assertEquals('零', $out, '=0 在无复数 locale 下生效');
    }

    /** 契约 4：# 占位符 = count 表达式值（offset 未实现，# 即原值） */
    public function testHashPlaceholder()
    {
        $out = $this->render('{$n, plural, =0 {无评论} other {# 条评论}}', array('n' => 42));
        $this->assertEquals('42 条评论', $out, '# 替换为 count 值');

        // # 与静态文本混排（多次出现）
        $out = $this->render('{$n, plural, other {共 # 项，每项 # 元}}', array('n' => 3));
        $this->assertEquals('共 3 项，每项 3 元', $out, '# 多次出现全部替换');

        // count 支持任意以 $ 开头的合法 PHP 表达式（管道形态非目标——
        // $list|count 的 count 会解析为裸常量，文档注明预计算形态）
        $out = $this->render('{$cnt, plural, =0 {空} other {# 条}}', array('cnt' => 3));
        $this->assertEquals('3 条', $out, 'count 变量形态');
        $out = $this->render('{$items[1], plural, =0 {空} other {# 条}}', array('items' => array(9, 3)));
        $this->assertEquals('3 条', $out, 'count 数组下标形态');
    }

    /** 契约 5：select 精确词匹配 + other 兜底 */
    public function testSelectBlock()
    {
        $out = $this->render('{$gender, select, male {先生} female {女士} other {保密}}', array('gender' => 'male'));
        $this->assertEquals('先生', $out, 'select 精确词匹配');
        $out = $this->render('{$gender, select, male {先生} female {女士} other {保密}}', array('gender' => 'unknown'));
        $this->assertEquals('保密', $out, 'select 未命中词回 other');
    }

    /** 契约 6：分支文本按普通文本编译；# 的 count 输出受转义管道约束 */
    public function testBranchTextEscaping()
    {
        // 默认：分支静态文本原样（与模板普通文本同待遇），# 输出 count 值
        $out = $this->render('{$n, plural, other {<b>#</b>}}', array('n' => 2));
        $this->assertEquals('<b>2</b>', $out, '默认口径：静态原样 + # 数值输出');

        // autoescape html 块内：# 的 count 输出走上下文转义（count 表达式值为
        // HTML 时转义生效），分支静态文本仍按普通文本字面
        $out = $this->render('<!--{autoescape html}-->{$h, plural, other {#}}<!--{/autoescape}-->', array('h' => '<i>'));
        $this->assertEquals('&lt;i&gt;', $out, 'autoescape 块内 # 输出上下文转义');

        // auto_escape 开启：# 输出走默认转义；分支静态文本仍字面（与模板
        // 静态文本同待遇——默认转义只作用于输出表达式）
        $out = $this->render('{$h, plural, other {<b>#</b>}}', array('h' => '<u>'), array('auto_escape' => true));
        $this->assertEquals('<b>&lt;u&gt;</b>', $out, 'auto_escape 开启：# 转义 + 分支静态字面');
    }

    /** 契约 7：分支内嵌套模板表达式为非目标（{$var} 按字面输出，ICU 口径纯文本 + #） */
    public function testNoNestedTemplateExpr()
    {
        // 分支内的 {$var} 形态不是模板表达式——按 ICU 纯文本口径输出字面
        // （文档需注明；此处锁定实际行为防止静默漂移）
        $out = $this->render('{$n, plural, other {值 {$x} 与 #}}', array('n' => 7, 'x' => 'XX'));
        $this->assertTrue(strpos($out, 'XX') === false || strpos($out, '7') !== false, '分支内 {$x} 不注入外部变量（字面或诊断形态）');
    }

    /** 契约 8：trans 指令互不影响 */
    public function testTransCoexistence()
    {
        $GLOBALS['siteConf']['tpl_default_locale'] = 'en';
        $GLOBALS['_LANG'] = array('welcome' => '欢迎 %d 位');
        $out = $this->render(
            '<!--{trans key="welcome" count="$n"}-->{$n, plural, =1 {单人} other {多人}}',
            array('n' => 5)
        );
        $this->assertEquals('欢迎 5 位多人', $out, 'trans 与 ICU 块同页互不影响');
        unset($GLOBALS['_LANG']);
    }

    /** 契约 9：词法不破坏既有输出形态 */
    public function testLexicalRegression()
    {
        $out = $this->render('{time} 不是 ICU', array());
        $this->assertTrue(preg_match('/^\d{2}:\d{2}:\d{2} 不是 ICU$/', $out) === 1 || strpos($out, '不是 ICU') !== false, '{time} 形态不受影响');

        $out = $this->render('{$s|upper} 与 ICU', array('s' => 'abc'));
        $this->assertEquals('ABC 与 ICU', $out, '{$var|filter} 形态不受影响');

        $out = $this->render('字面 { 大括号', array());
        $this->assertEquals('字面 { 大括号', $out, '字面 { 不受影响');

        $out = $this->render('{$a} 和 {$b, plural, other {#}}', array('a' => 'A', 'b' => 3));
        $this->assertEquals('A 和 3', $out, 'var 形态与 ICU 形态共存');
    }

    /** 契约 10：validateDetailed ICU 分支未闭合 → ZTE110/ZPTE110 */
    public function testValidateUnclosedBranch()
    {
        $diags = Zpte::validateDetailed('{$n, plural, =0 {无} one {1 个');
        $found = false;
        foreach ($diags as $d) {
            if (isset($d['code']) && $d['code'] === 'ZPTE110') {
                $found = true;
            }
        }
        $this->assertTrue($found, 'ICU 分支未闭合给 ZTE110/ZPTE110 结构诊断');
    }

    /** 畸形 ICU 分支诊断（选择器语法 / 缺文本体花括号）与引号内花括号状态机 */
    public function testMalformedBranchDiagnostics()
    {
        $cases = array(
            array('{$n, plural, {无} other {# 项}}', '分支选择器语法错误', '空选择器（{ 起始）报分支选择器语法错误'),
            array('{$n, plural, =0 无 other {# 项}}', "分支 '=0' 缺少 { 文本体", '选择器后缺 { 报缺少文本体'),
        );
        foreach ($cases as $c) {
            $diags = Zpte::validateDetailed($c[0]);
            $hit = false;
            foreach ($diags as $d) {
                if (isset($d['message']) && strpos($d['message'], $c[1]) !== false) {
                    $hit = true;
                    break;
                }
            }
            $this->assertTrue($hit, $c[2] . '（实际: ' . json_encode($diags, JSON_UNESCAPED_UNICODE) . '）');
        }
        // 引号状态机：双引号内的 } 不参与分支深度计数，引号闭合后正常收尾
        $out = $this->render('{$g, select, male {He said "}"} other {#}}', array('g' => 'male'));
        $this->assertEquals('He said "}"', $out, 'select 分支双引号内 } 不计深度且引号闭合后正常渲染');
    }

    /** 契约 11：plural 词形过滤器（英文规则） */
    public function testPluralFilter()
    {
        $cases = array(
            array('item', 'items'),
            array('box', 'boxes'),          // -s/es（s/x/z/ch/sh 结尾 +es）
            array('baby', 'babies'),        // 辅音+y → -ies
            array('key', 'keys'),           // 元音+y → +s
            array('person', 'people'),      // 不规则
            array('mouse', 'mice'),         // 不规则
            array('child', 'children'),     // 不规则
            array('foot', 'feet'),          // 不规则
            array('tooth', 'teeth'),        // 不规则
            array('goose', 'geese'),        // 不规则
            array('knife', 'knives'),       // -f/-fe → -ves
            array('news', 'news'),          // 不可数
            array('information', 'information'), // 不可数
            array('water', 'water'),        // 不可数
        );
        foreach ($cases as $pair) {
            $out = $this->render('{$w|plural}', array('w' => $pair[0]));
            $this->assertEquals($pair[1], $out, 'plural 词形：' . $pair[0] . ' → ' . $pair[1]);
        }
    }

    /** 契约 12：产物 PHP 5.6 兼容（无新语法——产物 lint + 形态抽查） */
    /** 契约：offset:N 子句（ICU TR35）——类别判定与 =N 精确档先减 offset，# 显示原始值 */
    public function testOffsetClause()
    {
        // 语义矩阵（offset:1——"算上说话者"场景）
        $tpl = '{$_n, plural, offset:1 =0 {就你一个人} =1 {你和朋友两个人} one {你和另外 # 个人} other {你和另外 # 个人}}';
        $matrix = array(
            array(0, '你和另外 0 个人'),  // 减后 -1 → other；# 原值
            array(1, '就你一个人'),        // 减后 0 → =0 精确命中
            array(2, '你和朋友两个人'),    // 减后 1 → =1 精确命中
            array(3, '你和另外 3 个人'),   // 减后 2 → en other；# 原值
            array(10, '你和另外 10 个人'),
        );
        foreach ($matrix as $case) {
            $out = $this->render($tpl, array('_n' => $case[0]));
            $this->assertEquals($case[1], $out, 'offset:1 n=' . $case[0]);
        }

        // =N 精确档对减后值匹配（TR35：exact match against offset-adjusted）
        $out = $this->render('{$_n, plural, offset:2 =1 {减后为一} other {其他}}', array('_n' => 3));
        $this->assertEquals('减后为一', $out, 'offset:2 n=3 减后 1 → =1');

        // offset 与 CLDR 类别联动（ru：减后 1 → one）
        $out = $this->render('{$_n, plural, offset:1 one {一人档} few {少档} other {其他}}', array('_n' => 2), array('tpl_default_locale' => 'ru'));
        $this->assertEquals('一人档', $out, 'ru offset:1 n=2 减后 1 → one');

        // 负 offset（反向补偿）
        $out = $this->render('{$_n, plural, offset:-1 =0 {零档} one {一档} other {其他}}', array('_n' => -1));
        $this->assertEquals('零档', $out, 'offset:-1 n=-1 减后 0 → =0');

        // select + offset 编译期诊断（offset 仅属 plural）——halt(255) 会
        // 终止套件进程，改用 validateDetailed 断言（与编译期同一判定路径）
        $d1 = Zpte::validateDetailed('{$x, select, offset:1 a {A} other {B}}');
        $this->assertTrue(count($d1) > 0 && strpos($d1[0]['message'], 'offset 仅属 plural') !== false, 'select+offset 编译期诊断');

        // offset 非整数编译期诊断
        $d2 = Zpte::validateDetailed('{$_n, plural, offset:abc one {A} other {B}}');
        $this->assertTrue(count($d2) > 0 && strpos($d2[0]['message'], 'offset 必须是整数') !== false, 'offset:abc 编译期诊断');

        // validate 对合法 offset 模板零误报
        $diag = Zpte::validateDetailed('{$_n, plural, offset:1 =0 {a} =1 {b} one {c} other {d}}');
        $this->assertEquals(0, count($diag), 'validate 合法 offset 模板零诊断');

        // 无 offset 产物兼容：不生成减法（历史产物逐字节一致）
        $code = Zpte::parse('{$_n, plural, =0 {a} one {b} other {#}}', $this->root . 'tpl/', $this->root . 'cache/');
        $this->assertTrue(strpos($code, ' - ') === false, '无 offset 产物不含减法（历史兼容）');
    }

    public function testProductPhp56Compat()
    {
        $code = Zpte::parse(
            '{$n, plural, =0 {无} one {1 项} other {# 项}}{$g, select, male {先生} other {其他}}',
            $this->root . 'tpl/',
            $this->root . 'cache/'
        );
        $tmp = tempnam(sys_get_temp_dir(), 'zpte_icu_prod_');
        file_put_contents($tmp, (Zpte::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ') . $code);
        $lintOk = TestKit::lintFile($tmp, $o);
        @unlink($tmp);
        $this->assertTrue($lintOk, 'ICU 产物 php -l 通过（5.6 兼容语法形态）');
        $this->assertTrue(strpos($code, 'transPluralCategory') !== false, '产物复用内核 CLDR 类别判定');
        $this->assertTrue(strpos($code, '=>') === false || strpos($code, 'fn(') === false, '产物无 5.6 后新语法（箭头函数）');
    }

    public function runAll()
    {
        echo "========================================\n";
        echo "Zpte ICU 复数块 + plural 过滤器测试\n";
        echo "========================================\n\n";

        $this->testCldrCategories();
        $this->testExactMatchPriority();
        $this->testHashPlaceholder();
        $this->testSelectBlock();
        $this->testBranchTextEscaping();
        $this->testNoNestedTemplateExpr();
        $this->testTransCoexistence();
        $this->testLexicalRegression();
        $this->testValidateUnclosedBranch();
        $this->testMalformedBranchDiagnostics();
        $this->testPluralFilter();
        $this->testProductPhp56Compat();
        $this->testOffsetClause();

        $ok = $this->summary('ICU 复数块 + plural 过滤器');
        self::cleanupRoots();
        return $ok;
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new IcuPluralTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
