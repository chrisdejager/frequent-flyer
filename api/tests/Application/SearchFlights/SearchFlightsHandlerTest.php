<?php

declare(strict_types=1);

namespace App\Tests\Application\SearchFlights;

use App\Application\SearchFlights\SearchFlightsHandler;
use App\Application\SearchFlights\SearchFlightsQuery;
use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Direction;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;
use App\Domain\Flight\TravelDate;
use App\Domain\Pricing\TotalCostCalculator;
use App\Domain\Route\ConditionOverrides;
use App\Domain\Route\PairOverride;
use App\Domain\Route\Route;
use App\Infrastructure\Persistence\NullPriceHistory;
use App\Infrastructure\Source\IgnavFlightSource;
use App\Tests\Double\InMemoryFlightPriceSource;
use App\Tests\Support\Routes;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SearchFlightsHandlerTest extends TestCase
{
    public function test_it_returns_options_cheapest_first(): void
    {
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [
            self::viaHel(160, '13:00', '16:45'),
        ]);
        $flights->give(Airport::Ams, Airport::Tku, [
            self::throughTicket(150),
        ]);

        $result = $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-29'), Direction::AToB, self::defaultRoute(), 'default'),
        );

        self::assertCount(2, $result->options);
        self::assertSame(15000, $result->options[0]->cost->total()->cents, 'SAS through ticket: €150');
        self::assertSame(16000, $result->options[1]->cost->total()->cents, 'Finnair to HEL: €160');
    }

    public function test_options_that_break_the_rules_are_dropped(): void
    {
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [
            self::viaHel(134, '13:00', '16:45'),
            self::viaHel(118, '18:30', '22:15'),
        ]);

        $result = $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-29'), Direction::AToB, self::defaultRoute(), 'default'),
        );

        self::assertCount(1, $result->options, 'the cheaper evening flight falls away on arrival time');
        self::assertSame(13400, $result->options[0]->itinerary->basePrice->cents);
    }

    public function test_the_source_is_asked_for_every_airport_pair_of_the_route_at_once(): void
    {
        $flights = new InMemoryFlightPriceSource();
        $route = Routes::route([Airport::Ams, Airport::Cph, Airport::Arn], [Airport::Hel, Airport::Tku]);

        $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-29'), Direction::AToB, $route, 'default'),
        );

        self::assertSame([
            [Airport::Ams, Airport::Hel, '2026-10-29'], [Airport::Ams, Airport::Tku, '2026-10-29'],
            [Airport::Cph, Airport::Hel, '2026-10-29'], [Airport::Cph, Airport::Tku, '2026-10-29'],
            [Airport::Arn, Airport::Hel, '2026-10-29'], [Airport::Arn, Airport::Tku, '2026-10-29'],
        ], $flights->calls);
        self::assertSame([6], $flights->batches, 'all six pairs in one call');
    }

    public function test_b_to_a_asks_for_the_route_s_pairs_the_other_way(): void
    {
        $flights = new InMemoryFlightPriceSource();
        $route = Routes::route([Airport::Ams, Airport::Cph], [Airport::Hel]);

        $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-25'), Direction::BToA, $route, 'default'),
        );

        self::assertSame(
            [[Airport::Hel, Airport::Ams, '2026-10-25'], [Airport::Hel, Airport::Cph, '2026-10-25']],
            $flights->calls,
        );
    }

    public function test_b_to_a_on_the_default_route_searches_from_helsinki_and_turku(): void
    {
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Hel, Airport::Ams, []);
        $flights->give(Airport::Tku, Airport::Ams, []);

        $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-25'), Direction::BToA, self::defaultRoute(), 'default'),
        );

        self::assertSame(
            [[Airport::Hel, Airport::Ams, '2026-10-25'], [Airport::Tku, Airport::Ams, '2026-10-25']],
            $flights->calls,
        );
        self::assertSame([2], $flights->batches,
            'both airport pairs in one call, so the source can fetch them concurrently');
    }

    public function test_return_flight_departing_before_noon_is_rejected(): void
    {
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Hel, Airport::Ams, [
            self::helToAms(80, '08:00'), // too early
        ]);
        $flights->give(Airport::Tku, Airport::Ams, []);

        $result = $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-25'), Direction::BToA, self::defaultRoute(), 'default'),
        );

        self::assertCount(0, $result->options,
            'A HEL→AMS flight departing at 08:00 must be rejected (before 12:00).');
    }

    public function test_the_same_pairs_are_searched_and_required(): void
    {
        // A source may answer a search for Turku with a flight to Stockholm
        // (Critical C1 of an earlier review). The handler requires the pairs it
        // searched, so AMS→CPH→ARN, which passes every other rule, is not shown.
        $toStockholm = new Itinerary(
            [
                new Segment(
                    Airport::Ams,
                    Airport::Cph,
                    new \DateTimeImmutable('2026-10-29 09:00'),
                    new \DateTimeImmutable('2026-10-29 10:30'),
                    'SK1',
                    Carrier::Sas,
                ),
                new Segment(
                    Airport::Cph,
                    Airport::Arn,
                    new \DateTimeImmutable('2026-10-29 11:30'),
                    new \DateTimeImmutable('2026-10-29 12:40'),
                    'SK2',
                    Carrier::Sas,
                ),
            ],
            Money::fromEuros(90),
        );
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Tku, [$toStockholm, self::throughTicket(150)]);

        $result = $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-29'), Direction::AToB, self::defaultRoute(), 'default'),
        );

        self::assertSame(
            [[Airport::Ams, Airport::Hel, '2026-10-29'], [Airport::Ams, Airport::Tku, '2026-10-29']],
            $flights->calls,
        );
        self::assertCount(1, $result->options);
        self::assertSame(Airport::Tku, $result->options[0]->itinerary->destination());
    }

    public function test_options_from_a_pair_with_an_exception_follow_the_exception(): void
    {
        // CPH⇄HEL may connect for up to 3 hours; the route allows 1 hour.
        $route = Routes::route(
            [Airport::Ams, Airport::Cph],
            [Airport::Hel],
            Routes::conditions(maxConnectionMinutes: 60),
            new PairOverride(new AirportPair(Airport::Cph, Airport::Hel), new ConditionOverrides(maxConnectionMinutes: 180)),
        );
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [self::connecting(Airport::Ams, 150, 120)]);
        $flights->give(Airport::Cph, Airport::Hel, [self::connecting(Airport::Cph, 170, 120)]);

        $result = $this->handler($flights)(
            new SearchFlightsQuery(TravelDate::fromString('2026-10-29'), Direction::AToB, $route, 'default'),
        );

        self::assertCount(1, $result->options, 'the two-hour connection from Amsterdam is not shown');
        self::assertSame(Airport::Cph, $result->options[0]->itinerary->origin());
    }

    public function test_a_return_flight_around_noon_helsinki_time_comes_through_the_real_adapter(): void
    {
        // Integration test: the real IgnavFlightSource (with MockHttpClient) runs
        // through the real handler for Direction::BToA. ignav sends UTC: 10:30 UTC
        // on 25 October (winter time) is 12:30 in Helsinki, so the default
        // route's "leave from 12:00" keeps it. The demo route's rule read 10:30
        // and dropped it.
        $helToAmsJson = json_encode([
            'itineraries' => [[
                'price' => ['amount' => 80, 'currency' => 'EUR', 'status' => 'verified'],
                'requires_self_transfer' => false,
                'outbound' => [
                    'segments' => [[
                        'marketing_carrier_code' => 'AY',
                        'flight_number'          => '841',
                        'departure_airport'      => 'HEL',
                        'departure_time_utc'     => '2026-10-25T10:30:00Z',
                        'arrival_airport'        => 'AMS',
                        'arrival_time_utc'       => '2026-10-25T13:15:00Z',
                    ]],
                ],
            ]],
        ], JSON_THROW_ON_ERROR);

        // The handler searches for both HEL→AMS and TKU→AMS for BToA, in that order.
        $client = new MockHttpClient([new MockResponse($helToAmsJson), new MockResponse('{"itineraries": []}')]);

        $source = new IgnavFlightSource($client, 'test-key');
        $handler = new SearchFlightsHandler(
            $source,
            new TotalCostCalculator(),
            new NullPriceHistory(),
        );

        $result = $handler(new SearchFlightsQuery(TravelDate::fromString('2026-10-25'), Direction::BToA, self::defaultRoute(), 'default'));

        self::assertCount(1, $result->options, 'One valid HEL→AMS Finnair flight expected');
        self::assertSame(8000, $result->options[0]->cost->total()->cents);
    }

    private static function defaultRoute(): Route
    {
        return Routes::defaultRoute();
    }

    /** To HEL with one connection in ARN, on 29 October, in the morning. */
    private static function connecting(Airport $from, float $euros, int $connectionMinutes): Itinerary
    {
        return new Itinerary(
            [
                new Segment($from, Airport::Arn, new \DateTimeImmutable('2026-10-29T07:00:00Z'), new \DateTimeImmutable('2026-10-29T08:30:00Z'), 'SK1', Carrier::Sas),
                new Segment(Airport::Arn, Airport::Hel, new \DateTimeImmutable('2026-10-29T08:30:00Z')->modify(\sprintf('+%d minutes', $connectionMinutes)), new \DateTimeImmutable('2026-10-29T12:00:00Z'), 'SK2', Carrier::Sas),
            ],
            Money::fromEuros($euros),
        );
    }

    private function handler(InMemoryFlightPriceSource $flights): SearchFlightsHandler
    {
        return new SearchFlightsHandler(
            $flights,
            new TotalCostCalculator(),
            new NullPriceHistory(),
        );
    }

    private static function helToAms(float $euros, string $dep): Itinerary
    {
        return new Itinerary(
            [new Segment(
                Airport::Hel,
                Airport::Ams,
                new \DateTimeImmutable('2026-10-25 '.$dep),
                new \DateTimeImmutable('2026-10-25 16:45'),
                'AY841',
                Carrier::Finnair,
            )],
            Money::fromEuros($euros),
        );
    }

    private static function viaHel(float $euros, string $dep, string $arr): Itinerary
    {
        return new Itinerary(
            [new Segment(
                Airport::Ams,
                Airport::Hel,
                new \DateTimeImmutable('2026-10-29 '.$dep),
                new \DateTimeImmutable('2026-10-29 '.$arr),
                'AY842',
                Carrier::Finnair,
            )],
            Money::fromEuros($euros),
        );
    }

    private static function throughTicket(float $euros): Itinerary
    {
        return new Itinerary(
            [
                new Segment(
                    Airport::Ams,
                    Airport::Arn,
                    new \DateTimeImmutable('2026-10-29 09:00'),
                    new \DateTimeImmutable('2026-10-29 11:00'),
                    'SK552',
                    Carrier::Sas,
                ),
                new Segment(
                    Airport::Arn,
                    Airport::Tku,
                    new \DateTimeImmutable('2026-10-29 12:30'),
                    new \DateTimeImmutable('2026-10-29 14:10'),
                    'SK721',
                    Carrier::Sas,
                ),
            ],
            Money::fromEuros($euros),
        );
    }
}
