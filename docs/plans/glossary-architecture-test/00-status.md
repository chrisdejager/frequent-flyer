# Status: glossary and architecture test

Roadmap phase 0, item 2. Branch: `claude/nifty-bardeen-wdy0ba` (owner,
2026-12-07: this feature's pull request also carries the commit that moved
`quality-gates/` to `docs/history/`).

- Gate 1 — Product: in progress
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (at Gate 4).

## Resume here
Gate 1: `01-product.md` written; waiting for the owner's approval and the
answer to open question 1.

## Slices
Not planned yet.

## Assumptions and open questions
1. Renames in the code: does this feature rename code to the glossary's words,
   or does the glossary only record the decision, with each rename done when
   that code is touched anyway (roadmap item 3 for the adapter and the rules,
   phase 1 for route and conditions)? Proposed: the latter, so this feature
   stays small.

## Notes for a fresh session
- Talk to the owner in Dutch; everything in the repo stays English. Short
  answers first; ask when unsure.
- Quality gates are in place (`make quality`, see AGENTS.md); fetch
  `origin/main` before running it.
