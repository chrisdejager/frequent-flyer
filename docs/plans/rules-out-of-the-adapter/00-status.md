# Status: rules out of the adapter

Roadmap phase 0, item 3. Branch: `claude/nifty-bardeen-wdy0ba`, restarted from
`main` after chrisdejager/frequent-flyer#3 merged (2026-12-09).

- Gate 1 — Product: APPROVED 2026-12-09
- Gate 2 — Architecture: APPROVED 2026-12-09
- Gate 3 — Program Design: in progress (`03-program-design.md`)
- Gate 4 — Slice plan: pending

Mode: not chosen yet (asked at Gate 4).

## Resume here
Gate 3 written; waiting for the owner's approval.

## Slices
Planned at Gate 4.

## Assumptions and open questions
- None open.

## Owner decisions
1. (Gate 1, 2026-12-09) **Airline of an itinerary with two airlines:** keep
   what you see today, restated as a domain rule with its real reason: "SAS
   only when every segment is SAS (its own booking link needs SAS flight
   numbers); otherwise KLM before Finnair". No visible change.
2. (Gate 1, 2026-12-09) Message copy as in `01-product.md`, *Screens*.
3. (Gate 1, 2026-12-09) If the airport-pair check reuses
   `ConnectsRequestedRoute`, item 5 drops it from its list (Gate 2 decides).

## Notes for a fresh session
- As in earlier phase 0 features: one branch, logical commits, one pull
  request to `main` at the end (owner, 2026-12-07/08), unless the owner
  chooses otherwise at Gate 4.
- Names follow `docs/glossary.md`; renames happen where this feature changes
  that code anyway.
