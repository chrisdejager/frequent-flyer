<?php

declare(strict_types=1);

namespace App\Domain\Route;

/**
 * One direction's times: leave no earlier than, arrive no later than, each in
 * the local time of the airport it is about; null = no limit.
 */
final readonly class TimeWindow
{
    public function __construct(
        public ?LocalTime $earliestDeparture,
        public ?LocalTime $latestArrival,
    ) {
    }
}
