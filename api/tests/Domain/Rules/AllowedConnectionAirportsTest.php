<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Rules\AllowedConnectionAirports;
use App\Tests\Support\Itineraries;
use PHPUnit\Framework\TestCase;

final class AllowedConnectionAirportsTest extends TestCase
{
    public function test_a_connection_in_an_allowed_airport_is_kept(): void
    {
        $rule = new AllowedConnectionAirports(Airport::Arn, Airport::Cph);

        self::assertTrue($rule->isSatisfiedBy(Itineraries::oneStop(Airport::Ams, Airport::Arn, Airport::Tku)));
        self::assertTrue($rule->isSatisfiedBy(Itineraries::oneStop(Airport::Ams, Airport::Cph, Airport::Tku)));
    }

    public function test_a_connection_elsewhere_is_dropped_and_the_reason_names_the_allowed_ones(): void
    {
        $rule = new AllowedConnectionAirports(Airport::Arn, Airport::Cph);
        $viaHelsinki = Itineraries::oneStop(Airport::Ams, Airport::Hel, Airport::Tku);

        self::assertFalse($rule->isSatisfiedBy($viaHelsinki));
        self::assertSame('Connection via HEL is not allowed (allowed: ARN, CPH).', $rule->reasonFor($viaHelsinki));
    }

    public function test_a_direct_flight_always_passes(): void
    {
        $direct = Itineraries::direct(Airport::Ams, Airport::Tku, '2026-10-29T09:00:00Z', '2026-10-29T12:00:00Z');

        self::assertTrue(new AllowedConnectionAirports(Airport::Arn)->isSatisfiedBy($direct));
    }

    public function test_none_means_any_airport(): void
    {
        self::assertTrue(new AllowedConnectionAirports()->isSatisfiedBy(Itineraries::oneStop(Airport::Ams, Airport::Hel, Airport::Tku)));
    }
}
