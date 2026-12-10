<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

/**
 * The logger's formatter: every log line one JSON object, with the request
 * id while there is a request (docs/debugging.md). The logger is
 * Symfony's HttpKernel Logger; it calls this with each line it keeps.
 *
 *     {"time":"2026-12-10T14:02:11.412Z","level":"warning","requestId":"9b3f6e02d1c84a55","message":"…","context":{…}}
 */
final readonly class JsonLogFormatter
{
    // Partial output wins over throw: text JSON cannot hold is replaced (a
    // bad byte by U+FFFD, INF by 0), so a log line never fails its caller.
    private const FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
        | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_THROW_ON_ERROR;

    public function __construct(
        private RequestRecord $record,
    ) {
    }

    /**
     * One line, without its newline. The time is always there: the logger
     * passes a fourth argument, $prefixDate false, only when it has no output
     * of its own, and here it always has one.
     *
     * @param array<mixed> $context
     */
    public function __invoke(string $level, string $message, array $context): string
    {
        $line = [
            'time' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'),
            'level' => $level,
            'requestId' => $this->record->id()?->value,
            'message' => self::filled($message, $context),
            'context' => array_map(self::value(...), $context),
        ];

        return json_encode(array_filter($line, static fn (mixed $field): bool => null !== $field && [] !== $field), self::FLAGS);
    }

    /**
     * A context value as JSON a person can read: an exception as its class,
     * message, file and line (no trace: PHP-FPM cuts a line at 8192 bytes).
     */
    private static function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \Throwable => [
                'class' => $value::class,
                'message' => $value->getMessage(),
                'file' => $value->getFile(),
                'line' => $value->getLine(),
            ],
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::RFC3339_EXTENDED),
            $value instanceof \Stringable => (string) $value,
            \is_object($value) => '[object '.$value::class.']',
            \is_array($value) => array_map(self::value(...), $value),
            default => $value,
        };
    }

    /**
     * The message with each {key} of the context filled in; a value that is
     * not text in brackets, such as [array] or [LogicException].
     *
     * @param array<mixed> $context
     */
    private static function filled(string $message, array $context): string
    {
        $replacements = [];
        foreach ($context as $key => $value) {
            $text = self::value($value);
            $replacements['{'.$key.'}'] = \is_scalar($text) || null === $text ? $text : '['.get_debug_type($value).']';
        }

        return strtr($message, $replacements);
    }
}
