<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Itinerary;

/** A connection is in one of these airports; none given = any. A direct flight always passes. */
final readonly class AllowedConnectionAirports implements ItineraryRule
{
    /** @var array<Airport> */
    private array $allowed;

    public function __construct(Airport ...$allowed)
    {
        $this->allowed = $allowed;
    }

    public function isSatisfiedBy(Itinerary $itinerary): bool
    {
        $via = $itinerary->connectsVia();

        return null === $via || [] === $this->allowed || \in_array($via, $this->allowed, true);
    }

    public function reasonFor(Itinerary $itinerary): string
    {
        return \sprintf(
            'Connection via %s is not allowed (allowed: %s).',
            $itinerary->connectsVia()->value ?? '?',
            implode(', ', array_map(static fn (Airport $airport): string => $airport->value, $this->allowed)),
        );
    }
}
