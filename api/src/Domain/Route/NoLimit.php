<?php

declare(strict_types=1);

namespace App\Domain\Route;

/**
 * "No limit" for a time in an exception, apart from null, which there means
 * "as the route" (ADR-0009: absent = as the route, null = no limit).
 */
enum NoLimit
{
    case NoLimit;
}
