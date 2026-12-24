# Slice 4: edit your route

Plan: `../04-slices.md`, slice 4; Gate 3 (`../03-program-design.md`): *Files*
(`route.ts`, `components/RouteEditor.vue`, `components/RouteSummary.vue`,
`App.vue`, `airports.ts`), *Types & signatures* (`checkRoute`, `pairCount`,
`callsPerSearch`, `RouteEditor` props and emits, `RouteSummary`'s `edit`),
*Call stack* (saving in the editor); *Test plan*: `route.spec.ts` (`pairCount`,
`callsPerSearch`, `checkRoute`), `RouteEditor.spec.ts` (every case but the
exception ones), `App.spec.ts` (the button shows the calls; saving clears the
results and changes the address). Gate 1 (`../01-product.md`): choices 2–8
and 10, `mockups/route-editor.html`, `mockups/search.html` (the button).
Slices 2 and 3's logs: the reasons and the order of the checks.

*Edit route* on the summary opens the editor in its place: airports per side
(up to 3, an airport on one side only), airlines, connections (*Direct only*
hides the connection fields), connect via, times per direction, and the cost
line. *Save route* writes the route to the address and this device, clears
the results and closes the editor; *Cancel* closes it and changes nothing.
The Search button shows what a search costs ("Search 4 flight-data calls").
No exception editor yet (slice 5): a route's exceptions pass through an edit
unchanged.

## Steps

Each test was written before its code and run red first: `route.spec.ts`
(30 failures: the functions did not exist), `RouteEditor.spec.ts` (the
component did not exist), `RouteSummary.spec.ts` (no *Edit route*),
`App.spec.ts` (8 failures). The frontend has no mutation gate; the lines
below were taken out or changed by hand, each failing exactly the test named,
then restored.

- [x] `route.spec.ts`: `pairCount` (1 × 1, 1 × 2, 3 × 1, 3 × 2);
  `callsPerSearch` one way (a call per pair) and round trip (twice);
  `checkRoute` is null for usable routes, and for 13 route objects the editor
  can build (no airlines, a duplicate airline, `maxStops` 2, 0 and 721
  minutes, an empty minutes field as `NaN`, 90.5 minutes, `7:00`, no origins,
  four origins, no destinations, an airport on both sides, an exception for a
  pair outside the route) gives the backend's reason word for word, and the
  same reason as `parseRoute(serializeRoute(route))`. Then `checkRoute`,
  `pairCount`, `callsPerSearch` in `route.ts`.
- [x] `RouteEditor.spec.ts`: opens with the route's values (airports, airlines
  by name, connections, minutes, connect via, times; each direction named by
  its airports); an airport on one side is disabled on the other ("Already a
  destination" / "Already an origin"); a fourth airport cannot be chosen ("Up
  to 3 per side"); a side without airports and no airlines each give their
  message and disable *Save*; airports keep an order (changed in *Review fixes*);
  *Direct only* hides longest connection and connect via, and saves the
  route's connection settings rather than what was typed in the hidden
  fields; minutes out of range; every condition saved as edited, an empty
  time as no limit; the default route's exception is kept unchanged through
  an edit and save; an exception whose pair leaves the route is named and
  left out, and comes back when the airport is chosen again; the cost line
  follows the airports (plural and singular); *Save* emits once; *Cancel*
  emits no route; editing leaves the given route unchanged. Then
  `RouteEditor.vue`. By hand: the `:disabled` of an airport (2 tests), the
  `>=` of the cap (`>`: 1 test), *Save*'s `:disabled` (3 tests), the
  exceptions' filter, `Direct only` keeping the route's `connectVia` and its
  minutes (1 test each), an empty time as `null` (11 tests), the empty field
  as `NaN` (`Number('')` is 0: 1 test), the round-trip count in the cost line.
- [x] `RouteSummary.spec.ts`: *Edit route* on the default route and on
  another, emitting `edit` and not `reset`. Then the button and the emit.
- [x] `App.spec.ts`: the Search button shows "2 flight-data calls" for the
  default route one way, 4 with a return date, 2 again when the return is
  cleared; 6 for a 3 × 2 route; "1 flight-data call"; while searching only
  "Searching…". *Edit route* opens the editor in place of the summary;
  *Cancel* closes it, the route, address, storage and results unchanged;
  *Save* closes it, shows the new summary and cost, writes the address and
  storage, clears both legs and the total bar, and the next search sends the
  saved route; an answer to a search started before a save is not shown and
  does not keep the button disabled. Then `App.vue`: `editing`, `save(route)`
  (`saveRoute()` + `switchRoute()` + close), *Back to default route* as
  `save(DEFAULT_ROUTE)` (Gate 3's call stack), `searchCost`. By hand: the
  return date in the cost (2 tests), closing on save, `saveRoute()` in
  `save()` (2 tests), *Cancel*, the singular, `switchRoute()` in `save()`
  (7 tests).
- [x] Docs: `architecture.md` (components: `RouteEditor.vue`, `checkRoute`,
  `callsPerSearch`; the main flow: editing, saving, the cost on the button),
  glossary (*airport pair*: the UI's *flight-data call*, `pairCount()`,
  `callsPerSearch()`; *route*: `checkRoute()`, the route editor; *airport*:
  `KNOWN_AIRPORTS`), `README.md` and `roadmap.md` (a route is edited in the
  app; editing exceptions is still to come).

## How it was proven

- `make web-test`: 15 files, 369 tests green (311 before); `make typecheck`
  green; `make build` green.
- No PHP changed: no PHPStan or mutation run.
- `make docs-check`: 32 Mermaid blocks parse.
- The seam between editor and backend: `checkRoute()` is `parseRoute()` on
  the serialized route, and `parseRoute()` gives every shared example the
  backend's reason (slice 3), so *Save* is enabled only for a route the
  backend's `RouteParser` accepts.

## Decisions (reversible, industry standard)

- `checkRoute()` serializes the route and reads it back with `parseRoute()`,
  so its reasons are the backend's by construction, also for what a route
  object can hold but the format refuses (`NaN` from an empty number field
  becomes `null`: `"maxConnectionMinutes" must be a whole number.`; 90.5 the
  decimal-point reason). The editor therefore shows the backend's wording
  ("A route needs at least one airline."), not the mockup's example "Choose at
  least one airline.", as Gate 3 says.
- *Save* is disabled while there is a message, and the message shows as soon
  as the route is unusable (no airlines, an empty side, minutes out of
  range), in the app's error style with `role="alert"`.
- *Direct only* hides longest connection and connect via; the saved route
  then keeps the values the route was opened with, since they do not apply
  (mockup: "With 'Direct only', longest connection and connect via do not
  apply"). So nothing hidden can block *Save*; switching back shows what was
  typed. Unless an exception allows a connection: see *Review fixes*.
- An exception whose pair is no longer in the route (an airport unchecked) is
  left out of the saved route, and the editor warns above the buttons:
  "Saving leaves out the exception for AMS ⇄ HEL: that pair is no longer in
  the route." Choosing the airport again brings it back. Without this, an
  edit of the default route from AMS to CPH would be refused with the
  backend's "The exception for AMS→HEL is not for an airport pair of the
  route." and, until slice 5's *Remove*, could not be saved at all. An
  exception is kept only as `[from side, to side]`, as the format requires; a
  pair whose sides were swapped is left out too.
- Chosen airports, airlines and connection airports keep the opened route's
  order for those it had, then new ones in the known order (`KNOWN_AIRPORTS`,
  `KNOWN_AIRLINES`); see *Review fixes*. The sides' order is what the summary
  and the pairs follow.
- The times are headed per direction with its airports ("AMS, CPH → HEL,
  TKU"), not "Outbound" / "Return" as the mockup does, as slice 3 decided for
  the summary (glossary: *direction*). The cost line keeps the mockup's "for
  outbound and return": it counts legs, not directions.
- The chips are labels around a checkbox that is transparent but stays
  focusable (the mockup hides it with `display: none`, which takes it out of
  the keyboard order); a focused chip gets an outline.
- The Search button: "Search" and, in a `<small>`, "N flight-data call(s)",
  as `mockups/search.html` shows it (Gate 1's choice 7 writes "Search · 4
  calls"); the count is for a round trip when a return date is filled in.
  While searching it shows only "Searching…".
- Saving clears the results even when nothing was changed (Gate 1, choice
  10, and Gate 3's call stack: a save clears).
- The search form stays usable while the editor is open; it searches the
  route that is open, not the one being edited.

## Deviations from Gate 3

- The editor leaves out an exception whose pair is no longer in the route,
  and says so (see *Decisions*); Gates 1 and 3 do not say what happens to it.
  Slice 5's exception editor can show the same notice next to *Remove*.
- `KNOWN_AIRPORTS` came in slice 3 (its log); this slice only uses it.
- The pluralisation of "flight-data call" is written in both `App.vue` and
  `RouteEditor.vue` (one line each): it is UI copy, and `route.ts` holds
  none.

## Review fixes

Review: approve with minor findings (21 editor-built routes get the same
verdict and reason from `checkRoute` and the PHP `RouteParser`; a 3 × 2 round
trip makes 12 ignav calls in the real container; the default route's
exception survives a save). The slice was committed as `1f27509`. Each fix's
tests were run red first (7 failures).

- *Direct only* versus an exception that allows a connection. Such an
  exception (`maxStops: 1`) takes the route's longest connection and connect
  via, which *Direct only* hid and kept as opened: a typed 90 was dropped
  without a word, and what the exception uses could not be edited. Now,
  while an exception still in the route allows a connection, the fields stay
  visible under *Direct only*, with "Used by the exception for AMS ⇄ TKU,
  which allows a connection." ("the exceptions for … and …, which allow …"
  for more), and what is typed is saved. Without such an exception, as
  before. Tests: the fields and the hint, 90 and HEL saved; two exceptions
  named; no hint with *At most 1 connection*; an exception that left the
  route no longer keeps the fields. By hand: counting the exceptions of the
  opened route instead of those still in it fails the last; dropping the
  *Direct only* condition of the hint fails the third.
- The "Saving leaves out the exception for …" notice throws away data, so it
  is a warning now (`role="status"`, the amber style of a notice), not grey
  hint text; its test checks both.
- A stable order of choices. Unticking and ticking HEL again on the default
  route saved `to: ["TKU","HEL"]`, so *Back to default route* appeared for a
  route that only changed order. Airports, airlines and connection airports
  now keep the opened route's order for those it had, then new ones in the
  known order (`ordered()`). Tests: unticking and ticking again HEL, Finnair
  and ARN saves exactly `serializeRoute(DEFAULT_ROUTE)`; the route's order
  (CPH, AMS) is kept, ARN added after it; new airlines and connection
  airports come in the known order whatever the clicking order; the cap test
  now expects AMS, ARN, CPH. By hand: saving `to` unordered fails the first.
- `App.vue`: two leftover blank lines removed.

## Known gaps, for the PR body

- The editor's messages are the backend's reasons, which name format keys
  (`"maxConnectionMinutes" must be a whole number.`): Gate 3's
  least-confident decision 1 (the same text on both sides, rather than reason
  codes with the text in the frontend).
- *Search* stays usable while the editor is open, and searches the route that
  is open, not the one being edited.
