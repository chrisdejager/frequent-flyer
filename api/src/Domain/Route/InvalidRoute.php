<?php

declare(strict_types=1);

namespace App\Domain\Route;

use App\Domain\Flight\AirportPair;

/** A route that cannot be used; the message is the reason, shown as it is. */
final class InvalidRoute extends \InvalidArgumentException
{
    /** A reason found inside an exception, prefixed with the exception it is in. */
    public static function inException(AirportPair $pair, self $reason): self
    {
        return new self(\sprintf('In the exception for %s: %s', $pair->name(), $reason->getMessage()), previous: $reason);
    }
}
