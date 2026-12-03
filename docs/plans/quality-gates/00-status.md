# Status: quality gates

Roadmap phase 0, item 1. Branch: `quality-gates`.

- Gate 1 — Product: APPROVED 2026-12-03
- Gate 2 — Architecture: APPROVED 2026-12-03 (re-approved after the report-folder change)
- Gate 3 — Program Design: APPROVED 2026-12-03
- Gate 4 — Slice plan: for review (`04-slices.md`)

Mode: not chosen yet (at Gate 4)

## Resume here
Gate 4 (`04-slices.md`) is written: ask the owner to approve it and to pick
guided or autopilot mode. Then read the software-factory `building.md` and the
`claude-cloud-docker` skill before slice 1.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [ ] 1. Tracer bullet: `make quality`, frontend side — `slices/01-tracer-bullet.md`
- [ ] 2. PHPStan on the backend code
- [ ] 3. PHPStan on the tests
- [ ] 4. Coverage and mutation testing on the diff
- [ ] 5. CRAP check, and the code it finds made green
- [ ] 6. Dependency audit

## Owner decisions (Gate 1, 2026-12-03)
1. **Red on day one is fixed here.** This feature splits
   `IgnavFlightSource::toItinerary()` purely structurally, guarded by the
   adapter tests; phase 0 item 3 then only moves the rules into the domain.
2. **Tests are analysed too**, at the same level, fixed in their own slice.

## Assumptions and open questions
None open.

## Notes for a fresh session
- Talk to the owner in Dutch; everything in the repo stays English. Short
  answers first; ask when unsure.
- Branch: `quality-gates` (plan docs). Slices go on
  `quality-gates/NN-<slice>` branches, stacked, one pull request each, merged
  with a merge commit (git-workflow).
- The owner's other projects `chrisdejager/flowkey` and
  `chrisdejager/taskmaster` already have this setup (Makefile targets
  `coverage`, `crap`, `infection`, `quality`, `audit`, `docs-check`,
  `tools/crap-check.php`): reuse their shape where Gate 3 does not differ.
- Owner to-do on GitHub: allow merge commits only, protect `main`, make `test`,
  `quality` and `audit` required checks.
- Docker is not running in a fresh cloud session; the Makefile needs it. See the
  `claude-cloud-docker` skill before building slices.
- The baseline measured PHPStan on a scratch copy with PHP 8.3; the gate runs in
  the project's PHP 8.4 container.
