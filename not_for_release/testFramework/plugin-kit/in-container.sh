#!/usr/bin/env bash
# Fed to the runner container by run-plugin-kit.sh.
# Usage: in-container.sh <plugin-name> <version> <all|unit|feature> <file-filter> [phpunit-args...]
# Exits 42 when the file filter matches nothing.

set -euo pipefail

# This script arrives on stdin. Wrapping it in main(), run with stdin closed, stops
# any command in it from reading the rest of the script.
main() {
PLUGIN_NAME="$1"
LINE="$2"
case "$3" in
    unit) suites=(Unit) ;;
    feature) suites=(Feature) ;;
    *) suites=(Unit Feature) ;;
esac
FILES="$4"
shift 4

# With a PHPUnit filter or group of the user's own, a file may rightly have nothing to run.
selection=0
for argument in "$@"; do
    case "$argument" in
        --filter|--filter=*|--group|--group=*|--exclude-group|--exclude-group=*) selection=1 ;;
    esac
done

cd "${ZCKIT_ROOT:-/var/www/html}"

for attempt in $(seq 30); do
    curl -s -o /dev/null http://127.0.0.1/ && break
    sleep 1
done

# Files that web requests create must belong to this user, or the tests and cleanup cannot manage them.
probe="zckit-probe-$$.php"
echo '<?php echo posix_geteuid();' > "$probe"
web_user="$(curl -s "http://127.0.0.1/${probe}" || true)"
rm -f "$probe"
if [ "$web_user" != "$(id -u)" ]; then
    echo "The web server runs as user '${web_user}', not $(id -u)." >&2
    exit 1
fi

runner=(bash not_for_release/testFramework/run-plugin-tests.sh --plugin "$PLUGIN_NAME" --zc "$LINE" --files "$FILES")
ran=0
failed=0
matched=0
output="$(mktemp)"
# PHPUnit may colour its summary line.
colour="($(printf '\033')\[[0-9;]*m)?"
for suite in "${suites[@]}"; do
    if ! "${runner[@]}" --suite "$suite" --dry-run >/dev/null 2>&1; then
        continue
    fi
    ran=$((ran + 1))
    "${runner[@]}" --suite "$suite" "$@" 2>&1 | tee "$output" || failed=1
    # PHPUnit exits successfully when a file yields no tests, which would read as a pass.
    if [ "$selection" -eq 1 ]; then
        ! grep -qE "^${colour}(OK \(|OK, but|Tests: [0-9])" "$output" || matched=1
    elif grep -qE "No tests (found in class|executed)" "$output"; then
        echo "A ${suite} test file ran no tests." >&2
        failed=1
    fi
done
rm -f "$output"

if [ "$ran" -eq 0 ]; then
    echo "No ${LINE} test files matched for ${PLUGIN_NAME}." >&2
    [ -z "$FILES" ] || exit 42
    exit 1
fi

# The tests asked for may be in one suite only, but they must be somewhere.
if [ "$selection" -eq 1 ] && [ "$matched" -eq 0 ]; then
    echo "The filter or group matched no test." >&2
    failed=1
fi

if [ "$failed" -ne 0 ]; then
    for log in logs/myDEBUG*; do
        [ -f "$log" ] || continue
        echo "== ${log}"
        head -20 "$log"
    done
    exit 1
fi
}

main "$@" </dev/null; exit
