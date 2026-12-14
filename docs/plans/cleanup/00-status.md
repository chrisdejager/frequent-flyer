# Cleanup (roadmap phase 0, item 5)

**State:** built, reviewed, all gates green; pull request open: [#6](https://github.com/chrisdejager/frequent-flyer/pull/6).
**Mode:** light, by the owner's choice (2026-12-13): no product, architecture
or program-design doc, because nothing a user sees changes and the diff is
small. One slice, test first, reviewed, one pull request.

**Resume here:** after the merge, move this folder to `docs/history/`.

## Scope

What the baseline
([`way-of-working/baseline.md`](../way-of-working/baseline.md)) and the
debuggability review (open question 3) left for cleanup, checked against the
code on 2026-12-13:

- [x] A very long unknown `/api/` path no longer gives a cut log line:
      `JsonLogFormatter` cuts a text to 1024 bytes on a character boundary,
      marked `…[cut: <bytes> bytes]`, and a line still over 8000 bytes leaves
      its context out. Red first: three new tests in `JsonLogFormatterTest` and
      `ClosingLineTest::test_every_line_of_a_long_path_fits_in_one_php_fpm_line`.
- [x] The orphaned `api/tests/Fixtures/brightdata-ams-hel.json` removed.
- [x] The empty `api/src/Controller/` removed, and its line in the
      framework-bundle recipe's file list in `api/symfony.lock` (review).
- [x] Doc drift: `compose.prod.yaml` no longer says CI is "later";
      `docs/deployment.md` links I7 to where it is defined.
- Already gone before this item: the rules list and the missing ports in
  `architecture.md`, the stray tags in `general-flight-finder/00-status.md`,
  and the dead `ConnectsRequestedRoute` (now `ServesAirportPair`).

## Owner decisions (2026-12-13)

1. **Light process**, not the four gates (above).
2. **Cap long strings in `JsonLogFormatter`**, not logging a 404 below
   `notice`: it holds whatever log call brings a long text, and the 404 stays
   in the log.
3. **The success run of `scripts/deploy.sh` is left out**: it needs SSH to the
   VPS, which a cloud session lacks. It moves to the roadmap's list of earlier
   findings, for the owner.

## Assumptions

1. **1024 bytes per text, 8000 bytes per line.** A 404 holds its path twice
   (message and exception), so two cut texts plus the rest stay far under
   8192; 8000 leaves room for the newline. A JSON escape can grow a text (a
   control character becomes six bytes), which the line limit catches.
   Changing either is one constant.
2. **Bytes, not characters**, because PHP-FPM's limit is in bytes; the cut
   never splits a UTF-8 character (`mb_strcut`).

## Review (2026-12-13)

Approved with two minor findings, both closed: the `src/Controller` line in
`api/symfony.lock` removed; `log_limit` pinned (owner: "pin it"). The 8192
came only from the php image's own `php-fpm.d/docker.conf`; without it
php-fpm cuts at 1024 bytes. `docker/php/fpm-log.conf`, copied into the prod
image as `zz-log.conf`, now sets `log_limit = 8192`,
`catch_workers_output = yes` and `decorate_workers_output = no`, and
`scripts/smoke-test.sh` checks the effective values (`php-fpm -tt`). Proven
in the prod image with those lines deleted from `docker.conf`: still 8192.
`make smoke` could not build the nginx image here (`npm ci` fails inside the
build in this environment); CI runs it on the pull request.
