<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Itinerary;
use App\Domain\Rules\MaxConnectionDuration;
use App\Tests\Support\Itineraries;
use PHPUnit\Framework\TestCase;

final class MaxConnectionDurationTest extends TestCase
{
    public function test_a_connection_up_to_the_limit_is_kept(): void
    {
        self::assertTrue(new MaxConnectionDuration(90)->isSatisfiedBy(self::connecting(90)));
    }

    public function test_a_longer_connection_is_dropped(): void
    {
        $rule = new MaxConnectionDuration(90);

        self::assertFalse($rule->isSatisfiedBy(self::connecting(91)));
        self::assertSame('Connection time longer than 90 minutes.', $rule->reasonFor(self::connecting(91)));
    }

    public function test_a_direct_flight_has_no_connection(): void
    {
        $direct = Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T11:00:00Z', '2026-10-29T14:00:00Z');

        self::assertTrue(new MaxConnectionDuration(1)->isSatisfiedBy($direct));
    }

    private static function connecting(int $minutes): Itinerary
    {
        return Itineraries::oneStop(Airport::Ams, Airport::Arn, Airport::Tku, $minutes);
    }
}
