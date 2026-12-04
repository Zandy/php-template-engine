<?php
/**
 * 静态卫生检查（v1.17.1）
 *
 * 缺陷类：PHP 变量名允许字节 0x80–0xFF，中文紧跟在 "$var" 后会被并进变量名。
 * 例："$want（实际" 实际解析为变量 $want（实际 → 插值丢值 + Undefined variable。
 * 本套件用 token_get_all 扫描全仓 PHP，发现非 ASCII 变量名即失败。
 *
 * 不扫 .git / vendor / node_modules / .superpowers（历史工作区）。
 */
require_once __DIR__ . '/lib/TestKit.php';

class StaticHygieneTest extends TestKit
{
    public function run()
    {
        $root = self::baseDir();
        $violations = array();
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || substr($file->getFilename(), -4) !== '.php') {
                continue;
            }
            $path = $file->getPathname();
            $rel = str_replace('\\', '/', substr($path, strlen($root) + 1));
            foreach (array('.git/', 'vendor/', 'node_modules/', '.superpowers/') as $skip) {
                if (strpos($rel, $skip) === 0) {
                    continue 2;
                }
            }
            $tokens = token_get_all(file_get_contents($path));
            foreach ($tokens as $token) {
                if (is_array($token) && $token[0] === T_VARIABLE && preg_match('/[\x80-\xFF]/', $token[1])) {
                    $violations[] = $rel . ':' . $token[2] . '  ' . $token[1];
                }
            }
        }
        $this->assertTrue(
            count($violations) === 0,
            '全仓无非 ASCII 变量名（PHP 插值吞字缺陷）',
            implode(' | ', array_slice($violations, 0, 10))
        );
        $this->summary('静态卫生');
    }
}

$test = new StaticHygieneTest();
$test->run();
exit($test->fail > 0 ? 1 : 0);
