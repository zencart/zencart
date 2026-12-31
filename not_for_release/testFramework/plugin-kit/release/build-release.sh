#!/usr/bin/env bash

set -euo pipefail

RELEASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
KIT_DIR="$(dirname "$RELEASE_DIR")"
FRAMEWORK_DIR="$(dirname "$KIT_DIR")"
PLUGIN_DIR=""
OUTPUT_DIR=""
NAME=""
TAG=""
TESTED_ON=""
STAGE_DIR=""

usage() {
    cat <<USAGE
Usage: composer plugin-release -- <plugin-dir> [options]

Builds the release zip of an encapsulated plugin from its last commit, and a JSON file
describing it. Nothing is published. <plugin-dir> is the top of the plugin's Git
repository, the folder holding manifest.php.

  --name <name>      zc_plugins folder name (else tests/plugin-test.php)
  --tag <tag>        fail unless it matches the manifest's pluginVersion
  --output <dir>     where to write the files (default: <plugin-dir>/dist)
  --tested-on <list> Zen Cart versions the tests passed on, comma separated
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
        --tag) need_value "$@"; TAG="$2"; shift 2 ;;
        --output) need_value "$@"; OUTPUT_DIR="$2"; shift 2 ;;
        --tested-on) need_value "$@"; TESTED_ON="$2"; shift 2 ;;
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
command -v docker >/dev/null || fail "Docker is required."
command -v git >/dev/null || fail "git is required."
PLUGIN_DIR="$(cd "$PLUGIN_DIR" && pwd -P)"

plugin_git() {
    git -C "$PLUGIN_DIR" "$@"
}

prefix="$(plugin_git rev-parse --show-prefix 2>/dev/null)" || fail "Not a Git repository: $PLUGIN_DIR"
[ -z "$prefix" ] || fail "The plugin must be at the top of its Git repository."
plugin_git rev-parse --quiet --verify HEAD >/dev/null || fail "The repository has no commits."
plugin_git cat-file -e HEAD:manifest.php 2>/dev/null || {
    plugin_git cat-file -e HEAD:zc_plugins 2>/dev/null \
        && fail "The repository has a zc_plugins folder. Its top must be the plugin itself, with manifest.php."
    fail "No committed manifest.php at the top of the repository."
}
plugin_git cat-file -e HEAD:zc_plugins 2>/dev/null && fail "The repository must not have a zc_plugins folder."
# git archive would silently leave a submodule's folder empty.
if plugin_git ls-tree -r HEAD | grep -q '^160000 '; then
    fail "Git submodules are not supported: commit the files themselves."
fi

[ -n "$OUTPUT_DIR" ] || OUTPUT_DIR="$PLUGIN_DIR/dist"
mkdir -p "$OUTPUT_DIR"
OUTPUT_DIR="$(cd "$OUTPUT_DIR" && pwd -P)"

if [ -n "$(plugin_git status --porcelain -- . ':(exclude)dist')" ]; then
    echo "WARNING: there are uncommitted changes. Only the last commit is released." >&2
fi

# What never ships. Authors leave out more with "export-ignore" in .gitattributes.
SHIPPED=(. ':(exclude)tests' ':(exclude)dist' ':(exclude)zc_plugins'
    ':(exclude,glob)**/.github/**' ':(exclude,glob)**/.gitattributes' ':(exclude,glob)**/.gitignore')

STAGE_DIR="$(mktemp -d)"
trap 'rm -rf "$STAGE_DIR"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
mkdir "$STAGE_DIR/source" "$STAGE_DIR/shipped" "$STAGE_DIR/zip"

plugin_git archive --format=tar HEAD | tar -C "$STAGE_DIR/source" -xf -
# The name may come from here even when tests/ is marked export-ignore.
if plugin_git cat-file -e HEAD:tests/plugin-test.php 2>/dev/null; then
    mkdir -p "$STAGE_DIR/source/tests"
    plugin_git show HEAD:tests/plugin-test.php > "$STAGE_DIR/source/tests/plugin-test.php"
fi
plugin_git archive --format=tar HEAD -- "${SHIPPED[@]}" | tar -C "$STAGE_DIR/shipped" -xf -

build_image() {
    docker build --quiet --build-arg "PHP_VERSION=$1" -t "zencart-plugin-kit:php-$1" \
        "$FRAMEWORK_DIR/docker/test-runner" >/dev/null
}

# Plugin code may run here: no network, no privileges, and nothing it can write to.
in_container() {
    local php="$1"
    shift
    docker run --rm \
        --network none --user "$(id -u):$(id -g)" --cap-drop ALL --security-opt no-new-privileges \
        --memory 1g --pids-limit 256 \
        -v "$KIT_DIR:/kit:ro" \
        -v "$STAGE_DIR:/stage:ro" \
        "zencart-plugin-kit:php-$php" "$@"
}

# The newest PHP the kit uses reads the manifest.
READER_PHP=8.3
build_image "$READER_PHP"
INSPECTED="$(in_container "$READER_PHP" php /kit/release/release.php inspect /stage/source "$NAME" "$TAG")" || exit 1

PLUGIN_NAME=""
PLUGIN_VERSION=""
META=""
PHP_VERSIONS=()
while IFS=$'\t' read -r kind first second; do
    case "$kind" in
        plugin) PLUGIN_NAME="$first"; PLUGIN_VERSION="$second" ;;
        php) PHP_VERSIONS+=("$first") ;;
        meta) META="$first" ;;
    esac
done <<< "$INSPECTED"

# The manifest is the plugin's own code, and these values end up in host paths and commands.
require_match() {
    [[ "$1" =~ $2 ]] || fail "Unexpected output while reading the manifest: '$1'"
}
require_match "$PLUGIN_NAME" '^[A-Za-z0-9][A-Za-z0-9._-]*$'
require_match "$PLUGIN_VERSION" '^v[0-9][A-Za-z0-9._-]*$'
[ -z "$NAME" ] || [ "$PLUGIN_NAME" = "$NAME" ] || fail "Unexpected output while reading the manifest: name '$PLUGIN_NAME'"
[ "${#PHP_VERSIONS[@]}" -gt 0 ] && [ -n "$META" ] || fail "Unexpected output while reading the manifest."

for php in "${PHP_VERSIONS[@]}"; do
    require_match "$php" '^[0-9]+\.[0-9]+$'
    build_image "$php"
    echo "Checking PHP syntax with PHP ${php}" >&2
    in_container "$php" bash -c '
        cd /stage/shipped
        status=0
        while IFS= read -r -d "" file; do
            output="$(php -l "$file" 2>&1)" || { printf "%s\n" "$output"; status=1; }
        done < <(find . -type f -name "*.php" -print0)
        exit "$status"
    ' >&2 || fail "PHP syntax errors: nothing was built."
done

ZIP_NAME="${PLUGIN_NAME}-${PLUGIN_VERSION}.zip"
plugin_git archive --format=zip --prefix="zc_plugins/${PLUGIN_NAME}/${PLUGIN_VERSION}/" \
    -o "$STAGE_DIR/zip/$ZIP_NAME" HEAD -- "${SHIPPED[@]}"

# Verifying only reads the zip; no plugin code runs, so the JSON is the kit's own.
in_container "$READER_PHP" php /kit/release/release.php verify "/stage/zip/$ZIP_NAME" "$META" "$TESTED_ON" \
    > "$STAGE_DIR/release.json" || exit 1

cp "$STAGE_DIR/zip/$ZIP_NAME" "$OUTPUT_DIR/$ZIP_NAME"
cp "$STAGE_DIR/release.json" "$OUTPUT_DIR/${PLUGIN_NAME}-${PLUGIN_VERSION}.json"
echo "Built $OUTPUT_DIR/$ZIP_NAME"
echo "Built $OUTPUT_DIR/${PLUGIN_NAME}-${PLUGIN_VERSION}.json"
