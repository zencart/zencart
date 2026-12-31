#!/usr/bin/env bash

set -euo pipefail

KIT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FRAMEWORK_DIR="$(dirname "$KIT_DIR")"
CACHE_DIR="${ZCKIT_CACHE_DIR:-${XDG_CACHE_HOME:-$HOME/.cache}/zencart-plugin-kit}"
CORE_REPO="https://github.com/zencart/zencart.git"
CORE_REF=""
PHP_OVERRIDE=""
PLUGIN_DIR=""
NAME=""
LINE=""
DRY_RUN=0
LIST_VERSIONS=0
SKIP_UNTESTED=0
KEEP=0
INTERNAL_NETWORK=true
GATEWAY_MODE=isolated
PHPUNIT_ARGS=()
FILE_FILTER=""
SUITE=all
WORK_DIR=""
CORE_DIR=""
STAGE_DIR=""

usage() {
    cat <<USAGE
Usage: composer plugin-test -- <plugin-dir> [options] [-- phpunit-args...]

Runs an encapsulated plugin's tests against each Zen Cart version it supports, in
Docker. <plugin-dir> is the folder holding manifest.php. Tests are read from
tests/<version>/Unit and tests/<version>/Feature, where <version> is 2.1, 2.2 or 3.x.

  --name <name>      zc_plugins folder name (else tests/plugin-test.php or the path)
  --zc <2.1|2.2|3.x> run one of the plugin's versions only
  --suite <name>     run unit or feature tests only
  --skip-untested    warn about versions with no tests instead of failing
  --filter <text>    run only test files whose path contains this
  --core-ref <ref>   branch or tag to test against (needs --zc)
  --core-repo <url>  core repository or local clone (default: ${CORE_REPO})
  --php <version>    PHP version of the runner image
  --dry-run          show what would run
  --list-versions    print the versions to test, as JSON, and stop
  --keep             leave the core checkout in ${CACHE_DIR} (untrusted: the plugin
                     could write to it)
  --allow-network    let the tests reach the internet
USAGE
}

fail() {
    echo "$*" >&2
    exit 1
}

need_value() {
    [ -n "${2:-}" ] || fail "$1 needs a value."
}

while [ "$#" -gt 0 ]; do
    case "$1" in
        --help|-h) usage; exit 0 ;;
        --name) need_value "$@"; NAME="$2"; shift 2 ;;
        --zc) need_value "$@"; LINE="$2"; shift 2 ;;
        --suite) need_value "$@"; SUITE="$2"; shift 2 ;;
        --filter) need_value "$@"; FILE_FILTER="$2"; shift 2 ;;
        --core-ref) need_value "$@"; CORE_REF="$2"; shift 2 ;;
        --core-repo) need_value "$@"; CORE_REPO="$2"; shift 2 ;;
        --php) need_value "$@"; PHP_OVERRIDE="$2"; shift 2 ;;
        --allow-network) INTERNAL_NETWORK=false; GATEWAY_MODE=nat; shift ;;
        --dry-run) DRY_RUN=1; shift ;;
        --list-versions) LIST_VERSIONS=1; shift ;;
        --skip-untested) SKIP_UNTESTED=1; shift ;;
        --keep) KEEP=1; shift ;;
        --) shift; PHPUNIT_ARGS+=("$@"); break ;;
        -*) fail "Unknown option: $1" ;;
        *)
            [ -z "$PLUGIN_DIR" ] || fail "Only one plugin directory can be given."
            PLUGIN_DIR="$1"
            shift
            ;;
    esac
done

[ -n "$PLUGIN_DIR" ] || { usage >&2; exit 1; }
[ -d "$PLUGIN_DIR" ] || fail "No such directory: $PLUGIN_DIR"
[ -z "$CORE_REF" ] || [ -n "$LINE" ] || fail "--core-ref needs --zc."
case "$SUITE" in
    all|unit|feature) ;;
    *) fail "--suite is unit or feature." ;;
esac
command -v docker >/dev/null || fail "Docker is required."
command -v git >/dev/null || fail "git is required."
PLUGIN_DIR="$(cd "$PLUGIN_DIR" && pwd -P)"
# git ignores --depth for a plain local path.
[ ! -d "$CORE_REPO" ] || CORE_REPO="file://$(cd "$CORE_REPO" && pwd -P)"

build_image() {
    docker build --quiet --build-arg "PHP_VERSION=$1" -t "zencart-plugin-kit:php-$1" \
        "$FRAMEWORK_DIR/docker/test-runner" >/dev/null
}

resolve_ref() {
    local ref="$1"

    if [[ "$ref" != latest-tag:* ]]; then
        printf '%s' "$ref"
        return
    fi

    local prefix="${ref#latest-tag:}"
    local tag
    tag="$(git ls-remote --tags --refs "$CORE_REPO" "${prefix}.*" \
        | sed 's#.*refs/tags/##' \
        | grep -E "^${prefix//./\\.}\.[0-9]+$" \
        | sort -V \
        | tail -1 || true)"
    [ -n "$tag" ] || fail "No ${prefix}.N release tag in ${CORE_REPO}."
    printf '%s' "$tag"
}

overlay_kit() {
    local core="$1"
    local framework="$core/not_for_release/testFramework"
    local config

    # Every version gets this kit's discovery script and helper: releases have none, or an older one.
    cp "$FRAMEWORK_DIR/run-plugin-tests.sh" "$framework/run-plugin-tests.sh"
    cp "$FRAMEWORK_DIR/Support/Traits/PluginLocalTestConcerns.php" "$framework/Support/Traits/"

    # Older lines hardcode the GitHub runner's workspace path.
    for config in "$framework"/Support/configs/runner*.configure.php; do
        sed -i.bak 's#/home/runner/work/zencart/zencart/#/var/www/html/#' "$config"
        rm -f "$config.bak"
    done

    # v2.2.3 prints a debug line from the test bootstrap into every page, before the headers.
    local bootstrap="$framework/Support/application_testing.php"
    if [ -f "$bootstrap" ]; then
        sed -i.bak "/^echo 'This branch family = '/d" "$bootstrap"
        rm -f "$bootstrap.bak"
    fi
}

copy_tree() {
    mkdir -p "$2"
    tar -C "$1" --exclude=.git --exclude=.github -cf - . | tar -C "$2" -xf -
}

copy_plugin() {
    local destination="$1"

    rm -rf "$(dirname "$destination")"
    copy_tree "$STAGED_PLUGIN" "$destination"
}

# Installs the checkout's dependencies, with the shared Composer cache, before any plugin code is there.
prepare_core() {
    docker run --rm --interactive \
        --user "$(id -u):$(id -g)" \
        -e HOME=/tmp -e COMPOSER_CACHE_DIR=/composer-cache \
        -v "$CORE_DIR:/var/www/html" \
        -v "$CACHE_DIR/composer:/composer-cache" \
        "zencart-plugin-kit:php-$1" \
        bash -s < "$KIT_DIR/prepare.sh"
}

# Plugin code could write anywhere in the checkout. Git runs commands named in a repository's
# configuration, so nothing that git would treat as a repository may be left for the host.
remove_git_data() {
    # Git needs a HEAD file to see a repository, but not objects/ or refs/ beside it: a commondir
    # file can point elsewhere. So every HEAD goes.
    find "$1" \( -iname .git -o \( -iname HEAD ! -type d \) \) -prune -exec rm -rf {} +
}

compose() {
    docker compose -p "zckit-$$" -f "$KIT_DIR/compose.yml" "$@"
}

cleanup() {
    [ -n "$WORK_DIR" ] || return 0
    # A second Ctrl-C must not leave the checkout unscrubbed.
    trap '' INT TERM HUP

    local keep="$KEEP"
    if ! compose down --volumes --remove-orphans >/dev/null 2>&1 && [ "$keep" -eq 1 ]; then
        echo "Could not stop the containers, which can still write to the checkout: not keeping it." >&2
        keep=0
    fi
    # Without the setuid and setgid bits, nothing the plugin left can run as this user for another.
    chmod -R u+rwX,u-s,g-s "$WORK_DIR" 2>/dev/null || true
    if [ "$keep" -eq 1 ] && ! remove_git_data "$WORK_DIR"; then
        echo "Could not remove the git data from the checkout: not keeping it." >&2
        keep=0
    fi
    if [ "$keep" -eq 1 ]; then
        echo "Core checkout kept in $CORE_DIR"
        echo "The plugin's code could write to it, so treat its contents as untrusted."
    else
        rm -rf "$WORK_DIR"
    fi
    WORK_DIR=""
}

run_line() {
    local line="$1"
    local ref="$2"
    local php="$3"

    # The tests can change the permissions of what is mounted, so the checkout sits inside a folder
    # that is not: it stays private to this user (mktemp creates it with mode 700).
    WORK_DIR="$(mktemp -d "$CACHE_DIR/core-${line}.XXXXXX")"
    CORE_DIR="$WORK_DIR/checkout"
    git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$ref" "$CORE_REPO" "$CORE_DIR"
    overlay_kit "$CORE_DIR"
    build_image "$php"
    prepare_core "$php"
    copy_plugin "$CORE_DIR/zc_plugins/$PLUGIN_NAME/$PLUGIN_VERSION"

    export ZCKIT_PHP="$php" ZCKIT_CORE_DIR="$CORE_DIR"
    export ZCKIT_INTERNAL_NETWORK="$INTERNAL_NETWORK" ZCKIT_GATEWAY_MODE="$GATEWAY_MODE"
    ZCKIT_UID="$(id -u)"
    ZCKIT_GID="$(id -g)"
    export ZCKIT_UID ZCKIT_GID

    local started
    if ! started="$(compose up --detach --wait --quiet-pull 2>&1)"; then
        printf '%s\n' "$started" | tail -30
        compose logs --tail 30
        return 1
    fi
    compose exec -T --user "$ZCKIT_UID:$ZCKIT_GID" \
        -e HOME=/tmp -e USER=runner \
        runner bash -s -- "$PLUGIN_NAME" "$line" "$SUITE" "$FILE_FILTER" ${PHPUNIT_ARGS[@]+"${PHPUNIT_ARGS[@]}"} \
        < "$KIT_DIR/in-container.sh"
}

# A trap makes Ctrl-C end the whole run, not just the line in progress.
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir -p "$CACHE_DIR/composer"
CACHE_DIR="$(cd "$CACHE_DIR" && pwd -P)"

# Everything after this uses a copy without git data, which can hold credentials. The copy keeps
# the last three folder names, from which zc_plugins/<name>/<version> is recognised.
STAGE_DIR="$(mktemp -d "$CACHE_DIR/stage.XXXXXX")"
trap 'rm -rf "$STAGE_DIR"' EXIT
STAGE_PATH="$(basename "$(dirname "$(dirname "$PLUGIN_DIR")")")/$(basename "$(dirname "$PLUGIN_DIR")")/$(basename "$PLUGIN_DIR")"
STAGE_PATH="${STAGE_PATH#//}"
STAGED_PLUGIN="$STAGE_DIR/$STAGE_PATH"
copy_tree "$PLUGIN_DIR" "$STAGED_PLUGIN"

# Resolving the targets runs the plugin's manifest, so it gets no network and no privileges.
# --php is for the tests only: the resolver needs 8.1 or later.
RESOLVE_PHP=8.3
build_image "$RESOLVE_PHP"
RESOLVED="$(docker run --rm \
    --network none --user "$(id -u):$(id -g)" --cap-drop ALL --security-opt no-new-privileges \
    --memory 1g --pids-limit 256 \
    -v "$KIT_DIR:/kit:ro" \
    -v "$STAGE_DIR:/plugin:ro" \
    "zencart-plugin-kit:php-$RESOLVE_PHP" \
    php /kit/resolve-targets.php "/plugin/$STAGE_PATH" "$NAME" "$LINE" "$SKIP_UNTESTED")" || exit 1

# The resolver loads the plugin's manifest.php, which can print anything, and these
# values end up in host paths and commands.
require_match() {
    [[ "$1" =~ $2 ]] || fail "Unexpected resolver output: '$1'"
}

# No version has tests. Only believed when skipping them was asked for.
if [ "$SKIP_UNTESTED" -eq 1 ] && [ "$RESOLVED" = untested ]; then
    if [ "$LIST_VERSIONS" -eq 1 ]; then
        echo "[]"
    else
        echo "No tests to run."
    fi
    exit 0
fi

PLUGIN_NAME=""
PLUGIN_VERSION=""
TARGETS=()
while IFS=$'\t' read -r kind first second third fourth fifth; do
    case "$kind" in
        plugin) PLUGIN_NAME="$first"; PLUGIN_VERSION="$second" ;;
        target) TARGETS+=("$first $second $third $fourth $fifth") ;;
    esac
done <<< "$RESOLVED"

require_match "$PLUGIN_NAME" '^[A-Za-z0-9][A-Za-z0-9._-]*$'
require_match "$PLUGIN_VERSION" '^[A-Za-z0-9][A-Za-z0-9._-]*$'
[ -z "$NAME" ] || [ "$PLUGIN_NAME" = "$NAME" ] || fail "Unexpected resolver output: name '$PLUGIN_NAME'"
[ "${#TARGETS[@]}" -gt 0 ] || fail "Unexpected resolver output: no targets."
for target in "${TARGETS[@]}"; do
    [ -z "$LINE" ] || [ "${target%% *}" = "$LINE" ] || fail "Unexpected resolver output: version '${target%% *}'"
    require_match "$target" '^[0-9]+\.([0-9]+|x) (latest-tag:)?[A-Za-z0-9][A-Za-z0-9._/-]* [0-9]+\.[0-9]+ [0-9]+ [0-9]+$'
done

if [ "$LIST_VERSIONS" -eq 1 ]; then
    json=""
    for target in "${TARGETS[@]}"; do
        json="${json:+$json,}\"${target%% *}\""
    done
    echo "[$json]"
    exit 0
fi

DOCKER_MAJOR="$(docker version --format '{{.Server.Version}}' 2>/dev/null | cut -d. -f1 || true)"
if [ "$INTERNAL_NETWORK" = true ] && [[ "$DOCKER_MAJOR" =~ ^[0-9]+$ ]] && [ "$DOCKER_MAJOR" -lt 28 ]; then
    echo "WARNING: Docker older than 28 cannot stop plugin tests reaching services on this machine." >&2
    # Docker 27 refuses to create a network in "isolated" mode. The network stays internal.
    GATEWAY_MODE=nat
fi

RESULTS=()
EXIT_CODE=0
RAN=0
for target in "${TARGETS[@]}"; do
    read -r line ref php unit_tests feature_tests <<< "$target"

    # A version the plugin claims to support, with no tests at all, is a failure.
    if [ $((unit_tests + feature_tests)) -eq 0 ]; then
        RESULTS+=("FAIL ${line} (no tests in tests/${line}/Unit or tests/${line}/Feature)")
        EXIT_CODE=1
        continue
    fi
    if { [ "$SUITE" = unit ] && [ "$unit_tests" -eq 0 ]; } || { [ "$SUITE" = feature ] && [ "$feature_tests" -eq 0 ]; }; then
        RESULTS+=("SKIP ${line} (no ${SUITE} tests)")
        continue
    fi

    ref="$(resolve_ref "${CORE_REF:-$ref}")"
    php="${PHP_OVERRIDE:-$php}"
    echo "== ${PLUGIN_NAME} ${PLUGIN_VERSION} on Zen Cart ${line} (${ref}, PHP ${php})"
    RAN=$((RAN + 1))

    [ "$DRY_RUN" -eq 0 ] || continue

    # A subshell, so that "set -e" still applies inside and cleanup always runs.
    set +e
    (
        set -e
        trap cleanup EXIT
        run_line "$line" "$ref" "$php"
    )
    status=$?
    set -e
    [ "$status" -lt 128 ] || exit "$status"

    if [ "$status" -eq 0 ]; then
        RESULTS+=("PASS ${line} (${ref})")
    elif [ "$status" -eq 42 ]; then
        RESULTS+=("SKIP ${line} (no test file matches ${FILE_FILTER})")
        RAN=$((RAN - 1))
    else
        RESULTS+=("FAIL ${line} (${ref})")
        EXIT_CODE=1
    fi
done

[ "${#RESULTS[@]}" -eq 0 ] || printf '%s\n' "${RESULTS[@]}"
if [ "$RAN" -eq 0 ] && [ "$EXIT_CODE" -eq 0 ]; then
    fail "Nothing was run."
fi
exit "$EXIT_CODE"
