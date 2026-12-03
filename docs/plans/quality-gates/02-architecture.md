# Architecture: quality gates

Read before writing: `Makefile`, `compose.yaml`, `docker/php/Dockerfile`,
`.github/workflows/ci.yml`, `api/composer.json`, `api/phpunit.dist.xml`,
`web/package.json`. No application code changes shape here, except the two
fixes Gate 1 asked for (the `toItinerary()` split, the test-code errors).

## Fit

Everything still runs in the dev containers through `make`, as today. The
gates are tools around the code, not part of the app: nothing reaches the
production image.

```mermaid
flowchart LR
    Dev(["Developer or agent"]) -->|make quality| Make[Makefile]
    CI(["GitHub Actions<br/>pull request, main"]) -->|same steps| Make
    Make --> PHP["php container (dev stage)<br/>PHPStan · PHPUnit + pcov · CRAP check · Infection"]
    Make --> Node["node container<br/>vue-tsc · Mermaid check"]
    PHP --> Api[(api/src, api/tests)]
    Node --> Web[(web/src)]
    Node --> Docs[(docs/**/*.md)]
    CI -->|network| Audit["composer audit · npm audit"]
```

## Domain map

Not affected.

## Endpoints

None.

## Data

None stored. Reports go where the tools and the owner's other projects put
them, inside `api/var/` (already git-ignored): coverage, the Crap4J and JUnit
reports in `api/var/coverage/`, Infection's log in `api/var/infection/`.

## Flow

`make quality` runs the gates in this order, cheapest first, and stops at the
first red one:

```mermaid
sequenceDiagram
    participant M as make quality
    participant S as PHPStan
    participant U as PHPUnit + pcov
    participant C as CRAP check
    participant I as Infection
    participant T as vue-tsc
    participant D as Mermaid check
    M->>S: analyse src and tests (max + strict rules)
    M->>U: run the suite once, with coverage
    U-->>C: Crap4J report
    M->>C: fail on any method with CRAP >= 10
    U-->>I: coverage + JUnit, reused (no second test run)
    M->>I: mutate lines changed since main, min MSI 100
    M->>T: type-check the frontend
    M->>D: parse every Mermaid block in docs/ and the READMEs
```

- **Changed code** means the lines that differ from the merge base with
  `main` (Infection's git-diff-lines). Infection then needs the repository's
  `.git`, so the gate mounts the whole repo into the php container and works
  in `api/`, instead of mounting only `api/`.
- **Without internet:** in CI the gate runs in a container with
  `--network none`, like the test suite today; dependencies are installed in an
  earlier step.
- **Full mutation run:** `make mutation-all`, on demand, same tool, no diff
  filter; reports the MSI, no threshold for now.
- **Audit:** `make audit` and its own CI job (`composer audit`, `npm audit` for
  `web/` and the docs check), on pull requests and weekly, because new
  advisories appear without any change in the repo.

## External

- New PHP dev dependencies: `phpstan/phpstan`, `phpstan/phpstan-strict-rules`,
  `phpstan/phpstan-phpunit`, `infection/infection`. Dev only; the prod image
  installs with `--no-dev`.
- New PHP extension in the dev image only: `pcov`, in a new `dev` stage of
  `docker/php/Dockerfile` (today `prod` builds `FROM base`, so `base` must stay
  free of it). `compose.yaml` switches to `target: dev`.
- New Node dev dependencies for the docs check: `mermaid` and `jsdom`, in their
  own folder `tools/docs-check/` with its own lockfile, so the app's
  `web/` dependencies do not grow.
- GitHub: the owner makes `test`, `quality` and `audit` required checks on
  `main` (settings, not code).
- No env vars.

## One-way doors

None. Every tool can be removed or swapped later; no data, identity or
external contract is created.

## Decisions

1. **PHPStan at level max with strict-rules and the PHPUnit extension**, no
   Symfony extension — the 3 `cast.useless` findings it might explain are
   fixed in code instead; one extension less to maintain.
2. **CRAP from PHPUnit's own Crap4J report**, checked by a small script of our
   own, as in flowkey and taskmaster: there is no standard gate tool for this in
   PHP. The limit (10) is a project setting in the Makefile; the script prints
   one line per offender.
3. **Infection through Composer** (owner, 2026-12-03), not a downloaded phar:
   the version is in `composer.lock` and the audit sees it.
4. **pcov for coverage**, the usual choice for coverage and the fastest;
   Xdebug (off by default) comes with debuggability, for the step debugger.
5. **One coverage run shared** by the CRAP check and Infection, to stay under
   the five-minute budget.
6. **The docs check in its own Node folder**, because `mermaid` brings a large
   dependency tree that has nothing to do with the app.
7. **Reports in `api/var/coverage/`** (owner, 2026-12-03, revised): no
   standard exists; this follows the Symfony convention and flowkey and
   taskmaster, and needs no extra ignore rules. Replaces `var/quality/<part>/`.
8. **`test` stays its own CI job**; `quality` and `audit` are added next to it,
   and `images` waits for `test` and `quality`.
