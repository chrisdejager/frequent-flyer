# Baseline: the codebase against way-of-working

Measured 2026-12-03 on `main` + the way-of-working opt-in. Read-only: nothing
was changed to take it. Evidence is `file:line` (paths from the repo root) or a
command. Items marked *(inferred)* were not verified by running anything.

Status: **meets**, **partial** or **gap**. Size: S / M / L. Kind: *struct*
(no behaviour change) or *behav*.

## Measurements

| What | Result | How |
|---|---|---|
| PHPStan max + strict-rules + phpunit ext | **157 errors: 10 in `src`, 147 in tests** (93 × offsetAccess.nonOffsetAccessible, 29 × argument.type) | throw-away copy, PHPStan 2.3 phar, `phpVersion: 80400` |
| PHPStan without strict-rules | level 6: 7 (src 2) · level 8: 28 (src 2) · level 9: 140 (src 6) | same |
| `vue-tsc --noEmit` (`strict: true`) | 0 errors; 26 with the stricter flags (`noUncheckedIndexedAccess` etc.), 24 of them in tests | `npx vue-tsc` |
| Backend tests | 141 tests, 256 assertions, green (SmokeTest needs PHP 8.4) | `vendor/bin/phpunit` |
| Frontend tests | 83 tests, green, 2 s | `npx vitest run` |
| Mermaid blocks | 4 / 4 parse (`architecture.md:13,66`, `roadmap.md:26,44`) | mermaid@11 + jsdom, scratch copy |
| CRAP, coverage, mutation score | **not measurable**: no pcov/Xdebug, no Infection/Stryker | — |
| Git history on `main` | 159 commits, 0 merge commits, 0 pull requests ever | GitHub REST API |

## code-quality

| Rule | Status | Evidence | Size | Kind |
|---|---|---|---|---|
| Strict static analysis as a gate | gap | no PHPStan/ESLint config or dependency; see measurements | M | struct |
| CRAP < 10 | gap | not measurable; `IgnavFlightSource::toItinerary()` (`api/src/Infrastructure/Source/IgnavFlightSource.php:198-377`) has ~51 decision points, so it fails at any coverage *(inferred from a branch count)* | M | struct |
| Mutation testing | gap | only by hand, logged in `docs/history/` | M | struct |
| Illegal states impossible, parse at the boundary | partial | good: `Money`, enums, `Segment`, `BookingLink`. **M7 still open**: `SearchController.php:30` never checks `getLastErrors()`, so `2026-02-31` becomes 2026-03-03; no test. `Itinerary` does not check that segments connect; `Route` allows from == to. `bookingRef` is a bare `?string`: the adapter accepts any string (`IgnavFlightSource.php:369`), the controller demands 32 hex (`BookingLinkController.php:23,80`) | S–M | M7 behav |
| Parse outside input once (frontend) | gap | **M10 still open**: `web/src/api.ts:16,28` cast `response.json()` without validation; `api.ts:12-13` reads `body.error` from `any` | S | behav |
| One decision in one place | partial | unknown carriers dropped in the adapter (`IgnavFlightSource.php:224-227`) *and* by `AllowedCarriers`; route pattern decided in the adapter (`:367`); `CARRIER_PRIORITY` still encodes the baggage rule ADR-0005 removed (`:38-47, :232`) | M | behav |
| Honest tests, no mocks of what you own | meets / partial | backend: 0 `createMock`, hand-written fakes in `api/tests/Double`. Frontend: `App.spec.ts:6` mocks its own `api` module and asserts call arguments | S | struct |
| A test is code too | partial | orphaned `api/tests/Fixtures/brightdata-ams-hel.json`; dead `api/src/Domain/Rules/ConnectsRequestedRoute.php` (no reference in src, tests or config) | S | struct |
| Minimal dependencies | meets | Symfony components only; frontend runtime only `vue`. `composer.json` says `php >=8.2`, project needs 8.4 | S | — |
| Idempotency | meets (n/a) | read-only API; booking-link failures are never cached | — | — |

## test-pyramid

| Level | Backend | Frontend | Status |
|---|---|---|---|
| Unit | 44 (domain 40, architecture 3, smoke 1) | 39 (pure TS modules) | partial: the middle is larger than the base |
| Sociable unit | 5 (`SearchFlightsHandlerTest`, real domain + in-memory source) | 44 component tests, DOM-mounted with real children | meets |
| Integration | 26 through the real container + 3 wiring tests; 66 adapter tests on recorded ignav fixtures | — | meets |
| Acceptance (Behat) | 0 | — | gap, planned (`docs/plans/behat-feature-tests/`) |
| End-to-end (Playwright) | 0; `scripts/smoke-test.sh` in CI | — | gap, planned |

- Fakes behind ports and `--network none` in CI: **meets**.
- Isolation: **partial**. `cache.app` is filesystem-backed in tests and
  survives runs; `BookingLinkSourceWiringTest.php:39-41` works around that with
  a random ref instead of an array cache under `when@test` (S, struct).

## ddd-architecture

| Rule | Status | Evidence | Size | Kind |
|---|---|---|---|---|
| Contexts visible in code | gap | one flat `api/src/Domain/{Flight,Rules,Pricing,Traveller,Booking,Port}`; the roadmap's 7 contexts (`docs/roadmap.md:42-67`) don't appear; Booking is missing from that map | M | struct |
| Dependencies towards the core | partial | `roadmap.md:69` says "from supporting to core", its diagram (`:59-64`) draws Search → Reference/Fares | S (doc) | — |
| Architecture test | partial | `api/tests/Architecture/DomainPurityTest.php:11-24` only `str_contains` for `Symfony\|Doctrine\|Psr\|Twig`. Unchecked: Domain → Application/Infrastructure, Application → Infrastructure/Symfony, I/O in Domain. No violation exists today | S | struct |
| Plain application layer | partial | no clock port (`SearchFlightsHandler.php:28`); demo route hard-coded in the handler (`:31-34, :52-57`); `BookingLinkController.php:41` calls the port without a use case | S | struct |
| Rules in the domain, not the ACL | partial | self-transfer exclusion, carrier choice and carrier/airport filtering live in `IgnavFlightSource` (`:203, :224-238`). `web/src/booking.ts:24` assumes "SK means all legs SK" — an implicit contract with the backend | M | behav |
| No vendor ids in the core | partial | `Itinerary::$bookingRef` is the ignav id (`Itinerary.php:17-18`); `Money::format()` is presentation in the domain (`Money.php:63`) | S | struct |
| Errors mapped once at the edge | partial | try/catch per controller (`SearchController.php:44-53`, `BookingLinkController.php:42-45`); no exception listener, so a 500 gets Symfony's default body | S | behav |
| Explicit wiring | partial | ports aliased explicitly with wiring tests, but `autowire` covers all of `src/` including Domain (`api/config/services.yaml:21-27`) | S | struct |
| Logic out of the UI | mostly meets | rules in plain TS (`roundTrip.ts`, `freshness.ts`, `booking.ts`). Leftovers: `App.vue:28-32, 99-104`, `OptionCard.vue:22-24`, `TotalBar.vue:36-39`; carrier labels, airport time zones and € formatting duplicated from the backend | S | struct |
| Domain events | gap (n/a yet) | none; `PriceHistory::record` (`SearchFlightsHandler.php:38`) is the first candidate once there are writes | M | struct |
| Glossary | gap | none. Conflicts: Itinerary vs "option"; *leg* = one-way trip (frontend) vs segment (adapter); *outbound* = NL→FI (`Direction.php:12`) vs the UI's first leg; Carrier vs Airline; RuleSet vs Conditions; `through` vs `ThroughTicket`; code's `Route` (origin–destination) vs phase 2's saved Route; Traveller vs User | S doc / M renames | struct |

## debuggability

| Rule | Status | Evidence | Size |
|---|---|---|---|
| Request id: incoming or generated → response, error body, every log line | gap | nothing in `api/`, `docker/nginx/default.conf` or `web/src/api.ts` | M |
| Structured JSON logs to stderr | partial | stderr, but plain text at warning+ (`services.yaml:13-17`, pinned by `LoggerConfigurationTest:48`) | S |
| One log line per use case | gap | only adapter warnings; an info line would be dropped | S–M |
| Step debugger without a rebuild | gap | no Xdebug in `docker/php/Dockerfile` | S |
| Production reproducible locally | partial | `make smoke` runs the prod images offline; no replay of recorded ignav data outside the tests | M |
| `docs/debugging.md` | gap | missing | S |

The existing plan `docs/plans/debuggability/00-status.md` misses: taking the id
from an incoming header (nginx), the id on ignav calls, a log line per use case
(its "no command bus, so no middleware" misreads the skill: one decorator or
kernel listener will do), 500 bodies, surfacing the id in the frontend's error
message, a replay flight source, and a container test that the id reaches a log
line.

## living-docs

| Rule | Status | Evidence | Size |
|---|---|---|---|
| `architecture.md` with diagrams | partial | components + sequence; no context map (only the target one in the roadmap); see drift below | S |
| `glossary.md`, `debugging.md`, `dependencies.md` | gap | all three missing; no `composer audit` / `npm audit` anywhere | S–M |
| External resources in one place | partial | spread over `README.md`, `docs/deployment.md:36,64-67`, `app.env.example` | S |
| Every doc listed in `AGENTS.md` | partial | `docs/deployment.md` is not | S |
| Diagrams in Mermaid, parsed by a gate | partial / gap | `deployment.md:9-13` is ASCII; no docs check in Makefile or CI | S |
| ADRs | meets | 0001–0008 in order, 0004 ↔ 0008 linked both ways | — |
| One agent instruction file | meets | `AGENTS.md`, `CLAUDE.md` is a pointer | — |

Doc ↔ code drift:

1. `docs/architecture.md:79` lists "carriers, stops, connections ≤120 min,
   route"; `RuleSet::standard` (`api/src/Domain/Rules/RuleSet.php:24-30`) has
   AllowedConnectionAirports and HelsinkiTimeWindow too, and no route rule (the
   route rule is the dead `ConnectsRequestedRoute`).
2. `architecture.md:80-82` omits `PriceHistory::record` and `Traveller::byId`;
   Traveller and Booking are not in the component diagram.
3. `docs/plans/general-flight-finder/00-status.md:53-54`: stray `</content>`
   `</invoke>` committed.
4. `compose.prod.yaml:4`: "later: CI" — CI already builds the images.
5. `docs/deployment.md:72` "closes I7" only resolves in `docs/history/handoff.md:31`.
6. Empty `api/src/Controller/` (only a `.gitignore`); routes point to `Infrastructure/Http`.

## git-workflow and software-factory

| Rule | Status | Evidence | Size |
|---|---|---|---|
| A branch + PR per unit, merge commits, never squash | gap | everything pushed straight to `main` | M (habit) |
| Repo enforces merge commits, `main` protected | gap | squash and rebase allowed, no protection | S (owner, GitHub settings) |
| CI on pull requests | partial | `ci.yml:6-9` runs tests, build and smoke; no static analysis, CRAP, mutation or docs check | S–M |
| Feature folders follow the template | partial | `debuggability/`, `behat-feature-tests/` lack Mode, Resume here, Slices, Assumptions; `general-flight-finder/` is an intake record, not gated | S |
| `00-status.md` ≤ ~60 lines, logs in `slices/` | gap | `sas-price-unknown` 111 lines; no `slices/` anywhere | S |
| Finished features in `docs/history/`, nothing stale | partial | `sas-price-unknown` deferred since 2026-10-03, its experiment dates have passed | S |
| Quality gates from slice 1 | gap | none (see code-quality) | L |
