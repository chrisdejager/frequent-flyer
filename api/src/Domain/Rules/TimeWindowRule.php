<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Itinerary;
use App\Domain\Route\LocalTime;
use App\Domain\Route\TimeWindow;

/**
 * Leave no earlier than, arrive no later than: the departure in the origin's
 * local time, the arrival in the destination's. Both limits are inclusive. An
 * arrival on a later local date than the departure's breaks any latest arrival.
 */
final readonly class TimeWindowRule implements ItineraryRule
{
    public function __construct(private TimeWindow $window)
    {
    }

    public function isSatisfiedBy(Itinerary $itinerary): bool
    {
        return null === $this->breach($itinerary);
    }

    public function reasonFor(Itinerary $itinerary): string
    {
        return $this->breach($itinerary) ?? 'Within the time window.';
    }

    private function breach(Itinerary $itinerary): ?string
    {
        return $this->departureBreach($itinerary) ?? $this->arrivalBreach($itinerary);
    }

    private function departureBreach(Itinerary $itinerary): ?string
    {
        $earliest = $this->window->earliestDeparture;
        $departs = self::local($itinerary->departAt(), $itinerary->origin());

        if (null === $earliest || self::timeOfDay($departs) >= $earliest->minutesOfDay) {
            return null;
        }

        return \sprintf(
            'Departure from %s at %s local time, before %s.',
            $itinerary->origin()->value,
            $departs->format('Y-m-d H:i'),
            $earliest->value(),
        );
    }

    private function arrivalBreach(Itinerary $itinerary): ?string
    {
        $latest = $this->window->latestArrival;
        $departs = self::local($itinerary->departAt(), $itinerary->origin());
        $arrives = self::local($itinerary->arriveAt(), $itinerary->destination());
        $sameDay = $arrives->format('Y-m-d') <= $departs->format('Y-m-d');

        if (null === $latest || ($sameDay && self::timeOfDay($arrives) <= $latest->minutesOfDay)) {
            return null;
        }

        return \sprintf(
            'Arrival at %s at %s local time, after %s.',
            $itinerary->destination()->value,
            $arrives->format('Y-m-d H:i'),
            $latest->value(),
        );
    }

    private static function local(\DateTimeImmutable $moment, Airport $airport): \DateTimeImmutable
    {
        return $moment->setTimezone($airport->timeZone());
    }

    private static function timeOfDay(\DateTimeImmutable $local): int
    {
        return LocalTime::fromString($local->format('H:i'))->minutesOfDay;
    }
}
