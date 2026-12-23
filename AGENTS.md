# Frequent Flyer

A personal flight finder for someone who flies the same route again and again:
set up one route from A to B once, with your own conditions, and find the best
flight in one click, booked directly with the airline. A proof of concept for
one user: no database, no accounts; anyone else runs their own instance with
their own ignav key.

Today it is an MVP that searches one route: the rules come from the route
sent with each search (`?route=`, `docs/adr/0009-route-in-the-address.md`),
and only the **default route** is code, in the frontend: `DEFAULT_ROUTE` in
`web/src/route.ts`, AMS ⇄ HEL direct only, AMS ⇄ TKU with at most 1
connection.

Baggage costs are deliberately not included (simplification) — why, and how to
bring them back, is in `docs/adr/0005-exclude-baggage-costs.md`.

## Way of working

This project follows way-of-working
([github.com/chrisdejager/skills](https://github.com/chrisdejager/skills)).
This `AGENTS.md` wins over those skills where they differ.

- **Diagrams: Mermaid**, as text in the Markdown docs (renders on GitHub).
- **Quality gates: `make quality`**, next to `make test`; both must be green.
  It covers PHPStan on `api/src`, `api/tests` and `api/tools` (level max,
  strict-rules, no ignores, no baseline, with PHPat checking the layer rules
  of `docs/architecture.md`), one PHP suite run with coverage,
  the CRAP check (every method below `CRAP_LIMIT`, 10: split the method, test
  it, or both), mutation testing of the `api/src` lines changed since the
  merge base with `origin/main` (MSI 100: kill every surviving mutant with a
  test; never lower the threshold or exclude a mutator), the frontend type
  check (`vue-tsc`) and a parse of every Mermaid block in `docs/` and the
  READMEs, without network. Fetch `origin/main` before `make quality`: a stale
  one gives a wrong diff. Next to the gates, with network, `make audit`
  checks the lock files for known advisories (composer and npm, any
  severity); CI runs it on pull requests and weekly
  (`.github/workflows/audit.yml`). A red audit is fixed by updating the
  dependency, never by an ignore list. Tests read a JSON response through
  `App\Tests\Support\JsonBody` (`get('options.0.origin')`), not by indexing
  the decoded `mixed`: a missing path fails the test.

## Language

Everything in the repo is in English: code, comments, UI copy, docs and commit
messages. Historical logs (`docs/history/*/plan.md`, `progress.md`) are still in
Dutch and are not translated.

## Read this first in a new session

- **`docs/roadmap.md`** — the main plan: phases from the demo route to a
  personal flight finder, and what is still open. Start here.
- `docs/plans/README.md` — features in progress, one folder each:
  `00-status.md` (state and owner decisions), `01-product.md` through
  `04-slices.md`, mockups and measurements. New features go here too.
- `docs/plans/general-flight-finder/00-status.md` — the owner's decisions
  behind the roadmap.
- `docs/adr/` — lasting decisions.
  Change a decision with a new ADR; never rewrite an old one.
- `docs/architecture.md` — contexts, components, layers, the main search flow
  and the quality gates, as diagrams.
- `docs/debugging.md` — where the logs are and how to find one request in
  them by its request id; reproducing a problem locally.
- `docs/glossary.md` — the app's words, one meaning each, per context, with
  the names the code uses today. Use these words in new plans, code and UI
  copy; existing code names follow when the glossary's *Code follows* says.
- `docs/history/` — finished plans and the session handoff log of the MVP.
  A finished feature folder moves there from `docs/plans/`.

## Running

The Makefile is the interface; every tool runs in a container (`make help`).

```bash
make setup           # first use or after switching branches; idempotent
make php-image       # the php dev image for docker/php/: local, else pulled from GHCR, else built here (docs/external/ghcr.md)
make up              # app at http://localhost:8080
make test            # PHP suite + frontend suite
make phpunit         # PHP suite only
make test-offline    # PHP suite with --network none: proves no test touches the network
make web-test        # frontend suite only
make build           # frontend production build
make smoke           # build the production images and smoke-test them without internet
make quality         # all quality gates, without network; stops at the first red one
make phpstan         # backend static analysis (PHPStan, level max; config api/phpstan.dist.neon)
make coverage        # PHP suite with coverage (pcov); Crap4J, XML and JUnit in api/var/coverage/
make crap            # CRAP check of the coverage run: fails on any method at or above CRAP_LIMIT (10)
make mutation        # mutation testing (Infection) of the src lines changed since INFECTION_BASE (origin/main), MSI 100
make mutation-all    # mutation testing of all of api/src; reports the MSI, no threshold
make typecheck       # frontend type check (vue-tsc)
make docs-check      # parse every Mermaid block in docs/ and the READMEs
make audit           # known advisories in composer.lock and both package-lock.json files; needs network, not part of quality
```

The PHPUnit config is `phpunit.dist.xml`; the working directory in the container is `/app` (= `api/`).

## Stack choices for this project

The owner's default stack (PHP/Symfony, DDD) leaves a few things per project.
Here they are decided; don't reopen them without the owner:

- **Frontend: Vue 3** (`web/`). **Backend: Symfony** (`api/`).
- **No database yet.** Nothing is stored; `PriceHistory` is a port with a
  `NullPriceHistory`. A database may come later, as its own feature.
- **No commands yet.** The API only reads: plain `GET` endpoints calling a
  handler, no command bus. Commands may come later, as their own feature.
- **Tests are a pyramid:** mostly PHPUnit (including API tests through the real
  container), far fewer Behat scenarios — only features a non-technical person
  should be able to read — and, later, a handful of Playwright flows. Behat is
  not set up yet: see `docs/plans/behat-feature-tests/`.

## Constraints

- PHP 8.4 / Symfony 7.4 LTS + Vue 3.
- `declare(strict_types=1)` everywhere; `src/Domain/**` is framework-free and
  `src/Application/**` uses only itself and the domain (PHPat's layer rules in
  `tests/Architecture/LayerRules.php` check this inside PHPStan;
  `StrictTypesTest` checks `strict_types`).
- Money amounts always in whole cents as int.
- What a route may hold, as the API enforces it: airlines from AY/SK/KL;
  airports from AMS/HEL/TKU/ARN/CPH (until phase 2), 1–3 per side; at most
  1 connection, of 1–720 minutes.
- **No test may touch the network.** External credits are small: ignav
  1,000 requests/month.

## How this codebase learned to work

Three final reviews found six serious bugs. **None was inside a single
component** — all were in the seam between them: adapter versus rule, domain
versus wiring, caller versus mapper.

- Measure behaviour through the **real container** (`WebTestCase`), not around
  the configuration. A factor-100 error in a parameter stayed invisible because
  both the tests and a manual check passed the value in themselves.
- Distrust a test that works around a problem instead of closing it.
- A fix without a test that fails *without* that fix is not a fix. Prove it with
  a mutation.
- Verify review findings empirically before accepting *or* rejecting them.
