<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;

/**
 * Itineraries for the rule tests. Times are moments as the adapter keeps
 * them: ISO with a zone, e.g. "2026-10-17T19:15:00Z".
 */
final class Itineraries
{
    public static function direct(
        Airport $from,
        Airport $to,
        string $departs,
        string $arrives,
        Carrier $airline = Carrier::Finnair,
    ): Itinerary {
        return new Itinerary(
            [new Segment($from, $to, new \DateTimeImmutable($departs), new \DateTimeImmutable($arrives), $airline->value.'1', $airline)],
            Money::fromEuros(100),
        );
    }

    /** One connection in $via, on 29 October 2026: 09:00–10:30, then on after $connectionMinutes, 70 minutes. */
    public static function oneStop(
        Airport $from,
        Airport $via,
        Airport $to,
        int $connectionMinutes = 60,
        Carrier $airline = Carrier::Sas,
        bool $selfTransfer = false,
    ): Itinerary {
        $arrivesVia = new \DateTimeImmutable('2026-10-29T10:30:00Z');
        $departsVia = $arrivesVia->modify(\sprintf('+%d minutes', $connectionMinutes));

        return new Itinerary(
            [
                new Segment($from, $via, new \DateTimeImmutable('2026-10-29T09:00:00Z'), $arrivesVia, $airline->value.'1', $airline),
                new Segment($via, $to, $departsVia, $departsVia->modify('+70 minutes'), $airline->value.'2', $airline),
            ],
            Money::fromEuros(100),
            selfTransfer: $selfTransfer,
        );
    }
}
