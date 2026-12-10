<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\CountingHttpClient;
use App\Infrastructure\Observability\RequestId;
use App\Infrastructure\Observability\RequestRecord;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CountingHttpClientTest extends TestCase
{
    public function test_each_request_counts_one_flight_source_call(): void
    {
        $record = self::startedRecord();
        $inner = new MockHttpClient([new MockResponse('first'), new MockResponse('second')]);
        $client = new CountingHttpClient($inner, $record);

        $first = $client->request('POST', 'https://ignav.example/one');
        $second = $client->request('GET', 'https://ignav.example/two');

        self::assertSame('first', $first->getContent(), 'the inner client answers');
        self::assertSame('second', $second->getContent());
        self::assertSame(2, $inner->getRequestsCount());
        self::assertSame(2, self::callsIn($record));
    }

    public function test_with_options_keeps_counting(): void
    {
        $record = self::startedRecord();
        $inner = new MockHttpClient(static fn (string $method, string $url, array $options): MockResponse => new MockResponse(
            (string) json_encode($options['headers'] ?? null),
        ));
        $client = new CountingHttpClient($inner, $record);

        $configured = $client->withOptions(['headers' => ['X-Test' => 'yes']]);
        $response = $configured->request('GET', 'https://ignav.example/');

        self::assertNotSame($client, $configured, 'withOptions() leaves the original as it was');
        self::assertStringContainsString('X-Test: yes', $response->getContent(), 'the options reach the inner client');
        self::assertSame(1, self::callsIn($record));
    }

    public function test_a_request_the_inner_client_refuses_is_not_counted(): void
    {
        $record = self::startedRecord();
        $client = new CountingHttpClient(new MockHttpClient(
            static fn (): MockResponse => throw new TransportException('Refused before sending.'),
        ), $record);

        try {
            $client->request('GET', 'https://ignav.example/');
            self::fail('the inner client did not refuse');
        } catch (TransportException) {
        }

        self::assertSame(0, self::callsIn($record), 'it never left the app');
    }

    private static function startedRecord(): RequestRecord
    {
        $record = new RequestRecord();
        $record->start(RequestId::generate(), 0.0);

        return $record;
    }

    private static function callsIn(RequestRecord $record): int
    {
        $calls = $record->closingContext('test', 200, [], 0.0)['flightSourceCalls'] ?? null;
        self::assertIsInt($calls);

        return $calls;
    }
}
