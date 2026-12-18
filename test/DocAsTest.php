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

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';

class DocAsTest extends TestKit
{
    /** 从 syntax.md 提取 tpl-spec JSON 块 */
    private static function extractSpec()
    {
        $doc = file_get_contents(dirname(__DIR__) . '/docs/syntax.md');
        // Windows 适配（CI run 2316）：CRLF checkout 下 json 块的 \n``` 边界
        // 与 json_decode 对 \r 的容忍度——归一 LF 后提取（内容语义不变）
        $doc = str_replace("\r\n", "\n", $doc);
        if (!preg_match('/```json tpl-spec\n(.*?)\n```/s', $doc, $m)) {
            return null;
        }
        $spec = json_decode(str_replace("\r\n", "\n", $m[1]), true);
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
            eval(Zpte::productSyntaxMode() === 'native' ? '?>' . $code : $code);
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
        if (!defined('ZPTE_DOC_CONST')) {
            define('ZPTE_DOC_CONST', 'DOCV');
        }
        $spec = self::extractSpec();
        $this->assertTrue($spec !== null, 'syntax.md 存在可执行的 tpl-spec JSON 块（文档即测试的规范载体）');
        if ($spec === null) {
            echo "\n===== 文档即测试：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
            return false;
        }
        $this->assertTrue(count($spec) >= 20, '语法速查表覆盖核心语法面（≥20 条目，实际 ' . count($spec) . '）');

        $tplDir = sys_get_temp_dir() . '/zpte_doc_' . uniqid() . '/';
        if (!is_dir($tplDir)) {
            mkdir($tplDir, 0777, true);
        }
        foreach ($spec as $entry) {
            $name = isset($entry['name']) ? $entry['name'] : '(未命名)';
            $ok = isset($entry['tpl']) && (isset($entry['expect']) || isset($entry['expect_pattern']));
            if (!$ok) {
                $this->assertTrue(false, "条目结构完整（name/tpl/expect）：{$name}");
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
            $code = Zpte::parse($entry['tpl'], $tplDir, $tplDir . 'cache/');
            $out = self::render($code);
            if (isset($entry['expect_pattern'])) {
                // 模式断言（版本号/时间戳等不可逐字节预测的场景）
                $this->assertTrue(preg_match('#' . str_replace('#', '\#', $entry['expect_pattern']) . '#s', $out) === 1, "语法表[{$name}] 渲染匹配模式 /" . $entry['expect_pattern'] . "/（实际 " . var_export($out, true) . "）");
            } else {
                $this->assertTrue($out === $entry['expect'], "语法表[{$name}] 渲染逐字节一致（期望 " . var_export($entry['expect'], true) . "，实际 " . var_export($out, true) . "）");
            }
            foreach ($vars as $k => $v) {
                unset($GLOBALS[$k]);
            }
        }

        $this->testLlmsFullSync();
        $this->testSkillBilingualSync();
        $this->testDocsBilingualPairing();

        return $this->summary('文档即测试');
    }

    /** llms-full.txt 与源文档同步（生成物禁止手工编辑，漂移即红灯） */
    private function testLlmsFullSync()
    {
        $root = dirname(__DIR__);
        $tmp = sys_get_temp_dir() . '/zpte_llmsfull_' . uniqid() . '.txt';
        $output = array();
        $rc = 0;
        exec('bash ' . escapeshellarg($root . '/scripts/build-llms-full.sh') . ' ' . escapeshellarg($tmp) . ' 2>&1', $output, $rc);
        $generated = $rc === 0 && is_file($tmp) ? str_replace("\r\n", "\n", file_get_contents($tmp)) : '';
        @unlink($tmp);
        $committed = is_file($root . '/llms-full.txt') ? str_replace("\r\n", "\n", file_get_contents($root . '/llms-full.txt')) : '';
        if (!($rc === 0 && $generated !== '' && $generated === $committed)) {
            // Windows 诊断（CI run 2318）：生成失败 rc/生成物长度/首尾差异现场
            $genHead = substr($generated, 0, 80);
            $comHead = substr($committed, 0, 80);
            fwrite(STDERR, "[DIAG-LLMS] rc={$rc} genLen=" . strlen($generated) . " comLen=" . strlen($committed) . " genHead=" . var_export($genHead, true) . " comHead=" . var_export($comHead, true) . "\n");
        }
        $this->assertTrue($rc === 0 && $generated !== '' && $generated === $committed, 'llms-full.txt 与源文档同步（文档变更后须重新生成）');
    }

    /**
     * skill 中英双语版结构同步（面向全球：双版本手工维护，结构漂移即红灯）
     *
     * 跨语言可机械比对的项：章节数/子章节数/代码块数/陷阱条目数/
     * 29 个内置过滤器清单（英文标识符两版必须完全一致）
     */
    private function testSkillBilingualSync()
    {
        $root = dirname(__DIR__);
        $zhFile = $root . '/skills/zpte-templates.md';
        $enFile = $root . '/skills/zpte-templates.en.md';
        $this->assertTrue(is_file($zhFile) && is_file($enFile), 'skill 中英双语版均存在（zpte-templates.md / zpte-templates.en.md）');
        if (!is_file($zhFile) || !is_file($enFile)) {
            return;
        }
        $zh = file_get_contents($zhFile);
        $en = file_get_contents($enFile);
        $count = function ($s, $pattern) {
            return preg_match_all($pattern, $s);
        };
        $this->assertTrue($count($zh, '/^## /m') === $count($en, '/^## /m'), 'skill 双语版章节数一致（## 级别）');
        $this->assertTrue($count($zh, '/^### /m') === $count($en, '/^### /m'), 'skill 双语版子章节数一致（### 级别）');
        $this->assertTrue(substr_count($zh, "```") === substr_count($en, "```"), 'skill 双语版代码块数一致');
        $this->assertTrue($count($zh, '/^\d+\. /m') === $count($en, '/^\d+\. /m'), 'skill 双语版陷阱条目数一致');
        // 29 个内置过滤器清单（英文标识符，两版必须逐一相同）
        $extractFilters = function ($s) {
            if (preg_match('/^upper lower escape truncate.*$/m', $s, $m1) && preg_match('/^length number_format.*$/m', $s, $m2) && preg_match('/^map filter reduce sort column.*$/m', $s, $m3)) {
                $names = preg_split('/\s+/', trim($m1[0] . ' ' . $m2[0] . ' ' . $m3[0]));
                sort($names);
                return $names;
            }
            return array();
        };
        $zhFilters = $extractFilters($zh);
        $enFilters = $extractFilters($en);
        $this->assertTrue(count($zhFilters) === 29 && $zhFilters === $enFilters, 'skill 双语版 29 个内置过滤器清单逐一相同（实际 ' . count($zhFilters) . '/' . count($enFilters) . '）');
    }

    /**
     * docs/ 顶层用户文档中英配对守卫：每个 *.md 必有 *.en.md，反之亦然；
     * 索引（README）与升级指南（upgrading）额外校验 ## / ### 章节数一致。
     */
    private function testDocsBilingualPairing()
    {
        $dir = dirname(__DIR__) . '/docs';
        $files = array();
        foreach (scandir($dir) as $f) {
            if (is_file($dir . '/' . $f) && substr($f, -3) === '.md') {
                $files[] = $f;
            }
        }
        sort($files);
        $this->assertTrue(count($files) > 0, 'docs/ 顶层存在 Markdown 用户文档');
        foreach ($files as $f) {
            if (substr($f, -6) === '.en.md') {
                $zh = substr($f, 0, -6) . '.md';
                $this->assertTrue(in_array($zh, $files, true), "docs/{$f} 应有对应中文版 docs/{$zh}");
            } else {
                $en = substr($f, 0, -3) . '.en.md';
                $this->assertTrue(in_array($en, $files, true), "docs/{$f} 应有对应英文版 docs/{$en}");
            }
        }
        foreach (array('README', 'upgrading') as $base) {
            $zhPath = $dir . '/' . $base . '.md';
            $enPath = $dir . '/' . $base . '.en.md';
            if (!is_file($zhPath) || !is_file($enPath)) {
                continue;
            }
            $zh = str_replace("\r\n", "\n", file_get_contents($zhPath));
            $en = str_replace("\r\n", "\n", file_get_contents($enPath));
            $this->assertTrue(
                preg_match_all('/^## /m', $zh) === preg_match_all('/^## /m', $en),
                "docs/{$base} 中英二级章节数一致"
            );
            $this->assertTrue(
                preg_match_all('/^### /m', $zh) === preg_match_all('/^### /m', $en),
                "docs/{$base} 中英三级章节数一致"
            );
        }
    }
}

$test = new DocAsTest();
$ok = $test->run();
exit($ok ? 0 : 1);
