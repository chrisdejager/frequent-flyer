<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

/**
 * The id of one request to the app (docs/glossary.md, *request id*): taken
 * from whatever sits in front of the app when it sends a valid one, so the
 * same id runs end to end; otherwise made here. Only a valid id can exist, so
 * a client cannot write anything else into a response header or the log.
 */
final readonly class RequestId
{
    public const string HEADER = 'X-Request-Id';

    private function __construct(
        public string $value,
    ) {
    }

    /** The header's value when it is 8–64 chars of [A-Za-z0-9._-]; null otherwise. */
    public static function fromHeader(?string $header): ?self
    {
        // \z, not $: a trailing newline is not a valid id.
        if (null === $header || 1 !== preg_match('/^[A-Za-z0-9._-]{8,64}\z/', $header)) {
            return null;
        }

        return new self($header);
    }

    /**
     * 16 lowercase hex chars (64 random bits): short enough to read out, and
     * not mistaken for a booking reference (32 hex). An id taken from the
     * header can be 32 hex: nginx's $request_id is.
     */
    public static function generate(): self
    {
        return new self(bin2hex(random_bytes(8)));
    }
}
