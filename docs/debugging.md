# Debugging

How to find out what happened to one request, here or on the server. The
thread through it all is the **request id** ([glossary](glossary.md)): every
`/api` answer carries it in its `X-Request-Id` header, every error answer
also in its body (`{"error": "…", "requestId": "…"}`), a failure on screen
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

- **One closing line per `/api` request**: what was asked, how it ended,
  the ignav calls it spent and how long it took ([below](#the-closing-line)).
- **Warnings from the ignav adapters**: ignav answered an HTTP error or JSON
  that cannot be read, an airport pair's answer had no itineraries, offers
  were skipped, a booking link could not be fetched.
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

## The closing line

Every request under `/api` ends with one line, however it ended: results,
none, refused (400), failed (502, 503) or an uncaught exception (500). It is
written when the answer has been sent (`ClosingLineSubscriber`, on
`kernel.terminate`), so it is the request's last line:

```json
{"time":"2026-12-10T14:02:13.042Z","level":"notice","requestId":"9b3f6e02d1c84a55","message":"search ended: 200 in 1630 ms","context":{"useCase":"search","status":200,"durationMs":1630,"flightSourceCalls":2,"input":{"date":"2027-01-15","direction":"ab","traveller":"default","route":"{\"v\":1,\"from\":[\"AMS\"],\"to\":[\"HEL\",\"TKU\"],…}"},"pairs":2,"options":4}}
{"time":"2026-12-10T14:02:31.288Z","level":"warning","requestId":"5e693cdb3a38a6e9","message":"booking-link ended: 502 in 412 ms","context":{"useCase":"booking-link","status":502,"durationMs":412,"flightSourceCalls":1,"input":{"ref":"3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1"}}}
```

- `level`: `notice` below status 500, `warning` from 500, so a failure on
  our side shows up in `select(.level != "notice")`.
- `context.useCase`: `search` or `booking-link`, the route's name. A request
  no route matched (an unknown path, a wrong method) has its path instead,
  such as `/api/nope`, cut to 64 characters.
- `context.status`: the HTTP status of the answer.
- `context.durationMs`: whole milliseconds from the first thing the app did
  with the request until the answer was sent.
- `context.flightSourceCalls`: the HTTP requests sent to ignav, each counted
  as one credit, whatever ignav answered (`CountingHttpClient`). A search
  makes one per airport pair of its route in its direction (2 for the default
  route, see `pairs`), or 0 when it is refused or the key is empty; a booking link 1, or 0 when it came from the cache (half an hour per
  `ref`) or the `ref` was refused. A call is counted once the HTTP client
  accepts it, so one that never reached ignav (a DNS, connect or TLS
  failure) is counted too, and whether ignav bills a call it rejects with a
  4xx is not measured: during an outage the count errs on the high side.
- `context.input`: what was asked, only the query keys the use case reads,
  each cut to 64 characters: `date`, `direction`, `traveller` for a search
  (empty when missing), `ref` for a booking link; nothing else a client
  sends. A search's `route` has its own limit: it is kept whole up to 2048
  bytes (the largest valid route, 3 × 2 airports with six full exceptions,
  is 1746), so a failing search can be reproduced by pasting it into the
  address as `?route=` ([ADR-0009](adr/0009-route-in-the-address.md)). A
  longer one is not a valid route; it is cut and ends in `…[cut: N bytes]`,
  and cannot be pasted as it is (it is no longer valid JSON). An unmatched path has no input
  (`[]`).
- Notes, when they apply:
  - `pairs` (search, once the route was read): the airport pairs searched,
    next to `flightSourceCalls`, which should be the same unless the key is
    empty or the request failed.
  - `options` (search): the options in the answer, after the rules.
  - `bookingRefsDropped` (search, only when > 0): offers ignav sent that
    yield no booking reference (32 lowercase hex), whatever the reason:
    `ignav_id` missing, not a string or in another format, or the offer not
    an object. Counted shown or not: the rules may still filter them out,
    and any that become options have no Book button. One now and then is an
    odd offer; many at once mean ignav renamed, dropped or reformatted
    `ignav_id`.
  - `link` (booking link, on a 200): `direct` when the airline's own link was
    found, `none` when there is none.

What happened before the end is in the lines above it with the same
`requestId`: an adapter's warning names the airport pair and the reason,
Symfony's error line holds an uncaught exception.

## A 500 and its logged exception

Every error under `/api` answers in the app's own form, also one the app did
not expect; the answer says only what went wrong in general, the log says
what exactly. Say a bug throws a `TypeError` during a search:

```http
HTTP/1.1 500 Internal Server Error
Content-Type: application/json
X-Request-Id: 4c1d8e7a2b9f0e63

{"error":"Something went wrong on our side.","requestId":"4c1d8e7a2b9f0e63"}
```

The screen shows that message and "Request id: 4c1d8e7a2b9f0e63". The body
holds nothing of the exception, in production or with debug on: no message,
class, file, trace or path, and nothing ignav answered. Under that id the log
has the exception, written by Symfony's `ErrorListener` (`critical`), and then
the closing line (`warning`, as any 500):

```json
{"time":"2026-12-10T14:05:42.118Z","level":"critical","requestId":"4c1d8e7a2b9f0e63","message":"Uncaught PHP Exception TypeError: \"App\\Infrastructure\\Http\\SearchResultPresenter::cents(): Return value must be of type int, null returned\" at SearchResultPresenter.php line 57","context":{"exception":{"class":"TypeError","message":"App\\Infrastructure\\Http\\SearchResultPresenter::cents(): Return value must be of type int, null returned","file":"/app/src/Infrastructure/Http/SearchResultPresenter.php","line":57}}}
{"time":"2026-12-10T14:05:42.119Z","level":"warning","requestId":"4c1d8e7a2b9f0e63","message":"search ended: 500 in 1630 ms","context":{"useCase":"search","status":500,"durationMs":1630,"flightSourceCalls":2,"input":{"date":"2027-01-15","direction":"ab","traveller":"default","route":"{\"v\":1,\"from\":[\"AMS\"],\"to\":[\"HEL\",\"TKU\"],…}"},"pairs":2}}
```

`context.exception` gives the class, the message, and the file and line it
was thrown at; the log has no trace. For the trace, reproduce the request in
a test through the real container ([below](#reproduce-locally)) with
`$client->catchExceptions(false)`: the exception then reaches PHPUnit, which
prints it with its trace.

The other errors Symfony raises itself answer in the same form with their
status text, and are logged at `error`: an unknown path 404 `"Not Found"`, a
wrong method 405 `"Method Not Allowed"` (with an `Allow` header), a query
value that is not a string (`?date[]=…`) 400 `"Bad Request"`. The app's own
errors keep their message: 400 for invalid input, 502 for a booking link
that could not be fetched, 503 when ignav cannot be reached or the key is
missing.

## Monthly credit use

ignav allows 1,000 requests a month. The closing lines add them up. Two
things make the sum differ from ignav's own count: the log only goes back to
the last deploy ([below](#a-deploy-wipes-the-log)), which leaves out the
calls before it; and calls that never reached ignav are counted
(`flightSourceCalls` above), which adds calls during an outage:

```bash
# ignav calls since the first of this month
docker compose -f compose.prod.yaml logs --no-log-prefix --since "$(date +%Y-%m-01)" php \
  | jq -Rn '[inputs | fromjson? // empty | objects | .context.flightSourceCalls? // empty] | add // 0'

# the same per use case, with the number of requests
docker compose -f compose.prod.yaml logs --no-log-prefix --since "$(date +%Y-%m-01)" php \
  | jq -Rn '[inputs | fromjson? // empty | objects | .context | objects | select(.useCase)]
      | group_by(.useCase) | map({useCase: .[0].useCase, requests: length, calls: (map(.flightSourceCalls) | add)})'
```

`objects` skips the lines of the mixed stream that parse as JSON but are not
the app's (a bare number, say).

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
is no longer JSON. PHP-FPM cuts a line at 8192 bytes (`log_limit`), and a
cut line is not JSON, so the app keeps its lines shorter: a text longer than
1024 bytes (a search's `route`: 2048) is cut and ends in
`…[cut: <bytes> bytes]`, and a line still over
8000 bytes has `"context":{"cut":"left out: the line was <bytes> bytes"}`
instead of its context.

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
    --get --data-urlencode "route=$ROUTE" \
    'http://localhost:8080/api/search?date=2027-01-15&direction=ab&traveller=default'
  docker compose logs --no-log-prefix php | grep local-test-1
  ```

  with `ROUTE` the route as logged (`context.input.route`), or the default
  route from `contracts/route-examples.json`. A real search needs
  `IGNAV_API_KEY` in `api/.env.local` and spends one of the 1,000 ignav
  requests a month per airport pair (two for the default route); without a key the search
  answers 503 "Flight search is not configured" and costs nothing. Either way
  its closing line is the last line with that id.
- **The same route, in the app**: open
  `http://localhost:8080/?route=` followed by the logged route, URL-encoded
  (in the browser's console: `encodeURIComponent(route)`). The app opens
  that route, or says why it cannot read it, with the backend's reason.
- **The production images**: `make smoke` builds them and runs them without
  internet; its checks send an `X-Request-Id` through nginx and find it in
  a JSON line of `logs php`, once for a booking link and once in a search's
  closing line.
- **In a test**: through the real container (`WebTestCase`) with ignav
  replaced by a `MockHttpClient` as `http_client`, and the lines read back
  with `App\Tests\Support\LogLines` (`LogLines::from($container)` before the
  request, `forRequest($id)` after it).
