<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * The flight source's reference to one itinerary, used to fetch its booking
 * link later: 32 lowercase hex, the format of an ignav_id as measured. One
 * format wherever a reference enters: the search answer and the Book click.
 */
final readonly class BookingRef
{
    private function __construct(public string $value)
    {
    }

    /**
     * null for anything else: a non-string, another length, upper case, a
     * trailing newline.
     */
    public static function tryFrom(mixed $raw): ?self
    {
        // \z, not $: $ would also accept a trailing newline.
        return is_string($raw) && 1 === preg_match('/^[0-9a-f]{32}\z/', $raw) ? new self($raw) : null;
    }
}
