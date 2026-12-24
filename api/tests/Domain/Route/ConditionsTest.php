<?php

declare(strict_types=1);

namespace App\Tests\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Direction;
use App\Domain\Route\Conditions;
use App\Domain\Route\InvalidRoute;
use App\Tests\Support\Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConditionsTest extends TestCase
{
    /**
     * @param \Closure(): Conditions $conditions
     */
    #[DataProvider('invalid')]
    public function test_it_refuses_invalid_conditions(\Closure $conditions, string $reason): void
    {
        $this->expectException(InvalidRoute::class);
        $this->expectExceptionMessage($reason);

        $conditions();
    }

    /**
     * @return iterable<string, array{\Closure(): Conditions, string}>
     */
    public static function invalid(): iterable
    {
        yield 'no airlines' => [static fn (): Conditions => Routes::conditions(airlines: []), 'A route needs at least one airline.'];
        yield 'an airline twice' => [
            static fn (): Conditions => Routes::conditions(airlines: [Carrier::Sas, Carrier::Klm, Carrier::Sas]),
            'SK appears twice among the airlines.',
        ];
        yield 'maxStops -1' => [static fn (): Conditions => Routes::conditions(maxStops: -1), '"maxStops" must be 0 or 1.'];
        yield 'maxStops 2' => [static fn (): Conditions => Routes::conditions(maxStops: 2), '"maxStops" must be 0 or 1.'];
        yield 'a connection of 0 minutes' => [static fn (): Conditions => Routes::conditions(maxConnectionMinutes: 0), '"maxConnectionMinutes" must be 1 to 720.'];
        yield 'a connection of 721 minutes' => [static fn (): Conditions => Routes::conditions(maxConnectionMinutes: 721), '"maxConnectionMinutes" must be 1 to 720.'];
        yield 'a connection airport twice' => [
            static fn (): Conditions => Routes::conditions(connectVia: [Airport::Cph, Airport::Arn, Airport::Cph]),
            'CPH appears twice among the connection airports.',
        ];
    }

    /**
     * @param list<Carrier> $airlines
     */
    #[DataProvider('valid')]
    public function test_it_accepts_the_bounds(array $airlines, int $maxStops, int $maxConnectionMinutes): void
    {
        $conditions = Routes::conditions(airlines: $airlines, maxStops: $maxStops, maxConnectionMinutes: $maxConnectionMinutes, connectVia: []);

        self::assertSame($airlines, $conditions->airlines);
        self::assertSame($maxStops, $conditions->maxStops);
        self::assertSame($maxConnectionMinutes, $conditions->maxConnectionMinutes);
        self::assertSame([], $conditions->connectVia, 'empty: any connection airport');
    }

    /**
     * @return iterable<string, array{list<Carrier>, int, int}>
     */
    public static function valid(): iterable
    {
        yield 'one airline, direct, 1 minute' => [[Carrier::Klm], 0, 1];
        yield 'three airlines, one connection, 720 minutes' => [[Carrier::Finnair, Carrier::Sas, Carrier::Klm], 1, 720];
    }

    public function test_the_window_of_each_direction(): void
    {
        $aToB = Routes::window(null, '21:00');
        $bToA = Routes::window('12:00', null);
        $conditions = Routes::conditions(aToB: $aToB, bToA: $bToA);

        self::assertSame($aToB, $conditions->window(Direction::AToB));
        self::assertSame($bToA, $conditions->window(Direction::BToA));
    }
}
