# Roadmap

Where this project is going: a **personal flight finder** for someone who flies
the same route again and again. Set up one route from A to B once, with your own
conditions, come back any time and find the best flight in one click, booked
directly with the airline.

It is a proof of concept for one user, the owner: no database, no accounts, not
commercial. Anyone else runs their own instance with their own ignav key.
Decisions behind it:
[`plans/general-flight-finder/00-status.md`](plans/general-flight-finder/00-status.md)
(3 Dec 2026; the larger product from the 1 Nov intake is parked under
[Later](#later-not-planned)).

## Where it stands

The MVP searches the route in the address (`?route=`), remembered on the
device; *Edit route* sets its airports, general conditions and exceptions
per airport pair, and the Search button shows the flight-data calls a search
costs, and every option shows its airport pair. With no
route in the address or on the device it opens the **default route**, the former demo route: Amsterdam to
Helsinki (direct flights) and Turku (one connection), for Finnair, SAS and
KLM. The rules come from the route sent with each search; only the default
route (`DEFAULT_ROUTE` in `web/src/route.ts`) is code, in the frontend. It runs in
production, and the search, round trip, day shift and booking links work end
to end.

Every phase below leaves a working app, and the demo route keeps working the
whole way. Each phase item becomes its own feature folder in `docs/plans/` and
goes through the four gates (product, architecture, program design, slices)
before code.

## Phases at a glance

```mermaid
flowchart LR
    NOW(["Current · MVP<br/>one demo route"])
    P0["0 · Codebase in shape (done)<br/>quality gates, glossary,<br/>rules out of the adapter"]
    P1["1 · Your own route<br/>conditions, URL + localStorage"]
    P2["2 · Any major airport<br/>reference data, airport picker"]
    L["Later<br/>accounts, loyalty, advice,<br/>price alerts"]
    NOW --> P0 --> P1 --> P2
    P2 -.-> L
```

## Bounded contexts

The map of the app's parts (trip search at the core, reference data, the fare
source), with the code in each today, is in
[`architecture.md`, *Contexts*](architecture.md#contexts); their words, one
meaning each, are in the [glossary](glossary.md).

## Phase 0 — Codebase in shape (done, 14 Dec 2026)

Goal: the objective gates of way-of-working run on every change, and the seams
where earlier bugs lived are closed, before the app grows. Baseline and
decisions: [`history/way-of-working/`](history/way-of-working/00-status.md). Kept
small on purpose: this is a proof of concept.

1. **Quality gates.** Done (4 Dec 2026,
   [`history/quality-gates/`](history/quality-gates/00-status.md)). PHPStan at max with strict-rules (the 10 errors in
   `src` fixed, no baseline file), pcov with a CRAP report, Infection for
   mutation testing, `vue-tsc` in CI, a Mermaid check for the docs,
   `composer audit` and `npm audit`. One `make` target, also run in CI.
2. **Glossary and architecture test.** Done (8 Dec 2026,
   [`history/glossary-architecture-test/`](history/glossary-architecture-test/00-status.md)).
   [`glossary.md`](glossary.md) settles the names (leg, outbound,
   option/itinerary, carrier/airline, conditions, route); the context map
   moved into [`architecture.md`](architecture.md#contexts); PHPat checks the
   layer dependencies inside PHPStan instead of searching for substrings.
3. **Rules out of the adapter.** Done (10 Dec 2026,
   [`history/rules-out-of-the-adapter/`](history/rules-out-of-the-adapter/00-status.md)).
   The ignav adapter only translates; self-transfer exclusion, the airport-pair
   check, the shape and the airline of a mixed itinerary are domain rules
   (closes M3); `TravelDate` refuses a date that does not exist (closes M7);
   `BookingRef` has one format; the frontend checks every API answer (closes
   M10); tests use an array cache.
4. **Debuggability, light.** Done (13 Dec 2026,
   [`history/debuggability/`](history/debuggability/00-status.md)). A request id
   in every `/api` response, error body and log line; JSON logs; one closing
   line per request with its ignav calls; JSON error bodies;
   [`debugging.md`](debugging.md).
5. **Cleanup.** Done (14 Dec 2026,
   [`history/cleanup/`](history/cleanup/00-status.md)). The orphaned Bright Data
   fixture and the empty `src/Controller` are gone, the doc drift from the
   baseline is fixed, and a log line stays short enough for PHP-FPM, so a very
   long unknown `/api/` path no longer gives a cut line. The success run of
   `scripts/deploy.sh` is left to the owner (below).

Not now, because a proof of concept doesn't need it yet: contexts as folders
in the code, mutation testing for the frontend, domain events, Xdebug, a replay
flight source. The owner does want these later (see [Later](#later-not-planned)).

## Phase 1 — Your own route

*Your own route* done (24 Dec 2026,
[`history/your-own-route/`](history/your-own-route/00-status.md)); the Behat
scenarios are still open.

Goal: you set up one route from A to B with your own conditions, and the app
opens with it the next time.

- **Route:** one or more origin and one or more destination airports, as the
  demo route's {HEL, TKU} today, still from the five known airports (AMS, HEL,
  TKU, ARN, CPH). Each airport pair costs an ignav call; the owner accepts
  that. A maximum per side is a Gate 1 detail.
- **Conditions:** airlines, number of connections, maximum connection time,
  a time window per direction, allowed connection airports. The rule classes
  get their values from the request instead of from code: `AllowedCarriers`,
  `MaxStops` (was `RequiredStopCount`), `MaxConnectionDuration`,
  `AllowedConnectionAirports` and `TimeWindowRule` (was `HelsinkiTimeWindow`,
  now a general time window in the airport's local time); built in *Your own
  route* slice 2.
- **State:** the URL holds the route and its conditions, so a route is a
  bookmark that works on any device; localStorage remembers the last one used.
  The backend stays stateless: the search endpoint takes route and conditions
  as query parameters and parses them once at the edge.
- The demo route becomes the default when nothing is set.
- Idea (owner, 9 Dec 2026): show which airport pair an option belongs to.
  Options are never de-duplicated across pairs: an offer that turns up under
  the wrong pair should be visible, not filtered.
- First Behat scenarios
  ([`plans/behat-feature-tests/`](plans/behat-feature-tests/00-status.md)):
  readable rules such as "a flight that breaks a condition is not shown".

## Phase 2 — Any major airport

Goal: A and B can be any major airport with an official (IATA) code.

- `Airport` and `Carrier` stop being enums; they become value objects (IATA
  code) backed by a reference dataset checked into the repo, with each
  airport's time zone (replaces `web/src/airports.ts`).
- Which airports: those with an IATA code and scheduled passenger service.
  Candidate source: OurAirports (public domain), large and medium airports.
  Turku must be in. Source, filter and licence are decided at Gate 2.
- An airport picker with search; the UI shows up front how many ignav calls a
  search costs.
- Check what ignav covers beyond AY/SK/KL before promising "any airline"; the
  SAS price is already wrong
  ([`plans/sas-price-unknown/`](plans/sas-price-unknown/00-status.md)).

## Later (not planned)

**Way-of-working items left out of phase 0**, wanted by the owner once the
proof of concept stands: contexts as folders in the code, mutation testing for
the frontend (Stryker), domain events, Xdebug, a replay flight source fed by
recorded ignav responses.

The larger product from the intake of 1 Nov 2026, parked:

- Several users, invitations and login, with a database.
- Loyalty status (tier and progress) and advice: price including status
  benefit, keeping your status. Brings baggage costs back (supersedes ADR-0005).
- Price alerts for dates you already know.
- Travelling together, multiple languages, serious self-hosting.

## Risks that steer the order

- **API credits.** 1,000 free ignav requests per month. More airports per side
  multiply calls; the UI must show the cost before searching.
- **Coverage of the flight source.** ignav works for AY/SK/KL around AMS/HEL;
  "any major airport" may show where it doesn't.

## Earlier plans: where they land

| Item | Where |
|---|---|
| [Debuggability](history/debuggability/00-status.md) | Phase 0, light (done) |
| [Behat feature tests](plans/behat-feature-tests/00-status.md) | Phase 1 |
| [SAS price unknown](plans/sas-price-unknown/00-status.md) | Phase 2 (fare-source coverage) |
| `scripts/deploy.sh` success path never ran | The owner, by hand (needs SSH to the VPS; left out of cleanup) |
| M3: `CARRIER_PRIORITY` hardcoded in `IgnavFlightSource` | Phase 0, rules out of the adapter |
| M7: impossible dates roll over silently | Phase 0, `TravelDate` |
| M10: frontend does not validate the API response | Phase 0 |
| I6: unknown upgrade rate silently €0 | Later (advice); the rule "unknown is never €0" carries over |
| Show the Plus price next to Light | Later (loyalty) |
| ±1-day suggestion | Partly done (day shift); rest Later (price alerts) |
| Docker layer cache in CI | Any time |
| Booking link with a bad key gives a generic 502 | Phase 0, debuggability (the request id makes it traceable) |

The full list of older findings (M1–M10) is in
[`history/handoff.md`](history/handoff.md), section 2.
