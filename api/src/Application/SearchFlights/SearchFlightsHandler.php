<?php

declare(strict_types=1);

namespace App\Application\SearchFlights;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Direction;
use App\Domain\Flight\Route;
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
        $pairs = $this->pairs($query->direction);
        $rules = RuleSet::standard($query->direction, ...$pairs);
        $searchedAt = new \DateTimeImmutable();

        // Both pairs in one call, so the source can fetch them concurrently;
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

    /**
     * @return non-empty-list<Route> the airport pairs of the demo route in the query's direction
     */
    private function pairs(Direction $direction): array
    {
        return array_map(
            static fn (Airport $finnishEnd): Route => $direction->isOutbound()
                ? new Route(Airport::Ams, $finnishEnd)
                : new Route($finnishEnd, Airport::Ams),
            [Airport::Hel, Airport::Tku],
        );
    }
}
