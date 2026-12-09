<?php

declare(strict_types=1);

namespace App\Tests\Double;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Records warnings as a PSR-3 logger would show them: the placeholders
 * replaced by their context values, so a test sees a missing context value.
 */
final class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $warnings = [];

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        if (LogLevel::WARNING !== $level) {
            return;
        }

        $replacements = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value)) {
                $replacements['{'.$key.'}'] = (string) $value;
            }
        }

        $this->warnings[] = strtr((string) $message, $replacements);
    }
}
