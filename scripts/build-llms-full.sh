#!/bin/bash
# llms-full.txt 生成器：拼接全部文档为单文件（AI 一次性摄取）
# 用法：bash scripts/build-llms-full.sh [输出路径]
# 纪律：llms-full.txt 由本脚本生成，禁止手工编辑（DocAsTest 同步测试把关）
set -e
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
# 可选第 2 参数：源文档根目录覆盖（供发版完整性门禁对任意 commit 的树
# 重生成校验用；缺省 = 本仓工作区，行为不变）
ROOT="${2:-$ROOT}"
OUT="${1:-$ROOT/llms-full.txt}"
{
  echo "# Zandy PHP Template Engine — 完整文档（llms-full.txt）"
  echo ""
  echo "> 本文件由 scripts/build-llms-full.sh 自动生成——请勿手工编辑。"
  echo "> 源文档变更后重新生成：bash scripts/build-llms-full.sh"
  echo ""
  cat "$ROOT/llms.txt"
  for doc in syntax extensions api usage security performance loop cheatsheet cookbook editor; do
    f="$ROOT/docs/$doc.md"
    [ -f "$f" ] || continue
    echo ""
    echo "---"
    echo ""
    cat "$f"
  done
} > "$OUT"
echo "已生成 $OUT（$(wc -l < "$OUT" | tr -d ' ') 行）"
