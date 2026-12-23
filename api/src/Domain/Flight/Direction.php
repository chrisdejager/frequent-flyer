<?php

declare(strict_types=1);

namespace App\Domain\Flight;

/**
 * Which way a leg flies, relative to the route: from its origin airports to
 * its destination airports (ab), or back (ba).
 */
enum Direction: string
{
    case AToB = 'ab';
    case BToA = 'ba';
}
