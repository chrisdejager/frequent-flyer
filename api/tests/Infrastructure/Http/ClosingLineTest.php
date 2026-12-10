<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Infrastructure\Observability\RequestId;
use App\Tests\Support\LogLines;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * What a request to /api writes to the log, read back through LogLines from
 * the real logger, formatter and adapters, with only ignav replaced.
 */
final class ClosingLineTest extends WebTestCase
{
    private const SEARCH = '/api/search?date=2026-10-29&direction=nl-fi&traveller=default';
    private const BOOKING_LINK = '/api/booking-link?ref=3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1';

    private ?string $originalKey = null;

    protected function setUp(): void
    {
        $this->originalKey = \is_string($_ENV['IGNAV_API_KEY'] ?? null) ? $_ENV['IGNAV_API_KEY'] : null;
    }

    protected function tearDown(): void
    {
        self::useKey($this->originalKey ?? '');
        parent::tearDown();
    }

    public function test_the_adapters_warning_carries_the_same_request_id(): void
    {
        self::useKey('test-key');
        $client = static::createClient();
        static::getContainer()->set('http_client', new MockHttpClient(
            static fn (): MockResponse => new MockResponse('{"itineraries": ['),
        ));
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', self::SEARCH);

        $logged = $lines->forRequest(self::requestIdOf($client));
        self::assertCount(2, $logged, 'one warning per route: AMS→HEL and AMS→TKU');
        foreach ($logged as $line) {
            self::assertSame('warning', $line->get('level'));
            self::assertIsString($line->get('message'));
            self::assertStringStartsWith('ignav returned unreadable JSON for flights (AMS→', $line->get('message'));
        }
    }

    #[DataProvider('failingCallsToIgnav')]
    public function test_no_api_key_is_ever_in_the_log(string $url, int $status): void
    {
        $key = 'secret-'.bin2hex(random_bytes(8));
        self::useKey($key);
        $client = static::createClient();
        $sent = [];
        // ignav answers a JSON error that echoes the key. Symfony's HTTP
        // client puts an RFC 7807 body's title and detail into the
        // exception's message when the content type is JSON: the adapters
        // must not log that message, only how ignav failed.
        static::getContainer()->set('http_client', new MockHttpClient(
            static function (string $method, string $url, array $options) use ($key, $status, &$sent): MockResponse {
                $sent[] = $options['headers'] ?? null;

                return new MockResponse('{"title": "Unauthorized", "detail": "Invalid API key '.$key.'"}', [
                    'http_code' => $status,
                    'response_headers' => ['content-type: application/json'],
                ]);
            },
        ));
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', $url);

        self::assertStringContainsString($key, (string) json_encode($sent), 'the key was sent, so it could have leaked');
        self::assertNotSame([], $lines->forRequest(self::requestIdOf($client)), 'the failure was logged');
        self::assertStringNotContainsString($key, $lines->text());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function failingCallsToIgnav(): iterable
    {
        yield 'a search' => [self::SEARCH, 500];
        yield 'a search with the key refused' => [self::SEARCH, 401];
        yield 'a booking link' => [self::BOOKING_LINK, 500];
    }

    private static function useKey(string $key): void
    {
        $_ENV['IGNAV_API_KEY'] = $key;
        $_SERVER['IGNAV_API_KEY'] = $key;
    }

    private static function requestIdOf(KernelBrowser $client): string
    {
        $id = $client->getResponse()->headers->get(RequestId::HEADER);
        self::assertIsString($id);

        return $id;
    }
}
