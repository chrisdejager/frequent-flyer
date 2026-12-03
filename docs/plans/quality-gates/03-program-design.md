# Program Design: quality gates

## Files

```mermaid
flowchart LR
    Make[Makefile] --> Neon[api/phpstan.dist.neon]
    Make --> Unit[api/phpunit.dist.xml<br/>coverage to var/quality/api]
    Make --> Crap[api/bin/crap-check]
    Crap --> Report[api/quality/CrapReport.php]
    Make --> Inf[api/infection.json5]
    Make --> Tsc[web/package.json<br/>typecheck]
    Make --> Docs[tools/docs-check/check.mjs]
    CI[.github/workflows/ci.yml] --> Make
```

Tooling:

| File | Change | Why here |
|---|---|---|
| `docker/php/Dockerfile` | new `dev` stage `FROM base` with pcov | `prod` builds from `base`, so pcov must not live there |
| `compose.yaml` | php `target: dev` | the dev container gets pcov |
| `Makefile` | targets `quality`, `phpstan`, `coverage`, `crap`, `mutation`, `mutation-all`, `typecheck`, `docs-check`, `audit`; `setup` also installs `tools/docs-check` | the Makefile is the interface (AGENTS.md) |
| `.gitignore` | `var/` | reports in `var/quality/<part>/` (Gate 2) |
| `api/composer.json`, `composer.lock` | dev: `phpstan/phpstan`, `phpstan/phpstan-strict-rules`, `phpstan/phpstan-phpunit`, `infection/infection`; `autoload-dev` `App\Quality\` → `quality/`; allow plugin `infection/extension-installer` | Gate 2 decisions 1 and 3 |
| `api/phpstan.dist.neon` | level max, paths `src` + `tests`, both extensions included by path, `tmpDir: ../var/quality/api/phpstan` | one config, no ignores, no baseline |
| `api/phpunit.dist.xml` | unchanged; coverage options are passed by `make coverage` | the plain `make phpunit` stays fast, without coverage |
| `api/infection.json5` | source `src`, logs to `../var/quality/api/`, default mutators | thresholds come from the command line: 100 on the diff, none for the full run |
| `api/quality/CrapReport.php`, `api/quality/CrapViolation.php` | new | the CRAP rule as testable code, outside the app's `src` |
| `api/bin/crap-check` | new, thin CLI around `CrapReport` | prints one line per offender, exit 1 |
| `web/package.json` | script `typecheck`: `vue-tsc --noEmit` | the build already runs vue-tsc, but CI's gate should say *type error*, not *build failed* |
| `tools/docs-check/package.json`, `package-lock.json`, `check.mjs` | new | Gate 2 decision 5 |
| `.github/workflows/ci.yml` | jobs `quality` (fetch-depth 0, `--network none`) and `audit` (also weekly via `schedule`); `images` needs `test` and `quality` | Gate 2 decision 7 |
| `AGENTS.md` | *Running* lists the new targets; *Way of working* says the gates are `make quality` | instructions follow the code |

Code made green (Gate 1 decisions):

| File | Change |
|---|---|
| `api/src/Infrastructure/Source/IgnavFlightSource.php` | split `read()` and `toItinerary()` into private methods (below); same behaviour |
| `api/src/Infrastructure/Source/IgnavBookingLinkSource.php` | narrow `booking_options` to an array before `pickDirect()` (PHPStan :94, :103) |
| `api/src/Infrastructure/Http/SearchController.php` | query values read with `getString()` instead of `(string) get()` (:29, :36, :46) |
| `api/src/Domain/Rules/AllowedConnectionAirports.php` | drop the needless nullsafe (:35) |
| `api/tests/Support/JsonBody.php` | new: decodes a response once and reads by path, so tests stop indexing `mixed` |
| 7 test files, 2 test doubles, `tests/bootstrap.php` | use `JsonBody`; precise return types; typed fixtures |

## Types & signatures

```php
namespace App\Quality;

/** One method over the CRAP threshold. */
final readonly class CrapViolation
{
    public function __construct(public string $method, public float $crap) {}
    public function __toString(): string; // "CRAP 12.4  App\Foo::bar"
}

final readonly class CrapReport
{
    /** @throws \InvalidArgumentException unreadable XML, or a report with no methods */
    public static function fromCrap4jXml(string $xml): self;

    /** @return list<CrapViolation> every method with crap >= $threshold, worst first */
    public function violations(float $threshold): array;
}
```

```text
api/bin/crap-check <crap4j.xml> [--threshold=10]
  exit 0: no violations   exit 1: violations, one line each   exit 2: unreadable or empty report
```

```php
namespace App\Tests\Support;

final readonly class JsonBody
{
    /** Fails the test if $content is not a JSON object or array. */
    public static function of(string|false $content): self;

    /** 'options.0.origin'; fails the test if the path does not exist. */
    public function get(string $path): mixed;

    /** Fails the test if the value at $path is not a list. */
    public function count(string $path): int;
}
```

`IgnavFlightSource` after the split (all private, behaviour unchanged):

```php
private function read(ResponseInterface $response, Airport $from, Airport $to, \DateTimeImmutable $date): array; // list<Itinerary>
private function decode(ResponseInterface $response, Airport $from, Airport $to, \DateTimeImmutable $date): ?array; // the catch blocks
/** @return list<mixed>|null */ private function offersIn(array $payload): ?array;
private function toItinerary(array $offer, Airport $from, Airport $to, ?\DateTimeImmutable $observedAt): ?Itinerary;
/** @return non-empty-list<array<array-key, mixed>>|null */ private function legsOf(array $offer): ?array;
/** @param non-empty-list<array<array-key, mixed>> $legs */ private function carrierOf(array $legs): ?Carrier;
private function segmentOf(array $leg): ?Segment;
private static function airport(mixed $raw): ?Airport;
private static function utcTime(mixed $raw): ?\DateTimeImmutable;
private static function flightNumber(mixed $carrierCode, mixed $number): ?string;
private function priceOf(array $offer): ?Money;
private static function bookingRef(array $offer): ?string;
```

```js
// tools/docs-check/check.mjs
// node check.mjs <file.md>...  — parses every ```mermaid block.
// First parses a deliberately broken block: if that passes, exit 2 (the check is not checking).
// exit 0: all parse   exit 1: "FAIL docs/x.md:13 <parser message>" per block
```

## Call stack

```mermaid
sequenceDiagram
    participant M as make quality
    participant P as php container (repo mounted, cwd api/)
    participant N as node container
    M->>P: vendor/bin/phpstan analyse
    M->>P: php bin/phpunit --coverage-crap4j, --coverage-xml, --log-junit (var/quality/api)
    M->>P: php bin/crap-check var/quality/api/crap4j.xml
    M->>P: vendor/bin/infection --coverage=… --skip-initial-tests --git-diff-lines --git-diff-base=$(merge-base HEAD origin/main) --min-msi=100
    M->>N: npm run typecheck (web/)
    M->>N: node tools/docs-check/check.mjs docs/**/*.md *.md
```

`make mutation-all` is the Infection line without the diff options and without
`--min-msi`. `make audit` runs `composer audit` and `npm audit` (both Node
folders); it needs network and is not part of `make quality`.

## Test plan

`api/tests/Quality/CrapReportTest.php`
- `test_a_method_below_the_threshold_is_no_violation` — 9.99 → none.
- `test_a_method_at_the_threshold_is_a_violation` — 10.0 → one (the rule is "< 10").
- `test_violations_name_class_and_method_worst_first` — order and text.
- `test_unreadable_xml_is_an_error` — throws; never "green by accident".
- `test_a_report_without_methods_is_an_error` — a coverage run that measured
  nothing must not pass the gate.

`api/tests/Support/JsonBodyTest.php`
- `test_reads_a_nested_value_by_path`.
- `test_a_missing_path_fails_the_test` — a typo in a path must not compare
  against `null`.

`tools/docs-check/check.mjs` — its built-in self-check (a broken block must
fail) runs on every call; no separate test file.

Existing suites: all 141 PHP and 83 frontend tests stay green. The 44
`IgnavFlightSourceTest` tests guard the split; Infection on the diff then
mutates every changed line, so the split is proven by MSI 100, not by
"tests still pass".

Honesty of each gate, shown once in the slice log (not committed): a
deliberate PHPStan error, a method with CRAP ≥ 10, a surviving mutant, a TS
type error and a broken Mermaid block each turn `make quality` red with one
clear line.

## Least confident decisions

1. **MSI 100 on the diff from day one.** The split of `toItinerary()` changes
   ~200 lines, so every surviving mutant there must be killed in that slice. It
   may grow the slice; it is also exactly the proof we want.
2. **The diff base is `origin/main`.** Locally, a stale `origin/main` gives a
   wrong diff; the target prints which base it used. Fetching is left to the
   developer, so the gate itself needs no network.
3. **The CRAP rule lives in `api/quality/`** (namespace `App\Quality`, dev
   autoload only), not in `src/` (it is not the app) and not in `tests/` (it
   is not a test).
4. **Private methods, not a separate parser class**, for the split: smallest
   structural change; phase 0 item 3 decides where the rules go.
5. **More methods may be red** than `toItinerary()` and `read()`: the first
   coverage run decides; every one found is split in the same slice and listed
   in its log.
