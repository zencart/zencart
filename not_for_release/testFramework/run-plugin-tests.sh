#!/usr/bin/env bash

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
DRY_RUN=0
PLUGIN_FILTER=""
SUITE_FILTER=""
REQUIRED_GROUP=""
LIST=0
LINE=""
CLI_FILTER=""
FILES_GIVEN=0
declare -a PHPUNIT_ARGS=()
declare -a TEST_FILES=()

file_has_group() {
    local file="$1"
    local group="$2"

    grep -Eq "^[[:space:]]*\*[[:space:]]+@group[[:space:]]+${group}([[:space:]]|$)" "$file" \
        || grep -Eq "^[[:space:]]*#\[[^]]*Group\(['\"]${group}['\"]\)\]" "$file"
}

usage() {
    cat <<EOF
Usage: $(basename "$0") [--dry-run] [--plugin <name>] [--suite <Unit|Feature|FeatureStore|FeatureAdmin>] [--require-group <group>] [--zc <2.1|2.2|3.x>] [--list] [--files <text>] [phpunit-args...]

Discovers and runs plugin-local tests for one Zen Cart version under:
  zc_plugins/<PluginName>/<version>/tests/<zc>/Unit
  zc_plugins/<PluginName>/<version>/tests/<zc>/Feature

<zc> comes from includes/version.php unless --zc is given. FeatureAdmin and
FeatureStore narrow Feature to the tests that do, or do not, extend an admin
test case. --list prints the matching files instead of running them. --files picks
files by path; without it, a PHPUnit --filter does that too.

Examples:
  composer tests-plugin -- --dry-run
  composer tests-plugin -- --plugin gdpr-dsar
  composer tests-plugin -- --plugin gdpr-dsar --suite FeatureAdmin
  composer tests-plugin -- --plugin gdpr-dsar --require-group plugin-filesystem --group plugin-filesystem
EOF
}

extract_cli_filter() {
    for ((i = 0; i < ${#PHPUNIT_ARGS[@]}; i++)); do
        if [ "${PHPUNIT_ARGS[$i]}" = "--filter" ] && [ $((i + 1)) -lt ${#PHPUNIT_ARGS[@]} ]; then
            CLI_FILTER="${PHPUNIT_ARGS[$((i + 1))]}"
            return
        fi

        if [[ "${PHPUNIT_ARGS[$i]}" == --filter=* ]]; then
            CLI_FILTER="${PHPUNIT_ARGS[$i]#--filter=}"
            return
        fi
    done
}

matches_filter() {
    local file="$1"
    local requested_filter="$2"

    if [ -z "$requested_filter" ]; then
        return 0
    fi

    local name="${file##*/}"
    local stem="${name%.php}"
    [ "$name" = "$requested_filter" ] || [ "$stem" = "$requested_filter" ] || [[ "$file" == *"$requested_filter"* ]]
}

matches_required_group() {
    local file="$1"

    if [ -z "$REQUIRED_GROUP" ]; then
        return 0
    fi

    file_has_group "$file" "$REQUIRED_GROUP"
}

detect_line() {
    local version_file="$ROOT_DIR/includes/version.php"
    local major=""
    local minor=""

    if [ -f "$version_file" ]; then
        major="$(sed -n "s/.*'PROJECT_VERSION_MAJOR', *'\([0-9]*\).*/\1/p" "$version_file")"
        minor="$(sed -n "s/.*'PROJECT_VERSION_MINOR', *'\([0-9]*\).*/\1/p" "$version_file")"
    fi

    if [ -z "$major" ] || [ -z "$minor" ]; then
        printf '3.x'
        return
    fi

    # Every 3.x release shares the 3.x folder.
    if [ "$major" -eq 3 ]; then
        printf '3.x'
        return
    fi

    printf '%s.%s' "$major" "$minor"
}

is_admin_test() {
    grep -Eq 'extends[[:space:]]+[A-Za-z0-9_\\]*TestCaseAdmin' "$1"
}

list_suite_candidates() {
    local suite="$1"
    local folder="$suite"
    local file

    if [ "$suite" = "FeatureAdmin" ] || [ "$suite" = "FeatureStore" ]; then
        folder="Feature"
    fi

    while IFS= read -r file; do
        if [ "$suite" = "FeatureAdmin" ] && ! is_admin_test "$file"; then
            continue
        fi
        if [ "$suite" = "FeatureStore" ] && is_admin_test "$file"; then
            continue
        fi

        printf '%s\n' "$file"
    done < <(find "$ROOT_DIR/zc_plugins" -path "*/tests/${LINE}/${folder}/*Test.php" -type f)
}

discover_suite_files() {
    local suite="$1"
    local search_root="$ROOT_DIR/zc_plugins"

    if [ ! -d "$search_root" ]; then
        return
    fi

    while IFS= read -r file; do
        if [ -n "$PLUGIN_FILTER" ] && [[ "$file" != "$ROOT_DIR/zc_plugins/$PLUGIN_FILTER/"* ]]; then
            continue
        fi

        if ! matches_filter "$file" "$CLI_FILTER"; then
            continue
        fi

        if ! matches_required_group "$file"; then
            continue
        fi

        printf '%s\n' "$file"
    done < <(list_suite_candidates "$suite" | sort)
}

discover_files() {
    local suites=()

    if [ -n "$SUITE_FILTER" ]; then
        suites=("$SUITE_FILTER")
    else
        suites=("Unit" "Feature")
    fi

    for suite in "${suites[@]}"; do
        discover_suite_files "$suite"
    done
}

describe_test_file() {
    local file="$1"
    local relative="${file#$ROOT_DIR/}"
    local remainder="${relative#zc_plugins/}"
    local plugin="${remainder%%/*}"
    remainder="${remainder#*/}"
    local version="${remainder%%/*}"
    remainder="${remainder#*/tests/}"
    local suite="${remainder%%/*}"
    remainder="${remainder#*/}"
    suite="$suite/${remainder%%/*}"
    local test_file="${file##*/}"

    printf '%s %s %s %s' "$plugin" "$version" "$suite" "$test_file"
}

load_discovered_files() {
    TEST_FILES=()

    while IFS= read -r test_file; do
        TEST_FILES+=("$test_file")
    done < <(discover_files)
}

while [ "$#" -gt 0 ]; do
    case "$1" in
        --help|-h)
            usage
            exit 0
            ;;
        --dry-run)
            DRY_RUN=1
            shift
            ;;
        --plugin)
            PLUGIN_FILTER="${2:-}"
            shift 2
            ;;
        --plugin=*)
            PLUGIN_FILTER="${1#--plugin=}"
            shift
            ;;
        --suite)
            SUITE_FILTER="${2:-}"
            shift 2
            ;;
        --suite=*)
            SUITE_FILTER="${1#--suite=}"
            shift
            ;;
        --require-group)
            REQUIRED_GROUP="${2:-}"
            shift 2
            ;;
        --require-group=*)
            REQUIRED_GROUP="${1#--require-group=}"
            shift
            ;;
        --list)
            LIST=1
            shift
            ;;
        --files)
            CLI_FILTER="${2:-}"
            FILES_GIVEN=1
            shift 2
            ;;
        --zc)
            LINE="${2:-}"
            shift 2
            ;;
        --zc=*)
            LINE="${1#--zc=}"
            shift
            ;;
        *)
            PHPUNIT_ARGS+=("$1")
            shift
            ;;
    esac
done

case "$SUITE_FILTER" in
    ""|"Unit"|"Feature"|"FeatureAdmin"|"FeatureStore")
        ;;
    *)
        echo "Invalid plugin test suite: $SUITE_FILTER" >&2
        exit 1
        ;;
esac

if [ -z "$LINE" ]; then
    LINE="$(detect_line)"
fi

if ! [[ "$LINE" =~ ^[0-9]+\.([0-9]+|x)$ ]]; then
    echo "Invalid Zen Cart version: $LINE" >&2
    exit 1
fi

[ "$FILES_GIVEN" -eq 1 ] || extract_cli_filter
load_discovered_files

if [ "$LIST" -eq 1 ]; then
    for file in "${TEST_FILES[@]+"${TEST_FILES[@]}"}"; do
        printf '%s\n' "$file"
    done
    exit 0
fi

if [ "${#TEST_FILES[@]}" -eq 0 ]; then
    echo "No plugin-local test files matched." >&2
    exit 1
fi

if [ "$DRY_RUN" -eq 1 ]; then
    echo "RUN   [plugin-local] phpunit (dry run)"
    for file in "${TEST_FILES[@]+"${TEST_FILES[@]}"}"; do
        echo "DRY   [plugin-local] $(describe_test_file "$file")"
    done
    exit 0
fi

# PHPUnit writes this report only when a run finishes. Code that calls exit() during a test ends
# the process early, on PHPUnit 9 with a successful status.
REPORT="$(mktemp)"
trap 'rm -f "$REPORT"' EXIT

selection=0
runs_tests=1
for argument in "${PHPUNIT_ARGS[@]+"${PHPUNIT_ARGS[@]}"}"; do
    case "$argument" in
        --filter|--filter=*|--group|--group=*|--exclude-group|--exclude-group=*) selection=1 ;;
        --list-*|--help|--version) runs_tests=0 ;;
    esac
done

for file in "${TEST_FILES[@]+"${TEST_FILES[@]}"}"; do
    echo "RUN   [plugin-local] $(describe_test_file "$file")"
    : > "$REPORT"
    status=0
    "$ROOT_DIR/vendor/bin/phpunit" "${PHPUNIT_ARGS[@]+"${PHPUNIT_ARGS[@]}"}" --log-junit "$REPORT" "$file" || status=$?
    # PHPUnit 10 and later fail a file with no test matching --filter or a group option. The other files still run.
    if [ "$status" -eq 1 ] && [ "$selection" -eq 1 ] && [ -s "$REPORT" ] && ! grep -q '<testcase' "$REPORT"; then
        continue
    fi
    [ "$status" -eq 0 ] || exit "$status"
    if [ "$runs_tests" -eq 1 ] && [ ! -s "$REPORT" ]; then
        echo "PHPUnit did not finish ${file}: did the code under test call exit()?" >&2
        exit 1
    fi
done
