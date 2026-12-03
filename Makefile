# The interface for local development: every tool runs in a container, so the
# host only needs Docker. `make help` lists the targets.

.DEFAULT_GOAL := help
.PHONY: help setup up down sh test phpunit test-offline web-test build smoke \
	quality phpstan typecheck docs-check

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
# the repo root in the container.
gate      = docker run --rm --network none --user "$(HOST_UID):$(HOST_GID)" -v "$(CURDIR):/repo" -w /repo$(if $(1),/$(1))
gate_node = $(call gate,$(1)) -e HOME=/tmp $(shell docker compose config --images node)
gate_php  = $(call gate,$(1)) $(shell docker compose config --images php)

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

# Cheapest first; make stops at the first red one. The other PHP gates
# (coverage, CRAP, mutation) come after PHPStan as the feature grows.
quality: phpstan typecheck docs-check ## All quality gates, without network

# Level max with strict-rules and the PHPUnit extension (api/phpstan.dist.neon).
# The php image is built first, as for test-offline: the php service has no
# image of its own to pull, and a cached build is quick. The raw format gives
# one line per finding, `file:line:message [identifier=...]`; -v adds the
# identifier, which names the rule.
phpstan: ## Static analysis of the backend code (PHPStan)
	@docker compose build --quiet php
	$(call gate_php,api) vendor/bin/phpstan analyse --no-progress --error-format=raw -v

typecheck: ## Type-check the frontend (vue-tsc)
	$(call gate_node,web) npm run typecheck

docs-check: ## Parse every Mermaid block in docs/ and the READMEs
	@$(call gate_node) node tools/docs-check/check.mjs $(DOCS)
