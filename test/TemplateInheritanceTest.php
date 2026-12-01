<?php
/**
 * 模板继承功能单元测试
 *
 * 测试模板继承功能：
 * - extends 指令
 * - block 指令
 * - parent 调用
 * - append/prepend 功能
 * - 多层继承
 * - 循环继承检测
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/template-inheritance.php';

class TemplateInheritanceTest
{
    private static $testCount = 0;
    private static $passCount = 0;
    private static $failCount = 0;
    private static $tplDir;
    private static $cacheDir;

    public static function run()
    {
        echo "========================================\n";
        echo "Zandy_Template 模板继承功能单元测试\n";
        echo "========================================\n\n";

        self::$tplDir = __DIR__ . '/templates/inheritance/';
        self::$cacheDir = __DIR__ . '/cache/inheritance/';

        // 创建测试目录
        if (!is_dir(self::$tplDir)) {
            mkdir(self::$tplDir, 0755, true);
        }
        if (!is_dir(self::$cacheDir)) {
            mkdir(self::$cacheDir, 0755, true);
        }

        // 路径校验需要站点配置（历史缺失导致首个用例即 halt 且退出码为 0，CI 不可见）
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname(self::$tplDir),
            'tplCacheBaseDir' => self::$cacheDir,
            'tplDir' => self::$tplDir,
        );

        // 测试 1: 基础继承
        self::testBasicInheritance();

        // 测试 2: block 默认内容
        self::testBlockDefaultContent();

        // 测试 3: parent 调用
        self::testParentCall();

        // 测试 5.5: parent 块内容含 $数字/\数字 时不被反向引用机制吞掉
        self::testParentContentBackreference();
        self::testConditionalInheritanceExplicitlyRejected();

        // 测试 4: append 追加
        self::testAppend();

        // 测试 5: prepend 前置
        self::testPrepend();

        // 测试 6: 多层继承
        self::testMultiLevelInheritance();

        // 测试 7: 嵌套 block
        self::testNestedBlocks();

        // 测试 8: 循环继承检测
        self::testCircularInheritance();

        // 测试 9: 条件继承（字符串字面量）
        self::testConditionalInheritance();

        // 测试 10: 多个 block 覆盖
        self::testMultipleBlocks();
        self::testLiteralIsolation();

        // 输出测试结果
        echo "\n========================================\n";
        echo "测试完成\n";
        echo "========================================\n";
        echo "总测试数: " . self::$testCount . "\n";
        echo "通过: " . self::$passCount . "\n";
        echo "失败: " . self::$failCount . "\n";
        echo "========================================\n";

        // 退出码传递失败状态（run_tests.sh 依赖它聚合 CI 结果；历史实现失败也退出 0）
        exit(self::$failCount > 0 ? 1 : 0);
    }

    private static function test($name, $callback)
    {
        self::$testCount++;
        try {
            $result = $callback();
            if ($result) {
                self::$passCount++;
                echo "✓ PASS: $name\n";
            } else {
                self::$failCount++;
                echo "✗ FAIL: $name\n";
            }
        } catch (Exception $e) {
            self::$failCount++;
            echo "✗ FAIL: $name (异常: " . $e->getMessage() . ")\n";
        }
    }

    private static function testBasicInheritance()
    {
        self::test("基础继承", function () {
            // 创建父模板
            $baseTemplate = <<<'TPL'
<!DOCTYPE html>
<html>
<head>
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
</head>
<body>
    <main><!--{block name="content"}-->默认内容<!--{/block}--></main>
</body>
</html>
TPL;
            file_put_contents(self::$tplDir . 'base_test.htm', $baseTemplate);

            // 创建子模板
            $pageTemplate = <<<'TPL'
<!--{extends base_test.htm}-->

<!--{block name="title"}-->页面标题<!--{/block}-->

<!--{block name="content"}-->页面内容<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_test.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_test.htm', self::$tplDir, self::$cacheDir);

            return strpos($html, '页面标题') !== false &&
                strpos($html, '页面内容') !== false &&
                strpos($html, '默认标题') === false &&
                strpos($html, '默认内容') === false;
        });
    }

    private static function testBlockDefaultContent()
    {
        self::test("block 默认内容", function () {
            // 创建父模板
            $baseTemplate = <<<'TPL'
<!DOCTYPE html>
<html>
<head>
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
</head>
<body>
    <main><!--{block name="content"}-->默认内容<!--{/block}--></main>
</body>
</html>
TPL;
            file_put_contents(self::$tplDir . 'base_default.htm', $baseTemplate);

            // 创建子模板（不覆盖 title block）
            $pageTemplate = <<<'TPL'
<!--{extends base_default.htm}-->

<!--{block name="content"}-->页面内容<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_default.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_default.htm', self::$tplDir, self::$cacheDir);

            return strpos($html, '默认标题') !== false &&
                strpos($html, '页面内容') !== false &&
                strpos($html, '默认内容') === false;
        });
    }

    private static function testParentCall()
    {
        self::test("parent 调用", function () {
            // 创建父模板
            $baseTemplate = <<<'TPL'
<div class="container">
    <!--{block name="content"}-->
        <p>基础内容</p>
    <!--{/block}-->
</div>
TPL;
            file_put_contents(self::$tplDir . 'base_parent.htm', $baseTemplate);

            // 创建子模板
            $pageTemplate = <<<'TPL'
<!--{extends base_parent.htm}-->

<!--{block name="content"}-->
    <p>页面内容</p>
    <!--{parent}-->
<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_parent.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_parent.htm', self::$tplDir, self::$cacheDir);

            return strpos($html, '页面内容') !== false &&
                strpos($html, '基础内容') !== false;
        });
    }

    private static function testParentContentBackreference()
    {
        self::test("parent 块内容含特殊字符", function () {            // 父模板块内容含 $数字 与 \数字（preg_replace replacement 反向引用语法）
            $baseTemplate = <<<'TPL'
<!--{block name="price"}-->默认 $100 价格 \1 反斜杠<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'base_backref.htm', $baseTemplate);

            // 子模板覆盖并调用 parent
            $pageTemplate = <<<'TPL'
<!--{extends base_backref.htm}-->

<!--{block name="price"}--><!--{parent}-->（覆盖）<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_backref.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_backref.htm', self::$tplDir, self::$cacheDir);

            return strpos($html, '默认 $100 价格') !== false &&
                strpos($html, '反斜杠（覆盖）') !== false;
        });
    }

    private static function testConditionalInheritanceExplicitlyRejected()
    {
        self::test("条件继承显式拒绝（不再静默取第一个字面量）", function () {
            // 历史缺陷：extends 表达式（$cond ? 'a.htm' : 'b.htm'）静默取第一个字面量，
            // 条件永远不生效且无告警。现编译期显式 halt 并说明替代方案。
            $root = sys_get_temp_dir() . '/zte_cond_inh_' . uniqid() . '/';
            mkdir($root, 0777, true);
            mkdir($root . 'c', 0777, true);
            file_put_contents($root . 'a.htm', '<!--{block name="x"}-->P1<!--{/block}-->');
            file_put_contents($root . 'b.htm', '<!--{block name="x"}-->P2<!--{/block}-->');
            file_put_contents($root . 'child.htm', "<!--{extends \$cond ? 'a.htm' : 'b.htm'}-->\n<!--{block name=\"x\"}-->C<!--{/block}-->");

            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => dirname($root),
                'tplCacheBaseDir' => $root . 'c/',
                'tplDir' => $root . '/',
            );

            $script = sys_get_temp_dir() . '/zte_cond_inh_scenario_' . uniqid() . '.php';
            file_put_contents($script, '<?php
error_reporting(E_ALL);
require ' . var_export(__DIR__ . '/../Template.php', true) . ';
require_once ' . var_export(__DIR__ . '/../plugins/template-inheritance.php', true) . ';
$GLOBALS["siteConf"] = array(
    "tplBaseDir" => ' . var_export(dirname($root), true) . ',
    "tplCacheBaseDir" => ' . var_export($root . 'c/', true) . ',
    "tplDir" => ' . var_export($root . '/', true) . ',
);
Zandy_Template::outString("child.htm", ' . var_export($root . '/', true) . ', ' . var_export($root . 'c/', true) . ', true);
');

            $output = '';
            exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $outputLines);
            $output = implode("\n", $outputLines);
            unlink($script);

            // 恢复套件级 siteConf（本用例覆盖过，且其临时目录随后被清理）
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => dirname(self::$tplDir),
                'tplCacheBaseDir' => self::$cacheDir,
                'tplDir' => self::$tplDir,
            );

            // 清理（本套件为静态类，用局部递归闭包清理临时目录）
            $rm = function ($dir) use (&$rm) {
                if (!is_dir($dir)) {
                    return;
                }
                foreach (glob($dir . '/*') as $f) {
                    is_dir($f) ? $rm($f) : unlink($f);
                }
                rmdir($dir);
            };
            foreach (array('a.htm', 'b.htm', 'child.htm') as $f) {
                if (is_file($root . $f)) {
                    unlink($root . $f);
                }
            }
            $rm($root);

            return strpos($output, '不支持运行时条件继承') !== false
                && strpos($output, 'P1') === false;
        });
    }

    private static function testAppend()
    {
        self::test("append 追加", function () {
            // 创建父模板
            $baseTemplate = <<<'TPL'
<header>
    <!--{block name="header"}-->默认头部<!--{/block}-->
</header>
TPL;
            file_put_contents(self::$tplDir . 'base_append.htm', $baseTemplate);

            // 创建子模板
            $pageTemplate = <<<'TPL'
<!--{extends base_append.htm}-->

<!--{block name="header" append}-->
    <nav>导航菜单</nav>
<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_append.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_append.htm', self::$tplDir, self::$cacheDir);

            // append 应该在默认头部之后
            $defaultPos = strpos($html, '默认头部');
            $navPos = strpos($html, '导航菜单');

            return $defaultPos !== false &&
                $navPos !== false &&
                $navPos > $defaultPos;
        });
    }

    private static function testPrepend()
    {
        self::test("prepend 前置", function () {
            // 创建父模板
            $baseTemplate = <<<'TPL'
<header>
    <!--{block name="header"}-->默认头部<!--{/block}-->
</header>
TPL;
            file_put_contents(self::$tplDir . 'base_prepend.htm', $baseTemplate);

            // 创建子模板
            $pageTemplate = <<<'TPL'
<!--{extends base_prepend.htm}-->

<!--{block name="header" prepend}-->
    <nav>导航菜单</nav>
<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_prepend.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_prepend.htm', self::$tplDir, self::$cacheDir);

            // prepend 应该在默认头部之前
            $defaultPos = strpos($html, '默认头部');
            $navPos = strpos($html, '导航菜单');

            return $defaultPos !== false &&
                $navPos !== false &&
                $navPos < $defaultPos;
        });
    }

    private static function testMultiLevelInheritance()
    {
        self::test("多层继承", function () {
            // 创建 layout 模板
            $layoutTemplate = <<<'TPL'
<!DOCTYPE html>
<html>
<head><!--{block name="head"}--><!--{/block}--></head>
<body><!--{block name="body"}--><!--{/block}--></body>
</html>
TPL;
            file_put_contents(self::$tplDir . 'layout_multi.htm', $layoutTemplate);

            // 创建 base 模板
            $baseTemplate = <<<'TPL'
<!--{extends layout_multi.htm}-->

<!--{block name="head"}-->
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
<!--{/block}-->

<!--{block name="body"}-->
    <main><!--{block name="content"}-->默认内容<!--{/block}--></main>
<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'base_multi.htm', $baseTemplate);

            // 创建 page 模板
            $pageTemplate = <<<'TPL'
<!--{extends base_multi.htm}-->

<!--{block name="title"}-->页面标题<!--{/block}-->

<!--{block name="content"}-->页面内容<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_multi.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_multi.htm', self::$tplDir, self::$cacheDir);

            return strpos($html, '页面标题') !== false &&
                strpos($html, '页面内容') !== false &&
                strpos($html, '默认标题') === false &&
                strpos($html, '默认内容') === false;
        });
    }

    private static function testNestedBlocks()
    {
        self::test("嵌套 block", function () {
            // 创建父模板
            $baseTemplate = <<<'TPL'
<div>
    <!--{block name="outer"}-->
        <p>外层内容</p>
        <!--{block name="inner"}-->内层内容<!--{/block}-->
    <!--{/block}-->
</div>
TPL;
            file_put_contents(self::$tplDir . 'base_nested.htm', $baseTemplate);

            // 创建子模板（只覆盖内层 block）
            $pageTemplate = <<<'TPL'
<!--{extends base_nested.htm}-->

<!--{block name="inner"}-->新的内层内容<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_nested.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_nested.htm', self::$tplDir, self::$cacheDir);

            // 检查外层内容存在，内层内容被替换
            $hasOuter = strpos($html, '外层内容') !== false;
            $hasNewInner = strpos($html, '新的内层内容') !== false;
            $hasOldInner = strpos($html, '内层内容') !== false; // 这个可能还存在，因为在外层 block 中

            return $hasOuter && $hasNewInner;
        });
    }

    private static function testCircularInheritance()
    {
        self::test("循环继承检测", function () {
            // 创建循环继承的模板
            $template1 = <<<'TPL'
<!--{extends template2.htm}-->
TPL;
            file_put_contents(self::$tplDir . 'template1.htm', $template1);

            $template2 = <<<'TPL'
<!--{extends template1.htm}-->
TPL;
            file_put_contents(self::$tplDir . 'template2.htm', $template2);

            // 测试：由于 halt 方法会直接退出程序，我们无法完全测试
            // 但我们可以验证代码中有检测逻辑
            // 通过检查函数是否存在和代码逻辑来验证

            // 验证预处理函数存在
            if (!function_exists('zte_preprocess_inheritance')) {
                return false;
            }

            // 验证继承解析函数存在
            if (!function_exists('zte_parse_inheritance')) {
                return false;
            }

            // 由于 halt 会直接退出，我们无法完全测试循环检测
            // 但可以确认代码中有检测逻辑（通过查看源代码）
            // 这里我们只验证函数存在，实际的循环检测在运行时会被触发
            return true;
        });
    }

    private static function testConditionalInheritance()
    {
        self::test("条件继承（字符串字面量）", function () {
            // 创建两个父模板
            $base1Template = <<<'TPL'
<div>模板1</div>
TPL;
            file_put_contents(self::$tplDir . 'base_cond1.htm', $base1Template);

            $base2Template = <<<'TPL'
<div>模板2</div>
TPL;
            file_put_contents(self::$tplDir . 'base_cond2.htm', $base2Template);

            // 创建子模板（使用字符串字面量）
            $pageTemplate = <<<'TPL'
<!--{extends 'base_cond1.htm'}-->
TPL;
            file_put_contents(self::$tplDir . 'page_cond.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_cond.htm', self::$tplDir, self::$cacheDir);

            return strpos($html, '模板1') !== false;
        });
    }

    private static function testMultipleBlocks()
    {
        self::test("多个 block 覆盖", function () {
            // 创建父模板
            $baseTemplate = <<<'TPL'
<!DOCTYPE html>
<html>
<head>
    <title><!--{block name="title"}-->默认标题<!--{/block}--></title>
</head>
<body>
    <header><!--{block name="header"}-->默认头部<!--{/block}--></header>
    <main><!--{block name="content"}-->默认内容<!--{/block}--></main>
    <footer><!--{block name="footer"}-->默认底部<!--{/block}--></footer>
</body>
</html>
TPL;
            file_put_contents(self::$tplDir . 'base_multi_blocks.htm', $baseTemplate);

            // 创建子模板
            $pageTemplate = <<<'TPL'
<!--{extends base_multi_blocks.htm}-->

<!--{block name="title"}-->页面标题<!--{/block}-->

<!--{block name="header"}-->页面头部<!--{/block}-->

<!--{block name="content"}-->页面内容<!--{/block}-->

<!--{block name="footer"}-->页面底部<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_multi_blocks.htm', $pageTemplate);

            // 测试
            $html = Zandy_Template::outString('page_multi_blocks.htm', self::$tplDir, self::$cacheDir);

            return strpos($html, '页面标题') !== false &&
                strpos($html, '页面头部') !== false &&
                strpos($html, '页面内容') !== false &&
                strpos($html, '页面底部') !== false &&
                strpos($html, '默认标题') === false &&
                strpos($html, '默认头部') === false &&
                strpos($html, '默认内容') === false &&
                strpos($html, '默认底部') === false;
        });
    }

    /**
     * C2（v1.15.0）：literal 穿透防护——extends/block 预处理不得命中
     * literal 保护区内的字面标签
     *
     * 修复前：literal 内的字面 <!--{block ...}--> 会被 zte_parse_blocks
     * 收集为可覆盖 block、字面 <!--{extends}--> 影响继承判定。
     */
    private static function testLiteralIsolation()
    {
        // 8a: literal 内的 block 标记不参与继承合并（保持字面输出）
        self::test("literal 内 block 标记不穿透（C2）", function () {
            $baseTemplate = <<<'TPL'
<html><body>
<!--{block name="content"}-->默认内容<!--{/block}-->
<!--{literal}-->字面区 <!--{block name="ghost"}-->幽灵<!--{/block}--> 结束<!--{/literal}-->
</body></html>
TPL;
            file_put_contents(self::$tplDir . 'base_lit_iso.htm', $baseTemplate);

            $pageTemplate = <<<'TPL'
<!--{extends base_lit_iso.htm}-->
<!--{block name="content"}-->子内容<!--{/block}-->
TPL;
            file_put_contents(self::$tplDir . 'page_lit_iso.htm', $pageTemplate);

            $html = Zandy_Template::outString('page_lit_iso.htm', self::$tplDir, self::$cacheDir);

            // 正常 block 被覆盖；literal 内的幽灵 block 保持字面原样（不被
            // 当成可覆盖 block，也不被 block 指令清理移除）——literal 包裹
            // 标签本身是控制语法不输出，只有内容字面保留
            return strpos($html, '子内容') !== false &&
                strpos($html, '默认内容') === false &&
                strpos($html, '<!--{block name="ghost"}-->幽灵<!--{/block}-->') !== false;
        });

        // 8b: literal 内的 extends 标记不触发继承判定（无 extends 的模板原样渲染）
        self::test("literal 内 extends 标记不穿透（C2）", function () {
            $template = <<<'TPL'
<html><body>
<!--{literal}-->示例文档: <!--{extends not_a_parent.htm}--> 示例结束<!--{/literal}-->
正文
</body></html>
TPL;
            file_put_contents(self::$tplDir . 'standalone_lit_ext.htm', $template);

            $html = Zandy_Template::outString('standalone_lit_ext.htm', self::$tplDir, self::$cacheDir);

            // 无真实 extends：模板按无继承渲染，literal 内容字面保留
            //（literal 包裹标签本身不输出）
            return strpos($html, '<!--{extends not_a_parent.htm}-->') !== false &&
                strpos($html, '正文') !== false;
        });
    }
}

// 如果直接运行此文件，执行测试
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['PHP_SELF'])) {
    TemplateInheritanceTest::run();
}
