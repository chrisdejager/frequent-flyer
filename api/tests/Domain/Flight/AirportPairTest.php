<?php

declare(strict_types=1);

namespace App\Tests\Domain\Flight;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;
use PHPUnit\Framework\TestCase;

final class AirportPairTest extends TestCase
{
    public function test_its_name_is_the_codes_with_an_arrow(): void
    {
        self::assertSame('CPH→TKU', new AirportPair(Airport::Cph, Airport::Tku)->name());
    }

    public function test_reversed_swaps_the_airports(): void
    {
        self::assertEquals(
            new AirportPair(Airport::Hel, Airport::Ams),
            new AirportPair(Airport::Ams, Airport::Hel)->reversed(),
        );
    }

    public function test_same_airports_holds_either_way_round(): void
    {
        $amsHel = new AirportPair(Airport::Ams, Airport::Hel);

        self::assertTrue($amsHel->sameAirports(new AirportPair(Airport::Ams, Airport::Hel)), 'this way round');
        self::assertTrue($amsHel->sameAirports(new AirportPair(Airport::Hel, Airport::Ams)), 'the other way round');
    }

    public function test_same_airports_does_not_hold_with_a_third_airport(): void
    {
        $amsHel = new AirportPair(Airport::Ams, Airport::Hel);

        self::assertFalse($amsHel->sameAirports(new AirportPair(Airport::Ams, Airport::Tku)), 'another destination');
        self::assertFalse($amsHel->sameAirports(new AirportPair(Airport::Cph, Airport::Hel)), 'another origin');
        self::assertFalse($amsHel->sameAirports(new AirportPair(Airport::Tku, Airport::Ams)), 'reversed, another destination');
        self::assertFalse($amsHel->sameAirports(new AirportPair(Airport::Hel, Airport::Cph)), 'reversed, another origin');
    }

    public function test_an_itinerary_between_its_airports_this_way_round_is_served(): void
    {
        $amsTku = new AirportPair(Airport::Ams, Airport::Tku);

        self::assertTrue($amsTku->isServedBy(self::itinerary(Airport::Ams, Airport::Arn, Airport::Tku)), 'with a connection');
        self::assertTrue($amsTku->isServedBy(self::itinerary(Airport::Ams, Airport::Tku)), 'direct');
    }

    public function test_an_itinerary_the_other_way_round_or_between_other_airports_is_not_served(): void
    {
        $amsTku = new AirportPair(Airport::Ams, Airport::Tku);

        self::assertFalse($amsTku->isServedBy(self::itinerary(Airport::Tku, Airport::Ams)), 'the other way round');
        self::assertFalse($amsTku->isServedBy(self::itinerary(Airport::Ams, Airport::Arn)), 'another destination');
        self::assertFalse($amsTku->isServedBy(self::itinerary(Airport::Cph, Airport::Tku)), 'another origin');
        self::assertFalse($amsTku->isServedBy(self::itinerary(Airport::Ams, Airport::Tku, Airport::Arn)), 'only connecting at the destination');
    }

    /** An SAS itinerary through these airports in order, on 29 October 2026. */
    private static function itinerary(Airport ...$airports): Itinerary
    {
        $stops = array_values($airports);
        $segments = [];

        for ($i = 1, $n = \count($stops); $i < $n; ++$i) {
            $segments[] = new Segment(
                $stops[$i - 1],
                $stops[$i],
                new \DateTimeImmutable(\sprintf('2026-10-29 %02d:00', 3 * $i + 6)),
                new \DateTimeImmutable(\sprintf('2026-10-29 %02d:00', 3 * $i + 8)),
                'SK'.(100 + $i),
                Carrier::Sas,
            );
        }

        return new Itinerary($segments, Money::fromEuros(100));
    }
}
