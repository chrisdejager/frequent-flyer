# Slice 4: every error under /api answers JSON with its request id

Plan: `../04-slices.md`, slice 4; Gate 3 (`../03-program-design.md`):
*Files* (`ApiExceptionSubscriber`, the error-body part of
`RequestIdSubscriber`), *Types & signatures* (`ApiExceptionSubscriber`,
`RequestIdSubscriber::onResponse`), *Call stack* (`alt uncaught exception`:
`ErrorListener` logs, `ApiExceptionSubscriber` answers, `onResponse` adds
`requestId`), *Test plan* (`ApiErrorTest`, the body tests of
`Http/RequestIdTest`), *Least confident decisions* 4 (the id added to an
error body after the fact). Gate 2 (`../02-architecture.md`): *Endpoints*
(error bodies `{"error", "requestId"}`, also for an uncaught exception, 500
or the HTTP exception's status), decision 6 (errors under `/api` always
answer JSON, by one exception listener). Gate 1 (`../01-product.md`): items
2 and 3, and the 7 open items.

## Steps

- [x] `ApiErrorTest` first (red: 7 of 8, Symfony's HTML page for each
  error under `/api`), then
  `api/src/Infrastructure/Observability/ApiExceptionSubscriber.php`
  (`kernel.exception` at -64, `/api/` only: an HTTP exception keeps its
  status and headers, with its status text as `error`; anything else 500
  "Something went wrong on our side.") and the body step in
  `RequestIdSubscriber::onResponse` (`addToErrorBody()`: a `JsonResponse` of
  400 or more whose body has an `error` string gets `requestId` last) —
  2026-12-10
- [x] The body tests of `Http/RequestIdTest`:
  `test_an_error_body_carries_the_same_request_id_as_the_header` (the
  controllers' 400 search, 503 search, 400 booking link, 502 booking link;
  the whole body compared) and `test_a_success_body_is_unchanged` (a search,
  a booking link without a direct one). Red with the `addToErrorBody()` call
  commented out: the 4 error cases fail; restored, green — 2026-12-10
- [x] `RequestIdSubscriberTest` and `ApiExceptionSubscriberTest` (unit): the
  priorities, and the answers no request of the app gives (a 200 or 399 with
  an `error` key, a plain `Response`, a JSON error without an `error`
  string, a list or a string body; an HTTP status without a text) —
  2026-12-10
- [x] `web/src/__tests__/api.spec.ts`: the error answer's fixture is the
  server's form now (`{error, requestId}`), and a case per status (400, 503,
  404, 500) that the screen gets the server's message and the header's id.
  No frontend code changed — 2026-12-10
- [x] Docs: `docs/architecture.md`, *Components* (`ApiExceptionSubscriber`,
  `RequestIdSubscriber`'s body step) and a new *Errors* section under *Main
  flow* (the error form, the controllers' errors, the listener order, what a
  500 body never holds, a sequence diagram of an uncaught exception);
  `docs/debugging.md`, the intro (the id in error bodies) and *A 500 and its
  logged exception* (the answer, the `critical` line and the closing line
  under the same id, how to get the trace, the other errors Symfony raises);
  `docs/glossary.md`, *request id*: error bodies carry it, code name
  `requestId` — 2026-12-10

## Decisions

- **No branch for `RequestExceptionInterface`.** A first version mapped
  Symfony's request exceptions (`?date[]=…` makes `getString()` throw a
  `BadRequestException`) to 400, as Symfony's page does. Infection found the
  branch not covered although the 400 test passed: `HttpKernel::handle()`
  already wraps such an exception in a `BadRequestHttpException` before
  `kernel.exception`. The branch was removed;
  `test_a_query_value_that_is_not_a_string_answers_json_400` keeps the 400.
- **Status text, not the exception's message, for an HTTP exception.**
  Symfony's 404 message holds the URL (`No route found for "GET
  http://…/api/nope"`), its 405 message the allowed methods; the status
  text is safe and the same for every such answer. An HTTP status without a
  text (none today) gets "Something went wrong."; a 500 gets "Something
  went wrong on our side." (Gate 3).
- **The HTTP exception's headers stay**: a 405 keeps `Allow: GET`, as
  Symfony's own page had it. HttpKernel only copies them onto a response
  that is not an error yet, so the subscriber passes them itself.
- **Priority -64**, as Gate 3: after `ErrorListener::logKernelException`
  (0), which logs the exception and maps a `#[WithHttpStatus]` one to its
  HTTP exception, and before `ErrorListener::onKernelException` (-128),
  which renders the page in a sub-request. Measured with `bin/console
  debug:event-dispatcher kernel.exception` in test and prod; the only other
  listener, `RouterListener` at -64, acts only for an app without routes.
  Hand mutations: at -200 the subscriber never runs (7 of 8 `ApiErrorTest`
  cases fail: HTML); at 10 it answers before the exception is logged (the
  two 500 cases fail: no `critical` line). Restored.
- **No sub-request under `/api` any more**: the subscriber sets the
  response, which stops propagation before `ErrorListener` renders. The
  request still writes exactly one closing line
  (`test_symfonys_error_page_is_rendered_no_more_under_api`, and the 500
  case). Outside `/api` Symfony's page stays
  (`test_an_error_outside_api_keeps_symfonys_page`).
- **Debug on or off gives the same body**: the subscriber does not read
  `kernel.debug`. The tests run with debug on (the test env), where
  Symfony's page would show the trace. Prod was checked by hand, not by a
  test: a script booted `App\Kernel('prod', false)` and handled a request
  whose controller threw a `LogicException` with an ignav-like message and a
  path, and an unknown `/api/nope`: `500 application/json
  {"error":"Something went wrong on our side.","requestId":"…"}` and `404
  application/json {"error":"Not Found","requestId":"…"}`, the exception in a
  JSON `critical` line under that id. A test with `debug => false` was left
  out on purpose: a non-debug container is never checked for freshness, so
  it would go stale after any config change. (The local `api/var/cache/prod`
  was such a stale container, from before slice 2: the first run gave
  Symfony's HTML page and plain-text log lines. It was deleted; it is a
  build cache, and the production images build their own.)
- **The frontend did not change.** `errorMessageIn()` reads `error` and
  ignores other keys, and the id still comes from the header (slice 1). A
  500 now shows "Something went wrong on our side." where it showed "Search
  failed (500)".
- Tests beyond Gate 3's list, each to close a seam or kill a mutant:
  `test_a_query_value_that_is_not_a_string_answers_json_400`,
  `test_symfonys_error_page_is_rendered_no_more_under_api`,
  `test_an_error_outside_api_keeps_symfonys_page`, the `\TypeError` case of
  the 500 test, the unit tests above, the `api.spec.ts` cases.

## How it was proven

- Red first: `ApiErrorTest` 7 of 8 (HTML, not JSON); the body tests of
  `Http/RequestIdTest` 4 of 4 error cases with the body step switched off.
- Infection on `ApiExceptionSubscriber.php` and `RequestIdSubscriber.php`
  (`--filter`, fresh `make coverage`): first 55 mutants, 1 not covered (the
  `RequestExceptionInterface` branch, removed, see *Decisions*); then 54
  mutants, 54 killed, MSI 100%.
- Hand mutations on the priority (-200, 10), see *Decisions*.
- The prod check by hand, see *Decisions*.
- Fast checks: `make phpstan` clean; `make typecheck` clean; `make
  docs-check` 27 of 27 Mermaid blocks parse; `tests/Infrastructure` 221
  tests OK; `api.spec.ts` 19 passed.
- New files are marked intent-to-add (`git add -N`), so `tools/mutation.sh`
  sees them.
- Review of 31cfe0a (with a pass over the whole feature): approved, nothing
  to fix in code.
- Full run on the final working tree (31cfe0a plus the coordinator's
  uncommitted status-doc edits), `origin/main` fetched (merge base
  `c7e8e18`): `make test` → PHP 318 tests, 907 assertions OK; frontend 184
  passed (10 files). `make quality` → PHPStan clean; CRAP: all 132 methods
  below 10; mutation: 601 src lines changed, 214 mutants, 0 surviving, MSI
  100%; `vue-tsc` clean; 27 of 27 Mermaid blocks in 80 files parse. Smoke
  (cloud stand-in, real `scripts/smoke-test.sh`): all 12 checks passed,
  including the echoed `X-Request-Id` and the search's closing line in
  `logs php`.

## Final review: the 7 open items of `01-product.md`

Open items: 7 → 0.

1. **A failure on screen gives nothing to find its log lines by** — closed
   (slice 1). The search column and the booking tab show "Request id: …"
   under the message: `LegColumn.spec.ts`, `App.spec.ts`,
   `bookingPage.spec.ts`; `api.spec.ts` (the id from the header, also for an
   answer not understood).
2. **The server's answers can't be tied to the log lines they wrote** —
   closed (slices 1, 2, 4). Every `/api` answer has `X-Request-Id`
   (`Http/RequestIdTest`, 200/400/404/405/503), every error body the
   same id as `requestId` (`Http/RequestIdTest`, `ApiErrorTest`), and every
   log line of that request carries it (`JsonLogFormatterTest`,
   `LoggerConfigurationTest`, `ClosingLineTest`, the logged exception in
   `ApiErrorTest`; in the production images the smoke check).
3. **An unexpected server error answers in a different form, without
   anything to find it by** — closed (slice 4). `ApiErrorTest`: 404, 405,
   400 and 500 answer `{"error", "requestId"}` as JSON, and the 500 is
   logged `critical` with the exception under that id; the prod check by
   hand (see *Decisions*).
4. **Log lines are free text** — closed (slice 2). One JSON object per line
   with `requestId`: `JsonLogFormatterTest`, `LoggerConfigurationTest`,
   `LogLines::forRequest()` (fails a test on a line that is not JSON), the
   smoke check on `logs php`.
5. **A search that works leaves no trace** — closed (slice 3). Its closing
   line holds the input, `options`, `flightSourceCalls` and `durationMs`:
   `ClosingLineTest` (`test_a_search_writes_one_closing_line_…`), the smoke
   check. The carried-over dropped booking reference:
   `test_a_dropped_booking_reference_is_counted`.
6. **Fetching a booking link leaves no trace, and no single line says how it
   ended** — closed (slice 3). `ClosingLineTest`: `direct`, `none`, a 502,
   and a cached link at 0 calls.
7. **No page says how to find a request and reproduce a problem locally** —
   closed (slices 2–4). `docs/debugging.md`: where the logs are, a log line,
   the closing line, a 500 and its logged exception, monthly credit use,
   find a request by its id, a deploy wipes the log, reproduce locally;
   linked from `AGENTS.md` and `docs/deployment.md`; parsed by `make
   docs-check`.

Still open, outside the 7 items: Symfony's `error` line for a 404 holds
the whole URL twice (message and `context.exception.message`), so a path
longer than about 4 KB makes a line past PHP-FPM's 8192 bytes, cut into
invalid JSON (measured: 20,515 bytes for the 5,000-character path of
`test_a_long_path_no_route_matched_is_cut_like_the_input`). `grep` on the
id still finds it; `jq` skips it. The closing line was cut in slice 3; this
line is Symfony's and not this slice's change.

## Deviations from Gate 3

- `ApiExceptionSubscriber::UNEXPECTED` and `UNKNOWN_STATUS` are untyped
  `public const` (PHP `>=8.2` in `composer.json`, as `RequestId::HEADER`).
  *Resolved 2026-12-10*: `public const string` (*Owner follow-ups*).
- An HTTP status without a status text answers "Something went wrong."
  (Gate 3 names only the status text and the 500 message).
- The HTTP exception's headers are kept (`Allow` on a 405); Gate 3 does not
  mention them.
- Extra tests, listed under *Decisions*; `ApiExceptionSubscriberTest` is not
  in Gate 3's list.

## Owner follow-ups (2026-12-10)

- **PHP 8.4 at minimum** (`00-status.md`, open question 5): `api/composer.json`
  requires `php >=8.4`; `composer.lock` refreshed with `composer update
  --lock` in the php container: only `content-hash` and `platform.php`
  changed, no package moved. No `config.platform` and no PHPStan
  `phpVersion` needed: PHPStan reads the minimum from `composer.json`.
  `RequestId::HEADER`, `ApiExceptionSubscriber::UNEXPECTED` and
  `UNKNOWN_STATUS` are `public const string`, as Gate 3 has them. The other
  constants in `api/src`, `api/tests` and `api/tools` are private and
  untyped by the codebase's habit, not a Gate 3 shape; left as they are.
- **`bookingRefsDropped` counts every offer without a booking reference**
  (open question 2): see slice 3's log, *Owner follow-up*.
- Full run on the final working tree (`2004a2a` plus these follow-ups),
  `origin/main` fetched (merge base `c7e8e18`): `make test` → PHP 325 tests,
  938 assertions OK; frontend 184 passed (10 files). `make quality` →
  PHPStan clean; CRAP: all 132 methods below 10; mutation: 600 src lines
  changed, 213 mutants, 0 surviving, MSI 100%; `vue-tsc` clean; 27 of 27
  Mermaid blocks in 80 files parse. Smoke (cloud stand-in, real
  `scripts/smoke-test.sh`, the prod php image rebuilt with `composer
  install` from the new lock): all 12 checks passed. `make audit` (network):
  no advisories in `composer.lock` or either `package-lock.json`.
