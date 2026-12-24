<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Domain\Flight\TravelDate;
use App\Domain\Port\FlightPriceSource;
use App\Infrastructure\Observability\RequestId;
use App\Tests\Support\JsonBody;
use App\Tests\Support\LogLines;
use App\Tests\Support\RouteExamples;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * What a request to /api writes to the log, read back through LogLines from
 * the real logger, formatter and adapters, with only ignav replaced: one
 * closing line per request, however it ends, and the adapters' warnings.
 */
final class ClosingLineTest extends WebTestCase
{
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

        $client->request('GET', RouteExamples::search());

        $logged = array_filter(
            $lines->forRequest(self::requestIdOf($client)),
            static fn (JsonBody $line): bool => 'warning' === $line->get('level'),
        );
        self::assertCount(2, $logged, 'one warning per airport pair: AMS→HEL and AMS→TKU');
        foreach ($logged as $line) {
            self::assertIsString($line->get('message'));
            self::assertStringStartsWith('ignav returned unreadable JSON for flights (AMS→', $line->get('message'));
        }
    }

    public function test_a_search_writes_one_closing_line_with_input_pairs_options_and_calls(): void
    {
        $line = $this->closingLineOfSearch(RouteExamples::search(), [
            'HEL' => [self::offer('3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1')],
        ]);

        self::assertSame('notice', $line->get('level'));
        self::assertSame([
            'useCase' => 'search',
            'status' => 200,
            'flightSourceCalls' => 2,
            'input' => [
                'date' => '2026-10-29',
                'direction' => 'ab',
                'traveller' => 'default',
                'route' => RouteExamples::defaultRoute(),
            ],
            'pairs' => 2,
            'options' => 1,
        ], self::contextWithoutDuration($line), 'one call per airport pair, through the counting client; the route whole');
    }

    public function test_a_route_with_three_exceptions_is_logged_whole(): void
    {
        // Reproducing a search means pasting its logged route into the
        // address: the route must not be cut. Measured: this route is 939
        // characters (docs/history/your-own-route/slices/01-walking-skeleton.md).
        $route = self::routeWithThreeExceptions();

        $line = $this->closingLineOfSearch(RouteExamples::search(['route' => $route]), []);

        self::assertSame($route, $line->get('context.input.route'));
        self::assertSame(3, $line->get('context.pairs'));
    }

    public function test_the_largest_valid_route_is_logged_whole(): void
    {
        // 3 × 2 airports, an exception for each of the six pairs, every
        // condition at its longest: 1746 bytes, over the 1024 any other text
        // keeps. Logged whole, it pastes back as the same route.
        $route = self::largestValidRoute();
        self::assertSame(1746, \strlen($route));

        $line = $this->closingLineOfSearch(RouteExamples::search(['route' => $route]), []);

        self::assertSame(200, $line->get('context.status'), 'the route is valid');
        self::assertSame($route, $line->get('context.input.route'));
        self::assertIsObject(json_decode($route, flags: \JSON_THROW_ON_ERROR));
    }

    public function test_a_route_longer_than_the_log_keeps_is_cut_and_marked(): void
    {
        // A cut route pasted into the address is not valid JSON: the mark
        // says it was cut, so it is never taken for the whole route.
        $line = $this->closingLineOfSearch(RouteExamples::search(['route' => str_repeat('x', 3000)]), []);

        self::assertSame(400, $line->get('context.status'));
        self::assertSame(str_repeat('x', 2048).'…[cut: 3000 bytes]', $line->get('context.input.route'));
    }

    public function test_a_route_of_exactly_what_the_log_keeps_is_logged_whole(): void
    {
        $line = $this->closingLineOfSearch(RouteExamples::search(['route' => str_repeat('x', 2048)]), []);

        self::assertSame(str_repeat('x', 2048), $line->get('context.input.route'));
    }

    public function test_a_route_that_doubles_in_json_keeps_the_line_whole(): void
    {
        // The worst ordinary case: every byte of the longest route the log
        // keeps is escaped (a quote becomes \"), so 2048 bytes take 4096 in
        // the line. It stays under JsonLogFormatter's 8000 bytes, so the
        // context is not left out.
        self::useKey('test-key');
        $client = static::createClient();
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', RouteExamples::search(['route' => str_repeat('"', 3000)]));

        $raw = array_values(array_filter(
            explode("\n", $lines->text()),
            static fn (string $line): bool => str_contains($line, '"message":"search ended:'),
        ));
        self::assertCount(1, $raw);
        self::assertLessThan(5000, \strlen($raw[0]), 'well under the 8000-byte line limit');
        self::assertSame(str_repeat('"', 2048).'…[cut: 3000 bytes]', JsonBody::of($raw[0])->get('context.input.route'));
    }

    public function test_a_dropped_booking_reference_is_counted(): void
    {
        $line = $this->closingLineOfSearch(RouteExamples::search(), [
            'HEL' => [
                self::offer('not-a-ref'),
                self::offer('3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1'),
                self::offer(null),
            ],
            'TKU' => [self::offer('0EA5AA41342F00000056346EF96D746D')],
        ]);

        self::assertSame(3, $line->get('context.bookingRefsDropped'), 'an id in another format or a missing one, from either airport pair');
    }

    public function test_a_refused_search_still_writes_one_closing_line(): void
    {
        $date = str_repeat('é', 100);
        $line = $this->closingLineOfSearch('/api/search?date='.$date.'&direction=ab&ref=x', []);

        self::assertSame('notice', $line->get('level'));
        self::assertSame([
            'useCase' => 'search',
            'status' => 400,
            'flightSourceCalls' => 0,
            'input' => ['date' => str_repeat('é', 64), 'direction' => 'ab', 'traveller' => '', 'route' => ''],
        ], self::contextWithoutDuration($line), 'the input cut to 64 characters (not bytes), a missing key empty, an unknown one left out');
    }

    public function test_a_failed_search_writes_a_warning_closing_line(): void
    {
        $line = $this->closingLineOf(RouteExamples::search(), new MockHttpClient(
            static fn (): MockResponse => new MockResponse('', ['http_code' => 401]),
        ));

        self::assertSame('warning', $line->get('level'));
        self::assertSame(503, $line->get('context.status'));
        self::assertSame(2, $line->get('context.flightSourceCalls'), 'a failed call is counted as a credit');
        self::assertSame(2, $line->get('context.pairs'), 'noted before the search, so a failed one has it too');
    }

    public function test_an_uncaught_exception_still_writes_a_warning_closing_line(): void
    {
        self::useKey('test-key');
        $client = static::createClient();
        static::getContainer()->set(FlightPriceSource::class, new class implements FlightPriceSource {
            public function search(array $pairs, TravelDate $date): array
            {
                throw new \LogicException('A bug.');
            }
        });
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', RouteExamples::search());

        $line = self::closingLineIn($lines->forRequest(self::requestIdOf($client)));
        self::assertSame('warning', $line->get('level'));
        self::assertSame(500, $line->get('context.status'));
        self::assertSame('search', $line->get('context.useCase'));
    }

    /**
     * @param array<string, mixed>  $answer  what ignav answers, as JSON
     * @param array<string, string> $outcome the closing line's notes
     */
    #[DataProvider('bookingLinkAnswers')]
    public function test_a_booking_link_writes_its_closing_line_with_link_and_calls(array $answer, int $status, string $level, array $outcome): void
    {
        $line = $this->closingLineOf(self::BOOKING_LINK, new MockHttpClient(
            static fn (): MockResponse => new MockResponse((string) json_encode($answer)),
        ));

        self::assertSame($level, $line->get('level'));
        self::assertSame([
            'useCase' => 'booking-link',
            'status' => $status,
            'flightSourceCalls' => 1,
            'input' => ['ref' => '3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1'],
            ...$outcome,
        ], self::contextWithoutDuration($line));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int, string, array<string, string>}>
     */
    public static function bookingLinkAnswers(): iterable
    {
        yield 'the airline\'s own link' => [self::bookingOptions('airline'), 200, 'notice', ['link' => 'direct']];
        yield 'only a travel agency' => [self::bookingOptions('third_party'), 200, 'notice', ['link' => 'none']];
        yield 'an answer without booking options' => [['status' => 'odd'], 502, 'warning', []];
    }

    public function test_a_cached_booking_link_costs_no_call(): void
    {
        self::useKey('test-key');
        $client = static::createClient();
        $ignav = new MockHttpClient();
        static::getContainer()->set('http_client', $ignav);
        // As an earlier click on the same flight left it. Not by an earlier
        // request: the kernel resets the array cache between requests.
        $cache = static::getContainer()->get('cache.app');
        self::assertInstanceOf(CacheItemPoolInterface::class, $cache);
        $cache->save($cache->getItem('ignav.booking.3f9c0d2a7b4e41c8a6d5e0f1b2c3a4a1')
            ->set(['url' => 'https://www.finnair.com/book', 'provider' => 'Finnair']));
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', self::BOOKING_LINK);

        self::assertResponseIsSuccessful();
        self::assertSame(0, $ignav->getRequestsCount());
        $line = self::closingLineIn($lines->forRequest(self::requestIdOf($client)));
        self::assertSame(0, $line->get('context.flightSourceCalls'));
        self::assertSame('direct', $line->get('context.link'));
    }

    public function test_a_path_no_route_matched_is_logged_as_its_use_case(): void
    {
        $client = static::createClient();
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', '/api/nope?date=2026-10-29');

        $line = self::closingLineIn($lines->forRequest(self::requestIdOf($client)));
        self::assertSame('/api/nope', $line->get('context.useCase'));
        self::assertSame(404, $line->get('context.status'));
        self::assertSame([], $line->get('context.input'), 'no use case, so no input it knows');
    }

    public function test_a_long_path_no_route_matched_is_cut_like_the_input(): void
    {
        // PHP-FPM cuts a line at 8192 bytes; a cut line is no longer JSON.
        $client = static::createClient();
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', '/api/'.str_repeat('é', 5000));

        $line = self::closingLineIn($lines->forRequest(self::requestIdOf($client)));
        self::assertSame('/api/'.str_repeat('é', 59), $line->get('context.useCase'), '64 characters, not bytes');
    }

    public function test_every_line_of_a_long_path_fits_in_one_php_fpm_line(): void
    {
        // Symfony's own 404 line holds the path twice: in its message and in
        // the exception's. Past 8192 bytes PHP-FPM cuts it into invalid JSON.
        $client = static::createClient();
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', '/api/'.str_repeat('é', 5000));

        $written = array_filter(explode("\n", $lines->text()), static fn (string $line): bool => '' !== $line);
        self::assertGreaterThanOrEqual(2, \count($written), 'the 404 line and the closing line');
        foreach ($written as $line) {
            self::assertLessThan(8192, \strlen($line) + 1, 'with its newline, under PHP-FPM\'s log_limit');
        }
    }

    public function test_a_request_outside_api_writes_no_closing_line(): void
    {
        $client = static::createClient();
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', '/nope');

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString(' ended: ', $lines->text());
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
        yield 'a search' => [RouteExamples::search(), 500];
        yield 'a search with the key refused' => [RouteExamples::search(), 401];
        yield 'a booking link' => [self::BOOKING_LINK, 500];
    }

    /**
     * The closing line of one search through the real container, with ignav
     * answering each destination with the given offers (none for one not
     * listed).
     *
     * @param array<string, list<array<string, mixed>>> $offersByDestination
     */
    private function closingLineOfSearch(string $url, array $offersByDestination): JsonBody
    {
        return $this->closingLineOf($url, new MockHttpClient(
            static function (string $method, string $url, array $options) use ($offersByDestination): MockResponse {
                $body = $options['body'] ?? null;
                self::assertIsString($body);
                $destination = JsonBody::of($body)->get('destination');
                self::assertIsString($destination);

                return new MockResponse((string) json_encode(['itineraries' => $offersByDestination[$destination] ?? []]));
            },
        ));
    }

    private function closingLineOf(string $url, MockHttpClient $ignav): JsonBody
    {
        self::useKey('test-key');
        $client = static::createClient();
        static::getContainer()->set('http_client', $ignav);
        $lines = LogLines::from(static::getContainer());

        $client->request('GET', $url);

        return self::closingLineIn($lines->forRequest(self::requestIdOf($client)));
    }

    /**
     * The one closing line among a request's lines; fails unless there is
     * exactly one, and unless its message says what its context holds.
     *
     * @param list<JsonBody> $lines
     */
    private static function closingLineIn(array $lines): JsonBody
    {
        $closing = array_values(array_filter($lines, static function (JsonBody $line): bool {
            $message = $line->get('message');

            return \is_string($message) && str_contains($message, ' ended: ');
        }));
        self::assertCount(1, $closing, 'one closing line per request');
        $line = $closing[0];

        $useCase = $line->get('context.useCase');
        $status = $line->get('context.status');
        $durationMs = $line->get('context.durationMs');
        self::assertIsString($useCase);
        self::assertIsInt($status);
        self::assertIsInt($durationMs);
        self::assertSame(\sprintf('%s ended: %d in %d ms', $useCase, $status, $durationMs), $line->get('message'));

        return $line;
    }

    /**
     * The closing line's context without its duration, which differs every
     * run; the duration itself must be whole milliseconds.
     *
     * @return array<mixed>
     */
    private static function contextWithoutDuration(JsonBody $line): array
    {
        $context = $line->get('context');
        self::assertIsArray($context);
        self::assertIsInt($context['durationMs'] ?? null);
        self::assertGreaterThanOrEqual(0, $context['durationMs']);
        unset($context['durationMs']);

        return $context;
    }

    /**
     * An offer as ignav sends it that the demo route shows: AY, AMS→HEL
     * direct, on 29 October 2026; with this ignav_id, or none when null.
     *
     * @return array<string, mixed>
     */
    private static function offer(?string $ignavId): array
    {
        $offer = [
            'price' => ['amount' => 134, 'currency' => 'EUR'],
            'requires_self_transfer' => false,
            'outbound' => ['segments' => [[
                'marketing_carrier_code' => 'AY',
                'flight_number' => '1302',
                'departure_airport' => 'AMS',
                'departure_time_utc' => '2026-10-29T09:55:00Z',
                'arrival_airport' => 'HEL',
                'arrival_time_utc' => '2026-10-29T12:15:00Z',
            ]]],
        ];

        return null === $ignavId ? $offer : [...$offer, 'ignav_id' => $ignavId];
    }

    /**
     * A version-1 route of three airport pairs with an exception for each,
     * every exception with all its conditions: as long as a route of the
     * editor gets with three exceptions.
     */
    private static function routeWithThreeExceptions(): string
    {
        $conditions = [
            'airlines' => ['AY', 'SK', 'KL'],
            'maxStops' => 1,
            'maxConnectionMinutes' => 120,
            'connectVia' => ['ARN', 'CPH'],
            'ab' => ['leaveFrom' => '07:00', 'arriveBy' => '21:00'],
            'ba' => ['leaveFrom' => '12:00', 'arriveBy' => '23:59'],
        ];

        return json_encode([
            'v' => 1,
            'from' => ['AMS', 'CPH', 'ARN'],
            'to' => ['HEL'],
            'conditions' => $conditions,
            'exceptions' => [
                ['pair' => ['AMS', 'HEL'], 'conditions' => $conditions],
                ['pair' => ['CPH', 'HEL'], 'conditions' => $conditions],
                ['pair' => ['ARN', 'HEL'], 'conditions' => $conditions],
            ],
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * The longest valid version-1 route: 3 × 2 airports, an exception for
     * every pair, every condition set at its longest (all airlines, 720
     * minutes, all five connection airports, every time).
     */
    private static function largestValidRoute(): string
    {
        $conditions = [
            'airlines' => ['AY', 'SK', 'KL'],
            'maxStops' => 1,
            'maxConnectionMinutes' => 720,
            'connectVia' => ['AMS', 'HEL', 'TKU', 'ARN', 'CPH'],
            'ab' => ['leaveFrom' => '23:59', 'arriveBy' => '23:59'],
            'ba' => ['leaveFrom' => '23:59', 'arriveBy' => '23:59'],
        ];
        $pairs = [['AMS', 'HEL'], ['AMS', 'TKU'], ['CPH', 'HEL'], ['CPH', 'TKU'], ['ARN', 'HEL'], ['ARN', 'TKU']];

        return json_encode([
            'v' => 1,
            'from' => ['AMS', 'CPH', 'ARN'],
            'to' => ['HEL', 'TKU'],
            'conditions' => $conditions,
            'exceptions' => array_map(static fn (array $pair): array => ['pair' => $pair, 'conditions' => $conditions], $pairs),
        ], \JSON_THROW_ON_ERROR);
    }

    /**
     * A booking-links answer with one link of this provider type.
     *
     * @return array<string, mixed>
     */
    private static function bookingOptions(string $providerType): array
    {
        return ['booking_options' => [['links' => [[
            'provider_name' => 'Finnair',
            'provider_type' => $providerType,
            'url' => 'https://www.finnair.com/book',
            'price' => ['amount' => 134],
        ]]]]];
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
