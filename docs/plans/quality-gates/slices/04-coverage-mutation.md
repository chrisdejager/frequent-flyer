# Slice 4: coverage and mutation testing on the diff

Plan: `../04-slices.md`, slice 4.

## Steps

- [x] `docker/php/Dockerfile`: new `dev` stage `FROM base` with pcov 1.0.12
  (build tools in a virtual package, removed in the same layer); `prod` stays
  `FROM base`. `compose.yaml`: php `target: dev` — 2026-12-03
- [x] `infection/infection` 0.35.15 as dev dependency, through the php
  container; `allow-plugins` sets `infection/extension-installer` to `false`
  — 2026-12-03
- [x] `api/infection.json5`: source `src`, logs (text, HTML, summary JSON) and
  temp dir in `var/infection/`, `@default` mutators, no threshold — 2026-12-03
- [x] `api/tools/mutation.sh` and the Makefile targets `coverage`, `mutation`,
  `mutation-all`; `INFECTION_BASE ?= origin/main`; `quality` is
  `phpstan coverage mutation typecheck docs-check` — 2026-12-03
- [x] The one surviving mutant on the diff killed with a test (below) — 2026-12-03
- [x] CI `quality`: checkout with `fetch-depth: 0`, `docker compose build php`
  (dev target) before the offline run — 2026-12-03
- [x] `.dockerignore`: `api/tools`, `api/infection.json5` (and
  `api/phpstan.dist.neon`, which slice 2 left out) stay out of the prod image
  — 2026-12-03
- [x] `AGENTS.md` (*Way of working*, *Running*), `docs/architecture.md`
  (*Quality gates*: text and diagram) — 2026-12-03

## How the gate runs

`make coverage` removes `api/var/coverage/` and runs the PHP suite once with
pcov: `crap4j.xml` (for slice 5), `coverage-xml/` and `junit.xml`, the two
Infection reads. `make mutation` depends on `coverage`, so on its own it never
reads a stale report; inside `make quality` make runs `coverage` only once.

`api/tools/mutation.sh <base>` runs in the php container in `api/`:

1. `git merge-base <base> HEAD`; no merge base (a ref that does not exist, or
   was never fetched) is an error: `mutation: no merge base with origin/nope;
   fetch it first (git fetch origin main)`.
2. Prints the base it used and the number of added or changed `src` lines
   since the merge base (`git diff --numstat --diff-filter=AM`, working tree
   against the merge base, the same diff Infection makes):
   `Mutation testing: src lines changed since origin/main (merge base e64b58d): 21`.
3. Infection with `--coverage=var/coverage --skip-initial-tests
   --with-uncovered --no-progress --git-diff-lines --git-diff-base=<base>
   --min-msi=100 --ignore-msi-with-no-mutations`. Surviving mutants are listed
   by Infection, one header line each (`1) /repo/api/src/…/IgnavFlightSource.php:294 [M]
   UnwrapStrReplace …`) with the diff below it.
4. One summary line from `var/infection/summary.json`:
   `mutation: 13 mutants, 0 surviving (0 escaped, 0 not covered), MSI 100% (minimum 100%)`.
   Surviving is escaped plus not covered, the product's success metric.

Without an argument (`make mutation-all`) step 1–2 and the diff options and
threshold drop out; the summary line has no "(minimum …)".

Git refuses a repo owned by another uid than the container's. The gate passes
`safe.directory=/repo` as `GIT_CONFIG_COUNT/KEY/VALUE` environment in
`gate_php` (command-scope config, which git honours for `safe.directory`), so
no git config file is touched. Without it, as uid 1000 on a root-owned repo:
`fatal: detected dubious ownership in repository at '/repo'`; with it,
`git merge-base origin/main HEAD` answers.

## Nothing to mutate

Decision: **pass, and say so in the summary line; fail if git and Infection
disagree.**

- **No added or changed line in `src`** (on `main` itself, or a branch that
  only touches tests or docs): Infection writes no summary and exits 0 with
  `[OK] Could not find any modified files in the configured sources`. The
  script passes only when its own git count is also 0:
  `mutation: 0 mutants: no src lines changed since HEAD`, exit 0 (shown with
  `make mutation INFECTION_BASE=HEAD`).
- **Changed lines that hold nothing to mutate** (a comment, an import):
  Infection generates 0 mutants, and its MSI is then 0, so `--min-msi=100`
  alone fails a harmless change. Shown with a comment line added to
  `AllowedConnectionAirports.php` (reverted): without
  `--ignore-msi-with-no-mutations`, `[ERROR] The minimum required MSI
  percentage should be 100%, but actual is 0%`; with it,
  `mutation: 0 mutants: the changed src lines hold nothing to mutate`, exit 0.
- **Changed lines no test covers**: Infection 0.35 skips them by default
  (`--with-uncovered` is opt-in), so an untested line would be "nothing to
  mutate". The script passes `--with-uncovered`. Shown with an untested
  public method added to `AllowedConnectionAirports` (reverted): with the
  option, `mutation: 17 mutants, 4 surviving (0 escaped, 4 not covered), MSI
  76.47% (minimum 100%)`, each listed (`…AllowedConnectionAirports.php:41 [M]
  Plus …`), exit 1; without it, `mutation: 13 mutants, 0 surviving …, MSI
  100%`, exit 0.
- **A broken setup that finds no changed file**: if git counts changed lines
  but Infection reports no modified file, the gate fails. Shown by pointing
  `infection.json5` at `src/Domain/Flight` (unchanged since `origin/main`;
  reverted): Infection said `[OK]`, the gate said
  `mutation: no mutants ran (Infection exit 0, 21 src lines to mutate); see above`
  and `make: *** [Makefile:113: mutation] Error 1`.
- **No coverage report**: Infection fails (`Could not find the XML coverage
  index report in "/repo/api/var/coverage"`), and the script adds
  `mutation: no mutants ran (Infection exit 1, 21 src lines to mutate); see above`.
- **No coverage driver**: `make coverage` in an image without pcov fails on
  PHPUnit's `No code coverage driver available` warning (`failOnWarning`),
  exit 1, no reports written (tried on the `base` stage).

## The diff and the mutant killed

The branch is one long branch, so the diff against `origin/main` holds slices
2–3's `src` changes (`IgnavFlightSource`, `IgnavBookingLinkSource`,
`SearchController`, `AllowedConnectionAirports`): 21 changed lines, 13 mutants.
The first run had one survivor:

```text
1) /repo/api/src/Infrastructure/Source/IgnavFlightSource.php:294    [M] UnwrapStrReplace
-  $carriers[$key]->value.str_replace(' ', '', (string) $rawFlightNumber),
+  $carriers[$key]->value.(string) $rawFlightNumber,
```

No test sent a flight number with a space. New in `IgnavFlightSourceTest`:
`test_spaces_in_the_flight_number_are_removed` (`' 1 302 '` becomes `AY1302`).
After it: `mutation: 13 mutants, 0 surviving (0 escaped, 0 not covered), MSI 100% (minimum 100%)`.

## How proven (2026-12-03, on `07129a8` + this slice's changes)

- **A surviving mutant turns `make quality` red**: the new test's
  `assertSame('AY1302', …)` deleted (reverted). PHPStan and coverage green,
  then `1) /repo/api/src/Infrastructure/Source/IgnavFlightSource.php:294 [M]
  UnwrapStrReplace …`, `[ERROR] The minimum required MSI percentage should be
  100%, but actual is 92.31%. Improve your tests!`,
  `mutation: 13 mutants, 1 surviving (1 escaped, 0 not covered), MSI 92.31% (minimum 100%)`,
  `make: *** [Makefile:113: mutation] Error 1`; typecheck and docs-check did
  not run.
- **`make quality` green in 10 s** (budget ~5 min): PHPStan 0 errors,
  `OK (146 tests, 379 assertions)` with coverage, the mutation lines above at
  MSI 100, `vue-tsc --noEmit` clean, `10 of 10 Mermaid blocks in 50 files parse`.
- **First `make mutation-all`** (20 s): `mutation: 491 mutants, 101 surviving
  (87 escaped, 14 not covered), MSI 79.43%` (388 killed, 2 errors; mutation
  code coverage 97.15%, covered-code MSI 81.76%). **MSI 79.43% and 101
  surviving mutants in all of `src` is the starting value of the success
  metric.**
- **The prod image has no pcov**: `docker build -f docker/php/Dockerfile
  --target prod .`, then `php -m | grep -ci pcov` → `0`; `/app` holds no
  `tools/` or `infection.json5`. The dev image: `php -m` lists `pcov`, and
  PHPUnit reports `PHP 8.4.28 with PCOV 1.0.12`. `make smoke` could not run
  here: its nginx image's `npm ci` fails in this cloud session's docker build
  (`npm error Exit handler never called!`, no proxy CA in that build); that
  image is untouched by this slice.
- **`make test` green**: `OK (146 tests, 379 assertions)`, 83 frontend tests.

Every deliberate break was reverted; `git status` shows only this slice's files.

## Decisions

- **pcov fetched with curl, pinned with a checksum, installed with
  `pecl install <file>`**, not `pecl install pcov`: pecl's downloader sends
  HTTP/1.0 when no proxy is configured, and this session's intercepting proxy
  answers that with `426 Upgrade Required`. The pinned version and SHA-256
  also make a rebuild reproducible; a pcov update is a two-line change.
- **A small shell script, not Make recipe lines**: the base line, the
  nothing-to-mutate check and the summary line need a merge base, a count and
  an exit status that survives the summary. `sh` and `php -r` in the php
  image, no new dependency; it lives in `api/tools/`, where Gate 3 puts the
  CRAP script.
- **The script finds the merge base itself and fails without one**; Infection
  alone falls back to diffing against the ref, which in a shallow clone gives
  a wrong diff without an error.
- **`mutation` and `mutation-all` depend on `coverage`**: one test run inside
  `make quality`, and never a stale report when run alone.
- **Old reports are removed first** (`api/var/coverage/` by `make coverage`,
  `api/var/infection/` by the script), so a missing report is an error, not
  yesterday's result.
- **Surviving = escaped + not covered**, and uncovered code is mutated
  (`--with-uncovered`, above). Timed-out mutants count as detected,
  Infection's default.

## Known gaps

- The nothing-to-mutate check compares git's count of `src` lines with what
  Infection found; it does not read Infection's configured source directory.
  A config pointing at another directory that also changed would pass with 0
  mutants (tried with `tests/Double`, changed in slice 3: `0 mutants: the
  changed src lines hold nothing to mutate`). `make mutation-all` would show
  it (a different mutant count), and the config is one reviewed line.
- `composer require` reported 23 advisories in 8 already-installed Symfony
  packages (none in Infection or what it pulled in); slice 6 (`make audit`)
  deals with those.

## Deviations from Gate 3

- `api/tools/mutation.sh` is not in Gate 3's file list: Gate 3's call stack
  runs `vendor/bin/infection` directly from the Makefile. The Infection
  options are Gate 3's, plus `--with-uncovered`,
  `--ignore-msi-with-no-mutations` (both above) and `--no-progress`.
- pcov is installed from a pinned, checksummed tarball (above), not by
  `pecl install pcov`.
- `.dockerignore` gains `api/tools`, `api/infection.json5` and
  `api/phpstan.dist.neon` (not in Gate 3's list; they are tooling, not
  runtime).
- `04-slices.md` names 145 PHP tests at the start; this slice adds one (146).
