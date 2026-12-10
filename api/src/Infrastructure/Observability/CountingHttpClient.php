<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Symfony\Component\HttpClient\DecoratorTrait;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The HTTP client the ignav adapters use: counts every request it sends into
 * the request's record, so the closing line says how many ignav credits the
 * request spent (each call counted as one, whatever its answer, also one that
 * never reached ignav: docs/debugging.md). It records nothing
 * of the request itself: not the URL, not the headers that carry the key.
 *
 * Wired explicitly into both adapters (services.yaml), around `http_client`,
 * so a test that replaces `http_client` with a mock is still counted.
 */
final class CountingHttpClient implements HttpClientInterface
{
    use DecoratorTrait;

    public function __construct(
        HttpClientInterface $inner,
        private readonly RequestRecord $record,
    ) {
        $this->client = $inner;
    }

    /**
     * Counted once the inner client took the request: one it refused at once
     * (an invalid URL or option) never left the app.
     *
     * @param array<mixed> $options
     */
    public function request(string $method, string $url, array $options = []): ResponseInterface
    {
        $response = $this->client->request($method, $url, $options);
        $this->record->countFlightSourceCall();

        return $response;
    }
}
