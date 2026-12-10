# Product: rules out of the adapter

Roadmap phase 0, item 3. Baseline:
[`../way-of-working/baseline.md`](../way-of-working/baseline.md) (rows *Illegal
states impossible*, *Parse outside input once*, *One decision in one place*,
*Rules in the domain*, *Isolation*); older findings M3, M7 and M10 in
[`../../history/handoff.md`](../../history/handoff.md), section 2.

This feature has two kinds of users. The traveller (the owner) sees two
behaviour fixes. The people and agents who change the code get the rest:
phase 1 turns the demo route's fixed rules into your own conditions, and that
only works if every rule about which flights you see lives in one place.

## Problem

The traveller: "If I put 31 February in the address, the app quietly searches
3 March and spends one of my 1,000 monthly searches on it. And if the server
ever answers with something unexpected, the screen fills with nonsense or
breaks without telling me why."

The developer: "Some of the decisions about which flights you see are made
where the app talks to ignav, not with the other rules. Self-transfers are
dropped there. When an itinerary has two airlines, the airline it shows is
picked there, by a baggage-fee order that stopped mattering when baggage costs
were removed. And whether a flight serves the airport pair you asked for is
checked there too. In phase 1 your own conditions have to reach all of these,
and today they can't. The booking reference is checked in two places, by two
different rules. And the tests store booking links where the next test run can
still find them."

## Success metric

**Open items this feature owns: 9 → 0**, counted against this list at the end
of the last slice:

1. The airline an itinerary with two airlines shows is decided by an obsolete
   baggage order, outside the rules (M3).
2. An impossible date (31 February, month 13) rolls over to a real one and is
   searched (M7).
3. The app uses the server's answer without checking it (M10).
4. Self-transfers are dropped outside the rules.
5. Whether an itinerary serves the airport pair you asked for is decided
   outside the rules.
6. Whether a leg is direct (Helsinki) or has one connection (Turku) is decided
   outside the rules.
7. A booking reference is accepted in one place and checked against a
   stricter format in another.
8. Tests store booking links where a later test run still finds them.
9. The code next to ignav still says *leg* for a segment, and an itinerary's
   error message says *option* ([glossary](../../glossary.md), *Code follows*).

## Announcement — the blog post before the feature

Every rule that decides which flights you see now lives in one place. The
part of the app that talks to ignav only translates ignav's answer; it no
longer drops self-transfers, picks an airline or checks the airports itself.
Those are rules, next to the others, each with the reason it gives when it
rejects a flight. That is the ground phase 1 needs: when you set your own
conditions, they reach every rule. Two things you might notice: a date that
does not exist, such as 31 February, is refused instead of quietly searching
3 March and spending a search on it; and if the server ever answers with
something the app does not understand, you get a clear message instead of a
broken screen.

## Scope

**In:**
- Self-transfer exclusion, the airline an itinerary shows, and the check that
  an itinerary serves the asked airport pair become rules, decided once.
- Which shape a leg has (direct or one connection) is decided once, with the
  other rules.
- A travel date that cannot be impossible: a date that does not exist is
  refused with a message, and no search is spent on it.
- A booking reference that is checked once, against one format, wherever it
  enters.
- The app checks every answer from the server before it uses it; an answer it
  does not understand gives a clear message.
- Tests no longer share stored booking links between runs.
- The code next to ignav uses the glossary's words (segment, itinerary).

**Out (later):**
- Rules that take their values from your own conditions (phase 1).
- Airports and airlines beyond the five airports and three airlines known
  today (phase 2). An airline or airport outside them still cannot be shown.
- Request ids and a better message for every server error (item 4,
  debuggability).
- Removing dead code and old fixtures (item 5, cleanup).

## Behaviour rules

- A date that does not exist is never searched. The message says it does not
  exist; nothing is spent.
- Which flights you see does not change, except through open question 1.
- A self-transfer is never shown: you would collect your bags and check in
  again, with no help if you miss the connection.
- An answer from the server that the app does not understand never shows up
  as flights, prices or a Book button. You get a message instead.

## Screens

No new screen and no new layout. Two new messages appear where errors already
show (the error line under a leg, and the booking page):

- Impossible date: "That date does not exist. Pick a date as YYYY-MM-DD."
  In the app the date picker cannot produce one, so you only see this from a
  hand-edited address.
- Answer not understood: "The server sent an answer this app does not
  understand. Try again later."
