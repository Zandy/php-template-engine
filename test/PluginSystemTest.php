<?php
/**
 * 插件系统单元测试
 *
 * 测试插件系统的核心功能：
 * - registerDirective() 方法
 * - registerFunction() 方法
 * - 插件执行顺序（before/after）
 * - 插件解析功能
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class PluginSystemTest extends TestKit
{
    public function run()
    {
        echo "========================================\n";
        echo "Zandy_Template 插件系统单元测试\n";
        echo "========================================\n\n";

        // 测试 1: 注册指令插件（after）
        $this->testRegisterDirectiveAfter();

        // 测试 2: 注册指令插件（before）
        $this->testRegisterDirectiveBefore();

        // 测试 3: 注册函数插件
        $this->testRegisterFunction();

        // 测试 4: 插件解析功能（块级语法）
        $this->testPluginBlockSyntax();

        // 测试 5: 插件解析功能（单行语法）
        $this->testPluginInlineSyntax();

        // 测试 6: 插件执行顺序
        $this->testPluginExecutionOrder();

        // 测试 7: 插件上下文信息
        $this->testPluginContext();

        // 测试 8: 函数插件基础功能
        $this->testFunctionPlugin();

        // 测试 9: 函数插件带参数
        $this->testFunctionPluginWithParams();

        // 测试 10: 函数插件链式调用（多个过滤器）
        $this->testFunctionPluginChain();

        // 测试 11: 函数插件链式调用（带参数）
        $this->testFunctionPluginChainWithParams();

        // 测试 12: 函数插件链式调用（引号参数）
        $this->testFunctionPluginChainWithQuotedParams();

        // 测试 13: when 指令结构验证
        $this->testWhenDirectiveValidation();

        // 测试 14: custom-loop 指令结构验证
        $this->testCustomLoopDirectiveValidation();

        // 测试 15: debug-info 插件功能
        $this->testDebugInfoPlugin();

        // 测试 16: 自动 HTML 转义功能
        $this->testAutoEscape();

        // 测试 17: auto_escape 只处理 {$var} 输出语法，不误伤 CSS/JS 花括号
        $this->testAutoEscapeBraceSafety();

        $this->summary('PluginSystemTest（插件系统）');
    }

    private function test($name, $callback)
    {
        try {
            $this->assertTrue((bool)$callback(), $name);
        } catch (Exception $e) {
            $this->assertTrue(false, $name, '异常: ' . $e->getMessage());
        } catch (Error $e) {
            $this->assertTrue(false, $name, '错误: ' . $e->getMessage());
        }
    }

    private function testRegisterDirectiveAfter()
    {
        $this->test("注册指令插件（after）", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            // PHP 8.1+ 中 setAccessible 已无效果，但为了兼容性保留
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册一个测试插件
            Zandy_Template::registerDirective('test-directive', function ($content, $params, $context) {
                return "TEST: $params - $content";
            }, 'after');

            // 验证插件已注册
            $plugins = $property->getValue(null);
            return isset($plugins['directives_after']['test-directive']);
        });
    }

    private function testRegisterDirectiveBefore()
    {
        $this->test("注册指令插件（before）", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            // PHP 8.1+ 中 setAccessible 已无效果，但为了兼容性保留
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册一个测试插件
            Zandy_Template::registerDirective('test-before', function ($content, $params, $context) {
                return "BEFORE: $params";
            }, 'before');

            // 验证插件已注册
            $plugins = $property->getValue(null);
            return isset($plugins['directives_before']['test-before']);
        });
    }

    private function testRegisterFunction()
    {
        $this->test("注册函数插件", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            // PHP 8.1+ 中 setAccessible 已无效果，但为了兼容性保留
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册一个测试函数插件
            Zandy_Template::registerFunction('test-func', function ($value, $params = '') {
                return "FUNC: $value";
            }, 'after');

            // 验证插件已注册
            $plugins = $property->getValue(null);
            return isset($plugins['functions_after']['test-func']);
        });
    }

    private function testPluginBlockSyntax()
    {
        $this->test("插件解析功能（块级语法）", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            // PHP 8.1+ 中 setAccessible 已无效果，但为了兼容性保留
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册一个测试插件
            Zandy_Template::registerDirective('custom-loop', function ($content, $params, $context) {
                $EOB = $context['EOB'];
                return "\r\n$EOB;\r\nforeach($params as \$item) { echo <<<$EOB\r\n$content\r\n$EOB;\r\n} echo <<<$EOB\r\n";
            }, 'after');

            // 测试模板
            $template = '<!--{custom-loop $items}-->Item: {$item}<!--{/custom-loop}-->';
            $result = Zandy_Template::parse($template);

            // 验证结果包含 foreach 循环
            return strpos($result, 'foreach') !== false && strpos($result, '$items') !== false;
        });
    }

    private function testPluginInlineSyntax()
    {
        $this->test("插件解析功能（单行语法）", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            // PHP 8.1+ 中 setAccessible 已无效果，但为了兼容性保留
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册一个测试插件
            Zandy_Template::registerDirective('custom-command', function ($content, $params, $context) {
                return "CUSTOM: $params";
            }, 'after');

            // 测试模板
            $template = '<!--{custom-command $param}-->';
            $result = Zandy_Template::parse($template);

            // 验证结果包含自定义内容
            return strpos($result, 'CUSTOM:') !== false;
        });
    }

    private function testPluginExecutionOrder()
    {
        $this->test("插件执行顺序", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            // PHP 8.1+ 中 setAccessible 已无效果，但为了兼容性保留
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册 before 插件
            Zandy_Template::registerDirective('before-plugin', function ($content, $params, $context) {
                return "BEFORE_PLUGIN";
            }, 'before');

            // 注册 after 插件
            Zandy_Template::registerDirective('after-plugin', function ($content, $params, $context) {
                return "AFTER_PLUGIN";
            }, 'after');

            // 测试模板
            $template = '<!--{before-plugin}--><!--{after-plugin}-->';
            $result = Zandy_Template::parse($template);

            // 验证 before 插件和 after 插件都能正确执行，且执行顺序正确
            // 注意：
            // - before 插件在阶段 0 执行（在阶段 2 heredoc 包装之前），结果会被包装到 heredoc 内容中
            // - after 插件在阶段 12 执行（在所有核心功能之后），结果也会在 heredoc 内容中
            // - 虽然都在 heredoc 中，但执行顺序是正确的：before (阶段0) -> 核心功能 (阶段3-11) -> after (阶段12)
            // - 在输出结果中，before 应该在 after 之前（因为 before 先执行）
            $beforePos = strpos($result, 'BEFORE_PLUGIN');
            $afterPos = strpos($result, 'AFTER_PLUGIN');
            $firstEchoPos = strpos($result, 'echo <<<'); // 第一个 heredoc 开始
            if ($firstEchoPos === false) {
                // quote 产物语法形态无 heredoc 标签——静态经单引号 echo 发射
                $firstEchoPos = strpos($result, "echo '");
            }
            if ($firstEchoPos === false) {
                // native 产物语法形态——PHP 岛标签
                $firstEchoPos = strpos($result, '<?php');
            }

            // 验证两个插件都被执行了，且都在产物内容中
            //（native 形态产物可为纯 HTML 序列——无 echo/heredoc/岛标签，
            // firstEchoPos 检查仅对非 native 形态有意义）
            $isNative = Zandy_Template::productSyntaxMode() === 'native';
            if ($beforePos === false || $afterPos === false || (!$isNative && $firstEchoPos === false)) {
                return false;
            }

            // 验证执行顺序：before 插件的结果应该在 after 插件之前
            // 这反映了执行顺序：阶段 0 (before) -> 阶段 3-11 (核心) -> 阶段 12 (after)
            return $beforePos < $afterPos;
        });
    }

    private function testPluginContext()
    {
        $this->test("插件上下文信息", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            // PHP 8.1+ 中 setAccessible 已无效果，但为了兼容性保留
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            $contextReceived = null;

            // 注册一个测试插件，捕获上下文
            Zandy_Template::registerDirective('context-test', function ($content, $params, $context) use (&$contextReceived) {
                $contextReceived = $context;
                return "CONTEXT_TEST";
            }, 'after');

            // 测试模板
            $template = '<!--{context-test}-->';
            $tplDir = '/test/templates';
            $cacheDir = '/test/cache';
            Zandy_Template::parse($template, $tplDir, $cacheDir);

            // 验证上下文信息
            // F-01：tplDir 经 normalizeTplDir 统一补尾部分隔符（核心与插件同一约定），
            // 上下文收到的是规范化后的目录
            // Windows 适配（CI run 2316）：normalizeTplDir 的分隔符按平台
            // （Windows 输出 \）——归一后比对（语义不变）
            $ctxTplDir = isset($contextReceived['tplDir']) ? str_replace('\\', '/', $contextReceived['tplDir']) : '';
            return $contextReceived !== null &&
                isset($contextReceived['tplDir']) &&
                isset($contextReceived['cacheDir']) &&
                isset($contextReceived['EOB']) &&
                $ctxTplDir === '/test/templates/' &&
                $contextReceived['cacheDir'] === $cacheDir;
            if ($contextReceived === null || $ctxTplDir !== '/test/templates/') {
                fwrite(STDERR, "[DIAG-CTX] context=" . var_export($contextReceived, true) . "\n");
            }
        });
    }

    private function testFunctionPlugin()
    {
        $this->test("函数插件基础功能", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册一个测试函数插件
            Zandy_Template::registerFunction('upper', function ($value, $params = '') {
                return "strtoupper($value)";
            }, 'after');

            // 测试模板
            $template = 'Hello: {$name|upper}';
            $result = Zandy_Template::parse($template);

            // 验证结果包含转换后的代码
            // {$name|upper} 应该被转换为 {echo strtoupper($name)}
            return strpos($result, 'strtoupper($name)') !== false;
        });
    }

    private function testFunctionPluginWithParams()
    {
        $this->test("函数插件带参数", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册一个带参数的函数插件
            Zandy_Template::registerFunction('truncate', function ($value, $params = '') {
                $length = !empty($params) ? (int)$params : 50;
                return "substr($value, 0, $length)";
            }, 'after');

            // 测试模板
            $template = 'Text: {$text|truncate:10}';
            $result = Zandy_Template::parse($template);

            // 验证结果包含转换后的代码
            // {$text|truncate:10} 应该被转换为 {echo substr($text, 0, 10)}
            return strpos($result, 'substr($text, 0, 10)') !== false;
        });
    }

    private function testFunctionPluginChain()
    {
        $this->test("函数插件链式调用", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册多个函数插件
            Zandy_Template::registerFunction('upper', function ($value, $params = '') {
                return "strtoupper($value)";
            }, 'after');

            Zandy_Template::registerFunction('escape', function ($value, $params = '') {
                return "htmlspecialchars($value, ENT_QUOTES, 'UTF-8')";
            }, 'after');

            Zandy_Template::registerFunction('lower', function ($value, $params = '') {
                return "strtolower($value)";
            }, 'after');

            // 测试 1: 单个过滤器（向后兼容）
            $template1 = '{$var|upper}';
            $result1 = Zandy_Template::parse($template1);
            if (strpos($result1, 'strtoupper($var)') === false) {
                return false;
            }

            // 测试 2: 过滤器链（两个过滤器）
            $template2 = '{$var|upper|escape}';
            $result2 = Zandy_Template::parse($template2);
            // 应该生成：htmlspecialchars(strtoupper($var), ENT_QUOTES, 'UTF-8')
            //（mock 处理器原样产出——引擎 (string) cast 仅作用于引擎自有包裹层）
            if (strpos($result2, 'htmlspecialchars(strtoupper($var)') === false) {
                return false;
            }

            // 测试 3: 过滤器链（三个过滤器）
            $template3 = '{$var|lower|upper|escape}';
            $result3 = Zandy_Template::parse($template3);
            // 应该生成：htmlspecialchars(strtoupper(strtolower($var)), ENT_QUOTES, 'UTF-8')
            if (strpos($result3, 'htmlspecialchars(strtoupper(strtolower($var)') === false) {
                return false;
            }

            return true;
        });
    }

    private function testFunctionPluginChainWithParams()
    {
        $this->test("函数插件链式调用（带参数）", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册测试过滤器
            Zandy_Template::registerFunction('truncate', function ($value, $params = '') {
                $length = !empty($params) ? (int)$params : 50;
                return "substr($value, 0, $length)";
            }, 'after');

            Zandy_Template::registerFunction('upper', function ($value, $params = '') {
                return "strtoupper($value)";
            }, 'after');

            Zandy_Template::registerFunction('escape', function ($value, $params = '') {
                return "htmlspecialchars($value, ENT_QUOTES, 'UTF-8')";
            }, 'after');

            // 测试：过滤器链（带参数）
            $template = '{$var|truncate:10|upper|escape}';
            $result = Zandy_Template::parse($template);
            // 应该生成：htmlspecialchars(strtoupper(substr($var, 0, 10)), ENT_QUOTES, 'UTF-8')
            if (strpos($result, 'htmlspecialchars(strtoupper(substr($var, 0, 10)') === false) {
                return false;
            }

            return true;
        });
    }

    private function testFunctionPluginChainWithQuotedParams()
    {
        $this->test("函数插件链式调用（引号参数）", function () {
            // 清空插件注册表
            $reflection = new ReflectionClass('Zandy_Template');
            $property = $reflection->getProperty('plugins');
            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }
            $property->setValue(null, [
                'directives_before' => [],
                'directives_after' => [],
                'functions_before' => [],
                'functions_after' => [],
            ]);

            // 注册测试过滤器（参数中包含 | 字符）
            Zandy_Template::registerFunction('truncate', function ($value, $params = '') {
                // 参数可能是 "10|20" 这样的格式，需要解析
                if (strpos($params, '|') !== false) {
                    $parts = explode('|', $params);
                    $length = intval($parts[0]);
                } else {
                    $length = intval($params);
                }
                return "substr($value, 0, $length)";
            }, 'after');

            Zandy_Template::registerFunction('escape', function ($value, $params = '') {
                return "htmlspecialchars($value, ENT_QUOTES, 'UTF-8')";
            }, 'after');

            // 测试1：双引号参数
            $template1 = '{$var|truncate:"10|20"|escape}';
            $result1 = Zandy_Template::parse($template1);
            // 应该生成：htmlspecialchars(substr($var, 0, 10), ENT_QUOTES, 'UTF-8')
            // 参数应该是 "10|20"（完整字符串），但实际使用时会解析为 10
            if (strpos($result1, 'htmlspecialchars(substr($var, 0, 10)') === false) {
                return false;
            }

            // 测试2：单引号参数
            $template2 = '{$var|truncate:\'10|20\'|escape}';
            $result2 = Zandy_Template::parse($template2);
            // 应该生成：htmlspecialchars(substr($var, 0, 10), ENT_QUOTES, 'UTF-8')
            if (strpos($result2, 'htmlspecialchars(substr($var, 0, 10)') === false) {
                return false;
            }

            return true;
        });
    }

    /**
     * 在子进程中运行测试，避免 halt() 的 die() 导致主测试进程终止
     */
    private function runInSubprocess($template, $expectedError = null, $pluginFile = null)
    {
        $baseDir = dirname(__DIR__);
        $pluginRequire = $pluginFile ? "require_once '$baseDir/$pluginFile';" : "require_once '$baseDir/plugins/when-directive.php';";
        $testCode = <<<PHP
<?php
chdir('$baseDir');
require_once '$baseDir/Template.php';
$pluginRequire
\$template = %s;
\$expectedError = %s;
ob_start();
try {
    Zandy_Template::parse(\$template);
    \$output = ob_get_clean();
    if (\$expectedError === null) {
        // 应该成功，没有错误输出
        echo "SUCCESS";
    } else {
        // 应该失败，但没有输出错误
        echo "FAIL: Expected error but got success";
    }
} catch (Exception \$e) {
    \$output = ob_get_clean();
    echo "FAIL: Exception: " . \$e->getMessage();
}
PHP;

        $testCode = sprintf($testCode, var_export($template, true), var_export($expectedError, true));
        $testFile = sys_get_temp_dir() . '/zandy_test_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);

        $output = [];
        $returnCode = 0;
        exec(escapeshellarg(PHP_BINARY) . " " . escapeshellarg($testFile) . " 2>&1", $output, $returnCode);
        @unlink($testFile);

        $outputStr = implode("\n", $output);

        if ($expectedError === null) {
            // 应该成功
            return $returnCode === 0 && strpos($outputStr, "SUCCESS") !== false;
        } else {
            // 应该失败，检查错误信息（halt() 会输出错误信息然后 die()）
            // 由于 die()，returnCode 可能不是 0，但输出中应该包含错误信息
            return strpos($outputStr, $expectedError) !== false || strpos($outputStr, "模板语法错误") !== false;
        }
    }

    private function testWhenDirectiveValidation()
    {
        $this->test("when 指令结构验证", function () {
            require_once __DIR__ . '/../plugins/when-directive.php';

            // 测试 1: 正常情况应该通过（不抛出异常）
            $template1 = '<!--{when $a}-->A<!--{else-when $b}-->B<!--{end-when}-->';
            $test1 = false;
            try {
                $result1 = Zandy_Template::parse($template1);
                $test1 = true; // 应该成功，不抛出异常
            } catch (Exception $e) {
                $test1 = false;
            }

            // 测试 2: 缺少 end-when 应该失败（使用子进程测试）
            $test2 = $this->runInSubprocess('<!--{when $a}-->A', '不配对');

            // 测试 3: else-when 在 when 之前应该失败（使用子进程测试）
            $test3 = $this->runInSubprocess('<!--{else-when $b}-->B<!--{when $a}-->A<!--{end-when}-->', 'else-when');

            // 测试 4: 多余的 end-when 应该失败（使用子进程测试）
            $test4 = $this->runInSubprocess('<!--{when $a}-->A<!--{end-when}--><!--{end-when}-->', '多余的');

            // 测试 5: 嵌套结构应该通过
            $template5 = '<!--{when $a}-->A<!--{when $b}-->B<!--{end-when}--><!--{end-when}-->';
            $test5 = false;
            try {
                $result5 = Zandy_Template::parse($template5);
                $test5 = true; // 应该成功
            } catch (Exception $e) {
                $test5 = false;
            }

            // 测试 6: 多个独立的 when 块应该通过
            $template6 = '<!--{when $a}-->A<!--{end-when}--><!--{when $b}-->B<!--{end-when}-->';
            $test6 = false;
            try {
                $result6 = Zandy_Template::parse($template6);
                $test6 = true; // 应该成功
            } catch (Exception $e) {
                $test6 = false;
            }

            return $test1 && $test2 && $test3 && $test4 && $test5 && $test6;
        });
    }

    private function testCustomLoopDirectiveValidation()
    {
        $this->test("custom-loop 指令结构验证", function () {
            require_once __DIR__ . '/../plugins/custom-loop.php';

            // 测试 1: 正常情况应该通过（不抛出异常）
            $template1 = '<!--{custom-loop $items as $item}--><div>Item: {$item}</div><!--{/custom-loop}-->';
            $test1 = false;
            try {
                $result1 = Zandy_Template::parse($template1);
                $test1 = true; // 应该成功，不抛出异常
            } catch (Exception $e) {
                $test1 = false;
            }

            // 测试 2: 缺少 /custom-loop 应该失败（使用子进程测试）
            $test2 = $this->runInSubprocess('<!--{custom-loop $items as $item}--><div>Item: {$item}</div>', '不配对', 'plugins/custom-loop.php');

            // 测试 3: 多余的 /custom-loop 应该失败（使用子进程测试）
            $test3 = $this->runInSubprocess('<!--{/custom-loop}-->', '多余的', 'plugins/custom-loop.php');

            // 测试 4: 嵌套结构应该通过
            $template4 = '<!--{custom-loop $items as $item}--><div>Item: {$item}<!--{custom-loop $subitems as $subitem}--><span>{$subitem}</span><!--{/custom-loop}--></div><!--{/custom-loop}-->';
            $test4 = false;
            try {
                $result4 = Zandy_Template::parse($template4);
                $test4 = true; // 应该成功
            } catch (Exception $e) {
                $test4 = false;
            }

            // 测试 5: 多个独立的 custom-loop 块应该通过
            $template5 = '<!--{custom-loop $items as $item}--><div>Item: {$item}</div><!--{/custom-loop}--><!--{custom-loop $users as $user}--><div>User: {$user}</div><!--{/custom-loop}-->';
            $test5 = false;
            try {
                $result5 = Zandy_Template::parse($template5);
                $test5 = true; // 应该成功
            } catch (Exception $e) {
                $test5 = false;
            }

            return $test1 && $test2 && $test3 && $test4 && $test5;
        });
    }

    private function testDebugInfoPlugin()
    {
        $this->test("debug-info 插件功能（tpl_debug 运行时门禁 + 运行时求值）", function () {
            require_once __DIR__ . '/../plugins/debug-info.php';

            $GLOBALS['test_var'] = 'test_value';
            $GLOBALS['test_password'] = 'super-secret';
            $details = array();

            // 测试 1: tpl_debug 未开启（fail-closed）——不得输出任何调试信息
            // 历史缺陷：门禁变量计算后未使用，调试信息无条件输出（信息泄露面）
            unset($GLOBALS['siteConf']['tpl_debug'], $GLOBALS['siteConf']['tpl_debug_full']);
            $code1 = Zandy_Template::parse('<!--{debug-info vars}-->', '/test/tpl', '/test/cache', 'test.htm');
            ob_start();
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code1 : $code1);
            $html1 = ob_get_clean();
            // fail-closed：门禁关闭时运行时零输出（编译产物含生成代码属正常，断言运行时行为）
            $test1 = ($html1 === '');
            $details[] = 't1门禁=' . var_export($test1, true) . ' 输出=' . var_export(substr($html1, 0, 100), true);

            // 测试 2: tpl_debug=true 时运行时代码包含基础信息输出
            $GLOBALS['siteConf']['tpl_debug'] = true;
            $result2 = Zandy_Template::parse('<!--{debug-info}-->', '/test/tpl', '/test/cache', 'test.htm');
            $test2 = (strpos($result2, '模板调试信息') !== false && strpos($result2, "date('Y-m-d H:i:s')") !== false);
            $details[] = 't2运行时代码=' . var_export($test2, true);

            // 测试 3: 运行时求值——eval 后输出运行时时间（非编译期快照）与变量（含敏感过滤）
            $GLOBALS['siteConf']['tpl_debug'] = true;
            $code3 = Zandy_Template::parse('<!--{debug-info vars}-->', '/test/tpl', '/test/cache', 'test.htm');
            ob_start();
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code3 : $code3);
            $html3 = ob_get_clean();
            $test3 = (strpos($html3, 'test_value') !== false
                && strpos($html3, 'super-secret') === false
                && strpos($html3, '***隐藏***') !== false);
            $details[] = 't3求值=' . var_export($test3, true)
                . ' [test_value=' . var_export(strpos($html3, 'test_value') !== false, true)
                . ' super-secret泄漏=' . var_export(strpos($html3, 'super-secret') !== false, true)
                . ' 隐藏标记=' . var_export(strpos($html3, '***隐藏***') !== false, true)
                . '] 键名列表=' . var_export(
                    preg_match_all('/\\[(变量 [^\\]]+)\\] =>/', $html3, $km) ? $km[1] : array(),
                    true
                );

            // 测试 4: tpl_debug_full=false 时 full 参数降级为基础信息（无堆栈/变量）
            $GLOBALS['siteConf']['tpl_debug'] = true;
            unset($GLOBALS['siteConf']['tpl_debug_full']);
            $code4 = Zandy_Template::parse('<!--{debug-info full}-->', '/test/tpl', '/test/cache', 'test.htm');
            ob_start();
            eval(Zandy_Template::productSyntaxMode() === 'native' ? '?>' . $code4 : $code4);
            $html4 = ob_get_clean();
            $test4 = (strpos($html4, 'test_value') === false && strpos($html4, '调用堆栈') === false);
            $details[] = 't4降级=' . var_export($test4, true) . ' 输出=' . substr($html4, 0, 200);

            // 清理
            unset($GLOBALS['siteConf']['tpl_debug'], $GLOBALS['siteConf']['tpl_debug_full']);
            unset($GLOBALS['test_var'], $GLOBALS['test_password']);

            if (!($test1 && $test2 && $test3 && $test4)) {
                echo "\n[debug-info 诊断] PHP=" . PHP_VERSION . " PHP_INT_SIZE=" . PHP_INT_SIZE . "\n" . implode("\n", $details) . "\n";
            }
            return $test1 && $test2 && $test3 && $test4;
        });
    }

    private function testAutoEscape()
    {
        $this->test("自动 HTML 转义功能", function () {
            require_once __DIR__ . '/../plugins/builtin.php';

            // 前序测试（如注册指令插件测试）会用反射清空整个插件注册表，
            // 且 testRegisterFunction 会注册旧版 escape（无 ENT_SUBSTITUTE）；
            // registerFunction 有防重复注册（已注册即跳过），故必须先移除再注册，
            // 确保本测试使用 ENT_SUBSTITUTE 版过滤器
            $reflection = new ReflectionClass('Zandy_Template');
            $prop = $reflection->getProperty('plugins');
            if (PHP_VERSION_ID < 80100) {
                $prop->setAccessible(true);
            }
            $pl = $prop->getValue(null);
            unset($pl['functions_after']['upper'], $pl['functions_after']['escape'], $pl['functions_after']['raw']);
            $prop->setValue(null, $pl);

            Zandy_Template::registerFunction('upper', function ($value, $params = '') {
                return "strtoupper($value)";
            }, 'after');
            Zandy_Template::registerFunction('escape', function ($value, $params = '') {
                // ENT_SUBSTITUTE：非法 UTF-8 用替代符而非吞成空串（N4 修复）
                return "htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')";
            }, 'after');
            Zandy_Template::registerFunction('raw', function ($value, $params = '') {
                return $value; // 返回原值，不转义
            }, 'after');

            // 测试 1: auto_escape 不设置时，{$var} 统一 echo(expr)（N3 修复后 off 态脱离 heredoc 插值）
            unset($GLOBALS['siteConf']['auto_escape']);
            $template1 = '{$var}';
            $result1 = Zandy_Template::parse($template1);
            $test1 = (strpos($result1, 'echo ($var);') !== false); // 统一 echo(expr) 形态

            // 测试 2: auto_escape=false 时，{$var} 统一 echo(expr)（渲染输出等价于原插值）
            $GLOBALS['siteConf']['auto_escape'] = false;
            $template2 = '{$var}';
            $result2 = Zandy_Template::parse($template2);
            $test2 = (strpos($result2, 'echo ($var);') !== false); // 统一 echo(expr) 形态

            // 测试 3: auto_escape=true 时，{$var} 应该转换为 htmlspecialchars
            //（N4 修复后含 ENT_SUBSTITUTE：非法 UTF-8 用替代符而非吞空）
            $GLOBALS['siteConf']['auto_escape'] = true;
            $template3 = '{$var}';
            $result3 = Zandy_Template::parse($template3);
            $test3 = (strpos($result3, 'htmlspecialchars($var, ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')') !== false);

            // 测试 4: auto_escape=true 时，{$var|raw} 应该不转义
            //（|raw 走过滤器链，codegen 为 echo $result; 无括号形态）
            $template4 = '{$var|raw}';
            $result4 = Zandy_Template::parse($template4);
            $r4a = (strpos($result4, 'htmlspecialchars') === false);
            $r4b = (strpos($result4, 'echo $var;') !== false);
            $test4 = ($r4a && $r4b);

            // 测试 5: auto_escape=true 时，{$var|upper} 应该自动添加 escape
            $template5 = '{$var|upper}';
            $result5 = Zandy_Template::parse($template5);
            // v1.17.0：引擎 auto_escape 包裹加 (string) cast（数组/null 警告形态而非 TypeError）
            $test5 = (strpos($result5, 'htmlspecialchars((string)(strtoupper($var)), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')') !== false);

            // 测试 6: auto_escape=true 时，{$var|upper|escape} 应该转义（不重复）
            $template6 = '{$var|upper|escape}';
            $result6 = Zandy_Template::parse($template6);
            $test6 = (strpos($result6, 'htmlspecialchars(strtoupper($var), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')') !== false);

            // 测试 7: auto_escape=true 时，{$var|upper|raw} 应该不转义
            $template7 = '{$var|upper|raw}';
            $result7 = Zandy_Template::parse($template7);
            $test7 = (strpos($result7, 'htmlspecialchars') === false && strpos($result7, 'strtoupper($var)') !== false);

            // 测试 8: auto_escape=false 时，{$var|upper} 应该不自动添加 escape
            $GLOBALS['siteConf']['auto_escape'] = false;
            $template8 = '{$var|upper}';
            $result8 = Zandy_Template::parse($template8);
            $test8 = (strpos($result8, 'htmlspecialchars') === false && strpos($result8, 'strtoupper($var)') !== false);

            // 清理
            unset($GLOBALS['siteConf']['auto_escape']);

            return $test1 && $test2 && $test3 && $test4 && $test5 && $test6 && $test7 && $test8;
        });
    }

    private function testAutoEscapeBraceSafety()
    {
        $this->test("auto_escape 花括号安全（CSS/JS 不被误转义）", function () {
            require_once __DIR__ . '/../plugins/builtin.php';
            $GLOBALS['siteConf']['auto_escape'] = true;

            // 场景 1: CSS 花括号——auto_escape=true 时 {color:red} 不得被转成 htmlspecialchars(color:red,...)
            //（历史缺陷：正则匹配任意 {...}，真实页面的 CSS/JS 会导致编译失败）
            $template1 = '<style>.a{color:red}</style>';
            $result1 = Zandy_Template::parse($template1);
            $test1 = (strpos($result1, 'htmlspecialchars(color:red') === false);
            $test2 = (strpos($result1, 'color:red') !== false); // CSS 文本保留

            // 场景 2: JS 对象字面量
            $template2 = '<script>var o={a:1};</script>';
            $result2 = Zandy_Template::parse($template2);
            $test3 = (strpos($result2, 'htmlspecialchars(a:1') === false);
            $test4 = (strpos($result2, 'var o={a:1};') !== false);

            // 场景 3: {LANG key} 语法不被 auto_escape 阶段抢先命中
            $template3 = '{LANG hello}';
            $result3 = Zandy_Template::parse($template3);
            $test5 = (strpos($result3, 'htmlspecialchars(hello') === false);

            // 场景 4: 真正的 {$var} 输出在 auto_escape=true 下仍被转义（功能不回归）
            //（N4 修复后含 ENT_SUBSTITUTE：非法 UTF-8 用替代符而非吞空）
            $result4 = Zandy_Template::parse('{$var}');
            $test6 = (strpos($result4, 'htmlspecialchars($var, ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')') !== false);

            // 清理
            unset($GLOBALS['siteConf']['auto_escape']);

            return $test1 && $test2 && $test3 && $test4 && $test5 && $test6;
        });
    }
}

// 运行测试
$test = new PluginSystemTest();
$test->run();
exit($test->fail > 0 ? 1 : 0);
