# Product: quality gates

Roadmap phase 0, item 1. Baseline: [`../way-of-working/baseline.md`](../../plans/way-of-working/baseline.md).

## Problem

"Three final reviews each found serious bugs, and every one of them sat in a
seam between two parts that were each tested. I only found out at the end, by
reading. I want the repo to tell me — and any agent working in it — on every
change, without me reading every line: is the code typed honestly, is any
function too tangled to trust, and would the tests notice if the code were
wrong?"

## Success metric

**Surviving mutants in the backend code a pull request changes: 0.** Measured
by the mutation run on every pull request; the number is in the CI log and
in the gate's summary line. Starting value: unknown (never measured). Supporting
facts the gate also enforces, not separate metrics: 0 static-analysis errors,
no function with a CRAP score of 10 or more.

## Announcement — the blog post before the feature

> **Frequent Flyer now checks itself.** One command, `make quality`, runs
> everything a reviewer used to look for by hand: strict type checks on the
> backend and the frontend, a complexity score for every function, and
> mutation testing, which changes the code on purpose and fails if no test
> notices. It runs on every pull request, and a red gate blocks the merge. No
> warnings are silenced to get green: what was wrong when the gate arrived was
> fixed, not hidden. The diagrams in the docs are checked too, so a broken
> one never reaches `main`.

## Scope

**In:**
- One command that runs all gates, locally and in CI on every pull request.
- Strict static analysis of the backend, at the strictest level, for the code
  *and* its tests.
- A complexity (CRAP) score per backend function, failing at 10.
- Mutation testing of the backend: on the changed code per pull request, and a
  full run on demand.
- Frontend type check in the gate (it exists, but nothing runs it in CI yet).
- A check that every diagram in the docs parses.
- A dependency audit for known vulnerabilities, in CI.
- Every finding that is red on day one is fixed in this feature, not ignored.

**Out (later):**
- Mutation testing of the frontend (roadmap *Later*).
- Stricter TypeScript flags than `strict` (24 of their 26 errors are in tests;
  revisit with phase 1's frontend work).
- A linter or formatter for style.
- Duplication detection as a tool: code-quality asks for it, but at this size
  review catches it.

## Behaviour rules

- "Green means green": no ignore comments, no baseline file, no lowered
  thresholds to make a gate pass.
- The gate works without internet, except the dependency audit, which only
  runs where there is a network (CI).
- The gate is fast enough to run before every push: the per-pull-request run
  stays under about five minutes; the full mutation run may take longer.
- A red gate says which rule failed and where, in one line per finding.

## Screens

No UI. The interface is the terminal output of `make quality`; its shape is
decided at Gate 3.
