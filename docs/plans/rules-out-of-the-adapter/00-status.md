# Status: rules out of the adapter

Roadmap phase 0, item 3. Branch: `claude/nifty-bardeen-wdy0ba`, restarted from
`main` after chrisdejager/frequent-flyer#3 merged (2026-12-09).

- Gate 1 — Product: APPROVED 2026-12-09
- Gate 2 — Architecture: APPROVED 2026-12-09
- Gate 3 — Program Design: APPROVED 2026-12-09
- Gate 4 — Slice plan: APPROVED 2026-12-09

Mode: autopilot (owner, 2026-12-09). As in earlier phase 0 features: all
slices on `claude/nifty-bardeen-wdy0ba`, in logical commits, built one after
the other, one pull request to `main` at the end; no stacked pull requests.

## Resume here
Slice 4 is next: hand it to a new slice-builder (base for mutation: `origin/main`).

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. A date that does not exist is refused — `slices/01-travel-date.md`; reviewed, full run green on 260f608
- [x] 2. Every decision about what you see is a rule — `slices/02-rules.md`; reviewed, full run green after the review fixes
- [x] 3. One booking reference format, a test cache that forgets — `slices/03-booking-ref.md`; reviewed, full run green on de33fcd
- [ ] 4. The app checks every answer — `slices/04-parse-answers.md`

## Assumptions and open questions
1. **An offer for the other searched pair would be listed twice** (slice 2
   review). `ServesAirportPair` checks against every searched pair, so an
   AMS→HEL offer inside ignav's answer for AMS→TKU is kept; if ignav also
   sent it for AMS→HEL, two identical cards show. No ignav answer has been
   seen to do this (the off-pair offers in the old notes came from Bright
   Data). Assumed: leave it, name it in the pull request. Cheapest fix if the
   owner wants it closed: de-duplicate in the handler (same flight numbers
   and departure, keep the cheapest), with its own test. Ask at the end.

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
