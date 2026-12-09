# Slice 4: the app checks every answer

Plan: `../04-slices.md`, slice 4; Gate 3 (`../03-program-design.md`):
*Files* (`web/src/parseAnswer.ts`, `web/src/api.ts`), *Types & signatures*
(the `parseAnswer.ts` block), *Call stack* (the frontend paragraph), *Test
plan* (frontend), *Docs* (architecture's components), *Least confident
decisions* 6. Gate 2 (`../02-architecture.md`): *Fit* ("Answer from the
server is usable (M10)"), *Flow* (last step), *Decisions* 6. Gate 1
(`../01-product.md`): *Behaviour rules* (last), *Screens* (the message).

Web only; no backend change.

## Steps

- [x] `parseAnswer.spec.ts` and the new `api.spec.ts` cases first (red: no
  `parseAnswer` module) — 2026-12-09
- [x] `web/src/parseAnswer.ts`: `NOT_UNDERSTOOD`, `parseSearchResult`,
  `parseBookingLinkResult`, `errorMessageIn`, built from small readers
  (`fields`, `text`, `integer`, `moment`, `nullable`, `list`, `pattern`);
  no casts, no `any` — 2026-12-09
- [x] `web/src/api.ts`: `search()` and `fetchBookingLink()` keep their
  signatures and share one `get(url, parse, failure)`: the body is read once
  (not JSON → `undefined`); not ok → `errorMessageIn(body)` or
  `"<failure> (<status>)"`; ok → `parse(body)` — 2026-12-09
- [x] Hand-mutation of every guard (below); one survivor removed as dead
  code — 2026-12-09
- [x] Docs: `docs/architecture.md` components (`parseAnswer.ts`, `api.ts →
  parseAnswer.ts`), the main flow's last step (`parseSearchResult`, not
  understood → error line, participant `Vue (App.vue, api.ts)`), and a
  paragraph after the errors paragraph — 2026-12-09

`App.vue` and `bookingPage.ts` did not change: both already show a thrown
error's message, so the not-understood message lands in the leg's error line
and on the booking page.

## Tests

- `web/src/__tests__/parseAnswer.spec.ts` (new): a real search answer
  (round-tripped through JSON) parses to the fixture; unknown fields are
  dropped; table-driven refusals per field of `Option` (33 cases: missing and
  wrongly typed for each field, `pattern: 'other'`, `stops: 1.5`,
  `departAt: 'soon'`, a number as `departAt`), of `Cost` (6) and of
  `SearchResult` (11, including `options: {}`, `[null]`, a string option),
  plus four bodies that are no object; `null` accepted for `via`,
  `connectionMinutes`, `bookingRef`, `observedAt`; both booking-link answers
  parse, nine refused (unknown or missing status, `found` without or with a
  wrongly typed `url` or `provider`, `null`, an array); `errorMessageIn` finds
  the message and returns null for six bodies without one.
- `web/src/__tests__/api.spec.ts`: per function, the parsed answer is
  returned, the server's error message is thrown (existing for `search`), the
  status is named when an error answer has no message, a 200 the app cannot
  read and a 200 that is not JSON throw `NOT_UNDERSTOOD`.

## Proof by hand-mutation

There is no frontend mutation gate, so each guard was mutated by a script
(one mutation at a time, the two spec files run in the node container, the
file restored). A first run was invalid: the container ran as the wrong user
and every run failed on `EACCES` before any test; a baseline run (green)
with the Makefile's `HOST_UID`/`HOST_GID` came first in the real run.

Killed (21; 19 in the run before the survivor below was removed, the two
object-check mutants again after it): the object check without `!== null` and without
`typeof 'object'`; `text` as a cast; `integer` without `Number.isInteger`;
`moment` without `Date.parse`; `nullable` also accepting `undefined`; `list`
without reading each item; `pattern` accepting any string;
`totalFormatted`, `basePrice`, `traveller.id`, `url`, `provider` and
`connectionMinutes` read as casts; `observedAt` read with `text` instead of
`moment`; an unknown status read as `no_direct_link`; `errorMessageIn`
without the string check and without the empty-string check; in `api.ts`
the body returned unparsed, the error message ignored, and `response.json()`
without its `catch`.

Survived (1), and removed: `!Array.isArray(value)` in the object check. A
JSON array never has the named fields the readers then require, so every
array is refused anyway; the check was dead code. A comment on `isFields`
says so.

## Decisions

- **Unknown fields are dropped**: the parsers build new objects with only the
  declared fields, so the app's values are exactly its types. Extra fields
  from a newer server are accepted.
- **Missing is not null**: `nullable` accepts `null` only; a nullable field
  that is absent is not understood. The backend always writes these keys.
- **`errorMessageIn` treats an empty `error` as none**, so the status
  fallback shows instead of an empty error line.
- **`Date.parse` for times** (least confident decision 6): `searchedAt`,
  `departAt`, `arriveAt`, `observedAt`. Only strings are parsed; a number is
  refused before `Date.parse` (which would accept it as a timestamp).
- **Counts and cents are integers** (`Number.isInteger`): `stops`,
  `connectionMinutes`, `basePrice`, `total`, as the presenter sends them. No
  range checks: no use needs one.
- **The booking `url` is checked as a string only**, not as a URL: the
  backend's adapter is where ignav's answer is judged; a stricter check is
  not asked by Gate 3.

## Deviations from Gate 3

- Behaviour change Gate 3's call stack prescribes, noted for the reviewer:
  an error answer that is not JSON used to throw "Unknown error"; it now
  names the status ("Search failed (502)"), like an error answer without an
  `error` field already did.
- `errorMessageIn` returns null for an empty string too (Gate 3: "null when
  there is none").
- `api.spec.ts` has more cases than the test plan lists: the parsed answer
  returned, the status fallback, and the same cases for `fetchBookingLink()`.

## Proof

- Fast checks while building: `make web-test`, `make typecheck`,
  `make docs-check` (21 of 21 Mermaid blocks parse).
- Full run on the final working tree (base `origin/main` b4757e6, on top of
  8f309c9, uncommitted): `make test` → PHPUnit OK (217 tests, 535
  assertions), Vitest 10 files, 167 tests passed; `make quality` → PHPStan
  no errors, coverage run OK (217 tests), CRAP: all 101 methods below 10,
  mutation 135 mutants, 0 surviving, MSI 100%, `vue-tsc` clean, 21 of 21
  Mermaid blocks parse.

## Review

Independent review of slice 4 and of the whole run (2026-12-09): approve,
nothing serious, no seam bug between the slices. The reviewer booted the test
kernel with a mock ignav answer and sent the real `/api/search` JSON through
`parseSearchResult`: identical output, so the guard is not stricter than the
backend. All 9 items of the success metric are closed:

| # | Item | Evidence |
|---|---|---|
| 1 | Airline of a mixed itinerary (M3) | `Itinerary::airline()`; seam test `test_a_mixed_klm_finnair_itinerary_is_shown_as_klm` |
| 2 | Impossible date (M7) | `TravelDate::fromString`; 400 and no call, tested |
| 3 | Answer used unchecked (M10) | `parseAnswer.ts` via `api.ts` `get()` |
| 4 | Self-transfer outside the rules | `NoSelfTransfer`; seam test |
| 5 | Airport pair outside the rules | `ServesAirportPair` first in `RuleSet::standard`; seam test |
| 6 | Shape outside the rules | `Itinerary::pattern()`; `RequiredStopCount` |
| 7 | Two booking-ref formats | `BookingRef::tryFrom` in adapter and controller; seam test |
| 8 | Tests keep booking links | `when@test` array cache; kernel-reboot test |
| 9 | *leg* / *option* in the code | none left in `Infrastructure/Source`; `Itinerary`'s message says *itinerary* |

Left for the pull request body: no single test covers both sides of the
search contract (a shared JSON fixture would); an `ignav_id` in another format
is dropped silently (roadmap item 4); the booking `url` is checked as a
string only (the backend refuses anything but `https://`).
