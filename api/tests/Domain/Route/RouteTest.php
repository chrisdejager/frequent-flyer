<?php

declare(strict_types=1);

namespace App\Tests\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Direction;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\Route;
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

        new Route($origins, $destinations);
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
        $route = new Route([Airport::Ams, Airport::Cph, Airport::Arn], [Airport::Hel, Airport::Tku]);

        self::assertCount(6, $route->pairs(Direction::AToB));
    }

    public function test_a_to_b_pairs_are_every_origin_with_every_destination_in_the_routes_order(): void
    {
        $route = new Route([Airport::Ams, Airport::Cph], [Airport::Hel, Airport::Tku]);

        self::assertEquals([
            new AirportPair(Airport::Ams, Airport::Hel),
            new AirportPair(Airport::Ams, Airport::Tku),
            new AirportPair(Airport::Cph, Airport::Hel),
            new AirportPair(Airport::Cph, Airport::Tku),
        ], $route->pairs(Direction::AToB));
    }

    public function test_b_to_a_pairs_are_every_destination_with_every_origin_the_other_way(): void
    {
        $route = new Route([Airport::Ams, Airport::Cph], [Airport::Hel, Airport::Tku]);

        self::assertEquals([
            new AirportPair(Airport::Hel, Airport::Ams),
            new AirportPair(Airport::Hel, Airport::Cph),
            new AirportPair(Airport::Tku, Airport::Ams),
            new AirportPair(Airport::Tku, Airport::Cph),
        ], $route->pairs(Direction::BToA));
    }
}
