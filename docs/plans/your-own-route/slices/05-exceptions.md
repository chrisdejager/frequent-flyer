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
times. An empty field or *As the route* leaves the condition out of the
saved route. *No limit* shows only for a time opened as `null` (see *Review
fixes*). The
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
- [x] `PairOverrideEditor.spec.ts` (26 tests; *No limit* reworked in *Review fixes*): opens with the exception's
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
  green; `make build` green. After the review fixes: 421.
- Full run after the review fixes, on `2bb832d` plus the fixes (uncommitted),
  `origin/main` and `origin/claude/your-own-route-04-edit` fetched: `make
  quality INFECTION_BASE=origin/claude/your-own-route-04-edit` green
  (PHPStan; PHPUnit 552 tests; CRAP: all 183 methods below 10; mutation: no
  `api/src` lines changed, 0 mutants; `vue-tsc`; 32 Mermaid blocks parse);
  `make test`: PHP 552 tests, frontend 16 files, 421 tests.
- No PHP changed: no PHPStan or mutation run.
- `make docs-check`: 32 Mermaid blocks parse.
- The seam between editor and backend is unchanged: the edited route,
  exceptions included, goes through `checkRoute()` (`parseRoute()` on the
  serialized route, the backend's reasons by the shared examples), so an
  exception the backend would refuse disables *Save* with the backend's
  prefixed reason.

## Decisions (reversible, industry standard)

- *No limit* is a checkbox next to a time, shown only for a time opened as
  `null` (Gate 2: the phase 1 editor only writes values). Ticked, the field
  is disabled and the time saved as `null`; unticked, the field is empty (as
  the route) or holds what is typed. Changed in *Review fixes*.
- An exception's times are headed per direction with its airports ("AMS →
  HEL"), not "Outbound:" / "Return:" as the mockup does, as slices 3 and 4
  decided (glossary: *direction*).
- *Choose…* (airlines, connect via) starts from the route's codes when none
  are chosen, so a first click narrows rather than starts empty; the chips
  keep the order of the exception's own codes, else the route's, then the
  known order (`ordered()`), as the route editor does.
- An empty minutes field is left out ("as the route"); text that is no
  number (`validity.badInput`, since a browser reads it as an empty field)
  goes on as `NaN`, and a number out of range as typed, so the route check
  names it (changed in *Review fixes*).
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
- None left after the review: *No limit* now follows Gate 2 (see *Review
  fixes*).

## Review fixes

Review: changes needed, one must-fix (18 editor-built routes get the same
verdict from `checkRoute` and the PHP `RouteParser`; in the real container an
exception changes only its own pair, both directions; the round trip is
exact). The slice was committed as `2bb832d`. Each fix's test was run red
first.

- Must fix, the summary: a pair that ends up direct only
  (`ConditionOverrides::applyTo` gives `maxStops` 0) showed connect via and
  connection time that never apply: `{maxStops: 0, maxConnectionMinutes: 45,
  connectVia: ["HEL"]}` read "direct only · via HEL · connection ≤ 45 min",
  and the same without `maxStops` on a *Direct only* route "via HEL ·
  connection ≤ 45 min". Now, when `overrides.maxStops ?? general.maxStops` is
  0, the line says "direct only" (also for an exception on a *Direct only*
  route that sets nothing about connections: "direct only", no longer "as the
  route") and leaves out via and connection. Tests: both cases, and an
  exception with only airlines ("direct only · Finnair"). By hand: the
  effective `maxStops` taken from the exception only, and the via and
  connection parts without the direct-only check, fail one test each.
- *No limit* follows Gate 2 (`02-architecture.md`: the phase 1 editor only
  writes values): the checkbox is rendered only for a time opened as `null`.
  It opens ticked with the field disabled; unticking leaves an empty field
  (as the route) or a typed time; it can be ticked again. A time not opened
  as `null` never gets it, so the editor cannot make a new `null`. No longer
  a deviation from Gate 3 or Gate 2. Tests reworked: opening shows no
  checkbox on the default exception; only the `null` time has one; untick,
  type, tick again; the format's order with an opened `null`; the editor
  test "saves what is filled in" types a time instead. By hand: rendering it
  always fails 3 tests.
- The route editor's connection fields under *Direct only*: an exception
  with `maxStops` 1 keeps them only while it takes the longest connection or
  connect via from the route (`maxConnectionMinutes` or `connectVia` not
  set). One with its own 45 min and via HEL no longer keeps fields that
  nothing uses. Test: such an exception is not named and keeps no fields; one
  with only its own via still does. By hand: each half of the `||` fails it.
- Minutes that are no number in an exception: a browser reads them as an
  empty field, which was saved as "as the route". Now the field's
  `validity.badInput` sends `NaN`, written as `null`, so the backend's
  prefixed reason shows and *Save* is disabled, as the route editor refuses
  such a field. Tests: `NaN` emitted with `badInput`, left out without it;
  the editor's message. By hand: ignoring `badInput` fails 1 test.

## Known gaps, for the PR body

- *Choose…* (airlines, connect via) pins the route's codes at that moment:
  a later change to the route's list does not follow into the exception.
- An exception's chosen codes are ordered with the route's list as one of
  their inputs, so they can re-sort when the route's list changes: one extra
  `change` emit, no loop (the JSON comparison stops it).
- On Windows, an arrow key on the closed *+ Exception for…* select changes
  its value and so adds the first pair at once; *Remove* undoes it.
- Text that is no number in an exception's minutes shows the backend's
  reason for `null` (`"maxConnectionMinutes" cannot be null: leave it out to
  use the route's.`), since `NaN` is written as `null`; it is the backend's
  wording (Gate 3's least-confident decision 1), not a typing hint.
