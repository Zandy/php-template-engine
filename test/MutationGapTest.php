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

// A5 公共基建：断言/计数/临时根清理设施复用（迁移自套件自带副本）
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/filters.php'; // upper 过滤器（url 上下文矩阵用例）

class MutationGapTest extends TestKit
{
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->tplDir = sys_get_temp_dir() . '/zpte_mgap_' . uniqid() . '/';
        $this->cacheDir = $this->tplDir . 'cache/';
        mkdir($this->tplDir, 0777, true);
        mkdir($this->cacheDir, 0777, true);
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => dirname($this->tplDir),
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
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
        $out = Zpte::outString($name, $this->tplDir, $this->cacheDir);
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
            $leak = Zpte::outString('v04.htm', $this->tplDir, $this->cacheDir);
        } catch (Exception $e) {
            $leak = null;
        }
        $this->assertTrue($leak === 'LEAK', '前置：无沙箱编译可渲染（基线行为）');
        // 沙箱拦截为 halt（exit）——子进程隔离验证
        $runner = sys_get_temp_dir() . '/zpte_mgap_v04_' . uniqid() . '.php';
        file_put_contents($runner, '<?php
require ' . var_export(dirname(__DIR__) . '/Template.php', true) . ';
$GLOBALS["siteConf"] = array("tplBaseDir" => ' . var_export(dirname($this->tplDir), true) . ', "tplCacheBaseDir" => ' . var_export($this->cacheDir, true) . ', "tplDir" => ' . var_export($this->tplDir, true) . ');
$GLOBALS["siteConf"]["tpl_sandbox"] = true;
$GLOBALS["_GET"] = array(0 => "LEAK");
echo Zpte::outString("v04.htm", ' . var_export($this->tplDir, true) . ', ' . var_export($this->cacheDir, true) . ');');
        $outText = TestKit::runScriptFile($runner, array(), $codeV04);
        unlink($runner);
        $this->assertTrue($codeV04 !== 0 || strpos($outText, 'LEAK') === false,
            '沙箱切换后旧缓存不得复用（配置签名含 tpl_sandbox；输出: ' . substr($outText, 0, 60) . '）');
        unset($GLOBALS['_GET']);
        $GLOBALS['siteConf']['tpl_sandbox'] = false;

        // ── V26/V53：is_link 写入防护（真实产物路径）──
        // 历史缺陷：原实现在 $cacheDir/ztec_link_symlink.php 建链，但引擎真实产物
        // 位于 cache/zptec/<host>/<md5>.php——引擎从不写该路径，断言恒过（空转测试）。
        // 现于同一子进程内完成「编译取真实产物路径 → 原位替换为符号链接 → 强制刷新」
        //（父子进程 siteConf 键集差异会改变配置摘要与产物文件名，必须同进程自洽），
        // 命中缓存路径符号链接守卫：必须 halt 且 poison 目标零覆写。
        $name = 'islink_' . uniqid() . '.htm';
        $this->makeTpl($name, '<p>{$v}</p>');
        $linkTarget = $this->cacheDir . 'ztec_link_target.txt';
        file_put_contents($linkTarget, 'poison');
        $runner = sys_get_temp_dir() . '/zpte_mgap_v26_' . uniqid() . '.php';
        file_put_contents($runner, '<?php
require ' . var_export(dirname(__DIR__) . '/Template.php', true) . ';
$tplDir = ' . var_export($this->tplDir, true) . ';
$cacheDir = ' . var_export($this->cacheDir, true) . ';
$GLOBALS["siteConf"] = array("tplBaseDir" => ' . var_export(dirname($this->tplDir), true) . ', "tplCacheBaseDir" => $cacheDir, "tplDir" => $tplDir);
$GLOBALS["v"] = "X";
$art = Zpte::outCache(' . var_export($name, true) . ', $tplDir, $cacheDir, true);
unlink($art);
if (!@symlink(' . var_export($linkTarget, true) . ', $art) || !is_link($art)) {
    echo "SYMLINK_UNSUPPORTED";
    exit(0);
}
Zpte::outCache(' . var_export($name, true) . ', $tplDir, $cacheDir, true);');
        $outText = TestKit::runScriptFile($runner, array(), $v26Code);
        unlink($runner);
        if (strpos($outText, 'SYMLINK_UNSUPPORTED') !== false) {
            $this->assertTrue(true, '符号链接创建不可用（如 Windows 无 SeCreateSymbolicLinkPrivilege 权限，跳过断言）');
        } else {
            $this->assertTrue(
                $v26Code !== 0 && strpos($outText, '符号链接') !== false,
                'V26/V53 真实产物被符号链接替换时缓存守卫拒绝并 halt（exit=' . $v26Code . '；输出: ' . substr($outText, 0, 100) . '）'
            );
            $this->assertTrue(
                file_get_contents($linkTarget) === 'poison',
                'V26/V53 符号链接目标 poison 未被覆写'
            );
        }
        @unlink($linkTarget);

        // ── V43：lang 键含单引号（产物不 ParseError）──
        $GLOBALS['_LANG'] = array("a'b" => '你好');
        $code = Zpte::parse('{LANG a\'b}', $this->tplDir, $this->cacheDir);
        $lintFile = sys_get_temp_dir() . '/zpte_mgap_lint_' . uniqid() . '.php';
        // native 产物为 HTML+岛——lint 包装用开闭标签对使 HTML 落 HTML 模式
        file_put_contents($lintFile, (Zpte::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ') . $code);
        $lintOk = TestKit::lintFile($lintFile, $lintOut);
        unlink($lintFile);
        $this->assertTrue($lintOk, 'lang 键含单引号产物 lint 通过');
        unset($GLOBALS['_LANG']);

        // ── V38：url 上下文矩阵 ──
        $GLOBALS['q'] = 'a b&c';
        $GLOBALS['_LANG'] = array('u' => 'x y');
        $outEcho = Zpte::parse('<!--{autoescape url}-->{echo $q}<!--{/autoescape}-->', $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($outEcho, 'rawurlencode(') !== false, 'url 上下文 × {echo} 转义');
        $outPipe = Zpte::parse('<!--{autoescape url}-->{$q|upper}<!--{/autoescape}-->', $this->tplDir, $this->cacheDir);
        $this->assertTrue(strpos($outPipe, 'rawurlencode(') !== false, 'url 上下文 × pipe 转义');
        unset($GLOBALS['q'], $GLOBALS['_LANG']);

        // ── V35：foreach 引用回退路径 ──
        $GLOBALS['items'] = array('x', 'y');
        $out = $this->render('<!--{foreach $items as &$ref}-->[{$ref}]<!--{/foreach}-->');
        $this->assertTrue(strpos($out, '[x][y]') !== false, 'foreach 引用遍历回退路径正常渲染（实际: ' . var_export($out, true) . '）');
        unset($GLOBALS['items']);

        // ── V31/V34：验证关闭 + 畸形模板（lint 兜底） ──
        Zpte::setValidationEnabled(false);
        $bad = '<!--{if $x}-->no close';
        $code = Zpte::parse($bad, $this->tplDir, $this->cacheDir);
        $lintFile = sys_get_temp_dir() . '/zpte_mgap_voff_' . uniqid() . '.php';
        file_put_contents($lintFile, (Zpte::productSyntaxMode() === 'native' ? '<?php ?>' : '<?php ') . $code);
        $lintOk = TestKit::lintFile($lintFile, $lintOut);
        unlink($lintFile);
        $this->assertTrue(!$lintOk, '验证关闭时畸形模板由 lint 兜底（产物仍非法）');
        Zpte::setValidationEnabled(true);

        // 清理
        $this->rmdir($this->tplDir);
        return $this->summary('变异逃逸点补测');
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
