# The interface for local development: every tool runs in a container, so the
# host only needs Docker. `make help` lists the targets.

.DEFAULT_GOAL := help
.PHONY: help setup php-image up down sh test phpunit test-offline web-test build smoke \
	quality phpstan coverage crap mutation mutation-all typecheck docs-check audit

# Project settings for the quality gates; override one per run, e.g.
# `make mutation INFECTION_BASE=main`.
#
# The CRAP check fails on any method whose CRAP score is at or above this
# limit (code-quality: CRAP < 10).
CRAP_LIMIT ?= 10
#
# Mutation testing checks the lines that differ from the merge base with this
# ref. A stale origin/main gives a wrong diff, so `make mutation` prints the
# merge base it used; fetching stays with you (git fetch origin main), so the
# gate itself needs no network.
INFECTION_BASE ?= origin/main

# Run as the host user, so files the containers write stay yours (compose.yaml).
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

# The php dev image is built in CI (.github/workflows/dev-image.yml) and tagged
# by a hash of docker/php/, so the tag always matches the Dockerfile on disk.
# compose.yaml reads both; `make php-image` gets it (docs/external/ghcr.md).
export PHP_IMAGE := ghcr.io/chrisdejager/flights-php-dev
export PHP_IMAGE_TAG := $(shell sh docker/php-image-tag.sh)
ifeq ($(PHP_IMAGE_TAG),)
$(error docker/php-image-tag.sh printed no tag, see its message above)
endif

PHP  := docker compose run --rm --no-deps php
NODE := docker compose run --rm --no-deps node
# The node service in tools/docs-check/, the docs check's own Node folder.
DOCS_NODE := docker compose run --rm --no-deps -v "$(CURDIR)/tools/docs-check:/docs-check" -w /docs-check node

# The quality gates run without network, locally as in CI: a gate that needs
# the internet is not a gate (docs/plans/quality-gates/01-product.md). Plain
# `docker run`, because `compose run` has no --network option. The whole repo
# is mounted, because the docs check reads docs/ and the READMEs.
# $(call gate_node,<dir>) and $(call gate_php,<dir>) run in <dir> of the repo,
# in the image of the node or php service; php names its image from the
# variables above, because $(shell) does not see exported variables before
# GNU make 4.4, so `docker compose config --images php` would say `:local`
# there. Findings name files under /repo,
# the repo root in the container. Infection reads the git history; git config
# for it is passed as environment, so no git config file changes:
# - safe.directory: git refuses a repo owned by another uid than the container's.
# - diff.renames=false: Infection mutates only added and modified files (git's
#   A and M), so a moved and edited file (R) would never be mutated. Without
#   rename detection it is an added file, mutated in full.
gate      = docker run --rm --network none --user "$(HOST_UID):$(HOST_GID)" -v "$(CURDIR):/repo" -w /repo$(if $(1),/$(1))
gate_node = $(call gate,$(1)) -e HOME=/tmp $(shell docker compose config --images node)
gate_php  = $(call gate,$(1)) -e GIT_CONFIG_COUNT=2 \
	-e GIT_CONFIG_KEY_0=safe.directory -e GIT_CONFIG_VALUE_0=/repo \
	-e GIT_CONFIG_KEY_1=diff.renames -e GIT_CONFIG_VALUE_1=false \
	$(PHP_IMAGE):$(PHP_IMAGE_TAG)

# Every Markdown file the docs check parses: docs/ and the READMEs.
DOCS = $(shell find * \( -name node_modules -o -name vendor \) -prune -o \
	\( -path 'docs/*.md' -o -name README.md \) -print | sort)

help: ## List the targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F ':.*## ' '{printf "  %-13s %s\n", $$1, $$2}'

# Safe to rerun: after a fresh clone, and after switching branches (new
# dependencies in composer.lock or package-lock.json). It never overwrites
# api/.env.local.
setup: php-image ## Prepare for first use or after switching branches (safe to rerun)
	@test -f api/.env.local || { printf 'IGNAV_API_KEY=\n' > api/.env.local; \
		echo "Created api/.env.local"; }
	$(PHP) composer install --no-interaction
	$(NODE) npm install
	$(DOCS_NODE) npm install
	@grep -q '^IGNAV_API_KEY=..*' api/.env.local || \
		echo "Note: IGNAV_API_KEY in api/.env.local is empty, so searches answer 503 (README, Setup)."

# The image for the current docker/php/: the local one if it exists, else this
# exact tag from GHCR (may need read access, docs/external/ghcr.md),
# else built here. Never pushed: only CI pushes. A changed docker/php/ gives a
# new tag, so the image is never stale.
php-image: ## Get the php dev image: local, else pull from GHCR, else build here
	@if docker image inspect $(PHP_IMAGE):$(PHP_IMAGE_TAG) > /dev/null 2>&1; then \
		echo "php image: $(PHP_IMAGE):$(PHP_IMAGE_TAG) is local."; \
	elif docker pull --quiet $(PHP_IMAGE):$(PHP_IMAGE_TAG) > /dev/null; then \
		echo "php image: pulled $(PHP_IMAGE):$(PHP_IMAGE_TAG) from GHCR."; \
	else \
		echo "php image: could not pull $(PHP_IMAGE):$(PHP_IMAGE_TAG) (not built by CI yet, or no GHCR access): building it here."; \
		docker compose build php; \
	fi

up: php-image ## Start the dev stack (app at http://localhost:8080)
	docker compose up

down: ## Stop the dev stack
	docker compose down

sh: ## Shell in the PHP container
	$(PHP) sh

test: phpunit web-test ## PHP suite and frontend suite

phpunit: ## PHP suite
	$(PHP) php bin/phpunit

# Proves that no test touches the network (AGENTS.md), like CI does. Through
# the same offline helper as the gates, in the same php image.
test-offline: php-image ## PHP suite without network access
	$(call gate_php,api) php bin/phpunit

web-test: ## Frontend suite
	$(NODE) npm run test

build: ## Frontend production build
	$(NODE) npm run build

smoke: ## Build the production images and smoke-test them without internet
	docker compose -f compose.prod.yaml build
	scripts/smoke-test.sh

# Cheapest first; make stops at the first red one. coverage runs the PHP suite
# once; crap and mutation read its reports.
quality: phpstan coverage crap mutation typecheck docs-check ## All quality gates, without network

# Level max with strict-rules and the PHPUnit extension (api/phpstan.dist.neon).
# The php image comes first (php-image), as for test-offline. The raw format gives
# one line per finding, `file:line:message [identifier=...]`; -v adds the
# identifier, which names the rule.
phpstan: php-image ## Static analysis of the backend code (PHPStan)
	$(call gate_php,api) vendor/bin/phpstan analyse --no-progress --error-format=raw -v

# The PHP suite once, with pcov (the php image's dev stage): Crap4J, coverage
# XML and JUnit in api/var/coverage/. The old reports go first, so no later
# gate reads a stale one.
coverage: php-image ## PHP suite with coverage, reports in api/var/coverage/
	rm -rf api/var/coverage
	$(call gate_php,api) php bin/phpunit --coverage-crap4j var/coverage/crap4j.xml \
		--coverage-xml var/coverage/coverage-xml --log-junit var/coverage/junit.xml

# The Crap4J report above (api/tools/crap-check.php): one line per method with
# a CRAP score at or above CRAP_LIMIT. A report that lists no methods fails
# too: a coverage run that measured nothing must not pass.
crap: coverage ## CRAP check: fail on any method at or above CRAP_LIMIT
	$(call gate_php,api) php tools/crap-check.php var/coverage/crap4j.xml $(CRAP_LIMIT)

# Infection on the coverage above (api/tools/mutation.sh): only the src lines
# changed since the merge base with INFECTION_BASE, at MSI 100. Ends with one
# summary line; a surviving mutant is listed with file:line above it.
mutation: coverage ## Mutation testing of the changed src lines (MSI 100)
	$(call gate_php,api) sh tools/mutation.sh $(INFECTION_BASE)

mutation-all: coverage ## Mutation testing of all of api/src, reports the MSI
	$(call gate_php,api) sh tools/mutation.sh

typecheck: ## Type-check the frontend (vue-tsc)
	$(call gate_node,web) npm run typecheck

docs-check: ## Parse every Mermaid block in docs/ and the READMEs
	@$(call gate_node) node tools/docs-check/check.mjs $(DOCS)

# Known security advisories in the locked dependencies: api/composer.lock and
# the package-lock.json of web/ and tools/docs-check/. Not a quality gate: it
# needs network (the advisory databases), and its result changes without any
# change in the repo, so CI runs it on pull requests and weekly
# (.github/workflows/audit.yml). All three parts run, so one red run lists
# every finding; it fails on an advisory of any severity, in both tools (their
# defaults), and nothing is ignored. Each tool prints its own report: a block
# per advisory (composer) or per vulnerable package (npm).
audit: php-image ## Known security advisories in the locked dependencies (needs network)
	@status=0; \
	echo "== composer audit (api/composer.lock)"; \
	docker compose run --rm --no-deps -e COMPOSER_HOME=/tmp/composer php composer audit --locked || status=1; \
	echo "== npm audit (web/package-lock.json)"; \
	$(NODE) npm audit || status=1; \
	echo "== npm audit (tools/docs-check/package-lock.json)"; \
	$(DOCS_NODE) npm audit || status=1; \
	exit $$status
