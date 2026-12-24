# ADR-0009: The route travels in one versioned format, in the address

**Status:** Accepted
**Date:** 2026-12-23
**Deciders:** owner (Gate 2 of `plans/your-own-route/`)

## Context
The flight finder becomes personal: you set up your own route once (origin
airports, destination airports, conditions, exceptions per airport pair)
instead of the demo route that was code. There is no database and no account
(roadmap), so the route has to live with the user: in a bookmark and on the
device. The backend must decide what you see from the route, never trust the
frontend, and a search that went wrong must be reproducible from the log.

## Decision
One route format everywhere, version 1: readable JSON, URL-encoded in the
address as `?route=`, the same string in localStorage (key
`frequent-flyer.route`) and in the API's `route` parameter of
`GET /api/search`. The closing line logs it as sent, so a logged route can be
pasted into the address.

```json
{"v":1,"from":["AMS"],"to":["HEL","TKU"],
 "conditions":{"airlines":["AY","SK","KL"],"maxStops":1,"maxConnectionMinutes":120,"connectVia":["ARN","CPH"],
   "ab":{"leaveFrom":null,"arriveBy":null},"ba":{"leaveFrom":null,"arriveBy":null}},
 "exceptions":[{"pair":["AMS","HEL"],"conditions":{"maxStops":0,"ab":{"arriveBy":"21:00"},"ba":{"leaveFrom":"12:00"}}}]}
```

That is the default route: today's demo route, written as a route. Rules of
the format:

- `from` and `to`: 1–3 known airports each (IATA codes), no duplicates, no
  airport on both sides. Direction `ab` flies from `from` to `to`, `ba` back;
  the API's `direction` takes `ab` or `ba`.
- `conditions`: every key present; a time is `"HH:MM"` or `null` for no limit.
- An exception's `pair` is `[an airport of from, an airport of to]` and holds
  for both directions, at most one per pair. Its `conditions` has the same
  keys, each optional: absent means "as the route", `null` means "no limit"
  for a time only; every other condition takes a value.
- Reading is strict: an unknown key, a missing key or a `v` other than 1 is
  refused, with a reason. A later change (an exception for one direction
  only) adds an optional key and raises `v`; a reader of version 2 still reads
  version 1.

Both sides check a route: the frontend before it opens a link, the backend at
the edge of every request (`RouteParser`: the shape; the domain constructors:
the meaning). One set of examples, valid and invalid with the reason word for
word, is checked in once at `contracts/route-examples.json` and read by both
test suites, so the two checkers cannot drift apart. The default route lives
in the frontend only (`DEFAULT_ROUTE` in `web/src/route.ts`); the backend has
no route of its own and answers 400 without one.

## Consequences
- A bookmark is the route: it keeps working as long as version 1 is read, so
  the format is a one-way door; the localStorage key is one too.
- A search costs one flight source call per airport pair of the route in the
  leg's direction: 3 × 2 airports is 6 calls a leg.
- The default route is 350 characters, about 630 URL-encoded in the address;
  the largest valid route (3 × 2 airports, six exceptions, every condition
  at its longest) is 1746 characters. The closing line keeps a route whole
  up to 2048 bytes, its own limit above the 1024 of any other text, so every
  valid route can be pasted back from the log; a longer one is cut, marked
  `…[cut: N bytes]`, and cannot be pasted as it is.
- A reworded reason is a change in three places: backend, frontend and the
  shared examples.
- Alternatives rejected (Gate 2): base64 (unreadable bookmarks and log lines),
  separate query parameters per condition (exceptions do not fit), a
  `GET /api/route` check endpoint as the only checker (an extra call on every
  load).
