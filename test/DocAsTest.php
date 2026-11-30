<?php
/**
 * 文档即测试（v1.10.0，#31）：syntax.md 语法速查表可执行化
 *
 * docs/syntax.md 的「语法速查表（可执行规范）」JSON 块是机器可读的语法
 * 规范：每个条目含模板片段、变量、站点配置、预期输出。本测试逐条编译
 * 渲染并断言逐字节一致——文档与引擎行为永不漂移（改行为必须同步改表，
 * 改表必须同步改行为，否则红灯）。
 */
// 统一工作目录为仓库根（asset 等插件的相对路径断言依赖 cwd——
// run_tests.sh 会 cd 到 test/，单跑时在仓库根，必须归一）
chdir(dirname(__DIR__));
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/filters.php';

class DocAsTest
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

    /** 从 syntax.md 提取 tpl-spec JSON 块 */
    private static function extractSpec()
    {
        $doc = file_get_contents(dirname(__DIR__) . '/docs/syntax.md');
        if (!preg_match('/```json tpl-spec\n(.*?)\n```/s', $doc, $m)) {
            return null;
        }
        $spec = json_decode($m[1], true);
        return is_array($spec) ? $spec : null;
    }

    /** 渲染编译产物（压制 warning——行号噪音；ParseError/Throwable 消息化） */
    private static function render($code)
    {
        $level = error_reporting();
        error_reporting($level & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        ob_start();
        try {
            extract($GLOBALS, EXTR_SKIP);
            eval($code);
            $out = ob_get_clean();
        } catch (Throwable $e) {
            ob_end_clean();
            error_reporting($level);
            return get_class($e) . ': ' . $e->getMessage();
        } catch (Exception $e) {
            ob_end_clean();
            error_reporting($level);
            return get_class($e) . ': ' . $e->getMessage();
        }
        error_reporting($level);
        return $out;
    }

    public function run()
    {
        if (!defined('ZTE_DOC_CONST')) {
            define('ZTE_DOC_CONST', 'DOCV');
        }
        $spec = self::extractSpec();
        $this->assert($spec !== null, 'syntax.md 存在可执行的 tpl-spec JSON 块（文档即测试的规范载体）');
        if ($spec === null) {
            echo "\n===== 文档即测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
            return false;
        }
        $this->assert(count($spec) >= 20, '语法速查表覆盖核心语法面（≥20 条目，实际 ' . count($spec) . '）');

        $tplDir = sys_get_temp_dir() . '/zte_doc_' . uniqid() . '/';
        if (!is_dir($tplDir)) {
            mkdir($tplDir, 0777, true);
        }
        foreach ($spec as $entry) {
            $name = isset($entry['name']) ? $entry['name'] : '(未命名)';
            $ok = isset($entry['tpl']) && (isset($entry['expect']) || isset($entry['expect_pattern']));
            if (!$ok) {
                $this->assert(false, "条目结构完整（name/tpl/expect）：{$name}");
                continue;
            }
            // 站点配置：默认空（auto_escape 关），条目可覆盖
            $GLOBALS['siteConf'] = array(
                'tplBaseDir' => dirname($tplDir),
                'tplCacheBaseDir' => $tplDir . 'cache/',
                'tplDir' => $tplDir,
            );
            if (!is_dir($tplDir . 'cache/')) {
                mkdir($tplDir . 'cache/', 0777, true);
            }
            if (isset($entry['siteConf']) && is_array($entry['siteConf'])) {
                foreach ($entry['siteConf'] as $k => $v) {
                    $GLOBALS['siteConf'][$k] = $v;
                }
            }
            // 条目声明的按需插件（plugins 字段——插件不进 builtin 自动加载链，
            // 语法表条目声明后 harness 按需 require，与生产用法一致）
            if (isset($entry['plugins']) && is_array($entry['plugins'])) {
                foreach ($entry['plugins'] as $p) {
                    $pf = dirname(__DIR__) . '/plugins/' . $p . '.php';
                    if (is_file($pf)) {
                        require_once $pf;
                    }
                }
            }
            // 伴随模板文件（template/include 指令条目需要被包含文件真实存在）
            if (isset($entry['files']) && is_array($entry['files'])) {
                foreach ($entry['files'] as $fn => $content) {
                    file_put_contents($tplDir . $fn, $content);
                }
            }
            // 变量注入（条目自带，自包含）
            $vars = isset($entry['vars']) && is_array($entry['vars']) ? $entry['vars'] : array();
            foreach ($vars as $k => $v) {
                $GLOBALS[$k] = $v;
            }
            $code = Zandy_Template::parse($entry['tpl'], $tplDir, $tplDir . 'cache/');
            $out = self::render($code);
            if (isset($entry['expect_pattern'])) {
                // 模式断言（版本号/时间戳等不可逐字节预测的场景）
                $this->assert(preg_match('#' . str_replace('#', '\#', $entry['expect_pattern']) . '#s', $out) === 1, "语法表[{$name}] 渲染匹配模式 /" . $entry['expect_pattern'] . "/（实际 " . var_export($out, true) . "）");
            } else {
                $this->assert($out === $entry['expect'], "语法表[{$name}] 渲染逐字节一致（期望 " . var_export($entry['expect'], true) . "，实际 " . var_export($out, true) . "）");
            }
            foreach ($vars as $k => $v) {
                unset($GLOBALS[$k]);
            }
        }

        $this->testLlmsFullSync();

        echo "\n===== 文档即测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    /** llms-full.txt 与源文档同步（生成物禁止手工编辑，漂移即红灯） */
    private function testLlmsFullSync()
    {
        $root = dirname(__DIR__);
        $tmp = sys_get_temp_dir() . '/zte_llmsfull_' . uniqid() . '.txt';
        $output = array();
        $rc = 0;
        exec('bash ' . escapeshellarg($root . '/scripts/build-llms-full.sh') . ' ' . escapeshellarg($tmp) . ' 2>&1', $output, $rc);
        $generated = $rc === 0 && is_file($tmp) ? file_get_contents($tmp) : '';
        @unlink($tmp);
        $committed = is_file($root . '/llms-full.txt') ? file_get_contents($root . '/llms-full.txt') : '';
        $this->assert($rc === 0 && $generated !== '' && $generated === $committed, 'llms-full.txt 与源文档同步（文档变更后须重新生成）');
    }
}

$test = new DocAsTest();
$ok = $test->run();
exit($ok ? 0 : 1);
