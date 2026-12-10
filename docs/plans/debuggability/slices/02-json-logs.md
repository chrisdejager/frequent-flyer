# Slice 2: every log line is JSON and carries the request id

Plan: `../04-slices.md`, slice 2; Gate 3 (`../03-program-design.md`):
*Files* (`JsonLogFormatter`, `services.yaml`'s logger and `when@test`,
`scripts/smoke-test.sh`, `docs/debugging.md`, `LoggerConfigurationTest`),
*Types & signatures* (`JsonLogFormatter`), *Call stack* (the logger reads the
id through the formatter from `RequestRecord`), *Test plan*
(`JsonLogFormatterTest`, `LoggerConfigurationTest`, `LogLines`,
`test_the_adapters_warning_carries_the_same_request_id`,
`test_no_api_key_is_ever_in_the_log`, the smoke check), *Least confident
decisions* 1 (`test.log` in tests, stderr in production). Gate 2
(`../02-architecture.md`): *Data* (the log line), *Debugging &
observability* (what `debugging.md` covers; the mixed PHP-FPM stream),
*External* (the key is never logged; the host nginx's `$request_id`),
*One-way doors* (a deploy loses the log), decisions 1 (no Monolog) and 5
(threshold `notice`).

## Steps

- [x] `JsonLogFormatterTest` first, then
  `api/src/Infrastructure/Observability/JsonLogFormatter.php`: `time` (UTC,
  ms), `level`, `requestId` (from `RequestRecord`, absent outside a request),
  `message` with its placeholders filled, `context` (absent when empty); an
  exception as `{class, message, file, line}`, a date as RFC 3339 with ms, a
  `Stringable` as its text, another object as `[object Class]`, arrays
  recursively; never throws (partial output: a bad byte becomes U+FFFD, INF
  0) — 2026-12-10
- [x] `LoggerConfigurationTest` (rewritten), `ClosingLineTest` (the two tests
  of this slice) and `tests/Support/LogLines.php` first (red: 6 of 6, no
  `app.log_output`), then `api/config/services.yaml`: parameter
  `app.log_output` (`php://stderr`; `%kernel.logs_dir%/test.log` under
  `when@test`), logger `$minLevel: 'notice'`, `$output:
  '%app.log_output%'`, `$formatter: '@…\JsonLogFormatter'`;
  `tests/bootstrap.php` makes `var/log` (the logger cannot open the file
  without it) — 2026-12-10
- [x] `scripts/smoke-test.sh`: a booking-link request through nginx with
  `X-Request-Id: smoke-<random>`; the header comes back, and a line of `logs
  php` parses as JSON with that `requestId` (checked by `php` in the php
  container, up to 5 s for PHP-FPM to pass the line on) — 2026-12-10
- [x] Docs: `docs/debugging.md` (new: where the logs are, a log line, find a
  request by its id, `jq` on the mixed stream, the two kinds of 32 hex, a
  deploy wipes the log, reproduce locally); a link from `docs/deployment.md`
  (*On the server*) and `AGENTS.md` (*Read this first*);
  `docs/architecture.md`, *Components* (the logger, `JsonLogFormatter`, the
  adapters' arrows to the logger, a paragraph) — 2026-12-10

## Decisions

- **One logger definition, its output a parameter.** Gate 3 puts the
  test env's `$output` in `when@test`; redefining `logger:` there would
  replace the whole definition, so the test env would no longer check the
  production one (threshold, formatter). The parameter `app.log_output` is
  the only thing `when@test` changes, and `LogLines::from()` reads the same
  parameter to find the file.
- **`LogLines` reads only what was written since it was made**
  (`LogLines::from($container)` before the request, `forRequest($id)` or
  `text()` after). `test.log` only grows, Infection runs the suite many times
  over, and parallel threads write to the same file; an offset keeps each
  read small and its own. `forRequest()` takes the lines with
  `"requestId":"<id>"` and fails the test if one of them is not JSON.
- **The smoke check uses a booking link, not a search.** Gate 3's check
  reads `"useCase":"search"`, a field of the closing line (slice 3). Without
  it a search with the smoke env's empty key writes no line; a booking link
  asks ignav, fails without internet (DNS) and the adapter logs a warning,
  which carries the id. Slice 3 can add Gate 3's search check next to it.
- **`test_no_api_key_is_ever_in_the_log` makes ignav echo the key** in its
  error body (`{"detail": "Invalid API key <key>"}`), for a search (500 and
  401) and a booking link (500), with a random key per run. It asserts the
  key was sent (so it could have leaked), the failure was logged under the
  request's id, and nothing written to the log during the test holds the
  key.
- **`LoggerConfigurationTest` is a `KernelTestCase` now**, with two tests:
  the formatter closure's `$this` is a `JsonLogFormatter` (reflection, as
  before, but on `formatter` instead of `minLevelIndex`), and behaviour
  through the real logger: with the container's `RequestRecord` started,
  `info` is not in the log, `notice` and `warning` are, as JSON with the id.
  That second test also closes the seam between the subscriber's record and
  the formatter's: one shared service.
- `ClosingLineTest` is Gate 3's file for these two tests; slice 3 adds the
  closing-line tests to it.

## How it was proven

- Red first: `ClosingLineTest` and `LoggerConfigurationTest` 6 of 6 (no
  parameter `app.log_output`), then 6 of 6 "Unable to open
  /app/var/log/test.log" until `tests/bootstrap.php` made the directory.
  `JsonLogFormatterTest` was written before the class but first run with it.
- Hand mutations, each restored (no diff left):
  `$minLevel: 'warning'` or `'info'` fails
  `test_notice_and_above_reach_the_log_…`; without `$formatter` both
  `LoggerConfigurationTest` tests and all four `ClosingLineTest` cases fail;
  appending `$this->apiKey` to the booking-link warning's `reason` fails
  `test_no_api_key_is_ever_in_the_log` ("a booking link").
- Infection on `JsonLogFormatter.php` (`--filter`, on a fresh `make
  coverage`): 48 mutants, 48 killed. Two survived a first run and were
  removed from the code, not ignored: the unused `$prefixDate = true`
  default, and a `(string)` cast before `strtr()`, which converts the
  values itself.
- Smoke, through the cloud stand-in (php from the real Dockerfile, nginx
  with the session's CA, then the real `scripts/smoke-test.sh`): all checks
  pass, including "X-Request-Id … echoed through nginx" and "a JSON line in
  logs php carries request id …". With `$formatter` removed from
  `services.yaml` the second one fails; restored, rebuilt, passes. A look at
  the stream: PHP-FPM's `NOTICE` lines and access log in plain text, the
  app's warning as one JSON line with `"requestId":"peek-12345678"`.
- Fast checks: `make phpstan` clean; `make docs-check` 26 of 26 Mermaid
  blocks parse; `tests/Infrastructure` + `tests/Support` 168 tests OK;
  `make crap` all 115 methods below 10.
- New files are marked intent-to-add (`git add -N`), so `tools/mutation.sh`
  sees them.

## Deviations from Gate 3

- `JsonLogFormatter::__invoke()` has no `bool $prefixDate = true`: the
  logger passes it only when it has no output of its own (it always has
  one here), PHP allows the extra argument, and an unused default is a
  mutant no test can kill.
- `when@test` sets the parameter `app.log_output`, not the logger's
  `$output` (see *Decisions*).
- `tests/bootstrap.php` creates `var/log` (not in Gate 3's files).
- The smoke check uses a booking link and the warning it logs, not a search
  and `"useCase":"search"` (see *Decisions*).
- `LogLines` has `from()` and `text()` beside Gate 3's `forRequest()`.
