<?php
/**
 * v1.21.0 反转批 A1：双名等价验收测试
 *
 * 锁定契约（compat 存续期，用户口径「Zandy_Template 与 Zpte 等同使用」）：
 * 1. Zpte 全部 public 静态方法经旧名 Zandy_Template:: 全量可调（反射枚举，
 *    is_callable + 参数个数一致）；
 * 2. ZpteEngine 全部 public 方法在旧名 Zandy_Template_Engine 上存在，且
 *    声明类 = ZpteEngine（class_alias 指向真身，非复制实现）；
 * 3. 旧名→新名 is_a 成立（Zandy_Template→Zpte 与四辅助类全对）；
 * 4. 九个 ZANDY_TEMPLATE_* 常量与 ZPTE_* 同值（compat 镜像）；
 * 5. 实例工厂与 catch 等价：engine() 双名返回 ZpteEngine；抛 ZpteError
 *    可被 catch (Zandy_Template_Error) 捕获且载荷完整；
 * 6. 文件级自守卫：同进程双重 include 整块跳过（条件壳），无 fatal、类面不变；
 * 7. 撞名口径（子进程实证）：真身名撞名 → 受控 die 输出中文诊断；
 *    旧名撞名 → PHP 警告、宿主保留自己的类、引擎不 fatal；
 *    宿主预定义保留标记 ZPTE_LOADED → 受控拒载（防静默半加载）；
 * 8. 旧序列化载荷（含旧类名）经 compat 别名正常反序列化；
 * 9. 在场检测：compat 缺席（A2 剥层演练路径）时旧名侧断言自动跳过，
 *    新名侧照跑——保证「剥掉 compat 跑全量」与本测试共存。
 */

require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';

class DualNameEquivalenceTest extends TestKit
{
    /** @var bool compat 区是否在场（A2 剥层演练路径为 false） */
    private $compat = true;
    /** @var int 因 compat 缺席而跳过的旧名侧断言计数 */
    private $skippedOld = 0;

    public function runAll()
    {
        echo "========================================\n";
        echo "ZPTE 双名等价验收测试（v1.21.0 反转批 A1）\n";
        echo "========================================\n\n";

        $this->compat = class_exists('Zandy_Template', false);
        $this->assertTrue(defined('ZPTE_LOADED'), '引擎自守卫标记 ZPTE_LOADED 已定义');

        $this->testStaticEquivalence();
        $this->testInstanceRealclass();
        $this->testIsaPairs();
        $this->testConstantsMirror();
        $this->testFactoryAndCatch();
        $this->testDoubleInclude();
        $this->testCollisionSubprocess();
        $this->testLegacySerializedPayload();

        if (!$this->compat) {
            $this->assertTrue(true, 'compat 缺席（A2 剥层演练路径）：旧名侧断言跳过 '
                . $this->skippedOld . ' 项，新名侧照跑');
        }

        $ok = $this->summary('双名等价验收');
        return $ok;
    }

    /** 1. 静态方法双名等价（反射枚举，public static 全量） */
    public function testStaticEquivalence()
    {
        $rm = new ReflectionClass('Zpte');
        $statics = array();
        foreach ($rm->getMethods(ReflectionMethod::IS_STATIC) as $r) {
            if ($r->isPublic()) {
                $statics[] = $r->getName();
            }
        }
        foreach ($statics as $m) {
            $this->assertTrue(is_callable(array('Zpte', $m)), "新名 Zpte::$m 可调");
            if (!$this->compat) {
                $this->skippedOld++;
                continue;
            }
            $this->assertTrue(is_callable('Zandy_Template::' . $m), "旧名 Zandy_Template::$m 可调");
            $rNew = new ReflectionMethod('Zpte', $m);
            $rOld = new ReflectionMethod('Zandy_Template', $m);
            $this->assertTrue($rNew->getNumberOfParameters() === $rOld->getNumberOfParameters(), "Zpte::$m 参数个数双名一致");
        }
        $this->assertTrue(count($statics) >= 70, '静态方法全量枚举非空（实测 ' . count($statics) . '）');
    }

    /** 2. 实例方法真身指向（alias 声明类 = ZpteEngine，非复制） */
    public function testInstanceRealclass()
    {
        foreach (get_class_methods('ZpteEngine') as $m) {
            if (!$this->compat) {
                $this->skippedOld++;
                continue;
            }
            $this->assertTrue(method_exists('Zandy_Template_Engine', $m), "旧名 Zandy_Template_Engine::$m 存在");
            $r = new ReflectionMethod('Zandy_Template_Engine', $m);
            $this->assertTrue($r->getDeclaringClass()->getName() === 'ZpteEngine', "旧名 $m 声明类=ZpteEngine（alias 指向真身）");
        }
    }

    /** 3. is_a 与别名指向 */
    public function testIsaPairs()
    {
        $pairs = array(
            array('Zandy_Template', 'Zpte'),
            array('Zandy_Template_Engine', 'ZpteEngine'),
            array('Zandy_Template_Error', 'ZpteError'),
            array('Zandy_Template_RuntimeException', 'ZpteRuntimeException'),
            array('Zandy_Template_SandboxPolicy', 'ZpteSandboxPolicy'),
        );
        foreach ($pairs as $p) {
            if (!$this->compat) {
                $this->skippedOld++;
                continue;
            }
            $this->assertTrue(is_a($p[0], $p[1], true), "is_a($p[0] → $p[1])");
            $this->assertTrue((new ReflectionClass($p[0]))->getName() === $p[1], "$p[0] 别名指向真身 $p[1]");
        }
    }

    /** 4. 常量镜像同值 ×9 */
    public function testConstantsMirror()
    {
        $consts = array(
            'ZPTE_CACHE_MOD_PHPC', 'ZPTE_CACHE_MOD_HTML', 'ZPTE_CACHE_MOD_EVAL', 'ZPTE_CACHE_MOD_HTML_CONTENTS',
            'ZPTE_DELIMITER_LOGIC_LEFT', 'ZPTE_DELIMITER_LOGIC_RIGHT', 'ZPTE_DELIMITER_VAR_LEFT', 'ZPTE_DELIMITER_VAR_RIGHT',
            'ZPTE_COMPILER_VERSION',
        );
        foreach ($consts as $c) {
            $old = 'ZANDY_TEMPLATE_' . substr($c, 5);
            $this->assertTrue(defined($c), "$c 已定义");
            if (!$this->compat) {
                $this->skippedOld++;
                continue;
            }
            $this->assertTrue(defined($old), "$old 已定义");
            $this->assertTrue(constant($c) === constant($old), "$old 与 $c 同值");
        }
    }

    /** 5. 实例工厂与 catch 等价 */
    public function testFactoryAndCatch()
    {
        $e = Zpte::engine(array());
        $this->assertTrue($e instanceof ZpteEngine, 'Zpte::engine() 返回 ZpteEngine 实例');
        if (!$this->compat) {
            $this->skippedOld += 3;
            return;
        }
        $e2 = Zandy_Template::engine(array());
        $this->assertTrue($e2 instanceof ZpteEngine, '旧名 engine() 同样返回 ZpteEngine 实例');
        $thrown = false;
        try {
            throw new ZpteError('A1 捕获等价探针', 'ZPTE001');
        } catch (Zandy_Template_Error $caught) {
            $thrown = true;
            $this->assertTrue($caught->zpteCode === 'ZPTE001', '经旧名 catch 捕获且载荷完整');
        }
        $this->assertTrue($thrown, 'ZpteError 可被 catch (Zandy_Template_Error) 捕获');
    }

    /** 6. 双重 include 整块跳过（同进程二次 require，类面不变） */
    public function testDoubleInclude()
    {
        $before = get_class_methods('Zpte');
        require __DIR__ . '/../Template.php'; // 第二次到达条件壳整块跳过
        $this->assertTrue(get_class_methods('Zpte') === $before, '双重 include 后类面不变（条件壳整块跳过无副作用）');
    }

    /** 子进程执行引擎场景：代码体落临时文件、php 直跑——零 shell 元字符，POSIX/Windows 一致 */
    private function runEngineSubprocess($bodyPhp)
    {
        $f = tempnam(sys_get_temp_dir(), 'zpte_a1_');
        file_put_contents($f, "<?php\n" . $bodyPhp . "\n");
        $out = array(); $code = 0;
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f) . ' 2>&1', $out, $code);
        unlink($f);
        return array(implode("\n", $out), $code);
    }

    /** 7. 撞名口径（子进程实证） */
    public function testCollisionSubprocess()
    {
        // 7a. 真身名撞名 → 受控 die 中文诊断（引擎拒绝加载，绝不让宿主类顶替引擎）
        list($text, $code) = $this->runEngineSubprocess('class Zpte {} require ' . var_export(__DIR__ . '/../Template.php', true) . ';');
        $this->assertTrue(strpos($text, '请将宿主侧类改名后重试') !== false, '真身撞名 → 受控 die 输出中文诊断');

        // 7c. 宿主预定义引擎保留标记 ZPTE_LOADED → 受控拒载（防静默半加载）
        list($text3, $code3) = $this->runEngineSubprocess('define("ZPTE_LOADED", true); require ' . var_export(__DIR__ . '/../Template.php', true) . '; echo "NOT-REACHED";');
        $this->assertTrue(strpos($text3, '请移除外部定义后重试') !== false, '宿主预定义保留标记 → 受控拒载输出中文诊断');
        $this->assertTrue(strpos($text3, 'NOT-REACHED') === false, '受控拒载后不继续执行（无静默半加载）');

        // 7b. 旧名撞名 → PHP 警告、宿主保留自己的类、不 fatal
        list($text2, $code2) = $this->runEngineSubprocess('class Zandy_Template_Error {} require ' . var_export(__DIR__ . '/../Template.php', true) . '; echo class_exists("Zandy_Template_Error", false) ? "HOST_KEPT" : "HOST_LOST";');
        $this->assertTrue(strpos($text2, 'HOST_KEPT') !== false, '旧名撞名 → 宿主保留自己的类（引擎不 fatal）');
    }

    /** 9. 旧序列化载荷兼容（v1.20.x 时代串含旧类名，compat 期反序列化等同） */
    public function testLegacySerializedPayload()
    {
        if (!$this->compat) { $this->skippedOld++; return; } // 剥层路径：compat 已删，旧名载荷不再支持（在场检测，同契约 8）
        $s = serialize(new ZpteEngine(array()));
        $legacy = str_replace('O:10:"ZpteEngine"', 'O:21:"Zandy_Template_Engine"', $s);
        $o = unserialize($legacy);
        $this->assertTrue($o instanceof ZpteEngine, '旧类名序列化载荷反序列化 → ZpteEngine 实例（compat 别名解析）');
    }
}

// 运行测试
if (php_sapi_name() === 'cli') {
    $test = new DualNameEquivalenceTest();
    $result = $test->runAll();
    exit($result ? 0 : 1);
}
