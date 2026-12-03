# Status: quality gates

Roadmap phase 0, item 1. Branch: `quality-gates`.

- Gate 1 — Product: in progress (`01-product.md`)
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (at Gate 4)

## Resume here
Gate 1 is written; ask the owner to approve it, with the open questions below.

## Slices
Not planned yet.

## Assumptions and open questions
1. **Red on day one.** At least `IgnavFlightSource::toItinerary()` fails CRAP
   < 10, and splitting it is also phase 0 item 3. Either this feature does the
   purely structural split (the 44 adapter tests guard it) and item 3 only moves
   the rules, or the CRAP gate is switched on at the end of item 3. Proposal:
   the split happens here, so the gate is honestly green from the start.
2. **Tests under static analysis.** 147 of the 157 errors are in tests.
   Proposal: analyse tests too ("a test is code too"), fixed in their own slice.

## Notes for a fresh session
- Docker is not running in a fresh cloud session; the Makefile needs it. See the
  `claude-cloud-docker` skill before building slices.
- The baseline measured PHPStan on a scratch copy with PHP 8.3; the gate runs in
  the project's PHP 8.4 container.
