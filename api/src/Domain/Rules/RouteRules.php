<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Direction;
use App\Domain\Flight\Itinerary;
use App\Domain\Route\Route;

/**
 * The rules of one route in one direction: first that the itinerary flies
 * one of the searched airport pairs and is not a self-transfer, then the
 * rules of its own pair, from that pair's conditions.
 */
final readonly class RouteRules
{
    /**
     * @param list<array{AirportPair, RuleSet}> $pairRules
     */
    private function __construct(
        private RuleSet $common,
        private array $pairRules,
    ) {
    }

    public static function for(Route $route, Direction $direction): self
    {
        $pairs = $route->pairs($direction);

        return new self(
            new RuleSet(new ServesAirportPair(...$pairs), new NoSelfTransfer()),
            array_map(
                static fn (AirportPair $pair): array => [$pair, RuleSet::fromConditions($route->conditionsFor($pair), $direction)],
                $pairs,
            ),
        );
    }

    /**
     * @param Itinerary[] $itineraries
     *
     * @return list<Itinerary> in the same order
     */
    public function filter(array $itineraries): array
    {
        return array_values(array_filter(
            $itineraries,
            fn (Itinerary $itinerary): bool => null === $this->rejectionReason($itinerary),
        ));
    }

    public function rejectionReason(Itinerary $itinerary): ?string
    {
        foreach ($this->pairRules as [$pair, $rules]) {
            if ($pair->isServedBy($itinerary)) {
                return $this->common->rejectionReason($itinerary) ?? $rules->rejectionReason($itinerary);
            }
        }

        // No searched pair: ServesAirportPair gives the reason.
        return $this->common->rejectionReason($itinerary);
    }
}
