# Architecture: glossary and architecture test

Read before writing: `api/src` (every `use` statement per layer),
`api/tests/Architecture/DomainPurityTest.php`, `web/src/types.ts`, `App.vue`,
`docs/architecture.md`, `docs/roadmap.md` (contexts, phases 1–2) and the
baseline rows *Glossary* and *Architecture test*.

## Fit

Docs and one test; no production code changes behaviour.

```mermaid
flowchart LR
    G["docs/glossary.md<br/>new"]
    A["docs/architecture.md<br/>+ contexts, + layer rules"]
    R["docs/roadmap.md<br/>context map → link"]
    AG["AGENTS.md<br/>+ glossary in 'read this first'"]
    T["tests/Architecture<br/>layer test replaces DomainPurityTest"]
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

The test reads each PHP file's tokens, not its text, so a comment or a
string never counts and a fully qualified name in code always does.

```mermaid
flowchart LR
    I["Infrastructure<br/>anything"] --> AP["Application"]
    I --> D["Domain"]
    AP --> D
    D --> PHP["PHP itself<br/>internal classes and functions"]
    AP --> PHP
```

1. **Domain** uses only `App\Domain\…` and PHP itself.
2. **Application** uses only `App\Application\…`, `App\Domain\…` and PHP
   itself.
3. **Infrastructure** has no rule.
4. **Every class in `src` belongs to a layer** (Domain, Application,
   Infrastructure), except `App\Kernel`; a new top-level folder fails until
   it gets a rule.
5. **Every file in `src` declares `strict_types=1`** (today only Domain is
   checked; this finds `Kernel.php`, which is fixed).

"Uses" means a name in a top-level `use` statement (class, function or
constant, grouped or not) or a fully qualified name anywhere in the code.
"PHP itself" means a name without a namespace (`\DateTimeImmutable`,
`sprintf`) or a class PHP reports as internal (`\Random\Randomizer`).
A violation names the file, the line, the name used and the rule.

## Endpoints
None.

## Data
None.

## Flow

```mermaid
sequenceDiagram
    participant PU as make test (PHPUnit)
    participant T as LayerTest
    participant S as scanner
    PU->>T: run
    T->>S: every .php file under src/
    S-->>T: per file: namespace, used names with line numbers
    T->>T: check rules 1–5
    T-->>PU: green, or one line per violation
```

## External
None. No new dependency (decision 1).

## One-way doors
- **Route and conditions as words.** Phase 1 puts them in the URL and in
  localStorage, so bookmarks depend on them. The glossary fixes the words now;
  the parameter names themselves are phase 1's Gate 2.

## Decisions
1. **Own scanner on PHP's tokenizer**, not a library. No dependency, and the
   rules are five lines. Alternatives: PHPat (a PHPStan extension, also reads
   docblocks, but a new dependency) and `nikic/php-parser` (installed only
   through Infection, so it would become a direct dependency). Known gap:
   class names in docblocks only are not checked; PHPStan still checks that
   they exist.
2. **Allowlist, not blocklist.** The domain may use what is listed, so any
   new vendor package is caught, not only Symfony, Doctrine, PSR and Twig.
3. **The application layer may not log yet.** Rule 2 forbids PSR too; roadmap
   item 4 (debuggability) decides whether the application gets a logger and
   changes the rule there.
4. **`DomainPurityTest` is replaced**, not kept next to the new test: the
   new rules cover all three of its tests (purity, strict types, the
   not-empty guard).
5. **Layers, not contexts**: the contexts are not folders in the code yet.
6. **No frontend rule** (Gate 1).
