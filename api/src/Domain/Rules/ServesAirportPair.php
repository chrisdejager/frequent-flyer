<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Route;

/**
 * The itinerary flies between one of the searched airport pairs: a source may
 * offer a flight to Stockholm on a search for Turku.
 */
final readonly class ServesAirportPair implements ItineraryRule
{
    /** @var non-empty-array<Route> */
    private array $pairs;

    /** At least one pair: with none, every itinerary would be rejected. */
    public function __construct(Route $firstPair, Route ...$morePairs)
    {
        $this->pairs = [$firstPair, ...$morePairs];
    }

    public function isSatisfiedBy(Itinerary $itinerary): bool
    {
        foreach ($this->pairs as $pair) {
            if ($itinerary->origin() === $pair->from && $itinerary->destination() === $pair->to) {
                return true;
            }
        }

        return false;
    }

    public function reasonFor(Itinerary $itinerary): string
    {
        return sprintf(
            '%s→%s is not one of the searched airport pairs (%s).',
            $itinerary->origin()->value,
            $itinerary->destination()->value,
            implode(', ', array_map(static fn (Route $pair): string => $pair->from->value.'→'.$pair->to->value, $this->pairs)),
        );
    }
}
