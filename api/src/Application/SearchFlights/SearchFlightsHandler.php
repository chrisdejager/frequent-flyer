<?php

declare(strict_types=1);

namespace App\Application\SearchFlights;

use App\Domain\Port\FlightPriceSource;
use App\Domain\Port\PriceHistory;
use App\Domain\Pricing\TotalCostCalculator;
use App\Domain\Rules\RouteRules;
use App\Domain\Traveller\Traveller;

final readonly class SearchFlightsHandler
{
    public function __construct(
        private FlightPriceSource $flights,
        private TotalCostCalculator $calculator,
        private PriceHistory $history,
    ) {
    }

    public function __invoke(SearchFlightsQuery $query): SearchResult
    {
        $traveller = Traveller::byId($query->travellerId);
        $pairs = $query->route->pairs($query->direction);
        $rules = RouteRules::for($query->route, $query->direction);
        $searchedAt = new \DateTimeImmutable();

        // Every pair in one call, so the source can fetch them concurrently;
        // the rules require the same pairs, each with its own conditions.
        $candidates = $this->flights->search($pairs, $query->date);

        $options = [];

        foreach ($rules->filter($candidates) as $itinerary) {
            $this->history->record($itinerary, $searchedAt);

            $options[] = new PricedItinerary($itinerary, $this->calculator->calculate($itinerary));
        }

        usort(
            $options,
            static fn (PricedItinerary $a, PricedItinerary $b): int
                => $a->cost->total()->cents <=> $b->cost->total()->cents,
        );

        return new SearchResult($options, $traveller, $searchedAt);
    }
}
