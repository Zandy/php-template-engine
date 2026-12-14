<?php
/**
 * 测试公共基建（v1.15.0 A5）
 *
 * 为测试套件提供统一的隔离环境与断言设施，替代各套件自带的
 * makeRoot/writeTemplate/runPhp/assert 副本（存量 33 个套件逐步迁移，
 * 新套件一律使用本基类）。
 *
 * 用法：套件类 extends TestKit，通过 $this->pass/$this->fail 计数，
 * $this->assertTrue() 断言，self::makeRoot() 建隔离环境，run() 结束时
 * 调用 self::cleanupRoots()。
 *
 * 约定：
 *   - 渲染类用例一律子进程隔离（编译产物语法错误在 PHP 5.6 下是不可
 *     捕获的 fatal error，进程内 eval 会直接终止套件掩盖真实断言）
 *   - 临时根目录统一 sys_get_temp_dir() 前缀命名，run 结束清理
 *     （不污染仓库目录；跨平台路径不硬编码）
 */

class TestKit
{
    /** @var int 通过数 */
    public $pass = 0;
    /** @var int 失败数 */
    public $fail = 0;
    /** @var array 本套件创建的临时根目录（cleanupRoots 递归清理） */
    public static $roots = array();

    /** 断言真（输出 ✓/✗ 与计数） */
    public function assertTrue($condition, $message, $detail = '')
    {
        if ($condition) {
            $this->pass++;
            echo "✓ PASS: {$message}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$message}" . ($detail !== '' ? ' —— ' . $detail : '') . "\n";
        }
    }

    /** 断言假 */
    public function assertFalse($condition, $message, $detail = '')
    {
        $this->assertTrue(!$condition, $message, $detail);
    }

    /** 断言两值相等（var_export 呈现差异便于定位） */
    public function assertEquals($expected, $actual, $message)
    {
        $this->assertTrue($expected === $actual, $message,
            '期望 ' . var_export($expected, true) . '，实际 ' . var_export($actual, true));
    }

    /** 项目根目录（引擎仓库根） */
    public static function baseDir()
    {
        // TestKit 位于 test/lib/ 下——上跳两层到引擎仓库根
        //（dirname 两层嵌套写法兼容 PHP 5.6——dirname 第二参数是 PHP 7.0+）
        return dirname(dirname(__DIR__));
    }

    /** 创建隔离临时根目录：root/tpl/ 模板目录 + root/cache/ 缓存目录 */
    public static function makeRoot($prefix = 'zpte_tk_')
    {
        $root = sys_get_temp_dir() . '/' . $prefix . uniqid() . '/';
        @mkdir($root . 'tpl/', 0777, true);
        @mkdir($root . 'cache/', 0777, true);
        self::$roots[] = $root;
        return $root;
    }

    /** 写模板文件到根目录 tpl/ 下 */
    public static function writeTemplate($root, $name, $content)
    {
        file_put_contents($root . 'tpl/' . $name, $content);
    }

    /**
     * 子进程执行 PHP 片段（不含 <?php 前缀），返回 stdout
     *
     * @param string $body PHP 代码
     * @param string|null &$stderr 返回 stderr 内容（error_log/告警）
     * @return string stdout
     */
    public static function runPhp($body, &$stderr = null)
    {
        $script = tempnam(sys_get_temp_dir(), 'zpte_tk_run_') . '.php';
        $errFile = tempnam(sys_get_temp_dir(), 'zpte_tk_err_') . '.log';
        file_put_contents($script, "<?php\n" . $body);
        $lines = array();
        // v1.21.1 A1：覆盖率采集态（ZPTE_COV_DIR 已设且本进程有 pcov）→ 子进程
        // 注入 pcov 采集钩子并落独立 JSON（聚合端本就 glob 合并目录全部 JSON）；
        // 非采集态与无 pcov 环境（PHP 5.6/7.0）完全走原路径，零行为变化。
        $covDir = getenv('ZPTE_COV_DIR');
        $covCmd = '';
        if (is_string($covDir) && $covDir !== '' && function_exists('pcov\\start')) {
            $covOut = rtrim($covDir, '/\\') . '/inner_' . getmypid() . '_' . substr(md5(uniqid('', true)), 0, 8) . '.json';
            $prevCovOut = getenv('ZPTE_COV_OUT');
            putenv('ZPTE_COV_OUT=' . $covOut);
            $covCmd = ' -d pcov.enabled=1 -d pcov.directory=' . escapeshellarg(self::baseDir())
                . ' -d auto_prepend_file=' . escapeshellarg(self::baseDir() . '/scripts/coverage.php')
                . ' -d auto_append_file=' . escapeshellarg(self::baseDir() . '/scripts/coverage.php');
            $covExt = getenv('ZPTE_COV_EXT');
            if (is_string($covExt) && $covExt !== '') {
                $covCmd .= ' -d extension=' . escapeshellarg($covExt);
            }
        }
        exec(
            escapeshellarg(PHP_BINARY) . $covCmd . ' ' . escapeshellarg($script)
            . ' 2> ' . escapeshellarg($errFile),
            $lines
        );
        if ($covCmd !== '') {
            // 恢复外层套件的输出路径（直接 exec 的普通子进程仍会走 prepend 采集，空路径会抛 ValueError）
            putenv(is_string($prevCovOut) ? 'ZPTE_COV_OUT=' . $prevCovOut : 'ZPTE_COV_OUT');
        }
        $stderr = is_file($errFile) ? file_get_contents($errFile) : '';
        @unlink($script);
        @unlink($errFile);
        return implode("\n", $lines);
    }

    /** 子进程 siteConf + 引擎引导代码（配合 runPhp） */
    public static function bootstrapCode($root)
    {
        return "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export($root . 'tpl/', true)
            . ", 'tplCacheBaseDir' => " . var_export($root . 'cache/', true) . ");\n"
            . "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n";
    }

    /** 套件结果汇总行（run() 末尾调用，返回是否全绿） */
    public function summary($suiteName)
    {
        echo "\n===== {$suiteName}：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    /** 清理本套件全部临时根目录（run 结束调用） */
    public static function cleanupRoots()
    {
        foreach (self::$roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            foreach (glob($root . '*', GLOB_MARK) as $item) {
                is_dir($item) ? self::removeDir($item) : @unlink($item);
            }
            @rmdir($root);
        }
        self::$roots = array();
    }

    /** 递归删除目录 */
    public static function removeDir($dir)
    {
        foreach (glob($dir . '*', GLOB_MARK) as $item) {
            is_dir($item) ? self::removeDir($item) : @unlink($item);
        }
        @rmdir($dir);
    }
}
