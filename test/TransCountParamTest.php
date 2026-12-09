<?php
/**
 * trans count 参数回归测试（v1.16.0 B4 回归——阶段 3 特征测试组 3）
 *
 * 缺陷史：B4 流式编译（v1.16.0）后诊断遍 $dirs 缺 type 字段，
 * scanOneDirectiveParams 首行 isset($t['type']) 直接 return——编译路径
 * 参数检查静默空转，<!--{trans count=""}--> 编译出非法 PHP（$tvn = ();，
 * php -l 致命），v1.15 会编译期 halt。
 *
 * 修复（v1.17.0 并入，commit 8ecf999）：trans 编译分支对产物裸表达式
 * count 加 assertExpressionSyntax('(' . $gc . ');')——根因修复，比
 * 诊断遍窄正则（仅匹配 count\s*=\s*""）更鲁棒：语法非法全拦截。
 *
 * 本文件三断言：空串 halt / 非法表达式 halt / 合法表达式通过。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class TransCountParamTest extends TestKit
{
    private static function parseResult($template)
    {
        $baseDir = dirname(__DIR__);
        $testCode = '<?php' . "\n"
            . 'chdir(' . var_export($baseDir, true) . ");\n"
            . 'require_once ' . var_export($baseDir . '/Template.php', true) . ";\n"
            . 'ob_start();' . "\n"
            . 'Zandy_Template::parse(' . var_export($template, true) . ");\n"
            . 'ob_end_clean();' . "\n"
            . 'echo "PARSE_OK";' . "\n";
        $testFile = sys_get_temp_dir() . '/zpte_trc_' . uniqid() . '.php';
        file_put_contents($testFile, $testCode);
        $output = array();
        exec('php ' . escapeshellarg($testFile) . ' 2>&1', $output);
        @unlink($testFile);
        foreach ($output as $line) {
            if ($line === 'PARSE_OK') {
                return 'PARSE_OK';
            }
            if (strpos($line, "Zandy_Template halt:") === 0) {
                return $line;
            }
        }
        return 'UNKNOWN: ' . implode(' | ', array_slice($output, 0, 3));
    }

    public function run()
    {
        $n = 0;

        // 1. count=""（回归形态）：必须编译期拦截
        $got = $this->parseResult('<!--{trans key="k" count=""}-->X<!--{/trans}-->');
        $this->assertFalse($got === 'PARSE_OK', 'trans count="" 必须编译期拦截（v1.16.0 曾编译出非法 PHP）');
        $this->assertTrue(strpos($got, "'trans' 的 count 表达式不是合法的 PHP 表达式") !== false, '拦截消息指向 count 表达式');
        $n++;

        // 2. 语法非法表达式：同样拦截（根因修复强于 v1.15 窄正则的证明）
        $got = $this->parseResult('<!--{trans key="k" count=")"}-->X<!--{/trans}-->');
        $this->assertFalse($got === 'PARSE_OK', 'trans count=")" 非法表达式必须拦截');
        $this->assertTrue(strpos($got, 'count 表达式不是合法的 PHP 表达式') !== false, '非法表达式拦截消息指向 count 表达式');
        $n++;

        // 2b. 空白 count（" "）：宽空格同样拦截（commit 8ecf999 声称形态补测）
        $got = $this->parseResult('<!--{trans key="k" count=" "}-->X<!--{/trans}-->');
        $this->assertFalse($got === 'PARSE_OK', 'trans count=" " 空白表达式必须拦截');
        $n++;

        // 3. 合法表达式：零影响
        foreach (array('n-1', '1', '$c', 'count($xs)-1') as $expr) {
            $got = $this->parseResult('<!--{trans key="k" count="' . $expr . '"}-->X<!--{/trans}-->');
            $this->assertTrue($got === 'PARSE_OK', 'trans count="' . $expr . '" 合法必须通过');
            $n++;
        }

        $this->summary('TransCountParamTest（trans count 参数回归）');
    }
}

$test = new TransCountParamTest();
$test->run();
TestKit::cleanupRoots();
exit(0);
