# Slice 2: every decision about what you see is a rule

Plan: `../04-slices.md`, slice 2; Gate 3 (`../03-program-design.md`):
*Files* (Segment, Itinerary, ServesAirportPair, NoSelfTransfer, RuleSet,
AllowedCarriers and the pattern-reading rules, the port docblock, the
handler, IgnavFlightSource, the presenter), *Adapter, after*, *Types &
signatures*, *Call stack*, *Test plan* (the entries of this slice), *Docs*
(glossary rows, architecture's components and main flow), *Least confident
decisions* 1, 4, 5, 7. Gate 2 (`../02-architecture.md`): *Fit*, *Flow*,
*Decisions* 1–3. Owner decision 1 (`../00-status.md`): the airline of a mixed
itinerary.

## Steps

- [x] Domain tests first (red: `Segment` had no airline, `Itinerary` no
  `airline()`/`pattern()`/`selfTransfer`, the rules did not exist):
  `ItineraryTest` (airline, pattern, message), new `ServesAirportPairTest`
  and `NoSelfTransferTest`, `RuleSetTest` (pairs, the two new first
  reasons) — 2026-12-09
- [x] `Segment::$airline`; `Itinerary` loses `carrier` and `pattern`, gains
  `selfTransfer`, `airline()`, `pattern()`, and its message says
  *itinerary*; `ConnectsRequestedRoute.php` renamed (`git mv`) to
  `ServesAirportPair.php` and generalised to several pairs;
  `NoSelfTransfer`; `RuleSet::standard(Direction, Route ...$pairs)` puts both
  first; `AllowedCarriers` reads `airline()`, the three pattern rules read
  `pattern()` — 2026-12-09
- [x] Port docblock: `list<Itinerary>`, translated only. Handler: `pairs()`
  replaces `route()`; the same list goes to the source and to
  `RuleSet::standard()`. Presenter: `airline()`, `pattern()` — 2026-12-09
- [x] `IgnavFlightSource`: translation only. Gone: `CARRIER_PRIORITY`,
  `carrierOf()`, `serves()`, `patternOf()`, the self-transfer `return null`.
  `legsOf()`/`legOf()` became `segmentsOf()`/`segmentOf()`; `segmentOf()`
  reads the airline itself; `toItinerary(array $offer, ?\DateTimeImmutable
  $observedAt)` sets `selfTransfer` from `requires_self_transfer` — 2026-12-09
- [x] Tests: every `Itinerary`/`Segment` construction (handler, controller,
  pricing, in-memory double); adapter test per Gate 3 (self-transfer kept and
  marked, another pair kept, each segment carries its own airline; pattern
  and mixed-legs tests moved to `ItineraryTest`); handler
  `test_the_same_pairs_are_searched_and_required`; three seam tests in
  `SearchControllerTest` through the real container — 2026-12-09
- [x] Docs: glossary rows *airport pair*, *rule*, *demo route*, *leg*,
  *itinerary*, *segment*, *self-transfer*, *airline*; architecture's
  *Components* (Itinerary, the rule list, "translation only") and *Main
  flow* (`pairs()`, `RuleSet::standard(direction, pairs)`, the paragraph on
  translation versus decisions); roadmap item 5 no longer lists
  `ConnectsRequestedRoute` (owner decision 3); the `sas-price-unknown` plan
  says `airline()` instead of `->carrier` — 2026-12-09

## Decisions

- `Itinerary::airline()`: `foreach ([Klm, Finnair])` → the first one any
  segment sells; else SAS, which with three airlines means every segment is
  SAS. Same result as the old `CARRIER_PRIORITY` (KL > AY > SK) for every
  combination, now with the owner's reason (SAS's own booking link) in the
  docblock instead of baggage.
- `Itinerary::pattern()`: Helsinki when HEL is the origin or the destination.
  For an itinerary that passes `ServesAirportPair` this is what the old
  adapter derived from the asked pair.
- `ServesAirportPair` keeps the variadic as given (`@var Route[]`, no
  `array_values`, which would be an equivalent mutant). Its reason lists the
  searched pairs: "AMS→ARN is not one of the searched airport pairs (AMS→HEL,
  AMS→TKU)."
- The adapter has a small `airline(mixed): ?Carrier`, the twin of
  `airport()`, so `segmentOf()` stays at cyclomatic complexity 8 with the
  airline check added (CRAP limit 10).
- Only a JSON `true` marks a self-transfer (`true === …`), as before only a
  `true` dropped one. A test pins `false`, `'true'` and `1`.
- Test helpers derive a segment's airline from its flight number
  (`Carrier::from(substr($nr, 0, 2))`: `AY842` is Finnair), so the ~40
  constructions stay short and cannot disagree with themselves.
- Seam tests share one helper, `searchAnsweredByIgnav()`: the real container,
  a non-empty `IGNAV_API_KEY` (restored in `finally`, as slice 1's test
  does), and a `MockHttpClient` that answers per destination. The mixed
  KLM+Finnair test asserts the whole option, so the JSON's fields, order and
  values are pinned, not only `carrier`.

## How it was proven

- Red first: the domain tests (classes, properties and methods missing).
- Hand mutations, each restored (one PHPUnit run each):
  - without `new NoSelfTransfer()` in `standard()`: fails
    `RuleSetTest::test_a_self_transfer_on_a_searched_pair_is_rejected` and the
    seam test `test_a_self_transfer_from_ignav_is_not_shown`;
  - without `new ServesAirportPair(...$pairs)`: fails
    `SearchFlightsHandlerTest::test_the_same_pairs_are_searched_and_required`,
    `RuleSetTest::test_another_airport_pair_is_the_first_reason` and the seam
    test `test_an_offer_for_another_airport_pair_from_ignav_is_not_shown`;
  - `airline()` returning the first segment's airline: fails three
    `ItineraryTest` tests and the seam test
    `test_a_mixed_klm_finnair_itinerary_is_shown_as_klm`.
- While building: `make mutation` 105 mutants, 0 surviving, MSI 100%;
  `make crap` all 99 methods below 10; `make phpstan` clean; `make
  docs-check` 21 of 21 Mermaid blocks parse.
- Full run on the final working tree, `origin/main` fetched (`b4757e6`):
  `make test` → PHP 200 tests, 486 assertions OK; frontend 83 passed.
  `make quality` → PHPStan clean, CRAP: all 99 methods below 10, mutation
  105 mutants, 0 surviving, MSI 100% (this includes slice 1's lines),
  `vue-tsc` clean, 21 of 21 Mermaid blocks parse.
- `NoSelfTransfer.php` and the two new test files are marked intent-to-add
  (`git add -N`); the rename is staged by `git mv`.

## Deviations from Gate 3

- **One behaviour edge, from Gate 2 decision 2.** `ServesAirportPair` checks
  an itinerary against every searched pair, not against the pair of the
  request whose answer held it. So an AMS→HEL itinerary inside ignav's answer
  to the AMS→TKU request is now kept (the old `serves()` dropped it), and could
  be listed twice if ignav also sent it for AMS→HEL. ignav answers per pair,
  so no measured answer does this. The handler's integration test
  (`test_real_adapter_gives_a_hel_to_ams_flight_the_helsinki_pattern`) used
  one mock answer for both requests; it now answers the TKU request with an
  empty list, so it tests the pattern and not this edge.
- Tests beyond the plan: `ItineraryTest::test_an_itinerary_is_not_a_self_transfer_unless_the_source_says_so`
  (decision 5's default), `ServesAirportPairTest::test_an_itinerary_from_another_airport_is_not_served`
  (the mirror of "to another airport"), `IgnavFlightSourceTest::test_a_self_transfer_flag_that_is_not_true_does_not_mark`.
- Docs beyond the plan's list for this slice: roadmap item 5 (owner decision
  3, Gate 3 *Docs*) and the `sas-price-unknown` plan, both of which named a
  removed property or class.
- The adapter test's helpers follow the glossary too: `leg()` →
  `segment()`, `twoLegOffer()` → `twoSegmentOffer()`.
- Left for slice 3, as planned: `BookingRef` (`Itinerary::$bookingRef` stays
  `?string`), the fixtures' `'test'` ignav id, the test cache.

## Review

Independent review (2026-12-09): approved, with minor findings.

Fixed (on top of 0ecc517):

- **No tripwire on `Itinerary::airline()`.** SAS is its last resort, which
  means "every segment is SAS" only while `Carrier` has exactly three
  cases. The old `carrierOf()` had a guard that PHPStan enforced. A test that
  lists the case values does not pass the gate: PHPStan knows
  `Carrier::cases()` exactly and reports the assertion as "always true"
  (`staticMethod.alreadyNarrowedType`). The tripwire is a behavioural one
  instead. `ItineraryTest`'s providers `airlines()` and the new
  `airlinesOtherThanSas()` iterate `Carrier::cases()`:
  - every airline must be its own airline when it sells every segment;
  - no airline mixed with SAS, in either position, may show as SAS.

  Proof: a temporary fourth case (`AirBaltic = 'BT'`) fails both tests for
  that data set, with no change to `airline()`. Restored afterwards.
- **`RuleSet::standard()` accepted zero pairs.** The old call
  `standard($direction)` still type-checked, and `ServesAirportPair` then
  rejected everything. The signatures are now
  `standard(Direction $direction, Route $firstPair, Route ...$morePairs)` and
  `ServesAirportPair::__construct(Route $firstPair, Route ...$morePairs)`
  (`@var non-empty-array<Route>`). The handler's `pairs()` returns
  `non-empty-list<Route>`. This deviates from Gate 3's signature
  `standard(Direction, Route ...$pairs)`. The decision under *Decisions* about
  keeping the variadic as given (`@var Route[]`) is superseded.

  Proof: a temporary probe that called `RuleSet::standard(Direction::NlToFi)`
  and `new ServesAirportPair()` passed PHPStan before the change. After it,
  PHPStan reports `arguments.count` for both. The probe was then deleted.
  The `[$firstPair, ...$morePairs]` line raised one mutant that survived
  (`SpreadOneItem`: only the first of the remaining pairs is kept). It is
  killed by
  `ServesAirportPairTest::test_every_given_pair_counts_not_only_the_first_two`:
  three pairs, the third served, and all three in the reason.
- Glossary *rule* row: `standard(direction, firstPair, ...morePairs)`.

Left, and why: the edge where one airport pair's itinerary shows up in
another pair's answer (see *Deviations*). It follows from Gate 2 decision 2,
and no measured ignav answer does it. It goes to the PR body for the owner.

Full run after the fixes, on the final working tree, with `origin/main`
fetched (`b4757e6`):
- `make test`: PHP 202 tests, 492 assertions OK; frontend 83 passed.
- `make quality`:
  - PHPStan: clean.
  - CRAP: all 99 methods below 10.
  - Mutation: 108 mutants, 0 surviving, MSI 100%.
  - `vue-tsc`: clean.
  - Mermaid: 21 of 21 blocks parse.
