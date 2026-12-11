#!/usr/bin/env bash
# Runs each PHPUnit test file in its own process, in parallel, with a per-file timeout.
#
# Usage: tests/scripts/run_parallel_tests.sh [path ...]
#   JOBS=8 TIMEOUT=20 OUT=/tmp/rm-parallel tests/scripts/run_parallel_tests.sh tests/Unit/Repositories
#
# Writes one log per test file to $OUT/logs and prints failing files plus a summary.
set -u
cd "$(dirname "$0")/../.." || exit 1

JOBS="${JOBS:-$(sysctl -n hw.ncpu 2>/dev/null || nproc 2>/dev/null || echo 4)}"
TIMEOUT="${TIMEOUT:-20}"
OUT="${OUT:-${TMPDIR:-/tmp}/rm-parallel-tests}"
[ "$#" -eq 0 ] && set -- tests/Unit tests/Integration tests/Architecture

rm -rf "$OUT" && mkdir -p "$OUT/logs"
export TIMEOUT OUT

run_one() {
    f="$1"
    log="$OUT/logs/$(echo "$f" | tr '/' '_').log"
    # perl alarm provides a portable timeout (macOS has no coreutils `timeout`).
    perl -e 'alarm shift; exec @ARGV' "$TIMEOUT" vendor/bin/phpunit --no-progress --colors=never "$f" > "$log" 2>&1
    rc=$?
    if [ "$rc" -eq 142 ]; then
        echo "TIMEOUT $f" >> "$OUT/status"
    elif [ "$rc" -ne 0 ]; then
        echo "FAIL $f" >> "$OUT/status"
    else
        echo "OK $f" >> "$OUT/status"
    fi
}
export -f run_one

start=$(date +%s)
find "$@" -name '*Test.php' -type f | sort | xargs -P "$JOBS" -I{} bash -c 'run_one "$@"' _ {}
elapsed=$(( $(date +%s) - start ))

touch "$OUT/status"
grep -E '^(FAIL|TIMEOUT)' "$OUT/status" | sort | while read -r state f; do
    echo "== $state $f"
    grep -hE '^[0-9]+\) ' "$OUT/logs/$(echo "$f" | tr '/' '_').log" | sed 's/^/   /'
done

tests=0; errors=0; failures=0
for log in "$OUT"/logs/*.log; do
    line=$(grep -E '^(OK \(|Tests: )' "$log" | tail -1)
    t=$(echo "$line" | sed -nE 's/.*(Tests: |OK \()([0-9]+).*/\2/p')
    e=$(echo "$line" | sed -nE 's/.*Errors: ([0-9]+).*/\1/p')
    fl=$(echo "$line" | sed -nE 's/.*Failures: ([0-9]+).*/\1/p')
    tests=$(( tests + ${t:-0} )); errors=$(( errors + ${e:-0} )); failures=$(( failures + ${fl:-0} ))
done
echo "Files: $(wc -l < "$OUT/status" | tr -d ' ') ok=$(grep -c '^OK' "$OUT/status") fail=$(grep -c '^FAIL' "$OUT/status") timeout=$(grep -c '^TIMEOUT' "$OUT/status")"
echo "Tests: $tests Errors: $errors Failures: $failures Elapsed: ${elapsed}s Logs: $OUT/logs"
grep -qE '^(FAIL|TIMEOUT)' "$OUT/status" && exit 1 || exit 0
