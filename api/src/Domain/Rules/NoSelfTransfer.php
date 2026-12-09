<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Flight\Itinerary;

/**
 * A self-transfer is not a through ticket: bags are not checked through and
 * there is no protection for a missed connection. The price of separate
 * tickets is not the price of the trip you can book as one.
 */
final readonly class NoSelfTransfer implements ItineraryRule
{
    public function isSatisfiedBy(Itinerary $itinerary): bool
    {
        return !$itinerary->selfTransfer;
    }

    public function reasonFor(Itinerary $itinerary): string
    {
        return 'Self-transfer: separate tickets, bags are not checked through.';
    }
}
