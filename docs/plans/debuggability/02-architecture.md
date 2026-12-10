# Architecture: debuggability, light

Gate 1: [`01-product.md`](01-product.md). Current state:
[`docs/architecture.md`](../../architecture.md) and the code on `main`
(c7e8e18).

## Fit

What exists today:

- One logger: `Symfony\Component\HttpKernel\Log\Logger`, replaced in
  `api/config/services.yaml` so warnings reach stderr (threshold `warning`,
  pinned by `LoggerConfigurationTest`). Plain text, no request id. No Monolog.
- Only the two ignav adapters log (warnings: HTTP errors, unreadable JSON,
  skipped offers, a failed booking-link call). A search or a booking-link
  fetch that works writes nothing.
- Controllers answer errors as `{"error": "…"}` (400, 502, 503). An uncaught
  exception gets Symfony's own error page, not that form.
- The frontend reads only the body: `api.ts` throws `Error(message)`; the
  search column and the booking tab show that message.
- Requests reach PHP through the host nginx (TLS, basic auth) and the
  container nginx (`docker/nginx/*.conf`), which passes every request header
  to PHP-FPM as `HTTP_*` already. PHP-FPM's stderr is the container's log:
  `docker compose -f compose.prod.yaml logs php` (`docs/deployment.md`).

What this feature adds, all in `Infrastructure` plus the frontend. The domain
and the application layer do not change.

```mermaid
flowchart LR
    subgraph web["web/ — Vue 3"]
        Api["api.ts<br/>reads X-Request-Id"]
        Err["error line + request id<br/>(search column, booking tab)"]
    end

    subgraph api["api/ — Symfony"]
        subgraph obs["Infrastructure/Observability (new)"]
            Rec["RequestRecord<br/>id, start, flight-source calls, notes"]
            Life["request listener<br/>take or make the id;<br/>header + error body"]
            Close["closing line<br/>(kernel.terminate)"]
            ApiErr["/api exception → JSON error"]
            Count["counting HTTP client<br/>(decorates http_client)"]
            Fmt["JSON log formatter"]
        end
        Log["logger (HttpKernel Logger)<br/>threshold notice, JSON"]
        subgraph http["Infrastructure/Http"]
            SC["SearchController"]
            BC["BookingLinkController"]
        end
        subgraph src["Infrastructure/Source"]
            IF["IgnavFlightSource"]
            IB["IgnavBookingLinkSource"]
        end
    end

    Api --> SC
    Api --> BC
    Api --> Err
    Life --> Rec
    Close --> Rec
    Close --> Log
    ApiErr --> Log
    Count --> Rec
    Fmt --> Rec
    Log --> Fmt
    SC -- "notes options" --> Rec
    BC -- "notes outcome" --> Rec
    IF -- "notes dropped refs" --> Rec
    IF --> Count
    IB --> Count
    IF --> Log
    IB --> Log
```

## Domain map

No change. Observability is part of no context; it sits in
`Infrastructure` and sees requests, not trips. **Layer rule 2 stays as it
is: the application layer does not log.** The closing line is written at the
edge, where the request's start, end and status are known; the handler needs
no logger for that. (`docs/architecture.md`, *Layers*, says item 4 decides:
this is that decision.)

## Endpoints

No new endpoints. Every answer from `/api/*` changes in two ways:

- **Header `X-Request-Id: <id>`** on every answer, success or error.
- **Error bodies** become `{"error": "…", "requestId": "<id>"}`, for the
  existing 400/502/503 answers and for any uncaught exception, which now
  answers in that same form (500, or the status of an HTTP exception such as
  404/405) instead of Symfony's error page.

Success bodies do not change.

## Data

None stored. The request id and the closing line live only in the log; logs
stay where they are today (the `php` container's stderr, kept by Docker).

**Request id.** Taken from an incoming `X-Request-Id` header when it is
8–64 characters of `[A-Za-z0-9._-]`; otherwise made: 16 lowercase hex
characters (64 random bits). Short enough to read out, and not mistaken for a
booking reference (32 hex). Anything else in the header is ignored, so a
client cannot write into the log through it.

**Log line.** One JSON object per line on stderr:

```json
{"time":"2026-12-10T14:02:11.412Z","level":"notice","requestId":"9b3f6e02d1c84a55","message":"booking-link ended: 502 in 412 ms","context":{"useCase":"booking-link","status":502,"durationMs":412,"flightSourceCalls":1,"input":{"ref":"3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1"}}}
```

- `time` UTC with milliseconds; `level` PSR-3; `requestId` absent outside a
  request (console); `message` with its `{placeholders}` filled in; `context`
  the rest, an exception as `{class, message, file, line}`.

**Closing line**, one per `/api` request, however it ends (written on
`kernel.terminate`):

| Field | Search | Booking link |
|---|---|---|
| `useCase` | `search` | `booking-link` (the route name; the path when no route matched) |
| `input` | `date`, `direction`, `traveller` | `ref` |
| `status` | HTTP status | HTTP status |
| `durationMs` | from the first listener to the response | same |
| `flightSourceCalls` | outgoing HTTP requests made | same (0 on a cache hit) |
| notes | `options` shown; `bookingRefsDropped` when > 0 | `link`: `direct` or `none` |

Level `notice` below 500, `warning` from 500. The logger's threshold moves
from `warning` to `notice`: the closing lines get through, Symfony's own
`info` lines (a matched route, each outgoing request) stay out.

## Flow

```mermaid
sequenceDiagram
    participant UI as Vue (api.ts)
    participant L as request listener
    participant SC as SearchController
    participant F as IgnavFlightSource
    participant HC as counting HTTP client
    participant R as RequestRecord
    participant Log as logger (stderr, JSON)

    UI->>L: GET /api/search (X-Request-Id: maybe)
    L->>R: start(id taken or made, now)
    L->>SC: handle
    SC->>F: search(pairs, date) via the handler
    F->>HC: POST ignav × 2
    HC->>R: flightSourceCall() × 2
    F->>Log: warning lines, if any (with requestId)
    F->>R: note(bookingRefsDropped), if any
    SC->>R: note(options)
    SC-->>L: JSON
    L-->>UI: + X-Request-Id (+ requestId in an error body)
    Note over L,Log: kernel.terminate
    L->>Log: closing line (useCase, input, status, durationMs, flightSourceCalls, notes)
    UI->>UI: error? show message + request id
```

## Debugging & observability

This feature is that section. `docs/debugging.md` (new) covers: where the
logs are (local `make` and production `docker compose logs php`), finding a
request by its id (`… | grep <id>`, or `jq` on `requestId`), reading the
closing line, the monthly credit use from `flightSourceCalls`, and
reproducing locally (`make up` with the same query; `make smoke` runs the
production images). It also says that a deploy recreates the `php` container
and with it its log.

Measured in the php image (`/usr/local/etc/php-fpm.d/docker.conf`): PHP-FPM
passes the app's stderr through undecorated (`decorate_workers_output = no`),
cuts lines at 8192 bytes (`log_limit`), and writes its own access log to the
same stream in plain text. So the stream is mixed: `grep <id>` works as is,
`jq` needs `-R 'fromjson? // empty'`. The access log stays as it is.

## External

- ignav: unchanged; the counting client only counts what is sent.
- Env vars: none new. `IGNAV_API_KEY` is never logged (it travels in a
  header the counting client does not record).
- nginx: no change. The container nginx already passes `X-Request-Id` on;
  `docs/debugging.md` mentions that the host nginx may set one
  (`proxy_set_header X-Request-Id $request_id;`) so its access log and the
  app share the id. Optional, on the server, not in this repo.

## One-way doors

None. The header name, the id format and the log line's fields are read by
people and by `api.ts`, all in this repo; each can change later in one
commit. The only thing that cannot be fetched again is a log line lost when a
deploy recreates the container; keeping logs is out of scope (Gate 1), and
`docs/debugging.md` says so.

## Decisions

1. **No Monolog.** The existing `HttpKernel\Log\Logger` takes a formatter
   callable; a JSON formatter of ~40 lines does the job. Alternative: Monolog
   with its JSON formatter and processors — a new dependency and a bundle for
   one output stream.
2. **The closing line is written at the HTTP edge** (`kernel.terminate`), not
   by a decorator around the handler. It sees every ending, including a 400
   before the handler runs and a 503 from it, and covers the booking link,
   which has no handler. Alternative: a handler decorator, which would need
   logging in the application layer and still miss the controllers' 400s.
3. **One per-request `RequestRecord`** holds the id, the start time and the
   facts the closing line reports; controllers and the adapter add notes, the
   formatter reads the id. Reset between requests (`kernel.reset`).
   Alternative: request attributes, which the formatter and the HTTP client
   decorator cannot reach without the request stack.
4. **Flight-source calls counted by decorating `http_client`.** Every
   outgoing request today is to ignav; the adapters stay unchanged for it.
   Alternative: each adapter counts its own calls — two places to keep right.
5. **Threshold `notice`, closing lines at `notice`** (`warning` from 500).
   Keeps Symfony's per-request `info` lines out without channels.
   Alternative: `info`, with two or three framework lines per request.
6. **Errors under `/api` always answer JSON**, by one exception listener;
   the request listener adds `requestId` to every JSON error body and the
   header to every answer, so controllers do not change their error code.
7. **The frontend takes the id from the header**, not the body, so an
   answer it cannot parse still shows its id. `api.ts` throws an error that
   carries the message and the id (or none); the search column and the
   booking tab show both.
8. **`docs/debugging.md` is part of the feature**, checked by `make
   docs-check` like the other docs; `docs/architecture.md` gets the
   observability components and the updated flow.
