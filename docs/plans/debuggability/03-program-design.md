# Program Design: debuggability, light

Gate 2: [`02-architecture.md`](02-architecture.md). Names follow
[`docs/glossary.md`](../../glossary.md); *request id* is a new entry.

## Files

New, `api/src/Infrastructure/Observability/` (one folder: everything here
sees requests, none of it sees trips):

| File | Why |
|---|---|
| `RequestId.php` | The id as a value: taken from a header only if valid, else made. Illegal ids cannot exist. |
| `RequestRecord.php` | Per request: id, start, flight-source calls, notes; builds the closing line's context. `ResetInterface`. |
| `RequestIdSubscriber.php` | `kernel.request`: start the record. `kernel.response`: header on every `/api` answer, `requestId` in JSON error bodies. |
| `ApiExceptionSubscriber.php` | `kernel.exception` under `/api`: the app's JSON error form instead of Symfony's page. |
| `ClosingLineSubscriber.php` | `kernel.terminate`: the one closing line per `/api` request. |
| `CountingHttpClient.php` | Wraps the HTTP client the ignav adapters use; counts each request into the record. |
| `JsonLogFormatter.php` | The logger's formatter: one JSON object per line, with the request id. |

Changed:

| File | Change |
|---|---|
| `api/config/services.yaml` | Logger: threshold `notice`, `$formatter` = `JsonLogFormatter`. Both adapters: `$http` = `CountingHttpClient` (explicit), whose `$inner` is `@http_client`; `IgnavFlightSource`: `$record`. `when@test`: logger `$output` to `%kernel.logs_dir%/test.log`, so tests read real lines. |
| `Infrastructure/Http/SearchController.php` | Route name `search`; notes `options`. |
| `Infrastructure/Http/BookingLinkController.php` | Route name `booking-link`; notes `link`. |
| `Infrastructure/Source/IgnavFlightSource.php` | Counts an `ignav_id` that is present but not a booking reference; notes `bookingRefsDropped` when > 0. |
| `web/src/api.ts` | `ApiError` (message + request id from the header), `failureOf()`. |
| `web/src/types.ts` | `Failure`; `LegState.error: string` → `failure: Failure \| null`. |
| `web/src/App.vue`, `components/LegColumn.vue` | Set and show the failure: message, and *Request id* when there is one. |
| `web/src/bookingPage.ts` | The failure page shows the request id. |
| `scripts/smoke-test.sh` | One request with an `X-Request-Id` through nginx: header echoed, the id found in a JSON line of `logs php`. |
| `docs/debugging.md` (new), `docs/architecture.md`, `docs/glossary.md`, `docs/deployment.md`, `AGENTS.md` | Living docs: how to find a request; the observability components and flow; *request id*; a link from the logs line; `debugging.md` in *Read this first*. |
| `api/tests/Infrastructure/Http/LoggerConfigurationTest.php` | Pins `notice` and the JSON formatter. |

```mermaid
flowchart LR
    subgraph obs["Infrastructure/Observability"]
        RI["RequestId"]
        RR["RequestRecord"]
        RIS["RequestIdSubscriber"]
        AES["ApiExceptionSubscriber"]
        CLS["ClosingLineSubscriber"]
        CHC["CountingHttpClient"]
        JLF["JsonLogFormatter"]
    end
    Logger["logger<br/>HttpKernel Logger"]
    SC["SearchController"] --> RR
    BC["BookingLinkController"] --> RR
    IF["IgnavFlightSource"] --> RR
    IF --> CHC
    IB["IgnavBookingLinkSource"] --> CHC
    CHC --> RR
    CHC --> HC["http_client"]
    RIS --> RI
    RIS --> RR
    CLS --> RR
    CLS --> Logger
    Logger --> JLF
    JLF --> RR
```

## Types & signatures

```php
namespace App\Infrastructure\Observability;

final readonly class RequestId
{
    public const string HEADER = 'X-Request-Id';
    public string $value;

    /** The header's value when it is 8–64 chars of [A-Za-z0-9._-]; null otherwise. */
    public static function fromHeader(?string $header): ?self;
    /** 16 lowercase hex chars from random_bytes(8). */
    public static function generate(): self;
}

final class RequestRecord implements \Symfony\Contracts\Service\ResetInterface
{
    public function start(RequestId $id, float $startedAt): void;
    public function id(): ?RequestId;                  // null outside a request
    public function countFlightSourceCall(): void;
    public function note(string $key, int|string $value): void;
    /**
     * @param array<string, string> $input
     * @return array{useCase: string, status: int, durationMs: int, flightSourceCalls: int, input: array<string, string>, ...<string, int|string>}
     */
    public function closingContext(string $useCase, int $status, array $input, float $endedAt): array;
    public function reset(): void;
}

final readonly class RequestIdSubscriber implements EventSubscriberInterface
{
    public function __construct(private RequestRecord $record);
    public static function getSubscribedEvents(): array; // REQUEST 512, RESPONSE -512
    public function onRequest(RequestEvent $event): void;   // main request only
    public function onResponse(ResponseEvent $event): void; // /api only
}

final readonly class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array; // EXCEPTION -64: after ErrorListener logs (0), before it renders (-128)
    /** /api only: {"error": …} with the HTTP exception's status and status text, else 500 "Something went wrong on our side." */
    public function onException(ExceptionEvent $event): void;
}

final readonly class ClosingLineSubscriber implements EventSubscriberInterface
{
    public function __construct(private RequestRecord $record, private LoggerInterface $logger);
    public static function getSubscribedEvents(): array; // TERMINATE
    /** "{useCase} ended: {status} in {durationMs} ms"; notice < 500, warning ≥ 500; /api only, once. */
    public function onTerminate(TerminateEvent $event): void;
}

final class CountingHttpClient implements HttpClientInterface
{
    use \Symfony\Component\HttpClient\DecoratorTrait;
    public function __construct(HttpClientInterface $inner, private RequestRecord $record);
    public function request(string $method, string $url, array $options = []): ResponseInterface;
}

final readonly class JsonLogFormatter
{
    public function __construct(private RequestRecord $record);
    /** One line, no newline: {"time","level","requestId"?,"message","context"?}; an exception as {class,message,file,line}. */
    public function __invoke(string $level, string $message, array $context, bool $prefixDate = true): string;
}
```

```php
// IgnavFlightSource: one constructor argument more, explicit in services.yaml
public function __construct(HttpClientInterface $http, string $apiKey,
    ?LoggerInterface $logger = null, ?RequestRecord $record = null);
```

```ts
// web/src/types.ts
export interface Failure { message: string; requestId: string | null }

// web/src/api.ts
export class ApiError extends Error {
  constructor(message: string, readonly requestId: string | null)
}
/** Any thrown value as a Failure: an ApiError keeps its id, anything else has none. */
export function failureOf(error: unknown): Failure
// get(): !ok → ApiError(errorMessageIn(body) ?? `${failure} (${status})`, header)
//        parse throws → ApiError(NOT_UNDERSTOOD, header)
```

## Call stack

```mermaid
sequenceDiagram
    participant K as HttpKernel
    participant RIS as RequestIdSubscriber
    participant RR as RequestRecord
    participant C as Controller
    participant AES as ApiExceptionSubscriber
    participant CLS as ClosingLineSubscriber
    participant L as logger + JsonLogFormatter

    K->>RIS: onRequest (main request)
    RIS->>RR: start(fromHeader(…) ?? generate(), microtime)
    K->>C: __invoke
    C->>RR: note(options | link), via adapters: countFlightSourceCall, note(bookingRefsDropped)
    alt uncaught exception
        K->>L: ErrorListener logs it (critical/error), requestId from RR
        K->>AES: onException → JsonResponse {"error"}
    end
    K->>RIS: onResponse: X-Request-Id header, requestId in a JSON error body
    K->>CLS: onTerminate
    CLS->>RR: closingContext(route ?? path, status, input, microtime)
    CLS->>L: notice/warning "{useCase} ended: …"
```

The input logged per use case is the query string's known keys only
(`date`, `direction`, `traveller`; `ref`), as strings, cut to 64 characters.

## Test plan

PHP (through the real container where wiring matters; `LogLines` reads the
JSON lines of `test.log` for one request id):

- `tests/Support/LogLines.php` — helper: `forRequest(string $id): list<JsonBody>`.
- `Infrastructure/Observability/RequestIdTest.php`
  - `test_a_valid_header_is_taken_as_is`
  - `test_a_header_too_short_too_long_or_with_other_characters_is_refused` (data provider: 7 and 65 chars, space, newline, `{`, empty, null)
  - `test_a_generated_id_is_16_lowercase_hex_and_differs_each_time`
- `Infrastructure/Observability/RequestRecordTest.php`
  - `test_the_closing_context_holds_use_case_status_input_calls_and_notes`
  - `test_duration_is_whole_milliseconds_from_start_to_end`
  - `test_reset_forgets_id_calls_and_notes`
- `Infrastructure/Observability/JsonLogFormatterTest.php`
  - `test_a_line_is_one_json_object_with_time_level_message_and_context`
  - `test_placeholders_are_filled_and_the_line_has_no_newline`
  - `test_the_request_id_is_there_during_a_request_and_absent_outside_one`
  - `test_an_exception_in_context_becomes_class_message_file_line`
- `Infrastructure/Observability/CountingHttpClientTest.php`
  - `test_each_request_counts_one_flight_source_call` (MockHttpClient inside)
  - `test_with_options_keeps_counting`
- `Infrastructure/Http/RequestIdTest.php` (WebTestCase, real container)
  - `test_every_api_answer_carries_a_request_id_header` (200, 400, 503)
  - `test_an_incoming_request_id_is_echoed` / `test_an_invalid_incoming_one_is_replaced`
  - `test_an_error_body_carries_the_same_request_id_as_the_header`
  - `test_a_success_body_is_unchanged` (no `requestId` key)
- `Infrastructure/Http/ApiErrorTest.php` (WebTestCase)
  - `test_an_unknown_api_path_answers_json_404_with_request_id`
  - `test_a_wrong_method_answers_json_405`
  - `test_an_uncaught_exception_answers_json_500_and_is_logged_with_the_id` (a `FlightPriceSource` double that throws `\LogicException`)
- `Infrastructure/Http/ClosingLineTest.php` (WebTestCase, reads `test.log`)
  - `test_a_search_writes_one_closing_line_with_input_options_and_calls` (MockHttpClient as `http_client`: 2 calls counted through `CountingHttpClient`)
  - `test_a_refused_search_still_writes_one_closing_line` (400, 0 calls)
  - `test_a_failed_search_writes_a_warning_closing_line` (503)
  - `test_a_dropped_booking_reference_is_counted` (an offer with `ignav_id` "not-a-ref")
  - `test_a_booking_link_writes_its_closing_line_with_link_and_calls` (fresh: 1 call; cached second request: 0)
  - `test_the_adapters_warning_carries_the_same_request_id` (unreadable JSON from ignav)
  - `test_no_api_key_is_ever_in_the_log` (scan the request's lines for the test key)
- `Infrastructure/Http/LoggerConfigurationTest.php` — threshold `notice` (index 2) and the formatter is `JsonLogFormatter`.
- Existing `SearchControllerTest`, `BookingLinkControllerTest` keep passing; their error assertions read `error` with `JsonBody` and are untouched.

Frontend (Vitest):

- `__tests__/api.spec.ts`
  - `an error answer throws ApiError with its message and the X-Request-Id header`
  - `an answer it cannot parse throws NOT_UNDERSTOOD with the header's id`
  - `an answer without the header gives requestId null`
  - `failureOf keeps an ApiError's id and gives null for any other error`
- `__tests__/bookingPage.spec.ts`
  - `a failed fetch shows the message and the request id, escaped`
  - `a failure without request id shows no request id line`

Container test (`make smoke`, production images, no internet):

- `GET /api/search` with `X-Request-Id: smoke-<random>` → the header comes
  back, and `logs php` holds a JSON line with that `requestId` and
  `"useCase":"search"`.

## Least confident decisions

1. **`test.log` in tests, stderr in production.** The tests read real JSON
   lines through the real formatter, but the output target differs; the
   smoke test is what proves stderr. Alternative: swap the logger for a
   collecting double, which would skip the formatter — the seam this feature
   is about.
2. **`CountingHttpClient` wired explicitly into both adapters**, not as a
   `decorates: http_client`. Existing tests replace `http_client` with a
   `MockHttpClient` after boot; a decorator of that id would be replaced with
   it and count nothing, while an explicit wrapper still wraps the mock.
3. **`IgnavFlightSource` gets an optional `?RequestRecord`**, like its
   optional logger: its unit tests stay as they are; the explicit
   `services.yaml` line and `test_a_dropped_booking_reference_is_counted`
   guard the wiring.
4. **Adding `requestId` to an error body after the fact** (decode, add,
   encode in `onResponse`) instead of controllers building error bodies with
   the id. One place, and it also covers the exception subscriber's bodies;
   it touches only `JsonResponse`s with status ≥ 400 and an `error` string.
5. **Notes are untyped `string => int|string`.** Three keys today
   (`options`, `link`, `bookingRefsDropped`); a typed record would be more
   code than the closing line it feeds.
6. **Route names `search` and `booking-link`** become the `useCase` values;
   a request no route matched logs its path.
