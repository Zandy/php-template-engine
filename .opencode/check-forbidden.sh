#!/bin/bash
# 违禁词门禁（.opencode）：第三方引擎/框架名 + 品牌正名残留双模式
# 用法：
#   bash .opencode/check-forbidden.sh              # 暂存文件扫描（pre-commit 钩子）
#   bash .opencode/check-forbidden.sh --all        # 全仓最新跟踪文件
#   bash .opencode/check-forbidden.sh --range R    # 提交范围：消息（主题+正文）+ 逐提交树（pre-push 钩子）
#   bash .opencode/check-forbidden.sh --history    # 全仓历史审计：最新文件 + 全部消息（主题+正文）+ 每次提交的树
# 词表：.opencode/forbidden-words.txt 两种行形制：
#   裸词          → -iF 忽略大小写字面匹配（竞品名：Twig/Smarty/…）
#   re:前缀正则   → -E 大小写敏感匹配（品牌正名残留：
#                    re:Zing       捕获 CamelCase 复合标识（ZingPlugin/isZingFile/scanZing）
#                    re:\bzing\b   捕获独立小写 zing；
#                    英文 -ize 词族子串（sanitizing/amazing/authorizing）两式均不命中）
# 豁免：门禁与词表文件已在版本控制（内容含违禁词属规则定义），扫描时排除 .opencode/
set -u
TOP=$(git rev-parse --show-toplevel)
WORDS="$TOP/.opencode/forbidden-words.txt"
[ -f "$WORDS" ] || exit 0
LITERAL_FLAG_FILE="$TOP/.opencode/.forbidden-words-literal.txt"
REGEX_LIST="$TOP/.opencode/.forbidden-words-regex.txt"
grep -v '^re:' "$WORDS" > "$LITERAL_FLAG_FILE"
grep '^re:' "$WORDS" | sed 's/^re://' > "$REGEX_LIST"

report() {
    echo "✗ 违禁词门禁命中（第三方引擎/框架名或品牌残留，见 .opencode/forbidden-words.txt）："
    echo "$1" | sed "s/\\\\n/\n/g" | sed "/^\$/d" | head -10
    echo "请改用通用表述或按品牌正名规范修正。"
    exit 1
}

scan_tree() {
    # $1 = rev-list 参数；逐提交树扫描（一次 git grep 多 tree-ish）
    local commits
    commits=$(git rev-list $1 2>/dev/null)
    [ -z "$commits" ] && return 0
    git grep -liF -f "$LITERAL_FLAG_FILE" $commits -- ":(exclude).opencode" 2>/dev/null | head -10
    [ -s "$REGEX_LIST" ] || return 0
    while IFS= read -r RW; do
        [ -n "$RW" ] && git grep -lE "$RW" $commits -- ":(exclude).opencode" 2>/dev/null | head -10
    done < "$REGEX_LIST"
}

scan_msgs() {
    # $1 = git log 范围参数；主题+正文
    git log --format="%h %s%n%b" $1 2>/dev/null | grep -iF -f "$LITERAL_FLAG_FILE" | head -10
    [ -s "$REGEX_LIST" ] || return 0
    while IFS= read -r RW; do
        [ -n "$RW" ] && git log --format="%h %s%n%b" $1 2>/dev/null | grep -E "$RW" | head -10
    done < "$REGEX_LIST"
}

case "${1:-}" in
    --all)
        HITS=""
        LH=$(git ls-files | grep -v '^\.opencode/' | xargs grep -liF -f "$LITERAL_FLAG_FILE" 2>/dev/null)
        [ -n "$LH" ] && HITS="$HITS\n$LH"
        if [ -s "$REGEX_LIST" ]; then
            while IFS= read -r RW; do
                [ -n "$RW" ] || continue
                RH=$(git ls-files | grep -v '^\.opencode/' | xargs grep -lE "$RW" 2>/dev/null)
                [ -n "$RH" ] && HITS="$HITS\n$RH"
            done < "$REGEX_LIST"
        fi
        FNH=$(git ls-files | grep -i zing | head -10)
        [ -n "$FNH" ] && HITS="$HITS\n文件名含 zing:\n$FNH"
        [ -n "$HITS" ] && report "$HITS"
        ;;
    --range)
        MHITS=$(scan_msgs "$2")
        [ -n "$MHITS" ] && report "提交消息（主题/正文）：\n$MHITS"
        THITS=$(scan_tree "$2")
        [ -n "$THITS" ] && report "提交树：\n$THITS"
        ;;
    --history)
        HITS=""
        FH=$(git ls-files | grep -v '^\.opencode/' | xargs grep -liF -f "$LITERAL_FLAG_FILE" 2>/dev/null)
        [ -n "$FH" ] && HITS="$HITS\n$FH"
        MHITS=$(scan_msgs "--all")
        [ -n "$MHITS" ] && HITS="$HITS\n$MHITS"
        THITS=$(scan_tree "--all")
        [ -n "$THITS" ] && HITS="$HITS\n$THITS"
        if [ -n "$HITS" ]; then
            report "$HITS"
        else
            echo "✓ 全仓历史审计通过：最新文件 + 全部消息（主题/正文）+ 每次提交的树，零违禁词"
        fi
        ;;
    *)
        FILES=$(git diff --cached --name-only --diff-filter=ACM | grep -v '^\.opencode/')
        [ -z "$FILES" ] && exit 0
        HITS=""
        LH=$(echo "$FILES" | xargs grep -liF -f "$LITERAL_FLAG_FILE" 2>/dev/null)
        [ -n "$LH" ] && HITS="$HITS\n$LH"
        if [ -s "$REGEX_LIST" ]; then
            while IFS= read -r RW; do
                [ -n "$RW" ] || continue
                RH=$(echo "$FILES" | xargs grep -lE "$RW" 2>/dev/null)
                [ -n "$RH" ] && HITS="$HITS\n$RH"
            done < "$REGEX_LIST"
        fi
        FNH=$(echo "$FILES" | grep -i zing | head -10)
        [ -n "$FNH" ] && HITS="$HITS\n文件名含 zing:\n$FNH"
        [ -n "$HITS" ] && report "$HITS"
        ;;
esac
exit 0
