# Glossary

The words of this flight finder, one meaning each. Plans, code, UI copy and
conversation use them as defined here. *In the code* gives the names the
backend (`api/src`), the API (query parameters and JSON fields) and the
frontend (`web/src`) use today. Where the code still says something else, the
row says *differs*, and *Code follows* says when the code catches up: a rename
happens where that code changes anyway, never as a change of its own.

One table per context; what each context is, and which code belongs to it, is
in [`architecture.md`, *Contexts*](architecture.md#contexts).

## Trip search (core)

| Word | Meaning | In the code | Avoid | Code follows |
|---|---|---|---|---|
| **route** | What you set up once: one or more origin airports, one or more destination airports, and the conditions. | Not yet: `Route` (`Domain/Flight`) is an airport pair (differs) | *route* for one airport pair | Phase 1, which introduces the route |
| **airport pair** | One origin–destination combination of a route, e.g. AMS → HEL. Each costs one flight source call per search. | `Route` (differs); `FlightPriceSource::search()` takes a list of them | route, leg | Phase 1 |
| **condition** | One setting of a route: allowed airlines, number of connections, maximum connection time, a time window per direction, allowed connection airports. | Not yet: the demo route's values are fixed in the rules, e.g. `new MaxConnectionDuration(120)` in `RuleSet::standard()` | rule, filter, preference | Phase 1 builds the rules from conditions |
| **rule** | Code that checks one condition on an itinerary, with the reason when it rejects one. | `ItineraryRule` (`isSatisfiedBy()`, `reasonFor()`); `RuleSet` (`standard()`, `filter()`); `AllowedCarriers`, `AllowedConnectionAirports`, `RequiredStopCount`, `MaxConnectionDuration`, `HelsinkiTimeWindow` | condition, filter | — |
| **demo route** | The MVP's one route, still code: AMS ⇄ HEL direct only, AMS ⇄ TKU with exactly one connection; airlines AY, SK, KL. | Airport pairs in `SearchFlightsHandler`, conditions in `RuleSet::standard()`; its two shapes are `RoutePattern` (`Helsinki`, `ThroughTicket`), API `pattern` | — | Phase 1: the default when no route is set |
| **trip** | What the traveller flies: an outbound leg and, for a round trip, a return leg. | Frontend only: `roundTrip.ts`, `App.vue`; the backend searches one leg at a time ([ADR-0001](adr/0001-round-trip-as-two-one-way-trips-in-the-frontend.md)) | journey | — |
| **leg** | One half of a trip: the outbound leg or the return leg. | Frontend `LegState`, `LegColumn`; in the adapter, `IgnavFlightSource::legsOf()`, `legOf()` and `$leg` mean a segment (differs) | segment, side | Adapter: roadmap phase 0, item 3 |
| **outbound** / **return** | The first and the second leg of a trip, seen from where the traveller starts. | Frontend `out` / `back`, UI "Outbound" / "Return"; `Direction::isOutbound()` means NL → FI (differs) | *outbound* for NL → FI; inbound | Phase 1, when `Direction` becomes A → B / B → A |
| **direction** | Which way a leg flies: from the route's origin to its destination, or back. | `Direction` (`nl-fi`, `fi-nl`), API `direction`, frontend `Direction`: values tied to the demo route | outbound / return for a direction | Phase 1 (A → B / B → A) |
| **search** | One request for one leg: one date, one direction, every airport pair of the route in the leg's direction; it lists the options, cheapest first. A round trip is two searches. | `SearchFlightsQuery`, `SearchFlightsHandler`, `SearchResult` (`searchedAt`); `GET /api/search?date&direction&traveller`; frontend `search()` in `api.ts` | lookup | — |
| **travel date** | The day a leg departs, as YYYY-MM-DD; always a day that exists. A day that does not exist (31 February) is refused before the flight source is asked. | `TravelDate` (`Domain/Flight`, `fromString()`, `value`), `InvalidTravelDate`; `SearchFlightsQuery::$date`, `FlightPriceSource::search()`; API `date`; frontend `LegState.date`, the `date` of `search()` in `api.ts`; ignav's `departure_date`; the UI says "departure date" and "return date" for the two legs' dates | day | — |
| **itinerary** | One way to fly from origin to destination in one direction: one or more segments (two at most today), one airline, one base price. | `Itinerary` (`Domain/Flight`); its error message and some rule messages say "option" (differs) | option (for an itinerary without its total cost), journey, offer | `Itinerary`'s message: roadmap phase 0, item 3, which changes `Itinerary`; `RequiredStopCount`'s: phase 1, when the rules get their values from conditions |
| **segment** | One take-off to one landing, with one flight number. | `Segment` (`from`, `to`, `departAt`, `arriveAt`, `flightNumber`); API `flightNumbers`, one per segment; the adapter calls it a leg (differs) | leg, hop | Adapter: roadmap phase 0, item 3 |
| **connection** | Changing planes between two segments of one itinerary; the connection time runs from landing to the next take-off. | `Itinerary::connectionMinutes()`, `MaxConnectionDuration`; API `connectionMinutes`; UI "via ARN (55 min)" | layover, transfer, stopover | — |
| **stop** | A connection, counted: the number of stops is the number of connections; zero stops is *direct*. | `Itinerary::stopCount()`, `RequiredStopCount`; API `stops`; UI "direct" | stopover, layover | — |
| **connection airport** | The airport where a connection happens. | `Itinerary::connectsVia()`, `AllowedConnectionAirports`; API `via` | hub, transfer airport | — |
| **through ticket** | One booking for all segments of an itinerary, bags checked through. It matters only with a connection; every option the app shows is one. | `RoutePattern::ThroughTicket`, API and frontend `pattern: 'through'`, name only the demo route's TKU shape (differs: narrower than the word) | *through* alone | Phase 1 replaces `RoutePattern` with conditions |
| **self-transfer** | Separate bookings for the segments of one itinerary: you collect your bags and check in again. Not offered. | No type: `IgnavFlightSource` drops the offers ignav marks `requires_self_transfer` | virtual interlining, self-connect | Roadmap phase 0, item 3 makes the exclusion a domain rule |
| **option** | An itinerary with its total cost, as a search lists it; the traveller chooses one per leg. | `PricedItinerary` (`itinerary`, `cost`), `SearchResult::$options`; API `options`; frontend `Option`, `OptionCard` | result, offer | — (two words, two meanings) |
| **base price** | The flight source's price for an itinerary, in whole cents. | `Itinerary::$basePrice`, `TotalCost::$basePrice` (`Money`); API `cost.basePrice`; UI row "Flight" | fare, ticket price | — |
| **total cost** | What an option costs in all: today the base price alone, baggage left out ([ADR-0005](adr/0005-exclude-baggage-costs.md)). For a round trip, the sum of the two chosen options. | `TotalCostCalculator`, `TotalCost::total()`; API `cost.total`, `cost.totalFormatted`; frontend `combine()` (`totalCents`) | price (alone), total price | — |
| **booking link** | The airline's page where the traveller books an option, fetched only when they click Book ([ADR-0006](adr/0006-booking-link-on-demand.md)). | `BookingLink` (`Domain/Booking`), port `BookingLinkSource`; `Itinerary::$bookingRef`, API `bookingRef`; `GET /api/booking-link?ref=`; frontend `fetchBookingLink()`, `book.html` | deep link | — |
| **traveller** | The person flying, whose prices are shown; one default traveller today. | `Traveller` (`default()`, `byId()`); API `traveller` (query and result); frontend `TravellerId` | user (there are no accounts), passenger | — |

## Reference data (supporting)

| Word | Meaning | In the code | Avoid | Code follows |
|---|---|---|---|---|
| **airport** | An airport, by its IATA code (AMS). | `Airport` enum (`Domain/Flight`: AMS, HEL, TKU, ARN, CPH); API `origin`, `destination`, `via`; frontend `airports.ts` (time zones) | city, station | Phase 2: a value object backed by a reference dataset |
| **airline** | The airline that sells the ticket (the marketing carrier), by its IATA code (AY) and name (Finnair). | `Carrier` enum (`Domain/Flight`) with `label()` (differs); API `carrier`, `carrierLabel`; `AllowedCarriers`; frontend `CARRIER_HOMEPAGES`; the UI shows the name only | carrier (outside code names), operating carrier | Phase 2, when `Carrier` becomes a value object |

## Flight source (generic)

| Word | Meaning | In the code | Avoid | Code follows |
|---|---|---|---|---|
| **flight source** | The outside service that supplies itineraries with prices, and booking links: ignav today, behind an anti-corruption layer. | Ports `FlightPriceSource`, `BookingLinkSource`, `FlightSourceUnavailable`; adapters `IgnavFlightSource`, `IgnavBookingLinkSource` (`Infrastructure/Source`) | fare source, provider | — |
| **observed at** | When the flight source fetched a price; not when the airline quoted it. Unknown is never shown as fresh. | `Itinerary::$observedAt` (from ignav's `observed_at`); API `observedAt`; frontend `pricesAsOf()`, UI "Prices as of"; `PriceHistory::record()` gets the search time as `$observedAt` (differs) | quote time, fetched at | `PriceHistory`: when prices are stored (a database, a feature of its own) |
| **offer** | ignav's word for an itinerary with a price. ignav's words stay inside the adapter: an offer's `outbound` is its one direction, its `segments` are segments. | `IgnavFlightSource` (`$offer`) | *offer* outside the adapter | — |
