# Slice 3: one booking reference format, and a test cache that forgets

Plan: `../04-slices.md`, slice 3; Gate 3 (`../03-program-design.md`):
*Files* (BookingRef, Itinerary, BookingLinkSource, IgnavBookingLinkSource,
BookingLinkController, SearchResultPresenter, `cache.yaml`), *Types &
signatures*, *Call stack* (the booking-link paragraph), *Test plan* (the
entries of this slice), *Docs* (glossary *booking reference*), *Least
confident decisions* 2. Gate 2 (`../02-architecture.md`): *Fit* ("Booking
reference format"), *Domain map*, *Data*, *Decisions* 4 and 7.

## Steps

- [x] `BookingRefTest` first (red: no class), then `BookingRef::tryFrom(mixed):
  ?self`, 32 lowercase hex with `\z` — 2026-12-09
- [x] Adapter and seam tests first (red: an upper-case or dashed `ignav_id`
  still came through): `IgnavFlightSourceTest`'s fixtures use a 32-hex id
  instead of `'test'`; the non-string and empty cases became the data
  provider of `test_an_ignav_id_that_is_not_a_booking_ref_gives_a_null_booking_ref`
  (plus upper case and a dashed UUID); `SearchControllerTest::test_a_ref_that_ignav_sends_in_another_format_gives_no_booking_ref`
  — 2026-12-09
- [x] `Itinerary::$bookingRef` is `?BookingRef`; the adapter's `bookingRef()`
  is `BookingRef::tryFrom($offer['ignav_id'] ?? null)`; the presenter writes
  `bookingRef?->value` (same JSON) — 2026-12-09
- [x] `BookingLinkSourceWiringTest` with a fixed ref and
  `test_the_test_cache_does_not_outlive_the_kernel` (red with the filesystem
  cache, see below); `BookingLinkSource::linkFor(BookingRef)`, the ignav
  source (cache key `ignav.booking.{value}` as before), the controller
  (`BookingRef::tryFrom()` instead of `REF_PATTERN`, still 400 without a
  call), the `FixedBookingLinkSource` double; `when@test` array cache in
  `cache.yaml` — 2026-12-09
- [x] Mutation testing found the ignav booking source's two warning lines
  untested (they are changed lines now): the unusable-answer test asserts one
  warning naming the ref, and that the logger stays optional.
  `CollectingLogger` moved from the bottom of `IgnavFlightSourceTest.php` to
  `tests/Double/` so both adapter tests use it — 2026-12-09
- [x] Docs: glossary row *booking reference* (the *booking link* row now
  points to it instead of naming `Itinerary::$bookingRef`); architecture's
  components (`Booking\BookingRef`, the array cache in tests) and the
  paragraph on the booking link — 2026-12-09

## Decisions

- `BookingRef::tryFrom()` is one expression: `is_string($raw) && 1 ===
  preg_match('/^[0-9a-f]{32}\z/', $raw)`. Its test has 33 characters both
  with an extra one in front and behind, so dropping `^` or `\z` is caught.
- Tests that need a `BookingRef` from a known string write
  `BookingRef::tryFrom(...) ?? self::fail('not a booking ref')` (a private
  `ref()` helper where used more than once): no extra factory in the domain
  for tests.
- `FixedBookingLinkSource::$calls` records each ref's `value`, so the
  controller test still asserts "the ref from the query string reaches the
  source unchanged" as a string.
- The seam test sends two offers to the real container: one with an upper-case
  `ignav_id` (no `bookingRef`, still listed) and one well-formed (its
  `bookingRef` comes through), so it pins both sides of the format.
- The wiring tests share `bootedSourceCounting()`: a fresh kernel, ignav as a
  counting mock. No `IGNAV_API_KEY` is needed: the booking source does not
  check the key itself.
- `docs/plans/way-of-working/baseline.md` (*Isolation* note on this test)
  is left as is: a dated measurement, as earlier slice logs treated it
  (`docs/history/glossary-architecture-test/slices/01-layer-rules.md`,
  decision 4).

## How it was proven

- Red first: `BookingRefTest` (no class); the adapter test's upper-case and
  dashed cases and the seam test (the old adapter passed any non-empty
  string through).
- The filesystem cache, by hand (`cache.adapter.filesystem` in the
  `when@test` block, then restored):
  - with an earlier run's cache, both wiring tests fail: "The second request
    must come from cache. Failed asserting that 0 is identical to 1" and "A
    new kernel must ask ignav again. Failed asserting that 0 is identical to
    2";
  - with an empty cache (`var/cache/test` and `var/share/test` removed;
    Symfony 7.4 keeps cache pools under `var/share`),
    `test_the_test_cache_does_not_outlive_the_kernel` alone fails: "1 is
    identical to 2".
  - With the array cache: green on two runs in a row.
- After switching the cache adapter back, one run failed on a stale test
  container; removing `var/cache/test` fixed it. Not a code issue.
- Mutation testing while building: first 6 surviving mutants, all on the
  booking source's warning lines (untested before this slice, changed lines
  now), then 1 (`?->` on the second warning), then 0.
- Full run on the final working tree, `origin/main` fetched (`b4757e6`):
  `make test` → PHP 217 tests, 535 assertions OK; frontend 83 passed.
  `make quality` → PHPStan clean; CRAP: all 101 methods below 10; mutation
  135 mutants, 0 surviving, MSI 100% (includes slices 1 and 2's lines);
  `vue-tsc` clean; 21 of 21 Mermaid blocks parse.

## Deviations from Gate 3

- Tests beyond the plan: the booking source's unusable-answer test now also
  checks its warning names the ref and that the logger is optional (to kill
  the mutants on its changed lines); `BookingRefTest` has two 33-character
  cases and a non-hex one.
- `CollectingLogger` moved to `tests/Double/` (a test-only refactor).
- The adapter test's two null-ref tests, for a non-string and an empty id,
  were folded into the data provider of the planned test; the missing-id
  test stays.

Review (2026-12-09, independent reviewer): approve, nothing serious.
Verified that every measured `ignav_id` is 32 lowercase hex (the search JSON
is unchanged), that `when@test` never reaches dev or prod, and that the new
cache test fails with a filesystem cache. Left for the pull request body
(outside Gate 3, which accepted the behaviour as least confident decision
2): an `ignav_id` in another format is dropped without a log line, so a
change of ignav's id format would remove every Book button silently; a
warning per route belongs with roadmap item 4 (debuggability).
