# Status: Behat feature tests

Roadmap phase 1 ([`docs/roadmap.md`](../../roadmap.md#phase-1--your-own-route)),
after *Your own route*
([`history/your-own-route/`](../../history/your-own-route/00-status.md)).
Agreed with the owner as a work item on 1 Nov 2026.

- Gate 1 — Product: in progress (`01-product.md`)
- Gate 2 — Architecture: pending
- Gate 3 — Program Design: pending
- Gate 4 — Slice plan: pending

Mode: not chosen yet (asked at Gate 4).

## Resume here
Gate 1: the owner reads the six draft scenarios in `01-product.md` and
approves them or says what to change.

## Scope

Set up Behat with a single `api` suite and write a few feature scenarios that a
non-technical person can read and confirm. Behat is the thin middle of the test
pyramid (AGENTS.md, "Stack choices"): PHPUnit stays the place for rules and
edge cases.

## Assumptions and open questions
- Six scenarios, all about what one search shows on the default route
  (`01-product.md`). The round-trip sum is left out: the frontend adds it up
  (ADR-0001), so it belongs with the Playwright flows, later.

## Notes for a fresh session

- New dependencies (`behat/behat`, `friends-of-behat/symfony-extension`): justify
  them at Gate 2.
- Scenarios run in-process against the API with the test doubles in
  `api/tests/Double`; no scenario may touch the network (`make test-offline`
  must cover Behat too).
- The backend has no default route: a search always carries the route
  (ADR-0009). How a scenario says "my route" is a Gate 2 question; the shared
  example `default route` in `contracts/route-examples.json` is a candidate.
