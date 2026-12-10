<?php

declare(strict_types=1);

namespace App\Infrastructure\Source;

use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;

/**
 * Why a call to ignav failed, as the adapters log it: never what ignav said.
 * Symfony's HTTP client puts the title and detail of a JSON error body into
 * an HTTP exception's message, and an error body can echo the X-Api-Key the
 * request sent. So an HTTP error is its status and the endpoint only; the key
 * travels in a header, never in the URL. A transport or decode error keeps
 * its own message, which holds no part of the answer.
 */
final class IgnavFailureReason
{
    public static function of(\Throwable $e, string $endpoint): string
    {
        if ($e instanceof HttpExceptionInterface) {
            return \sprintf('HTTP %d returned for "%s".', $e->getResponse()->getStatusCode(), $endpoint);
        }

        return $e->getMessage();
    }
}
