<?php

declare(strict_types=1);

namespace App\Application\SearchFlights;

use App\Domain\Flight\Direction;
use App\Domain\Flight\TravelDate;
use App\Domain\Route\Route;

final readonly class SearchFlightsQuery
{
    public function __construct(
        public TravelDate $date,
        public Direction $direction,
        public Route $route,
        public string $travellerId,
    ) {
    }
}
