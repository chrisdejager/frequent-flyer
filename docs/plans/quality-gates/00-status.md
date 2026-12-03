# Status: quality gates

Roadmap phase 0, item 1. Branch: `quality-gates`.

- Gate 1 — Product: APPROVED 2026-12-03
- Gate 2 — Architecture: APPROVED 2026-12-03 (re-approved after the report-folder change)
- Gate 3 — Program Design: APPROVED 2026-12-03
- Gate 4 — Slice plan: APPROVED 2026-12-03
- Gates 2–4 addendum (dev image from GHCR, decision 9): APPROVED 2026-12-03

Mode: autopilot (owner, 2026-12-03). Exception for this feature (owner):
no stacked pull requests; all slices on the branch `quality-gates`, in
logical commits (at least one per slice), and one pull request at the end.

## Resume here
Draft pull request chrisdejager/frequent-flyer#2 is open for CI feedback. Open: slice 7's npm upgrades (owner chose option A). CI on cd830a7: `test`, `quality`, `images` green; `audit` red only on those npm advisories. Slice 5's CI proof waits for a pull request run. Before it: dockerd running and the PHP image
buildable in the cloud session (see *Notes for a fresh session*).

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. Tracer bullet: `make quality`, frontend side — `slices/01-tracer-bullet.md`
- [x] 2. PHPStan on the backend code — `slices/02-phpstan-src.md`
- [x] 3. PHPStan on the tests — `slices/03-phpstan-tests.md`
- [x] 4. Coverage and mutation testing on the diff — `slices/04-coverage-mutation.md`
- [x] 5. The php dev image from GHCR — `slices/05-dev-image-ghcr.md`; proven in CI on cd830a7 (`test`, `quality`, `audit` pulled the image with `GITHUB_TOKEN`) and by the hook on two session resumes
- [x] 6. CRAP check, and the code it finds made green — `slices/06-crap.md`
- [ ] 7. Dependency audit — `slices/07-audit.md`; composer fixed, 14 npm advisories in `web/` wait for the owner (major upgrades or overrides)

## Owner decisions (Gate 1, 2026-12-03)
0. (Slice 7, 2026-12-03) The npm advisories in `web/` are fixed in this
   feature: vitest, happy-dom and vue-tsc to their new majors, and an
   `overrides` entry for the js-beautify chain.
0. (Slice 4 review, 2026-12-03) Changed `src` lines that no mutator touches
   pass the diff gate even when no test runs them: accepted as a known gap.
1. **Red on day one is fixed here.** This feature splits
   `IgnavFlightSource::toItinerary()` purely structurally, guarded by the
   adapter tests; phase 0 item 3 then only moves the rules into the domain.
2. **Tests are analysed too**, at the same level, fixed in their own slice.

## Assumptions and open questions
- Owner (2026-12-03): no Mac, so the amd64-only dev image is enough; the GHCR
  package's visibility and Actions access are unknown — to be checked in the
  package settings.
- Slice 5 proof: the cloud hook ran on a session resume and reached
  `make setup` with the pulled image (2026-12-03).

Found on the way, outside this feature: `make test-offline` runs
`flights-php:latest`, but compose names the image after the checkout folder,
so it fails in other clones. Fixed during slice 2 (its own commit):
`test-offline` now runs through the Makefile's `gate_php` helper, which looks
the image up with `docker compose config --images php`.

## Notes for a fresh session
- Talk to the owner in Dutch; everything in the repo stays English. Short
  answers first; ask when unsure.
- Branch: `quality-gates`, plan docs and all slices (owner's exception to
  stacked pull requests, see *Mode*). One pull request to `main` at the end,
  merged with a merge commit (git-workflow).
- The owner's other projects `chrisdejager/flowkey` and
  `chrisdejager/taskmaster` already have this setup (Makefile targets
  `coverage`, `crap`, `infection`, `quality`, `audit`, `docs-check`,
  `tools/crap-check.php`): reuse their shape where Gate 3 does not differ.
- Owner to-do on GitHub: allow merge commits only, protect `main`, make `test`,
  `quality` and `audit` required checks.
- Docker is not running in a fresh cloud session; the Makefile needs it. See the
  `claude-cloud-docker` skill. The repo has no cloud hook yet, so by hand:
  start dockerd, write a git-ignored `compose.override.yaml` with the proxy CA,
  and, because `apk` and `pecl` in `docker build` do not trust the proxy CA,
  first build a local `php:8.4-fpm-alpine` that appends the CA to
  `/etc/ssl/certs/ca-certificates.crt`. Then `make setup` works.
- The baseline measured PHPStan on a scratch copy with PHP 8.3; the gate runs in
  the project's PHP 8.4 container.
