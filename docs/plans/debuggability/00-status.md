# Status: debuggability, light

Roadmap phase 0, item 4. Branch: `claude/nifty-bardeen-wdy0ba`, restarted from
`main` after chrisdejager/frequent-flyer#4 merged (2026-12-10); this feature's
pull request also carries the commit that moved `rules-out-of-the-adapter/` to
`docs/history/`.

- Gate 1 — Product: APPROVED 2026-12-10
- Gate 2 — Architecture: APPROVED 2026-12-10
- Gate 3 — Program Design: in progress
- Gate 4 — Slice plan: pending

Mode: not chosen yet (asked at Gate 4).

## Resume here
Gate 3 written (`03-program-design.md`); waiting for the
owner's approval.

## Slices
Plan per slice in `04-slices.md` (after Gate 4); the log per slice in `slices/`.

## Assumptions and open questions
- None open.

## Notes for a fresh session
- Trimmed to phase 0 by the roadmap (2026-12-03): request id, structured
  logs, one log line per use case, `docs/debugging.md`. Xdebug and a replay
  flight source are *Later*.
- Baseline misses to cover at Gate 2 (`../way-of-working/baseline.md`,
  *debuggability*): taking the id from an incoming header (nginx), 500
  bodies, the id in the frontend's error message, a container test that the
  id reaches a log line. One decorator or kernel listener writes the use-case
  line; there is no command bus.
- Monolog would be a new dependency: decide at Gate 2 against the plain
  `Logger` with a JSON formatter (`services.yaml`, `LoggerConfigurationTest`).
