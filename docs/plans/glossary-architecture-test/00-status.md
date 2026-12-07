# Status: glossary and architecture test

Roadmap phase 0, item 2. Branch: `claude/nifty-bardeen-wdy0ba` (owner,
2026-12-07: this feature's pull request also carries the commit that moved
`quality-gates/` to `docs/history/`).

- Gate 1 — Product: APPROVED 2026-12-07
- Gate 2 — Architecture: in progress
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (at Gate 4).

## Resume here
Gate 2: `02-architecture.md` rewritten with PHPat, kept simple; waiting for
the owner's approval (including the eight word choices).

## Slices
Not planned yet.

## Assumptions and open questions
- None open.

## Owner decisions
1. (Gate 1, 2026-12-07) No renames in this feature: the glossary records each
   chosen word and when the code follows; the rename happens where that code
   changes anyway (roadmap item 3 for the adapter and the rules, phase 1 for
   route and conditions).
2. (Gate 2, 2026-12-07) PHPat instead of an own scanner; keep it simple. A
   layer violation therefore fails `make phpstan` / `make quality`, not
   `make test` as `01-product.md` says; the metric is counted there.

## Notes for a fresh session
- Talk to the owner in Dutch; everything in the repo stays English. Short
  answers first; ask when unsure.
- Quality gates are in place (`make quality`, see AGENTS.md); fetch
  `origin/main` before running it.
