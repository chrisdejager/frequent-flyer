<?php

declare(strict_types=1);

namespace App\Tests\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Route\ConditionOverrides;
use App\Domain\Route\Conditions;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\LocalTime;
use App\Domain\Route\NoLimit;
use App\Tests\Support\Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConditionOverridesTest extends TestCase
{
    public function test_no_overrides_give_the_general_conditions(): void
    {
        self::assertEquals(self::general(), new ConditionOverrides()->applyTo(self::general()));
    }

    /**
     * @param \Closure(): ConditionOverrides $overrides
     */
    #[DataProvider('oneField')]
    public function test_an_override_replaces_only_its_own_field(\Closure $overrides, Conditions $expected): void
    {
        self::assertEquals($expected, $overrides()->applyTo(self::general()));
    }

    /**
     * @return iterable<string, array{\Closure(): ConditionOverrides, Conditions}>
     */
    public static function oneField(): iterable
    {
        yield 'airlines' => [
            static fn (): ConditionOverrides => new ConditionOverrides(airlines: [Carrier::Klm]),
            self::general(airlines: [Carrier::Klm]),
        ];
        yield 'maxStops' => [
            static fn (): ConditionOverrides => new ConditionOverrides(maxStops: 0),
            self::general(maxStops: 0),
        ];
        yield 'maxConnectionMinutes' => [
            static fn (): ConditionOverrides => new ConditionOverrides(maxConnectionMinutes: 45),
            self::general(maxConnectionMinutes: 45),
        ];
        yield 'connectVia' => [
            static fn (): ConditionOverrides => new ConditionOverrides(connectVia: [Airport::Arn]),
            self::general(connectVia: [Airport::Arn]),
        ];
        yield 'ab leave from' => [
            static fn (): ConditionOverrides => new ConditionOverrides(aToBEarliestDeparture: LocalTime::fromString('06:00')),
            self::general(aToB: ['06:00', '22:00']),
        ];
        yield 'ab arrive by' => [
            static fn (): ConditionOverrides => new ConditionOverrides(aToBLatestArrival: LocalTime::fromString('21:00')),
            self::general(aToB: ['07:00', '21:00']),
        ];
        yield 'ba leave from' => [
            static fn (): ConditionOverrides => new ConditionOverrides(bToAEarliestDeparture: LocalTime::fromString('12:00')),
            self::general(bToA: ['12:00', '23:00']),
        ];
        yield 'ba arrive by' => [
            static fn (): ConditionOverrides => new ConditionOverrides(bToALatestArrival: LocalTime::fromString('20:00')),
            self::general(bToA: ['08:00', '20:00']),
        ];
    }

    public function test_no_limit_clears_a_time(): void
    {
        $overrides = new ConditionOverrides(
            aToBEarliestDeparture: NoLimit::NoLimit,
            aToBLatestArrival: NoLimit::NoLimit,
            bToAEarliestDeparture: NoLimit::NoLimit,
            bToALatestArrival: NoLimit::NoLimit,
        );

        $conditions = $overrides->applyTo(self::general());

        self::assertEquals(Routes::window(null, null), $conditions->aToB);
        self::assertEquals(Routes::window(null, null), $conditions->bToA);
    }

    public function test_a_value_that_breaks_the_conditions_is_refused(): void
    {
        $this->expectException(InvalidRoute::class);
        $this->expectExceptionMessage('"maxStops" must be 0 or 1.');

        new ConditionOverrides(maxStops: 2)->applyTo(self::general());
    }

    /**
     * General conditions with every time set, so an override of one is visible.
     *
     * @param list<Carrier>                                  $airlines
     * @param list<Airport>                                  $connectVia
     * @param array{string, string}                          $aToB
     * @param array{string, string}                          $bToA
     */
    private static function general(
        array $airlines = [Carrier::Finnair, Carrier::Sas],
        int $maxStops = 1,
        int $maxConnectionMinutes = 120,
        array $connectVia = [Airport::Arn, Airport::Cph],
        array $aToB = ['07:00', '22:00'],
        array $bToA = ['08:00', '23:00'],
    ): Conditions {
        return Routes::conditions($airlines, $maxStops, $maxConnectionMinutes, $connectVia, Routes::window(...$aToB), Routes::window(...$bToA));
    }
}
