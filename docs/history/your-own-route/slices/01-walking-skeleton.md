# Slice 1: the route travels with every search (walking skeleton)

Plan: `../04-slices.md`, slice 1; Gate 3 (`../03-program-design.md`): *Files*
(`AirportPair`, `Direction`, `Route`, `InvalidRoute`, `SearchFlightsQuery`,
`SearchFlightsHandler`, `RouteParser`, `SearchController`,
`InMemoryFlightPriceSource`, `contracts/route-examples.json`, `compose.yaml`,
`route.ts`, `types.ts`, `roundTrip.ts`, `api.ts`, `App.vue`), *Types &
signatures* for those, *Call stack* up to `flights->search(pairs, date)`;
*Test plan*: the shared examples slice 1 can read, `AirportPairTest`,
`RouteTest` (sides and `pairs`), `SearchFlightsHandlerTest`,
`RouteParserTest`, `SearchControllerTest`, `ClosingLineTest`, the frontend
tests of `route.ts`, `api.ts`, `roundTrip.ts` and `App.vue`. Gate 2
(`../02-architecture.md`): *Endpoints*, *Route format*, *Debugging &
observability* (the route logged whole, `pairs`), decisions 4 and 7.

The rules are still the demo route's: `RuleSet::standard()`, `RoutePattern`,
`HelsinkiTimeWindow` and `RequiredStopCount` stay until slice 2. The parser
requires `conditions` and `exceptions` to be present but does not read them.

## Steps

Each test was written before its code; that each one fails without the code
it covers is proven by the mutation run below (MSI 100 on every changed
`api/src` line), not by a recorded red run per step.

- [x] `contracts/route-examples.json`: the valid `default route` (exactly
  `DEFAULT_ROUTE`, compact JSON) and `three origin airports`; 14 invalid
  examples with their reasons (not JSON, not an object, unknown key, no
  `conditions`, no `exceptions`, `v` 2, `from` not a list, unknown airport
  `XXX`, 0 and 4 origins, 4 destinations, a duplicate origin and destination,
  an airport on both sides). Mounted read-only at `/contracts` in the `php`
  and `node` services (`compose.yaml`); the gates mount the whole repo, so
  the tests find it at `../contracts` from `api/` and `web/` in both layouts.
- [x] `AirportPairTest` first, then `Domain/Flight/Route`
  renamed to `AirportPair` (`git mv`) with `reversed()`, `sameAirports()`
  (either way round) and `isServedBy(itinerary)` (this way round);
  `ServesAirportPair` uses `isServedBy()`. Every use renamed: the port
  (`search(array $pairs, …)`), the adapter (`request(AirportPair $pair, …)`,
  `pairContext()`), `RuleSet::standard()`, the test double (`byPair`) and the
  tests; the adapter's warnings say "for AMS→HEL" instead of "for route
  AMS→HEL".
- [x] `Direction`: `AToB = 'ab'`, `BToA = 'ba'`; `isOutbound()` is gone.
  `HelsinkiTimeWindow` compares with `Direction::AToB` (on the default route
  ab is AMS → HEL, so it keeps its behaviour until slice 2 replaces it).
- [x] `RouteTest` first, then `Domain/Route/Route` (sides:
  1–3 airports, no duplicates, none on both sides; `pairs(direction)`: ab
  origins × destinations, ba destinations × origins, in the route's order)
  and `InvalidRoute` (`\InvalidArgumentException`, the message is the reason).
- [x] `SearchFlightsHandlerTest`: a 3 × 2 route
  asks the source for its 6 pairs in one call; ba asks for them the other
  way; the existing demo-route tests run on `new Route([AMS], [HEL, TKU])`.
  `SearchFlightsQuery` gets `Route $route` (third, as in Gate 3); the handler
  takes `route->pairs(direction)`; its own `pairs()` is gone.
- [x] `RouteParserTest` first: every valid example parses,
  the default route gives `Route([AMS], [HEL, TKU])`, every invalid example is
  refused with exactly its reason, plus shapes the examples leave out (empty
  string, a number, no `v`/`from`/`to`, `v` as text, `to` as an object, a
  non-string airport, a lowercase code, a numeric key). Then `RouteParser`:
  JSON (as objects, so `{}` and `[]` differ), unknown keys, the five keys
  present, `v` 1, `from`/`to` lists of known codes; the domain checks the
  rest.
- [x] `SearchControllerTest`: `direction=nl-fi` → 400 `Direction must be
  "ab" or "ba".`; no `route` → 400 `Provide a route.` and no ignav call; an
  unreadable route → 400 with its reason and `requestId`, no ignav call; the
  source is asked for the pairs of the route sent (seam: query → parser →
  handler); the default route ab shows HEL direct only and TKU with one
  connection. `SearchController` reads `route`, notes `pairs` before the
  handler runs (so a 503 has it too). Every search URL in the API tests now
  goes through `RouteExamples::search()` (`tests/Support`), which sends the
  default route.
- [x] `ClosingLineTest`: the closing line has `input.route` (the
  default route, whole) and `pairs: 2`; a route with three exceptions, every
  condition set, is logged whole; a longer route is cut and marked (see
  *Review fixes*). `ClosingLineSubscriber` keeps a length per input key: 64
  as before, none for `route`.
- [x] Mutation (`make mutation INFECTION_BASE=origin/claude/nifty-bardeen-wdy0ba`):
  one uncovered mutant on a renamed line, `IgnavFlightSource::request()`'s
  catch (the client throwing when asked, before any answer; untested
  before). Killed with a test where the client throws for HEL and TKU is
  still asked. Then 129 mutants, 0 surviving, MSI 100%.
- [x] Frontend, tests first: `route.spec.ts`:
  `DEFAULT_ROUTE` equals the parsed shared `default route`;
  `serializeRoute(DEFAULT_ROUTE)` is that example's `raw` exactly (the string
  the backend's parser is tested on); a route round-trips. `api.spec.ts`:
  `search(date, direction, route, traveller)` sends `route` serialized.
  `roundTrip.spec.ts`: `legDirections('from' | 'to')`. `App.spec.ts`: every
  search sends `DEFAULT_ROUTE`; *Departing from* offers the sides `from`,
  `to` (from first) and the `to` side searches ba first. Then `route.ts`
  (the Gate 3 types, `DEFAULT_ROUTE`, `serializeRoute`), `types.ts`
  (`Direction = 'ab' | 'ba'`, `StartSide`; `StartCountry` gone), `api.ts`,
  `roundTrip.ts`, `App.vue`.
- [x] `docker/nginx/Dockerfile` copies `contracts/` to `/contracts` in the
  build stage, and `scripts/smoke-test.sh` searches with the default route,
  URL-encoded, and `direction=ab`.
- [x] Docs: ADR-0009 (route format), glossary (*airport pair*, *direction*;
  the code columns of *route*, *demo route*, *outbound / return* and
  *search*, which named what this slice changed), `architecture.md`
  (components: `RouteParser`, `Route`; the main flow: the route in the
  request, `pairs` noted, pairs from the route; errors: the route's 400s),
  `debugging.md` (closing line: `input.route`, `pairs`; reproducing with the
  logged route).

## How it was proven

- `php bin/phpunit`: 383 tests green; `make phpstan` green;
  `make mutation INFECTION_BASE=origin/claude/nifty-bardeen-wdy0ba`: 129
  mutants, MSI 100%; `make crap`: all methods below 10.
- `vitest run`: 189 tests green; `make typecheck` green; `npm run build`
  green.
- The seam between the two sides: the backend parses the shared
  `default route` string, and the frontend's `serializeRoute(DEFAULT_ROUTE)`
  is proven to be that exact string, so what the app sends is what the
  backend is tested on.
- The production web image's build stage, simulated (node:22-alpine, `web/`
  at `/web`, no network): builds with `contracts/` at `/contracts`, fails
  with TS2307 without it, so the Dockerfile line is needed. `make smoke`
  itself could not run here: `npm ci` inside `docker build` cannot reach the
  registry from this sandbox ("Exit handler never called").
- `make docs-check`: 32 Mermaid blocks parse.

## Measured

- The default route: 350 characters, 634 URL-encoded.
- A route with three exceptions, every condition set (3 × 1 airports):
  939 characters; the worst case with three exceptions (3 × 2 airports, all
  five airports in every `connectVia`, `maxConnectionMinutes` 720): 1017,
  just under `JsonLogFormatter`'s 1024-byte cut. A route of 3 × 2 airports
  can hold six exceptions (one per pair), which can pass 1024 bytes: such a
  route is cut in the log (marked `…[cut: N bytes]`), not in the request. Not changed in
  this slice; see *Deviations*.

## Decisions (reversible, industry standard)

- `raw` in the shared examples is the decoded value of `?route=` (what
  `URLSearchParams` and Symfony's query bag give), not the URL-encoded text.
- The examples file has an `about` key next to `valid` and `invalid`, since
  JSON has no comments.
- A missing `route` answers `Provide a route.`, apart from an unreadable one
  (the frontend never sends none; the message tells an API caller what to
  do).
- The controller checks date, then direction, then route, then calls the
  handler (traveller); `pairs` is noted once the route is read.
- *Departing from* keeps its labels (Netherlands / Finland) and the leg
  headers keep "NL → FI" / "FI → NL" for the default route: the slice says
  the app looks the same. Labels from the route's sides come with slice 3,
  when the route can be another one.

## Deviations from Gate 3

- `Route`'s constructor takes only the sides in this slice:
  `new Route(array $origins, array $destinations)`. `Conditions` and the
  overrides are added in slice 2 (an added parameter, nothing to undo). Its
  parameters are `list<Airport>`, not `non-empty-list`, so the constructor's
  own 1–3 check is not dead code to PHPStan; the properties are
  `non-empty-list`.
- Test plan: "a 3 × 3 route asks the source for 9 pairs" cannot be built:
  there are five known airports and no airport may be on both sides, so the
  largest route is 3 × 2 (6 pairs). The handler and controller tests use 3 × 2.
- `ClosingLineSubscriber` is not in Gate 3's *Files*, but Gate 2 says the
  closing line logs the route as sent, and it did not (only known keys, each
  cut to 64). It now logs `route` as sent, up to the formatter's 1024 bytes.
- `docker/nginx/Dockerfile` is not in Gate 3's *Files*: the production build
  type-checks the tests, which now import the shared examples.
- `scripts/smoke-test.sh` is not in Gate 3's *Files*: its search had no route
  and the old direction, so it would have answered 400 instead of 503.
- Open for the orchestrator: with six exceptions a route can pass the log
  formatter's 1024-byte cut (see *Measured*). Gate 2 assumed three
  exceptions. Raising the formatter's limit for the route or accepting the
  cut is a decision for a later slice or the owner.

## Review fixes

Review: approve with minor findings; the slice was committed as `9d3b5e3`.

- `ClosingLineTest::test_a_failed_search_writes_a_warning_closing_line` now
  asserts `context.pairs` (2). Proof: with the `pairs` note in
  `SearchController` moved below the handler's try/catch, the whole suite
  was green before the assertion; with it, exactly this test fails (383
  tests, 1 failure). The note was restored.
- A route was cut to 1024 characters by `ClosingLineSubscriber` itself, so
  `JsonLogFormatter` saw exactly 1024 and added no `…[cut: N bytes]` mark: a
  cut route looked whole and pasting it gave "not valid JSON". The
  subscriber no longer cuts `route` (its length is `null`); the formatter
  cuts any text at 1024 bytes and marks it, so the effective limit stays
  1024. `ClosingLineTest`: 2000 characters log as 1024 plus
  `…[cut: 2000 bytes]`; exactly 1024 log whole, without a mark.
  `docs/debugging.md` and ADR-0009 say a cut route is marked and cannot be
  pasted as it is. Raising the limit is the owner's call.
- `docs/architecture.md`: `Route` in the trip-search line of *Contexts*,
  `route.ts` in the web subgraph of *Components*, `contracts/` (read by the
  PHP suite and vue-tsc) in the *Quality gates* diagram.

