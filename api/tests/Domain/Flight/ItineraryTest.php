<?php

declare(strict_types=1);

namespace App\Tests\Domain\Flight;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\RoutePattern;
use App\Domain\Flight\Segment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ItineraryTest extends TestCase
{
    public function test_direct_flight_has_no_stops(): void
    {
        $it = new Itinerary(
            [self::segment(Airport::Ams, Airport::Hel, '2026-10-29 13:00', '2026-10-29 16:45', 'AY842')],
            Money::fromEuros(134),
        );

        self::assertSame(0, $it->stopCount());
        self::assertNull($it->connectionMinutes());
        self::assertNull($it->connectsVia());
        self::assertSame(Airport::Ams, $it->origin());
        self::assertSame(Airport::Hel, $it->destination());
    }

    public function test_one_stop_exposes_connection_details(): void
    {
        $it = self::amsArnTku('SK552', 'SK721');

        self::assertSame(1, $it->stopCount());
        self::assertSame(90, $it->connectionMinutes());
        self::assertSame(Airport::Arn, $it->connectsVia());
        self::assertSame(Airport::Ams, $it->origin());
        self::assertSame(Airport::Tku, $it->destination());
    }

    public function test_departure_and_arrival_span_the_whole_journey(): void
    {
        $it = self::amsArnTku('SK552', 'SK721');

        self::assertSame('2026-10-29 09:00', $it->departAt()->format('Y-m-d H:i'));
        self::assertSame('2026-10-29 14:10', $it->arriveAt()->format('Y-m-d H:i'));
    }

    public function test_an_itinerary_is_not_a_self_transfer_unless_the_source_says_so(): void
    {
        self::assertFalse(self::amsArnTku('SK552', 'SK721')->selfTransfer);
    }

    /**
     * Every airline there is, not a fixed list: these providers are the
     * tripwire for Itinerary::airline(), whose last resort is SAS. A new
     * Carrier case fails here until airline() gives it a place.
     *
     * @return iterable<string, array{Carrier}>
     */
    public static function airlines(): iterable
    {
        foreach (Carrier::cases() as $airline) {
            yield $airline->name => [$airline];
        }
    }

    /**
     * @return iterable<string, array{Carrier}>
     */
    public static function airlinesOtherThanSas(): iterable
    {
        foreach (Carrier::cases() as $airline) {
            if (Carrier::Sas !== $airline) {
                yield $airline->name => [$airline];
            }
        }
    }

    #[DataProvider('airlines')]
    public function test_the_airline_of_a_one_airline_itinerary_is_that_airline(Carrier $airline): void
    {
        $it = self::amsArnTku($airline->value.'552', $airline->value.'721');

        self::assertSame($airline, $it->airline());
    }

    public function test_klm_is_shown_when_it_sells_either_segment(): void
    {
        // Either position: "take the first" or "take the last" segment fails one.
        self::assertSame(Carrier::Klm, self::amsArnTku('KL1101', 'SK721')->airline());
        self::assertSame(Carrier::Klm, self::amsArnTku('SK552', 'KL1101')->airline());
        self::assertSame(Carrier::Klm, self::amsArnTku('AY552', 'KL1101')->airline());
    }

    public function test_finnair_is_shown_over_sas(): void
    {
        self::assertSame(Carrier::Finnair, self::amsArnTku('SK552', 'AY721')->airline());
        self::assertSame(Carrier::Finnair, self::amsArnTku('AY552', 'SK721')->airline());
    }

    #[DataProvider('airlinesOtherThanSas')]
    public function test_sas_is_shown_only_when_it_sells_every_segment(Carrier $other): void
    {
        // SAS's own booking link needs SAS flight numbers on every segment.
        self::assertSame(Carrier::Sas, self::amsArnTku('SK552', 'SK721')->airline());
        self::assertNotSame(Carrier::Sas, self::amsArnTku('SK552', $other->value.'721')->airline());
        self::assertNotSame(Carrier::Sas, self::amsArnTku($other->value.'552', 'SK721')->airline());
    }

    public function test_a_helsinki_endpoint_has_the_helsinki_pattern(): void
    {
        $outbound = new Itinerary(
            [self::segment(Airport::Ams, Airport::Hel, '2026-10-29 13:00', '2026-10-29 16:45', 'AY842')],
            Money::fromEuros(134),
        );
        $return = new Itinerary(
            [self::segment(Airport::Hel, Airport::Ams, '2026-10-25 14:00', '2026-10-25 15:50', 'AY841')],
            Money::fromEuros(80),
        );

        self::assertSame(RoutePattern::Helsinki, $outbound->pattern());
        self::assertSame(RoutePattern::Helsinki, $return->pattern());
    }

    public function test_an_itinerary_without_a_helsinki_endpoint_is_a_through_ticket(): void
    {
        // The pattern is about the endpoints of this ticket, not a connection:
        // AMS→HEL→TKU connects in Helsinki but ends in Turku.
        $viaHelsinki = new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Hel, '2026-10-29 09:00', '2026-10-29 12:40', 'AY1302'),
                self::segment(Airport::Hel, Airport::Tku, '2026-10-29 13:30', '2026-10-29 14:20', 'AY1033'),
            ],
            Money::fromEuros(200),
        );

        self::assertSame(RoutePattern::ThroughTicket, self::amsArnTku('SK552', 'SK721')->pattern());
        self::assertSame(RoutePattern::ThroughTicket, $viaHelsinki->pattern());
    }

    public function test_an_itinerary_without_segments_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('An itinerary must have at least one segment.');

        new Itinerary([], Money::fromEuros(100));
    }

    public function test_more_than_one_connection_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Cph, '2026-10-29 07:00', '2026-10-29 08:20', 'KL1'),
                self::segment(Airport::Cph, Airport::Arn, '2026-10-29 09:00', '2026-10-29 10:00', 'KL2'),
                self::segment(Airport::Arn, Airport::Tku, '2026-10-29 11:00', '2026-10-29 12:30', 'KL3'),
            ],
            Money::fromEuros(100),
        );
    }

    /**
     * AMS→ARN→TKU with a 90-minute connection; each segment sold by the
     * airline its flight number names.
     */
    private static function amsArnTku(string $first, string $second): Itinerary
    {
        return new Itinerary(
            [
                self::segment(Airport::Ams, Airport::Arn, '2026-10-29 09:00', '2026-10-29 11:00', $first),
                self::segment(Airport::Arn, Airport::Tku, '2026-10-29 12:30', '2026-10-29 14:10', $second),
            ],
            Money::fromEuros(150),
        );
    }

    /** The airline is the one the flight number names: AY842 is Finnair. */
    private static function segment(Airport $from, Airport $to, string $dep, string $arr, string $nr): Segment
    {
        return new Segment(
            $from,
            $to,
            new \DateTimeImmutable($dep),
            new \DateTimeImmutable($arr),
            $nr,
            Carrier::from(substr($nr, 0, 2)),
        );
    }
}
