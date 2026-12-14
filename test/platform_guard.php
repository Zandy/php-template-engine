<?php
/**
 * 跨平台测试平台守卫（test/platform_guard.php）
 *
 * Windows CI 收口用：POSIX 专属语义（fork 系并发 / chmod 权限位）在
 * Windows 上不可用或语义不同——相关套件统一走本守卫跳过（symlink 单点
 * 由用例内自跳过覆盖；skipped ≠ failed，矩阵绿灯 = 剩余用例真实通过）。
 *
 * 用法（套件文件内）：
 *   require_once __DIR__ . '/platform_guard.php';
 *   // runAll() 开头：if (zpte_platform_guard_skip('原因')) { return $this->summary('套件名'); }
 *
 * 判定：PHP_OS_FAMILY（7.2+）→ Windows；更老版本按 PHP_OS 前缀 WIN 判定。
 */

if (!function_exists('zpte_platform_guard_is_windows')) {
    /**
     * 当前运行平台是否为 Windows
     * @return bool
     */
    function zpte_platform_guard_is_windows()
    {
        if (defined('PHP_OS_FAMILY')) {
            return PHP_OS_FAMILY === 'Windows';
        }
        return strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';
    }
}

if (!function_exists('zpte_platform_guard_skip')) {
    /**
     * Windows 平台跳过判定（CLI 直跑测试套件无 markTestSkipped——打印 SKIP 后由调用方返回）
     * @param string $reason 跳过原因（进输出，可读性优先）
     * @return bool true = 应跳过
     */
    function zpte_platform_guard_skip($reason)
    {
        if (!zpte_platform_guard_is_windows()) {
            return false;
        }
        echo "[SKIP] Windows 平台跳过（{$reason}）——本套件依赖 POSIX 专属语义\n";
        return true;
    }
}
