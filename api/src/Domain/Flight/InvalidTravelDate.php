<?php

declare(strict_types=1);

namespace App\Domain\Flight;

/**
 * A travel date that cannot be used, with the message the traveller sees.
 */
final class InvalidTravelDate extends \InvalidArgumentException
{
    public static function malformed(): self
    {
        return new self('Provide a valid date as YYYY-MM-DD.');
    }

    public static function doesNotExist(): self
    {
        return new self('That date does not exist. Pick a date as YYYY-MM-DD.');
    }
}
