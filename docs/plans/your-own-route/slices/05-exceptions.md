# Slice 5: exceptions per airport pair in the editor

Plan: `../04-slices.md`, slice 5; Gate 3 (`../03-program-design.md`): *Files*
(`components/PairOverrideEditor.vue`, `RouteEditor.vue`, `RouteSummary.vue`),
*Types & signatures* (`PairOverrideEditor` props `{ override, general }`,
emits `{ change, remove }`); *Test plan*: `RouteEditor.spec.ts` (the
exception cases), `RouteSummary.spec.ts` (an exception line). Gate 1
(`../01-product.md`): choice 1, the behaviour rule "An exception for AMS ⇄
HEL changes only what I fill in there", `mockups/route-editor.html` (the
exceptions block). `00-status.md`: exceptions for one direction only come
later (not built); from slice 3's review, an exception that allows a
connection on a *Direct only* route shows on its line what it takes from the
route. Slices 2–4's logs: the exception format, the prefixed reasons, how the
editor treats exceptions.

The route editor has an *Exceptions per airport pair* block: an editor per
exception of the route (`PairOverrideEditor.vue`), with *Remove*, and *+
Exception for…*, which offers the route's pairs that have no exception yet
and adds an empty one ("as the route"). In an exception every condition can
be set: connections (*As the route (…)*, *Direct only*, *At most 1
connection*), airlines (*As the route (…)* or *Choose…* with chips), longest
connection and connect via (only while the pair may connect), and the four
times, each with *No limit*. An empty field or *As the route* leaves the
condition out of the saved route; *No limit* saves the time as `null`. The
summary already had a line per exception (slice 3); an exception that allows
a connection on a *Direct only* route now also shows the longest connection
and connect via it takes from the route.

## Steps

Each test was written before its code and run red first:
`RouteSummary.spec.ts` (2 failures), `PairOverrideEditor.spec.ts` (the
component did not exist), `RouteEditor.spec.ts` (11 failures). The frontend
has no mutation gate; the lines below were changed by hand (a script that
swaps one line, runs the one spec file and restores it), each failing the
tests named, then restored.

- [x] `RouteSummary.spec.ts`: on a *Direct only* route, an exception that
  allows a connection reads "at most 1 connection, via ARN or CPH, ≤ 2 h"
  (the route's), or with its own values "at most 1 connection, via HEL, ≤ 45
  min · Finnair", not repeated as separate parts; the existing CPH ⇄ HEL
  case now reads "at most 1 connection, ≤ 1 h 30 min"; on a route that allows
  a connection, just "at most 1 connection". Then `exceptionParts()`, with
  `connections()` taking the conditions. By hand: dropping the *Direct only*
  condition (1 test), the exception's own `connectVia` and minutes (1 each),
  the separate parts' `!connecting` (1 each), the lower case (2).
- [x] `PairOverrideEditor.spec.ts` (26 tests): opens with the exception's
  values (connections, airlines, own airlines, minutes, connect via, times,
  a `null` time as *No limit* with its field disabled); each direction named
  by its airports; every *As the route* option says what the route has
  (also *direct only* and *any airport*), the minutes field as placeholder;
  the chips only after *Choose…*; *Direct only* hides longest connection and
  connect via with the mockup's hint; *As the route* follows the route,
  also when the route turns *Direct only* after opening; allowing a
  connection shows the fields on a *Direct only* route; every edit emits the
  whole exception, an empty field or *As the route* leaving the key out;
  721 minutes passed on for the route check; *Choose…* starts from the
  route's airlines / connect via, saved in a stable order, none chosen as
  any airport; hidden connection fields keep what the exception was opened
  with; *No limit* saves `null` and unticking brings the typed time back;
  keys in the format's order; *Remove* emits `remove`, with an
  `aria-label` naming the exception; nothing is emitted until something is
  changed, nor again when only the route's conditions change around it; the
  given exception is not changed. Then `PairOverrideEditor.vue`. By hand:
  the route's `maxStops` in `connects` (6 tests), `null` for *No limit* (2),
  an empty window left out (10), the opened values for hidden fields (1),
  *Choose…* starting from the route's codes (3), the string watch (a
  `watch(built)` emits again: 1), the airlines' order (1), the time field's
  `:disabled` (2), the empty minutes field left out (8).
- [x] `RouteEditor.spec.ts` (12 new tests): an editor per exception; *+
  Exception for…* offers only the route's pairs without an exception, also
  after adding an origin; choosing one adds `{ pair, conditions: {} }`,
  offers it no more and resets the choice; it is gone once every pair has
  one; what is filled in is saved (minutes, a time, *No limit*); an empty
  field in an exception is left out of the saved route (cleared in the
  default exception and in a new one); *Remove* leaves it out and offers its
  pair again; a removed exception can be added again; an exception the route
  cannot use gives `In the exception for AMS→TKU: "maxConnectionMinutes" must
  be 1 to 720.` and disables *Save*; an exception follows the route's
  conditions as they are edited ("As the route (Finnair, SAS)"); an
  exception set to allow a connection keeps the route's connection fields
  under *Direct only*; an exception whose pair left the route has no editor
  and comes back with its edits. Then `RouteEditor.vue`: the exceptions as
  state, `open` (the pairs on offer), `change`, `remove`. By hand: the
  filter of `open` (3 tests), resetting the choice (1), `change` (5),
  `remove` (1), editors for `kept` rather than all (1), the edited
  conditions as `general` (1), hiding the empty choice (1).
- [x] `route.spec.ts`: `ordered()` moved from `RouteEditor.vue` to
  `route.ts`, since both editors use it; two tests of its own.
- [x] Docs: `architecture.md` (the component diagram's `RouteEditor.vue`
  node; the editing paragraph: an editor per exception, *+ Exception for…*,
  empty and *No limit*, the summary line), glossary (*exception*: the UI in
  the editor and the summary), `README.md` and `roadmap.md` (exceptions are
  edited in the app; one direction only, and the airport pair on every
  option, are still to come).

## How it was proven

- `make web-test`: 16 files, 417 tests green (375 before); `make typecheck`
  green; `make build` green.
- No PHP changed: no PHPStan or mutation run.
- `make docs-check`: 32 Mermaid blocks parse.
- The seam between editor and backend is unchanged: the edited route,
  exceptions included, goes through `checkRoute()` (`parseRoute()` on the
  serialized route, the backend's reasons by the shared examples), so an
  exception the backend would refuse disables *Save* with the backend's
  prefixed reason.

## Decisions (reversible, industry standard)

- *No limit* per time, as a checkbox next to the field, disabling it. Gate 1's
  mockup shows no way to say "no limit" in an exception, and Gate 2 says the
  phase 1 editor "only writes values"; but without it an exception opened
  from a link with a `null` time could not be shown truthfully, and the brief
  asks for it. Unticking brings back what was typed.
- An exception's times are headed per direction with its airports ("AMS →
  HEL"), not "Outbound:" / "Return:" as the mockup does, as slices 3 and 4
  decided (glossary: *direction*).
- *Choose…* (airlines, connect via) starts from the route's codes when none
  are chosen, so a first click narrows rather than starts empty; the chips
  keep the order of the exception's own codes, else the route's, then the
  known order (`ordered()`), as the route editor does.
- An empty minutes field, or one that holds no number, is left out ("as the
  route"); a number out of range is passed on so the route check names it.
- Longest connection and connect via show while the pair may connect (the
  exception's *At most 1 connection*, or *As the route* on a route that
  allows one). Hidden, they keep what the exception was opened with, as the
  route editor keeps the route's (slice 4); the mockup's hint "With "Direct
  only", longest connection and connect via do not apply." shows.
- The editor emits the whole exception on each edit, compared as JSON, so a
  rebuild of the route's conditions around it (each keystroke elsewhere)
  emits nothing and the parent/child round trip cannot loop. An exception
  that is not touched is saved exactly as it was opened (`{}` windows too).
- *+ Exception for…* lists pairs in the route's order (origins, then
  destinations, as the sides are saved), is reset after each choice, and is
  hidden once every pair has an exception. A new exception goes at the end.
- An exception whose pair left the route has no editor (it would be saved
  without it); slice 4's warning above the buttons still names it, and it
  comes back, with its edits, when the airport is chosen again.
- *Remove* is a button styled as the mockup's red link, with an
  `aria-label` naming the exception.
- The summary's exception line, when it allows a connection on a *Direct
  only* route, reads as the route's line does ("at most 1 connection, via ARN
  or CPH, ≤ 2 h", any airport named by leaving *via* out), with the
  exception's own connect via and minutes where it sets them.

## Deviations from Gate 3

- `ordered()` moved to `route.ts` (exported), as both editors use it; Gate 3
  lists no such function.
- *No limit* in the exception editor: Gate 2 (`02-architecture.md`, the
  format's rules) says the phase 1 editor only writes values; see
  *Decisions*. The format and both parsers already accept `null` there, so
  nothing else changed.
