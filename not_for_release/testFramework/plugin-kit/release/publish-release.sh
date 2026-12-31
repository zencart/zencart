#!/usr/bin/env bash
#
# Creates or refreshes the draft GitHub release for a zip built by build-release.sh.
# Used by plugin-release.yml. Needs gh, php, GH_REPO, GH_TOKEN and:
#
#   TAG        the tag being released
#   TESTED_ON  the Zen Cart versions the tests passed on, as a JSON list
#
# Usage: publish-release.sh <folder holding the zip and its JSON file>

set -euo pipefail

RELEASE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FILES="${1:?Usage: publish-release.sh <folder>}"
: "${TAG:?TAG is not set.}"

zips=("$FILES"/*.zip)
[ "${#zips[@]}" -eq 1 ] && [ -f "${zips[0]}" ] || { echo "Expected one zip in $FILES." >&2; exit 1; }
zip="${zips[0]}"
details="${zip%.zip}.json"

notes="$(mktemp)"
trap 'rm -f "$notes"' EXIT
# Records the tested versions in the JSON file and writes the release notes.
php "$RELEASE_DIR/release.php" notes "$details" "${TESTED_ON:-[]}" > "$notes"

# Also finds a draft. Empty when there is no release for the tag yet.
draft="$(gh release view "$TAG" --json isDraft --jq .isDraft 2>/dev/null || true)"
case "$draft" in
    false)
        echo "A release for $TAG is already published: nothing was changed." >&2
        exit 1
        ;;
    true)
        # The notes may have been edited by hand, so only the files are replaced.
        gh release upload "$TAG" "$zip" "$details" --clobber
        ;;
    *)
        gh release create "$TAG" "$zip" "$details" --draft --verify-tag --title "$TAG" --notes-file "$notes"
        ;;
esac

if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    {
        echo "Draft release for $TAG is ready to check and publish."
        echo
        cat "$notes"
    } >> "$GITHUB_STEP_SUMMARY"
fi
