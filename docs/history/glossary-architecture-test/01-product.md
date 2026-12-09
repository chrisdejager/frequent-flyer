# Product: glossary and architecture test

Roadmap phase 0, item 2. Baseline: [`../way-of-working/baseline.md`](../way-of-working/baseline.md)
(rows *Glossary* and *Architecture test*).

The users of this feature are the people and agents who change the code: the
owner, and every Claude session that picks up the next roadmap item.

## Problem

"When I read the code or a plan, the same thing has two names, and one name
means two things. An option on the screen is an itinerary in the code; a *leg*
is a one-way trip in the frontend and one flight in the adapter; *outbound* is
Amsterdam to Finland in one place and the first trip of the search in another.
Phase 1 brings a saved *route* and *conditions*, and the code already uses both
words for something else. Every new session guesses, and a wrong guess ends up
in a plan or a name."

"The rule that the core of the app does not depend on the outside is checked
only by looking for a few framework names in the text. The core could start
using the ignav adapter tomorrow and no test would notice."

## Success metric

1. **Name conflicts left open: 0 of 8.** Each of the eight conflicts the
   baseline found (option/itinerary, leg, outbound, carrier/airline,
   rule set/conditions, through/through ticket, route, traveller/user) has one
   chosen word, with its meaning, in the glossary. Counted against the
   baseline table.
2. **Planted layer violations caught: all.** For every layer rule, one
   deliberately planted violation makes `make test` red, and removing it makes
   it green again. Counted during the proof of the slice that adds the rule.

## Announcement — the blog post before the feature

The project now has a glossary. One page lists the words of this flight
finder — route, conditions, trip, leg, option, airline — each with one meaning
and the word the code uses for it, so a plan, the code and the screen say the
same thing. The map of the app's parts (the search core, reference data, the
fare source) moved next to the other diagrams of the system. And the rule
"the core does not depend on the outside" is now a test: if domain code uses
the framework, the application layer or the ignav adapter, the build goes red
and says which file and which line.

## Scope

**In:**
- A glossary: every word of the app's language, its meaning, the name the code
  uses, and the words to avoid. The eight known conflicts each get one decision.
- The map of the app's parts (contexts) moves from the roadmap into the
  architecture document; the roadmap links to it.
- A layer test that reads which code each file actually uses, instead of
  searching the text: the core uses nothing outside itself and the language;
  the application layer does not use the outside adapters or the framework.
- `AGENTS.md` points to the glossary.

**Out (later):**
- Renaming code to the glossary's words, see open question 1.
- The parts of the app as separate folders in the code (roadmap *Later*).
- A layer test for the frontend.

## Behaviour rules

- A word in the glossary has one meaning. Where the code still uses another
  name, the glossary says so, and says when that changes.
- A layer violation fails the build with the file, the line and the rule it
  breaks, not just "something is wrong".

## Screens

No UI.
