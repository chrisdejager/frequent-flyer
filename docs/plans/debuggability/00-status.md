# Status: debuggability, light

Roadmap phase 0, item 4. Branch: `claude/nifty-bardeen-wdy0ba`, restarted from
`main` after chrisdejager/frequent-flyer#4 merged (2026-12-10); this feature's
pull request also carries the commit that moved `rules-out-of-the-adapter/` to
`docs/history/`.

- Gate 1 — Product: APPROVED 2026-12-10
- Gate 2 — Architecture: APPROVED 2026-12-10
- Gate 3 — Program Design: APPROVED 2026-12-10
- Gate 4 — Slice plan: APPROVED 2026-12-10

Mode: **autopilot** (owner, 2026-12-10), as in the earlier phase 0 features:
all slices on this branch, one commit series, one pull request at the end.
One slice-builder per slice, an independent reviewer per slice.

## Resume here
All four slices built, reviewed and proven; the 7 open items of
`01-product.md` are closed (`slices/04-error-bodies.md`). Owner answered the
open questions below; owner follow-ups built. Pull request:
chrisdejager/frequent-flyer#5. After it
merges, move this folder to `docs/history/` and mark roadmap item 4 done. In
this cloud session `make smoke` cannot build the nginx image (no proxy CA in
its `npm ci`); a scratch stand-in builds nginx with the CA added and runs
`scripts/smoke-test.sh` unchanged.

## Slices
Plan per slice in `04-slices.md`; the log per slice in `slices/`.

- [x] 1. A failure on screen shows its request id — reviewed, fixed, full run green (`slices/01-request-id.md`)
- [x] 2. Every log line is JSON and carries the request id — reviewed (key leak via JSON error bodies fixed), full run + smoke green (`slices/02-json-logs.md`)
- [x] 3. Each search and booking-link fetch writes one closing line — reviewed, fixed, full run + smoke green (`slices/03-closing-line.md`)
- [x] 4. Every error under /api answers JSON with its request id — reviewed (with a whole-feature pass), full run green (`slices/04-error-bodies.md`)

## Assumptions and open questions
Answered by the owner on 2026-12-10, after the review of slice 4:
1. **Transport failures count as a credit**: kept. A call is counted once the
   HTTP client accepts it, so a DNS/connect/TLS failure that never reached
   ignav counts too; the monthly sum errs high.
2. **A missing or renamed `ignav_id`**: yes, generically.
   `bookingRefsDropped` counts every offer that yields no booking reference
   (missing, not a string or malformed); an owner follow-up after slice 3.
3. **A very long unknown `/api/` path gives a cut log line**: later (roadmap
   phase 0, item 5, cleanup). Symfony's own 404 `error` line holds the path;
   past ~4 KB it exceeds PHP-FPM's 8192-byte `log_limit` and is no longer
   JSON. Options: cap long strings in `JsonLogFormatter`, or log
   `NotFoundHttpException` below `notice`.
4. **`/api` and `/apifoo` are not under `/api/`**: fine as is (Gate 2's
   `/api/*`); they answer Symfony's HTML 404 without an id.
5. **PHP 8.4 at minimum**: `api/composer.json` required `>=8.2`, which
   blocked typed constants; the owner wants `>=8.4`, as `AGENTS.md` says.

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
