# Program Design: rules out of the adapter

Product: [`01-product.md`](01-product.md); architecture:
[`02-architecture.md`](02-architecture.md). Paths below are relative to the
repo root.

## Files

| File | Change | Why there |
|---|---|---|
| `api/src/Domain/Flight/TravelDate.php` | new | the travel date, parsed once (M7) |
| `api/src/Domain/Flight/InvalidTravelDate.php` | new | its two failures, each with the user's message |
| `api/src/Domain/Booking/BookingRef.php` | new | one format for the flight source's reference |
| `api/src/Domain/Flight/Segment.php` | + `Carrier $airline` | each segment's airline is a fact from the source |
| `api/src/Domain/Flight/Itinerary.php` | − `carrier`, − `pattern`; + `selfTransfer`; `bookingRef` is `?BookingRef`; + `airline()`, `pattern()`; message says *itinerary* | facts in, decisions derived (decision 3) |
| `api/src/Domain/Rules/ServesAirportPair.php` | renamed from `ConnectsRequestedRoute.php`, takes several pairs | decision 2 |
| `api/src/Domain/Rules/NoSelfTransfer.php` | new | self-transfer exclusion as a rule |
| `api/src/Domain/Rules/RuleSet.php` | `standard(Direction, Route ...$pairs)` adds both rules first | one list of rules |
| `api/src/Domain/Rules/AllowedCarriers.php` | reads `airline()` | `carrier` is gone |
| `api/src/Domain/Rules/RequiredStopCount.php`, `AllowedConnectionAirports.php`, `HelsinkiTimeWindow.php` | read `pattern()` | `pattern` is gone |
| `api/src/Domain/Port/FlightPriceSource.php` | `search(list<Route>, TravelDate)`; docblock: translated only | port speaks domain types |
| `api/src/Domain/Port/BookingLinkSource.php` | `linkFor(BookingRef)` | idem |
| `api/src/Application/SearchFlights/SearchFlightsQuery.php` | `TravelDate $date` | idem |
| `api/src/Application/SearchFlights/SearchFlightsHandler.php` | builds the pairs once, gives them to the source and to `RuleSet::standard()` | one list of pairs |
| `api/src/Infrastructure/Source/IgnavFlightSource.php` | translation only (see *Adapter*) | Gate 2 table |
| `api/src/Infrastructure/Source/IgnavBookingLinkSource.php` | `linkFor(BookingRef)` | port change |
| `api/src/Infrastructure/Http/SearchController.php` | parses `TravelDate`, maps `InvalidTravelDate` to 400 | parse at the edge |
| `api/src/Infrastructure/Http/BookingLinkController.php` | `BookingRef::tryFrom()` instead of `REF_PATTERN` | one format |
| `api/src/Infrastructure/Http/SearchResultPresenter.php` | `airline()`, `pattern()`, `bookingRef?->value` | same JSON |
| `api/config/packages/cache.yaml` | `when@test`: `cache.app` is `cache.adapter.array` | decision 7 of Gate 2 |
| `api/tests/Double/InMemoryFlightPriceSource.php` | `TravelDate` | port change |
| `web/src/parseAnswer.ts` | new: `unknown` → the app's types | M10, decision 6 of Gate 2 |
| `web/src/api.ts` | every body goes through `parseAnswer.ts` | idem |
| `docs/architecture.md`, `docs/glossary.md`, `docs/roadmap.md` | see *Docs* | living docs |

### Adapter, after

`IgnavFlightSource` keeps `search()`, `request()`, `read()`, `decode()`,
`offersIn()`, `priceOf()`, `cents()`, `utcTime()`, `airport()`,
`flightNumber()`, `observedAt()` and the logging. It loses
`CARRIER_PRIORITY`, `carrierOf()`, `serves()`, `patternOf()` and the
self-transfer `return null`. `legsOf()`/`legOf()`/`segmentOf()` become
`segmentsOf()`/`segmentOf()` (glossary: a segment, not a leg). The
"N offer(s) skipped" warning now counts only offers it cannot translate.

```mermaid
flowchart LR
    SC["SearchController"] -->|TravelDate::fromString| TD["TravelDate"]
    BC["BookingLinkController"] -->|BookingRef::tryFrom| BR["BookingRef"]
    H["SearchFlightsHandler"] --> RS["RuleSet::standard(direction, pairs)"]
    RS --> SAP["ServesAirportPair"] & NST["NoSelfTransfer"] & Old["AllowedCarriers · AllowedConnectionAirports ·<br/>RequiredStopCount · MaxConnectionDuration · HelsinkiTimeWindow"]
    SAP & NST & Old --> I["Itinerary: airline(), pattern(), selfTransfer"]
    IF["IgnavFlightSource"] -->|builds| I
    IF -->|BookingRef::tryFrom| BR
    Web["web/src/api.ts"] --> PA["parseAnswer.ts"]
```

## Types & signatures

```php
// api/src/Domain/Flight/TravelDate.php
/** A day someone travels, as YYYY-MM-DD; always a date that exists. */
final readonly class TravelDate
{
    private function __construct(public string $value); // "2026-10-29"

    /** @throws InvalidTravelDate malformed, or a day that does not exist */
    public static function fromString(string $raw): self;
}

// api/src/Domain/Flight/InvalidTravelDate.php
final class InvalidTravelDate extends \InvalidArgumentException
{
    public static function malformed(): self;     // "Provide a valid date as YYYY-MM-DD."
    public static function doesNotExist(): self;  // "That date does not exist. Pick a date as YYYY-MM-DD."
}

// api/src/Domain/Booking/BookingRef.php
/** The flight source's reference to one itinerary: 32 lowercase hex (ignav_id, measured). */
final readonly class BookingRef
{
    private function __construct(public string $value);

    /** null for anything else: a non-string, another length, upper case, a trailing newline */
    public static function tryFrom(mixed $raw): ?self;
}

// api/src/Domain/Flight/Segment.php
final readonly class Segment
{
    public function __construct(
        public Airport $from,
        public Airport $to,
        public \DateTimeImmutable $departAt,
        public \DateTimeImmutable $arriveAt,
        public string $flightNumber,
        public Carrier $airline,           // new: the airline that sells this segment
    );
}

// api/src/Domain/Flight/Itinerary.php
final readonly class Itinerary
{
    /** @param list<Segment> $segments one or two */
    public function __construct(
        public array $segments,
        public Money $basePrice,
        public ?BookingRef $bookingRef = null,
        public ?\DateTimeImmutable $observedAt = null,
        public bool $selfTransfer = false,  // new: separate tickets per segment
    );

    /** SAS only when every segment is SAS (its own booking link needs SAS flight numbers); else KLM before Finnair. */
    public function airline(): Carrier;

    /** Helsinki when HEL is the origin or the destination, else ThroughTicket. */
    public function pattern(): RoutePattern;

    // unchanged: origin(), destination(), departAt(), arriveAt(),
    // stopCount(), connectionMinutes(), connectsVia()
}

// api/src/Domain/Rules/ServesAirportPair.php
final readonly class ServesAirportPair implements ItineraryRule
{
    public function __construct(Route ...$pairs);
    public function isSatisfiedBy(Itinerary $itinerary): bool; // origin and destination equal one pair
    public function reasonFor(Itinerary $itinerary): string;   // "AMS→ARN is not one of the searched airport pairs (AMS→HEL, AMS→TKU)."
}

// api/src/Domain/Rules/NoSelfTransfer.php
final readonly class NoSelfTransfer implements ItineraryRule
{
    public function isSatisfiedBy(Itinerary $itinerary): bool; // !selfTransfer
    public function reasonFor(Itinerary $itinerary): string;   // "Self-transfer: separate tickets, bags are not checked through."
}

// api/src/Domain/Rules/RuleSet.php
public static function standard(Direction $direction, Route ...$pairs): self;
// order: ServesAirportPair, NoSelfTransfer, AllowedCarriers, AllowedConnectionAirports,
//        RequiredStopCount, MaxConnectionDuration(120), HelsinkiTimeWindow

// api/src/Domain/Port/FlightPriceSource.php
/** @param list<Route> $routes @return list<Itinerary> translated only; rules are applied later */
public function search(array $routes, TravelDate $date): array;

// api/src/Domain/Port/BookingLinkSource.php
public function linkFor(BookingRef $bookingRef): BookingLink;

// api/src/Application/SearchFlights/SearchFlightsQuery.php
public function __construct(public TravelDate $date, public Direction $direction, public string $travellerId);

// api/src/Application/SearchFlights/SearchFlightsHandler.php
/** @return list<Route> the airport pairs of the demo route in the query's direction */
private function pairs(Direction $direction): array; // replaces route()

// api/src/Infrastructure/Source/IgnavFlightSource.php (private, changed)
/** @return non-empty-list<Segment>|null null: none, more than two, or one cannot be translated */
private static function segmentsOf(array $offer): ?array;
private static function segmentOf(array $raw): ?Segment; // reads the airline itself
private function toItinerary(array $offer, ?\DateTimeImmutable $observedAt): ?Itinerary;
```

```yaml
# api/config/packages/cache.yaml, added
when@test:
    framework:
        cache:
            app: cache.adapter.array
```

```ts
// web/src/parseAnswer.ts
/** The message the app shows for an answer it cannot read (Gate 1). */
export const NOT_UNDERSTOOD: string
// = 'The server sent an answer this app does not understand. Try again later.'

/** Throws Error(NOT_UNDERSTOOD) unless every field the app uses has the right type. */
export function parseSearchResult(body: unknown): SearchResult
export function parseBookingLinkResult(body: unknown): BookingLinkResult

/** The `error` string of an error body; null when there is none. */
export function errorMessageIn(body: unknown): string | null
```

`api.ts` keeps `search()` and `fetchBookingLink()` with the same signatures;
a body that is not JSON also throws `NOT_UNDERSTOOD`. `App.vue` and
`bookingPage.ts` already show a thrown error's message, so they do not
change.

## Call stack

```mermaid
sequenceDiagram
    participant SC as SearchController
    participant TD as TravelDate
    participant H as SearchFlightsHandler
    participant F as IgnavFlightSource
    participant RS as RuleSet
    participant I as Itinerary

    SC->>TD: fromString(query date)
    TD-->>SC: TravelDate, or InvalidTravelDate → 400 with its message
    SC->>H: SearchFlightsQuery(TravelDate, direction, traveller)
    H->>H: pairs(direction) = [AMS→HEL, AMS→TKU] or reversed
    H->>F: search(pairs, date)
    F->>F: per offer: segmentsOf, priceOf, BookingRef::tryFrom,<br/>requires_self_transfer → selfTransfer
    F-->>H: list of Itinerary (translated only)
    H->>RS: standard(direction, ...pairs)->filter(itineraries)
    RS->>I: origin(), destination(), selfTransfer, airline(), pattern(), …
    RS-->>H: itineraries that pass every rule
    H-->>SC: SearchResult
```

The booking link: `BookingLinkController` → `BookingRef::tryFrom($ref)`
(null → 400, no call) → `BookingLinkSource::linkFor(BookingRef)` →
cache key `ignav.booking.{value}` as today.

In the frontend: `search()` → `fetch` → not ok: `errorMessageIn(body)` or
the status fallback → ok: `parseSearchResult(body)`; the same for
`fetchBookingLink()` with `parseBookingLinkResult()`.

## Test plan

Backend (PHPUnit); tests that move from the adapter test are marked *moved*.

- `tests/Domain/Flight/TravelDateTest.php` (new)
  - `test_a_real_date_keeps_its_value`: `2026-10-29` → value `2026-10-29`.
  - `test_29_february_exists_in_a_leap_year`: `2028-02-29` accepted.
  - `test_a_day_that_does_not_exist_is_refused` (data provider: `2026-02-31`,
    `2027-02-29`, `2026-13-01`, `2026-00-10`, `2026-04-31`): `doesNotExist` message.
  - `test_a_malformed_date_is_refused` (provider: `''`, `29-10-2026`,
    `2026-10-29\n`, `2026-1-9`, `2026-10-29T00:00`, `tomorrow`): `malformed` message.
- `tests/Domain/Booking/BookingRefTest.php` (new)
  - `test_32_lowercase_hex_is_a_ref`.
  - `test_anything_else_is_not_a_ref` (provider: `''`, 31 and 33 chars,
    upper case, trailing newline, `['x']`, `null`, `123`).
- `tests/Domain/Flight/ItineraryTest.php`
  - `test_the_airline_of_a_one_airline_itinerary_is_that_airline` (AY, SK, KL).
  - `test_klm_is_shown_when_it_sells_either_segment` (*moved*: first and last).
  - `test_finnair_is_shown_over_sas` (*moved*).
  - `test_sas_is_shown_only_when_it_sells_every_segment`.
  - `test_a_helsinki_endpoint_has_the_helsinki_pattern` (*moved*; origin and destination).
  - `test_an_itinerary_without_a_helsinki_endpoint_is_a_through_ticket` (*moved*; includes AMS→HEL→TKU).
  - `test_an_itinerary_without_segments_is_rejected`: message says *itinerary*.
- `tests/Domain/Rules/ServesAirportPairTest.php` (new)
  - `test_an_itinerary_between_a_searched_pair_is_served`, for either pair.
  - `test_an_itinerary_to_another_airport_is_not_served` (*moved*: AMS→ARN on an AMS→TKU search), with its reason.
  - `test_the_reverse_of_a_pair_is_not_served`.
- `tests/Domain/Rules/NoSelfTransferTest.php` (new)
  - `test_a_self_transfer_is_rejected_with_its_reason` (*moved*).
  - `test_a_through_ticket_is_accepted` (*moved*).
- `tests/Domain/Rules/RuleSetTest.php`
  - existing tests, built with the new `Itinerary`/`Segment` and pairs.
  - `test_another_airport_pair_is_the_first_reason`: an AMS→ARN self-transfer gets the airport-pair reason.
  - `test_a_self_transfer_on_a_searched_pair_is_rejected`.
- `tests/Application/SearchFlights/SearchFlightsHandlerTest.php`
  - existing tests, with `TravelDate`.
  - `test_the_same_pairs_are_searched_and_required`: an AMS→ARN itinerary handed out for AMS→TKU is not in the result.
- `tests/Infrastructure/Source/IgnavFlightSourceTest.php`
  - `test_a_self_transfer_offer_is_kept_and_marked` (replaces *rejected*).
  - `test_an_offer_without_the_self_transfer_flag_is_not_marked`.
  - `test_an_offer_for_another_airport_pair_is_kept` (replaces *rejected*).
  - `test_each_segment_carries_its_own_airline` (replaces the three `mixed_legs_pick_*`).
  - `test_an_ignav_id_that_is_not_a_booking_ref_gives_a_null_booking_ref`; fixtures' `'test'` id becomes a 32-hex one.
  - `test_the_travel_date_is_sent_as_departure_date`.
  - pattern tests removed (*moved* to `ItineraryTest`); every other test unchanged.
- `tests/Infrastructure/Http/SearchControllerTest.php` (real container, `MockHttpClient` for ignav)
  - `test_a_date_that_does_not_exist_is_a_bad_request_and_costs_no_call`: `2026-02-31` → 400 with the message; zero ignav requests.
  - `test_a_self_transfer_from_ignav_is_not_shown`: seam test, adapter + rules.
  - `test_an_offer_for_another_airport_pair_from_ignav_is_not_shown`: seam test.
  - `test_a_mixed_klm_finnair_itinerary_is_shown_as_klm`: seam test; the JSON's `carrier`.
  - `test_a_ref_that_ignav_sends_in_another_format_gives_no_booking_ref`: JSON `bookingRef` null.
- `tests/Infrastructure/Http/BookingLinkControllerTest.php`: unchanged cases, now through `BookingRef`.
- `tests/Infrastructure/Source/BookingLinkSourceWiringTest.php`
  - the caching test uses a fixed ref.
  - `test_the_test_cache_does_not_outlive_the_kernel`: same ref, kernel rebooted → ignav is asked again (fails with the filesystem cache).

Frontend (Vitest):

- `web/src/__tests__/parseAnswer.spec.ts` (new)
  - `parses a real search answer` (the fixture in `fixtures.ts`).
  - `refuses a search answer with a missing or wrongly typed field` (table: each
    field of `Option` and `SearchResult`, `pattern: 'other'`, `stops: 1.5`,
    `departAt: 'soon'`, `options: {}`).
  - `accepts null where the app allows it` (`via`, `connectionMinutes`, `bookingRef`, `observedAt`).
  - `parses both booking-link answers` and `refuses an unknown status` / `found without a url`.
  - `finds the error message in an error body` and `returns null without one`.
- `web/src/__tests__/api.spec.ts`
  - `a 200 with an answer the app cannot read throws the not-understood message`.
  - `a 200 that is not JSON throws the not-understood message`.
  - existing: the server's error message is thrown.

Proof of the gates: `make test`, `make quality` (mutation of the changed
`src` lines at MSI 100), `make docs-check`.

## Docs

- `docs/architecture.md`: *Components* (new rules and value objects),
  *Main flow* (the rule list, `TravelDate`, the frontend parse), the 400 for a
  date that does not exist.
- `docs/glossary.md`: *leg*, *segment* and *itinerary* rows — *Code follows*
  done; *airline* — `Segment::$airline`, `Itinerary::airline()`;
  *self-transfer* — `Itinerary::$selfTransfer`, `NoSelfTransfer`;
  *airport pair* — `ServesAirportPair`; *rule* — the new rule list; new rows
  *travel date* (`TravelDate`) and *booking reference* (`BookingRef`).
- `docs/roadmap.md`: item 3 done; item 5 no longer lists
  `ConnectsRequestedRoute`.

## Least confident decisions

1. **`Itinerary` loses its `carrier` and `pattern` arguments.** About 40
   test constructions change. Alternative: keep them as optional overrides —
   rejected, two sources of truth again.
2. **`BookingRef` holds ignav's format in the domain** (Gate 2, decision 4).
   The adapter now drops a non-hex `ignav_id` to "no Book button"; every
   measured id is 32 lowercase hex.
3. **`TravelDate` holds the string, not a `\DateTimeImmutable`.** Every user
   only formats it as `Y-m-d`; a string avoids a time zone question.
   Change: a private `\DateTimeImmutable` and a `format()` method.
4. **`Segment::$airline` is a `Carrier`.** The glossary's word for the
   property, the enum's name for the type until phase 2.
5. **`selfTransfer` defaults to `false`.** Keeps test constructions short;
   the adapter always passes it.
6. **The frontend checks dates with `Date.parse`**: a string it cannot parse
   is not understood. Stricter ISO checking is possible but not needed by any
   use.
7. **`AllowedCarriers` checks `airline()`, not every segment.** Same
   behaviour as today; per-segment checking is a phase 1 question.
