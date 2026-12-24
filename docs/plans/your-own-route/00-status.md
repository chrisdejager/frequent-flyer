# Status: Your own route

Roadmap phase 1 ([`docs/roadmap.md`](../../roadmap.md#phase-1--your-own-route)).
Owner decisions behind it:
[`general-flight-finder/00-status.md`](../general-flight-finder/00-status.md)
(3 Dec 2026).

- Gate 1 — Product: APPROVED 2026-12-15
- Gate 2 — Architecture: APPROVED 2026-12-15
- Gate 3 — Program Design: APPROVED 2026-12-20
- Gate 4 — Slice plan: APPROVED 2026-12-23

Mode: autopilot (owner, 23 Dec 2026). One stacked branch and draft pull
request per slice: `claude/your-own-route-NN-<name>`, slice 1 on the plan
branch, every next slice on the one it depends on (owner, 23 Dec 2026).

## Resume here
Slice 1 done. Next: slice 2 (conditions decide what you see); slice 6 may
run beside slice 3, once slice 2 has set the structure.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. The route travels with every search (walking skeleton)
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

- Review of slice 1 (23 Dec 2026), for later slices:
  - Slice 3 takes Gate 3's `sideLabel` and the leg headers (Gate 1 choice
    11): until then *Departing from* and the headers say NL / FI.
  - Slice 2 or 3: a shared example for numbers written as floats (`"v":1.0`,
    `"maxStops":0.0`). PHP refuses them, `JSON.parse` would accept them.
  - Until slice 2, a hand-written route sent to the API gets the demo's rules.
    Only the default route is sent, so users don't see it.
- Owner's call (open): the closing line logs `route` up to 1024 bytes and marks
  a cut. A 3 × 2 route with six full exceptions (~1.6 KB) is cut there, only
  in the log. Raise the limit for `route`, or leave it?

## Notes for a fresh session
- Behat scenarios belong to phase 1 too, but have their own folder
  ([`behat-feature-tests/`](../behat-feature-tests/00-status.md)); they are not
  part of this feature.
- Still the five known airports (AMS, HEL, TKU, ARN, CPH) and the three known
  airlines (AY, SK, KL): any airport is phase 2.
