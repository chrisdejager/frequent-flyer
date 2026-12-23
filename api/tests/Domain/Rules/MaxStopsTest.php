<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Itinerary;
use App\Domain\Rules\MaxStops;
use App\Tests\Support\Itineraries;
use PHPUnit\Framework\TestCase;

final class MaxStopsTest extends TestCase
{
    public function test_direct_only_keeps_a_direct_flight(): void
    {
        self::assertTrue(new MaxStops(0)->isSatisfiedBy(self::direct()));
    }

    public function test_direct_only_drops_a_connection(): void
    {
        $rule = new MaxStops(0);

        self::assertFalse($rule->isSatisfiedBy(self::oneStop()));
        self::assertSame('1 connection(s), at most 0 allowed.', $rule->reasonFor(self::oneStop()));
    }

    public function test_at_most_one_keeps_both(): void
    {
        $rule = new MaxStops(1);

        self::assertTrue($rule->isSatisfiedBy(self::direct()));
        self::assertTrue($rule->isSatisfiedBy(self::oneStop()));
    }

    private static function direct(): Itinerary
    {
        return Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T11:00:00Z', '2026-10-29T14:00:00Z');
    }

    private static function oneStop(): Itinerary
    {
        return Itineraries::oneStop(Airport::Ams, Airport::Cph, Airport::Hel);
    }
}
