<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Direction;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;
use App\Domain\Rules\RuleSet;
use PHPUnit\Framework\TestCase;

final class RuleSetTest extends TestCase
{
    public function test_a_midday_finnair_flight_arriving_before_21_is_accepted(): void
    {
        $it = self::viaHel('2026-10-29 13:00', '2026-10-29 16:45');

        self::assertNull(self::standard(Direction::AToB)->rejectionReason($it));
    }

    public function test_arriving_in_helsinki_after_21_is_rejected(): void
    {
        $it = self::viaHel('2026-10-29 18:30', '2026-10-29 22:15');

        self::assertSame(
            'Arrival in Helsinki after 21:00.',
            self::standard(Direction::AToB)->rejectionReason($it),
        );
    }

    public function test_arriving_in_helsinki_at_exactly_21_00_is_accepted(): void
    {
        $it = self::viaHel('2026-10-29 18:30', '2026-10-29 21:00');

        self::assertNull(self::standard(Direction::AToB)->rejectionReason($it));
    }

    public function test_departing_helsinki_before_noon_is_rejected(): void
    {
        $it = new Itinerary(
            [self::segment(Airport::Hel, Airport::Ams, '2026-10-25 08:00', '2026-10-25 09:50', 'AY841')],
            Money::fromEuros(80),
        );

        self::assertSame(
            'Departure from Helsinki before 12:00.',
            self::standard(Direction::BToA)->rejectionReason($it),
        );
    }

    public function test_departing_helsinki_at_exactly_12_00_is_accepted(): void
    {
        $it = new Itinerary(
            [self::segment(Airport::Hel, Airport::Ams, '2026-10-25 12:00', '2026-10-25 13:50', 'AY841')],
            Money::fromEuros(80),
        );

        self::assertNull(self::standard(Direction::BToA)->rejectionReason($it));
    }

    public function test_a_through_ticket_is_not_judged_on_helsinki_times(): void
    {
        $it = new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Arn, '2026-10-29 17:00', '2026-10-29 19:00', 'SK552'),
                self::segment(Airport::Arn, Airport::Tku, '2026-10-29 20:00', '2026-10-29 21:40', 'SK721'),
            ],
            Money::fromEuros(150),
        );

        self::assertNull(self::standard(Direction::AToB)->rejectionReason($it));
    }

    public function test_a_connection_longer_than_two_hours_is_rejected(): void
    {
        $it = new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Arn, '2026-10-29 09:00', '2026-10-29 11:00', 'SK552'),
                self::segment(Airport::Arn, Airport::Tku, '2026-10-29 14:00', '2026-10-29 15:40', 'SK721'),
            ],
            Money::fromEuros(150),
        );

        self::assertSame(
            'Connection time longer than 120 minutes.',
            self::standard(Direction::AToB)->rejectionReason($it),
        );
    }

    public function test_an_unwanted_connection_airport_is_rejected(): void
    {
        $it = new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Hel, '2026-10-29 09:00', '2026-10-29 12:40', 'KL1'),
                self::segment(Airport::Hel, Airport::Tku, '2026-10-29 13:30', '2026-10-29 14:20', 'KL2'),
            ],
            Money::fromEuros(200),
        );

        self::assertSame(
            'Connection via HEL is not considered for a through ticket.',
            self::standard(Direction::AToB)->rejectionReason($it),
        );
    }

    public function test_a_via_helsinki_option_with_a_stop_is_rejected(): void
    {
        // Only direct flights for HEL<>AMS.
        $it = new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Cph, '2026-10-29 09:00', '2026-10-29 10:30', 'AY1'),
                self::segment(Airport::Cph, Airport::Hel, '2026-10-29 11:30', '2026-10-29 14:00', 'AY2'),
            ],
            Money::fromEuros(150),
        );

        self::assertNotNull(self::standard(Direction::AToB)->rejectionReason($it));
    }

    public function test_a_through_ticket_without_a_stop_is_rejected(): void
    {
        // Only 1-connection flights for TKU<>AMS.
        $it = new Itinerary(
            [self::segment(Airport::Ams, Airport::Tku, '2026-10-29 09:00', '2026-10-29 12:00', 'KL1')],
            Money::fromEuros(180),
        );

        self::assertNotNull(self::standard(Direction::AToB)->rejectionReason($it));
    }

    public function test_another_airport_pair_is_the_first_reason(): void
    {
        // AMS→CPH→ARN breaks two rules: it serves no searched pair and it is a
        // self-transfer. The coarsest reason comes first.
        $it = new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Cph, '2026-10-29 09:00', '2026-10-29 10:30', 'SK1'),
                self::segment(Airport::Cph, Airport::Arn, '2026-10-29 11:30', '2026-10-29 12:40', 'SK2'),
            ],
            Money::fromEuros(90),
            selfTransfer: true,
        );

        self::assertSame(
            'AMS→ARN is not one of the searched airport pairs (AMS→HEL, AMS→TKU).',
            self::standard(Direction::AToB)->rejectionReason($it),
        );
    }

    public function test_a_self_transfer_on_a_searched_pair_is_rejected(): void
    {
        // Also a connection of three hours: the self-transfer reason comes first.
        $it = new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Arn, '2026-10-29 09:00', '2026-10-29 11:00', 'SK552'),
                self::segment(Airport::Arn, Airport::Tku, '2026-10-29 14:00', '2026-10-29 15:40', 'AY721'),
            ],
            Money::fromEuros(120),
            selfTransfer: true,
        );

        self::assertSame(
            'Self-transfer: separate tickets, bags are not checked through.',
            self::standard(Direction::AToB)->rejectionReason($it),
        );
    }

    public function test_filter_keeps_only_valid_options_and_renumbers(): void
    {
        $good = self::viaHel('2026-10-29 13:00', '2026-10-29 16:45');
        $bad = self::viaHel('2026-10-29 18:30', '2026-10-29 22:15');

        $kept = self::standard(Direction::AToB)->filter([$bad, $good, $bad]);

        self::assertCount(1, $kept);
        self::assertSame([0], array_keys($kept));
        self::assertSame($good, $kept[0]);
    }

    private static function viaHel(string $dep, string $arr): Itinerary
    {
        return new Itinerary(
            [self::segment(Airport::Ams, Airport::Hel, $dep, $arr, 'AY842')],
            Money::fromEuros(134),
        );
    }

    /** The standard rules for the demo route's airport pairs in this direction. */
    private static function standard(Direction $direction): RuleSet
    {
        return Direction::AToB === $direction
            ? RuleSet::standard($direction, new AirportPair(Airport::Ams, Airport::Hel), new AirportPair(Airport::Ams, Airport::Tku))
            : RuleSet::standard($direction, new AirportPair(Airport::Hel, Airport::Ams), new AirportPair(Airport::Tku, Airport::Ams));
    }

    /** The airline is the one the flight number names: AY842 is Finnair. */
    private static function segment(Airport $from, Airport $to, string $dep, string $arr, string $nr): Segment
    {
        return new Segment($from, $to, new \DateTimeImmutable($dep), new \DateTimeImmutable($arr), $nr, Carrier::from(substr($nr, 0, 2)));
    }
}
