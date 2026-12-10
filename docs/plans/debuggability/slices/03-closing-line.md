# Slice 3: each search and booking-link fetch writes one closing line

Plan: `../04-slices.md`, slice 3; Gate 3 (`../03-program-design.md`):
*Files* (`RequestRecord`, `ClosingLineSubscriber`, `CountingHttpClient`,
`services.yaml`'s adapters, the controllers' route names and notes,
`IgnavFlightSource`'s dropped references, `scripts/smoke-test.sh`), *Types &
signatures* (`RequestRecord::start()`/`countFlightSourceCall()`/`note()`/
`closingContext()`, `ClosingLineSubscriber`, `CountingHttpClient`,
`IgnavFlightSource`'s `?RequestRecord`), *Call stack* (`onTerminate` →
`closingContext(route ?? path, status, input, microtime)`; the input is the
known query keys, cut to 64), *Test plan* (`RequestRecordTest`,
`CountingHttpClientTest`, the closing-line cases of `ClosingLineTest`, the
smoke check), *Least confident decisions* 2, 3, 5 and 6. Gate 2
(`../02-architecture.md`): *Data* (the closing line's fields, its levels),
decisions 2 (written at the HTTP edge, on `kernel.terminate`), 3 (one
`RequestRecord`) and 4 (calls counted by wrapping the HTTP client), *One-way
doors* (none). Gate 1 (`../01-product.md`): items 5 and 6, the carried-over
dropped booking reference, *Behaviour rules* (a closing line however the
request ends; nothing personal or secret).

## Steps

- [x] `RequestRecordTest` first (red: `start()` took one argument, no
  `closingContext()`), then `RequestRecord`: `start(RequestId, float
  $startedAt)` begins a fresh record, `countFlightSourceCall()`,
  `note(key, int|string)` (a later note of the same name replaces it),
  `closingContext()`: `useCase`, `status`, `durationMs` (rounded whole ms),
  `flightSourceCalls`, `input`, then the notes, which cannot replace a
  field; `reset()` forgets id, calls and notes — 2026-12-10
- [x] `CountingHttpClientTest` first (red: class missing), then
  `CountingHttpClient` (`DecoratorTrait`, `request()` counts once the inner
  client took the request; `withOptions()` keeps the record) — 2026-12-10
- [x] `ClosingLineTest` extended (red: 10 failures, no closing line), and
  `ClosingLineSubscriberTest`; then `ClosingLineSubscriber` (`kernel.terminate`,
  `/api/` only, a started record only; route name or path; notice below 500,
  warning from 500); `RequestIdSubscriber::onRequest` starts the record with
  `microtime(true)`; route names `search` and `booking-link`;
  `SearchController` notes `options`, `BookingLinkController` notes `link`
  (`direct`/`none`); `IgnavFlightSource` gets `?RequestRecord` and notes
  `bookingRefsDropped` when > 0; `services.yaml`: `CountingHttpClient`
  (`$inner: '@http_client'`) as both adapters' `$http`, `$record` for
  `IgnavFlightSource` — 2026-12-10
- [x] `IgnavFlightSourceTest`: `test_ids_that_are_not_booking_refs_are_noted_for_the_closing_line`
  (a second route that is unreadable, has no itineraries collection, or an
  offer without an id adds none), for three surviving mutants on `read()`'s
  early returns — 2026-12-10
- [x] `scripts/smoke-test.sh`: a search through nginx with an
  `X-Request-Id`; a JSON line of `logs php` with that id and
  `context.useCase` `search` (`logged_as_json` takes an optional use case;
  `expect_logged` waits up to 5 s, as slice 2's check did) — 2026-12-10
- [x] Docs: `docs/debugging.md`, *The closing line* (an example search and
  booking-link line, each field, the notes) and *Monthly credit use* (`jq`
  sums of `flightSourceCalls`, total and per use case; a deploy makes it a
  lower bound), the closing line in *What is in it today*, *Reproduce
  locally*; `docs/architecture.md`, *Components* (`ClosingLineSubscriber`,
  `CountingHttpClient`, `RequestRecord`'s new content, the notes' arrows,
  the adapters reach ignav through the counting client; three kinds of code
  log) and *Main flow* (the record started, calls counted, notes, the
  closing line on `kernel.terminate`; the closing line under *Errors*) —
  2026-12-10

- [x] Review fixes (review of 02905a6: approve, minor findings) —
  2026-12-10
  1. `bookingRefsDropped` counts every offer ignav sent, shown or not:
     `docs/debugging.md` and the comment in `IgnavFlightSource::search()`
     no longer say the dropped offers "are shown without a Book button";
     any that become options have none.
  2. Counting caveat, docs only: a call is counted once the HTTP client
     accepts it, so a DNS, connect or TLS failure that never reached ignav is
     counted too, and whether ignav bills a rejected 4xx call is not
     measured; during an outage the count errs on the high side
     (`debugging.md`, *The closing line* and *Monthly credit use*;
     `CountingHttpClient`'s docblock; `architecture.md`). The test message in
     `test_a_failed_search_writes_a_warning_closing_line` now says "is
     counted as a credit".
  3. **An unmatched path is cut to 64 characters** in `useCase`, like the
     input: a 5000-character path made a line past PHP-FPM's 8192 bytes,
     cut into invalid JSON. Red first:
     `test_a_long_path_no_route_matched_is_cut_like_the_input` (5000 × `é`,
     so characters, not bytes) failed with the whole path; then
     `useCaseOf()` takes `mb_substr(path, 0, MAX_LENGTH)`
     (`MAX_INPUT_LENGTH` renamed `MAX_LENGTH`).
  4. Glossary words in `debugging.md`: *airport pair*, not *route*, for one
     origin–destination (one call per airport pair; a warning names the
     airport pair), also in two older lines of slice 2. *Route* stays where
     it means Symfony's route (`useCase` is the route's name).
  - The full run found one surviving mutant, `mb_substr` → `substr` on the
    input (the input test used ASCII digits). `test_a_refused_search_…` now
    sends a date of 100 × `é` and expects 64 of them; with `substr` it
    fails, restored it passes.

## Decisions

- **Input per use case, every key present.** The subscriber knows the keys
  each route reads (`search`: `date`, `direction`, `traveller`;
  `booking-link`: `ref`) and logs each, `''` when missing or not a string
  (`?ref[]=…`). So a search's line always has the same three keys, and an
  unknown key a client sends never reaches the log. A path no route matched
  has no use case and so no input: `"input":[]` (the formatter writes an
  empty PHP array as a JSON list; `debugging.md` says so).
- **The dropped references count over all offers ignav sent**, not only
  those that became itineraries or passed the rules: the question it answers
  is "did ignav change its id format?" An `ignav_id` that is absent (or
  `null`) is not counted; any other value that is not 32 lowercase hex is,
  as `bookingRef()` drops it. `read()` returns the route's itineraries with
  its count, summed over the routes in `search()`, and noted once, before a
  rejected route's exception is thrown.
- **A call is counted once the inner client took it**: a request the client
  refuses at once never left the app (`test_a_request_the_inner_client_refuses_is_not_counted`).
- **The closing line needs a started record.** `onTerminate` skips a request
  without an id, as `RequestIdSubscriber::onResponse` does: no start time
  means no true duration. No request in the kernel reaches that branch, so
  `ClosingLineSubscriberTest` covers it and pins the event map (the
  container reads `getSubscribedEvents()` when it compiles). Priority 0 on
  `kernel.terminate`: nothing else of ours runs there.
- **`start()` begins a fresh record** (it calls `reset()`), and `reset()`
  leaves the start time: only a new `start()` makes a closing line again, so
  its value after a reset is never read (it was an equivalent mutant).
- **The cached booking link is tested with a filled cache**, not with two
  requests: the kernel resets `cache.app` (an array cache under `when@test`)
  between requests, measured — with `disableReboot()` the second request
  called ignav again. The test saves the item as an earlier click leaves it,
  then checks the request made 0 calls and noted `link: direct`.
- **The uncaught-exception case** (a `FlightPriceSource` that throws a
  `LogicException`) is in `ClosingLineTest`: a 500 still writes one closing
  line, at `warning`. It is also the boundary for `>= 500`.
- **The smoke check is a search with the smoke env's empty key**: Gate 3
  holds as written. The search answers 503 without calling ignav, and its
  closing line (`"useCase":"search"`, `warning`) is in `logs php`.
- Tests beyond Gate 3's list, each to close a seam or kill a mutant:
  `test_a_note_with_the_name_of_a_field_does_not_replace_the_field`,
  `test_a_new_start_begins_a_new_record`, `test_a_request_the_inner_client_refuses_is_not_counted`,
  in `ClosingLineTest` the booking-link data provider (`direct`, `none`, a
  502 without a note), `test_a_cached_booking_link_costs_no_call`,
  `test_an_uncaught_exception_still_writes_a_warning_closing_line`,
  `test_a_path_no_route_matched_is_logged_as_its_use_case`,
  `test_a_request_outside_api_writes_no_closing_line`;
  `ClosingLineSubscriberTest`; the `IgnavFlightSourceTest` case above.
  `closingLineIn()` checks every closing line's message against its context
  (`"{useCase} ended: {status} in {durationMs} ms"`).
- `test_the_adapters_warning_carries_the_same_request_id` now picks the
  `warning` lines: the request's closing line (a 200, `notice`) carries the
  id too.

## How it was proven

- Red first: `RequestRecordTest` and the callers of `start()` (one argument),
  `CountingHttpClientTest` (class missing), `ClosingLineTest` (10 failures:
  no closing line), `ClosingLineSubscriberTest` (class missing).
- Infection on this slice's lines (`--git-diff-lines
  --git-diff-base=1d27005`, fresh coverage; new files intent-to-add):
  first the three new files, 38 mutants, 2 survived (`* 1000` → `* 1001`,
  killed by a 2.5 s case; the start time in `reset()`, removed as
  unobservable); then all of the slice, 73 mutants, 3 survived (the dropped
  count on `read()`'s early returns, killed by the new
  `IgnavFlightSourceTest` case); last run 73 mutants, 73 killed, MSI 100%.
- Hand mutations, each restored (no diff left): without
  `$http: CountingHttpClient` on `IgnavBookingLinkSource`, the three
  booking-link cases of `ClosingLineTest` fail (0 calls counted). With the
  subscriber's path check on `/apix/`, the cloud smoke run fails exactly
  "the search's closing line (…) in logs php"; restored, rebuilt, it passes.
- Smoke, through the cloud stand-in (php from the real Dockerfile, the real
  `scripts/smoke-test.sh`): all checks pass, including the new search
  check.
- The `jq` lines of *Monthly credit use* run against `var/log/test.log` with
  a plain-text line and a bare `42` mixed in (the `objects` filter is there
  because a bare JSON value broke the first version).
- Fast checks: `make phpstan` clean; `make docs-check` 26 of 26 Mermaid
  blocks parse; `tests/Infrastructure` + `tests/Support` 199 tests OK; `make
  crap` all 128 methods below 10.
- Full run on the final working tree (496988e plus the review fixes),
  `origin/main` fetched (merge base `c7e8e18`): `make test` → PHP 294
  tests, 813 assertions OK; frontend 180 passed (10 files). `make quality` →
  PHPStan clean; CRAP: all 128 methods below 10; mutation: 509 src lines
  changed, 180 mutants, 0 surviving, MSI 100%; `vue-tsc` clean; 26 of 26
  Mermaid blocks in 79 files parse. Smoke (cloud stand-in, real
  `scripts/smoke-test.sh`): all 12 checks passed, including the search's
  closing line in `logs php`.

## Deviations from Gate 3

- `closingContext()` returns `array<string, int|string|array<string,
  string>>`, not Gate 3's unsealed shape `array{useCase: string, …,
  ...<string, int|string>}`: PHPStan 2.3.7 reads the `+ $this->notes` result
  as a plain array and refuses the shape, and calls `assertSame()` on it
  "always false". The keys and their order are the same; the tests read them
  with `?? null` and assert the type.
- `CountingHttpClient` keeps `$inner` in the trait's `$client` property
  (`DecoratorTrait`, so `withOptions()` clones the decorator); the class is
  `final`, not `readonly`, as Gate 3 has it.
- `ClosingLineSubscriberTest` and the extra tests above (Gate 3's list has
  no subscriber test).
- `reset()` leaves the start time (see *Decisions*).

## Owner follow-up (2026-12-10)

- **`bookingRefsDropped` counts every offer that yields no booking
  reference**, not only those whose `ignav_id` is there but malformed (Gate 3
  and this slice). The owner's answer to open question 2 in `00-status.md`:
  if ignav renamed or dropped the field, every option would lose its Book
  button while the closing line said nothing. Now a missing `ignav_id`, one
  that is not a string or in another format, and an offer that is not an
  object all count; the name and "only when > 0" stay, so the `jq` examples
  in `docs/debugging.md` keep working. Red first:
  `IgnavFlightSourceTest::test_offers_without_a_booking_ref_are_noted_for_the_closing_line`
  (5 cases; it and `test_offers_without_a_booking_ref_are_summed_over_the_routes`
  replace `test_ids_that_are_not_booking_refs_are_noted_for_the_closing_line`,
  whose "an offer without an id adds none" case now counts),
  `test_offers_that_all_carry_a_booking_ref_add_no_note`, and
  `ClosingLineTest::test_a_dropped_booking_reference_is_counted` through the
  real container (3, the missing id included). Then
  `IgnavFlightSource::droppedRefs()`, its docblock and the comment in
  `search()`; `docs/debugging.md`, *The closing line*. The full run is in
  slice 4's log, *Owner follow-ups*.
