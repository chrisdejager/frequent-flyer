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

- Reasons, word for word in the shared examples: `"maxStops" must be 0 or 1.`,
  `"maxConnectionMinutes" must be 1 to 720.`, `A route needs at least one
  airline.`, `AY appears twice among the airlines.`, `ARN appears twice among
  the connection airports.`, `"24:00" is not a time: write HH:MM, from 00:00 to
  23:59.`, `The exception for AMS→ARN is not for an airport pair of the
  route.`, `There are two exceptions for AMS→HEL.`; shape reasons name the key
  (`"airlines" must be a list of airline codes.`, `"leaveFrom" must be a time
  as "HH:MM" or null.`, `"ab" must be an object.`) and where it is (`Unknown key
  "x" in "conditions".`, `"ab" has no "arriveBy".`, `Unknown key "x" in an
  exception's "conditions".`). A value inside an exception gets the same
  reason as in the route.
- Order of checks, which slice 3 must follow: the route's keys, `v`, `from`,
  `to`, then `conditions` (keys, then each in key order, then the domain),
  then `exceptions` (each: keys, `pair`, conditions), then the sides, then each
  exception against the route.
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
- Open for the orchestrator: `AGENTS.md` still says "AMS ⇄ TKU only flights
  with exactly 1 connection" and the UI still says "Demo route". Gate 3 lists
  `AGENTS.md` (the demo route) for the slice that changes it; left for the
  slice that makes the route the user's own (3 or 4).
