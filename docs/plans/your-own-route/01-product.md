# Product: Your own route

## Problem
"The app only knows one route, the demo route, and its rules are fixed: to
Helsinki only direct flights, to Turku only with one connection, KLM, Finnair
and SAS. I can't say 'I'll also fly from Copenhagen', 'not after 20:00' or
'a connection of at most 90 minutes'. I want to set up *my* route once, with
my own conditions, and find it there the next time I open the app, on my
laptop and on my phone."

## Success metric
**Settings to fill in again on a returning visit: 0.** Measured by hand in the
real app: set up a route with conditions that differ from the default, close
the tab, open the app again (same browser) and open the bookmarked link
(another browser): both times the same route and conditions are there, and
one click on *Search* gives the options. Today the number is "impossible":
nothing can be set.

Constraint: a search costs the flight-data calls the route's airport pairs
need, no more, and the screen says how many before you search.

## Announcement — the blog post before the feature
Frequent Flyer now searches *your* route. Choose where you fly from and to
(up to three airports on each side), which airlines you want, whether a
connection is fine and for how long, where you may connect, and when you
want to leave or arrive on each leg. Does one airport need something else,
say a direct flight to Helsinki that lands in time for the train? Add an
exception for that airport pair. The app remembers your route on this
device, and the address bar holds it too: bookmark it, and the same route
opens on your phone. Before you search, the app tells you how many
flight-data calls the search costs. Every option shows which airports it flies
between. Nothing set up yet? You start from the demo route, Amsterdam to
Helsinki and Turku.

## Scope
**In:**
- One route: 1–3 origin airports and 1–3 destination airports, from the five
  known airports (AMS, HEL, TKU, ARN, CPH).
- Conditions: airlines, number of connections, maximum connection time,
  allowed connection airports, a time window per direction; general for the
  route, with exceptions per airport pair.
- The route in the address (a bookmark is a route) and remembered on this
  device; the demo route as the default.
- The cost of a search in flight-data calls, shown before you search.
- The airport pair on every option.

**Out (later):**
- Any airport or airline beyond the known ones (roadmap phase 2).
- Several saved routes, names for routes, accounts (Later).
- Exceptions for one direction only (outbound or return) beyond the time
  window, which is already per direction (owner, 15 Dec 2026: later).
- A minimum connection time, forbidden airports, other trip forms (Later).
- Behat scenarios: same phase, own feature
  ([`behat-feature-tests/`](../behat-feature-tests/00-status.md)).

## Choices for approval
Each has a proposal; say which to change.

1. **General conditions plus exceptions per airport pair** (owner, 15 Dec
   2026). The route's conditions apply to every airport pair; an exception
   for one pair (AMS ⇄ HEL, both directions) overrides only the conditions
   filled in there, and any condition may be overridden. Why: flying to
   Helsinki means a train to Turku afterwards, so it needs a direct flight
   that arrives earlier, while Turku itself is fine with a connection and a
   later arrival. Rejected: one set of conditions for the whole route (can't
   express this), and conditions per destination airport (can't tell
   AMS → HEL from CPH → HEL). The default route is today's demo route,
   unchanged: AMS → HEL, TKU; Finnair, SAS, KLM; at most 1 connection, via
   ARN or CPH, at most 2 h; exception AMS ⇄ HEL: direct only, outbound
   arrives by 21:00, return leaves from 12:00.
2. **Connections: "Direct only" or "At most 1 connection".** Two choices;
   more than one connection is not offered (no such options today).
3. **Time window per direction:** "leave no earlier than" and "arrive no
   later than", both optional, in the local time of that airport. Covers
   today's two (arrive by 21:00, leave from 12:00) and the reverse.
4. **Maximum connection time** in minutes, only asked when connections are
   allowed.
5. **Connection airports:** a chosen list from the five known airports;
   none chosen means any. An airport of the route may be one too (AMS → HEL
   via CPH while CPH is also an origin).
6. **Airports:** 1–3 per side, an airport on one side only. Each pair of
   origin and destination is one flight-data call per leg: 1 to 9 per leg,
   twice that for outbound and return.
7. **Cost shown:** the route editor and the search button say how many
   calls a search costs ("Search · 4 calls").
8. **Which route opens:** the route in the address; without one, the last
   route used on this device; without that, the default route. Saving a
   route puts it in the address. *Back to default route* resets it.
9. **A link the app can't read** (unknown airport, a time like 25:00): a
   message says what is wrong, the app opens with the last route (or the
   default), and nothing is searched.
10. **Changing the route clears the results.** Old options under new
    conditions would mislead; you search again.
11. **"Departing from"** chooses the side you start on: "AMS" or
    "HEL / TKU"; the return goes the other way, as today.
12. **Airport pair on every option:** "AMS → HEL" next to the times (owner's
    idea of 9 Dec 2026). Options are not de-duplicated across pairs.

## Behaviour rules
- "When I open my bookmark, I see my route, not someone else's last one."
- "An option that breaks one of my conditions is not shown."
- "An exception for AMS ⇄ HEL changes only what I fill in there; the rest
  comes from the route."
- "I see what a search costs before I press Search."

## Screens
- `mockups/search.html` — the search screen with the route summary, the
  cost on the button, and the airport pair on each option.
- `mockups/route-editor.html` — the route editor, opened from *Edit route*.
