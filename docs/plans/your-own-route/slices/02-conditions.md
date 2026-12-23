# Slice 2: conditions decide what you see (real happy path)

Plan: `../04-slices.md`, slice 2; Gate 3 (`../03-program-design.md`): *Files*
(`Airport`, `RoutePattern` (deleted), `Domain/Route/*`, `Domain/Rules/*`,
`SearchFlightsHandler`, `RouteParser`, `SearchResultPresenter`,
`parseAnswer.ts`, `types.ts`), *Types & signatures* for those, *Call stack*
from `RouteRules::for()`; *Test plan*: `AirportTest`, `LocalTimeTest`,
`ConditionsTest`, `ConditionOverridesTest`, `RouteTest`, `TimeWindowRuleTest`,
`MaxStopsTest`, `AllowedConnectionAirportsTest`, `AllowedCarriersTest`,
`MaxConnectionDurationTest`, `RouteRulesTest`, `SearchFlightsHandlerTest`,
`RouteParserTest`, `SearchControllerTest`, `parseAnswer.spec.ts`. Gate 2
(`../02-architecture.md`): *Route format*, *Found while reading the code* (the
UTC bug), decisions 6, 7 and 8.

The route's conditions and exceptions now build the rules. A hand-written
`?route=` sent to the API gives options by its own conditions, and the time
window reads local time: a flight landing at 22:15 Helsinki time is gone, a
return flight leaving Helsinki at 12:30 (10:30 UTC) is shown.

## Steps

Each test was written before its code. Where a test fails without its code,
the mutation run below proves it (MSI 100 on every changed `api/src` line);
the UTC bug was also shown red on the old rule, first.

- [x] The UTC bug, first: a test that an itinerary arriving 19:15 UTC on
  17 October (22:15 Helsinki summer time, the `ignav-ams-hel.json` flight)
  breaks "arrive by 21:00", run against today's `HelsinkiTimeWindow`:
  `Failed asserting that true is false.` (1 test, 1 failure). It became the
  first case of `TimeWindowRuleTest`.
- [x] `AirportTest` (one case per airport, and every case covered), then
  `Airport::timeZone()`.
- [x] `LocalTimeTest` (00:00, 23:59 and three more; refuses 24:00, 12:60,
  7:00, empty, text before or after, a trailing line break, seconds, a dot),
  then `LocalTime` (`fromString()`, `minutesOfDay`, `value()`; named groups,
  so no equivalent index mutant).
- [x] `ConditionsTest`, `ConditionOverridesTest`, then `NoLimit`,
  `TimeWindow`, `Conditions` (no airlines, a duplicate airline,
  `maxStops` 0–1, `maxConnectionMinutes` 1–720, a duplicate connection
  airport; `window(direction)`), `ConditionOverrides` (`applyTo()`: null as
  the route, `NoLimit` clears a time, the result checked as `Conditions`) and
  `PairOverride`.
- [x] `RouteTest`: an exception for a pair outside origins × destinations
  (also the pair the other way round), two for one pair, one that breaks the
  conditions; `conditionsFor()` gives the exception for AMS→HEL and HEL→AMS,
  the route's conditions for CPH⇄HEL. `Route` takes `Conditions` and
  `list<PairOverride>`, applies every exception once in its constructor (so
  an exception that breaks the conditions is a 400, never a failure mid
  search) and keeps each pair with its applied conditions.
- [x] `TimeWindowRuleTest`: exactly 21:00 local passes, 21:01 does not;
  leaving HEL at 12:00 local passes in winter (10:00 UTC) and summer (09:00
  UTC), 11:59 does not; the arrival is read in the destination's zone and the
  departure in the origin's (cases where the other zone would decide the
  other way); an arrival at 00:30 the next local day breaks "arrive by 21:00";
  local dates (leaving HEL 00:30 on 30 October, arriving AMS 01:30) pass
  "arrive by 02:00"; no limits pass anything; with both broken the departure
  is named. Then `TimeWindowRule`.
- [x] `MaxStopsTest`, `AllowedCarriersTest`, `AllowedConnectionAirportsTest`
  (none = any; direct always passes), `MaxConnectionDurationTest`; then
  `MaxStops` (replaces `RequiredStopCount`), and `AllowedCarriers`,
  `AllowedConnectionAirports`, `MaxConnectionDuration` with their values from
  the constructor, no defaults; the reasons name the allowed airlines and
  airports.
- [x] `RouteRulesTest` (replaces `RuleSetTest`): on the default route AMS→HEL
  with a connection is dropped, AMS→TKU with one is kept, AMS→TKU via HEL is
  dropped, TKU has no time window, arriving in Helsinki 21:15 local is
  dropped, the return from Helsinki at 12:30 local is kept and at 10:00 is
  dropped; general conditions for a pair without an exception; the reason is
  that of the itinerary's own pair; another airport pair and a self-transfer
  come first; `filter()` keeps the order and renumbers. Then `RouteRules` and
  `RuleSet::fromConditions()`; `RuleSet::standard()` and `HelsinkiTimeWindow`
  are gone.
- [x] `SearchFlightsHandlerTest`: options from a pair with an exception follow
  the exception (CPH⇄HEL may connect 3 h, the route 1 h); a return flight
  around noon Helsinki time comes through the real adapter (10:30 UTC on
  25 October, replacing the test of the Helsinki pattern). The handler takes
  `RouteRules::for(route, direction)`.
- [x] `RoutePattern`, `Itinerary::pattern()` and the API field `pattern` are
  gone (with `ItineraryTest`'s two pattern tests). `SearchControllerTest`: no
  `pattern` in an option; a hand-written route (KLM only, direct only,
  arriving in Helsinki by 17:00; CPH⇄HEL also SAS) gives exactly its options;
  a flight from ignav landing 20:15 UTC on 29 October (22:15 Helsinki winter
  time) is not shown; the default route still shows HEL direct only and TKU
  with one connection (TKU via HEL dropped).
- [x] `contracts/route-examples.json`: one more valid example (`every
  condition set, an exception with no limits`) and 38 more invalid ones: the
  test plan's list (unknown airline, no airlines, `maxStops` 2,
  `maxConnectionMinutes` 0 and 721, time `24:00` and `7:00`, an exception for
  a pair outside the route, two for one pair, an exception with an unknown
  key) and the rest of the format's shapes (conditions not an object, a
  missing or unknown condition, a duplicate airline or connection airport,
  time windows, exceptions not a list or not an object, a pair of one
  airport, an exception's conditions with an unknown key or `maxStops: null`,
  an exception breaking the conditions). From slice 1's review: `v` 1.0
  ("Only route version 1 is supported.") and `maxStops` 0.0 (`"maxStops"
  must be a whole number, written without a decimal point.`): PHP decodes
  both to float and refuses them; `JSON.parse` gives 1 and 0, so slice 3's
  `parseRoute` must look at the text to refuse them with the same reasons.
- [x] `RouteParserTest`: every example; the default route parses to the
  whole `Route` (conditions and exception); the new valid example to every
  condition, `null` in an exception as `NoLimit`; conditions and a time window
  left out of an exception are as the route; 20 more shapes the shared
  examples leave out. Then `RouteParser` reads the whole format: keys checked
  per object (unknown first, then missing), types and known codes; the
  domain the rest.
- [x] Frontend, test first: `parseAnswer.spec.ts` understands an option
  without `pattern` (failed on the old guard, which required it); the two
  refusal cases for `pattern` are gone. `parseAnswer.ts` no longer reads it;
  `Pattern` is gone from `types.ts` and from the fixtures.
- [x] Docs: glossary (*route*, *condition*, *exception* (new), *default route*
  (new), *rule*, *demo route*; the code columns of *itinerary*, *stop*,
  *connection airport*, *through ticket*, *airport*), `architecture.md`
  (contexts: the airport's time zone; components: `Route` with conditions and
  exceptions, `RouteRules`; the main flow: rules per pair, local time; the
  route's 400s: shape in the parser, meaning in the domain; no `pattern` in
  the frontend's guards), `roadmap.md` (the rule classes' new names).

## How it was proven

- `php bin/phpunit`: 522 tests green; `make phpstan` green;
  `make mutation INFECTION_BASE=origin/claude/your-own-route-01-skeleton`:
  179 mutants, MSI 100% (three runs: 5 survivors first, each an equivalent
  mutant: `(int)` casts and an index in `LocalTime`, `array_values` on
  variadics and on a decoded JSON list; the code was changed so no equivalent
  mutant is left, no test was weakened); `make crap`: all 180 methods below 10.
- `npm run test`: 188 tests green; `make typecheck` green.
- `make docs-check`: 32 Mermaid blocks parse.
- The seam: the controller test sends a hand-written route through the real
  container and gets exactly the options its conditions allow; the ignav seam
  test proves the UTC times the adapter keeps are read in Helsinki time.

## Decisions (reversible, industry standard)

- Reasons, word for word in the shared examples (after the review fixes
  below): `"maxStops" must be 0 or 1.`,
  `"maxConnectionMinutes" must be 1 to 720.`, `A route needs at least one
  airline.`, `AY appears twice among the airlines.`, `ARN appears twice among
  the connection airports.`, `"24:00" is not a time: write HH:MM, from 00:00 to
  23:59.`, `The exception for AMS→ARN is not for an airport pair of the
  route.`, `There are two exceptions for AMS→HEL.`; shape reasons name the key
  (`"airlines" must be a list of airline codes.`, `"leaveFrom" must be a time
  as "HH:MM" or null.`, `"ab" must be an object.`) and where it is (`Unknown key
  "x" in "conditions".`, `"ab" has no "arriveBy".`). A whole number: a float
  gets `"maxStops" must be a whole number, written without a decimal point.`,
  anything else (text, true, null in the route) `"maxStops" must be a whole
  number.`. Inside an exception's `conditions` (once its `pair` is read) every
  reason is the route's with `In the exception for AMS→HEL: ` in front, also
  the domain's (`In the exception for AMS→HEL: A route needs at least one
  airline.`); `null` for a condition that is not a time gets `In the
  exception for AMS→HEL: "maxStops" cannot be null: leave it out to use the
  route's.` (also `airlines`, `maxConnectionMinutes`, `connectVia`, `ab`,
  `ba`). The exception's own shape keeps its reasons without the prefix
  (`An exception must be an object.`, `An exception has no "pair".`,
  `Unknown key "direction" in an exception.`, `An exception's "pair" must be
  two airport codes.`), as do the pair checks that name the pair already.
- Order of checks, which slice 3 must follow:
  1. the JSON, an object, the route's keys (unknown first, then missing), `v`;
  2. `from`, then `to`: a list of strings, each a known code;
  3. `conditions`: an object, its keys, then each value in key order
     (`airlines`, `maxStops`, `maxConnectionMinutes`, `connectVia`, `ab`, `ba`;
     a window: an object, its keys, `leaveFrom`, `arriveBy`, each time's
     `HH:MM`), then the domain (`Conditions`: no airlines, duplicate airline,
     `maxStops` range, minutes range, duplicate connection airport);
  4. `exceptions`: a list; each in order: an object, its keys, `pair` (two
     known codes), then its `conditions` the same way as 3 without the domain
     step, prefixed;
  5. the sides (`Route`: 1–3 per side, duplicates, an airport on both sides);
  6. each exception in order: its pair in the route, not twice, then its
     conditions applied (the domain step of 3, prefixed).
  So an exception for a pair outside the route with `maxStops: "2"` gets the
  prefixed type reason (step 4), with `maxStops: 2` the "not for an airport
  pair of the route" reason (step 6); both are shared examples.
- A float where a whole number belongs is refused, also `v` 1.0 and
  `maxStops` 0.0 (as the brief asked); a number given as text likewise.
- `null` in an exception means "no limit" for a time only; for the other
  conditions it is refused (Gate 3: `NoLimit` times only).
- Rejection reasons of the rules are for tests and debugging only (no screen
  shows them): `Airline KL is not allowed (allowed: SAS, Finnair).`,
  `Connection via HEL is not allowed (allowed: ARN, CPH).`, `1 connection(s),
  at most 0 allowed.`, `Arrival at HEL at 2026-10-17 22:15 local time, after
  21:00.` (the local date shows a next-day arrival).

## Deviations from Gate 3

- On the default route a direct AMS → TKU flight now passes: its condition is
  "at most 1 connection" (Gate 1, choice 2 and the default route), where the
  demo route's `RequiredStopCount` asked for exactly one. No such flight
  exists; the controller test of the default route drops TKU via HEL instead
  of TKU direct.
- `RuleSet::filter()` is gone: `RouteRules::filter()` replaces it and nothing
  else called it. Gate 3 lists `RuleSet` as unchanged apart from
  `fromConditions()`.
- `LocalTime`'s constructor is private (only `fromString()` makes one), so a
  `LocalTime` is always a valid time of day.
- Test support not in Gate 3: `tests/Support/Routes` (conditions, windows,
  routes, the default route in the domain's types) and
  `tests/Support/Itineraries` (direct and one-stop itineraries with UTC
  moments).
- `docs/roadmap.md` named `RequiredStopCount` and `HelsinkiTimeWindow`; it now
  names `MaxStops` and `TimeWindowRule`.
- The UI still says "Demo route"; slice 3 shows the route instead.
  (`AGENTS.md` was fixed in *Review fixes*.)

## Review fixes

Review: approve with minor findings; the slice was committed as `e24058f`.

- `AGENTS.md`: the rules come from the route sent with each search, only the
  default route is code (`DEFAULT_ROUTE`, AMS ⇄ HEL direct only, AMS ⇄ TKU
  with at most 1 connection); the constraints give what the API enforces
  (AY/SK/KL, the five airports, 1–3 per side, at most 1 connection of 1–720
  minutes). `docs/roadmap.md` *Where it stands* likewise.
- ADR-0009 (not merged yet, so changed in place) and the glossary's
  *exception*: `null` means "no limit" for a time only.
- Reasons (see *Decisions*): `null` for a condition that is not a time has
  its own reason; text for a number gets `must be a whole number.`, the
  decimal-point reason is for floats only; a reason inside an exception's
  conditions names the exception (`InvalidRoute::inException()`, used by the
  parser for shape and by `Route` for the applied conditions;
  `AirportPair::name()` writes `AMS→HEL`). The shared examples: 8 reasons
  changed, 5 examples added (null airlines, null `ab`, `maxStops` 0.0 in an
  exception, and the two that pin the order of steps 4 and 6). 57 invalid
  examples in all.
- `SearchControllerTest::test_b_to_a_uses_the_return_time_window`: on
  29 October HEL→AMS leaving 09:30 UTC (11:30 Helsinki) is dropped, 10:30 UTC
  (12:30) is kept. Manual mutations, each restored: the handler passing
  `Direction::AToB` to `RouteRules::for()` fails it (0 options: the pairs are
  the other way); `RuleSet::fromConditions()` taking the A → B window fails it
  (2 options: the window is the other one).
- Owner's decision: the closing line keeps a search's route whole up to its
  own limit, 2048 bytes; every other text keeps 1024. `LongText` (new, in
  `Infrastructure/Observability`) carries a text with its own limit;
  `ClosingLineSubscriber` gives the route one, `JsonLogFormatter` cuts it
  there and marks it. Measured: the largest valid route (3 × 2 airports, an
  exception for each pair, every condition at its longest) is 1746 bytes, its
  closing line about 2.4 KB; a 2048-byte route of quotes (every byte escaped,
  the worst ordinary case) gives a line of about 4.4 KB, under the 8000-byte
  line limit with headroom. 2048 rather than 4096: with 4096 a route of
  quotes would pass 8000 and the line would lose its context. Tests: the
  largest valid route is logged whole and parses; 3000 bytes are cut at 2048
  and marked; exactly 2048 is whole; the quote route keeps the line under
  5000 bytes with its context; in `JsonLogFormatterTest` a `LongText` keeps
  its limit next to a text cut at 1024. `docs/debugging.md`, ADR-0009's
  consequence and `architecture.md` say so. This closes slice 1's open point
  about six exceptions.
