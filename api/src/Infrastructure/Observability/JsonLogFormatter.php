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

    /** As Monolog's normalizer: deep enough for any context, and an end. */
    private const MAX_DEPTH = 9;

    /**
     * PHP-FPM cuts a line at 8192 bytes (`log_limit`), and a cut line is no
     * longer JSON. A text is cut to MAX_TEXT bytes (a LongText to its own
     * limit), so a 404 for a very long path, which holds it twice, fits; a line still longer than MAX_LINE,
     * with its newline well under 8192, leaves its context out.
     */
    private const MAX_TEXT = 1024;
    private const MAX_LINE = 8000;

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
            'message' => self::cut(self::filled($message, $context)),
            'context' => array_map(static fn (mixed $value): mixed => self::value($value, 1), $context),
        ];
        $json = self::encoded($line);

        return \strlen($json) <= self::MAX_LINE
            ? $json
            : self::encoded(array_replace($line, ['context' => ['cut' => 'left out: the line was '.\strlen($json).' bytes']]));
    }

    /** @param array<string, mixed> $line */
    private static function encoded(array $line): string
    {
        return json_encode(array_filter($line, static fn (mixed $field): bool => null !== $field && [] !== $field), self::FLAGS);
    }

    /** A text longer than $maxBytes, cut on a character boundary and marked. */
    private static function cut(string $text, int $maxBytes = self::MAX_TEXT): string
    {
        return \strlen($text) <= $maxBytes
            ? $text
            : mb_strcut($text, 0, $maxBytes, 'UTF-8').'…[cut: '.\strlen($text).' bytes]';
    }

    /**
     * A context value as JSON a person can read, an array at most MAX_DEPTH
     * levels deep, so one that holds itself ends, a text cut to MAX_TEXT, a
     * LongText to its own limit. $level is 1 for a value of the context itself.
     */
    private static function value(mixed $value, int $level): mixed
    {
        if ($value instanceof LongText) {
            return self::cut($value->text, $value->maxBytes);
        }

        if (!\is_array($value)) {
            $single = self::single($value);

            return \is_string($single) ? self::cut($single) : $single;
        }

        return $level > self::MAX_DEPTH
            ? '[more than '.self::MAX_DEPTH.' levels deep]'
            : array_map(static fn (mixed $item): mixed => self::value($item, $level + 1), $value);
    }

    /**
     * A value that is not an array: an exception as its class, message, file
     * and line (no trace: PHP-FPM cuts a line at 8192 bytes), a date as RFC
     * 3339 with milliseconds, another object as its text or its class.
     */
    private static function single(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \Throwable => [
                'class' => $value::class,
                'message' => self::cut($value->getMessage()),
                'file' => $value->getFile(),
                'line' => $value->getLine(),
            ],
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::RFC3339_EXTENDED),
            $value instanceof \Stringable => (string) $value,
            \is_object($value) => '[object '.$value::class.']',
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
            $text = self::single($value);
            $replacements['{'.$key.'}'] = \is_scalar($text) || null === $text ? $text : '['.get_debug_type($value).']';
        }

        return strtr($message, $replacements);
    }
}
