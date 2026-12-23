# Slice 3: your route opens from the address and is remembered

Plan: `../04-slices.md`, slice 3; Gate 3 (`../03-program-design.md`): *Files*
(`route.ts`, `routeState.ts`, `components/RouteSummary.vue`, `App.vue`),
*Types & signatures* for those, *Call stack* (`openRoute(location.search,
localStorage)`, *Back to default route* as a save of `DEFAULT_ROUTE`); *Test
plan*: `route.spec.ts` (every shared example, `DEFAULT_ROUTE` equals the
parsed `default route`, round trip), `routeState.spec.ts`,
`RouteSummary.spec.ts`, `App.spec.ts` (an unreadable link shows its reason and
makes no search call). Gate 1 (`../01-product.md`): choices 8, 9, 10 and 11,
`mockups/search.html` (the summary). Slice 2's log: the backend's reasons and
the order of its checks.

A `?route=` link opens that route and is remembered on this device; without
one, the last route opens, else the default route. An unreadable link says
why above the summary, opens the last route (or the default) and searches
nothing. The address then holds the open route, so a bookmark is that route.
The route summary replaces the "Demo route" line: the sides, the conditions,
a line per exception, and *Back to default route* on any other route.
*Departing from* and the leg headers show the route's sides ("AMS",
"HEL, TKU"; "Outbound (AMS → HEL, TKU)") instead of Netherlands / Finland and
"NL → FI".

## Steps

Each test was written before its code: the specs of `route.ts`,
`routeState.ts` and `RouteSummary.vue` imported what did not exist yet, and
`App.spec.ts`'s new cases were run red (10 failures) before `App.vue`
changed. The frontend has no mutation gate; where a test guards a
single line, that line was taken out by hand and exactly that test failed,
then the line was restored (listed per step).

- [x] `contracts/route-examples.json`: 15 more invalid examples, each first
  run through the backend's `RouteParserTest` (green, 114 tests): the traps
  of reading JSON in JavaScript (`v` as `1E0`; `maxStops`
  9223372036854775808, which PHP decodes as a float; `maxConnectionMinutes`
  9223372036854775807, still a whole number; an unpaired surrogate escape in
  a key and a key starting with `\u0000`, both invalid JSON to PHP; arrays
  nested 512 deep, invalid, and 511, read; a time written with `\u` escapes;
  a repeated key, of which the last counts) and the order of the checks (an
  unknown key before a missing one; the route's conditions, domain included,
  before the exceptions are read; an exception's time windows before its
  other conditions; every exception read before the sides are checked; the
  sides before the exceptions are placed; every exception read before any is
  placed). 72 invalid examples in all. Measured in the php image first
  (`json_decode()` on PHP 8.4): 511 nested arrays or objects are read, 512
  are "Maximum stack depth exceeded"; 9223372036854775808 is a float.
- [x] `route.spec.ts`: every valid example parses and round-trips through
  `serializeRoute()`; every invalid one is refused with exactly its reason;
  `parseRoute(default route)` equals `DEFAULT_ROUTE`; the example with every
  condition gives every field; a route in another key order is written in the
  route's own order; an exception keeps only what it sets; `__proto__` is an
  unknown key; any text throws only a `RouteError`; `sideLabel()`.
  Then `json.ts` and `parseRoute()`. Taken out by hand, each failing only its
  examples: the float check (`v` 1.0 and `1E0`, `maxStops` 0.0, in the route
  and in an exception), the 64-bit bound, the depth limit, the surrogate
  check, the `\u0000` key check, reading an exception's time windows first,
  the route's domain check before the exceptions, the side checks.
- [x] `routeState.spec.ts`: a readable address wins over the stored route and
  is stored; it is found among other parameters; an unreadable address (also
  an empty one) gives its reason and the stored route, else the default, and
  stores nothing; no address gives the stored route, else the default;
  unreadable storage gives the default without a message; storage that
  throws on reading gives the default, on writing still opens the address's
  route; `saveRoute()` writes the address with `replaceState` and storage, and
  the saved route is the one that opens next; `routeQuery()` reads back
  through `URLSearchParams`; `deviceStorage()`. Then `routeState.ts`.
- [x] `RouteSummary.spec.ts`: the default route as Gate 1 describes it ("AMS ⇄
  HEL, TKU"; "At most 1 connection, via ARN or CPH, ≤ 2 h"; "Finnair, SAS,
  KLM"; "Any time"; "Exception AMS ⇄ HEL: direct only · AMS → HEL: arrive by
  21:00 · HEL → AMS: leave from 12:00"); another route with every kind of
  condition and exception (no limit in an exception: "leave any time"; an
  empty one: "as the route"); direct only and the B → A window; whole hours
  and minutes only; *Back to default route* emits `reset`, hidden on the
  default route. Then `RouteSummary.vue`.
- [x] `App.spec.ts`: every test now starts without a route in the address or
  storage. The default route opens with its summary and no *Back to default
  route*, and "Demo route" is gone; a link opens its route (summary,
  *Departing from*, leg headers, both searches) and is stored; without a
  link the stored route opens and the address then holds it; an unreadable
  link shows "The route in this link can't be read: <reason>", opens the
  stored route and makes no search call; *Back to default route* opens the
  default route, writes it to the address and storage, clears the results
  and the link's message, and the next search sends it; *Departing from*
  offers "AMS" / "HEL, TKU" and the headers name the sides. Changing the route
  while a search runs: a late answer or failure under the earlier route is
  not shown, and does not end a search under the new one. Taken out by hand,
  each failing exactly its test: writing the address on open, clearing the
  message, each of the three late-answer guards.
- [x] Docs: `architecture.md` (components: `routeState.ts`, `parseRoute`;
  the main flow: the route that is open, which route opens, the late-answer
  drop), glossary (*route*, *default route*, *direction*: the code names and
  the UI), `debugging.md` (opening a logged route in the app), `roadmap.md`
  and `README.md` (a route opens from a link; editing is still to come).

## How it was proven

- `make web-test`: 13 files, 306 tests green; `make typecheck` green;
  `make build` green.
- `make phpunit`: 552 tests green (the PHP suite reads the 15 new shared
  examples); no PHP changed, so no PHPStan or mutation run.
- `make docs-check`: 32 Mermaid blocks parse.
- The seam between the two sides: every shared example, the new ones
  included, gives the same reason in `RouteParserTest` and `route.spec.ts`.

## Decisions (reversible, industry standard)

- `parseRoute()` follows the backend's code, which reads an exception's
  `ab` and `ba` before its `airlines`, `maxStops`, `maxConnectionMinutes`
  and `connectVia` (`RouteParser::overrides()`); slice 2's log says step 4
  reads them "the same way as 3". The code is the contract, now pinned by a
  shared example.
- JSON is read by a small reader of our own (`json.ts`), after `JSON.parse()`
  has decided whether the text is JSON: objects as `Map`s in the text's key
  order (as PHP keeps them; no prototype keys), and a number PHP decodes as a
  float as a `JsonFloat`, so the backend's float reasons hold. No dependency.
- `parseRoute()` returns a new route in the format's own key order, with an
  exception's conditions as given (absent stays absent, `{}` stays `{}`), so
  a parsed route serializes the same however its text was ordered; *is it
  the default route* compares serialized routes.
- On opening, the address is written (`history.replaceState`) only when the
  route opened without a message: an unreadable link stays in the address
  (see *Review fixes*). localStorage is written only for a readable link and
  on a save, as Gate 2's *Data* table says.
- Storage the browser refuses (reading `window.localStorage` throws when site
  data is blocked; `setItem` can throw when full) does not stop the app: the
  route still opens from the address or as the default (`deviceStorage()`).
- The message: "The route in this link can't be read: " and the reason, in
  the app's error style, above the summary, with a close button (×, "Dismiss");
  *Back to default route* clears it too.
- *Back to default route* is a button styled as the mockup's link (an action,
  not a navigation).
- The summary names times per direction with their airports ("AMS → HEL, TKU:
  arrive by 21:00"), not "outbound" / "return" as the mockup does: the
  glossary avoids *outbound* for A → B, since starting on the `to` side the
  outbound leg flies B → A. Airline names come from `CARRIER_HOMEPAGES`.

## Deviations from Gate 3

- `sideLabel()` gives "HEL, TKU", as Gate 3's signature and
  `mockups/search.html` do, where Gate 1's choice 11 writes "HEL / TKU".
- A readable link is rewritten in the route's own form on opening (the same
  route, the format's key order); Gate 2's *Data* table writes the address on
  load only when it holds no route.
- `saveRoute()`'s storage was `Pick<Storage, 'getItem' | 'setItem'>` in the
  commit under review, wider than Gate 3's `Pick<Storage, 'setItem'>`; it now
  takes Gate 3's type (see *Review fixes*), so this is no longer a deviation.
- `web/src/json.ts` is not in Gate 3's *Files*: `parseRoute()` must look at
  the text for the backend's float reasons (slice 2's log), and its own module
  keeps `route.ts` about routes.
- `KNOWN_AIRPORTS` (`airports.ts`) comes now instead of in slice 4:
  `parseRoute()` needs the known codes. A list of `AirportCode`s, in the
  backend's `Airport` order. `KNOWN_AIRLINES` (`route.ts`) is Gate 3's.
- `routeState.ts` has `deviceStorage()`, not in Gate 3's signatures (see
  *Decisions*).
- `RouteSummary` has no *Edit route* button and no `edit` emit yet: slice 4
  adds them with the editor, so no button does nothing in between.
- The summary already shows a line per exception, which slice 5 lists: the
  default route has one, and leaving it out would show "At most 1
  connection" for AMS ⇄ HEL, which is direct only. Slice 5 adds the editor's
  side.
- `App.vue` drops an answer to a search under an earlier route (a counter of
  route changes). Gate 3 only says a save clears the results; without the
  drop, a search running during *Back to default route* would show its old
  options under the new route.

## Review fixes

Review: approve with minor findings (224 probes through both parsers, the
same reason on each); the slice was committed as `95d459b`.

- An unreadable link stays in the address. The commit overwrote it with the
  route shown, so Back did not bring it back and a reload showed the stored
  route without a message; the slice log called that Gate 2's table, which it
  is not (the address is written on load only when it holds no route).
  `App.vue` now calls `replaceState` only when the route opened without a
  message. `App.spec.ts`: after an unreadable link `location.search` is still
  the link (failed on the commit); a readable link in another key order is
  rewritten in the route's own form.
- The link's message can be dismissed: a close button (×, `aria-label`
  "Dismiss"), as with nothing stored the default route opens and *Back to
  default route* is hidden. `App.spec.ts`: dismissing hides the message and
  leaves the link in the address.
- A text of millions of escapes no longer stops the app from opening. The
  string regular expression overflowed V8's stack (`RangeError`) on a
  20-million-character string, `openRoute()` let it through and the app did
  not mount. `json.ts` finds a string's end with a loop, and `parseRoute()`
  turns anything that goes wrong reading the text into the backend's "The
  route is not valid JSON.". Tests: a string of ten million `\n` escapes
  reads (failed on the commit's `json.ts`); with the reader mocked to throw a
  `RangeError`, `parseRoute()` throws a `RouteError` with that reason and
  `openRoute()` gives it as the message (both failed without the catch-all).
- `saveRoute()` takes Gate 3's `Pick<Storage, 'setItem'>`.
- `README.md`: the status says a route opens from a link and is remembered,
  editing is still to come, and the default route opens without one;
  `architecture.md` likewise for the unreadable link and the reading errors.
