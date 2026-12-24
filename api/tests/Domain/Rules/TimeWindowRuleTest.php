<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Itinerary;
use App\Domain\Rules\TimeWindowRule;
use App\Tests\Support\Itineraries;
use App\Tests\Support\Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Times of day are local to the airport: the departure in the origin's time
 * zone, the arrival in the destination's. Itineraries hold UTC moments, as
 * ignav sends them (02-architecture.md, Found while reading the code).
 */
final class TimeWindowRuleTest extends TestCase
{
    public function test_arriving_22_15_helsinki_time_breaks_arrive_by_21_00(): void
    {
        // ignav-ams-hel.json: arrival 19:15 UTC on 17 October = 22:15 in Helsinki
        // (summer time). The demo route's rule read 19:15 and let it through.
        $rule = new TimeWindowRule(Routes::window(null, '21:00'));
        $lateArrival = Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-17T17:05:00Z', '2026-10-17T19:15:00Z');

        self::assertFalse($rule->isSatisfiedBy($lateArrival));
        self::assertSame('Arrival at HEL at 2026-10-17 22:15 local time, after 21:00.', $rule->reasonFor($lateArrival));
    }

    #[DataProvider('kept')]
    public function test_a_flight_within_the_window_is_kept(?string $leaveFrom, ?string $arriveBy, Itinerary $itinerary): void
    {
        $rule = new TimeWindowRule(Routes::window($leaveFrom, $arriveBy));

        self::assertTrue($rule->isSatisfiedBy($itinerary));
        self::assertSame('Within the time window.', $rule->reasonFor($itinerary));
    }

    /**
     * @return iterable<string, array{?string, ?string, Itinerary}>
     */
    public static function kept(): iterable
    {
        yield 'arriving at exactly 21:00 Helsinki time' => [
            null, '21:00', Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-17T15:50:00Z', '2026-10-17T18:00:00Z'),
        ];
        yield 'leaving Helsinki at 12:00 local time in winter (10:00 UTC)' => [
            '12:00', null, Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-29T10:00:00Z', '2026-10-29T12:30:00Z'),
        ];
        yield 'leaving Helsinki at 12:00 local time in summer (09:00 UTC)' => [
            '12:00', null, Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-17T09:00:00Z', '2026-10-17T11:30:00Z'),
        ];
        yield 'no limits: leaving at midnight' => [
            null, null, Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-28T22:00:00Z', '2026-10-29T00:30:00Z'),
        ];
        yield 'no limits: arriving after midnight' => [
            null, null, Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T20:00:00Z', '2026-10-29T22:30:00Z'),
        ];
        yield 'the dates are local too: leaving Helsinki at 00:30 on 30 October, arriving in Amsterdam at 01:30' => [
            null, '02:00', Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-29T22:30:00Z', '2026-10-30T00:30:00Z'),
        ];
        yield 'both limits met' => [
            '12:00', '21:00', Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T11:00:00Z', '2026-10-29T14:00:00Z'),
        ];
    }

    #[DataProvider('dropped')]
    public function test_a_flight_outside_the_window_is_dropped(?string $leaveFrom, ?string $arriveBy, Itinerary $itinerary, string $reason): void
    {
        $rule = new TimeWindowRule(Routes::window($leaveFrom, $arriveBy));

        self::assertFalse($rule->isSatisfiedBy($itinerary));
        self::assertSame($reason, $rule->reasonFor($itinerary));
    }

    /**
     * @return iterable<string, array{?string, ?string, Itinerary, string}>
     */
    public static function dropped(): iterable
    {
        yield 'arriving in Helsinki at 21:01 local time' => [
            null, '21:00', Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-17T15:50:00Z', '2026-10-17T18:01:00Z'),
            'Arrival at HEL at 2026-10-17 21:01 local time, after 21:00.',
        ];
        yield 'the arrival is in the destination\'s time zone (21:15 in Amsterdam, 22:15 in Helsinki)' => [
            null, '22:00', Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-17T17:05:00Z', '2026-10-17T19:15:00Z'),
            'Arrival at HEL at 2026-10-17 22:15 local time, after 22:00.',
        ];
        yield 'leaving Helsinki at 11:59 local time in winter (09:59 UTC)' => [
            '12:00', null, Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-29T09:59:00Z', '2026-10-29T12:30:00Z'),
            'Departure from HEL at 2026-10-29 11:59 local time, before 12:00.',
        ];
        yield 'leaving Helsinki at 11:59 local time in summer (08:59 UTC)' => [
            '12:00', null, Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-17T08:59:00Z', '2026-10-17T11:30:00Z'),
            'Departure from HEL at 2026-10-17 11:59 local time, before 12:00.',
        ];
        yield 'the departure is in the origin\'s time zone (06:30 in Amsterdam, 07:30 in Helsinki)' => [
            '07:00', null, Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T05:30:00Z', '2026-10-29T08:30:00Z'),
            'Departure from AMS at 2026-10-29 06:30 local time, before 07:00.',
        ];
        yield 'arriving at 00:30 the next local day' => [
            null, '21:00', Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T20:00:00Z', '2026-10-29T22:30:00Z'),
            'Arrival at HEL at 2026-10-30 00:30 local time, after 21:00.',
        ];
        yield 'too early and too late: the departure is named first' => [
            '12:00', '21:00', Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T08:00:00Z', '2026-10-29T20:00:00Z'),
            'Departure from AMS at 2026-10-29 09:00 local time, before 12:00.',
        ];
    }
}
