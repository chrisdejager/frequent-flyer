# Program Design: glossary and architecture test

## Files

| File | Change | Why there |
|---|---|---|
| `api/composer.json`, `composer.lock` | + `phpat/phpat` `^0.12` in `require-dev` | dev tool, like PHPStan |
| `api/phpstan.dist.neon` | include PHPat's `extension.neon`, `phpat` parameters, register `LayerRules` | PHPat runs inside PHPStan |
| `api/tests/Architecture/LayerRules.php` | new: the two layer rules | PHPat's test class; not named `*Test.php`, so PHPUnit does not pick it up (decision 3) |
| `api/tests/Architecture/StrictTypesTest.php` | new: `strict_types` in every `src` file | PHPUnit, as before |
| `api/tests/Architecture/DomainPurityTest.php` | deleted | replaced by the two above |
| `api/src/Kernel.php` | + `declare(strict_types=1);` | found by `StrictTypesTest` |
| `docs/glossary.md` | new: the words, a table per context | Gate 2, *The glossary* |
| `docs/architecture.md` | + *Contexts* (map moved from the roadmap), + *Layers* (the rules), PHPat in *Quality gates*, the `DomainPurityTest` line in *Components* | current state of the system |
| `docs/roadmap.md` | *Bounded contexts* → a link to `architecture.md`; item 2 marked done at the end | the roadmap keeps the plan, not the current state |
| `AGENTS.md` | glossary in *Read this first*; the framework-free constraint and the quality-gates line name PHPat | agents find it |

```mermaid
flowchart LR
    Neon["phpstan.dist.neon"] -->|includes| Ext["vendor/phpat/phpat/extension.neon"]
    Neon -->|service, tag phpat.test| LR["tests/Architecture/LayerRules"]
    LR -->|rules on| Src["src/Domain, src/Application"]
    ST["tests/Architecture/StrictTypesTest"] -->|reads| All["every file in src"]
```

## Types & signatures

```php
// api/tests/Architecture/LayerRules.php
namespace App\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

final class LayerRules
{
    // PHPat::rule()->classes(Selector::inNamespace('App\Domain'))
    //     ->canOnlyDependOn()->classes(Selector::inNamespace('App\Domain'))
    //     ->because('...')
    public function test_the_domain_depends_only_on_the_domain(): Rule;

    // ... classes(inNamespace('App\Application'))->canOnlyDependOn()
    //     ->classes(inNamespace('App\Application'), inNamespace('App\Domain'))
    public function test_the_application_depends_only_on_itself_and_the_domain(): Rule;
}
```

```neon
# api/phpstan.dist.neon, additions
includes:
    - vendor/phpat/phpat/extension.neon
parameters:
    phpat:
        ignore_built_in_classes: true
        show_rule_names: true
services:
    -
        class: App\Tests\Architecture\LayerRules
        tags: [phpat.test]
```

```php
// api/tests/Architecture/StrictTypesTest.php
final class StrictTypesTest extends TestCase
{
    public function test_every_source_file_declares_strict_types(): void;
    public function test_the_source_directory_is_not_empty(): void;

    /** @return list<string> paths relative to api/ */
    private static function sourceFiles(): array;
}
```

`docs/glossary.md`: an intro (one meaning per word; the code may lag, and
then the row says when it follows), then one table per context with the
columns *Word*, *Meaning*, *In the code*, *Avoid*, *Code follows*.

## Call stack

`make phpstan` → PHPStan → PHPat extension → `LayerRules` (service) →
per rule, every class in the selected namespace → one error per dependency
outside the allowed namespaces: file, line, rule name, the class used.

`make phpunit` → `StrictTypesTest` → every `.php` file under `src` → list of
files without `declare(strict_types=1)`.

## Test plan

- `StrictTypesTest`
  - `test_every_source_file_declares_strict_types`: no `src` file lacks it.
    Red first on `Kernel.php`, green after the fix.
  - `test_the_source_directory_is_not_empty`: the list is not empty, so the
    first test cannot pass on a wrong path.
- `LayerRules`: no unit test of its own (PHPat is tested upstream). Proven
  once in the slice log by planting, each red with file and line, then green
  after removing it:
  1. a domain class using `App\Infrastructure\Source\IgnavFlightSource`;
  2. a domain class with only a docblock `@param \Psr\Log\LoggerInterface`;
  3. `SearchFlightsHandler` taking a `Psr\Log\LoggerInterface`;
  4. a comment in a domain class mentioning `Symfony\Component` stays green
     (the old test's false positive).
- Docs: `make docs-check` parses the new and moved diagrams.
- Everything: `make test` and `make quality` green on the final commit.

## Least confident decisions

1. **`ignore_built_in_classes` is enough** for what the domain uses from PHP
   (`\DateTimeImmutable`, `\DomainException`, `\BackedEnum`, `sprintf`). If
   the first run flags one, the rule allows it by name, not by turning the
   option off.
2. **No permanent guard that PHPat stays wired.** If someone drops the
   include, the rules pass silently. Kept simple on purpose; the planting
   proof covers this feature only.
3. **`LayerRules`, not `LayerTest`**: PHPUnit runs every `*Test.php` under
   `tests/` and fails on warnings, so a non-`TestCase` class named `*Test`
   would break `make test`.
4. **Mutation gate**: the only `src` change is the `declare` line in
   `Kernel.php`, which no mutator touches; expected MSI 100 with nothing to
   mutate.
