<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Direction;
use App\Domain\Flight\Itinerary;
use App\Domain\Route\Conditions;

/** Rules in order: the first one an itinerary breaks gives the reason. */
final readonly class RuleSet
{
    /** @var ItineraryRule[] */
    private array $rules;

    public function __construct(ItineraryRule ...$rules)
    {
        $this->rules = $rules;
    }

    /**
     * The rules of one airport pair in one direction, from its conditions.
     * Order determines which rejection reason you see if an option breaks
     * several: from coarsest to finest.
     */
    public static function fromConditions(Conditions $conditions, Direction $direction): self
    {
        return new self(
            new AllowedCarriers(...$conditions->airlines),
            new AllowedConnectionAirports(...$conditions->connectVia),
            new MaxStops($conditions->maxStops),
            new MaxConnectionDuration($conditions->maxConnectionMinutes),
            new TimeWindowRule($conditions->window($direction)),
        );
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
