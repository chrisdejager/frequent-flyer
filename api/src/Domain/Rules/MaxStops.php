<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Itinerary;

/** At most this many connections: 0 is direct only. */
final readonly class MaxStops implements ItineraryRule
{
    public function __construct(private int $max)
    {
    }

    public function isSatisfiedBy(Itinerary $itinerary): bool
    {
        return $itinerary->stopCount() <= $this->max;
    }

    public function reasonFor(Itinerary $itinerary): string
    {
        return \sprintf('%d connection(s), at most %d allowed.', $itinerary->stopCount(), $this->max);
    }
}
