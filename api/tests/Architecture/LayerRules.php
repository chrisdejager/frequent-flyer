<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * The layer rules (docs/architecture.md, Layers), checked by PHPat inside
 * PHPStan: registered as a service in phpstan.dist.neon, so a violation fails
 * `make phpstan` with the file and the line. Not named *Test: it is no
 * PHPUnit test case, and PHPUnit runs every *Test.php under tests/.
 */
final class LayerRules
{
    public function test_the_domain_depends_only_on_the_domain(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Domain'))
            ->canOnly()
            ->dependOn()
            ->classes(Selector::inNamespace('App\Domain'))
            ->because('the domain is framework-free and knows no other layer (docs/architecture.md, Layers)');
    }

    public function test_the_application_depends_only_on_itself_and_the_domain(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Application'))
            ->canOnly()
            ->dependOn()
            ->classes(
                Selector::inNamespace('App\Application'),
                Selector::inNamespace('App\Domain'),
            )
            ->because('the application uses the domain and its ports, never infrastructure or a framework (docs/architecture.md, Layers)');
    }
}
