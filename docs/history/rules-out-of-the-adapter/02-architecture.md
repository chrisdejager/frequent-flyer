# Architecture: rules out of the adapter

Roadmap phase 0, item 3; product in [`01-product.md`](01-product.md). Read
against the code on `main` at b4757e6 and
[`docs/architecture.md`](../../architecture.md).

## Fit

No new component, endpoint or dependency. The change moves decisions inward:
the ignav adapter keeps only *translation* (can ignav's offer be expressed in
domain types at all?), and every *decision* (do we show it, which airline,
which shape) moves to `Domain`. Input from outside is parsed once at each
edge into a value object: the date and the booking reference in the
controllers and the adapter, the server's answer in `web/src/api.ts`.

```mermaid
flowchart LR
    subgraph web["web/ — Vue 3"]
        Api["api.ts<br/>+ parse every answer (new)"]
    end
    subgraph api["api/ — Symfony"]
        subgraph http["Infrastructure/Http"]
            SC["SearchController<br/>parses TravelDate"]
            BC["BookingLinkController<br/>parses BookingRef"]
        end
        subgraph app["Application"]
            H["SearchFlightsHandler<br/>RuleSet::standard(direction, pairs)"]
        end
        subgraph domain["Domain"]
            V["Flight\TravelDate (new)<br/>Booking\BookingRef (new)"]
            I["Flight\Itinerary<br/>airline() and pattern() derived;<br/>Segment has its airline"]
            R["Rules\RuleSet<br/>+ ServesAirportPair (was ConnectsRequestedRoute)<br/>+ NoSelfTransfer (new)"]
        end
        subgraph src["Infrastructure/Source"]
            IF["IgnavFlightSource<br/>translation only"]
            IB["IgnavBookingLinkSource"]
        end
    end
    Api --> SC
    Api --> BC
    SC --> V
    BC --> V
    SC --> H
    H --> R
    R --> I
    IF --> I
    IF --> V
    IB --> V
```

What moves where (one decision in one place):

| Decision | Today | After |
|---|---|---|
| Self-transfer not shown | adapter drops the offer | `Itinerary::$selfTransfer` (fact, set by the adapter); rule `NoSelfTransfer` rejects |
| Itinerary serves an asked airport pair | adapter `serves()` | rule `ServesAirportPair` (the unused `ConnectsRequestedRoute`, generalised to a list of pairs); first in `RuleSet::standard()` |
| Shape: direct to Helsinki or one connection to Turku | adapter `patternOf()`, from the asked pair | `Itinerary::pattern()`, derived from the itinerary's own endpoints |
| Airline shown for a mixed itinerary (M3) | adapter `CARRIER_PRIORITY` (baggage order) | `Itinerary::airline()`, derived from each segment's airline: SAS only when every segment is SAS, else KLM before Finnair (owner decision 1) |
| Date exists (M7) | controller, `createFromFormat` rolls over | `TravelDate::fromString()`, refuses a date that does not exist |
| Booking reference format | adapter: any non-empty string; controller: 32 hex | `BookingRef`: one format, parsed in the adapter (invalid → no Book button) and in the controller (invalid → 400) |
| Answer from the server is usable (M10) | `response.json()` cast | `web/src/api.ts` parses each answer; unknown → error with the Gate 1 message |

What stays in the adapter, because it is translation: offers whose airline or
airport the domain cannot name (`Carrier`, `Airport` are enums until phase 2),
non-EUR or unusable prices, unreadable times, more than two segments (an
`Itinerary` invariant), building `AY1302` from ignav's `1302`. The adapter's
words follow the glossary: `legsOf()`/`legOf()`/`$leg` become segments.

`AllowedCarriers` stays as it is; with the enum it can only reject once phase
1 lets you narrow the airlines. Checking it against `airline()` keeps today's
behaviour. (Whether it should check every segment is a phase 1 question.)

## Domain map

Unchanged: everything moved lands in trip search (core); the flight source
context (`Infrastructure/Source`) gets smaller. `BookingRef` holds the flight
source's reference, as `Itinerary::$bookingRef` does today: an opaque token
to the core, but its format (32 lowercase hex, as measured) is checked in the
domain so both edges agree. A second flight source would change that format
(decision 4).

## Endpoints

Unchanged routes and response bodies:

- `GET /api/search?date&direction&traveller` — a date that does not exist is
  now 400 `"That date does not exist. Pick a date as YYYY-MM-DD."`; a
  malformed one keeps 400 `"Provide a valid date as YYYY-MM-DD."`.
- `GET /api/booking-link?ref` — unchanged behaviour; the check comes from
  `BookingRef`.

The JSON of `/api/search` keeps every field (`carrier`, `carrierLabel`,
`pattern`, `bookingRef`, …) with the same values, so the frontend's contract
does not change; it only starts checking it.

## Data

None stored. The cache for booking links (`cache.app`) becomes an array cache
under `when@test` (`framework.cache.app: cache.adapter.array`), so a test run
never sees an earlier run's links; the wiring test then uses a fixed ref.
Production keeps the filesystem cache.

## Flow

One search, after this feature (changes marked):

```mermaid
sequenceDiagram
    participant UI as Vue (App.vue, api.ts)
    participant SC as SearchController
    participant H as SearchFlightsHandler
    participant F as IgnavFlightSource
    participant R as RuleSet

    UI->>SC: GET /api/search?date&direction&traveller
    SC->>SC: TravelDate::fromString (new: 400 if it does not exist)
    SC->>H: SearchFlightsQuery(TravelDate, …)
    H->>F: search([AMS⇄HEL, AMS⇄TKU], TravelDate)
    F-->>H: itineraries, translated only<br/>(self-transfers and wrong pairs included)
    H->>R: RuleSet::standard(direction, pairs)->filter()
    Note over R: ServesAirportPair, NoSelfTransfer (new),<br/>then carriers, connection airports,<br/>stops, ≤120 min, Helsinki window
    R-->>H: itineraries you see
    H-->>SC: SearchResult (priced, cheapest first)
    SC-->>UI: JSON, same shape as today
    UI->>UI: parse the answer (new), not understood → error line
```

## External

None new. ignav's request and response are unchanged; no new environment
variable; no new package (backend or frontend).

## One-way doors

None. The API contract between `api/` and `web/` stays as it is; the port
`FlightPriceSource` and the domain types change, but both sides are ours and
the tests cover them. Nothing is stored.

## Decisions

1. **Facts in the itinerary, decisions in rules.** The adapter records what
   ignav says (each segment's airline, self-transfer yes/no); the domain
   decides. Alternative: the adapter keeps dropping offers but asks a domain
   policy — rejected, the reason for a rejection would again not be in
   `RuleSet`, and phase 1's conditions could not reach it.
2. **The airport-pair check is a rule, `ServesAirportPair`**, built from the
   pairs the handler searched, and placed first (coarsest). It replaces the
   unused `ConnectsRequestedRoute` (renamed, since this changes it anyway and
   the glossary avoids *route* for a pair), so item 5 drops that file from its
   list. Alternative: the port returns itineraries per pair — rejected, a
   bigger change to the port for no gain.
3. **Shape and airline are derived, not passed in.** `Itinerary::pattern()`
   from its endpoints (Helsinki if HEL is origin or destination), and
   `Itinerary::airline()` from its segments. For itineraries that pass
   `ServesAirportPair` the shape equals today's. Alternative: keep both as
   constructor arguments set by the handler — rejected, two sources of truth.
4. **`BookingRef` checks ignav's format in the domain.** One format wherever a
   reference enters; it protects the credits as today. Alternative: an opaque
   reference with the format check inside the ignav adapters — rejected for
   now, the controller would then spend a call or need adapter knowledge to
   answer 400. A second flight source would revisit this.
5. **`TravelDate` replaces `\DateTimeImmutable` for the travel date** in the
   query and the port. Strict `Y-m-d` plus "the date exists", in the domain.
6. **The frontend parses with hand-written guards, no library.** A
   `web/src/` module turns `unknown` into `SearchResult`, `BookingLinkResult`
   and the error body, checking every field the app uses; anything else
   throws with the Gate 1 message. Alternative: zod or valibot — rejected, a
   new dependency for three shapes.
7. **Array cache in tests via configuration**, not a test double: the wiring
   is proven with the real container, as `AGENTS.md` asks.
