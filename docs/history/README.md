# History

Finished plans and the session handoff log of the MVP, kept as a record of how
the code came to be. Not maintained: links and file names may be outdated, and
the older logs (`plan.md`, `progress.md`) are in Dutch.

The MVP started as a personal tool for one route (Amsterdam ⇄ Helsinki/Turku);
that route is now the demo route. Where the project goes next:
[`docs/roadmap.md`](../roadmap.md).

| Folder | What |
|---|---|
| [`flight-finder-phase-1/`](flight-finder-phase-1/00-status.md) | Intake, spec, plan and log of the first version |
| [`ignav-flightsource/`](ignav-flightsource/00-status.md) | Switching the fare source from Bright Data to ignav |
| [`round-trip/`](round-trip/00-status.md) | Round trip as two one-way searches |
| [`booking-link/`](booking-link/00-status.md) | Book button with an airline deep link |
| [`deployment/`](deployment/00-status.md) | Docker images, CI, smoke test, VPS |
| [`quality-gates/`](quality-gates/00-status.md) | `make quality`: PHPStan, CRAP, mutation testing, type check, docs check, audit |
| [`glossary-architecture-test/`](glossary-architecture-test/00-status.md) | `docs/glossary.md`, the context map, PHPat layer rules |
| [`rules-out-of-the-adapter/`](rules-out-of-the-adapter/00-status.md) | Demo-route rules in the domain, `TravelDate`, `BookingRef`, checked API answers |
| [`debuggability/`](debuggability/00-status.md) | Request id from screen to log, JSON logs, a closing line per request, JSON error bodies, `docs/debugging.md` |
| [`cleanup/`](cleanup/00-status.md) | Phase 0 cleanup: log lines that fit PHP-FPM, `log_limit` pinned, orphans removed, doc drift fixed |
| [`way-of-working/`](way-of-working/00-status.md) | Phase 0 as a whole: the baseline against way-of-working and the owner's decisions |
| [`your-own-route/`](your-own-route/00-status.md) | Phase 1: your own route in the address, conditions and exceptions per airport pair, the editor, the airport pair on every option |
| [`handoff.md`](handoff.md) | Session-by-session status log, newest first |
