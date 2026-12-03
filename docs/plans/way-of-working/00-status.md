# Way of working: bring the codebase in line

**State:** baseline done ([`baseline.md`](baseline.md)). The owner accepted
phase 0 as proposed (2026-12-03). The owner is also considering a simpler
product (one saved route, no database); that may reshape the roadmap after
phase 0. No feature gate is approved yet.

## Why

The project opted in to way-of-working (AGENTS.md). The baseline measures the
codebase against each skill. In short: tests and layering are in good shape;
the objective gates (static analysis, CRAP, mutation, docs check) are missing,
the contexts and the glossary exist only in the roadmap, the demo-route rules
partly live in the ignav adapter, and debuggability is almost entirely absent.

## Proposal: a phase 0 before Postgres and users

Phase 1 is now groundwork *and* the biggest feature at once. Phase 1 also
brings the first one-way doors: a database schema and identities. So it would
be cheaper to finish the following first, each as its own feature folder, in
this order:

1. **Quality gates** — PHPStan max + strict-rules (fix the 10 `src` errors, no
   baseline file), pcov + CRAP report, Infection and Stryker, Mermaid docs
   check, `composer audit` / `npm audit`; `make` targets and CI. First, so
   every refactor after it is protected by mutation testing.
2. **Glossary and context map** — `docs/glossary.md`, the context map in
   `architecture.md` (Booking included), the roadmap's arrows fixed. Settle the
   names before any renames.
3. **Structure** — a harder architecture test, contexts visible in the code,
   explicit wiring for the domain, a clock port, error mapping in one listener.
   Structural only.
4. **Rules out of the adapter** — split `toItinerary()`, move the demo-route
   decisions into domain rules, `BookingRef` and `TravelDate` value objects
   (closes M7), response validation in the frontend (closes M10). Changes
   behaviour at the edges.
5. **Debuggability** — the existing plan, extended with what the baseline found
   missing.
6. **Cleanup** (any time, small): dead `ConnectsRequestedRoute`, orphaned
   brightdata fixture, empty `src/Controller`, stray markup, doc drift.

Phase 1 then keeps: the general-flight-finder ADR, Behat, the deploy proof,
Postgres and users.

From now on, each feature goes through a branch and a pull request merged with a
merge commit (git-workflow). Repo settings (merge commits only, protected
`main`) are the owner's to change on GitHub.

## Owner decisions

- 2026-12-03: phase 0 as proposed, items 1–6 in that order, including the
  behaviour fixes (item 4) and debuggability (item 5). Each item gets its own
  feature folder and goes through the four gates.
- Open: how the simpler product changes the roadmap after phase 0.
