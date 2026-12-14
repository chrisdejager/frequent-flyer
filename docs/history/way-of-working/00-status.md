# Way of working: bring the codebase in line

**State:** baseline done ([`baseline.md`](baseline.md)). Phase 0 decided
(2026-12-03), kept small for a proof of concept. Item 1, quality gates, is
done ([`history/quality-gates/`](../../history/quality-gates/00-status.md),
merged 2026-12-04); item 2, glossary and architecture test, is done
([`history/glossary-architecture-test/`](../../history/glossary-architecture-test/00-status.md),
merged 2026-12-09); item 3, rules out of the adapter, is done
([`history/rules-out-of-the-adapter/`](../../history/rules-out-of-the-adapter/00-status.md),
merged 2026-12-10); item 4, debuggability light, is done
([`history/debuggability/`](../../history/debuggability/00-status.md),
merged 2026-12-13); item 5, cleanup, is done
([`history/cleanup/`](../cleanup/00-status.md), merged 2026-12-14). **Phase 0 is
done**; next is roadmap phase 1, your own route.

## Why

The project opted in to way-of-working (AGENTS.md). The baseline measures the
codebase against each skill. In short: tests and layering are in good shape;
the objective gates (static analysis, CRAP, mutation, docs check) are missing,
the contexts and the glossary exist only in the roadmap, the demo-route rules
partly live in the ignav adapter, and debuggability is almost entirely absent.

## Phase 0, as decided

The slimmed-down list is in [`docs/roadmap.md`](../../roadmap.md), phase 0:
quality gates; glossary and architecture test; rules out of the adapter (M3,
M7, M10); debuggability, light; cleanup. Each gets its own feature folder.

Left out for the proof of concept, wanted later (roadmap, *Later*): contexts
as folders in the code, Stryker, domain events, Xdebug, a replay fare source.

From now on, each feature goes through a branch and a pull request merged with a
merge commit (git-workflow). Repo settings (merge commits only, protected
`main`) are the owner's to change on GitHub.

## Owner decisions

- 2026-12-03: phase 0 as first proposed (six items, in order), including the
  behaviour fixes (item 4) and debuggability (item 5). Each item gets its own
  feature folder and goes through the four gates.
- 2026-12-03: the product becomes a personal proof of concept
  ([`general-flight-finder/`](../../plans/general-flight-finder/00-status.md)), so
  phase 0 is kept small: the list above replaces the first proposal.
