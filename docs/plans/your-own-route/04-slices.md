# Slices: Your own route

Build order. Every slice ends in a working, testable state and a feedback
moment, and the default route (today's demo route) keeps working throughout.
Plan: [`03-program-design.md`](03-program-design.md) (approved 20 Dec 2026).

### 1. The route travels with every search (walking skeleton)
The app looks the same, but every search now carries the default route, and
the backend takes its airport pairs from that route instead of from code.
`route.ts` with `DEFAULT_ROUTE` and `serializeRoute`; `api.ts` sends it;
*Departing from* picks a side; `Direction` becomes `ab` / `ba`;
`AirportPair` (renamed); `Route` with its sides; `RouteParser` reads `v`,
`from`, `to` and requires `conditions` and `exceptions` to be present; the
handler asks the source for `route->pairs(direction)`; the closing line notes
`pairs`. `contracts/route-examples.json` with the default route and the first
invalid examples, mounted into both containers. The rules are still the demo
route's (only skeleton behaviour). ADR-0009 (route format), glossary
(*airport pair*, *direction*).
- Depends on: none

### 2. Conditions decide what you see (real happy path)
The route's conditions and exceptions build the rules; a hand-written
`?route=` sent to the API gives options by those conditions, and the Helsinki
time window checks local time, so flights landing at 22:15 Helsinki time are
gone and return flights around noon appear. `Conditions`,
`ConditionOverrides`, `PairOverride`, `TimeWindow`, `LocalTime`, `NoLimit`;
`TimeWindowRule` (first test: the UTC bug), `MaxStops`, the rules with values
from conditions; `RouteRules`; `RoutePattern`, `HelsinkiTimeWindow`,
`RequiredStopCount`, `RuleSet::standard()` and the `pattern` field go;
`RouteParser` reads the whole format; every invalid shared example. Glossary
(*route*, *condition*, *exception*, *default route*), `docs/architecture.md`.
- Depends on: 1

### 3. Your route opens from the address and is remembered
A `?route=` link opens that route and is remembered on this device; without
one, the last route opens; an unreadable link says why and searches nothing.
The route summary shows the route, with *Back to default route*.
`parseRoute` (every shared example, same reasons as the backend),
`routeState.ts`, `RouteSummary.vue`; `App.vue` opens the route and writes the
address.
- Depends on: 2

### 4. Edit your route
*Edit route* opens the editor: airports per side, airlines, connections,
connect via, times per direction, and the cost line; *Save* updates the
address and the device's memory and clears the results. The Search button
shows the calls a search costs. `RouteEditor.vue`, `checkRoute`,
`callsPerSearch`, `KNOWN_AIRPORTS`.
- Depends on: 3

### 5. Exceptions per airport pair in the editor
*+ Exception for…* adds an exception for one airport pair of the route; empty
fields follow the route; the summary shows each exception on its own line.
`PairOverrideEditor.vue`; `RouteEditor` and `RouteSummary` extended.
- Depends on: 4

### 6. The airport pair on every option
Every option shows which airports it flies between ("AMS → HEL"), in the list
and in the total bar. `OptionCard.vue`, `TotalBar.vue`.
- Depends on: none (the API already sends origin and destination;
  independent of 1–5: can be built at the same time as 2)
