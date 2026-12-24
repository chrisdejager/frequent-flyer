<?php

declare(strict_types=1);

namespace App\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;

/**
 * An exception's conditions, each optional: null = as the route; NoLimit =
 * no limit (times only).
 */
final readonly class ConditionOverrides
{
    /**
     * @param list<Carrier>|null $airlines
     * @param list<Airport>|null $connectVia
     */
    public function __construct(
        public ?array $airlines = null,
        public ?int $maxStops = null,
        public ?int $maxConnectionMinutes = null,
        public ?array $connectVia = null,
        public LocalTime|NoLimit|null $aToBEarliestDeparture = null,
        public LocalTime|NoLimit|null $aToBLatestArrival = null,
        public LocalTime|NoLimit|null $bToAEarliestDeparture = null,
        public LocalTime|NoLimit|null $bToALatestArrival = null,
    ) {
    }

    /**
     * The general conditions with these overrides in place.
     *
     * @throws InvalidRoute when the result is not valid conditions
     */
    public function applyTo(Conditions $general): Conditions
    {
        return new Conditions(
            $this->airlines ?? $general->airlines,
            $this->maxStops ?? $general->maxStops,
            $this->maxConnectionMinutes ?? $general->maxConnectionMinutes,
            $this->connectVia ?? $general->connectVia,
            new TimeWindow(
                self::time($this->aToBEarliestDeparture, $general->aToB->earliestDeparture),
                self::time($this->aToBLatestArrival, $general->aToB->latestArrival),
            ),
            new TimeWindow(
                self::time($this->bToAEarliestDeparture, $general->bToA->earliestDeparture),
                self::time($this->bToALatestArrival, $general->bToA->latestArrival),
            ),
        );
    }

    private static function time(LocalTime|NoLimit|null $override, ?LocalTime $general): ?LocalTime
    {
        return $override instanceof NoLimit ? null : $override ?? $general;
    }
}
