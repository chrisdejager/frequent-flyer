<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Domain\Flight\Airport;
use App\Domain\Flight\FlightSourceUnavailable;
use App\Domain\Flight\TravelDate;
use App\Domain\Port\FlightPriceSource;
use App\Infrastructure\Observability\RequestId;
use App\Tests\Double\InMemoryFlightPriceSource;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The request id on the wire, through the real container: every /api answer
 * carries it in X-Request-Id, taken from the incoming header when valid.
 */
final class RequestIdTest extends WebTestCase
{
    private const SEARCH = '/api/search?date=2026-10-29&direction=nl-fi&traveller=default';

    #[DataProvider('apiAnswers')]
    public function test_every_api_answer_carries_a_request_id_header(
        string $method,
        string $url,
        int $status,
        FlightPriceSource $flights,
    ): void {
        $client = static::createClient();
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request($method, $url);

        self::assertResponseStatusCodeSame($status);
        self::assertGeneratedId(self::requestIdOf($client));
    }

    /**
     * @return iterable<string, array{string, string, int, FlightPriceSource}>
     */
    public static function apiAnswers(): iterable
    {
        $noFlights = new InMemoryFlightPriceSource();
        $noFlights->give(Airport::Ams, Airport::Hel, []);
        $unavailable = new class implements FlightPriceSource {
            public function search(array $routes, TravelDate $date): array
            {
                throw new FlightSourceUnavailable('The flight source is unavailable.');
            }
        };

        yield 'a search' => ['GET', self::SEARCH, 200, $noFlights];
        yield 'a search refused' => ['GET', '/api/search?direction=nl-fi&traveller=default', 400, $noFlights];
        yield 'a search failed' => ['GET', self::SEARCH, 503, $unavailable];
        yield 'a booking link refused' => ['GET', '/api/booking-link?ref=not-a-ref', 400, $noFlights];
        // Answered by Symfony itself: the router refuses them, so the id must
        // be there before the router runs.
        yield 'an unknown api path' => ['GET', '/api/nope', 404, $noFlights];
        yield 'a wrong method' => ['POST', self::SEARCH, 405, $noFlights];
    }

    public function test_each_request_gets_its_own_id(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $client->request('GET', '/api/search?direction=nl-fi&traveller=default');
        $first = self::requestIdOf($client);
        $client->request('GET', '/api/search?direction=nl-fi&traveller=default');

        self::assertNotSame($first, self::requestIdOf($client));
    }

    public function test_an_incoming_request_id_is_echoed(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/search?direction=nl-fi&traveller=default', server: [
            'HTTP_X_REQUEST_ID' => 'from-the-proxy.0042',
        ]);

        self::assertSame('from-the-proxy.0042', self::requestIdOf($client));
    }

    public function test_an_invalid_incoming_one_is_replaced(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/search?direction=nl-fi&traveller=default', server: [
            'HTTP_X_REQUEST_ID' => 'short',
        ]);

        self::assertGeneratedId(self::requestIdOf($client));
    }

    public function test_an_answer_outside_api_carries_no_request_id(): void
    {
        $client = static::createClient();

        $client->request('GET', '/not-the-api', server: ['HTTP_X_REQUEST_ID' => 'from-the-proxy.0042']);

        self::assertResponseStatusCodeSame(404);
        self::assertResponseNotHasHeader(RequestId::HEADER);
    }

    public function test_a_sub_request_keeps_the_main_requests_id(): void
    {
        // Symfony renders an error page in a sub-request, a duplicate of the
        // main one; the request keeps the id it started with.
        static::createClient();
        $kernel = static::getContainer()->get('http_kernel');
        self::assertInstanceOf(HttpKernelInterface::class, $kernel);

        $main = Request::create('/api/search?direction=nl-fi&traveller=default', server: [
            'HTTP_X_REQUEST_ID' => 'the-main-request',
        ]);
        $kernel->handle($main);
        $sub = Request::create('/api/search?direction=nl-fi&traveller=default', server: [
            'HTTP_X_REQUEST_ID' => 'a-sub-request',
        ]);
        $response = $kernel->handle($sub, HttpKernelInterface::SUB_REQUEST);

        self::assertSame('the-main-request', $response->headers->get(RequestId::HEADER));
    }

    private static function requestIdOf(KernelBrowser $client): ?string
    {
        return $client->getResponse()->headers->get(RequestId::HEADER);
    }

    private static function assertGeneratedId(?string $id): void
    {
        self::assertNotNull($id, 'every /api answer carries X-Request-Id');
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}\z/', $id);
    }
}
