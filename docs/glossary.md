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
| **route** | What you set up once: one or more origin airports, one or more destination airports, and the conditions. | `Route` (`Domain/Route`): its sides so far (`pairs(direction)`), the conditions not yet (differs); format version 1 ([ADR-0009](adr/0009-route-in-the-address.md)) in the API's `route`, read by `RouteParser`; frontend `Route`, `DEFAULT_ROUTE`, `serializeRoute()` (`route.ts`) | *route* for one airport pair | Phase 1: the conditions, *Your own route* slice 2 |
| **airport pair** | One origin–destination combination of a route, e.g. AMS → HEL, in one direction. Each costs one flight source call per search. | `AirportPair` (`Domain/Flight`: `from`, `to`, `reversed()`, `sameAirports()` either way round, `isServedBy(itinerary)`); `Route::pairs(direction)` gives them for a search, `FlightPriceSource::search()` takes the list, and the rule `ServesAirportPair` requires an itinerary to fly between one of them; the closing line's `pairs` counts them | route, leg | — |
| **condition** | One setting of a route: allowed airlines, number of connections, maximum connection time, a time window per direction, allowed connection airports. | Not yet: the demo route's values are fixed in the rules, e.g. `new MaxConnectionDuration(120)` in `RuleSet::standard()` | rule, filter, preference | Phase 1 builds the rules from conditions |
| **rule** | Code that checks one condition on an itinerary, with the reason when it rejects one. | `ItineraryRule` (`isSatisfiedBy()`, `reasonFor()`); `RuleSet` (`standard(direction, firstPair, ...morePairs)`: at least one airport pair; `filter()`); in `standard()`'s order, coarsest first: `ServesAirportPair`, `NoSelfTransfer`, `AllowedCarriers`, `AllowedConnectionAirports`, `RequiredStopCount`, `MaxConnectionDuration`, `HelsinkiTimeWindow`. Every decision about what you see is a rule; the flight source only translates | condition, filter | — |
| **demo route** | The MVP's one route: AMS ⇄ HEL direct only, AMS ⇄ TKU with exactly one connection; airlines AY, SK, KL. | Its airports are the default route's (`DEFAULT_ROUTE` in `route.ts`, the frontend sends it with every search); its conditions are still code, in `RuleSet::standard()`; its two shapes are `RoutePattern` (`Helsinki`, `ThroughTicket`), API `pattern` | — | Phase 1: the default route, conditions included (*Your own route* slice 2) |
| **trip** | What the traveller flies: an outbound leg and, for a round trip, a return leg. | Frontend only: `roundTrip.ts`, `App.vue`; the backend searches one leg at a time ([ADR-0001](adr/0001-round-trip-as-two-one-way-trips-in-the-frontend.md)) | journey | — |
| **leg** | One half of a trip: the outbound leg or the return leg. | Frontend `LegState`, `LegColumn` | segment, side | — |
| **outbound** / **return** | The first and the second leg of a trip, seen from where the traveller starts. | Frontend `out` / `back`, `legDirections(start)` (`roundTrip.ts`), UI "Outbound" / "Return" | *outbound* for A → B; inbound | — |
| **direction** | Which way a leg flies, relative to the route: A → B from its origin airports (`from`) to its destination airports (`to`), or B → A back. Not which leg comes first: starting on the `to` side, the outbound leg flies B → A. | `Direction` (`AToB` = `ab`, `BToA` = `ba`), API `direction`, frontend `Direction`; the side a trip starts on is the frontend's `StartSide` (`from`, `to`), UI "Departing from" | outbound / return for a direction | — |
| **search** | One request for one leg: one date, one direction, every airport pair of the route in the leg's direction; it lists the options, cheapest first. A round trip is two searches. | `SearchFlightsQuery` (with the `Route`), `SearchFlightsHandler`, `SearchResult` (`searchedAt`); `GET /api/search?date&direction&route&traveller`; frontend `search()` in `api.ts` | lookup | — |
| **travel date** | The day a leg departs, as YYYY-MM-DD; always a day that exists. A day that does not exist (31 February) is refused before the flight source is asked. | `TravelDate` (`Domain/Flight`, `fromString()`, `value`), `InvalidTravelDate`; `SearchFlightsQuery::$date`, `FlightPriceSource::search()`; API `date`; frontend `LegState.date`, the `date` of `search()` in `api.ts`; ignav's `departure_date`; the UI says "departure date" and "return date" for the two legs' dates | day | — |
| **itinerary** | One way to fly from origin to destination in one direction: one or more segments (two at most today), one airline, one base price. | `Itinerary` (`Domain/Flight`): the facts (`segments`, `basePrice`, `selfTransfer`, …) and what is derived from them (`airline()`, `pattern()`, `origin()`, `destination()`); `RequiredStopCount`'s message says "option" (differs) | option (for an itinerary without its total cost), journey, offer | `RequiredStopCount`'s message: phase 1, when the rules get their values from conditions |
| **segment** | One take-off to one landing, with one flight number. | `Segment` (`from`, `to`, `departAt`, `arriveAt`, `flightNumber`, `airline`); API `flightNumbers`, one per segment; the adapter's `segmentsOf()`, `segmentOf()` | leg, hop | — |
| **connection** | Changing planes between two segments of one itinerary; the connection time runs from landing to the next take-off. | `Itinerary::connectionMinutes()`, `MaxConnectionDuration`; API `connectionMinutes`; UI "via ARN (55 min)" | layover, transfer, stopover | — |
| **stop** | A connection, counted: the number of stops is the number of connections; zero stops is *direct*. | `Itinerary::stopCount()`, `RequiredStopCount`; API `stops`; UI "direct" | stopover, layover | — |
| **connection airport** | The airport where a connection happens. | `Itinerary::connectsVia()`, `AllowedConnectionAirports`; API `via` | hub, transfer airport | — |
| **through ticket** | One booking for all segments of an itinerary, bags checked through. It matters only with a connection; every option the app shows is one. | `RoutePattern::ThroughTicket`, API and frontend `pattern: 'through'`, name only the demo route's TKU shape (differs: narrower than the word) | *through* alone | Phase 1 replaces `RoutePattern` with conditions |
| **self-transfer** | Separate bookings for the segments of one itinerary: you collect your bags and check in again. Not offered. | `Itinerary::$selfTransfer` (from ignav's `requires_self_transfer`); the rule `NoSelfTransfer` excludes it | virtual interlining, self-connect | — |
| **option** | An itinerary with its total cost, as a search lists it; the traveller chooses one per leg. | `PricedItinerary` (`itinerary`, `cost`), `SearchResult::$options`; API `options`; frontend `Option`, `OptionCard` | result, offer | — (two words, two meanings) |
| **base price** | The flight source's price for an itinerary, in whole cents. | `Itinerary::$basePrice`, `TotalCost::$basePrice` (`Money`); API `cost.basePrice`; UI row "Flight" | fare, ticket price | — |
| **total cost** | What an option costs in all: today the base price alone, baggage left out ([ADR-0005](adr/0005-exclude-baggage-costs.md)). For a round trip, the sum of the two chosen options. | `TotalCostCalculator`, `TotalCost::total()`; API `cost.total`, `cost.totalFormatted`; frontend `combine()` (`totalCents`) | price (alone), total price | — |
| **booking link** | The airline's page where the traveller books an option, fetched only when they click Book ([ADR-0006](adr/0006-booking-link-on-demand.md)). | `BookingLink` (`Domain/Booking`), port `BookingLinkSource` (by *booking reference*); `GET /api/booking-link?ref=`; frontend `fetchBookingLink()`, `book.html` | deep link | — |
| **booking reference** | The flight source's reference to one itinerary, kept to fetch its booking link when the traveller clicks Book: 32 lowercase hex, ignav's `ignav_id` as measured. An option without one (none sent, or in another format) has no Book button; a Book click with one in another format is refused before the flight source is asked. | `BookingRef` (`Domain/Booking`, `tryFrom()`, `value`); `Itinerary::$bookingRef`, `BookingLinkSource::linkFor()`; API `bookingRef` and `GET /api/booking-link?ref=`; ignav's `ignav_id` | booking id, ignav id (outside the adapter) | — |
| **traveller** | The person flying, whose prices are shown; one default traveller today. | `Traveller` (`default()`, `byId()`); API `traveller` (query and result); frontend `TravellerId` | user (there are no accounts), passenger | — |

## Reference data (supporting)

| Word | Meaning | In the code | Avoid | Code follows |
|---|---|---|---|---|
| **airport** | An airport, by its IATA code (AMS). | `Airport` enum (`Domain/Flight`: AMS, HEL, TKU, ARN, CPH); API `origin`, `destination`, `via`; frontend `airports.ts` (time zones) | city, station | Phase 2: a value object backed by a reference dataset |
| **airline** | The airline that sells the ticket (the marketing carrier), by its IATA code (AY) and name (Finnair). | `Carrier` enum (`Domain/Flight`) with `label()` (differs); `Segment::$airline` for each segment; `Itinerary::airline()` for the itinerary: SAS only when it sells every segment (its own booking link needs SAS flight numbers), otherwise KLM before Finnair; API `carrier`, `carrierLabel`; `AllowedCarriers`; frontend `CARRIER_HOMEPAGES`; the UI shows the name only | carrier (outside code names), operating carrier | Phase 2, when `Carrier` becomes a value object |

## Flight source (generic)

| Word | Meaning | In the code | Avoid | Code follows |
|---|---|---|---|---|
| **flight source** | The outside service that supplies itineraries with prices, and booking links: ignav today, behind an anti-corruption layer. | Ports `FlightPriceSource`, `BookingLinkSource`, `FlightSourceUnavailable`; adapters `IgnavFlightSource`, `IgnavBookingLinkSource` (`Infrastructure/Source`) | fare source, provider | — |
| **observed at** | When the flight source fetched a price; not when the airline quoted it. Unknown is never shown as fresh. | `Itinerary::$observedAt` (from ignav's `observed_at`); API `observedAt`; frontend `pricesAsOf()`, UI "Prices as of"; `PriceHistory::record()` gets the search time as `$observedAt` (differs) | quote time, fetched at | `PriceHistory`: when prices are stored (a database, a feature of its own) |
| **offer** | ignav's word for an itinerary with a price. ignav's words stay inside the adapter: an offer's `outbound` is its one direction, its `segments` are segments. | `IgnavFlightSource` (`$offer`) | *offer* outside the adapter | — |

## Outside the contexts

Observability is part of no context: it sees requests, not trips
(`Infrastructure/Observability`).

| Word | Meaning | In the code | Avoid | Code follows |
|---|---|---|---|---|
| **request id** | The id of one request to the app, to find that request by. Taken from the incoming `X-Request-Id` header when it is 8–64 characters of letters, digits, `.`, `_` and `-`, so whatever sits in front of the app can set it; otherwise made: 16 lowercase hex characters, so a made id is not mistaken for a booking reference (32 hex); a taken one can be (nginx's `$request_id` is 32 hex). Every `/api` answer carries it, and every error answer also in its body; the screen shows it only under a failure. | `RequestId` (`Infrastructure/Observability`, `fromHeader()`, `generate()`, `value`, `HEADER`), `RequestRecord::id()`, `RequestIdSubscriber`; header `X-Request-Id`; error body key `requestId`; frontend `ApiError.requestId`, `Failure.requestId` (`api.ts`, `types.ts`), UI "Request id" | correlation id, trace id; *request id* for the client-side request counter [ADR-0002](adr/0002-disabled-search-button-as-race-guard.md) decided against | — |
