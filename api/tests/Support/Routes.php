<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Route\ConditionOverrides;
use App\Domain\Route\Conditions;
use App\Domain\Route\LocalTime;
use App\Domain\Route\PairOverride;
use App\Domain\Route\Route;
use App\Domain\Route\TimeWindow;

/**
 * Routes and conditions for tests, in the domain's types. The defaults are
 * the default route's general conditions (contracts/route-examples.json).
 */
final class Routes
{
    /**
     * @param list<Carrier> $airlines
     * @param list<Airport> $connectVia
     */
    public static function conditions(
        array $airlines = [Carrier::Finnair, Carrier::Sas, Carrier::Klm],
        int $maxStops = 1,
        int $maxConnectionMinutes = 120,
        array $connectVia = [Airport::Arn, Airport::Cph],
        ?TimeWindow $aToB = null,
        ?TimeWindow $bToA = null,
    ): Conditions {
        return new Conditions(
            $airlines,
            $maxStops,
            $maxConnectionMinutes,
            $connectVia,
            $aToB ?? self::window(null, null),
            $bToA ?? self::window(null, null),
        );
    }

    /** "HH:MM" or null = no limit. */
    public static function window(?string $leaveFrom, ?string $arriveBy): TimeWindow
    {
        return new TimeWindow(
            null === $leaveFrom ? null : LocalTime::fromString($leaveFrom),
            null === $arriveBy ? null : LocalTime::fromString($arriveBy),
        );
    }

    /**
     * A route with the default route's general conditions unless given.
     *
     * @param list<Airport> $origins
     * @param list<Airport> $destinations
     */
    public static function route(array $origins, array $destinations, ?Conditions $conditions = null, PairOverride ...$overrides): Route
    {
        return new Route($origins, $destinations, $conditions ?? self::conditions(), array_values($overrides));
    }

    /**
     * The default route: AMS to HEL and TKU, with at most one connection via
     * ARN or CPH, and for AMS⇄HEL direct only, arriving in Helsinki by 21:00
     * and leaving it from 12:00.
     */
    public static function defaultRoute(): Route
    {
        return self::route([Airport::Ams], [Airport::Hel, Airport::Tku], null, new PairOverride(
            new AirportPair(Airport::Ams, Airport::Hel),
            new ConditionOverrides(
                maxStops: 0,
                aToBLatestArrival: LocalTime::fromString('21:00'),
                bToAEarliestDeparture: LocalTime::fromString('12:00'),
            ),
        ));
    }
}
