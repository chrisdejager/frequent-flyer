# Slice 5: the php dev image from GHCR

Plan: `../04-slices.md`, slice 5; Gate 2 decision 9 and the Gate 3 addendum.
Reference: the owner's `taskmaster` (tag script, `dev-image` workflow,
`php-image` target, cloud hook), followed unless noted below.

## Steps

- [x] `docker/php-image-tag.sh`: 12-character sha256 over the path and
  contents of every file in `docker/php/` (`sha256sum`, or `shasum -a 256` on
  macOS); after review only the files git sees there — 2026-12-03
- [x] `.github/workflows/dev-image.yml`: on a push that changes
  `docker/php/**`, the tag script or itself, and `workflow_dispatch` with
  `force`; logs in with `GITHUB_TOKEN` (`packages: write`), builds context
  `docker/php` `--target dev` with the OCI source label, pushes
  `ghcr.io/chrisdejager/flights-php-dev:<tag>` unless it exists — 2026-12-03
- [x] `compose.yaml`: php
  `image: ${PHP_IMAGE:-ghcr.io/chrisdejager/flights-php-dev}:${PHP_IMAGE_TAG:-local}`
  next to `build` — 2026-12-03
- [x] `Makefile`: `PHP_IMAGE`, `PHP_IMAGE_TAG` (error if empty), `php-image`
  (local → pull → build, never push, prints which); `setup`, `up`,
  `test-offline`, `phpstan`, `coverage` (and through it `mutation`,
  `mutation-all`) depend on it; no `docker compose build php` left outside
  its fallback; `gate_php` runs `$(PHP_IMAGE):$(PHP_IMAGE_TAG)` — 2026-12-03
- [x] `.github/workflows/ci.yml`: `test` and `quality` get
  `packages: read`, log in to GHCR and run `make php-image` before installing;
  the `test` job's offline step is `make test-offline`; `images` unchanged —
  2026-12-03
- [x] `.claude/hooks/cloud-up.sh` and a second SessionStart group in
  `.claude/settings.json` (matcher `startup|resume`, timeout 900; the
  existing hook unchanged); `.gitignore`: `/compose.override.yaml` — 2026-12-03
- [x] `docs/external/ghcr.md` (new), `AGENTS.md` (*Running*: `php-image`),
  `README.md` (*Setup*), `docs/architecture.md` (*The php dev image*, with
  the addendum's flowchart as built) — 2026-12-03

## How proven (2026-12-03, on `6d1df33` + this slice's changes)

- **The tag follows `docker/php/` and nothing else.** Start `fdde96809e2a`;
  a line appended to `docker/php/Dockerfile` → `480e43316682`; reverted →
  `fdde96809e2a`; a new empty file in `docker/php/` → `6152b4506bfc`
  (removed); a line appended to `docker/nginx/default.conf` → `fdde96809e2a`
  (reverted). From another working directory: `fdde96809e2a`. With
  `shasum -a 256` instead of `sha256sum`: `fdde96809e2a`.
- **`PHP_IMAGE_TAG` empty stops make**: with a `PATH` without `sha256sum` and
  `shasum`, `make help` prints `php-image-tag.sh: needs sha256sum (Linux) or
  shasum (macOS)` and `Makefile:27: *** docker/php-image-tag.sh printed no
  tag, see its message above.  Stop.`, exit 2.
- **`make php-image`, build path**: no local image with the tag, and GHCR
  has none yet (the workflow first runs on the push):
  `Error response from daemon: … flights-php-dev:fdde96809e2a: not found`,
  `php image: could not pull ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a
  (not built by CI yet, or no GHCR access): building it here.`, then
  `Image ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a Built`. The
  layers came from the build cache (this session's earlier dev-stage build,
  on a base image the orchestrator made trust the proxy CA, see
  *Known limit*). The image lists `pcov` in `php -m`.
- **`make php-image`, local path**: right after,
  `php image: ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a is local.`
- **The gates run the tagged image**: `make quality` runs
  `docker run --rm --network none … ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a vendor/bin/phpstan …`.
  Inside a recipe, `docker compose config --images php` answers
  `ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a`, the same image; see
  the deviation on `gate_php` for why the helper does not ask compose.
- **The hook**, run by hand with dockerd already running
  (`CLAUDE_CODE_REMOTE=true CLAUDE_PROJECT_DIR=$PWD bash .claude/hooks/cloud-up.sh`),
  twice: exit 0, dockerd untouched (same pid, still
  `--registry-mirror=https://mirror.gcr.io`), `compose.override.yaml`
  rewritten (only its first comment line differs from the hand-written one),
  `make setup` ran (`php image: … is local.`, Composer and both `npm install`
  up to date), 13 s. Without `CLAUDE_CODE_REMOTE`: exit 0, nothing written.
  With `CLAUDE_PROJECT_DIR` unset: exit 0, nothing written (see deviations).
  The pid-file check, sourced from the script: the real `docker.pid` → names
  `dockerd`; a pid file holding a bash pid → not `dockerd`; a missing file →
  not `dockerd`; the real `containerd.pid` → `containerd`. The cold start
  itself (dockerd down, stale pid files) was not repeated here: stopping
  dockerd would stop the orchestrator's session; that code is taskmaster's
  unchanged.
- **`make quality` green**: `php image: … is local.`, PHPStan clean,
  `OK (146 tests, 379 assertions)` with coverage, `Mutation testing: src lines
  changed since origin/main (merge base e64b58d): 21`, `mutation: 13 mutants,
  0 surviving (0 escaped, 0 not covered), MSI 100% (minimum 100%)`, vue-tsc
  clean, `11 of 11 Mermaid blocks in 51 files parse`.
- **`make test` green**: `OK (146 tests, 379 assertions)`, `Tests 83 passed (83)`.
- **`make test-offline` green**: `php image: … is local.`, then
  `docker run --rm --network none … flights-php-dev:fdde96809e2a php bin/phpunit`,
  `OK (146 tests, 379 assertions)`.

## Proven after the push (by the orchestrator, on `f1d671b`)

- **The workflow pushes**: the `dev image` run on `f1d671b` built and pushed
  `ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a`.
- **The pull path**, in this session, with the local image removed:
  `make php-image` printed
  `php image: pulled ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a from GHCR.`;
  the pulled image has pcov.
- **A second run skips**: a dispatched run (no `force`) printed
  `ghcr.io/chrisdejager/flights-php-dev:fdde96809e2a already exists, nothing to build.`

## Still open (unproven until CI runs on a pull request)

- CI's `test` and `quality` jobs pull the image with their `GITHUB_TOKEN`
  (`packages: read`): their image step prints `php image: pulled … from GHCR.`
  (on a push that changes `docker/php/` it may print the build line: CI and
  the dev-image workflow start together).
- `make test-offline` green in CI's `test` job.
- A fresh cloud session reaches `make quality` green through the hook alone.

## Review fixes (on `f1d671b`)

1. **`docs/external/ghcr.md`, forced rebuild**: a `force` run overwrites the
   tag, but `make php-image` prefers a local image, so a machine keeps the old
   one; the doc gives `docker rmi …:$(sh docker/php-image-tag.sh)` and
   `make php-image`.
2. **Visibility not claimed**: the doc no longer calls the package private.
   It is created by the workflow with GHCR's default visibility, linked by
   the OCI label; the owner checks visibility and the repository's Actions
   access in the package settings (without it CI falls back to a full build:
   green, slow). The Makefile comment no longer says "private" either.
3. **arm64 laptops**: the image is `linux/amd64` only; the doc says to skip
   the GHCR login on Apple Silicon so `make php-image` builds natively
   (multi-arch left open for the owner).
4. **The tag hashes only the files git sees in `docker/php/`**
   (`git ls-files -co --exclude-standard`: tracked files with their
   uncommitted edits, new files that are not ignored; a tracked file deleted
   from disk is skipped; each path once, with the `./` prefix `find` gave).
   `.DS_Store` is now in `.gitignore`. Proven, every case reverted:
   - current tree: `fdde96809e2a`, unchanged (same files, same paths), from
     the repo root, from `/tmp`, with `sh` (dash) and `bash`;
   - a line appended to the Dockerfile → `480e43316682`; reverted →
     `fdde96809e2a`;
   - a new untracked file → `6152b4506bfc` (the same as with `find`);
   - `docker/php/.DS_Store` before the `.gitignore` line → `851baa0b1667`;
     with it → `fdde96809e2a`;
   - `prod.ini` untracked but not ignored → `fdde96809e2a` (still counted);
     a tracked `prod.ini` deleted from disk → `9d6f52a7773f`;
   - without `git` on the `PATH`:
     `php-image-tag.sh: needs git and a git checkout of the repo`, exit 1
     (and so make stops: `PHP_IMAGE_TAG` empty).
5. **The hook skips when `dockerd` is not installed**: with a `PATH`
   without docker it prints `dockerd is not installed, skipping the docker
   setup`, exit 0, and writes nothing.

## Known limit

In a cloud session the local fallback build of the dev image fails unless the
base image was made to trust the proxy CA by hand (as it was here): `apk` and
the pcov tarball download inside `docker build`, where `compose.override.yaml`
does not reach. So in the cloud the pull path is the one that works
(`docs/external/ghcr.md`).

## Deviations from Gate 3 and from taskmaster

- **`gate_php` names the image from the Makefile's variables**, not from
  `docker compose config --images php`. `$(shell)` does not get exported
  variables before GNU make 4.4, and this session and `ubuntu-24.04` have
  make 4.3. Measured with a probe target: `$(shell docker compose config
  --images php)` → `ghcr.io/chrisdejager/flights-php-dev:local`; the same
  command in the recipe → `…:fdde96809e2a`. The `local` tag would have run
  the gates in a stale or missing image. compose reads the same two variables,
  so both still name one image.
- **`up` also runs `php-image`** (as in taskmaster), besides the targets
  Gate 3 lists.
- **CI `test`**: its offline step ran `"$COMPOSE_PROJECT_NAME-php"`, a name
  that no longer exists once the php service has an `image:`; it is now
  `make test-offline`. The step that gets the image writes `PHP_IMAGE_TAG`
  to `$GITHUB_ENV` (and the `quality` job exports it), so the plain
  `docker compose run php …` install commands use the same tag as make, not
  `local`.
- **`.claude/settings.json`**: the cloud hook is a second SessionStart group
  with matcher `startup|resume`; the existing skills hook keeps its own group
  without a matcher. Taskmaster put both under the matcher, which would have
  changed when the existing hook runs.
- **The hook exits when `CLAUDE_PROJECT_DIR` is empty**: `cd ""` succeeds in
  bash, and a run by hand from `/tmp` (this session has
  `CLAUDE_CODE_REMOTE=true` in its environment) wrote `/tmp/compose.override.yaml`
  and ran `make` there. Taskmaster's `cd "$CLAUDE_PROJECT_DIR" || exit 0` has
  the same gap.
- **`php-image` says which path it took** for all three (taskmaster only for
  the build), and pulls with `--quiet`; the pull's error stays on stderr.
- **The image name is written out in the workflow** (`env.PHP_IMAGE`, as in
  the Makefile), not derived from the repository name: the repository is
  `frequent-flyer`, the package `flights-php-dev`. `actions/checkout@v4`,
  as in `ci.yml`.
- **The tag hashes all of `docker/php/`**, the dev stage's build context, as
  Gate 3 says. That includes `prod.ini`, which only `prod` reads: a change
  there gives a new tag for the same image (a rebuild, never a stale image).
  The prod build's other inputs (the repo root context: `api/`) are not in
  the dev stage and not in the tag.
- **`README.md`** (*Setup*) mentions the image, which `make setup` now gets.
- **No allowed host `pkg-containers.githubusercontent.com` was added** to the
  cloud environment: its network is unrestricted, so the host is reachable
  already. The Gate 2 addendum assumed limited network access.
- **The tag follows git's file list, not every file** (review fix 4): an
  ignored file in `docker/php/` is in the build context but not in the tag.
  Nothing in the Dockerfile copies one.

## Known gap

The tag covers the build context only. A build argument or a changed
`target:` in `compose.yaml` (or in the workflow) would change the image
without changing the tag. None today: the dev stage is built with its
defaults, `target: dev` in both places.
