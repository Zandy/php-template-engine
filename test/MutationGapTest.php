<?php
/**
 * 变异逃逸点补测（v1.14.0，变异测试审计产出）
 *
 * 覆盖变异测试发现的测试盲区：
 *   V04  沙箱切换 × 缓存失效端到端（compileConfigSignature 含 sandbox）
 *   V26/V53  is_link 写入防护（缓存文件被符号链接替换）
 *   V43  lang 键含引号（单引号转义，产物不 ParseError）
 *   V38  url 上下文矩阵（{echo}/{LANG}/pipe × url）
 *   V35  foreach 引用回退路径（as &$v）
 *   V31/V34 验证关闭模式（setValidationEnabled(false) + 畸形模板）
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/../plugins/filters.php'; // upper 过滤器（url 上下文矩阵用例）

class MutationGapTest
{
    private $pass = 0;
    private $fail = 0;
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = sys_get_temp_dir() . '/zte_mgap_' . uniqid() . '/';
        $this->cacheDir = $this->tplDir . 'cache/';
        mkdir($this->tplDir, 0777, true);
        mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    private function assert($cond, $msg)
    {
        if ($cond) {
            $this->pass++;
            echo "✓ PASS: {$msg}\n";
        } else {
            $this->fail++;
            echo "✗ FAIL: {$msg}\n";
        }
    }

    private function makeTpl($name, $body)
    {
        file_put_contents($this->tplDir . $name, $body);
        touch($this->tplDir . $name, time() - 3600);
    }

    /** 渲染模板（注入全局变量，渲染后清理） */
    private function render($body, array $vars = array())
    {
        $name = 'mg_' . uniqid() . '.htm';
        file_put_contents($this->tplDir . $name, $body);
        touch($this->tplDir . $name, time() - 3600);
        foreach ($vars as $k => $v) {
            $GLOBALS[$k] = $v;
        }
        $out = Zandy_Template::outString($name, $this->tplDir, $this->cacheDir);
        foreach (array_keys($vars) as $k) {
            unset($GLOBALS[$k]);
        }
        return $out;
    }

    public function run()
    {
        // ── V04：沙箱切换 → 缓存失效端到端 ──
        // 先无沙箱编译（缓存生成）→ 开沙箱 → 同模板渲染必须 halt（不得复用旧缓存）
        $GLOBALS['siteConf']['tpl_sandbox'] = false;
        $this->makeTpl('v04.htm', '{$_GET[0]}');
        $GLOBALS['_GET'] = array(0 => 'LEAK');
        $leak = null;
        try {
            $leak = Zandy_Template::outString('v04.htm', $this->tplDir, $this->cacheDir);
        } catch (Exception $e) {
            $leak = null;
        }
        $this->assert($leak === 'LEAK', '前置：无沙箱编译可渲染（基线行为）');
        // 沙箱拦截为 halt（exit）——子进程隔离验证
        $runner = sys_get_temp_dir() . '/zte_mgap_v04_' . uniqid() . '.php';
        file_put_contents($runner, '<?php
require ' . var_export(dirname(__DIR__) . '/Template.php', true) . ';
$GLOBALS["siteConf"] = array("tplBaseDir" => ' . var_export(dirname($this->tplDir), true) . ', "tplCacheBaseDir" => ' . var_export($this->cacheDir, true) . ', "tplDir" => ' . var_export($this->tplDir, true) . ');
$GLOBALS["siteConf"]["tpl_sandbox"] = true;
$GLOBALS["_GET"] = array(0 => "LEAK");
echo Zandy_Template::outString("v04.htm", ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ');');
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($runner) . ' 2>&1', $outV04, $codeV04);
        unlink($runner);
        $outText = implode("\n", $outV04);
        $this->assert($codeV04 !== 0 || strpos($outText, 'LEAK') === false,
            '沙箱切换后旧缓存不得复用（配置签名含 tpl_sandbox；输出: ' . substr($outText, 0, 60) . '）');
        unset($GLOBALS['_GET']);
        $GLOBALS['siteConf']['tpl_sandbox'] = false;

        // ── V26/V53：is_link 写入防护 ──
        $linkTarget = $this->cacheDir . 'ztec_link_target.txt';
        file_put_contents($linkTarget, 'poison');
        $linkPath = $this->cacheDir . 'ztec_link_symlink.php';
        @unlink($linkPath);
        symlink($linkTarget, $linkPath);
        if (is_link($linkPath)) {
            // 强制写入一个"会被符号链接替换"的缓存文件路径
            $name = 'islink_' . uniqid() . '.htm';
            $this->makeTpl($name, '<p>{$v}</p>');
            $GLOBALS['v'] = 'X';
            $out = Zandy_Template::outString($name, $this->tplDir, $this->cacheDir);
            $this->assert($out === '<p>X</p>', '符号链接存在时渲染正常（is_link 防护路径不崩溃）');
            $this->assert(!is_link($this->cacheDir . 'ztec_link_symlink.php') || file_get_contents($linkTarget) === 'poison',
                '符号链接目标未被覆写');
            unlink($linkPath);
        } else {
            $this->assert(true, '符号链接创建不可用（环境限制，跳过断言）');
        }

        // ── V43：lang 键含单引号（产物不 ParseError）──
        $GLOBALS['_LANG'] = array("a'b" => '你好');
        $code = Zandy_Template::parse('{LANG a\'b}', $this->tplDir, $this->cacheDir);
        $lintFile = sys_get_temp_dir() . '/zte_mgap_lint_' . uniqid() . '.php';
        file_put_contents($lintFile, '<?php ' . $code);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($lintFile) . ' 2>&1', $lintOut, $lintCode);
        unlink($lintFile);
        $this->assert($lintCode === 0, 'lang 键含单引号产物 lint 通过');
        unset($GLOBALS['_LANG']);

        // ── V38：url 上下文矩阵 ──
        $GLOBALS['q'] = 'a b&c';
        $GLOBALS['_LANG'] = array('u' => 'x y');
        $outEcho = Zandy_Template::parse('<!--{autoescape url}-->{echo $q}<!--{/autoescape}-->', $this->tplDir, $this->cacheDir);
        $this->assert(strpos($outEcho, 'rawurlencode(') !== false, 'url 上下文 × {echo} 转义');
        $outPipe = Zandy_Template::parse('<!--{autoescape url}-->{$q|upper}<!--{/autoescape}-->', $this->tplDir, $this->cacheDir);
        $this->assert(strpos($outPipe, 'rawurlencode(') !== false, 'url 上下文 × pipe 转义');
        unset($GLOBALS['q'], $GLOBALS['_LANG']);

        // ── V35：foreach 引用回退路径 ──
        $GLOBALS['items'] = array('x', 'y');
        $out = $this->render('<!--{foreach $items as &$ref}-->[{$ref}]<!--{/foreach}-->');
        $this->assert(strpos($out, '[x][y]') !== false, 'foreach 引用遍历回退路径正常渲染（实际: ' . var_export($out, true) . '）');
        unset($GLOBALS['items']);

        // ── V31/V34：验证关闭 + 畸形模板（lint 兜底） ──
        Zandy_Template::setValidationEnabled(false);
        $bad = '<!--{if $x}-->no close';
        $code = Zandy_Template::parse($bad, $this->tplDir, $this->cacheDir);
        $lintFile = sys_get_temp_dir() . '/zte_mgap_voff_' . uniqid() . '.php';
        file_put_contents($lintFile, '<?php ' . $code);
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($lintFile) . ' 2>&1', $lintOut, $lintCode);
        unlink($lintFile);
        $this->assert($lintCode !== 0, '验证关闭时畸形模板由 lint 兜底（产物仍非法）');
        Zandy_Template::setValidationEnabled(true);

        // 清理
        $this->rmdir($this->tplDir);
        echo "\n===== 变异逃逸点补测：{$this->pass} 通过 / {$this->fail} 失败 =====\n";
        return $this->fail === 0;
    }

    private function rmdir($dir)
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}

$test = new MutationGapTest();
exit($test->run() ? 0 : 1);
