<?php

declare(strict_types=1);

namespace App\Domain\Port;

use App\Domain\Flight\AirportPair;
use App\Domain\Flight\FlightSourceUnavailable;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\TravelDate;

interface FlightPriceSource
{
    /**
     * All airport pairs in one call, so an adapter can fetch them concurrently.
     *
     * @param list<AirportPair> $pairs
     *
     * @return list<Itinerary> all airport pairs together, translated only:
     *                         whatever the source offers that the domain can
     *                         express, self-transfers and other airport pairs
     *                         included; the rules decide later what you see
     *
     * @throws FlightSourceUnavailable when the source cannot be queried at all
     */
    public function search(array $pairs, TravelDate $date): array;
}
