<?php

declare(strict_types=1);

namespace App\Application\SearchFlights;

use App\Domain\Port\FlightPriceSource;
use App\Domain\Port\PriceHistory;
use App\Domain\Pricing\TotalCostCalculator;
use App\Domain\Rules\RuleSet;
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
        $rules = RuleSet::standard($query->direction, ...$pairs);
        $searchedAt = new \DateTimeImmutable();

        // Every pair in one call, so the source can fetch them concurrently;
        // the same pairs are the ones the rules require.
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
