# GHCR: the php dev image

The image development and the quality gates run in: `docker/php/Dockerfile`,
target `dev` (base plus pcov). Why it comes from a registry:
`docs/history/quality-gates/02-architecture.md`, decision 9.

- **Package:** `ghcr.io/chrisdejager/flights-php-dev`, created by the
  dev-image workflow's first push with GHCR's default visibility, and linked
  to this repository by the OCI label `org.opencontainers.image.source`.
  Separate from the production images `flights-php` and `flights-nginx`
  (`deployment.md`). Its visibility is not checked from the repo: the owner
  checks it, and that this repository has Actions access, in the package's
  settings on GitHub. Without Actions access CI's pull fails and
  `make php-image` builds the image in the job instead: still green, but
  minutes slower.
- **Platform:** `linux/amd64` only.
- **Tag:** the output of `docker/php-image-tag.sh`, a 12-character sha256 over
  the path and contents of every file git sees in `docker/php/` (tracked
  files with their uncommitted edits, and new files that are not ignored),
  the dev stage's build context. Ignored files such as `.DS_Store` do not
  count, so a laptop computes the same tag as CI. One tag is one set of
  inputs, so a pulled image always matches the Dockerfile on disk.
  `docker/php/prod.ini` is in that context too, though
  only `prod` reads it: a change there gives a new tag for the same image,
  never a stale one.
- **Pushed by:** `.github/workflows/dev-image.yml`, on a push that changes
  `docker/php/`, the tag script or the workflow, and by hand
  (`workflow_dispatch`, with `force` to rebuild an existing tag, e.g. for a
  newer base image). It pushes unless the tag exists, with the workflow's own
  `GITHUB_TOKEN` (`packages: write`): no secret to manage. Nothing else
  pushes. A run with `force` overwrites the tag, but a machine that already
  has that tag keeps its old image, because `make php-image` prefers the
  local one. Get the new one there with:

  ```bash
  docker rmi ghcr.io/chrisdejager/flights-php-dev:$(sh docker/php-image-tag.sh)
  make php-image
  ```

- **Pulled by:** `make php-image`, which `setup`, `up`, `test-offline`, the
  PHP gates (`phpstan`, `coverage`, `mutation`) and `audit` (for `composer
  audit`) run first. It uses the local image with this tag, else pulls it,
  else builds it here, and prints which of the three it did. CI's `test` and
  `quality` jobs, and the `audit` job of the audit workflow
  (`.github/workflows/audit.yml`), log in with their `GITHUB_TOKEN`
  (`packages: read`) and run it too. On the push that changes
  `docker/php/`, CI runs next to the dev-image workflow, so that run usually
  builds the image itself.

## Who can pull

- **A laptop:** optional. `docker login ghcr.io` with a **classic** GitHub
  token that has only `read:packages` (fine-grained tokens do not support
  packages). Without it, `make php-image` builds the image locally. On an
  arm64 laptop (Apple Silicon) skip the login: the image is `linux/amd64`
  only, so a pulled one runs emulated and slow, while the local build is
  native. That holds while the package needs a login to pull (see
  *Package*).
- **CI:** the job's `GITHUB_TOKEN`, as above.
- **Claude cloud sessions:** the cloud environment has a network secret for
  `ghcr.io` named **"GHCR read:packages token"**: a classic token with only
  `read:packages`, of type Bearer, saved base64-encoded. The session proxy
  adds it as a fixed `Authorization` header to every request to `ghcr.io`,
  so there is no `docker login` and no variable holding it. The image layers
  come from `pkg-containers.githubusercontent.com`; the environment's network
  is unrestricted, so that host is reachable without an allowed-hosts entry
  (with limited network access it would have to be added). When the token
  expires, save a new one the same way in the environment's settings.

## Claude cloud sessions: the SessionStart hook

`.claude/hooks/cloud-up.sh` (in `.claude/settings.json`, matcher
`startup|resume`) runs only when `CLAUDE_CODE_REMOTE=true`. It starts dockerd
when it is down (a resumed session restarts the machine: files stay,
processes do not), after removing pid files that no longer name a running
`dockerd` or `containerd`, with `--registry-mirror=https://mirror.gcr.io`
against Docker Hub's rate limit. It then writes the git-ignored
`compose.override.yaml`, which makes the php and node containers trust the
session proxy's CA (`SSL_CERT_FILE`, `NODE_EXTRA_CA_CERTS`), and runs
`make setup`. Rerunning it is safe: with docker up it only rewrites the same
override and reruns `make setup`. After a restart in the middle of a session
no hook runs; run it by hand:

```bash
CLAUDE_CODE_REMOTE=true CLAUDE_PROJECT_DIR="$PWD" bash .claude/hooks/cloud-up.sh
```

**Known limit:** in a cloud session the pull is the path that works. The
local fallback build of the dev image downloads Alpine packages (`apk`) and
the pcov tarball inside `docker build`, where the proxy's CA is not trusted
(the override only reaches containers that compose runs, not build steps),
so it fails there unless the base image was made to trust the CA by hand.
