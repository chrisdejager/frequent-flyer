# Status: Your own route

Roadmap phase 1 ([`docs/roadmap.md`](../../roadmap.md#phase-1--your-own-route)).
Owner decisions behind it:
[`general-flight-finder/00-status.md`](../../plans/general-flight-finder/00-status.md)
(3 Dec 2026).

- Gate 1 — Product: APPROVED 2026-12-15
- Gate 2 — Architecture: APPROVED 2026-12-15
- Gate 3 — Program Design: APPROVED 2026-12-20
- Gate 4 — Slice plan: APPROVED 2026-12-23

Mode: autopilot (owner, 23 Dec 2026). One stacked branch and draft pull
request per slice: `claude/your-own-route-NN-<name>`, slice 1 on the plan
branch, every next slice on the one it depends on (owner, 23 Dec 2026).

## Resume here
Done: all six slices merged into `main` (24 Dec 2026); this folder is in
`docs/history/`. Roadmap phase 1 continues with Behat
([`plans/behat-feature-tests/`](../../plans/behat-feature-tests/00-status.md)).

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. The route travels with every search (walking skeleton)
- [x] 2. Conditions decide what you see
- [x] 3. Your route opens from the address and is remembered
- [x] 4. Edit your route
- [x] 5. Exceptions per airport pair in the editor
- [x] 6. The airport pair on every option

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

- Owner (23 Dec 2026): raise the closing line's limit for `route`, so that
  the largest valid route is logged whole (a 3 × 2 route with six full
  exceptions is 1746 bytes). Done in slice 2: `route` keeps 2048 bytes, every
  other text 1024, so a closing line stays under PHP-FPM's 8000.

- Owner (23 Dec 2026): an exception whose airport pair leaves the route is
  dropped on save, after the editor's warning (slice 4). Agreed.

## Notes for a fresh session
- Behat scenarios belong to phase 1 too, but have their own folder
  ([`behat-feature-tests/`](../../plans/behat-feature-tests/00-status.md)); they are not
  part of this feature.
- Still the five known airports (AMS, HEL, TKU, ARN, CPH) and the three known
  airlines (AY, SK, KL): any airport is phase 2.
