#!/bin/sh
# Prints the tag of the php dev image: a short sha256 over the path and contents of every file in
# docker/php/, the build context of the dev stage (compose.yaml), that git sees there: tracked files
# with their uncommitted edits, and new files that are not ignored. It changes exactly when those
# change, so a pulled image always matches the Dockerfile on disk; ignored junk (.DS_Store) does not
# make a laptop's tag differ from CI's. The prod build uses the repo root as its context, but only
# the dev image is tagged here. Used by the Makefile and by CI (.github/workflows/dev-image.yml), so
# both compute the same tag.
set -eu
fail() { echo "php-image-tag.sh: $1" >&2; exit 1; }
# Linux and CI have sha256sum; macOS has shasum. Both print "<hash>  <path>", so the tag is the same.
if command -v sha256sum > /dev/null; then sha="sha256sum"
elif command -v shasum > /dev/null; then sha="shasum -a 256"
else fail "needs sha256sum (Linux) or shasum (macOS)"; fi
cd "$(dirname "$0")/php"
git rev-parse --is-inside-work-tree > /dev/null 2>&1 || fail "needs git and a git checkout of the repo"
# -c: tracked (a deleted one is skipped below), -o --exclude-standard: new and not ignored. The
# paths get a ./ prefix, the form the tag has always hashed. sort -u: a file in a merge conflict is
# listed once per stage.
files() {
  git ls-files -z -co --exclude-standard -- . \
    | xargs -0 sh -c 'for f; do [ -f "$f" ] && printf "./%s\0" "$f"; done; true' sh \
    | LC_ALL=C sort -zu
}
[ -n "$(files | tr -d '\0')" ] || fail "found no files in docker/php/"
tag=$(files | xargs -0 $sha | $sha | cut -c1-12)
[ ${#tag} -eq 12 ] || fail "could not compute the tag (needs git, xargs -0, sort -z)"
echo "$tag"
