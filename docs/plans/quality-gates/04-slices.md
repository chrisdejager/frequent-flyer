# Slices: quality gates

Build order. Every slice ends with `make test` and `make quality` green, a
pull request on its own `quality-gates/NN-<slice>` branch (stacked on the one
before), and a feedback moment. Each slice adds its own targets to *Running*
in `AGENTS.md` and its part of the gates diagram to `docs/architecture.md`.

Every slice changes the `Makefile` and most change `.github/workflows/ci.yml`,
so no two slices are independent: they are built one after the other.

1. **Tracer bullet: `make quality` end to end, frontend side** — `make quality`
   exists and runs `typecheck` (`npm run typecheck`, `vue-tsc --noEmit`) and
   `docs-check` (`tools/docs-check/`: `check.mjs` with its built-in self-check,
   `mermaid` + `jsdom`, own lockfile; `make setup` installs it). CI gets the
   `quality` job (`--network none`) and `images` waits for `test` and
   `quality`. `AGENTS.md` *Way of working* says the gates are `make quality`;
   the Gate 2 *Fit* diagram moves to `docs/architecture.md`. Proof: the job is
   green on the pull request; shown once in the slice log, a TS type error and
   a broken Mermaid block each turn `make quality` red with one line, and the
   self-check fails when the parser accepts a broken block. Depends on: none
2. **PHPStan on the backend code** — dev dependencies `phpstan/phpstan`,
   `phpstan-strict-rules`, `phpstan-phpunit`; `api/phpstan.dist.neon` at level
   max, paths `src` and `tools` (`tests` follows in slice 3); target
   `phpstan`, first step of `make quality`. Fixes in `src`:
   `IgnavBookingLinkSource` (narrow `booking_options`), `SearchController`
   (`getString()`), `AllowedConnectionAirports` (needless nullsafe), and any
   other `src` finding, listed in the log. No ignores, no baseline. Proof:
   PHPStan 0 errors; all 141 PHP tests green; a deliberate error turns the
   gate red with one line. Depends on: 1
3. **PHPStan on the tests** — `tests` added to the neon paths (the config then
   matches Gate 3); `tests/Support/JsonBody.php` with `JsonBodyTest` (reads a
   nested path; a missing path fails the test); the 7 test files, 2 test
   doubles and `tests/bootstrap.php` made clean. Proof: PHPStan 0 errors on
   `src`, `tests`, `tools`; 143 PHP tests green; the `JsonBody` missing-path
   test fails if `get()` returns `null` instead (mutation by hand, in the log).
   Depends on: 2
4. **Coverage and mutation testing on the diff** — `docker/php/Dockerfile`
   gets a `dev` stage with pcov, `compose.yaml` uses `target: dev`;
   `infection/infection` as dev dependency, `api/infection.json5`; targets
   `coverage` (Crap4J, XML, JUnit into `api/var/coverage/`), `mutation`
   (diff against `INFECTION_BASE`, min MSI 100, prints the base it used) and
   `mutation-all` (no diff, no threshold); `make quality` runs `coverage` and
   `mutation` after PHPStan, one test run shared. CI `quality` checks out with
   `fetch-depth: 0`. Proof: `make quality` green; the prod image still has no
   pcov (`make smoke`); a surviving mutant turns the gate red with one line;
   the first `mutation-all` MSI is written in the log as the starting value of
   the success metric. Depends on: 3
5. **The php dev image from GHCR** (added 2026-12-03, Gate 2 decision 9) —
   tag script, `dev-image` workflow, `make php-image` (local → pull → build,
   never push), `compose.yaml` image name, CI jobs pull instead of build, the
   cloud-only SessionStart hook, `docs/external/ghcr.md`. Proof: as in the
   Gate 3 addendum's test plan. Depends on: 4
6. **CRAP check, and the code it finds made green** — `api/tools/crap-check.php`
   (exits 0/1/2, an empty report is exit 2), `CRAP_LIMIT ?= 10`, target
   `crap` between `coverage` and `mutation`. `IgnavFlightSource::read()` and
   `toItinerary()` split into the private methods of Gate 3, behaviour
   unchanged, guarded by the 44 `IgnavFlightSourceTest` tests; every other
   method at or above 10 is split in this slice too and listed in the log.
   Proof: `make quality` green, which includes MSI 100 on every line of the
   split (the diff gate from slice 4); the script's four exits shown once in
   the log (below 10, at 10, unreadable, empty report). Depends on: 5 (needs slice 4's diff gate)
7. **Dependency audit** — target `audit` (`composer audit`, `npm audit` in
   `web/` and `tools/docs-check/`), not part of `make quality`; CI job `audit`
   on pull requests and weekly (`schedule`). Proof: the job runs green on the
   pull request; findings, if any, are fixed by updating the dependency, or
   the slice stops and asks. Depends on: 6 (shares the `Makefile` and
   `ci.yml`; touches no code of 2–6)

After slice 7: the owner's GitHub to-do in `00-status.md` (merge commits
only, protect `main`, required checks `test`, `quality`, `audit`).

## Why this order

- **Frontend first**: `vue-tsc` and the Mermaid check are probably green
  today, so the tracer bullet proves the wiring (Makefile, containers, CI,
  `--network none`) without fixing code at the same time.
- **Tests in their own slice** (Gate 1 decision 2): slice 2 analyses `src`
  and `tools` only. That is a scope that grows in the next slice, not a
  lowered threshold: nothing is ignored, and slice 3 brings the config to
  Gate 3's shape.
- **Mutation before CRAP**: so the `toItinerary()` split in slice 5 is the
  first code change measured by Infection on the diff. That is the proof
  Gate 3 asks for (*MSI 100, not "tests still pass"*); with CRAP first, the
  split would only be guarded by tests still passing.
- **Dev image right after slice 4** (owner, 2026-12-03): slice 4 makes the
  image expensive to build (pcov), and every later slice, CI run and cloud
  session gains from pulling it.

## Risks

- **Stacked branches and the diff base.** `INFECTION_BASE` is `origin/main`;
  while earlier slices are unmerged, a later slice's diff also holds their
  lines, so it may have to kill mutants of an earlier slice. That is stricter,
  not looser; merging forward in order keeps it small.
- **Slice 6 (CRAP) may grow** (Gate 3 least confident decisions 1 and 5): the first
  coverage run decides how many methods are red. If it grows far beyond the
  split of `IgnavFlightSource`, the slice stops and asks.
