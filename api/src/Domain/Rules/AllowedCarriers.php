<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;

/** The airline you see (Itinerary::airline()) is one of these. */
final readonly class AllowedCarriers implements ItineraryRule
{
    /** @var non-empty-array<Carrier> */
    private array $allowed;

    /** At least one: with none, every itinerary would be rejected. */
    public function __construct(Carrier $first, Carrier ...$more)
    {
        $this->allowed = [$first, ...$more];
    }

    public function isSatisfiedBy(Itinerary $itinerary): bool
    {
        return \in_array($itinerary->airline(), $this->allowed, true);
    }

    public function reasonFor(Itinerary $itinerary): string
    {
        return \sprintf(
            'Airline %s is not allowed (allowed: %s).',
            $itinerary->airline()->value,
            implode(', ', array_map(static fn (Carrier $airline): string => $airline->label(), $this->allowed)),
        );
    }
}
