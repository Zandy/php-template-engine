<?php
/**
 * phpdbg 覆盖率采集 harness（PHP 8.6 无 pcov 方案）
 *
 * 用法（phpdbg 下运行）：
 *   phpdbg -qrr scripts/cov-one.php <测试套件> <输出json>
 *
 * 原理：phpdbg_start_oplog 记录行命中；phpdbg_end_oplog 结构
 * {文件: {行: 命中数}}。
 *
 * phpdbg 怪癖：-qrr 下 exit 后 register_shutdown_function 不执行——
 * 因此 token 级把套件顶层 exit 替换为 return（eval 语境下 return
 * 退出脚本体继续落盘；套件内子进程代码字符串里的 exit 不受影响）。
 */
if (PHP_SAPI !== 'phpdbg') {
    fwrite(STDERR, "cov-one: 需在 phpdbg 下运行（phpdbg -qrr scripts/cov-one.php ...）\n");
    exit(2);
}
$suite = isset($argv[1]) ? $argv[1] : '';
$out = isset($argv[2]) ? $argv[2] : '';
if ($suite === '' || $out === '' || !is_file($suite)) {
    fwrite(STDERR, "用法: phpdbg -qrr scripts/cov-one.php <套件.php> <输出json>\n");
    exit(2);
}

// token 级改写：
//   exit → return（仅源码 token；字符串/注释内的 exit 字面不动）
//   __DIR__ → 套件所在目录字面量（eval 语境 __DIR__ 指向 harness）
$src = file_get_contents($suite);
$tokens = token_get_all($src);
$suiteDir = dirname($suite);
$code = '';
foreach ($tokens as $t) {
    if (is_array($t)) {
        if ($t[0] === T_EXIT) {
            $code .= 'return';
        } elseif ($t[0] === T_DIR) {
            $code .= "'" . $suiteDir . "'";
        } else {
            $code .= $t[1];
        }
    } else {
        $code .= $t;
    }
}

phpdbg_start_oplog();
try {
    eval('?>' . $code);
} catch (Throwable $e) {
    // 套件异常不阻断落盘（采集的是已执行路径）
}
$d = phpdbg_end_oplog();
// 结构 {文件: {行: 命中}}——只保留引擎主文件
$filtered = array();
foreach ((array)$d as $file => $lines) {
    if (is_array($lines) && substr($file, -12) === 'Template.php') {
        $filtered[$file] = $lines;
    }
}
    // 已知边界：个别套件数据量大时 phpdbg 8.6 的 oplog 清理段错误
    // （退出码 139）——该套件采集失败跳过，不影响其余套件
    @file_put_contents($out, json_encode($filtered));
