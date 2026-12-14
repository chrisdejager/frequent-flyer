# Slices: debuggability, light

Build order. Every slice ends in a working, testable state: `make test` and
`make quality` green, and the app searches the demo route as before.
Plans: [`01-product.md`](01-product.md), [`02-architecture.md`](02-architecture.md),
[`03-program-design.md`](03-program-design.md).

### 1. A failure on screen shows its request id (walking skeleton)
Every `/api` answer carries `X-Request-Id`, taken from the incoming header
when valid, else made; the search column and the booking tab show it under a
failure (Gate 1 item 1, half of item 2). `RequestId`, `RequestRecord` (id
only), `RequestIdSubscriber` (request + header), `ApiError`, `failureOf()`,
`Failure` in `LegState`, `LegColumn.vue`, `bookingPage.ts`.
Tests: `RequestIdTest` (unit), the header tests of `Http/RequestIdTest`,
the `api.spec.ts` and `bookingPage.spec.ts` cases.
Docs: glossary *request id*; architecture's components.
- Depends on: none

### 2. Every log line is JSON and carries the request id
Searching the log for an id finds that request's lines (items 2 and 4). The
logger gets `JsonLogFormatter` and threshold `notice`; tests read
`var/log/test.log` through `LogLines`; the adapters' warnings carry the id;
`make smoke` proves an id reaches a JSON line of `logs php` in the production
images.
Tests: `JsonLogFormatterTest`, `LoggerConfigurationTest`,
`test_the_adapters_warning_carries_the_same_request_id`,
`test_no_api_key_is_ever_in_the_log`, the smoke check.
Docs: `docs/debugging.md` is born (where the logs are, find a request by its
id, `jq` on a mixed stream, a deploy wipes the log, reproduce locally); a
link from `docs/deployment.md` and `AGENTS.md`; architecture.
- Depends on: 1

### 3. Each search and booking-link fetch writes one closing line
What was asked, how it ended, the ignav calls and the duration, however the
request ends (items 5 and 6, and the carried-over dropped booking reference).
`ClosingLineSubscriber`, `RequestRecord` (start, calls, notes,
`closingContext`), `CountingHttpClient` in both adapters, route names, the
controllers' and the adapter's notes.
Tests: `RequestRecordTest`, `CountingHttpClientTest`, `ClosingLineTest`.
Docs: `debugging.md` (reading the closing line, monthly credit use),
architecture's main flow.
- Depends on: 2

### 4. Every error under /api answers JSON with its request id
An unknown path, a wrong method or an uncaught exception answer in the app's
own error form; every error body carries `requestId` (items 2 and 3).
`ApiExceptionSubscriber`, the error-body part of `RequestIdSubscriber`.
Tests: `ApiErrorTest`, the body tests of `Http/RequestIdTest`.
Docs: architecture's *Errors*; `debugging.md` (a 500 and its logged
exception). Final review against the 7 open items of `01-product.md`.
- Depends on: 2 (the 500 test reads its logged line); changes
  `RequestIdSubscriber` after 1
