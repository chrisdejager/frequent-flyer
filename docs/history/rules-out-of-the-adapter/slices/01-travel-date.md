# Slice 1: a date that does not exist is refused (walking skeleton)

Plan: `../04-slices.md`, slice 1; Gate 3 (`../03-program-design.md`):
*Types & signatures* (`TravelDate`, `InvalidTravelDate`,
`FlightPriceSource::search()`, `SearchFlightsQuery`), *Call stack* (the date
part), *Test plan* (`TravelDateTest`, the controller's 400-and-no-call test,
the adapter's `departure_date` test), *Docs* (glossary *travel date*,
architecture's 400). Gate 2 (`../02-architecture.md`), *Endpoints*: the two
400 messages.

## Steps

- [x] `TravelDateTest` first (red: the class did not exist), then
  `api/src/Domain/Flight/TravelDate.php` and `InvalidTravelDate.php` —
  2026-12-09
- [x] `SearchControllerTest`: the existing malformed-date test now also
  checks the message; new
  `test_a_date_that_does_not_exist_is_a_bad_request_and_costs_no_call`
  (red before the change: `2026-02-31` answered as a search for 3 March) —
  2026-12-09
- [x] `TravelDate` through every layer: `SearchController` parses it and maps
  `InvalidTravelDate` to 400 with its message; `SearchFlightsQuery::$date`;
  the `FlightPriceSource` port; `IgnavFlightSource` sends and logs
  `$date->value`; `tests/Double/InMemoryFlightPriceSource`. The handler
  passes `$query->date` on and did not change — 2026-12-09
- [x] Every test that built a search date with `\DateTimeImmutable` now uses
  `TravelDate::fromString()` (handler, in-memory double, adapter tests; the
  anonymous source in `SearchControllerTest`) — 2026-12-09
- [x] `IgnavFlightSourceTest::test_the_travel_date_is_sent_as_departure_date`
  (2028-02-29, not the fixtures' 2026-10-17) — 2026-12-09
- [x] Docs: `docs/glossary.md` row *travel date*; `docs/architecture.md`
  *Components* (`Flight\TravelDate`, `SearchController --> TravelDate`),
  *Main flow* (`TravelDate::fromString(date)`, the query carries it) and the
  two 400s — 2026-12-09

## Decisions

- `TravelDate::fromString()`: `^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})\z`,
  then `checkdate()`. `\z`, not `$`, so a trailing newline is malformed.
  Named groups instead of `$parts[1..3]`: with indexes, Infection's
  `DecrementInteger` turned `$parts[1]` into `$parts[0]`, and `(int)
  '2028-02-29'` is `2028` too, an equivalent mutant no test can kill. The
  names remove it and read better.
- Two more provider cases than Gate 3 lists: `2026-04-00` (day 0, does not
  exist) and `x2026-10-29` (leading text, malformed: kills a mutant that
  drops `^`).
- The 400-and-no-call test sets `IGNAV_API_KEY` to a non-empty value, as the
  rejected-key test does: with the test environment's empty key the adapter
  refuses before any request, so "zero calls" would pass without the fix.
- The existing malformed-date test was extended with the message rather than
  a new test added, so the unchanged message of Gate 2 is pinned.

## How it was proven

- Red first: `TravelDateTest` (class missing), the controller test (status
  200 instead of 400 for `2026-02-31`).
- Hand mutation: `'departure_date' => '2026-10-17'` in
  `IgnavFlightSource::request()` fails only
  `test_the_travel_date_is_sent_as_departure_date`; restored.
- Full run on the final working tree, `origin/main` fetched
  (`b4757e6`): `make test` → PHP 183 tests, 434 assertions OK; frontend 83
  passed. `make quality` → PHPStan clean, CRAP: all 98 methods below 10,
  mutation 20 mutants, 0 surviving, MSI 100%, `vue-tsc` clean, 21 of 21
  Mermaid blocks parse.
- The new files are marked intent-to-add (`git add -N`): `tools/mutation.sh`
  refuses untracked `src` files, as it should.

## Deviations from Gate 3

None. The port's `@return` docblock ("translated only", `list<Itinerary>`)
is left for slice 2, which moves the rules out of the adapter.

Review (2026-12-09, independent reviewer): approve, nothing serious. Verified
the edge cases of `fromString()` in the container and that the controller
test fails with the old `createFromFormat` regression. Fixed after review:
the glossary's *travel date* row no longer lists "departure date" under
*Avoid* (the UI uses it for a leg's date) and names the frontend's `date`.
