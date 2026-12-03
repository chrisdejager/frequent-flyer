# The interface for local development: every tool runs in a container, so the
# host only needs Docker. `make help` lists the targets.

.DEFAULT_GOAL := help
.PHONY: help setup up down sh test phpunit test-offline web-test build smoke \
	quality phpstan coverage mutation mutation-all typecheck docs-check

# Project settings for the quality gates; override one per run, e.g.
# `make mutation INFECTION_BASE=main`.
#
# Mutation testing checks the lines that differ from the merge base with this
# ref. A stale origin/main gives a wrong diff, so `make mutation` prints the
# merge base it used; fetching stays with you (git fetch origin main), so the
# gate itself needs no network.
INFECTION_BASE ?= origin/main

# Run as the host user, so files the containers write stay yours (compose.yaml).
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)

PHP  := docker compose run --rm --no-deps php
NODE := docker compose run --rm --no-deps node

# The quality gates run without network, locally as in CI: a gate that needs
# the internet is not a gate (docs/plans/quality-gates/01-product.md). Plain
# `docker run`, because `compose run` has no --network option. The whole repo
# is mounted, because the docs check reads docs/ and the READMEs.
# $(call gate_node,<dir>) and $(call gate_php,<dir>) run in <dir> of the repo,
# in the image of the node or php service. Findings name files under /repo,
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
	$(shell docker compose config --images php)

# Every Markdown file the docs check parses: docs/ and the READMEs.
DOCS = $(shell find * \( -name node_modules -o -name vendor \) -prune -o \
	\( -path 'docs/*.md' -o -name README.md \) -print | sort)

help: ## List the targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F ':.*## ' '{printf "  %-13s %s\n", $$1, $$2}'

# Safe to rerun: after a fresh clone, and after switching branches (new
# dependencies in composer.lock or package-lock.json). It never overwrites
# api/.env.local.
setup: ## Prepare for first use or after switching branches (safe to rerun)
	@test -f api/.env.local || { printf 'IGNAV_API_KEY=\n' > api/.env.local; \
		echo "Created api/.env.local"; }
	docker compose build php
	$(PHP) composer install --no-interaction
	$(NODE) npm install
	docker compose run --rm --no-deps -v "$(CURDIR)/tools/docs-check:/docs-check" -w /docs-check node npm install
	@grep -q '^IGNAV_API_KEY=..*' api/.env.local || \
		echo "Note: IGNAV_API_KEY in api/.env.local is empty, so searches answer 503 (README, Setup)."

up: ## Start the dev stack (app at http://localhost:8080)
	docker compose up

down: ## Stop the dev stack
	docker compose down

sh: ## Shell in the PHP container
	$(PHP) sh

test: phpunit web-test ## PHP suite and frontend suite

phpunit: ## PHP suite
	$(PHP) php bin/phpunit

# Proves that no test touches the network (AGENTS.md), like CI does. Through
# the same offline helper as the gates, so the php image's name follows the
# compose project (a hard-coded flights-php only existed in a clone named flights).
test-offline: ## PHP suite without network access
	docker compose build php
	$(call gate_php,api) php bin/phpunit

web-test: ## Frontend suite
	$(NODE) npm run test

build: ## Frontend production build
	$(NODE) npm run build

smoke: ## Build the production images and smoke-test them without internet
	docker compose -f compose.prod.yaml build
	scripts/smoke-test.sh

# Cheapest first; make stops at the first red one. coverage runs the PHP suite
# once; mutation reuses that run. The CRAP check comes between them as the
# feature grows.
quality: phpstan coverage mutation typecheck docs-check ## All quality gates, without network

# Level max with strict-rules and the PHPUnit extension (api/phpstan.dist.neon).
# The php image is built first, as for test-offline: the php service has no
# image of its own to pull, and a cached build is quick. The raw format gives
# one line per finding, `file:line:message [identifier=...]`; -v adds the
# identifier, which names the rule.
phpstan: ## Static analysis of the backend code (PHPStan)
	@docker compose build --quiet php
	$(call gate_php,api) vendor/bin/phpstan analyse --no-progress --error-format=raw -v

# The PHP suite once, with pcov (the php image's dev stage): Crap4J, coverage
# XML and JUnit in api/var/coverage/. The old reports go first, so no later
# gate reads a stale one.
coverage: ## PHP suite with coverage, reports in api/var/coverage/
	@docker compose build --quiet php
	rm -rf api/var/coverage
	$(call gate_php,api) php bin/phpunit --coverage-crap4j var/coverage/crap4j.xml \
		--coverage-xml var/coverage/coverage-xml --log-junit var/coverage/junit.xml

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
