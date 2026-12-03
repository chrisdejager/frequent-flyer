#!/bin/sh
# Mutation testing with Infection (infection.json5), on the coverage that
# `make coverage` wrote to var/coverage: no second test run. Runs in the php
# container, in api/, through `make mutation` and `make mutation-all`.
#
#   tools/mutation.sh <base>   the lines added or changed since the merge base
#                              with <base>; fails below MSI 100
#   tools/mutation.sh          all of src; reports the MSI, no threshold
#
# Ends with one summary line: mutants, surviving (escaped + not covered), MSI.
set -eu

base=${1:-}
summary=var/infection/summary.json
rm -rf var/infection

if [ -n "$base" ]; then
    if ! merge_base=$(git merge-base "$base" HEAD); then
        echo "mutation: no merge base with $base; fetch it first (git fetch origin main)"
        exit 1
    fi
    # Infection diffs the working tree against the merge base, for added and
    # modified files (--git-diff-lines); this counts the same lines.
    changed=$(git diff --numstat --diff-filter=AM "$merge_base" -- src | awk '{ n += $1 } END { print n + 0 }')
    echo "Mutation testing: src lines changed since $base (merge base $(git rev-parse --short "$merge_base")): $changed"
    # A diff whose lines hold nothing to mutate (only comments or imports)
    # gives 0 mutants; without --ignore-msi-with-no-mutations that is MSI 0.
    set -- --git-diff-lines --git-diff-base="$base" --min-msi=100 --ignore-msi-with-no-mutations
else
    echo "Mutation testing: all of src, no threshold"
fi

# --with-uncovered: by default Infection skips lines no test covers, so an
# untested line would pass; mutated, it counts as a surviving mutant.
status=0
vendor/bin/infection --coverage=var/coverage --skip-initial-tests --with-uncovered --no-progress "$@" || status=$?

if [ ! -f "$summary" ]; then
    # Infection writes no summary when the diff has no changed file in src. That
    # is a pass only if git agrees there is nothing to mutate.
    if [ "$status" -eq 0 ] && [ "${changed:-}" = 0 ]; then
        echo "mutation: 0 mutants: no src lines changed since $base"
        exit 0
    fi
    echo "mutation: no mutants ran (Infection exit $status, ${changed:-all} src lines to mutate); see above"
    exit $(( status == 0 ? 1 : status ))
fi

php -r '
    $s = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR)["stats"];
    if (0 === $s["totalMutantsCount"]) {
        echo "mutation: 0 mutants: the changed src lines hold nothing to mutate\n";
        exit;
    }
    printf(
        "mutation: %d mutants, %d surviving (%d escaped, %d not covered), MSI %s%%%s\n",
        $s["totalMutantsCount"],
        $s["escapedCount"] + $s["notCoveredCount"],
        $s["escapedCount"],
        $s["notCoveredCount"],
        $s["msi"],
        "" === $argv[2] ? "" : " (minimum 100%)",
    );
' "$summary" "$base"

exit "$status"
