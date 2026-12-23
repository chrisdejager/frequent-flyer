<?php

declare(strict_types=1);

namespace App\Domain\Route;

use App\Domain\Flight\AirportPair;

/**
 * An exception: other conditions for one airport pair of the route, in both
 * directions. The pair is [an origin, a destination]. (Not named Exception:
 * that is PHP's word for a throwable.)
 */
final readonly class PairOverride
{
    public function __construct(
        public AirportPair $pair,
        public ConditionOverrides $overrides,
    ) {
    }
}
