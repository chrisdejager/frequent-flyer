# Status: quality gates

Roadmap phase 0, item 1. Branch: `quality-gates`.

- Gate 1 — Product: APPROVED 2026-12-03
- Gate 2 — Architecture: reopened 2026-12-03 (report folder, pcov), was APPROVED 2026-12-03
- Gate 3 — Program Design: in progress (`03-program-design.md`)
- Gate 4 — Slice plan: pending

Mode: not chosen yet (at Gate 4)

## Resume here
Gates 2 and 3 revised (report folder `api/var/coverage/`, CRAP script as in flowkey/taskmaster); ask the owner to approve both.

## Slices
Not planned yet.

## Owner decisions (Gate 1, 2026-12-03)
1. **Red on day one is fixed here.** This feature splits
   `IgnavFlightSource::toItinerary()` purely structurally, guarded by the
   adapter tests; phase 0 item 3 then only moves the rules into the domain.
2. **Tests are analysed too**, at the same level, fixed in their own slice.

## Assumptions and open questions
None open.

## Notes for a fresh session
- Docker is not running in a fresh cloud session; the Makefile needs it. See the
  `claude-cloud-docker` skill before building slices.
- The baseline measured PHPStan on a scratch copy with PHP 8.3; the gate runs in
  the project's PHP 8.4 container.
