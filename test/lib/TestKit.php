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

    /** 是否 Windows 平台（PHP_OS_FAMILY 为 7.2+ 常量，5.6–7.1 回退 PHP_OS 前缀判定） */
    public static function isWindows()
    {
        $family = defined('PHP_OS_FAMILY') ? PHP_OS_FAMILY : (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? 'Windows' : '');
        return $family === 'Windows';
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
        $script = tempnam(sys_get_temp_dir(), 'zpte_tk_run_');
        $errFile = tempnam(sys_get_temp_dir(), 'zpte_tk_err_');
        file_put_contents($script, "<?php\n" . $body);
        $lines = array();
        // v1.21.1 A1：覆盖率采集态（ZPTE_COV_DIR 已设且本进程有 pcov）→ 子进程
        // 注入 pcov 采集钩子并落独立 JSON（聚合端本就 glob 合并目录全部 JSON）；
        // 非采集态与无 pcov 环境（PHP 5.6/7.0）完全走原路径，零行为变化。
        $prevCovOut = null;
        $covCmd = self::coverageCliArgs($prevCovOut);
        exec(
            escapeshellarg(PHP_BINARY) . $covCmd . ' ' . escapeshellarg($script)
            . ' 2> ' . escapeshellarg($errFile),
            $lines
        );
        self::restoreCovOut($covCmd, $prevCovOut);
        $stderr = is_file($errFile) ? file_get_contents($errFile) : '';
        @unlink($script);
        @unlink($errFile);
        return implode("\n", $lines);
    }

    /**
     * 执行已有 PHP 脚本文件（统一 PHP_BINARY + PCOV 采集钩子，替代裸 exec('php …') / -r）
     *
     * Windows 兼容：不使用裸 php 命令、不使用 -r 单引号传码、不依赖 2>/dev/null；
     * stderr 重定向到临时文件后拼接在返回值末尾（保持原 2>&1 的关键字可见性），
     * 需要分离 stderr / 退出码时经引用参数取回。
     *
     * @param string $script 已存在的 PHP 文件路径（含 <?php 头）
     * @param array $ini 额外 -d 配置项（如 array('opcache.enable=0')）
     * @param int|null &$exitCode 子进程退出码
     * @param string|null &$stderr 子进程 stderr 原文
     * @param bool $mergeStderr 是否将 stderr 追加到返回值（JSON 等纯 stdout 协议传 false）
     * @return string stdout（$mergeStderr 为 true 且 stderr 非空时追加在末尾）
     */
    public static function runScriptFile($script, array $ini = array(), &$exitCode = null, &$stderr = null, $mergeStderr = true)
    {
        $errFile = tempnam(sys_get_temp_dir(), 'zpte_tk_err_');
        $prevCovOut = null;
        $covCmd = self::coverageCliArgs($prevCovOut);
        $iniCmd = '';
        foreach ($ini as $kv) {
            $iniCmd .= ' -d ' . escapeshellarg($kv);
        }
        $lines = array();
        $rc = 0;
        exec(
            escapeshellarg(PHP_BINARY) . $covCmd . $iniCmd . ' ' . escapeshellarg($script)
            . ' 2> ' . escapeshellarg($errFile),
            $lines,
            $rc
        );
        self::restoreCovOut($covCmd, $prevCovOut);
        $exitCode = $rc;
        $stderr = is_file($errFile) ? (string)file_get_contents($errFile) : '';
        @unlink($errFile);
        $out = implode("\n", $lines);
        if ($mergeStderr && $stderr !== '') {
            $out .= ($out !== '' ? "\n" : '') . rtrim($stderr, "\r\n");
        }
        return $out;
    }

    /**
     * 对 PHP 文件做 php -l 语法检查（不执行代码；统一 PHP_BINARY）
     *
     * @param string $file 待检查文件
     * @param string|null &$output lint 输出文本
     * @return bool 语法合法返回 true
     */
    public static function lintFile($file, &$output = null)
    {
        $lines = array();
        $rc = 0;
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $lines, $rc);
        $output = implode("\n", $lines);
        return $rc === 0;
    }

    /** 组装子进程 PCOV 采集 -d 参数（采集态且本进程有 pcov 时注入 prepend/append 钩子） */
    private static function coverageCliArgs(&$prevCovOut = null)
    {
        $prevCovOut = null;
        $covDir = getenv('ZPTE_COV_DIR');
        if (!is_string($covDir) || $covDir === '' || !function_exists('pcov\\start')) {
            return '';
        }
        $covOut = rtrim($covDir, '/\\') . '/inner_' . getmypid() . '_' . substr(md5(uniqid('', true)), 0, 8) . '.json';
        $prevCovOut = getenv('ZPTE_COV_OUT');
        putenv('ZPTE_COV_OUT=' . $covOut);
        $cmd = ' -d pcov.enabled=1 -d pcov.directory=' . escapeshellarg(self::baseDir())
            . ' -d auto_prepend_file=' . escapeshellarg(self::baseDir() . '/scripts/coverage.php')
            . ' -d auto_append_file=' . escapeshellarg(self::baseDir() . '/scripts/coverage.php');
        $covExt = getenv('ZPTE_COV_EXT');
        if (is_string($covExt) && $covExt !== '') {
            $cmd .= ' -d extension=' . escapeshellarg($covExt);
        }
        return $cmd;
    }

    /** 恢复外层套件的 ZPTE_COV_OUT（防子进程退出后污染环境变量） */
    private static function restoreCovOut($covCmd, $prevCovOut)
    {
        if ($covCmd !== '') {
            putenv(is_string($prevCovOut) ? 'ZPTE_COV_OUT=' . $prevCovOut : 'ZPTE_COV_OUT');
        }
    }

    /**
     * 派生并行 worker 池（proc_open 独立 PHP 进程，替代 pcntl_fork——Windows 可用）
     *
     * 注意：独立进程不继承父进程内存态（siteConf / 注册指令闭包须在 body 内显式重建），
     * 隔离语义等同真实 FPM 多 worker。与 collectWorkers 配套支持「后台扰动 + 主进程竞态」
     * 与「就绪屏障同步并发」两种编排。
     *
     * @param array $bodies 各 worker 的 PHP 代码体（不含 <?php 头）
     * @param array $args 可选：各 worker 的命令行参数数组（与 $bodies 同索引）
     * @param float $timeout 收割超时秒数（超时 proc_terminate 并标记 -1）
     * @return array 池结构（交 collectWorkers 收割）
     */
    public static function spawnWorkers(array $bodies, array $args = array(), $timeout = 30)
    {
        $procs = array();
        $pipes = array();
        $files = array();
        $prevCovOut = null;
        $covCmd = self::coverageCliArgs($prevCovOut);
        $covDir = getenv('ZPTE_COV_DIR');
        foreach ($bodies as $i => $body) {
            $f = tempnam(sys_get_temp_dir(), 'zpte_wrk_');
            $prefix = "<?php\n";
            if ($covCmd !== '') {
                // 裸 proc_open 不会加载 coverage.php——$covCmd 注入 prepend/append 与 pcov 参数，
                // worker 继承 ZPTE_COV_CHILD=1 进入子进程采集分支；coverage.php 在 shutdown 读取
                // ZPTE_COV_OUT，worker 首行覆盖为独立路径（防多 worker 写同一 inner 文件互相覆盖），
                // 无需改 proc_open 的 env 参数（避免 Windows 丢失 SystemRoot 等系统变量）。
                $covOut = rtrim($covDir, '/\\') . '/worker_' . getmypid() . '_' . $i . '_' . substr(md5(uniqid('', true)), 0, 8) . '.json';
                $prefix .= 'putenv(' . var_export('ZPTE_COV_OUT=' . $covOut, true) . ");\n";
            }
            file_put_contents($f, $prefix . $body);
            $files[$i] = $f;
            $cmd = escapeshellarg(PHP_BINARY) . $covCmd . ' ' . escapeshellarg($f);
            if (isset($args[$i]) && is_array($args[$i])) {
                foreach ($args[$i] as $a) {
                    $cmd .= ' ' . escapeshellarg((string)$a);
                }
            }
            $cmd .= ' 2>&1';
            $procs[$i] = proc_open($cmd, array(1 => array('pipe', 'w')), $pipes[$i]);
            if (is_resource($procs[$i])) {
                // 非阻塞读取：worker 输出较多时不因管道缓冲写满而死锁
                stream_set_blocking($pipes[$i][1], false);
            }
        }
        self::restoreCovOut($covCmd, $prevCovOut);
        return array(
            'procs' => $procs,
            'pipes' => $pipes,
            'files' => $files,
            'deadline' => microtime(true) + $timeout,
            'timeout' => $timeout,
        );
    }

    /**
     * 收割 worker 池（轮询非阻塞读取 + 超时强制终止 + 退出码与临时文件清理）
     *
     * @param array $pool spawnWorkers 返回的池结构
     * @return array array(array('out' => string, 'code' => int), ...)（与派生索引一致）
     */
    public static function collectWorkers(array $pool)
    {
        $results = array();
        foreach ($pool['procs'] as $i => $proc) {
            if (!is_resource($proc)) {
                $results[$i] = array('out' => '', 'code' => -1);
                if (isset($pool['files'][$i])) {
                    @unlink($pool['files'][$i]);
                }
                continue;
            }
            $out = '';
            $timedOut = false;
            $exitCode = null;
            while (true) {
                $chunk = stream_get_contents($pool['pipes'][$i][1]);
                if (is_string($chunk) && $chunk !== '') {
                    $out .= $chunk;
                }
                $st = proc_get_status($proc);
                if (!$st['running']) {
                    // 退出码只认首次终态读取：PHP 5.6/7.x 进程被收割后二次查询返回 -1
                    $exitCode = (int)$st['exitcode'];
                    break;
                }
                if (microtime(true) > $pool['deadline']) {
                    $timedOut = true;
                    proc_terminate($proc);
                    // 终止后再给一次尾读，避免残留输出丢失
                    $chunk = stream_get_contents($pool['pipes'][$i][1]);
                    if (is_string($chunk) && $chunk !== '') {
                        $out .= $chunk;
                    }
                    break;
                }
                usleep(10000);
            }
            $chunk = stream_get_contents($pool['pipes'][$i][1]);
            if (is_string($chunk) && $chunk !== '') {
                $out .= $chunk;
            }
            fclose($pool['pipes'][$i][1]);
            $closeCode = (int)proc_close($proc);
            // 若首次终态缺失（或超时终止），回退取 proc_close 的退出码；双 -1 则保持 -1
            $code = ($exitCode !== null && $exitCode >= 0) ? $exitCode : $closeCode;
            if ($timedOut) {
                $out .= "\n[WORKER TIMEOUT after {$pool['timeout']}s]";
                $code = -1;
            }
            $results[$i] = array('out' => $out, 'code' => $code);
            if (isset($pool['files'][$i])) {
                @unlink($pool['files'][$i]);
            }
        }
        return $results;
    }

    /**
     * 同步收割的并行 worker 池快捷入口（spawn + collect）
     *
     * @param array $bodies 各 worker PHP 代码体
     * @param array $args 可选命令行参数数组
     * @param float $timeout 收割超时秒数
     * @return array 各 worker array('out', 'code')
     */
    public static function runWorkers(array $bodies, array $args = array(), $timeout = 30)
    {
        return self::collectWorkers(self::spawnWorkers($bodies, $args, $timeout));
    }

    /**
     * 就绪屏障：轮询等待全部标记文件出现（替代固定 usleep——Windows 进程派生
     * 较慢或高负载 CI 下仍保证确定性同步点）
     *
     * @param array $files 标记文件路径列表
     * @param float $timeout 最长等待秒数
     * @return bool 全部出现为 true，超时未齐为 false
     */
    public static function waitFiles(array $files, $timeout = 5)
    {
        $deadline = microtime(true) + $timeout;
        while (true) {
            $all = true;
            foreach ($files as $f) {
                if (!file_exists($f)) {
                    $all = false;
                    break;
                }
            }
            if ($all) {
                return true;
            }
            if (microtime(true) > $deadline) {
                return false;
            }
            usleep(10000);
        }
    }

    /**
     * worker 进程引导包装：注入 tplDir 变量 + siteConf 重建 + Template.php require
     * （独立进程不继承父进程内存态，须显式重建；供 nowdoc worker 代码体复用）
     *
     * @param string $tplDir 模板目录（须含尾部分隔符）
     * @param string $bodyCode worker 代码体（可读取 $tplDir / $argv）
     * @return string 完整 worker 代码体
     */
    public static function workerBody($tplDir, $bodyCode)
    {
        return "\$tplDir = " . var_export($tplDir, true) . ";\n"
            . "\$GLOBALS['siteConf'] = array('tplBaseDir' => " . var_export(dirname($tplDir), true)
            . ", 'tplCacheBaseDir' => " . var_export($tplDir . 'cache/', true)
            . ", 'tplDir' => " . var_export($tplDir, true) . ");\n"
            . "require_once " . var_export(self::baseDir() . '/Template.php', true) . ";\n"
            . $bodyCode;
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
