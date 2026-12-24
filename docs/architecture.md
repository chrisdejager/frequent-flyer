# Architecture

A Vue SPA talks to a small Symfony API. The API has no database: every search
asks the external sources live, applies the travel rules and computes a total.
Lasting decisions are in [`adr/`](adr/); deployment is in
[`deployment.md`](deployment.md).

## Contexts

The app has three parts, each with its own words (the
[glossary](glossary.md) has a table per context). The map shows the code that
belongs to each today:

```mermaid
flowchart TB
    subgraph core["Core"]
        Search["Trip search<br/>Domain/Flight, Route, Rules, Pricing,<br/>Traveller, Booking, Port · Application"]
    end
    subgraph supporting["Supporting"]
        Reference["Reference data<br/>Airport (+ time zone), Carrier enums today;<br/>a dataset in phase 2"]
    end
    subgraph generic["Generic"]
        Fares["Flight source (ACL)<br/>Infrastructure/Source: ignav"]
    end
    Fares --> Search
    Reference --> Search
```

Arrows mean "depends on": they point towards the core. Trip search owns the
ports (`Domain/Port`): the ignav adapters implement `FlightPriceSource` and
`BookingLinkSource`, `NullPriceHistory` implements `PriceHistory`, and the
reference dataset of phase 2 may implement one too. Search never sees ignav's
model. `Infrastructure/Http` and `Infrastructure/Persistence` belong to trip
search; the map does not show them. The contexts
are not folders in the code yet: `api/src/Domain` is one flat folder (the
enums of reference data live in `Domain/Flight`), so the layer rules below
check layers, not contexts.

## Components

The arrows are dependencies. Infrastructure implements the domain's ports;
the domain imports nothing from Symfony or any other layer (the layer rules
below, checked by PHPat). `Infrastructure/Observability` belongs to no
context: it sees requests, not trips. Its `RequestIdSubscriber` gives every
request a *request id* ([glossary](glossary.md)) before the framework handles
it, and every `/api` answer, success or error, carries it in the
`X-Request-Id` header, every error body also as `requestId`; `api.ts` reads
that header, so a failure on screen shows the id it can be found by.
`ApiExceptionSubscriber` makes every error under `/api` answer in the app's
own error form, also one Symfony raises itself (a 404, a 405) or an uncaught
exception (*Errors* below). The one logger is Symfony's HttpKernel
`Logger` (no Monolog), set up in `api/config/services.yaml`: threshold
`notice`, output stderr (the php container's log; `var/log/test.log` in the
test env), and `JsonLogFormatter`, which writes every line as one JSON object
with the request id from `RequestRecord`, short enough for PHP-FPM (a text
cut to 1024 bytes (a search's route to 2048, as a `LongText`), a line over
8000 bytes without its context). Three kinds of code log through
it today: `ClosingLineSubscriber`, one closing line per `/api` request
however it ended (what was asked, the status, the duration, the ignav calls
and the notes in `RequestRecord`); the ignav adapters, a warning when ignav
fails or answers something unreadable (an HTTP error as its status and
endpoint only, `IgnavFailureReason`, so no error body that echoes the key
reaches the log); and Symfony's `ErrorListener`, `critical` for an uncaught
exception and `error` for an HTTP error it raised itself, such as a 404 or
405 under `/api`. Both adapters send through `CountingHttpClient`, which
wraps `http_client` and counts each call the client accepts (one ignav credit) into
`RequestRecord`; the controllers note what they asked and answered
(`pairs`, `options`, `link`) and `IgnavFlightSource` the booking references
it dropped. How to
find a request in the log and read its closing line:
[debugging.md](debugging.md).

```mermaid
flowchart LR
    subgraph web["web/ — Vue 3"]
        App["App.vue<br/>route summary or editor,<br/>calls on Search, two columns<br/>+ total bar"]
        RE["RouteEditor.vue<br/>airports, general conditions,<br/>exceptions (PairOverrideEditor.vue<br/>per pair), cost; checkRoute before Save"]
        RS["routeState.ts<br/>address → localStorage → default"]
        Book["book.html<br/>bookingPage.ts"]
        Api["api.ts<br/>ApiError: message +<br/>X-Request-Id"]
        PA["parseAnswer.ts<br/>every answer checked"]
        RouteTs["route.ts<br/>DEFAULT_ROUTE, parseRoute<br/>(the backend's reasons), serializeRoute,<br/>checkRoute, callsPerSearch"]
    end

    subgraph api["api/ — Symfony"]
        subgraph http["Infrastructure/Http"]
            SC["SearchController<br/>GET /api/search"]
            RP["RouteParser<br/>route format v1 → Route"]
            BC["BookingLinkController<br/>GET /api/booking-link"]
            P["SearchResultPresenter"]
        end
        subgraph app["Application"]
            H["SearchFlightsHandler"]
        end
        subgraph domain["Domain — plain PHP"]
            TD["Flight\TravelDate"]
            RT["Route\Route<br/>origins, destinations, Conditions,<br/>exceptions (PairOverride);<br/>pairs(direction), conditionsFor(pair)"]
            BR["Booking\BookingRef<br/>32 lowercase hex"]
            I["Flight\Itinerary<br/>airline() derived;<br/>each Segment has its airline"]
            R["Rules\RouteRules<br/>ServesAirportPair, NoSelfTransfer,<br/>then per pair RuleSet::fromConditions:<br/>carriers, connection airports, stops,<br/>connection time, local time window"]
            C["Pricing\TotalCostCalculator"]
            Ports["Port\FlightPriceSource<br/>Port\BookingLinkSource<br/>Port\PriceHistory"]
        end
        subgraph obs["Infrastructure/Observability"]
            RIS["RequestIdSubscriber<br/>X-Request-Id on every<br/>/api answer, requestId<br/>in every error body"]
            AES["ApiExceptionSubscriber<br/>an exception under /api<br/>→ the app's error form"]
            RID["RequestId<br/>from the header when valid,<br/>else 16 lowercase hex"]
            RR["RequestRecord<br/>this request's id, start,<br/>ignav calls, notes"]
            JLF["JsonLogFormatter<br/>one JSON object per line,<br/>with the request id"]
            CLS["ClosingLineSubscriber<br/>one closing line per<br/>/api request"]
            CHC["CountingHttpClient<br/>counts each ignav call"]
        end
        Log["logger<br/>HttpKernel Logger,<br/>notice and above, stderr"]
        subgraph src["Infrastructure/Source"]
            IF["IgnavFlightSource<br/>translation only"]
            IB["IgnavBookingLinkSource<br/>(cache.app, 30 min;<br/>an array cache in tests)"]
            NH["Persistence\NullPriceHistory"]
        end
    end

    Ignav[("ignav.com")]

    App --> Api
    App --> RS
    App --> RE
    RE --> RouteTs
    RS --> RouteTs
    App --> RouteTs
    Api --> RouteTs
    Book --> Api
    Api --> PA
    Api --> SC
    Api --> BC
    SC --> TD
    SC --> RP
    RP --> RT
    SC --> H
    H --> RT
    SC --> P
    BC --> BR
    BC --> Ports
    H --> R
    R --> RT
    R --> I
    H --> C
    H --> Ports
    IF -. implements .-> Ports
    IF --> I
    IF --> BR
    IB -. implements .-> Ports
    NH -. implements .-> Ports
    IF --> CHC
    IB --> CHC
    CHC --> Ignav
    CHC --> RR
    RIS --> RID
    RIS --> RR
    SC -. "an uncaught exception" .-> AES
    SC -- "notes pairs, options" --> RR
    BC -- "notes link" --> RR
    IF -- "notes dropped refs" --> RR
    CLS --> RR
    CLS --> Log
    IF --> Log
    IB --> Log
    Log --> JLF
    JLF --> RR
```

## Layers

The arrows are the only dependencies allowed between the layers in `api/src`.
**PHPat** (`phpat/phpat`, a PHPStan extension) checks them: the rules are in
`api/tests/Architecture/LayerRules.php`, registered in
`api/phpstan.dist.neon`, so a violation fails `make phpstan` (and with it
`make quality` and CI) with the file, the line, the rule's name and the class
it uses.

```mermaid
flowchart LR
    I["Infrastructure<br/>no rule"] --> AP["Application"]
    I --> D["Domain"]
    AP --> D
```

1. **Domain** (`App\Domain`) may only depend on `App\Domain`.
2. **Application** (`App\Application`) may only depend on `App\Application`
   and `App\Domain`. It does not log: rule 2 forbids PSR too. Logging is
   done at the edge, in `Infrastructure` (`Infrastructure/Observability`),
   where a request's start, end and status are known (debuggability, Gate 2,
   *Domain map*).

Both rules are allowlists, so a new vendor class in the domain is caught
too. PHPat checks classes; a vendor function (such as
`Symfony\Component\String\u()`) is not caught. PHP's own classes (`\DateTimeImmutable`, exceptions) are always allowed
(`ignore_built_in_classes: true`); class names in docblocks count, comments
do not. Next to it, `api/tests/Architecture/StrictTypesTest.php` (PHPUnit)
checks that every file in `api/src` declares `strict_types=1`.

## Main flow: one search

One call to `/api/search` covers one direction on one date, for the route it
carries ([ADR-0009](adr/0009-route-in-the-address.md)): the frontend sends the
route that is open with every search, and the backend searches the route's
airport pairs in that direction, one ignav call each, and shows what meets
each pair's conditions: its exception's, else the route's. A round trip is
two calls from the frontend
([ADR-0001](adr/0001-round-trip-as-two-one-way-trips-in-the-frontend.md)).

Which route is open is the frontend's (`routeState.ts`): a `?route=` in the
address that `parseRoute()` (`route.ts`) can read opens and is stored in
localStorage (`frequent-flyer.route`); without one, the stored route opens,
else the default route (`DEFAULT_ROUTE`). The address then holds the open
route (`history.replaceState`, no new history entry), so a bookmark is that
route. An unreadable link shows its reason above the route summary (with a
close button), opens the stored route (or the default), searches nothing and
stays in the address, so it can be fixed by hand.
`parseRoute()` makes the backend's checks in the backend's order with its
reasons, word for word (the shared examples), reading the text as PHP's
`json_decode()` does (`json.ts`: `1.0` is a decimal number on both sides);
anything else that goes wrong reading the text is "not valid JSON", so a link
never stops the app from opening.
*Edit route* opens the editor (`RouteEditor.vue`) in place of the summary:
airports per side, airlines, connections, connection airports and times per
direction, with the cost of a search (`callsPerSearch()`: one call per
airport pair per leg). `checkRoute()` gives `parseRoute()`'s reason for the
route as edited, and *Save* stays disabled while there is one, so the editor
never saves a route the backend refuses. Each exception has its own editor
(`PairOverrideEditor.vue`), and *+ Exception for…* adds one for a pair of the
route that has none; an empty field or "As the route" leaves a condition out.
The editor writes values: "No limit" shows only for a time opened as `null`
(from a link), to keep or undo it. An exception whose pair is no longer in the
route is named and left out. The summary shows each exception on its own
line; one that allows a connection on a *Direct only* route also shows the
longest connection and connect via it takes from the route, and one that ends
up direct only says so and names no connection settings.
*Save* writes the route to the address and localStorage (`saveRoute()`) and
clears the results; *Back to default route* is a save of the default route.
An answer to a search under the earlier route is dropped. The Search button
shows what the next search costs: the pairs, twice with a return date.

```mermaid
sequenceDiagram
    participant UI as Vue (App.vue, api.ts)
    participant RIS as RequestIdSubscriber
    participant RR as RequestRecord
    participant SC as SearchController
    participant H as SearchFlightsHandler
    participant F as IgnavFlightSource
    participant CHC as CountingHttpClient
    participant C as TotalCostCalculator
    participant CLS as ClosingLineSubscriber

    UI->>RIS: GET /api/search?date&direction=ab|ba&route&traveller
    RIS->>RR: start(request id, now)
    RIS->>SC: the kernel routes the request
    SC->>SC: TravelDate::fromString(date)
    SC->>SC: RouteParser::parse(route) → Route<br/>(unreadable → 400, no ignav call)
    SC->>RR: note(pairs)
    SC->>H: SearchFlightsQuery(TravelDate, direction, Route, traveller)
    H->>H: route->pairs(direction)<br/>default route ab: [AMS→HEL, AMS→TKU]
    H->>F: search(pairs, date)
    F->>CHC: POST ignav, one per pair
    Note over F,CHC: every request sent before<br/>any answer is read
    CHC->>RR: countFlightSourceCall() per pair
    F->>RR: note(bookingRefsDropped), if any
    F-->>H: itineraries, translated only<br/>(self-transfers and other pairs included)
    H->>H: RouteRules::for(route, direction)->filter<br/>(airport pair, no self-transfer, then per pair<br/>RuleSet::fromConditions(route->conditionsFor(pair)):<br/>carriers, connection airports, stops,<br/>connection time, time window in local time)
    loop each valid itinerary
        H->>C: calculate(itinerary)
    end
    H->>H: sorted by total, cheapest first
    H-->>SC: SearchResult
    SC->>RR: note(options)
    SC-->>UI: JSON (SearchResultPresenter), X-Request-Id
    Note over CLS: kernel.terminate, after the answer is sent
    CLS->>RR: closingContext(search, status, input, now)
    CLS->>CLS: log "search ended: 200 in … ms"
    UI->>UI: parseSearchResult (parseAnswer.ts)<br/>not understood → error line
```

The adapter only translates ignav's offers into domain types and drops what
the domain cannot express (an unknown airline or airport, a price that is not
in euros, more than two segments). Every decision about what you see is a
rule, built from the route by `RouteRules::for()`, coarsest first, so the
first rule an itinerary breaks gives its reason: the airport pair and no
self-transfer for every itinerary, then the rules of its own pair, whose
values come from that pair's conditions. The time window reads local time:
ignav's times are UTC, and `TimeWindowRule` puts the departure in the
origin's time zone and the arrival in the destination's
(`Airport::timeZone()`); an arrival on a later local date than the departure
breaks any "arrive by". The airline you see is derived by `Itinerary` from
its own segments.

### Errors

Every error under `/api` answers in one form, `{"error": "…", "requestId":
"…"}`, with `requestId` the same as the `X-Request-Id` header. The
controllers make their own: invalid input → 400, `FlightSourceUnavailable`
(e.g. a missing or rejected `IGNAV_API_KEY`) → 503, a failed booking link →
502, each with a message for the screen. `ApiExceptionSubscriber` answers
everything else that reaches the kernel as an exception, on
`kernel.exception` at -64: after Symfony's `ErrorListener` has logged it (0),
before it would render its error page in a sub-request (-128), which under
`/api` is never made. An HTTP exception keeps its status, its headers
(`Allow` for a 405) and its status text as the error: an unknown path 404
"Not Found", a wrong method 405 "Method Not Allowed", a query value that is
not a string 400 "Bad Request". Any other exception or PHP error is 500
"Something went wrong on our side.". The body never holds the exception's
message, class, file, trace or path, with debug on or off; the exception
itself is in the log under the request id
([debugging.md](debugging.md#a-500-and-its-logged-exception)).
`RequestIdSubscriber` adds `requestId` last, on `kernel.response`, to any
`JsonResponse` of 400 or more whose body has an `error` string, so no
controller needs the id; a success body never changes. Outside `/api`
Symfony's own error page stays. Whatever the status, the request ends with
its closing line, the booking link's too
([debugging.md](debugging.md#the-closing-line)).

```mermaid
sequenceDiagram
    participant UI as Vue (api.ts)
    participant K as HttpKernel
    participant EL as ErrorListener
    participant AES as ApiExceptionSubscriber
    participant RIS as RequestIdSubscriber
    participant CLS as ClosingLineSubscriber

    UI->>K: GET /api/search
    K->>K: the controller throws
    K->>EL: kernel.exception (0)
    EL->>EL: log critical "Uncaught PHP Exception …" with the request id
    K->>AES: kernel.exception (-64)
    AES-->>K: 500 {"error": "Something went wrong on our side."}
    K->>RIS: kernel.response (-512)
    RIS-->>K: X-Request-Id, and requestId in the body
    K-->>UI: 500 {"error", "requestId"}
    Note over CLS: kernel.terminate
    CLS->>CLS: log warning "search ended: 500 in … ms"
    UI->>UI: the message and "Request id: …"
```

The date is parsed at the edge into a `TravelDate`: a malformed one is 400 "Provide a valid date as YYYY-MM-DD.", a
day that does not exist (2026-02-31) is 400 "That date does not exist. Pick a
date as YYYY-MM-DD.", and neither costs an ignav call. So is the route
(`RouteParser` checks the shape, the domain constructors `Route`,
`Conditions`, `LocalTime` the meaning, every exception applied once): no
route is 400 "Provide a route.", an unreadable one 400 with its reason (the reasons are the shared
examples' in `contracts/route-examples.json`), a direction other than `ab` or
`ba` 400, none of them an ignav call. The booking link (`GET /api/booking-link?ref=…`)
is fetched only when someone clicks "Book"
([ADR-0006](adr/0006-booking-link-on-demand.md)); a failure there is a 502.
Both edges read a booking reference with `BookingRef::tryFrom()` (32
lowercase hex, ignav's measured format): the adapter turns an `ignav_id` in
another format into no Book button, and the controller answers a `ref` in
another format with 400 without asking ignav. The link is cached for half an
hour under `ignav.booking.{ref}` in `cache.app`, a filesystem cache; under
`when@test` it is an array cache, so no test sees an earlier test's or run's
links.

The frontend trusts no answer: `api.ts` sends every body through
`web/src/parseAnswer.ts` (hand-written guards, no library), which checks
every field the app uses and drops the rest. An error answer shows its
`error` message, or the status when it has none; an answer that is not JSON,
or lacks a field, or has one of the wrong type (a price that is not whole
cents, a time `Date.parse` cannot read)
shows "The server sent an answer this app does not understand. Try again
later." where errors already show, never flights, prices or a Book button.
Either failure is an `ApiError` with the answer's request id, read from its
`X-Request-Id` header (so an answer that is not understood has one too); the
search column and the booking tab show it under the message as "Request id:
…", plain text selected in one click.

## Quality gates

The gates are tools around the code, not part of the app: they run in the dev
containers through `make quality`, without network, and nothing reaches the
production image. CI runs the same target in its `quality` job; the images are
built only after `test` and `quality` are green. PHPStan runs first and
checks `api/src`, `api/tests` and `api/tools` (`api/phpstan.dist.neon`: level
max, strict-rules, the PHPUnit extension and PHPat with the layer rules of
*Layers*, no ignores, no baseline). Then
the PHP suite runs once with pcov (`make coverage`; pcov lives in the php
image's `dev` stage only, the `prod` stage builds from `base`). The CRAP
check (`make crap`, `api/tools/crap-check.php`) reads its Crap4J report and
fails on any method with a CRAP score at or above `CRAP_LIMIT` (10, in the
`Makefile`), one line per method; a report that lists no methods fails too.
Infection
(`make mutation`, `api/infection.json5`, `api/tools/mutation.sh`) reuses
that coverage to mutate the `api/src` lines changed since the merge base with
`origin/main`, at MSI 100. Infection reads the git history, so the gates mount
the whole repo and CI checks out with full history. A moved file counts as
added (mutated in full); an untracked `src` file or an `@infection-ignore`
comment fails the gate. The diff gate does not see a change that only
weakens tests or deletes `src` lines, nor changed lines no mutator touches
(string or enum values, data-only classes): `make mutation-all` shows the
first.

The dependency audit (`make audit`) is not a gate: it needs network, and its
result changes without any change in the repo. It runs `composer audit` on
`api/composer.lock` and `npm audit` on the lock files of `web/` and
`tools/docs-check/`, and fails on an advisory of any severity; CI runs it in
its own workflow (`.github/workflows/audit.yml`) on pull requests and weekly.
One advisory fix lives in `web/package.json` as an npm `overrides` entry:
`js-beautify` (pulled in by `@vue/test-utils`) gets `editorconfig` ^4.0.0
and `glob` ^14.0.6, because its latest release (2.0.3) still asks for
vulnerable versions; only its command-line tool loads them, never the tests. Remove the entry when a `js-beautify` release depends on
fixed versions (`npm ls js-beautify` shows them without `overridden`).

```mermaid
flowchart LR
    Dev(["Developer or agent"]) -->|make quality, make audit| Make[Makefile]
    CI(["GitHub Actions: quality job<br/>pull request, main"]) -->|make quality| Make
    Make -->|--network none| Php["php container, dev stage<br/>PHPStan + PHPat · PHPUnit + pcov · CRAP check · Infection"]
    Php --> Src[(api/src, api/tests, api/tools)]
    Php --> Contracts[(contracts/<br/>shared route examples)]
    Php -->|diff since the merge base| Git[(.git, origin/main)]
    Php --> Reports[(api/var/coverage, api/var/infection)]
    Make -->|--network none, then| Node["node container<br/>vue-tsc · Mermaid check"]
    Node --> Web[(web/src)]
    Node -->|vue-tsc| Contracts
    Node --> Docs[(docs/**/*.md, READMEs)]
    Audit(["GitHub Actions: audit workflow<br/>pull request, weekly"]) -->|make audit| Make
    Make -->|network| Advisories["composer audit · npm audit<br/>api/composer.lock, web/ and tools/docs-check/ lock files"]
```

### The php dev image

Development and the gates run in the php image's `dev` stage, which is slow
to build (pcov) and cannot be built in a Claude cloud session. CI builds it
once per content of `docker/php/` and pushes it to GHCR; everything else
pulls that exact tag and builds locally only as a fallback. Only CI pushes.
Package, tag, access and the cloud session's hook:
[`external/ghcr.md`](external/ghcr.md).

```mermaid
flowchart LR
    Push(["push that changes docker/php/"]) --> DI["CI: dev-image workflow<br/>build target dev, push unless the tag exists"]
    DI --> GHCR[("ghcr.io/chrisdejager/flights-php-dev<br/>tag = docker/php-image-tag.sh,<br/>a hash of docker/php/")]
    Make["make php-image<br/>(setup, up, test-offline, PHP gates,<br/>CI test and quality jobs)"] -->|1. local image with this tag| Local[(docker)]
    Make -->|2. else pull| GHCR
    Make -->|3. else build here, no push| Local
    Hook(["cloud session: .claude/hooks/cloud-up.sh<br/>dockerd, proxy CA, make setup"]) --> Make
```

The Mermaid check (`tools/docs-check/check.mjs`) has its own dependencies, so
the app's `web/` dependencies do not grow. It first sends a deliberately
broken block through its own Markdown extraction and parser, and refuses to
run if that is not reported, or if the docs hold no Mermaid blocks at all. It
parses with the Mermaid version in its lockfile; GitHub's renderer may run
another version, so a diagram that passes here can still differ on GitHub.
