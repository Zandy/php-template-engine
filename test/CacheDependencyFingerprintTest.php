<?php
/**
 * 模板依赖链联合指纹（ZPTE-DEPS-MD5）测试
 *
 * 守护 E②：extends 父模板 / embed / component 骨架 / template 目标（含二级嵌套）
 * 内容变更（含同 mtime 回拨）必须触发引用页重编译；literal 伪依赖不误判失效；
 * 无依赖变更时缓存命中（产物 mtime 不变）；兼容默认与 contentIntegrityCheck 双模式。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/template-inheritance.php';
require_once __DIR__ . '/../plugins/component.php';

class CacheDependencyFingerprintTest extends TestKit
{
    private $root;
    private $tplDir;
    private $cacheDir;

    public function __construct()
    {
        $this->root = self::makeRoot('zpte_dephash_');
        $this->tplDir = $this->root . 'tpl/';
        $this->cacheDir = $this->root . 'cache/';
        $GLOBALS['siteConf'] = array(
            'tplBaseDir' => $this->tplDir,
            'tplCacheBaseDir' => $this->cacheDir,
            'tplDir' => $this->tplDir,
        );
    }

    /** 改写文件内容但回拨 mtime（模拟保留时间戳部署 / 同秒同尺寸边界） */
    private function rewriteKeepMtime($file, $content, $mtime)
    {
        $sameMeta = is_file($file) && filesize($file) === strlen($content);
        file_put_contents($file, $content);
        touch($file, $mtime);
        clearstatcache(true, $file);
        if ($sameMeta) {
            // 同尺寸保留 mtime 改写：与主模板 tplHeadFingerprint 同一 1s 固定窗契约，跨 TTL 确定性检出
            sleep(1);
        }
    }

    public function run()
    {
        $old = time() - 3600;

        // ① extends 父模板变更（同 mtime 回拨）→ 子页重编译
        self::writeTemplate($this->root, 'base.htm', '<html><!--{block name="c"}-->V1<!--{/block}--></html>');
        self::writeTemplate($this->root, 'child.htm', '<!--{extends base.htm}-->');
        touch($this->tplDir . 'base.htm', $old);
        touch($this->tplDir . 'child.htm', $old);
        $this->assertEquals('<html>V1</html>', Zpte::outString('child.htm', $this->tplDir, $this->cacheDir), '前置：extends 首次渲染');
        $childArtifact = Zpte::outCache('child.htm', $this->tplDir, $this->cacheDir);
        $childMtime = filemtime($childArtifact);
        $this->rewriteKeepMtime($this->tplDir . 'base.htm', '<html><!--{block name="c"}-->V2<!--{/block}--></html>', $old);
        $this->assertEquals('<html>V2</html>', Zpte::outString('child.htm', $this->tplDir, $this->cacheDir),
            'E②：extends 父模板内容变更（同 mtime）触发子页重编译');

        // ② embed 骨架变更（同 mtime 回拨）→ 页面重编译
        self::writeTemplate($this->root, 'card.htm', '<div><!--{slot}-->C1<!--{/slot}--></div>');
        self::writeTemplate($this->root, 'page_embed.htm', '<!--{embed name="card.htm"}-->正文<!--{/embed}-->');
        touch($this->tplDir . 'card.htm', $old);
        touch($this->tplDir . 'page_embed.htm', $old);
        $this->assertEquals('<div>正文</div>', Zpte::outString('page_embed.htm', $this->tplDir, $this->cacheDir), '前置：embed 首次渲染');
        $this->rewriteKeepMtime($this->tplDir . 'card.htm', '<section><!--{slot}-->C2<!--{/slot}--></section>', $old);
        $this->assertEquals('<section>正文</section>', Zpte::outString('page_embed.htm', $this->tplDir, $this->cacheDir),
            'E②：embed 骨架内容变更（同 mtime）触发页面重编译');

        // ③ 二级嵌套依赖：骨架内再 embed 子骨架，改最内层 → 顶层页面更新
        self::writeTemplate($this->root, 'leaf.htm', '<b>L1</b>');
        self::writeTemplate($this->root, 'mid.htm', '<!--{embed name="leaf.htm"}--><!--{/embed}-->');
        self::writeTemplate($this->root, 'top.htm', '<!--{embed name="mid.htm"}--><!--{/embed}-->');
        touch($this->tplDir . 'leaf.htm', $old);
        touch($this->tplDir . 'mid.htm', $old);
        touch($this->tplDir . 'top.htm', $old);
        $this->assertEquals('<b>L1</b>', Zpte::outString('top.htm', $this->tplDir, $this->cacheDir), '前置：二级嵌套首次渲染');
        $this->rewriteKeepMtime($this->tplDir . 'leaf.htm', '<b>L2</b>', $old);
        $this->assertEquals('<b>L2</b>', Zpte::outString('top.htm', $this->tplDir, $this->cacheDir),
            'E②：二级嵌套骨架变更递归触发顶层页面重编译');

        // ④ template 指令目标变更 → 页面重编译
        self::writeTemplate($this->root, 'part.htm', 'P1:{$x}');
        self::writeTemplate($this->root, 'page_tpl.htm', '<!--{template part.htm with=["x" => "A"]}-->');
        touch($this->tplDir . 'part.htm', $old);
        touch($this->tplDir . 'page_tpl.htm', $old);
        $this->assertEquals('P1:A', Zpte::outString('page_tpl.htm', $this->tplDir, $this->cacheDir), '前置：template 首次渲染');
        $this->rewriteKeepMtime($this->tplDir . 'part.htm', 'P2:{$x}', $old);
        $this->assertEquals('P2:A', Zpte::outString('page_tpl.htm', $this->tplDir, $this->cacheDir),
            'E②：template 目标内容变更触发页面重编译');

        // ⑤ literal 内伪依赖变更不得误判主页面失效（产物 mtime 不变）
        self::writeTemplate($this->root, 'unused_card.htm', 'UNUSED1');
        self::writeTemplate($this->root, 'page_lit.htm',
            '<!--{literal}--><!--{embed name="unused_card.htm"}--><!--{/literal}-->真实内容');
        touch($this->tplDir . 'unused_card.htm', $old);
        touch($this->tplDir . 'page_lit.htm', $old);
        Zpte::outString('page_lit.htm', $this->tplDir, $this->cacheDir);
        $litArtifact = Zpte::outCache('page_lit.htm', $this->tplDir, $this->cacheDir);
        $litMtime = filemtime($litArtifact);
        $this->rewriteKeepMtime($this->tplDir . 'unused_card.htm', 'UNUSED2', $old);
        clearstatcache(true, $litArtifact);
        Zpte::outString('page_lit.htm', $this->tplDir, $this->cacheDir);
        $this->assertEquals($litMtime, filemtime($litArtifact),
            'literal 内伪依赖变更不触发主页面重编译（产物 mtime 不变）');

        // ⑥ 无依赖变更二次渲染 → 缓存命中（产物 mtime 不变）
        clearstatcache(true, $childArtifact);
        $beforeMtime = filemtime($childArtifact);
        Zpte::outString('child.htm', $this->tplDir, $this->cacheDir);
        clearstatcache(true, $childArtifact);
        $this->assertEquals($beforeMtime, filemtime($childArtifact),
            '无依赖变更时缓存命中（产物 mtime 不变，零性能回退）');

        // ⑦ contentIntegrityCheck 开启模式下骨架变更同样触发重编译
        $GLOBALS['siteConf']['contentIntegrityCheck'] = true;
        self::writeTemplate($this->root, 'strict_card.htm', '<u>S1</u>');
        self::writeTemplate($this->root, 'page_strict.htm', '<!--{embed name="strict_card.htm"}--><!--{/embed}-->');
        touch($this->tplDir . 'strict_card.htm', $old);
        touch($this->tplDir . 'page_strict.htm', $old);
        $this->assertEquals('<u>S1</u>', Zpte::outString('page_strict.htm', $this->tplDir, $this->cacheDir), '前置：严格指纹模式首次渲染');
        $this->rewriteKeepMtime($this->tplDir . 'strict_card.htm', '<u>S2</u>', $old);
        $this->assertEquals('<u>S2</u>', Zpte::outString('page_strict.htm', $this->tplDir, $this->cacheDir),
            'contentIntegrityCheck 模式下骨架变更同样触发重编译');
        unset($GLOBALS['siteConf']['contentIntegrityCheck']);

        // ⑧ 尺寸变化的骨架改写：元数据立即变化，零 TTL 等待即时检出
        self::writeTemplate($this->root, 'fast_card.htm', '<div>F1</div>');
        self::writeTemplate($this->root, 'page_fast.htm', '<!--{embed name="fast_card.htm"}--><!--{/embed}-->');
        touch($this->tplDir . 'fast_card.htm', $old);
        touch($this->tplDir . 'page_fast.htm', $old);
        $this->assertEquals('<div>F1</div>', Zpte::outString('page_fast.htm', $this->tplDir, $this->cacheDir), '前置：快速检出首次渲染');
        $this->rewriteKeepMtime($this->tplDir . 'fast_card.htm', '<div>F2-EXPANDED</div>', $old);
        $this->assertEquals('<div>F2-EXPANDED</div>', Zpte::outString('page_fast.htm', $this->tplDir, $this->cacheDir),
            '尺寸变化的骨架改写零延迟即时检出（无需跨 TTL）');

        return $this->summary('模板依赖链联合指纹');
    }
}

$test = new CacheDependencyFingerprintTest();
$ok = $test->run();
TestKit::cleanupRoots();
exit($ok ? 0 : 1);
