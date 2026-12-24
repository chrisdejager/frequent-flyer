# Architecture: Your own route

Starts from [`docs/architecture.md`](../../architecture.md) and the code as of
15 Dec 2026 (after phase 0). Product: [`01-product.md`](01-product.md).

## Fit

The route moves from code into the request. The frontend owns the route as
state (address and localStorage); the backend gets the whole route with every
search, parses it once at the edge, and builds the rules from it. Nothing is
stored on the server.

```mermaid
flowchart LR
    U(["Owner<br/>browser"])
    subgraph web["Vue SPA (web/)"]
        RS["route state<br/>address ⇄ localStorage ⇄ default"]
        ED["route editor"]
        SE["search screen"]
    end
    subgraph api["Symfony API (api/)"]
        SC["SearchController<br/>parses route + direction"]
        H["SearchFlightsHandler<br/>pairs + rules per pair"]
    end
    IG[("ignav")]
    U --> RS
    ED --> RS
    RS --> SE
    SE -- "GET /api/search?date&direction&route" --> SC
    SC --> H
    H -- "one call per airport pair" --> IG
```

What changes where:

- **Domain (trip search).** A real `Route`: origins, destinations, general
  conditions, exceptions per airport pair. The class called `Route` today (one
  origin–destination combination) becomes `AirportPair`, as the glossary has
  wanted since phase 0. `Conditions` holds the five conditions;
  `Route::conditionsFor(pair)` gives a pair its conditions, exception applied.
- **Rules.** Each rule takes its value from conditions instead of code:
  `AllowedCarriers(airlines)`, `MaxStops(0|1)` replaces `RequiredStopCount`,
  `MaxConnectionDuration(minutes)`, `AllowedConnectionAirports(list or any)`,
  `TimeWindow(earliest departure, latest arrival)` replaces
  `HelsinkiTimeWindow`. `RoutePattern` (Helsinki / through ticket) goes: the
  demo route's two shapes become the default route's exception.
- **Reference data.** `Airport` gets its time zone, so a time window is
  checked in the airport's local time (see *Found while reading*).
- **Direction.** `Direction` stops meaning NL → FI: it becomes *from the
  route's origins to its destinations* (`ab`) or back (`ba`). Which one is
  outbound depends on *Departing from*, which only the frontend knows.
- **Frontend.** New: the route type, its parser and validator, the route state
  (address, localStorage, default), the route editor, the summary. Changed:
  `App.vue` (departing-from by side, cost on the button), `api.ts` (sends the
  route), `OptionCard` (airport pair). `airports.ts` stays (time zones for
  display).

## Domain map

Unchanged: trip search is the core; reference data (airports, airlines) and
the flight source point towards it. The route and its conditions live in trip
search; the airport's time zone is reference data.

```mermaid
flowchart TB
    subgraph core["Core"]
        Search["Trip search<br/>Route, AirportPair, Conditions,<br/>rules per pair"]
    end
    subgraph supporting["Supporting"]
        Reference["Reference data<br/>Airport (+ time zone), Carrier"]
    end
    subgraph generic["Generic"]
        Fares["Flight source (ACL)<br/>ignav"]
    end
    Fares --> Search
    Reference --> Search
```

## Endpoints

- `GET /api/search?date=YYYY-MM-DD&direction=ab|ba&route=<route>&traveller=default`
  — one leg, as today; `route` is required, `direction` takes the new values.
  A route the backend cannot read answers 400 with the existing error body
  (`error`, `requestId`) and makes no ignav call.
- `GET /api/booking-link` — unchanged.

No endpoint without a route: the frontend always sends one (the default route
when nothing is set). There are no old bookmarks to keep: today's address
holds no route.

## Data

No database, no server-side storage. The route exists in three places, all in
the browser, all in **one format** (*Route format* below):

| Where | What | Who writes it |
|---|---|---|
| address, `?route=` | the route being shown | the frontend, on load (when absent) and on *Save route* |
| localStorage, key `frequent-flyer.route` | the last route used on this device | the frontend, on *Save route* and on opening a valid link |
| frontend code | the default route (today's demo route) | — |

Which route opens: address (if readable) → localStorage (if readable) →
default. An unreadable address gives the message of choice 9 and falls through
to localStorage. Dates are not part of the route.

### Route format (version 1)

JSON, URL-encoded in the address, the same string in localStorage and in the
API's `route` parameter. Readable on purpose: a bookmark and a log line can be
read by eye.

```json
{
  "v": 1,
  "from": ["AMS"],
  "to": ["HEL", "TKU"],
  "conditions": {
    "airlines": ["AY", "SK", "KL"],
    "maxStops": 1,
    "maxConnectionMinutes": 120,
    "connectVia": ["ARN", "CPH"],
    "ab": { "leaveFrom": null, "arriveBy": null },
    "ba": { "leaveFrom": null, "arriveBy": null }
  },
  "exceptions": [
    {
      "pair": ["AMS", "HEL"],
      "conditions": { "maxStops": 0, "ab": { "arriveBy": "21:00" }, "ba": { "leaveFrom": "12:00" } }
    }
  ]
}
```

That example *is* the default route. Rules of the format:

- `from` and `to`: 1–3 known airports each, no duplicates, no airport on both
  sides. `ab` is from `from` to `to`; `ba` the other way.
- General `conditions`: every key present. `airlines` non-empty; `maxStops`
  0 or 1; `maxConnectionMinutes` 1–720; `connectVia` empty means any; a time
  is `"HH:MM"` (00:00–23:59) or `null` for no limit.
- An exception's `pair` is `[an airport of from, an airport of to]` and holds
  for both directions; at most one exception per pair. Its `conditions` has
  the same keys, each optional: **absent means "as the route", `null` means
  "no limit"**. The editor of phase 1 only writes values (empty field =
  absent); the format already allows `null`, so "no limit for this pair" needs
  no new version.
- Unknown keys and a `v` other than 1 are refused. A later format change
  (exceptions for one direction only, the owner's *later*) adds an optional
  key such as `"direction": "ab"` to an exception and raises `v`; a reader of
  version 2 still reads version 1.

## Flow

```mermaid
sequenceDiagram
    participant UI as Vue (route state, App.vue, api.ts)
    participant SC as SearchController
    participant RP as route parser (edge)
    participant H as SearchFlightsHandler
    participant R as Route (domain)
    participant F as IgnavFlightSource

    UI->>UI: open: address → localStorage → default
    UI->>SC: GET /api/search?date&direction=ab&route={…}
    SC->>RP: parse(route)
    RP-->>SC: Route, or a reason (400, no ignav call)
    SC->>H: SearchFlightsQuery(date, direction, route, traveller)
    H->>R: pairs(direction): from × to, or to × from
    H->>F: search(pairs, date)
    Note over F: one ignav call per pair,<br/>sent concurrently (as today)
    F-->>H: itineraries, translated only
    loop each itinerary
        H->>R: conditionsFor(its pair), direction → rules
        H->>H: keep it if it serves a searched pair<br/>and breaks none of its pair's rules
    end
    H-->>SC: SearchResult, cheapest first
    SC-->>UI: JSON (origin and destination per option, as today)
```

## Debugging & observability

The closing line already logs the request's input, so the route of every
search is in the log as sent; one more note, `pairs`, gives the number of
airport pairs searched next to the ignav call count. A failing search is
reproduced locally by pasting the logged `route` into the address.
`JsonLogFormatter` cuts a text at 1024 bytes; a version-1 route with three
exceptions stays well under that (to be measured in the first slice).

## External

ignav, unchanged: one call per airport pair, `IGNAV_API_KEY`. A route of 3 × 3
airports costs 9 calls per leg, 18 per round trip; the button says so before
the search (Gate 1, choice 7). No new env vars, no new dependencies.

## One-way doors

1. **The route format** (bookmarks): a bookmark lives outside our control, so
   version 1 must keep working. Cheapest form that keeps the road open: a
   version number, strict reading, absent-versus-`null` in exceptions already
   now, and the owner's *later* (exceptions per direction) mapped out as an
   optional key in version 2. Airports and airlines are IATA codes, which
   phase 2 (any airport) reads without change.
2. **The localStorage key**: named once, holds the same versioned format.

Not a one-way door: the API's parameters (frontend and backend ship together
in one deployment) and every class name.

## Found while reading the code

**The Helsinki time window compares UTC times.** ignav sends
`arrival_time_utc`; the adapter keeps it in UTC, and `HelsinkiTimeWindow`
reads the hour from it as if it were Helsinki time. Proven on 15 Dec 2026 with
the times from `ignav-ams-hel.json` (arrival 22:15 local, 19:15 UTC): the rule
accepts it, so "arrive by 21:00" really means "by 23:00" in winter and
"by 24:00" in summer, and "leave from 12:00" really means "from 14:00" (winter)
or "from 15:00" (summer): good return flights around noon are hidden. The unit tests missed it because they build times
without a zone. This feature's `TimeWindow` checks local time with the
airport's time zone, which closes it; the first slice that touches time
windows starts with a test that fails on today's rule.

## Decisions

1. **The backend gets the whole route with every search**, not the leg's
   pairs and resolved conditions. Why: the rules stay in the domain (one place
   decides what you see), the frontend stays logic-light. Alternative: the
   frontend resolves conditions per pair and sends them; rejected, the same
   logic would live in two languages.
2. **One route format everywhere**: address, localStorage and API. Why: a
   logged route can be pasted into the address; one format to version.
   Alternative: separate query parameters per condition; rejected, exceptions
   per pair do not fit flat parameters.
3. **Readable JSON, URL-encoded**, not base64. Why: bookmarks and log lines
   can be read. Cost: a longer address (~400 characters for the default
   route), which no browser minds.
4. **The route is checked on both sides.** The frontend checks a link before
   it opens it (choice 9: message, no search); the backend checks every
   request at the edge and never trusts the frontend. Two checkers of one
   format are a seam, where this codebase's worst bugs lived: one set of
   example routes, valid and invalid with the reason, is checked in once and
   read by both test suites, so they cannot drift apart. Alternative: a
   `GET /api/route` check endpoint as the only checker; rejected, an extra call
   on every load for something the browser can decide.
5. **Conditions per direction are about the direction (`ab`/`ba`), not about
   which leg comes first.** "Arrive in Helsinki by 20:00" holds whenever you
   fly to Helsinki, whether you start in Amsterdam or in Finland. The editor's
   labels say "AMS, CPH → HEL, TKU" rather than "Outbound", so this reads the
   same in both cases (a copy clarification of the Gate 1 mockup, not a change
   of behaviour).
6. **An arrival on a later local day than the departure is later than any
   "arrive by"**: a flight landing at 00:30 the next night does not pass
   "arrive by 21:00".
7. **The default route lives in the frontend only.** The backend has no demo
   route left: `SearchFlightsHandler::pairs()` and `RuleSet::standard()` go.
8. **`RoutePattern` and the API field `pattern` go.** They only named the
   demo route's two shapes; the frontend reads `pattern` but shows nothing
   with it.
9. **An ADR** records the route format and where it lives (ADR-0009), written
   in the slice that introduces it.
