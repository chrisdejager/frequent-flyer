# Slice 2: PHPStan on the backend code

Plan: `../04-slices.md`, slice 2.

## Steps

- [x] `api/composer.json`, `composer.lock`: dev dependencies
  `phpstan/phpstan` 2.3.7, `phpstan/phpstan-strict-rules` 2.1.3,
  `phpstan/phpstan-phpunit` 2.1.7, installed through the php container. No
  `phpstan/extension-installer`. `api/symfony.lock` gets Flex's entry for
  `phpstan/phpstan`; its contrib recipe is not applied (`allow-contrib: false`)
  — 2026-12-03
- [x] `api/phpstan.dist.neon`: level max, strict-rules and the PHPUnit
  extension included by path, paths `src`, `tmpDir: var/phpstan` — 2026-12-03
- [x] `Makefile`: `gate_php` helper, target `phpstan`, first step of
  `quality` — 2026-12-03
- [x] `.github/workflows/ci.yml`: the `quality` job installs the PHP
  dependencies before `make quality` — 2026-12-03
- [x] The 10 findings in `src` fixed in code (below) — 2026-12-03
- [x] `AGENTS.md` (*Way of working*, *Running*), `docs/architecture.md`
  (*Quality gates*: text and diagram) — 2026-12-03

## Findings fixed

All 10 the baseline measured (`../../way-of-working/baseline.md`: 10 in `src`),
now on PHP 8.4 in the project's container. Each fix is a pure typing fix with
the same behaviour, guarded by the existing suite (141 tests green before and
after); none changes behaviour. One fix was not pinned by that suite, though,
and got a test in the review (*Review fixes* below).

| Where (before) | Identifier | Fix |
|---|---|---|
| `Domain/Rules/AllowedConnectionAirports.php:35` | `nullsafe.neverNull` | `connectsVia()->value ?? '?'`: `??` already treats a property of `null` as unset, without a warning |
| `Infrastructure/Http/SearchController.php:29, :36, :46` | `cast.useless` | `$request->query->getString(...)`; Symfony's `InputBag::getString()` is `(string) $this->get($key, $default)`, so the same value and the same `BadRequestException` for an array value |
| `Infrastructure/Source/IgnavBookingLinkSource.php:94` | `argument.type` | `booking_options` is narrowed to an array before the call; `pickDirect()` takes that array (`array<mixed>`) instead of the whole payload |
| `Infrastructure/Source/IgnavBookingLinkSource.php:103` | `foreach.nonIterable` | the same fix: `pickDirect()` loops over its narrowed parameter |
| `Infrastructure/Source/IgnavFlightSource.php:174` | `argument.type` | `toItinerary()` takes `array<mixed>`: a decoded JSON object can have int keys (`"0"`), so `array<string, mixed>` was a claim the caller could not keep |
| `Infrastructure/Source/IgnavFlightSource.php:207` | `offsetAccess.nonOffsetAccessible` | `outbound` read first and checked with `is_array()` before `segments`; a non-array `outbound` gave `null` before (isset on a scalar offset) and still does |
| `Infrastructure/Source/IgnavFlightSource.php:243` | `identical.alwaysFalse` | the dead `null === $carrier` check is removed (below) |
| `Infrastructure/Source/IgnavFlightSource.php:296` | `binaryOp.invalid` | the flight number is prefixed with the parsed carrier of that leg (`$carriers[$key]->value`), not the raw `marketing_carrier_code`; `Carrier::tryFrom()` only accepts an exact match, so the string is the same |

**The dead carrier check.** The carriers loop returns `null` for any leg
without a known carrier, the legs are not empty, and `CARRIER_PRIORITY` lists
every `Carrier` case, so `$carrier` cannot be `null` after the priority loop.
PHPStan proves it (it narrows `$carriers` with each failed `in_array()`), and
the check was a branch no test could reach. Removing it does not lose the
guard: with `Carrier::Sas` left out of `CARRIER_PRIORITY` (tried, reverted),
`make phpstan` fails with `IgnavFlightSource.php:362:Parameter #1 $carrier of
class App\Domain\Flight\Itinerary constructor expects
App\Domain\Flight\Carrier, App\Domain\Flight\Carrier::Finnair|App\Domain\Flight\Carrier::Klm|null
given. [identifier=argument.type]`. A comment above the loop says so. To use
the carrier per leg, `$carriers` is now keyed by the leg's key instead of
appended; `in_array()` does not care about keys.

## Decisions

- **Error format `raw` with `-v`**: one line per finding,
  `file:line:message [identifier=...]`. The default `table` groups findings
  per file over several lines and wraps long messages; `raw` alone leaves out
  the identifier, which names the rule (Gate 1: *which rule failed and
  where*). `-v` also prints `Elapsed time` and `Peak memory` after the
  findings. `github` is one line too, but reads as noise outside Actions.
- **Paths in findings are container paths** (`/repo/api/src/...`): the raw
  format prints absolute paths, and the slice-1 `gate` helper mounts the repo
  at `/repo`. `/repo` is the repo root, so the file is unambiguous; the
  Makefile comment above the helpers says so. Mounting the repo at its host
  path instead would change the slice-1 helper for every gate; not done.
- **The php image name comes from `compose.yaml`** (`docker compose config
  --images php`, as node), so it follows `COMPOSE_PROJECT_NAME`
  (`frequent-flyer-php` here, `flights-ci-php` in CI). `test-offline` uses
  it too since the review (*Review fixes*, fix 2). Shown: with
  `COMPOSE_PROJECT_NAME=flights-ci-sim`, `make phpstan` built and used
  `flights-ci-sim-php` (image removed afterwards).
- **The image is built before use**, as `test-offline` does: `docker compose
  build --quiet php` (the php service has a build, no image to pull). A cached
  build takes about a second; after a `Dockerfile` change the gate rebuilds
  instead of running a stale image. Compose still prints two lines (`Image ...
  Building`, `Built`). In CI the install step's `compose run` builds it first.
- **Extensions by path**: strict-rules' `rules.neon`, and both of
  phpstan-phpunit's files, `extension.neon` (types) and `rules.neon` (its
  rules): the same set its `composer.json` lists for the extension installer.
- **`tmpDir: var/phpstan`**: the result cache lives in the git-ignored
  `api/var/` and survives between runs (in `/tmp` it would vanish with the
  container); a cached run takes under a second, a cold one about two.
- **`paths: src` only**: `tests` comes in slice 3; `api/tools/` does not exist
  until slice 5, and PHPStan fails on a path that does not exist.
- **No memory limit option**: peak memory is 79 MB, under PHP's default 128 MB.

## Known gaps

- `composer require` reported 23 advisories in 8 packages; all are Symfony
  packages the app already had (`symfony/config`, `filesystem`,
  `framework-bundle`, `http-client`, `http-foundation`, `http-kernel`,
  `routing`, `yaml`), none in the new PHPStan packages. The audit is slice 6.

## How proven (2026-12-03, on `48286b2` + this slice's changes, not committed as tests)

- Before the fixes: `phpstan analyse` on `src`, offline in the php container:
  the 10 findings in the table above, exit 1.
- After: `make quality` green: PHPStan `exit 0` with no findings, then
  `vue-tsc --noEmit` clean, `9 of 9 Mermaid blocks in 47 files parse`.
- A deliberate error (`strlen($itinerary->connectsVia())` in
  `AllowedConnectionAirports.php`) turns `make quality` red with one line and
  stops there (typecheck did not run):
  `/repo/api/src/Domain/Rules/AllowedConnectionAirports.php:35:Parameter #1 $string of function strlen expects string, App\Domain\Flight\Airport|null given. [identifier=argument.type]`,
  then `make: *** [Makefile:87: phpstan] Error 1`. Reverted.
- `make test` green: 141 PHP tests (256 assertions), 83 frontend tests.

Every deliberate break was reverted; `git status` shows only this slice's files.

## Review fixes (on `1631442`)

1. **The per-leg flight-number prefix is pinned.** The reviewer mutated
   `$carriers[$key]->value` to `$carrier->value` (the itinerary's carrier) and
   all 141 tests stayed green: the only flight-number assertion was `AY1302`
   on a single-carrier offer. New in `IgnavFlightSourceTest`:
   `test_each_leg_gets_its_own_carrier_code_as_prefix`, on the existing
   `twoLegOffer('KL', 'SK')` fixture, asserts `KL548` and `SK1716`. With the
   mutant (reverted): `1) ...test_each_leg_gets_its_own_carrier_code_as_prefix
   Failed asserting that two strings are identical. -'SK1716' +'KL1716'`,
   `Tests: 142, Assertions: 259, Failures: 1`. This matters before slice 5,
   which splits `toItinerary()`. Slice 3's expected count becomes 144, not 143.
2. **`make test-offline` works in every clone** (owner's decision, outside the
   slice, its own commit). It ran a hard-coded `flights-php:latest`, which
   exists only in a clone named `flights`; here it failed with `Unable to find
   image 'flights-php:latest' locally ... not found`, `Error 125`. It now runs
   `$(call gate_php,api) php bin/phpunit`: the same offline helper and image
   lookup as the gates, the repo mounted at `/repo` with cwd `/repo/api`
   instead of `api/` at `/app`. No test depends on `/app`. After: `OK (142
   tests, 259 assertions)` without network, and `make phpunit` (at `/app`)
   still green right after. The note in `00-status.md` says it is fixed.

Full run after the review fixes (on `1631442` + the fixes): `make test` green,
142 PHP tests (259 assertions) and 83 frontend tests; `make quality` green,
PHPStan 0 errors on `src`, `vue-tsc --noEmit` clean, `9 of 9 Mermaid blocks in
48 files parse`.

## Deviations from Gate 3

- Gate 3's neon has paths `src`, `tests`, `tools`, and `04-slices.md` gives
  slice 2 `src` and `tools`. This slice has `src` only, because `tools/` does
  not exist yet (slice 5 adds it). Slice 3 adds `tests`, slice 5 `tools`.
- Gate 3's code table names three files; `IgnavFlightSource.php` had four
  findings too (the baseline's 10 in `src`), fixed here as typing fixes. Its
  split into private methods stays in slice 5.
- Gate 3's call stack shows `vendor/bin/phpstan analyse`; the target adds
  `--no-progress --error-format=raw -v` (above).
