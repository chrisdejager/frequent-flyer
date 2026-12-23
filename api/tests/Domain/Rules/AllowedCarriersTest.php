<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Rules\AllowedCarriers;
use App\Tests\Support\Itineraries;
use PHPUnit\Framework\TestCase;

final class AllowedCarriersTest extends TestCase
{
    public function test_an_allowed_airline_is_kept(): void
    {
        $rule = new AllowedCarriers(Carrier::Sas, Carrier::Finnair);

        self::assertTrue($rule->isSatisfiedBy(self::by(Carrier::Finnair)));
        self::assertTrue($rule->isSatisfiedBy(self::by(Carrier::Sas)));
    }

    public function test_another_airline_is_dropped_and_the_reason_names_the_allowed_ones(): void
    {
        $rule = new AllowedCarriers(Carrier::Sas, Carrier::Finnair);

        self::assertFalse($rule->isSatisfiedBy(self::by(Carrier::Klm)));
        self::assertSame('Airline KL is not allowed (allowed: SAS, Finnair).', $rule->reasonFor(self::by(Carrier::Klm)));
    }

    public function test_one_airline(): void
    {
        $rule = new AllowedCarriers(Carrier::Klm);

        self::assertTrue($rule->isSatisfiedBy(self::by(Carrier::Klm)));
        self::assertFalse($rule->isSatisfiedBy(self::by(Carrier::Finnair)));
        self::assertSame('Airline AY is not allowed (allowed: KLM).', $rule->reasonFor(self::by(Carrier::Finnair)));
    }

    private static function by(Carrier $airline): Itinerary
    {
        return Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T11:00:00Z', '2026-10-29T14:00:00Z', $airline);
    }
}
