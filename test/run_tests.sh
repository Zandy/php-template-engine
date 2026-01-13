#!/bin/bash
# 运行所有单元测试

cd "$(dirname "$0")"

echo "=========================================="
echo "运行 Zandy_Template 单元测试套件"
echo "=========================================="
echo ""

# 运行基本功能测试
echo "1. 运行基本功能测试..."
php BasicFeaturesTest.php
echo ""

# 运行 Loop 功能测试
echo "2. 运行 Loop 功能测试..."
php LoopTest.php
echo ""

# 运行语法检查测试
echo "3. 运行语法检查测试..."
php CheckSyntaxTest.php
echo ""

# 运行 API 方法测试
echo "4. 运行 API 方法测试..."
php ApiMethodsTest.php
echo ""

# 运行变量访问控制测试
echo "5. 运行变量访问控制测试..."
php VariableAccessControlTest.php
echo ""

# 运行边界情况测试
echo "6. 运行边界情况测试..."
php EdgeCasesTest.php
echo ""

# 运行链式测试语法测试
echo "7. 运行链式测试语法测试..."
php ChainedTestSyntaxTest.php
echo ""

# 运行插件系统测试
echo "8. 运行插件系统测试..."
php PluginSystemTest.php
echo ""

# 运行模板继承测试
echo "9. 运行模板继承测试..."
php TemplateInheritanceTest.php
echo ""

# 运行性能测试
echo "10. 运行性能测试..."
php PerformanceTest.php
echo ""

echo "=========================================="
echo "所有测试完成"
echo "=========================================="

