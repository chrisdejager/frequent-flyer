# Program Design: Your own route

From [`02-architecture.md`](02-architecture.md) (approved 15 Dec 2026) and the
code as of that day. Signatures only; no bodies.

## Files

```mermaid
flowchart TB
    subgraph web["web/src"]
        App["App.vue (changed)"]
        RSum["components/RouteSummary.vue (new)"]
        REd["components/RouteEditor.vue (new)"]
        POEd["components/PairOverrideEditor.vue (new)"]
        OC["components/OptionCard.vue (changed)"]
        route["route.ts (new)"]
        state["routeState.ts (new)"]
        api["api.ts (changed)"]
    end
    subgraph contracts["contracts/"]
        ex["route-examples.json (new)"]
    end
    subgraph php["api/src"]
        SC["Infrastructure/Http/SearchController (changed)"]
        RP["Infrastructure/Http/RouteParser (new)"]
        H["Application/SearchFlights/SearchFlightsHandler (changed)"]
        R["Domain/Route/* (new)"]
        RR["Domain/Rules/RouteRules (new) + rules (changed)"]
        AP["Domain/Flight/AirportPair (renamed from Route)"]
    end
    App --> RSum & REd & OC
    REd --> POEd
    App --> state --> route
    REd --> route
    App --> api --> route
    api -- "GET /api/search" --> SC
    SC --> RP --> R
    SC --> H --> RR --> R
    R --> AP
    ex -. "read by tests" .-> route
    ex -. "read by tests" .-> RP
```

**Backend (`api/`)**

| File | Change | Why there |
|---|---|---|
| `src/Domain/Flight/AirportPair.php` | renamed from `Route.php` | the glossary's *airport pair*; the port `FlightPriceSource` takes them |
| `src/Domain/Flight/Airport.php` | + `timeZone()` | reference data: an airport's own fact |
| `src/Domain/Flight/Direction.php` | cases `ab` / `ba`; `isOutbound()` goes | a direction is relative to the route now |
| `src/Domain/Flight/RoutePattern.php` | deleted, with `Itinerary::pattern()` | only named the demo route's shapes |
| `src/Domain/Route/Route.php` | new | the aggregate: sides, conditions, overrides; its invariants |
| `src/Domain/Route/Conditions.php` | new | the five conditions, all set |
| `src/Domain/Route/ConditionOverrides.php` | new | an exception's conditions, each optional |
| `src/Domain/Route/PairOverride.php` | new | an exception: one airport pair + its overrides (*Exception* is PHP's word for a throwable, so not that name) |
| `src/Domain/Route/TimeWindow.php` | new | one direction's earliest departure and latest arrival |
| `src/Domain/Route/LocalTime.php` | new | `HH:MM` as minutes of the day |
| `src/Domain/Route/NoLimit.php` | new | "no limit" in an override, apart from "as the route" |
| `src/Domain/Route/InvalidRoute.php` | new | the reason a route is refused |
| `src/Domain/Rules/RouteRules.php` | new | the rules of one route in one direction, per pair |
| `src/Domain/Rules/RuleSet.php` | `standard()` goes; + `fromConditions()` | the rules of one pair, built from its conditions |
| `src/Domain/Rules/TimeWindowRule.php` | new, replaces `HelsinkiTimeWindow.php` | local time, any airport |
| `src/Domain/Rules/MaxStops.php` | new, replaces `RequiredStopCount.php` | at most, from conditions |
| `src/Domain/Rules/AllowedCarriers.php`, `AllowedConnectionAirports.php`, `MaxConnectionDuration.php` | values from the constructor, no defaults | conditions instead of code |
| `src/Application/SearchFlights/SearchFlightsQuery.php` | + `Route` | the use case's input |
| `src/Application/SearchFlights/SearchFlightsHandler.php` | pairs and rules from the route; `pairs()` goes | |
| `src/Infrastructure/Http/RouteParser.php` | new | JSON → `Route` at the edge |
| `src/Infrastructure/Http/SearchController.php` | reads `route`, `direction=ab\|ba`; notes `pairs` | |
| `src/Infrastructure/Http/SearchResultPresenter.php` | `pattern` goes | |
| `tests/Double/InMemoryFlightPriceSource.php` | `AirportPair` | |

**Shared**

| File | Change | Why there |
|---|---|---|
| `contracts/route-examples.json` | new | valid and invalid routes with the reason; read by both test suites (Gate 2, decision 4) |
| `compose.yaml` | `./contracts:/contracts:ro` on `php` and `node` | each container mounts only its own folder today |

**Frontend (`web/src`)**

| File | Change | Why there |
|---|---|---|
| `route.ts` | new | the route type, `DEFAULT_ROUTE`, parse, serialize, check, pairs and cost |
| `routeState.ts` | new | which route opens; address and localStorage |
| `components/RouteSummary.vue` | new | the summary with *Edit route* and *Back to default route* |
| `components/RouteEditor.vue` | new | the editor (airports, general conditions, exceptions, cost) |
| `components/PairOverrideEditor.vue` | new | one exception inside the editor |
| `App.vue` | changed | route state, departing-from by side, cost on the button, results cleared on save, link message |
| `types.ts` | `Direction = 'ab' \| 'ba'`, `StartSide = 'from' \| 'to'`; `Pattern` and `StartCountry` go | |
| `roundTrip.ts` | `legDirections(start: StartSide)` | |
| `api.ts` | `search()` sends the route | |
| `parseAnswer.ts` | `pattern` no longer read | |
| `components/OptionCard.vue` | shows `AMS → HEL` | Gate 1, choice 12 |
| `airports.ts` | + `KNOWN_AIRPORTS` | the editor's list; time zones stay here for display |

**Docs (in the slice that changes the code):** `docs/adr/0009-route-in-the-address.md`,
`docs/glossary.md` (route, airport pair, condition, *exception* (new),
direction, default route), `docs/architecture.md`, `AGENTS.md` (the demo
route), `README.md` if it names the demo route.

## Types & signatures

**Domain**

```php
namespace App\Domain\Flight;

enum Airport: string { /* AMS HEL TKU ARN CPH */
    public function timeZone(): \DateTimeZone; // AMS Europe/Amsterdam, HEL and TKU Europe/Helsinki, ARN Europe/Stockholm, CPH Europe/Copenhagen
}

enum Direction: string { case AToB = 'ab'; case BToA = 'ba'; }

final readonly class AirportPair {
    public function __construct(public Airport $from, public Airport $to);
    public function reversed(): self;
    public function sameAirports(self $other): bool;      // either way round: AMS⇄HEL
    public function isServedBy(Itinerary $itinerary): bool; // origin and destination match, this way round
}
```

```php
namespace App\Domain\Route;

final class InvalidRoute extends \InvalidArgumentException {}

final readonly class LocalTime {
    public static function fromString(string $hhmm): self; // "00:00".."23:59", two digits each; else InvalidRoute
    public int $minutesOfDay;
    public function value(): string;                        // "HH:MM"
}

enum NoLimit { case NoLimit; }

final readonly class TimeWindow {
    public function __construct(public ?LocalTime $earliestDeparture, public ?LocalTime $latestArrival);
}

final readonly class Conditions {
    /** @param non-empty-list<Carrier> $airlines; list<Airport> $connectVia, empty = any */
    public function __construct(
        public array $airlines,
        public int $maxStops,               // 0 or 1
        public int $maxConnectionMinutes,   // 1..720
        public array $connectVia,
        public TimeWindow $aToB,
        public TimeWindow $bToA,
    );                                       // InvalidRoute when out of range or duplicated
    public function window(Direction $direction): TimeWindow;
}

final readonly class ConditionOverrides {
    /** null = as the route; NoLimit = no limit (times only) */
    public function __construct(
        public ?array $airlines = null,
        public ?int $maxStops = null,
        public ?int $maxConnectionMinutes = null,
        public ?array $connectVia = null,
        public LocalTime|NoLimit|null $aToBEarliestDeparture = null,
        public LocalTime|NoLimit|null $aToBLatestArrival = null,
        public LocalTime|NoLimit|null $bToAEarliestDeparture = null,
        public LocalTime|NoLimit|null $bToALatestArrival = null,
    );
    public function applyTo(Conditions $general): Conditions; // the result is checked as Conditions
}

final readonly class PairOverride {
    public function __construct(public AirportPair $pair, public ConditionOverrides $overrides); // pair = [from side, to side]
}

final readonly class Route {
    /**
     * @param non-empty-list<Airport> $origins       1..3, no duplicates
     * @param non-empty-list<Airport> $destinations  1..3, no duplicates, none in $origins
     * @param list<PairOverride>      $overrides     each pair from origins × destinations, at most one per pair
     */
    public function __construct(array $origins, array $destinations, Conditions $conditions, array $overrides); // InvalidRoute
    /** @return non-empty-list<AirportPair> ab: origins × destinations; ba: destinations × origins; in the route's order */
    public function pairs(Direction $direction): array;
    public function conditionsFor(AirportPair $pair): Conditions; // the override of sameAirports(), applied; else general
}
```

```php
namespace App\Domain\Rules;

final readonly class RuleSet {           // unchanged: __construct(ItineraryRule ...), filter(), rejectionReason()
    public static function fromConditions(Conditions $conditions, Direction $direction): self;
    // order: AllowedCarriers, AllowedConnectionAirports, MaxStops, MaxConnectionDuration, TimeWindowRule
}

final readonly class RouteRules {
    public static function for(Route $route, Direction $direction): self;
    /** @param Itinerary[] $itineraries @return list<Itinerary> */
    public function filter(array $itineraries): array;
    public function rejectionReason(Itinerary $itinerary): ?string;
    // first ServesAirportPair(pairs), then NoSelfTransfer, then the RuleSet of the itinerary's own pair
}

final readonly class AllowedCarriers implements ItineraryRule { public function __construct(Carrier $first, Carrier ...$more); }
final readonly class AllowedConnectionAirports implements ItineraryRule { public function __construct(Airport ...$allowed); } // none = any
final readonly class MaxStops implements ItineraryRule { public function __construct(int $max); }
final readonly class MaxConnectionDuration implements ItineraryRule { public function __construct(int $maxMinutes); }
final readonly class TimeWindowRule implements ItineraryRule {
    public function __construct(TimeWindow $window);
    // departure in the origin's local time ≥ earliest; arrival in the destination's local time ≤ latest;
    // an arrival on a later local date than the departure's breaks any latest arrival
}
final readonly class ServesAirportPair implements ItineraryRule { public function __construct(AirportPair $first, AirportPair ...$more); }
```

**Application**

```php
final readonly class SearchFlightsQuery {
    public function __construct(public TravelDate $date, public Direction $direction, public Route $route, public string $travellerId);
}
final readonly class SearchFlightsHandler { public function __invoke(SearchFlightsQuery $query): SearchResult; } // signature unchanged
```

**Infrastructure**

```php
final readonly class RouteParser {
    /** @throws InvalidRoute with the reason, word for word as in contracts/route-examples.json */
    public function parse(string $json): Route;
    // shape here (JSON, v, keys, types, known codes); meaning in the domain constructors
}
// SearchController: 400 for a missing or unreadable route, for direction other than ab|ba; note('pairs', n)
```

**Frontend**

```ts
// route.ts
export type AirportCode = 'AMS' | 'HEL' | 'TKU' | 'ARN' | 'CPH'
export type AirlineCode = 'AY' | 'SK' | 'KL'
export type Time = string // 'HH:MM'
export interface TimeWindow { leaveFrom: Time | null; arriveBy: Time | null }
export interface Conditions {
  airlines: AirlineCode[]; maxStops: 0 | 1; maxConnectionMinutes: number
  connectVia: AirportCode[]; ab: TimeWindow; ba: TimeWindow
}
export interface ConditionOverrides {               // absent = as the route; null = no limit
  airlines?: AirlineCode[]; maxStops?: 0 | 1; maxConnectionMinutes?: number; connectVia?: AirportCode[]
  ab?: Partial<TimeWindow>; ba?: Partial<TimeWindow>
}
export interface PairOverride { pair: [AirportCode, AirportCode]; conditions: ConditionOverrides }
export interface Route { v: 1; from: AirportCode[]; to: AirportCode[]; conditions: Conditions; exceptions: PairOverride[] }

export const DEFAULT_ROUTE: Route
export const KNOWN_AIRLINES: readonly AirlineCode[]
export class RouteError extends Error {}           // message = the reason
export function parseRoute(raw: string): Route     // throws RouteError; same checks and reasons as RouteParser
export function checkRoute(route: Route): string | null // the editor's message, null = fine
export function serializeRoute(route: Route): string
export function pairCount(route: Route): number    // from.length × to.length
export function callsPerSearch(route: Route, roundTrip: boolean): number
export function sideLabel(airports: AirportCode[]): string // 'HEL, TKU'

// routeState.ts
export const STORAGE_KEY = 'frequent-flyer.route'
export interface Opened { route: Route; message: string | null } // message: the unreadable link's reason
export function openRoute(search: string, storage: Pick<Storage, 'getItem' | 'setItem'>): Opened
export function saveRoute(route: Route, history: Pick<History, 'replaceState'>, storage: Pick<Storage, 'setItem'>): void
export function routeQuery(route: Route): string    // '?route=…'

// api.ts
export async function search(date: string, direction: Direction, route: Route, traveller: TravellerId): Promise<SearchResult>
```

```ts
// RouteSummary.vue   props { route: Route; isDefault: boolean }   emits { edit: []; reset: [] }
// RouteEditor.vue    props { route: Route }                        emits { save: [Route]; cancel: [] }
// PairOverrideEditor.vue props { override: PairOverride; general: Conditions } emits { change: [PairOverride]; remove: [] }
```

## Call stack

```mermaid
sequenceDiagram
    participant App as App.vue
    participant St as routeState.ts
    participant Api as api.ts
    participant SC as SearchController
    participant RP as RouteParser
    participant H as SearchFlightsHandler
    participant RR as RouteRules
    participant R as Route

    App->>St: openRoute(location.search, localStorage)
    St-->>App: { route, message }
    App->>Api: search(date, 'ab', route, 'default')
    Api->>SC: GET /api/search?date&direction=ab&route=…&traveller
    SC->>RP: parse(route)
    RP->>R: new Route(…) (domain checks)
    SC->>H: SearchFlightsQuery(date, AToB, route, traveller)
    H->>R: pairs(AToB)
    H->>H: flights->search(pairs, date)
    H->>RR: RouteRules::for(route, AToB)->filter(candidates)
    RR->>R: conditionsFor(the itinerary's pair)
    RR->>RR: RuleSet::fromConditions(conditions, AToB)
    H-->>SC: SearchResult
    SC-->>Api: JSON (origin, destination per option)
```

Saving in the editor: `RouteEditor` emits `save(route)` → `App` calls
`saveRoute()` (address via `history.replaceState`, localStorage), clears both
legs' results and `searched`, closes the editor. *Back to default route* is a
save of `DEFAULT_ROUTE`.

## Test plan

**Shared examples** (`contracts/route-examples.json`): `{ "valid": [{name, raw}], "invalid": [{name, raw, reason}] }`
with `raw` the string as it would sit in the address. The first valid example
is named `default route`. Invalid cases at least: not JSON; `v` 2; unknown key;
missing `conditions`; 0 and 4 origins; duplicate origin; airport on both sides;
unknown airport `XXX`; unknown airline; no airlines; `maxStops` 2;
`maxConnectionMinutes` 0 and 721; time `24:00` and `7:00`; exception for a pair
outside the route; two exceptions for one pair; exception with an unknown key.

Backend (`api/tests`):

- `Domain/Flight/AirportTest`: every airport has its time zone (one assertion per airport).
- `Domain/Flight/AirportPairTest`: `reversed`; `sameAirports` either way round, not with a third airport; `isServedBy` only this way round.
- `Domain/Route/LocalTimeTest`: accepts `00:00`, `23:59`; refuses `24:00`, `12:60`, `7:00`, `''`.
- `Domain/Route/ConditionsTest`: refuses no airlines, duplicate airline, `maxStops` -1 and 2, minutes 0 and 721; accepts 1 and 720; `window(ab)` / `window(ba)`.
- `Domain/Route/ConditionOverridesTest`: empty overrides return the general conditions; one test per field that it replaces only that field; `NoLimit` clears a time; a value that breaks `Conditions` is refused.
- `Domain/Route/RouteTest`: refuses 0 and 4 airports per side, duplicates, an airport on both sides, an override outside origins × destinations, two overrides of one pair; `pairs(ab)` is origins × destinations in order, `pairs(ba)` the reverse; `conditionsFor` gives the override for AMS→HEL and for HEL→AMS, the general conditions for CPH→HEL.
- `Domain/Rules/TimeWindowRuleTest`: **arriving 22:15 Helsinki time (19:15 UTC) breaks "arrive by 21:00"** (fails on today's `HelsinkiTimeWindow`; the first test written); exactly 21:00 local passes; leaving HEL 12:00 local (10:00 UTC, winter) passes "leave from 12:00"; summer time likewise; arriving 00:30 the next local day breaks "arrive by 21:00"; no limits pass anything.
- `Domain/Rules/MaxStopsTest`, `AllowedConnectionAirportsTest` (none = any; direct always passes), `AllowedCarriersTest` (reason names the allowed airlines), `MaxConnectionDurationTest`.
- `Domain/Rules/RouteRulesTest` (replaces `RuleSetTest`): with the default route, AMS→HEL with a connection is rejected and AMS→TKU with one is kept (today's demo behaviour); an itinerary between other airports and a self-transfer are rejected first; the reason is that of the itinerary's own pair.
- `Application/SearchFlights/SearchFlightsHandlerTest`: a 3 × 3 route asks the source for 9 pairs; `ba` asks for the reversed pairs; options from a pair with an exception follow the exception.
- `Infrastructure/Http/RouteParserTest`: every valid example parses (and `default route` gives the expected `Route`); every invalid example is refused with exactly its `reason`.
- `Infrastructure/Http/SearchControllerTest` (real container): no `route` → 400, no ignav call; an invalid route → 400 with its reason and `requestId`; `direction=nl-fi` → 400; the default route `ab` gives HEL options direct only and TKU options with one connection; no `pattern` in an option.
- `Infrastructure/Http/ClosingLineTest`: the closing line has `pairs`; a route with three exceptions is logged whole (not cut).

Frontend (`web/src`):

- `__tests__/route.spec.ts`: every shared example (valid parses, invalid throws exactly its reason); `DEFAULT_ROUTE` equals the parsed `default route`; `serializeRoute` → `parseRoute` gives the same route; `pairCount`, `callsPerSearch` one-way and round trip; `checkRoute` gives the same reasons as `parseRoute` for a route object.
- `__tests__/routeState.spec.ts`: a readable address wins and is written to localStorage; an unreadable address gives its reason and the stored route; no address and nothing stored gives the default; unreadable storage gives the default without a message; `saveRoute` writes address and storage.
- `components/__tests__/RouteEditor.spec.ts`: an airport chosen on one side is disabled on the other; a fourth airport cannot be chosen; no airlines → message and *Save* disabled; *Direct only* hides longest connection and connect via; *+ Exception for…* offers only route pairs without one; an empty field in an exception is left out of the saved route; the cost line follows the airports; *Cancel* emits no route.
- `components/__tests__/RouteSummary.spec.ts`: sides, conditions and an exception line; *Back to default route* hidden on the default route.
- `components/__tests__/App.spec.ts`: a search sends the route; departing from the `to` side searches `ba` first; the button shows the calls; saving a route clears the results and changes the address; an unreadable link shows its reason and makes no search call.
- `components/__tests__/OptionCard.spec.ts`: shows `AMS → HEL`.
- `__tests__/parseAnswer.spec.ts`: an option without `pattern` is understood.

## Least confident decisions

1. **The same reason text on both sides**, checked word for word by the shared
   examples. Strong against drift, but a reworded message is a change in
   three places. Alternative: reason codes, with the text in the frontend
   only.
2. **`contracts/` at the repo root, mounted into both containers.** Neither
   container sees the other's folder today. Alternative: keep it in `web/`
   and mount that into `php` for tests.
3. **`NoLimit` as a one-case enum** for "no limit" in an override, with
   `null` for "as the route". Clear in the types, a little unusual.
4. **Checks in two backend places**: the parser checks shape, the domain
   constructors check meaning. The parser's tests (shared examples) prove both
   together.
5. **`maxConnectionMinutes` 1–720**: the upper bound is a guess; nothing in
   Gate 1 sets it.
6. **Rule order** per pair: airline, connection airport, stops, connection
   time, time window; airport pair and self-transfer before all. Only the
   first reason is ever reported.
7. **`history.replaceState` on save**, not `pushState`: *Back* in the browser
   does not step through route edits.
