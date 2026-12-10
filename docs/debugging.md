# Debugging

How to find out what happened to one request, here or on the server. The
thread through it all is the **request id** ([glossary](glossary.md)): every
`/api` answer carries it in its `X-Request-Id` header, a failure on screen
shows it under the message ("Request id: …"), and every log line written
while the app handles that request carries it as `requestId`.

```mermaid
flowchart LR
    B["browser<br/>shows the id under a failure"]
    HN["host nginx<br/>TLS, basic auth"]
    CN["container nginx<br/>passes X-Request-Id on"]
    P["php-fpm + Symfony<br/>takes the id or makes one"]
    L["php container's log<br/>(stderr, kept by Docker)"]
    B -- "GET /api/…" --> HN --> CN --> P
    P -- "X-Request-Id" --> B
    P -- "JSON lines with requestId" --> L
```

## Where the logs are

The app writes its log to stderr, which is the `php` container's log. The
logger keeps `notice` and above; Symfony's own `info` lines (a matched route,
each outgoing request) stay out.

| Where | How to read it |
|---|---|
| Local (`make up`) | `docker compose logs --no-log-prefix php` |
| Production (on the server, in `/var/apps/flights`) | `docker compose -f compose.prod.yaml logs --no-log-prefix php` |
| Tests | `api/var/log/test.log` (the test env writes to a file, so tests read real lines back; it only grows, delete it when you like) |

What is in it today:

- **Warnings from the ignav adapters**: ignav answered an HTTP error or JSON
  that cannot be read, a route's answer had no itineraries, offers were
  skipped, a booking link could not be fetched.
- **Symfony's own errors**, written by its `ErrorListener` through the same
  logger: an uncaught exception (`critical` for a 500) or an HTTP error
  Symfony raised itself, such as an unknown path (404) or a wrong method
  (405) (`error`), with the exception as `{class, message, file, line}`.

## A log line

One JSON object per line:

```json
{"time":"2026-12-10T14:02:11.412Z","level":"warning","requestId":"9b3f6e02d1c84a55","message":"ignav HTTP error fetching flights (AMS→HEL, 2026-10-29): HTTP 500 returned for \"https://ignav.com/api/fares/one-way\".","context":{"from":"AMS","to":"HEL","date":"2026-10-29","reason":"HTTP 500 returned for \"https://ignav.com/api/fares/one-way\"."}}
```

- `time`: UTC, with milliseconds.
- `level`: `notice`, `warning`, `error`, `critical`, … (PSR-3).
- `requestId`: the request's id; absent outside a request (a console
  command).
- `message`: with its `{placeholders}` filled in from the context.
- `context`: the rest, as data; absent when there is none.

The `IGNAV_API_KEY` never reaches the log. It travels in the `X-Api-Key`
header, never in the URL, and the adapters do not log headers. An error body
from ignav could echo it, and Symfony's HTTP client copies a JSON error
body's `title` and `detail` into the exception's message; so for an HTTP
error the adapters log only the status and the endpoint (`HTTP 401 returned
for "https://ignav.com/api/fares/one-way".`, `IgnavFailureReason`), never
that message. A transport error (`Could not resolve host: ignav.com`) or JSON
that cannot be read (`Syntax error`) keeps its own message, which holds no
part of ignav's answer.

## Find a request by its id

Take the id from the screen (one click selects it) or from the answer's
`X-Request-Id` header, then:

```bash
docker compose -f compose.prod.yaml logs --no-log-prefix php | grep 9b3f6e02d1c84a55
```

The stream is **mixed**: PHP-FPM writes its own access log and notices to the
same stream, in plain text. `grep` works as it is; `jq` needs to skip the
lines that are not JSON:

```bash
docker compose -f compose.prod.yaml logs --no-log-prefix php \
  | jq -R 'fromjson? // empty | select(.requestId == "9b3f6e02d1c84a55")'

# every warning and worse of the last day
docker compose -f compose.prod.yaml logs --no-log-prefix --since 24h php \
  | jq -R 'fromjson? // empty | select(.level != "notice")'
```

`--no-log-prefix` matters: without it each line starts with `php-1  | ` and
is no longer JSON. PHP-FPM cuts a line at 8192 bytes (`log_limit`); a cut
line is not JSON, so `jq` skips it, while `grep` still finds it.

**Two kinds of 32 hex.** The app makes ids of 16 lowercase hex characters.
When something in front sends a valid `X-Request-Id`, the app takes that
instead, so the same id runs end to end. The host nginx can do so with
`proxy_set_header X-Request-Id $request_id;` (optional, on the server, not in
this repo), and then its access log and the app's lines share the id. nginx's
`$request_id` is **32 lowercase hex: the same shape as a booking reference**
(the `ref` of `/api/booking-link`, ignav's `ignav_id`). In such a log, check
which one a 32-hex string is: the request id is the `requestId` field, a
booking reference is in the `ref` context or the URL.

## A deploy wipes the log

Docker keeps a container's log only as long as the container. A deploy (a new
`TAG`) or a change to `app.env` recreates the `php` container, and its log
goes with it. Nothing else keeps logs (out of scope for now). When a problem
needs looking into, save the log **before** deploying:

```bash
docker compose -f compose.prod.yaml logs --no-log-prefix php > ~/php-$(date +%F-%H%M).log
```

## Reproduce locally

- **The same request, locally**: `make up`, then send it with an id of your
  own, so its lines are easy to find:

  ```bash
  curl -s -H 'X-Request-Id: local-test-1' \
    'http://localhost:8080/api/search?date=2027-01-15&direction=nl-fi&traveller=default'
  docker compose logs --no-log-prefix php | grep local-test-1
  ```

  A real search needs `IGNAV_API_KEY` in `api/.env.local` and spends two of
  the 1,000 ignav requests a month (one per route); without a key the search
  answers 503 "Flight search is not configured" and costs nothing.
- **The production images**: `make smoke` builds them and runs them without
  internet; one of its checks sends an `X-Request-Id` through nginx and finds
  it in a JSON line of `logs php`.
- **In a test**: through the real container (`WebTestCase`) with ignav
  replaced by a `MockHttpClient` as `http_client`, and the lines read back
  with `App\Tests\Support\LogLines` (`LogLines::from($container)` before the
  request, `forRequest($id)` after it).
