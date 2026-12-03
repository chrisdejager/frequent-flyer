# Slice 7: the dependency audit

Plan: `../04-slices.md`, slice 7; Gate 3 (`../03-program-design.md`): the
`Makefile` and `ci.yml` rows, the call stack note on `make audit`; Gate 2
(`../02-architecture.md`): *Flow* (*Audit*), decision 8. Shape: the owner's
`taskmaster` (`.github/workflows/audit.yml`, Makefile `audit`).

## Steps

- [x] `Makefile`: target `audit` (`composer audit --locked` in the php
  container, after `php-image`; `npm audit` in `web/` and
  `tools/docs-check/` in the node container). All three run, then it exits
  1 if any found an advisory. `DOCS_NODE` names the node service in
  `tools/docs-check/`, now shared by `setup` and `audit` — 2026-12-03
- [x] `.github/workflows/audit.yml`: job `audit` on pull requests, weekly
  (Monday 06:17 UTC) and on demand; logs in to GHCR and runs `make audit`
  (deviation from Gate 3 below) — 2026-12-03
- [x] Composer: all 23 advisories fixed by patch updates within 7.4 —
  2026-12-03
- [ ] npm, `web/`: fixed what is fixable within the constraints (vite,
  source-map-js, glob, @vue/test-utils); **14 vulnerable packages remain,
  each needing a major upgrade or an `overrides` entry: stopped for the
  owner** (below)
- [x] `AGENTS.md` (*Way of working*, *Running*), `docs/architecture.md`
  (*Quality gates*: text and diagram) — 2026-12-03

## Decisions

- **Severity: any advisory fails, in both tools.** That is the default of
  both: `composer audit` exits non-zero on every advisory (and on abandoned
  packages, Composer 2.11's default `--abandoned=fail`), and `npm audit`
  without `--audit-level` does too. Same rule for both ecosystems, nothing
  silenced, no ignore list. A higher npm level (`--audit-level=high`, a
  common choice) was not taken: every dependency here is a dev tool that runs
  on the developer's machine and in CI with network (a dev server, a test
  runner), where a "moderate" advisory such as esbuild's dev-server CORS hole
  is the real risk; and the project has few dependencies, so the noise is
  small.
- **Lock files only.** `composer audit --locked` and `npm audit` read
  `composer.lock` and `package-lock.json`; nothing has to be installed, so
  the CI job installs nothing. Checked: `npm audit` reported the same
  findings for the stashed old lock file with the new `node_modules` on disk.
- **One line per finding: not where the tools do not allow it.** Composer's
  formats are `table` (default), `plain`, `json` and `summary` (counts only);
  npm has its report or `--json`. Neither has a one-line format. Each tool
  prints its own report under a `== <tool> (<lock file>)` header line, one
  block per advisory (composer) or per vulnerable package (npm), each with
  the package, severity, title and advisory link. A formatter of our own over
  the JSON was not added: code to maintain (and to test, mutate and CRAP-check)
  for a report that is read once per red run.
- `COMPOSER_HOME=/tmp/composer` for the audit: CI runs the container as uid
  1001 with `HOME=/`, where composer warns that it cannot create its cache
  (seen locally with `HOST_UID=1001`); the CI install steps do the same.

## Deviation from Gate 3

- **The job lives in its own workflow, `.github/workflows/audit.yml`, not in
  `ci.yml`.** A `schedule` trigger in `ci.yml` would run `test`, `quality` and
  `images` every week too. The job is still named `audit`, so the required
  check of the owner's GitHub to-do keeps its name. `workflow_dispatch` added,
  as in taskmaster, to run it on demand.

## Advisories before

`make audit` on the lock files of the base commit (`f3d19ef`): exit 2.

```
== composer audit (api/composer.lock)
Found 23 security vulnerability advisories affecting 8 packages:
== npm audit (web/package-lock.json)
15 vulnerabilities (10 moderate, 2 high, 3 critical)
== npm audit (tools/docs-check/package-lock.json)
found 0 vulnerabilities
make: *** [Makefile:172: audit] Error 1
```

Composer (package, severity as reported, CVE):

| Package | Installed | Advisories |
| --- | --- | --- |
| symfony/config | 7.4.17 | CVE-2026-123824 (low, XXE in `XmlUtils::parse()`) |
| symfony/filesystem | 7.4.18 | CVE-2026-135803 |
| symfony/framework-bundle | 7.4.19 | CVE-2026-133762, CVE-2026-133747, CVE-2026-133745, CVE-2026-121619 |
| symfony/http-client | 7.4.19 | CVE-2026-133750, CVE-2026-133757, CVE-2026-133758, CVE-2026-134792, CVE-2026-121971 (high, `ScopingHttpClient` credentials to other origins), CVE-2026-123119 (low) |
| symfony/http-foundation | 7.4.19 | CVE-2026-121619, CVE-2026-133748, CVE-2026-135802, CVE-2026-135801, CVE-2026-118514 |
| symfony/http-kernel | 7.4.19 | CVE-2026-133743, CVE-2026-123339 (low) |
| symfony/routing | 7.4.18 | CVE-2026-133746, CVE-2026-133754, CVE-2026-118516 (medium) |
| symfony/yaml | 7.4.18 | CVE-2026-123792 |

npm, `web/` (15 vulnerable packages): `happy-dom` 15.11.7 (critical, 5
advisories), `tinypool` (critical, 2), `vitest` 2.1.9 (critical, through
tinypool, vite, vite-node, `@vitest/mocker`), `@vitest/mocker` (moderate, 2),
`vite-node`, `vite` 6.4.3 and nested copies (high, through esbuild),
`esbuild` ≤0.24.2 (moderate, GHSA-67mh-4wv8-2f99), `source-map-js` 1.2.1
(high, GHSA-68fv-2mgg-jv7q), `glob` 13.0.6 (moderate, 2), `minimatch`
(moderate, 2), `@vue/language-core`, `vue-tsc` 2.2.12, `editorconfig`,
`js-beautify`, `@vue/test-utils` 2.5.1 (moderate, through minimatch).

npm, `tools/docs-check/`: none.

## Updates

- `composer update symfony/config symfony/filesystem symfony/framework-bundle
  symfony/http-client symfony/http-foundation symfony/http-kernel
  symfony/routing symfony/yaml`: config 7.4.24, filesystem 7.4.25,
  framework-bundle 7.4.24, http-client 7.4.25, http-foundation 7.4.25,
  http-kernel 7.4.25, routing 7.4.24, yaml 7.4.25. Only these 8 packages
  changed; `composer.json` unchanged (`bump-after-update`: no requirements to
  update).
- `npm audit fix` in `web/` (no `--force`): vite 6.4.6, source-map-js 1.3.0,
  glob 13.0.7, @vue/test-utils 2.6.0. `package.json` unchanged.

## Advisories after

`make audit`: exit 2.

```
== composer audit (api/composer.lock)
No security vulnerability advisories found.
== npm audit (web/package-lock.json)
14 vulnerabilities (10 moderate, 1 high, 3 critical)
== npm audit (tools/docs-check/package-lock.json)
found 0 vulnerabilities
make: *** [Makefile:172: audit] Error 1
```

What remains in `web/` (all dev dependencies: test runner, DOM for tests,
type checker; `vue`, the only runtime dependency, is clean), and why it is
not fixed here — every route is a major upgrade or a constraint change, so
the slice stops for the owner:

| Group | Vulnerable packages | Only fix |
| --- | --- | --- |
| vitest | vitest 2.1.9 (critical), tinypool (critical), vite (high; the copies nested under vitest and vite-node), esbuild ≤0.24.2, vite-node, @vitest/mocker | vitest 5.1.2: major (`^2.1.0`) |
| happy-dom | happy-dom 15.11.7 (critical, 5 advisories) | happy-dom 21.0.4: major (`^15.11.0`) |
| vue-tsc | vue-tsc 2.2.12, @vue/language-core, minimatch 9.0.9 | vue-tsc 3.3.14: major (`^2.1.0`) |
| @vue/test-utils | @vue/test-utils 2.6.0 (latest), js-beautify 2.0.3 (latest), editorconfig 3.0.2, glob 13.0.7, minimatch 10.2.6 | none upstream: the latest js-beautify still requires `editorconfig ^3.0.2` and `glob ^13.0.6`, both vulnerable (fixed in editorconfig 4 and glob 14.0.6); only an npm `overrides` entry would force them |

## Proof

- `make audit` red before (above, exit 2) and still red after, on `web/`
  only; composer and `tools/docs-check/` green.
- The audit as CI's uid: `HOST_UID=1001 HOST_GID=1001 make audit` gives the
  same result, without composer's cache warning.
- `make test`: 167 PHP tests (411 assertions), 83 frontend tests, green.
- `make quality` (after `git fetch origin main`): green; PHPStan clean, CRAP
  all 94 methods below 10, mutation 181 mutants 0 surviving (MSI 100, merge
  base e64b58d), typecheck, 11 of 11 Mermaid blocks parse.
- The CI job: proven when it runs on the pull request (orchestrator). It will
  be red until the npm advisories above are resolved.
