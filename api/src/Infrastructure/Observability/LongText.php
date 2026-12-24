<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

/**
 * A log context text that may be longer than JsonLogFormatter's usual cut:
 * kept up to its own number of bytes, cut and marked ("…[cut: N bytes]")
 * past it. For a search's route, which must be logged whole to be pasted
 * back into the address (docs/debugging.md).
 */
final readonly class LongText
{
    public function __construct(
        public string $text,
        public int $maxBytes,
    ) {
    }
}
