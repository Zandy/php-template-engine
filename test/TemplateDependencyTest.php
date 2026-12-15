<?php
/**
 * 静态模板依赖提取契约（zpte_extract_static_template_deps）测试
 *
 * 守护 E①：从模板源码提取 extends / embed / component / template 的字面量依赖，
 * 屏蔽 literal 块与模板注释，防属性值内 name= 劫持，保序去重——供依赖链联合指纹消费。
 */
require_once __DIR__ . '/../Template.php';
require_once __DIR__ . '/lib/TestKit.php';
require_once __DIR__ . '/../plugins/template-inheritance.php';

class TemplateDependencyTest extends TestKit
{
    public function run()
    {
        $this->assertTrue(function_exists('zpte_extract_static_template_deps'),
            'zpte_extract_static_template_deps 已定义（未加载 component.php 亦可独立使用）');
        if (!function_exists('zpte_extract_static_template_deps')) {
            return $this->summary('静态模板依赖提取');
        }

        // ① 四类指令字面量提取 + 保序去重
        $src = '<!--{extends "layout/base.htm"}-->'
            . '<!--{embed name="card.htm"}-->A<!--{/embed}-->'
            . '<!--{component name="alert.htm" type="info"}-->B<!--{/component}-->'
            . '<!--{template "sub/item.htm" with=["x" => 1]}-->'
            . '<!--{template plain.htm}-->'
            . '<!--{embed name="card.htm"}-->C<!--{/embed}-->';
        $deps = zpte_extract_static_template_deps($src);
        $expected = array(
            array('type' => 'extends', 'name' => 'layout/base.htm'),
            array('type' => 'embed', 'name' => 'card.htm'),
            array('type' => 'component', 'name' => 'alert.htm'),
            array('type' => 'template', 'name' => 'sub/item.htm'),
            array('type' => 'template', 'name' => 'plain.htm'),
        );
        $this->assertEquals($expected, $deps, '四类字面量依赖按首次出现保序去重');

        // ② 单引号 name 与无引号 extends；属性值内 name= 不得劫持
        $src2 = "<!--{extends base.htm}-->"
            . "<!--{embed name='real.htm' title=\"see name='evil.htm'\"}-->x<!--{/embed}-->";
        $this->assertEquals(
            array(
                array('type' => 'extends', 'name' => 'base.htm'),
                array('type' => 'embed', 'name' => 'real.htm'),
            ),
            zpte_extract_static_template_deps($src2),
            '单引号 name 与无引号 extends 正确提取，属性值内 name= 不劫持'
        );

        // ③ literal 块与模板注释内的伪依赖一律屏蔽
        $src3 = '<!--{literal}--><!--{extends "fake_base.htm"}--><!--{embed name="fake_card.htm"}--><!--{/literal}-->'
            . '<!--{* 注释示例 <!--{template "fake_sub.htm"}--> *}-->'
            . '<!--{embed name="real2.htm"}-->ok<!--{/embed}-->';
        $this->assertEquals(
            array(array('type' => 'embed', 'name' => 'real2.htm')),
            zpte_extract_static_template_deps($src3),
            'literal 块与模板注释内的伪依赖不计入'
        );

        // ④ 缺 name 的 embed/component 与空模板安全返回空数组
        $this->assertEquals(array(), zpte_extract_static_template_deps(''), '空模板返回空数组');
        $this->assertEquals(array(), zpte_extract_static_template_deps('<!--{embed}-->x<!--{/embed}-->'),
            '缺 name 的 embed 不产依赖');

        return $this->summary('静态模板依赖提取');
    }
}

$test = new TemplateDependencyTest();
exit($test->run() ? 0 : 1);
