# Slice 6: the CRAP check, and the code it finds made green

Plan: `../04-slices.md`, slice 6; Gate 3 (`../03-program-design.md`):
*Types & signatures*, *Test plan*, least confident decisions 1, 3, 4, 5.
Reference: the owner's `flowkey` and `taskmaster` copies of `crap-check.php`
(identical), followed unless noted below.

## Steps

- [x] `api/tools/crap-check.php`: strict types, PHPStan-clean at level max;
  exits 0, 1 or 2 (Gate 3 contract), one line per offender — 2026-12-03
- [x] `api/phpstan.dist.neon`: `tools` added to the paths (the directory has
  had `mutation.sh` since slice 4, and now has PHP) — 2026-12-03
- [x] `Makefile`: `CRAP_LIMIT ?= 10` in the project-settings block next to
  `INFECTION_BASE`; target `crap` (offline gate, depends on `coverage`,
  reads `api/var/coverage/crap4j.xml`); `quality` is
  `phpstan coverage crap mutation typecheck docs-check` — 2026-12-03
- [x] The three offenders of the first run split (below), behaviour
  unchanged; 19 tests added first to pin what the split moves — 2026-12-03
- [x] `AGENTS.md` (*Way of working*, *Running*), `docs/architecture.md`
  (*Quality gates*: text and diagram), `docs/roadmap.md` (phase 0 item 3:
  the split is done, the rules still move) — 2026-12-03

## The script

`php tools/crap-check.php <crap4j.xml> <limit>`, in the php container in
`api/`, through `make crap` with `CRAP_LIMIT`:

- reads `/crap_result/methods/method` with SimpleXML (XPath, so a document
  of another shape lists no methods instead of failing on a null property);
- exit 0: `CRAP: all 94 methods below 10.`
- exit 1: a header line, then one line per method at or above the limit, in
  the report's order, in Gate 3's format: `  37.0  Class::method (complexity
  37, coverage 97.53%)`;
- exit 2, one `CRAP: ...` line on stderr: a missing argument or a
  non-numeric limit, a report that cannot be read or parsed (libxml's own
  warnings are silenced, so it stays one line), and a report that lists no
  methods. The last one is the fix over flowkey's and taskmaster's copy,
  which passes it (shown below).

## First run (before), on `b9d4650` + the script

`make crap`, 76 methods in the report:

```text
CRAP: 3 method(s) at or above 10; split, test, or both:
  16.3  App\Infrastructure\Source\IgnavBookingLinkSource::pickDirect (complexity 15, coverage 82.14%)
  11.1  App\Infrastructure\Source\IgnavFlightSource::read (complexity 11, coverage 90.7%)
  37.0  App\Infrastructure\Source\IgnavFlightSource::toItinerary (complexity 37, coverage 97.53%)
make: *** [Makefile:144: crap] Error 1
```

`read()` and `toItinerary()` were expected; `pickDirect()` is the one other
offender. All three are in the ignav adapters, so the slice did not grow
beyond them (no *Stop and ask*). None goes green by tests alone: at 100%
coverage CRAP equals the complexity, and the new tests took `pickDirect()` to
100% but left it at 15.0.

## After

`make crap`: `CRAP: all 94 methods below 10.` The highest is
`IgnavFlightSource::legsOf` at 8.0. Every method of the split is at 100%
coverage, so its CRAP is its complexity:

| Before | After (CRAP) |
|---|---|
| `IgnavFlightSource::read` 11.1 | `read` 7, `decode` 6, `offersIn` 2, `routeContext` 1 (also used by `logHttpError`) |
| `IgnavFlightSource::toItinerary` 37.0 | `toItinerary` 5, `legsOf` 8, `legOf` 4, `segmentOf` 7, `airport` 2, `utcTime` 4, `flightNumber` 3, `carrierOf` 3, `serves` 2, `patternOf` 3, `priceOf` 7, `cents` 1, `bookingRef` 3 |
| `IgnavBookingLinkSource::pickDirect` 16.3 | `pickDirect` 7, `linksOf` 3, `directLink` 6, `amountOf` 3 |

Untouched methods keep their score (`observedAt` 5.02, at 60% coverage: its
catch branch is not covered, which the mutation gate does not see because
the method did not change).

## Tests added first (146 → 165)

Each passed on the code before the split, so each pins existing behaviour.
`CollectingLogger` now records a warning as PSR-3 would show it, with the
context interpolated, so a test sees a missing context value.

`IgnavFlightSourceTest` (+15): an empty `ignav_id` gives no booking ref; a
ticket with no Helsinki endpoint (AMS→TKU) gets `ThroughTicket`; an offer
without `requires_self_transfer` is kept; a price of exactly
`MAX_TICKET_PRICE_EUROS` is kept; a numeric-string amount (`'266.50'`) is
read as euros; an amount rounds to the nearest cent (data provider:
248.994 → 24899, 248.996 → 24900); an unknown departure airport is
rejected; an empty arrival time is rejected (read as "now" it would be after
the departure and give a valid segment); a non-string time is rejected; an
integer flight number is read (`1302` → `AY1302`); an HTTP error and a
transport error are each logged with route and reason; unreadable JSON is
logged with route and reason; a JSON body that is no object yields no
results, with and without a logger. The missing-itineraries and
skipped-offers tests now assert the whole warning; the skipped test has one
valid offer, one unknown carrier and one non-array offer
(`2 offer(s) skipped for route AMS→HEL (2026-10-17).`).

`IgnavBookingLinkSourceTest` (+4): equally cheap direct links keep the
first; a direct link without a usable price (none, or `'n/a'`) counts as the
most expensive but is still a link on its own; a price given as a numeric
string counts; unusable entries (a non-array option, links that are not a
list, a non-array link, an http link, a link without provider name, an OTA)
are skipped, not the end of the list.

The split with only the old tests, through `make mutation`: `181 mutants, 30
surviving (28 escaped, 2 not covered), MSI 83.43%`. Among them, with the
test that kills each: `IgnavBookingLinkSource` `LessThan` (equally cheap)
and `CastFloat` in `amountOf` (numeric-string price); `IgnavFlightSource`
`NullSafeMethodCall` on the shape-change warning (no-object body, no
logger), `Minus` in the skipped count and the context `SpreadRemoval`,
`ArrayItem*` mutants of every warning (the interpolated assertions),
`CatchBlockRemoval` and `MethodCallRemoval` in `decode` (transport error),
`FalseValue` on the self-transfer default, `LogicalOr` in `utcTime` (empty
arrival time, non-string time), `LogicalOrAllSubExprNegation` in
`patternOf` (through ticket), `GreaterThan` on the price limit and both
`RoundingFamily` mutants. With the new tests: 0.

## The split

`IgnavFlightSource`, all private, the same results for every input:

- `read()` decodes (`decode()`), finds the offers (`offersIn()`), maps each
  array offer, and logs the skipped count as offers minus itineraries
  (before: a counter).
- `decode()` holds the three catch blocks; it returns null after logging.
  A JSON value that is no object or array becomes `[]`, which has no
  itineraries either, so `read()` logs it as a shape change as before.
- `toItinerary()`: self-transfer, then `legsOf()` and `priceOf()`, then
  `serves()` (the route check); builds the itinerary with `carrierOf()`,
  `patternOf()` and `bookingRef()`.
- `legsOf()` returns each leg with the airline that sells it
  (`array{carrier: Carrier, segment: Segment}`, through `legOf()` and
  `segmentOf($leg, $carrier)`), so the per-leg flight-number prefix of
  slice 2 needs no second parse and no unreachable null check.
- `carrierOf(non-empty-list<Carrier>): Carrier` keeps the priority loop and
  its PHPStan proof: with `Carrier::Sas` left out of `CARRIER_PRIORITY`
  (tried, reverted), `make phpstan` fails with
  `IgnavFlightSource.php:369:Method ...::carrierOf() should return
  App\Domain\Flight\Carrier but returns
  App\Domain\Flight\Carrier::Finnair|App\Domain\Flight\Carrier::Klm|null.
  [identifier=return.type]`.

`IgnavBookingLinkSource::pickDirect()` keeps the loop and the comparison;
`linksOf()`, `directLink()` and `amountOf()` take the checks.

Equivalent mutants are designed out, not ignored: a check only for types
sits before a typed call, so its mutant fails with a `TypeError` under
strict types instead of passing through `??`.

- `json_decode(..., flags: JSON_THROW_ON_ERROR)` and
  `new FlightSourceUnavailable(..., previous: $e)` use named arguments: the
  default depth (512) and code (0) are the same values, without a literal
  whose ±1 mutant no test can tell apart (both survived the first
  `mutation-all`).
- `priceOf()` converts the amount to float once and passes it to
  `cents(float)`. The first version compared `(float) $amount` with the
  limit, and its one surviving mutant
  (`IgnavFlightSource.php:408 [M] CastFloat`) was equivalent: PHP compares a
  numeric string with a float numerically. Now a removed cast reaches the
  typed parameter and fails.
- `amountOf(): float` does the same for the booking-link price.
- The `catch` around `Money::fromCents()` is removed: `Money` throws only
  for negative cents, and `priceOf()` passes only cents above 0, so the
  branch could not run (its mutant was "not covered" in the first
  `mutation-all`).

## How proven (2026-12-03, on `b9d4650` + this slice's changes)

The script's exits, each run through the php image offline (the report
files in the git-ignored `api/var/`, removed afterwards):

- **Below the limit**, `make crap`: `CRAP: all 94 methods below 10.`, exit 0.
- **At the limit**, a report with one method at CRAP 10 and one at 9.99,
  limit 10: `CRAP: 1 method(s) at or above 10; split, test, or both:` /
  `  10.0  App\Probe::atLimit (complexity 10, coverage 100%)`, exit 1. With
  the real report, `make quality CRAP_LIMIT=7` stops at `crap` with the seven
  methods at 7 or 8 listed and `make: *** [Makefile:144: crap] Error 1`;
  mutation, typecheck and docs-check did not run.
- **Unreadable report**: a missing file gives `CRAP: cannot read the Crap4J
  report var/crap-proof/nope.xml`, exit 2; a truncated XML file the same
  line, exit 2; no limit gives `CRAP: usage: php tools/crap-check.php
  <crap4j.xml> <limit>`, exit 2.
- **Empty report** (`<methods/>`, as PHPUnit writes it for no classes):
  `CRAP: the Crap4J report var/crap-proof/empty.xml lists no methods; did
  the coverage run measure anything?`, exit 2; a document of another shape
  the same. flowkey's copy on the same empty report: `CRAP: all 0 methods
  below 10.`, exit 0.

PHPUnit itself did not produce an empty report here: a run that executes no
test (`--filter no_such_test`) still lists all 94 methods at 0% coverage
(exit 1, 29 methods listed), and a `<source>` that matches no file writes no
report at all (PHPUnit warning `Configured filter does not match any files`).

- **PHPStan covers `tools`**: a deliberate `strlen(1);` after the last line
  gave `/repo/api/tools/crap-check.php:56:Unreachable statement - code above
  always terminates. [identifier=deadCode.unreachable]`, Error 1. Reverted.
- **`make quality` green in 15.2 s**: PHPStan 0 errors,
  `OK (165 tests, 409 assertions)` with coverage,
  `CRAP: all 94 methods below 10.`, `Mutation testing: src lines changed
  since origin/main (merge base e64b58d): 303`, `mutation: 181 mutants, 0
  surviving (0 escaped, 0 not covered), MSI 100% (minimum 100%)`,
  `vue-tsc --noEmit` clean, `11 of 11 Mermaid blocks in 52 files parse`.
- **`make test` green**: `OK (165 tests, 409 assertions)`, 83 frontend tests.

Every deliberate break was reverted; `git status` shows only this slice's
files.

## Decisions

- **Limit as an argument, required**: Gate 3's contract is
  `<crap4j.xml> <limit>`; the limit lives in the `Makefile` only, so the
  script has no default of its own (flowkey's defaults to 10).
- **Offenders in the report's order**, not sorted by score: the order PHPUnit
  writes (by class), so one class's methods stay together.
- **One line per offender as `  %.1f`**, exactly Gate 3's example (two
  spaces, the score); flowkey's `%6.1f` pads it to four.
- **No tests for the script** (Gate 3 decision 3): its exits are shown above.
  It is 33 lines of code against flowkey's 22 (usage check, the empty-report
  check, quiet libxml), at the edge of Gate 3's ~30; it gets tests when it
  grows further.

## Deviations from Gate 3

- Gate 3's `IgnavFlightSource` method list is followed in names and roles,
  with these differences: `offersIn()` returns `array<mixed>|null`, not a
  list (a JSON object of offers is still iterated, as before);
  `legsOf()` returns each leg with its carrier and segment (via the new
  `legOf()`), because slice 2 made the flight-number prefix per leg;
  `carrierOf()` takes the legs' carriers and returns a `Carrier`, not
  `?Carrier`; `segmentOf()` and `flightNumber()` take the leg's `Carrier`;
  `serves()`, `patternOf()`, `cents()` and `routeContext()` are added; the
  parsing helpers are static.
- `IgnavBookingLinkSource::pickDirect()` is split too (Gate 3 decision 5
  foresaw other offenders); not in Gate 3's list.
- Within `toItinerary()` the order of the checks changed (price before the
  route check, all leg fields read before they are checked, the two-leg
  limit before the legs are parsed); every check returns null and none
  throws, so the result is the same.
- The pattern is taken from the requested route, equal to the offer's origin
  and destination once `serves()` holds.
- The dead `catch` around `Money::fromCents()` is removed (above).
- `docs/roadmap.md` phase 0 item 3 says the split is done; the rules still
  move there.

## Known gaps

- CRAP is measured only on what PHPUnit's Crap4J report lists: the methods
  in `src` (the `<source>` of `phpunit.dist.xml`). `api/tools/` is not
  measured; PHPStan checks it.
- The CRAP check reads the report `make coverage` just wrote; run alone,
  `make crap` reruns coverage first, so it never reads a stale one.

## Review fixes (on `51a8121`)

The review ran a 12,000-case differential against the classes before the
split: 0 differences. Two fixes:

1. **A huge negative price became a huge positive one** (a bug from before
   this slice, committed apart as a behaviour change:
   `api/src/Infrastructure/Source/IgnavFlightSource.php`,
   `api/tests/Infrastructure/Source/IgnavFlightSourceTest.php`). `priceOf()`
   bounded the amount only from above; `(int) round($euros * 100)` wraps
   outside the int range, so `-1e17` became 8446744073709551616 cents and
   passed `$cents > 0`, against the comment that says zero or less is
   rejected. Test first: `test_negative_price_is_rejected` now takes a data
   provider, `-20`, `-1e17` and `'-9e18'`. Before the fix:
   `test_negative_price_is_rejected with data set "huge" (-1.0E+17)` and
   `... "huge, as a string" ('-9e18')`, each `Failed asserting that actual
   size 1 matches expected size 0.`, `Tests: 167, Assertions: 411,
   Failures: 2.` The fix: `cents()` returns the rounded float, and the
   existing `$cents > 0` check runs on it before the `(int)` cast. The
   comment says why the check comes first. After: `OK (167 tests, 411
   assertions)`.
   The review proposed a separate guard instead, `$euros <= 0` next to the
   upper limit. That guard overlaps the cents check, which must stay
   (0.004 euros rounds to 0 cents), so each check hides the other's
   boundary mutant. Tried (reverted): `mutation: 184 mutants, 2 surviving`,
   `IgnavFlightSource.php:409 [M] LessThanOrEqualTo` and `:418 [M]
   GreaterThan`, both equivalent. One check before the cast has no overlap,
   and a removed `(int)` cast fails on `Money::fromCents(int)`.
2. `IgnavBookingLinkSourceTest`: the blank line before
   `test_equally_cheap_direct_links_keep_the_first()` restored.

Full run after the review fixes (on `51a8121` + the fixes, `origin/main`
fetched): `make quality` green in 14.4 s: PHPStan 0 errors,
`OK (167 tests, 411 assertions)` with coverage,
`CRAP: all 94 methods below 10.`, `Mutation testing: src lines changed since
origin/main (merge base e64b58d): 306`, `mutation: 181 mutants, 0 surviving
(0 escaped, 0 not covered), MSI 100% (minimum 100%)`, `vue-tsc --noEmit`
clean, `11 of 11 Mermaid blocks in 53 files parse`. `make test` green:
`OK (167 tests, 411 assertions)`, 83 frontend tests.
