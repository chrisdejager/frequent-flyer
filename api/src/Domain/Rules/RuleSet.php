<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Direction;
use App\Domain\Flight\Itinerary;

final readonly class RuleSet
{
    /** @var ItineraryRule[] */
    private array $rules;

    public function __construct(ItineraryRule ...$rules)
    {
        $this->rules = $rules;
    }

    /**
     * The rules of the demo route, for a search between these airport pairs:
     * at least one, since with none every itinerary would be rejected.
     */
    public static function standard(Direction $direction, AirportPair $firstPair, AirportPair ...$morePairs): self
    {
        // Order determines which rejection reason you see if an
        // option breaks multiple rules. From coarsest to finest.
        return new self(
            new ServesAirportPair($firstPair, ...$morePairs),
            new NoSelfTransfer(),
            new AllowedCarriers(),
            new AllowedConnectionAirports(),
            new RequiredStopCount(),
            new MaxConnectionDuration(120),
            new HelsinkiTimeWindow($direction),
        );
    }

    /**
     * @param Itinerary[] $itineraries
     *
     * @return Itinerary[] renumbered starting from 0
     */
    public function filter(array $itineraries): array
    {
        return array_values(array_filter(
            $itineraries,
            fn (Itinerary $i): bool => null === $this->rejectionReason($i),
        ));
    }

    public function rejectionReason(Itinerary $itinerary): ?string
    {
        foreach ($this->rules as $rule) {
            if (!$rule->isSatisfiedBy($itinerary)) {
                return $rule->reasonFor($itinerary);
            }
        }

        return null;
    }
}
