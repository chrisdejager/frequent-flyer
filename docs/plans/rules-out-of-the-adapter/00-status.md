# Status: rules out of the adapter

Roadmap phase 0, item 3. Branch: `claude/nifty-bardeen-wdy0ba`, restarted from
`main` after chrisdejager/frequent-flyer#3 merged (2026-12-09).

- Gate 1 — Product: in progress (`01-product.md`)
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (asked at Gate 4).

## Resume here
Gate 1 written; waiting for the owner's approval and answers to open
questions 1–3.

## Slices
Planned at Gate 4.

## Assumptions and open questions
1. **Airline of an itinerary with two airlines.** Today: KLM before Finnair
   before SAS (an old baggage-fee order, M3). It also decides the Book button:
   SAS gets a link the app builds from SAS flight numbers, which only works
   when every segment is SAS. Proposed: keep what you see (no visible change),
   restated as a rule with that reason: "SAS only when every segment is SAS;
   otherwise KLM before Finnair". Alternative: the airline of the first
   segment, and SAS's own link only when every segment is SAS.
2. **Message copy** for an impossible date and an answer not understood, as in
   `01-product.md`, *Screens*. Assumed; cheap to change.
3. **Item 5 overlap.** Moving the airport-pair check into the rules may reuse
   the unused rule that item 5 would delete (`ConnectsRequestedRoute`).
   Decided at Gate 2; item 5 then drops it from its list.

## Notes for a fresh session
- As in earlier phase 0 features: one branch, logical commits, one pull
  request to `main` at the end (owner, 2026-12-07/08), unless the owner
  chooses otherwise at Gate 4.
- Names follow `docs/glossary.md`; renames happen where this feature changes
  that code anyway.
