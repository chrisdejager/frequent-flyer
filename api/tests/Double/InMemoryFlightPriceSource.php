<?php

declare(strict_types=1);

namespace App\Tests\Double;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\TravelDate;
use App\Domain\Port\FlightPriceSource;

final class InMemoryFlightPriceSource implements FlightPriceSource
{
    /** @var array<string, list<Itinerary>> */
    private array $byPair = [];

    /** @var array<int, array{Airport, Airport, string}> */
    public array $calls = [];

    /**
     * Number of airport pairs per search() call: one entry per call.
     *
     * @var list<int>
     */
    public array $batches = [];

    /**
     * @param list<Itinerary> $itineraries
     */
    public function give(Airport $from, Airport $to, array $itineraries): void
    {
        $this->byPair[$from->value.'-'.$to->value] = $itineraries;
    }

    public function search(array $pairs, TravelDate $date): array
    {
        $this->batches[] = count($pairs);
        $found = [];

        foreach ($pairs as $pair) {
            $this->calls[] = [$pair->from, $pair->to, $date->value];
            $found = [...$found, ...$this->byPair[$pair->from->value.'-'.$pair->to->value] ?? []];
        }

        return $found;
    }
}
