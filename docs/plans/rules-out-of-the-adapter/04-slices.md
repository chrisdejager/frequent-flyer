# Slices: rules out of the adapter

Build order. Every slice ends in a working, testable state: `make test` and
`make quality` green, and the app searches the demo route as before.
Plans: [`01-product.md`](01-product.md), [`02-architecture.md`](02-architecture.md),
[`03-program-design.md`](03-program-design.md).

### 1. A date that does not exist is refused (walking skeleton)
`/api/search?date=2026-02-31` answers 400 "That date does not exist. Pick a
date as YYYY-MM-DD." and spends no ignav call (M7). `TravelDate` and
`InvalidTravelDate` go through every layer: controller, query, handler, the
`FlightPriceSource` port, `IgnavFlightSource`, the in-memory double.
Tests: `TravelDateTest`, the controller's 400-and-no-call test, the adapter's
`departure_date` test. Docs: glossary *travel date*, architecture's 400.
- Depends on: none

### 2. Every decision about what you see is a rule
Self-transfers, offers for another airport pair and the airline of a mixed
itinerary are decided in the domain; the adapter only translates (M3, items
1, 4, 5, 6 and the renames of item 9). `Segment::$airline`,
`Itinerary::airline()`, `pattern()`, `selfTransfer`, `ServesAirportPair`
(from `ConnectsRequestedRoute`), `NoSelfTransfer`, `RuleSet::standard(direction,
...pairs)`, the handler's `pairs()`, the presenter. The search answer is the
same JSON as before. Tests: the domain tests, the adapter's changed tests and
the three seam tests through the real container. Docs: glossary rows
(*leg*, *segment*, *itinerary*, *airline*, *self-transfer*, *airport pair*,
*rule*), architecture's components and main flow.
- Depends on: 1 (both change the port, the handler and the adapter)

### 3. One booking reference format, and a test cache that forgets
A reference ignav sends in another format gives no Book button; the
controller and the adapter check the same format (item 7). Tests no longer
see an earlier run's booking links (item 8). `BookingRef`, `?BookingRef` in
`Itinerary`, `BookingLinkSource::linkFor(BookingRef)`, both controllers, the
presenter; `cache.app` as an array cache under `when@test`. Tests:
`BookingRefTest`, the adapter's and the controller's ref tests, the seam test
for a ref in another format, the wiring test with a fixed ref and a kernel
reboot. Docs: glossary *booking reference*.
- Depends on: 2 (both change `Itinerary`, the adapter and the presenter)

### 4. The app checks every answer
An answer from the server the app cannot read shows "The server sent an
answer this app does not understand. Try again later." instead of a broken
screen (M10). `web/src/parseAnswer.ts`, `api.ts`. Tests: `parseAnswer.spec.ts`,
the new `api.spec.ts` cases. Docs: architecture's components.
- Depends on: none (web only; independent of 1–3, built after 2 has set the
  structure)

Closing, after the last slice: `docs/roadmap.md` item 3 done and item 5
without `ConnectsRequestedRoute`; the success metric counted (9 → 0) in
`00-status.md`; one pull request to `main`.
