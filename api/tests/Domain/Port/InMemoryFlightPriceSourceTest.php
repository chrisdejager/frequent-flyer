<?php

declare(strict_types=1);

namespace App\Tests\Domain\Port;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;
use App\Domain\Flight\TravelDate;
use App\Tests\Double\InMemoryFlightPriceSource;
use PHPUnit\Framework\TestCase;

final class InMemoryFlightPriceSourceTest extends TestCase
{
    public function test_it_returns_what_was_given_for_that_airport_pair(): void
    {
        $source = new InMemoryFlightPriceSource();
        $source->give(Airport::Ams, Airport::Hel, [self::anItinerary()]);

        $found = $source->search([new AirportPair(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-29'));

        self::assertCount(1, $found);
        self::assertSame([[Airport::Ams, Airport::Hel, '2026-10-29']], $source->calls);
    }

    public function test_an_unknown_airport_pair_yields_nothing(): void
    {
        $source = new InMemoryFlightPriceSource();

        self::assertSame([], $source->search([new AirportPair(Airport::Ams, Airport::Tku)], TravelDate::fromString('2026-10-29')));
    }

    private static function anItinerary(): Itinerary
    {
        return new Itinerary(
            [new Segment(
                Airport::Ams,
                Airport::Hel,
                new \DateTimeImmutable('2026-10-29 13:00'),
                new \DateTimeImmutable('2026-10-29 16:45'),
                'AY842',
                Carrier::Finnair,
            )],
            Money::fromEuros(134),
        );
    }
}
