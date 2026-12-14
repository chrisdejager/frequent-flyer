# Product: debuggability, light

Roadmap phase 0, item 4. Baseline:
[`../../plans/way-of-working/baseline.md`](../../plans/way-of-working/baseline.md), section
*debuggability*. Open points carried over: the booking link with a bad key
that gives a generic error (roadmap, *Earlier plans*), and a booking
reference in another format that is dropped without a trace
([`history/rules-out-of-the-adapter/`](../../history/rules-out-of-the-adapter/00-status.md),
known gaps).

The user of this feature is whoever diagnoses a problem in the running app:
today the owner, later an agent working on the code. The traveller sees one
small change: a failure on screen now says which request it was.

## Problem

The owner: "When a search or a Book click fails, I see a red line and that's
it. To find out why, I open the server's log and guess which lines belong to
my click by the time on the clock. When a search works, the log says nothing
at all, so I can't tell afterwards what was searched, how many of my 1,000
monthly ignav calls it used, or whether it was slow. And there's no page that
tells me, or an agent, how to look any of this up."

## Success metric

**Open items this feature owns: 7 → 0**, counted against this list at the end
of the last slice:

1. A failure on screen (search column, booking tab) gives nothing to find its
   log lines by.
2. The server's answers, good or bad, can't be tied to the log lines they
   wrote.
3. An unexpected server error answers in a different form from the app's own
   errors, without anything to find it by.
4. Log lines are free text, so one request's lines can't be picked out or
   filtered reliably.
5. A search that works leaves no trace: not what was searched, not how many
   ignav calls it used, not how long it took.
6. Fetching a booking link leaves no trace when it works, and no single line
   that says how it ended when it fails.
7. There is no page that says how to find a request in the logs and how to
   reproduce a production problem locally.

The carried-over point, a booking reference in another format dropped
without a trace, is closed by item 5: the search's closing line counts it.

## Announcement — the blog post before the feature

Every request the app handles now has a request id. When something fails,
the screen shows it under the error message, one click to copy. Search the
server's log for that id and you get every line of that request and nothing
else. Each search and each booking-link fetch writes one line when it ends:
what was asked, how it ended, how many ignav calls it used and how long it
took, so the monthly credit use can be read straight from the log.
`docs/debugging.md` explains how to find a request, read its lines, and run
the same thing locally.

## Scope

**In:**
- A request id for every request to the app, shown on screen with every
  failure (search column, booking tab, "answer not understood"), and returned
  with every answer.
- Every log line carries the request id and is one structured record.
- One closing log line per search and per booking-link fetch: what was asked,
  how it ended, the number of ignav calls, the duration.
- Unexpected server errors answer in the app's own error form, with the
  request id.
- `docs/debugging.md`: find a request by its id in production, read its
  lines, reproduce locally.

**Out (later):**
- A step debugger (Xdebug) and a replay flight source (roadmap, *Later*).
- Storing, shipping or searching logs anywhere but the server's own log;
  dashboards, alerts, metrics.
- Logging from the browser to the server.
- A credit counter in the UI (phase 1 shows the cost before searching).

## Behaviour rules

- The request id appears on screen only with a failure; a search that works
  looks exactly as today.
- The id is plain text, short enough to read out, and selectable in one click.
- If the app gets a request id from whatever sits in front of it, it uses
  that one, so the same id runs end to end; otherwise it makes one.
- A closing log line is written however the request ends: results, no
  results, refused, or failed.
- Nothing personal or secret is logged: no API keys, no full booking links.

## Screens

- [`mockups/failures.html`](mockups/failures.html) — the three failure states
  with their request id (search column twice, booking tab), and an
  illustration of the log lines the owner finds by that id. Format of the log
  lines: Gate 2.
