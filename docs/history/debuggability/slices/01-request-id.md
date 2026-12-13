# Slice 1: a failure on screen shows its request id (walking skeleton)

Plan: `../04-slices.md`, slice 1; Gate 3 (`../03-program-design.md`):
*Files* (`RequestId`, `RequestRecord`, `RequestIdSubscriber`; `api.ts`,
`types.ts`, `App.vue`, `LegColumn.vue`, `bookingPage.ts`), *Types &
signatures* (`RequestId`, `RequestRecord::start()`/`id()`/`reset()`,
`RequestIdSubscriber`, `Failure`, `ApiError`, `failureOf()`, `get()`),
*Call stack* (`onRequest` → `start(fromHeader(…) ?? generate())`,
`onResponse` → header), *Test plan* (`Observability/RequestIdTest`, the
header tests of `Http/RequestIdTest`, the `api.spec.ts` and
`bookingPage.spec.ts` cases). Gate 2 (`../02-architecture.md`):
*Data* (the id's format), *Endpoints* (the header), *External* (nginx
unchanged), decision 7 (the frontend reads the header). Gate 1
(`../01-product.md`): *Behaviour rules* (only on a failure, plain text,
selectable in one click, taken from in front when there is one) and
`../mockups/failures.html` (A–C: "Request id: `<code>`" under the message).

## Steps

- [x] `Observability/RequestIdTest` first (red: the class did not exist),
  then `api/src/Infrastructure/Observability/RequestId.php`: `fromHeader()`
  takes 8–64 chars of `[A-Za-z0-9._-]`, `generate()` makes 16 lowercase
  hex — 2026-12-10
- [x] `Http/RequestIdTest` (WebTestCase, real container) first (red: 5 of
  6 failed, no header on any answer), then `RequestRecord` (id only, with
  `Observability/RequestRecordTest`) and `RequestIdSubscriber` (request
  512: start the record on the main request; response -512: the header on
  every answer under `/api/`) — 2026-12-10
- [x] `RequestIdSubscriberTest`: pins the two priorities, with the measured
  listener order as the reason (see *Decisions*) — 2026-12-10
- [x] `api.spec.ts` first (red: `ApiError` and `failureOf` did not exist),
  then `Failure` in `types.ts`, `ApiError`, `failureOf()` and `get()` in
  `api.ts`: the id from the header; an error answer and an answer the
  parser refuses both throw `ApiError` with it — 2026-12-10
- [x] `bookingPage.spec.ts` first (red: no request id on the failure page),
  then `bookingPage.ts`: under a failure, after the onward link,
  `<p class="rid">Request id: <code>…</code></p>`, escaped; no line
  without an id. `book.html` styles `.rid` (`user-select: all` on the
  code) — 2026-12-10
- [x] `LegColumn.spec.ts` and `App.spec.ts` first (red: 4 failed), then
  `LegState.error: string` → `failure: Failure | null` in `types.ts`,
  `App.vue` (`failureOf(e)`, cleared at the start of a leg's search),
  `LegColumn.vue` (message, then "Request id: `<code>`" when there is one),
  the test fixture `makeLeg()` — 2026-12-10
- [x] Docs: `docs/glossary.md`, new section *Outside the contexts* with
  *request id*; `docs/architecture.md`, *Components* (the
  `Infrastructure/Observability` subgraph, `api.ts` reads the header, a
  paragraph) and the frontend paragraph under *Main flow* (an `ApiError`
  carries the id) — 2026-12-10

- [x] Review fixes (review of 4ce1045: approve, minor findings) —
  2026-12-10
  - `Http/RequestIdTest`: two answers Symfony makes itself, an unknown
    `/api/nope` (404) and a `POST` to the search (405). Before, only the
    priority pin in `RequestIdSubscriberTest` kept `onRequest` ahead of the
    router.
  - `docs/architecture.md`, *Layers*, rule 2: the application layer does
    not log; logging is done at the edge (`Infrastructure/Observability`),
    as Gate 2's *Domain map* decided. The rule no longer says "not yet".
  - "Not mistaken for a booking reference" now holds for generated ids
    only, in `RequestId::generate()`'s docblock and the glossary: an id
    taken from the header can be 32 hex (nginx's `$request_id`).

## Decisions

- `RequestRecord::start(RequestId $id)` takes only the id: the slice builds
  "id only". Slice 3 adds `float $startedAt` and the rest of Gate 3's
  signature; adding a parameter undoes nothing.
- `onResponse` sets the header only when the record has an id and the path
  starts with `/api/`; it does not check for the main request, so a
  sub-request's answer gets the same (main) id. `onRequest` ignores
  sub-requests: Symfony renders its error page in one, a duplicate of the
  main request, which must not start a new id.
- Tests beyond Gate 3's list, each to kill a mutant or close a seam:
  `test_each_request_gets_its_own_id` (one kernel, `disableReboot`), the
  404 and 405 cases of the header test (after review),
  `test_an_answer_outside_api_carries_no_request_id`,
  `test_a_sub_request_keeps_the_main_requests_id` (the main-request check);
  `RequestRecordTest` with only the id cases (`test_reset_forgets_the_id`;
  slice 3 adds the rest); `RequestIdSubscriberTest`; in the frontend
  `LegColumn.spec.ts` (id shown, no line without one, nothing on success)
  and `App.spec.ts` (an `ApiError` from `search()` reaches the column through
  the real `failureOf()`; a new search clears it). `App.spec.ts` now mocks
  only `search()` and keeps the rest of `api.ts` real.
- The header tests use a data provider (200, 400, 503 and a booking-link
  400): with `disableReboot` the container refuses to replace a
  `FlightPriceSource` it already built.
- `getSubscribedEvents()` runs when the container compiles, so no request in
  a test covers it; Infection left 7 uncovered mutants (the priorities, an
  entry removed). `RequestIdSubscriberTest` pins the map. The values are
  measured with `bin/console debug:event-dispatcher` (test env): on
  `kernel.request` only `DebugHandlersListener::configure` (2048) runs
  earlier, `ValidateRequestListener` (256) and the router (32) later; on
  `kernel.response` the error and robots listeners (-128, -255) run earlier,
  only `SessionListener` (-1000, keeps headers) later.
- `failureOf()` turns a non-`Error` into `String(value)`; the booking page's
  old fallback text for a non-`Error` ("Could not fetch the booking link.")
  is gone with it. `fetch` only throws `Error`s (a network failure is a
  `TypeError`), which show their own message and no id.
- The glossary has a table per context, and observability belongs to none
  (Gate 2, *Domain map*), so *request id* opens a section *Outside the
  contexts*. Its *Avoid* column names ADR-0002's `requestId`, a client-side
  counter of the same name that was decided against; the comment in
  `App.spec.ts` that cites it now says "counter".

## How it was proven

- Red first: `Observability/RequestIdTest` (class missing),
  `Http/RequestIdTest` (5 of 6: no header), `RequestRecordTest` (class
  missing), `api.spec.ts` (5 new: `ApiError` missing), `bookingPage.spec.ts`
  (2: no id on the page), `LegColumn.spec.ts` and `App.spec.ts` (4).
- Infection on the logic files only, with `--filter` on a fresh coverage
  run: `RequestId.php` 12 mutants, 12 killed;
  `RequestIdSubscriber.php` + `RequestRecord.php` 22 mutants, 22 killed
  (after `RequestIdSubscriberTest`; 7 were uncovered before it).
- Hand mutation: removing `leg.failure = null` at the start of `runLeg()`
  fails only `a new search clears the failure and its request id`; restored.
- Fast checks: `make phpstan` clean; `make typecheck` clean; `make
  docs-check` 25 of 25 Mermaid blocks parse; `tests/Infrastructure` 149
  tests OK; frontend suite 180 passed.
- The new files are marked intent-to-add (`git add -N`), so
  `tools/mutation.sh` sees them.
- Review fix 1, red first: with `onRequest` at priority 31 (below the
  router's 32) the 404 and 405 cases fail (no header: the router throws
  before the record has an id); back at 512 they pass. Source restored, no
  diff.
- Full run on the final working tree (4ce1045 plus the review fixes),
  `origin/main` fetched (merge base `c7e8e18`): `make test` → PHP 248
  tests, 586 assertions OK; frontend 180 passed (10 files). `make quality` →
  PHPStan clean; CRAP: all 111 methods below 10; mutation: 128 src lines
  changed, 34 mutants, 0 surviving, MSI 100%; `vue-tsc` clean; 25 of 25
  Mermaid blocks in 76 files parse.

## Deviations from Gate 3

- `RequestId::HEADER` is an untyped `public const` (Gate 3:
  `public const string`): `api/composer.json` requires `php >=8.2`, and
  PHPStan refuses typed class constants below 8.3. Raising the constraint is
  not this slice's change.
  *Resolved 2026-12-10* (owner follow-up): `php >=8.4`, and `HEADER` is a
  `public const string` (slice 4's log, *Owner follow-ups*).
- `RequestRecord::start()` has no `$startedAt` yet (slice 3).
- Extra tests and `RequestIdSubscriberTest`, listed under *Decisions*.
