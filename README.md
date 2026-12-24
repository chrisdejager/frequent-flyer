# Frequent Flyer

For people who fly the same routes again and again. Save a route once, with
your own airports, airlines and conditions, and find the best flight in one
click, booked directly with the airline. One screen shows everything the choice
depends on: price, connections, baggage costs and what each option does for
your loyalty status, ranked by price and status.

A route has one or more airports on each side (a place can have several) and
one or more airlines; more airlines give more options to compare. Its
conditions are how many connections, how long a connection may take, and when
you want to depart and arrive.

**Status: MVP; your own route is being built.** Not everything above is
built yet. *Edit route* sets up your airports (up to three per side),
airlines, connections, connection airports and times per direction, and the
Search button says how many flight-data calls a search costs; *+ Exception
for…* gives one airport pair its own conditions (an exception for one
direction only is still to come). A search follows the route in
the address (`?route=`), so a link or a bookmark opens that route, and the
app remembers the last one on the device. Without one, the default route
opens: Amsterdam to Helsinki (direct flights) and Turku (one connection via
Stockholm or Copenhagen), for Finnair, SAS and KLM. One-way or round trip, a
day forward or back per leg, sorted by price, and a Book button that opens
the airline's own booking page. Prices come from [ignav](https://ignav.com).
Baggage costs are deliberately not included yet (ADR-0005).

**Still to come:** saved routes, any airport, users by invitation, baggage
costs, and the ranking by loyalty status. See the [roadmap](docs/roadmap.md).

**Built with:** PHP 8.4 and Symfony 7.4 LTS (API, domain-driven design), Vue 3
with TypeScript and Vite (frontend), PHPUnit and Vitest for tests, all running
in Docker via a Makefile.

- [Roadmap](docs/roadmap.md): phases, and what is still open
- [Architecture](docs/architecture.md): components and the search flow, as diagrams
- [Decisions](docs/adr/README.md): architecture decision records
- [Plans](docs/plans/README.md): features in progress; finished ones are in [history](docs/history/README.md)

## Setup

Docker is the only thing the host needs. Run this once after cloning, and
again after switching branches; it is safe to rerun:

```bash
make setup
```

It gets the php dev image (pulled from GHCR when you have read access, else
built here: [`docs/external/ghcr.md`](docs/external/ghcr.md)), installs the
dependencies and creates `api/.env.local`, which git ignores. Fill in:

| Variable | Where from |
|---|---|
| `IGNAV_API_KEY` | ignav.com: 1,000 free requests per month, only successful calls count |

This is a personal tool, not a service: everyone who runs it uses their own
key.

Without a key the app starts, and a search answers 503 "Flight search is not
configured: IGNAV_API_KEY is empty." A key that ignav rejects gives a 503 too.

## Running locally

```bash
make up
```

Open http://localhost:8080. `make help` lists all targets.

## Testing

```bash
make test            # PHP suite + frontend suite
make test-offline    # PHP suite without network access
make quality         # quality gates, without network (see AGENTS.md)
```

How the parts fit together: [`docs/architecture.md`](docs/architecture.md).

## To the VPS

Production runs from two images with the code baked in (`docker/php/Dockerfile`
target `prod`, `docker/nginx/Dockerfile`); see ADR-0007. Deploying, server
setup and rollback: [`docs/deployment.md`](docs/deployment.md). Locally they don't run
by default: check them with the smoke test, which starts them without internet
access and tears them down again.

```bash
docker compose -f compose.prod.yaml build
scripts/smoke-test.sh
```

Only when you want to click through the production build yourself:

```bash
cp app.env.example app.env        # fill in; git-ignored
docker compose -f compose.prod.yaml up -d     # http://127.0.0.1:8081
docker compose -f compose.prod.yaml down      # when done
```

## License

MIT, copyright (c) 2026 Chris de Jager. See [`LICENSE`](LICENSE).
