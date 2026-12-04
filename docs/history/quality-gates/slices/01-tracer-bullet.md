# Slice 1: tracer bullet, `make quality` end to end (frontend side)

Plan: `../04-slices.md`, slice 1.

## Steps

- [x] `web/package.json` script `typecheck`: `vue-tsc --noEmit` — 2026-12-03
- [x] `tools/docs-check/`: `package.json`, `package-lock.json` (dev deps
  `mermaid` 12, `jsdom` 31 only), `check.mjs` with the built-in self-check —
  2026-12-03
- [x] `Makefile`: `quality` (`typecheck`, then `docs-check`), `typecheck`,
  `docs-check`; `setup` installs `tools/docs-check` — 2026-12-03
- [x] `.gitignore`: `tools/docs-check/node_modules/` — 2026-12-03
- [x] `.github/workflows/ci.yml`: job `quality`; `images` needs `test` and
  `quality` — 2026-12-03
- [x] `AGENTS.md` (*Way of working*, *Running*), `README.md` (*Testing*),
  `docs/architecture.md` (*Quality gates* with the Gate 2 *Fit* diagram, as
  far as it exists after this slice) — 2026-12-03

## Decisions

- **The gates run with `--network none` locally too, not only in CI.** `docker
  compose run` has no `--network` option, so the gate targets use plain
  `docker run` (as `test-offline` already does) with the repo mounted at
  `/repo`. CI then calls `make quality` unchanged: no variable, and a local
  green run proves the same offline property as CI. Dependencies are installed
  before, with network (`make setup` locally, `npm ci` steps in CI).
- **The node image comes from `compose.yaml`** (`docker compose config --images
  node`), so the Makefile does not repeat `node:22-alpine`. The `node` service
  itself is unchanged; `setup` installs `tools/docs-check` through it with an
  extra volume and working dir.
- **Which files are checked** is decided by the Makefile (`DOCS`): every
  `docs/**/*.md` and every `README.md`, pruning `node_modules` and `vendor`. 47
  files (with this log), 9 Mermaid blocks today.
- **`check.mjs` details** (beyond Gate 3's signature): it reports the file line
  of the error (fence line + the parser's "on line N"), drops Mermaid's source
  excerpt and caret so a finding is one line, reports an unclosed block as a
  failure, and prints a summary (`9 of 9 Mermaid blocks in 47 files parse`).
  No files given, a file that cannot be read, or files that hold no Mermaid
  blocks at all is exit 2, like the self-check: the check is not checking.
- **The self-check goes through the extraction** (review fix): the broken
  probe is a fenced Markdown string, sent through the same `mermaidBlocks()`
  and `failuresIn()` as the real files; unless exactly one failure comes back,
  exit 2. Before the fix, a broken fence regex gave `0 of 0 Mermaid blocks in
  47 files parse`, exit 0.
- **jsdom is needed**: without a DOM, Mermaid's DOMPurify fails
  (`DOMPurify.addHook is not a function`) on any flowchart with a label.
  `check.mjs` sets `window`/`document` from jsdom before it imports Mermaid;
  no shim dependency.

## Known gaps

- Fence detection is not full CommonMark: a Mermaid fence indented 4 or more
  spaces (in a list item) is skipped, and a ```` ```mermaid ```` line inside a
  longer ```` ````md ```` example block would be parsed as a diagram.
- `DOCS` is built with `$(shell find ...)`, which splits filenames with
  spaces. Such a file fails loudly (`ERROR ...: ENOENT`, exit 2), never passes
  wrongly; the repo uses kebab-case names.
- The check parses with Mermaid 12 from its lockfile; GitHub's renderer may run
  another version, so a diagram that passes here can still differ on GitHub.

## How proven (2026-12-03, on `d4b5548` + this slice's changes, not committed as tests)

- `make quality` green in ~5 s: `vue-tsc --noEmit` clean, `9 of 9 Mermaid
  blocks in 47 files parse`.
- A type error turns it red with one line and stops there (docs-check did not
  run):
  - in `web/src/api.ts`: `src/api.ts(30,14): error TS2322: Type 'string' is
    not assignable to type 'number'.`
  - in `web/src/components/LegColumn.vue`: `src/components/LegColumn.vue(2,7):
    error TS2322: ...` — `.vue` files are checked too.
- A broken Mermaid block (a missing `]` in `docs/architecture.md`) turns it
  red: `FAIL docs/architecture.md:106 Parse error on line 5: Expecting
  'CYLINDEREND', 'TAGEND', 'UNICODE_TEXT', 'TEXT', 'TAGSTART', got 'PE'`, then
  `8 of 9 Mermaid blocks in 47 files parse`, exit 1. Line 106 is the broken
  line.
- Self-check (after the review fix): with the probe made valid (`A --> B`),
  and separately with the fence regex broken (`mermaidx`), `make docs-check`
  exits 2: `SELF-CHECK FAILED: a deliberately broken Mermaid block was not
  reported, so this check proves nothing`.
- Files without any Mermaid block (`docs/adr/README.md docs/deployment.md`):
  `found no Mermaid blocks: the check is not checking`, exit 2.
- Other exits: no files → `usage: ...`, exit 2; a missing file → `ERROR
  docs/missing.md: ENOENT ...`, exit 2; an unknown diagram type and an unclosed
  block → one `FAIL path:line` each, exit 1.
- CI simulation: `node_modules` of `tools/docs-check` removed, `npm ci` through
  the compose `node` service (as the CI install step), then `make quality`
  (which runs with `--network none`): green.
- `make setup` reruns cleanly and installs both Node folders; `make test`
  green: 141 PHP tests, 83 frontend tests.

- Full run after the review fixes (on `5c31e1f` + the fixes): `make test`
  green, 141 PHP tests (256 assertions) and 83 frontend tests; `make quality`
  green, `9 of 9 Mermaid blocks in 47 files parse`.

Every deliberate break was reverted; `git status` shows only this slice's files.

## Deviations from Gate 3

- None in shape. Gate 3's call stack shows the docs check as
  `node tools/docs-check/check.mjs docs/**/*.md *.md`; the file list is the
  Makefile's `DOCS` (docs/ plus every README, as Gate 2 *Flow* says), not every
  root `*.md` (so `AGENTS.md`, which has no Mermaid, is not parsed).
