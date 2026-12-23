<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;
use App\Domain\Rules\ServesAirportPair;
use PHPUnit\Framework\TestCase;

final class ServesAirportPairTest extends TestCase
{
    public function test_an_itinerary_between_a_searched_pair_is_served(): void
    {
        $rule = self::outboundPairs();

        self::assertTrue($rule->isSatisfiedBy(self::direct(Airport::Ams, Airport::Hel)), 'the first pair');
        self::assertTrue($rule->isSatisfiedBy(self::direct(Airport::Ams, Airport::Tku)), 'the second pair');
    }

    public function test_every_given_pair_counts_not_only_the_first_two(): void
    {
        $rule = new ServesAirportPair(
            new AirportPair(Airport::Ams, Airport::Hel),
            new AirportPair(Airport::Ams, Airport::Tku),
            new AirportPair(Airport::Ams, Airport::Arn),
        );

        self::assertTrue($rule->isSatisfiedBy(self::direct(Airport::Ams, Airport::Arn)), 'the third pair');
        self::assertSame(
            'AMS→CPH is not one of the searched airport pairs (AMS→HEL, AMS→TKU, AMS→ARN).',
            $rule->reasonFor(self::direct(Airport::Ams, Airport::Cph)),
        );
    }

    public function test_an_itinerary_to_another_airport_is_not_served(): void
    {
        // Critical C1 of an earlier review: a flight to Stockholm was shown as
        // the cheapest trip to Turku. The origin matches, the destination not.
        $toStockholm = self::direct(Airport::Ams, Airport::Arn);
        $rule = self::outboundPairs();

        self::assertFalse($rule->isSatisfiedBy($toStockholm));
        self::assertSame(
            'AMS→ARN is not one of the searched airport pairs (AMS→HEL, AMS→TKU).',
            $rule->reasonFor($toStockholm),
        );
    }

    public function test_an_itinerary_from_another_airport_is_not_served(): void
    {
        self::assertFalse(self::outboundPairs()->isSatisfiedBy(self::direct(Airport::Cph, Airport::Hel)));
    }

    public function test_the_reverse_of_a_pair_is_not_served(): void
    {
        self::assertFalse(self::outboundPairs()->isSatisfiedBy(self::direct(Airport::Hel, Airport::Ams)));
    }

    private static function outboundPairs(): ServesAirportPair
    {
        return new ServesAirportPair(new AirportPair(Airport::Ams, Airport::Hel), new AirportPair(Airport::Ams, Airport::Tku));
    }

    private static function direct(Airport $from, Airport $to): Itinerary
    {
        return new Itinerary(
            [new Segment(
                $from,
                $to,
                new \DateTimeImmutable('2026-10-29 13:00'),
                new \DateTimeImmutable('2026-10-29 15:00'),
                'SK1',
                Carrier::Sas,
            )],
            Money::fromEuros(100),
        );
    }
}
