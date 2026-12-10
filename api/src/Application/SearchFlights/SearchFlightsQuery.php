<?php

declare(strict_types=1);

namespace App\Application\SearchFlights;

use App\Domain\Flight\Direction;
use App\Domain\Flight\TravelDate;

final readonly class SearchFlightsQuery
{
    public function __construct(
        public TravelDate $date,
        public Direction $direction,
        public string $travellerId,
    ) {
    }
}
