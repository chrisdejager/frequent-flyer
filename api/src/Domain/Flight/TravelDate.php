<?php

declare(strict_types=1);

namespace App\Domain\Flight;

/**
 * A day someone travels, as YYYY-MM-DD; always a date that exists.
 */
final readonly class TravelDate
{
    private function __construct(public string $value)
    {
    }

    /**
     * @throws InvalidTravelDate malformed, or a day that does not exist
     */
    public static function fromString(string $raw): self
    {
        // \z, not $: $ would also accept a trailing newline.
        if (1 !== preg_match('/^(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})\z/', $raw, $parts)) {
            throw InvalidTravelDate::malformed();
        }

        if (!checkdate((int) $parts['month'], (int) $parts['day'], (int) $parts['year'])) {
            throw InvalidTravelDate::doesNotExist();
        }

        return new self($raw);
    }
}
