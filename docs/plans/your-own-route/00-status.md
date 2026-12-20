# Status: Your own route

Roadmap phase 1 ([`docs/roadmap.md`](../../roadmap.md#phase-1--your-own-route)).
Owner decisions behind it:
[`general-flight-finder/00-status.md`](../general-flight-finder/00-status.md)
(3 Dec 2026).

- Gate 1 — Product: APPROVED 2026-12-15
- Gate 2 — Architecture: APPROVED 2026-12-15
- Gate 3 — Program Design: APPROVED 2026-12-20
- Gate 4 — Slice plan: in progress

Mode: not chosen yet (asked at Gate 4)

## Resume here
Gate 4: `04-slices.md` waits for the owner's approval and the choice of
mode (guided or autopilot).

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [ ] 1. The route travels with every search (walking skeleton)
- [ ] 2. Conditions decide what you see
- [ ] 3. Your route opens from the address and is remembered
- [ ] 4. Edit your route
- [ ] 5. Exceptions per airport pair in the editor
- [ ] 6. The airport pair on every option

## Assumptions and open questions
- Later (owner, 15 Dec 2026): exceptions for one direction only. Gate 2 should
  keep that road open in the address format (a one-way door: bookmarks).

- Found at Gate 2 (15 Dec 2026, proven): today's Helsinki time window checks
  UTC times as local times. Closed by this feature (`02-architecture.md`,
  *Found while reading the code*).

- Owner at Gate 2 (15 Dec 2026): sending the whole route with every search
  looked inefficient; accepted because it is ~0.5 KB per request and the API
  format is not a one-way door. If it ever matters: send only the leg's pairs
  and conditions, bookmarks unchanged.

## Notes for a fresh session
- Behat scenarios belong to phase 1 too, but have their own folder
  ([`behat-feature-tests/`](../behat-feature-tests/00-status.md)); they are not
  part of this feature.
- Still the five known airports (AMS, HEL, TKU, ARN, CPH) and the three known
  airlines (AY, SK, KL): any airport is phase 2.
