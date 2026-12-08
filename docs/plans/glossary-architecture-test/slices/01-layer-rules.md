# Slice 1 — Layer rules

Log of the steps, decisions and proofs. The checklist lives in `../00-status.md`.
Plan: `../04-slices.md`, slice 1; Gate 3 (`../03-program-design.md`): all of it.

- [x] 1a. `StrictTypesTest`, test first — done 2026-12-08:
  `api/tests/Architecture/StrictTypesTest.php` with
  `test_every_source_file_declares_strict_types` and
  `test_the_source_directory_is_not_empty`; paths relative to `api/`,
  sorted. Proven red first (`phpunit tests/Architecture/StrictTypesTest.php`):
  `missing declare(strict_types=1): src/Kernel.php`, 1 failure of 2 tests.
  Then `declare(strict_types=1);` in `api/src/Kernel.php`: green.
  `DomainPurityTest.php` deleted (Gate 2 decision 4).
- [x] 1b. PHPat — done 2026-12-08: `phpat/phpat` `^0.12` in `require-dev`
  (0.12.5 locked), through composer in the php container.
  `api/phpstan.dist.neon` includes `vendor/phpat/phpat/extension.neon`, sets
  `phpat.ignore_built_in_classes: true` and `phpat.show_rule_names: true`,
  and registers `App\Tests\Architecture\LayerRules` tagged `phpat.test`;
  the header comment says so. `api/tests/Architecture/LayerRules.php` holds
  the two rules, each with `because()`. Proven: `make phpstan` green on the
  first run, so `ignore_built_in_classes` covers everything the domain uses
  from PHP (Gate 3 least confident decision 1 holds; no class allowed by
  name).
- [x] 1c. The four plantings of Gate 3's test plan — done 2026-12-08, all
  in one `make phpstan` run, then removed (never committed). Raw output,
  the two lines PHPat's are relevant; planting 3 also drew two ordinary
  PHPStan errors (the unused property and the handler test's constructor
  calls), not shown:
  1. `src/Domain/Planting/UsesInfrastructure.php`, a constructor property of
     type `App\Infrastructure\Source\IgnavFlightSource` — red:
     `/repo/api/src/Domain/Planting/UsesInfrastructure.php:11:testTheDomainDependsOnlyOnTheDomain: App\Domain\Planting\UsesInfrastructure should not depend on App\Infrastructure\Source\IgnavFlightSource [identifier=phpat.testTheDomainDependsOnlyOnTheDomain]`
  2. `src/Domain/Planting/DocblockOnly.php`, only `@param \Psr\Log\LoggerInterface $logger`
     on an `object` parameter — red:
     `/repo/api/src/Domain/Planting/DocblockOnly.php:12:testTheDomainDependsOnlyOnTheDomain: App\Domain\Planting\DocblockOnly should not depend on Psr\Log\LoggerInterface [identifier=phpat.testTheDomainDependsOnlyOnTheDomain]`
  3. `SearchFlightsHandler` with a constructor property
     `\Psr\Log\LoggerInterface $logger` — red:
     `/repo/api/src/Application/SearchFlights/SearchFlightsHandler.php:21:testTheApplicationDependsOnlyOnItselfAndTheDomain: App\Application\SearchFlights\SearchFlightsHandler should not depend on Psr\Log\LoggerInterface [identifier=phpat.testTheApplicationDependsOnlyOnItselfAndTheDomain]`
  4. `src/Domain/Planting/CommentOnly.php`, a `//` comment mentioning
     `Symfony\Component` — green: no line for this file (the old test's
     false positive is gone).

  After removing them: `make phpstan` green, `make phpunit` 166 tests OK.
- [x] 1d. Docs — done 2026-12-08: `docs/architecture.md` gets *Layers*
  (the rules, the Mermaid diagram of Gate 2, the built-in and docblock
  notes, `StrictTypesTest`), PHPat in *Quality gates* (text and diagram),
  and the *Components* sentence no longer names `DomainPurityTest`.
  `AGENTS.md`: the framework-free constraint names PHPat's `LayerRules` and
  `StrictTypesTest`; the quality-gates paragraph names PHPat. Proven:
  `make docs-check` 17 of 17 Mermaid blocks parse.
- [x] 1e. Full run — done 2026-12-08 on `3223484` (after the review fix),
  `origin/main` fetched (merge base `960ab75`): `make test` green (PHP
  166 tests, 397 assertions; frontend 83 tests in 9 files); `make quality`
  green: PHPStan with PHPat no errors, PHP suite with coverage OK, CRAP all
  94 methods below 10, mutation 0 mutants on the 2 changed `src` lines
  (the `declare` in `Kernel.php`, as Gate 3 least confident decision 4
  expected), `vue-tsc` clean, 17 of 17 Mermaid blocks parse.

Decisions for slice 1:
1. `->canOnly()->dependOn()` instead of Gate 3's `->canOnlyDependOn()` —
   PHPat 0.12.5 marks `canOnlyDependOn()` `@deprecated` ("Use
   ->canOnly()->dependOn()"); same rule, no deprecated call. Deviation from
   Gate 3's signature comment only.
2. `StrictTypesTest` looks for `declare(strict_types=1);` with the
   semicolon, a little stricter than the old test's string without it.
3. The `because()` texts point to `docs/architecture.md`, *Layers*, so the
   reader of a failure finds the rule. PHPStan's raw error format (the one
   `make phpstan` uses) prints the rule name, not the tip.
4. `docs/plans/way-of-working/baseline.md` still names `DomainPurityTest`:
   left as is, it is a dated measurement of that plan, not current state.

5. Known gap (review, 2026-12-08, verified by the reviewer): PHPat checks
   classes, not function calls. A planted domain file calling
   `\Symfony\Component\String\u($s)` gave no error. Documented in
   `docs/architecture.md`, *Layers*; no extra machinery (owner: keep it
   simple).

Deviations from Gate 3: decision 1 above only.
