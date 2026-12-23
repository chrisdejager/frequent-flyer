<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Direction;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\RoutePattern;

/**
 * A → B (the default route's AMS → HEL): arrival in Helsinki no later than 21:00.
 * B → A: departure from Helsinki no earlier than 12:00.
 *
 * Only applies to the Helsinki pattern; a through ticket to or from TKU is
 * not checked here. A demo-route condition: in roadmap phase 2 this becomes a
 * general time window per route.
 */
final readonly class HelsinkiTimeWindow implements ItineraryRule
{
    public function __construct(
        private Direction $direction,
        private int $latestArrivalMinutes = 21 * 60,
        private int $earliestDepartureMinutes = 12 * 60,
    ) {
    }

    public function isSatisfiedBy(Itinerary $itinerary): bool
    {
        if (RoutePattern::Helsinki !== $itinerary->pattern()) {
            return true;
        }

        if (Direction::AToB === $this->direction) {
            // "no later than 21:00" is inclusive: exactly 21:00 is still allowed.
            return self::minutesOfDay($itinerary->arriveAt()) <= $this->latestArrivalMinutes;
        }

        return self::minutesOfDay($itinerary->departAt()) >= $this->earliestDepartureMinutes;
    }

    public function reasonFor(Itinerary $itinerary): string
    {
        return Direction::AToB === $this->direction
            ? 'Arrival in Helsinki after 21:00.'
            : 'Departure from Helsinki before 12:00.';
    }

    private static function minutesOfDay(\DateTimeImmutable $moment): int
    {
        return ((int) $moment->format('H')) * 60 + (int) $moment->format('i');
    }
}
