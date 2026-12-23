<?php

declare(strict_types=1);

namespace App\Domain\Route;

/** A route that cannot be used; the message is the reason, shown as it is. */
final class InvalidRoute extends \InvalidArgumentException
{
}
