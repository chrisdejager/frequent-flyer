# Status: glossary and architecture test

Roadmap phase 0, item 2. Branch: `claude/nifty-bardeen-wdy0ba` (owner,
2026-12-07: this feature's pull request also carries the commit that moved
`quality-gates/` to `docs/history/`).

- Gate 1 — Product: APPROVED 2026-12-07
- Gate 2 — Architecture: APPROVED 2026-12-07
- Gate 3 — Program Design: APPROVED 2026-12-07
- Gate 4 — Slice plan: APPROVED 2026-12-08

Mode: autopilot (owner, 2026-12-08). As in `quality-gates`: no stacked pull
requests; both slices on `claude/nifty-bardeen-wdy0ba`, in logical commits,
built one after the other, and one pull request to `main` at the end.

## Resume here
Both slices done; the pull request to `main` waits for CI and the owner's review. After the merge this folder moves to
`docs/history/`.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. Layer rules — `slices/01-layer-rules.md`; reviewed, full run green on 3223484
- [x] 2. Glossary and contexts — `slices/02-glossary.md`; reviewed, full run green on be2be2a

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
3. (After slice 2, 2026-12-09) **Flight source**, not *fare source*, is the
   glossary's word: it matches the code and ADR-0003, and the glossary avoids
   "fare" for a price. Gate 2's *Domain map* still says "Fare source"; the
   living docs (glossary, architecture, roadmap) say flight source.

## Notes for a fresh session
- Talk to the owner in Dutch; everything in the repo stays English. Short
  answers first; ask when unsure.
- Quality gates are in place (`make quality`, see AGENTS.md); fetch
  `origin/main` before running it.
