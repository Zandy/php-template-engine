#!/bin/bash
# A2 strip rehearsal (v1.21 inversion batch): remove the compat region from
# Template.php and run the full test suite on the stripped copy.
#
# Proves the promise "the Zandy_Template compat layer can be deleted at any
# time" - ANY functional dependency on the compat region (classes, constants,
# marker, emitted-artifact guards) turns this red. exit 0 = the compat block
# is genuinely removable; non-zero = leftover dependency, clean it up first.
#
# Mechanism: copy the working tree to a temp dir (excluding VCS internals,
# the repo internal config dir, docs/research, node_modules,
# benchmarks/vendor, example artifact caches - the main suite does not need
# them), strip the [COMPAT-BEGIN]..[COMPAT-END] region from the copy's
# Template.php, then run test/run_tests.sh inside the copy (same suite,
# same assertions as main CI).
#
# The A1 dual-name test (test/DualNameEquivalenceTest.php) has presence
# detection: on the stripped path its old-name assertions auto-skip and the
# new-name side runs fully - so this rehearsal coexists with the suite.
#
# Usage: bash scripts/check-compat-removal.sh
# Note: commit your changes first if you want the rehearsal to match HEAD
# (the rehearsal copies the working tree as-is, uncommitted edits included).
# Runtime messages are ASCII-only (multibyte bytes corrupted under set -u).
set -u
cd "$(dirname "$0")/.."
TOP="$(pwd)"
STRIP="$(mktemp -d "${TMPDIR:-/tmp}/zpte_strip_XXXXXX")"
trap 'rm -rf "$STRIP"' EXIT

echo "-- [1/3] assemble rehearsal copy: $STRIP"
if command -v rsync >/dev/null 2>&1; then
    rsync -a \
        --exclude='.git/' --exclude='.open*' --exclude='docs/research/' \
        --exclude='node_modules/' --exclude='benchmarks/vendor/' \
        --exclude='examples/cachezptec/' --exclude='*.log' \
        "$TOP"/ "$STRIP"/ || { echo "copy failed"; exit 1; }
else
    (cd "$TOP" && tar -cf - --exclude='.git' --exclude='.open*' \
        --exclude='docs/research' --exclude='node_modules' \
        --exclude='benchmarks/vendor' --exclude='examples/cachezptec' \
        .) | (cd "$STRIP" && tar -xf -) || { echo "copy failed"; exit 1; }
fi

echo "-- [2/3] strip compat region from the copy's Template.php"
if sed --version >/dev/null 2>&1; then
    sed -i "/\[COMPAT-BEGIN\]/,/\[COMPAT-END\]/d" "$STRIP/Template.php"          # GNU
else
    sed -i '' "/\[COMPAT-BEGIN\]/,/\[COMPAT-END\]/d" "$STRIP/Template.php"       # BSD/macOS
fi
if grep -q 'COMPAT-BEGIN' "$STRIP/Template.php"; then
    echo "strip failed: compat markers still present in the copy"
    exit 1
fi
php -l "$STRIP/Template.php" || { echo "syntax error after strip"; exit 1; }

echo "-- [3/3] run the full suite inside the copy"
cd "$STRIP/test" || exit 1
if bash run_tests.sh; then
    echo "-- A2 rehearsal PASS: the compat region is removable (proof of deletability)"
    exit 0
fi
echo "-- A2 rehearsal FAIL: functional dependency on the compat region remains"
exit 1
