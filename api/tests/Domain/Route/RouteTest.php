<?php

declare(strict_types=1);

namespace App\Tests\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Direction;
use App\Domain\Route\ConditionOverrides;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\PairOverride;
use App\Tests\Support\Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RouteTest extends TestCase
{
    /**
     * @param list<Airport> $origins
     * @param list<Airport> $destinations
     */
    #[DataProvider('invalidSides')]
    public function test_it_refuses_invalid_sides(array $origins, array $destinations, string $reason): void
    {
        $this->expectException(InvalidRoute::class);
        $this->expectExceptionMessage($reason);

        Routes::route($origins, $destinations);
    }

    /**
     * @return iterable<string, array{list<Airport>, list<Airport>, string}>
     */
    public static function invalidSides(): iterable
    {
        yield 'no origins' => [[], [Airport::Hel], 'A route needs 1 to 3 origin airports.'];
        yield 'four origins' => [[Airport::Ams, Airport::Cph, Airport::Arn, Airport::Hel], [Airport::Tku], 'A route needs 1 to 3 origin airports.'];
        yield 'no destinations' => [[Airport::Ams], [], 'A route needs 1 to 3 destination airports.'];
        yield 'four destinations' => [[Airport::Ams], [Airport::Hel, Airport::Tku, Airport::Arn, Airport::Cph], 'A route needs 1 to 3 destination airports.'];
        yield 'an origin twice' => [[Airport::Ams, Airport::Cph, Airport::Ams], [Airport::Hel], 'AMS appears twice among the origin airports.'];
        yield 'a destination twice' => [[Airport::Ams], [Airport::Hel, Airport::Tku, Airport::Tku], 'TKU appears twice among the destination airports.'];
        yield 'an airport on both sides' => [[Airport::Ams, Airport::Cph], [Airport::Hel, Airport::Cph], 'CPH is both an origin and a destination.'];
    }

    public function test_it_accepts_three_airports_on_a_side(): void
    {
        $route = Routes::route([Airport::Ams, Airport::Cph, Airport::Arn], [Airport::Hel, Airport::Tku]);

        self::assertCount(6, $route->pairs(Direction::AToB));
    }

    public function test_a_to_b_pairs_are_every_origin_with_every_destination_in_the_routes_order(): void
    {
        $route = Routes::route([Airport::Ams, Airport::Cph], [Airport::Hel, Airport::Tku]);

        self::assertEquals([
            new AirportPair(Airport::Ams, Airport::Hel),
            new AirportPair(Airport::Ams, Airport::Tku),
            new AirportPair(Airport::Cph, Airport::Hel),
            new AirportPair(Airport::Cph, Airport::Tku),
        ], $route->pairs(Direction::AToB));
    }

    public function test_b_to_a_pairs_are_every_destination_with_every_origin_the_other_way(): void
    {
        $route = Routes::route([Airport::Ams, Airport::Cph], [Airport::Hel, Airport::Tku]);

        self::assertEquals([
            new AirportPair(Airport::Hel, Airport::Ams),
            new AirportPair(Airport::Hel, Airport::Cph),
            new AirportPair(Airport::Tku, Airport::Ams),
            new AirportPair(Airport::Tku, Airport::Cph),
        ], $route->pairs(Direction::BToA));
    }
    /**
     * @param list<PairOverride> $overrides
     */
    #[DataProvider('invalidOverrides')]
    public function test_it_refuses_invalid_exceptions(array $overrides, string $reason): void
    {
        $this->expectException(InvalidRoute::class);
        $this->expectExceptionMessage($reason);

        Routes::route([Airport::Ams, Airport::Cph], [Airport::Hel, Airport::Tku], null, ...$overrides);
    }

    /**
     * @return iterable<string, array{list<PairOverride>, string}>
     */
    public static function invalidOverrides(): iterable
    {
        $direct = new ConditionOverrides(maxStops: 0);

        yield 'an origin that is not in the route' => [
            [self::override(Airport::Arn, Airport::Hel, $direct)],
            'The exception for ARN→HEL is not for an airport pair of the route.',
        ];
        yield 'a destination that is not in the route' => [
            [self::override(Airport::Ams, Airport::Arn, $direct)],
            'The exception for AMS→ARN is not for an airport pair of the route.',
        ];
        yield 'the pair the other way round' => [
            [self::override(Airport::Hel, Airport::Ams, $direct)],
            'The exception for HEL→AMS is not for an airport pair of the route.',
        ];
        yield 'two exceptions for one pair' => [
            [self::override(Airport::Cph, Airport::Tku, $direct), self::override(Airport::Ams, Airport::Hel, $direct), self::override(Airport::Cph, Airport::Tku, new ConditionOverrides(maxConnectionMinutes: 60))],
            'There are two exceptions for CPH→TKU.',
        ];
        yield 'an exception that breaks the conditions' => [
            [self::override(Airport::Ams, Airport::Hel, new ConditionOverrides(airlines: []))],
            'In the exception for AMS→HEL: A route needs at least one airline.',
        ];
    }

    public function test_an_exception_gives_its_pair_other_conditions_in_both_directions(): void
    {
        $route = Routes::route(
            [Airport::Ams, Airport::Cph],
            [Airport::Hel],
            Routes::conditions(maxStops: 1),
            self::override(Airport::Cph, Airport::Hel, new ConditionOverrides(maxConnectionMinutes: 60)),
            self::override(Airport::Ams, Airport::Hel, new ConditionOverrides(maxStops: 0)),
        );

        self::assertEquals(Routes::conditions(maxStops: 0), $route->conditionsFor(new AirportPair(Airport::Ams, Airport::Hel)));
        self::assertEquals(Routes::conditions(maxStops: 0), $route->conditionsFor(new AirportPair(Airport::Hel, Airport::Ams)));
        self::assertEquals(Routes::conditions(maxConnectionMinutes: 60), $route->conditionsFor(new AirportPair(Airport::Hel, Airport::Cph)));
    }

    public function test_a_pair_without_an_exception_has_the_route_s_conditions(): void
    {
        $route = Routes::route(
            [Airport::Ams, Airport::Cph],
            [Airport::Hel],
            Routes::conditions(maxStops: 1),
            self::override(Airport::Ams, Airport::Hel, new ConditionOverrides(maxStops: 0)),
        );

        self::assertEquals(Routes::conditions(maxStops: 1), $route->conditionsFor(new AirportPair(Airport::Cph, Airport::Hel)));
        self::assertEquals(Routes::conditions(maxStops: 1), $route->conditionsFor(new AirportPair(Airport::Hel, Airport::Cph)));
    }

    private static function override(Airport $from, Airport $to, ConditionOverrides $overrides): PairOverride
    {
        return new PairOverride(new AirportPair($from, $to), $overrides);
    }
}
