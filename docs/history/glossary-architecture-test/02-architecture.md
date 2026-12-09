# Architecture: glossary and architecture test

Read before writing: `api/src` (every `use` statement per layer),
`api/tests/Architecture/DomainPurityTest.php`, `web/src/types.ts`, `App.vue`,
`docs/architecture.md`, `docs/roadmap.md` (contexts, phases 1–2) and the
baseline rows *Glossary* and *Architecture test*.

## Fit

Docs, PHPat in the PHPStan config, and two tests; no production code changes
behaviour.

```mermaid
flowchart LR
    G["docs/glossary.md<br/>new"]
    A["docs/architecture.md<br/>+ contexts, + layer rules"]
    R["docs/roadmap.md<br/>context map → link"]
    AG["AGENTS.md<br/>+ glossary in 'read this first'"]
    T["tests/Architecture<br/>PHPat LayerTest + strict_types test<br/>replace DomainPurityTest"]
    S["api/src<br/>read by the test"]
    T --> S
    R --> A
    AG --> G
    A --> G
```

What the code looks like today (from its `use` statements): Domain uses only
Domain; Application uses only Domain; Infrastructure uses all three plus
Symfony and PSR. No violation exists. `src/Kernel.php` lacks
`declare(strict_types=1)` (AGENTS.md: everywhere); `src/Controller/` is an
empty folder (cleanup, roadmap item 5).

## Domain map

Unchanged; it moves from the roadmap into `docs/architecture.md` as the
current state, with the code that belongs to each context today:

```mermaid
flowchart TB
    subgraph core["Core"]
        Search["Trip search<br/>Domain/Flight, Rules, Pricing,<br/>Traveller, Booking, Port · Application"]
    end
    subgraph supporting["Supporting"]
        Reference["Reference data<br/>Airport, Carrier enums today;<br/>a dataset in phase 2"]
    end
    subgraph generic["Generic"]
        Fares["Fare source (ACL)<br/>Infrastructure/Source: ignav"]
    end
    Fares --> Search
    Reference --> Search
```

The contexts stay one flat `Domain/` in the code (roadmap *Later*), so the
layer test checks layers, not contexts.

## The glossary

One file, `docs/glossary.md`, a table per context (trip search, reference
data, fare source). Per word: meaning, the name in the backend, the name in
the frontend and API, words to avoid, and, where the code differs, when it
changes. The eight conflicts are decided as follows (owner approves at this
gate; renames happen where that code changes anyway, Gate 1):

| # | Word chosen | Meaning | Code today | Code changes |
|---|---|---|---|---|
| 1 | **itinerary** / **option** | itinerary: one way to fly from origin to destination in one direction, one or more segments, one base price. Option: an itinerary with its total cost, as a search result lists it | `Itinerary`; option = `PricedItinerary` (backend), `Option` (frontend, API `options`) | no rename: two meanings, both kept |
| 2 | **segment** (one take-off to one landing, one flight number) and **leg** (one direction of a trip: the outbound leg or the return leg) | | `Segment`; frontend `LegState`, `LegColumn` = leg ✓; adapter's `$leg` = segment ✗ | adapter: item 3 |
| 3 | **outbound** / **return** | the first and second leg of a trip, seen from where the traveller starts | `Direction::isOutbound()` means "NL → FI", not "first leg" ✗ | phase 1, when `Direction` becomes A → B / B → A |
| 4 | **airline** | the airline that sells the ticket (marketing carrier) | `Carrier` enum, API `carrier`; UI says airline | phase 2, when `Carrier` becomes a value object |
| 5 | **condition** (one setting of a route: airlines, connections, maximum connection time, time window, connection airports) and **rule** (code that checks one condition on an itinerary) | | `ItineraryRule`, `RuleSet` = rules ✓; conditions do not exist yet | phase 1 builds rules from conditions |
| 6 | **through ticket** / **self-transfer** | one booking for all segments, bags checked through / separate bookings, not offered | `RoutePattern::ThroughTicket`, API `pattern: 'through'` | phase 1 replaces `RoutePattern` with conditions |
| 7 | **route** | what the user sets up once: origin airports, destination airports and conditions. One origin–destination combination of it is an **airport pair** | `Route` = an airport pair ✗ | phase 1, which introduces the route |
| 8 | **traveller** | the person flying, whose prices are shown; one default traveller today. **User** is not used: there are no accounts | `Traveller` ✓ | none |

Also in the glossary, without a conflict: demo route, search, connection,
stop, connection airport, base price, total cost, booking link, fare source,
observed at, airport (IATA code).

## Layer rules

Checked by **PHPat** (`phpat/phpat`, a PHPStan extension), so a violation
fails `make phpstan`, and with it `make quality` and CI, with the file, the
line and the class it uses.

```mermaid
flowchart LR
    I["Infrastructure<br/>no rule"] --> AP["Application"]
    I --> D["Domain"]
    AP --> D
```

1. **Domain** may only depend on `App\Domain`.
2. **Application** may only depend on `App\Application` and `App\Domain`.

PHP's own classes (`\DateTimeImmutable`, exceptions) are always allowed
(`ignore_built_in_classes: true`); class names in docblocks count.

Next to it, one small PHPUnit test checks that **every file in `src`
declares `strict_types=1`**, as `DomainPurityTest` did for the domain only.
It finds `Kernel.php`, which is fixed.

## Endpoints
None.

## Data
None.

## Flow

```mermaid
sequenceDiagram
    participant M as make phpstan
    participant P as PHPStan + PHPat
    M->>P: analyse src and tests
    P->>P: LayerTest: rules 1 and 2 on every class in src
    P-->>M: green, or one error per violation
```

## External
One new dev dependency: `phpat/phpat` (0.12, requires PHPStan ^2.1, which the
project has). No network, no env vars.

## One-way doors
- **Route and conditions as words.** Phase 1 puts them in the URL and in
  localStorage, so bookmarks depend on them. The glossary fixes the words now;
  the parameter names themselves are phase 1's Gate 2.

## Decisions
1. **PHPat, not an own scanner** (owner, 2026-12-07). It reads PHPStan's
   resolved names, docblocks included; the cost is one dev dependency.
2. **Allowlist** (`canOnlyDependOn`), not a list of forbidden packages, so a
   new vendor package in the domain is caught too.
3. **The application layer may not log yet.** Rule 2 forbids PSR too; roadmap
   item 4 (debuggability) decides whether the application gets a logger.
4. **`DomainPurityTest` goes**: PHPat replaces its purity check, the
   `strict_types` test covers all of `src`.
5. **Layers, not contexts**: the contexts are not folders in the code yet. No
   frontend rule (Gate 1).
