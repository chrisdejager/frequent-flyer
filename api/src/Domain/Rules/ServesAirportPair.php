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
    /** @var Route[] */
    private array $pairs;

    public function __construct(Route ...$pairs)
    {
        $this->pairs = $pairs;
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
