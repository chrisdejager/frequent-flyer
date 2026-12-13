<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Source;

use App\Domain\Booking\BookingLinkUnavailable;
use App\Domain\Booking\BookingRef;
use App\Infrastructure\Source\IgnavBookingLinkSource;
use App\Tests\Double\CollectingLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use App\Tests\Double\SpyCacheItemPool;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IgnavBookingLinkSourceTest extends TestCase
{
    private const REF = '0ea5aa41342f00000056346ef96d746d';

    // ---------------------------------------------------------------- helpers

    private static function ref(string $value = self::REF): BookingRef
    {
        return BookingRef::tryFrom($value) ?? self::fail('not a booking ref');
    }

    /**
     * @param array<mixed>                                          $payload
     * @param (\Closure(string, string, array<mixed>): void)|null $inspect
     */
    private function sourceReturning(array $payload, ?\Closure $inspect = null): IgnavBookingLinkSource
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($payload, $inspect): MockResponse {
            if (null !== $inspect) {
                $inspect($method, $url, $options);
            }

            return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR));
        });

        return new IgnavBookingLinkSource($client, new ArrayAdapter(), 'test-key');
    }

    /**
     * The real response from ignav booking-links, measured on 3 Oct 2026 for AY1302
     * AMS→HEL: one Finnair link (airline, € 143) and one lastminute.com link
     * (third_party, € 199).
     *
     * @return array<mixed>
     */
    private function realPayload(): array
    {
        return self::fixture('ignav-booking-links.json');
    }

    /**
     * @return array<mixed>
     */
    private static function fixture(string $file): array
    {
        $payload = json_decode(
            (string) file_get_contents(__DIR__.'/fixtures/'.$file),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($payload);

        return $payload;
    }

    /**
     * The links of the first booking option, each one an array.
     *
     * @param array<mixed> $payload
     *
     * @return list<array<mixed>>
     */
    private static function firstOptionLinks(array $payload): array
    {
        $options = $payload['booking_options'] ?? null;
        self::assertIsArray($options);
        $first = $options[0] ?? null;
        self::assertIsArray($first);
        $raw = $first['links'] ?? null;
        self::assertIsArray($raw);

        $links = [];
        foreach ($raw as $link) {
            self::assertIsArray($link);
            $links[] = $link;
        }

        return $links;
    }

    /**
     * $payload with the links of its first booking option replaced.
     *
     * @param array<mixed>       $payload
     * @param list<array<mixed>> $links
     *
     * @return array<mixed>
     */
    private static function withFirstOptionLinks(array $payload, array $links): array
    {
        $options = $payload['booking_options'] ?? null;
        self::assertIsArray($options);
        $first = $options[0] ?? null;
        self::assertIsArray($first);

        $first['links'] = $links;
        $options[0] = $first;
        $payload['booking_options'] = $options;

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private static function link(string $provider, string $type, float $amount, string $url): array
    {
        return [
            'provider_name' => $provider,
            'provider_type' => $type,
            'price' => ['amount' => $amount, 'currency' => 'EUR', 'status' => 'verified'],
            'url' => $url,
        ];
    }

    // ---------------------------------------------------------------- tests

    public function test_it_posts_only_the_ignav_id_with_the_api_key(): void
    {
        $seenMethod = $seenUrl = null;
        $seenOptions = [];
        $source = $this->sourceReturning(
            $this->realPayload(),
            function (string $method, string $url, array $options) use (&$seenMethod, &$seenUrl, &$seenOptions): void {
                [$seenMethod, $seenUrl, $seenOptions] = [$method, $url, $options];
            },
        );

        $source->linkFor(self::ref());

        self::assertSame('POST', $seenMethod);
        self::assertSame('https://ignav.com/api/fares/booking-links', $seenUrl);

        $headers = $seenOptions['headers'] ?? null;
        self::assertIsArray($headers);
        $flatHeaders = [];
        array_walk_recursive(
            $headers,
            static function ($value) use (&$flatHeaders): void { $flatHeaders[] = $value; },
        );
        self::assertContains('X-Api-Key: test-key', $flatHeaders);

        // Measured: with a 'market' ignav returns 400 conflicting_booking_lookup_mode.
        $sentBody = $seenOptions['body'] ?? null;
        self::assertIsString($sentBody);
        $body = json_decode($sentBody, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['ignav_id' => self::REF], $body);
    }

    public function test_it_returns_the_airlines_own_link_from_the_measured_response(): void
    {
        $link = $this->sourceReturning($this->realPayload())->linkFor(self::ref());

        self::assertTrue($link->isDirect());
        self::assertSame('Finnair', $link->provider);
        self::assertStringStartsWith('https://www.finnair.com/nl-en/booking/flight-selection?', (string) $link->url);
        self::assertStringContainsString('departureFlightNumbers=AY1302', (string) $link->url);
    }

    public function test_an_ota_listed_first_does_not_win_over_the_airline(): void
    {
        // Order reversed against the measurement: "take the first link" must fail here.
        $payload = $this->realPayload();
        $payload = self::withFirstOptionLinks($payload, array_reverse(self::firstOptionLinks($payload)));

        $link = $this->sourceReturning($payload)->linkFor(self::ref());

        self::assertSame('Finnair', $link->provider);
    }

    public function test_the_cheapest_of_several_direct_links_wins(): void
    {
        $payload = ['booking_options' => [
            ['legs' => ['outbound'], 'links' => [
                self::link('KLM', 'airline', 302.0, 'https://www.klm.nl/duur'),
                self::link('Budget', 'third_party', 150.0, 'https://ota.example/goedkoop'),
            ]],
            ['legs' => ['outbound'], 'links' => [
                self::link('KLM', 'airline', 273.0, 'https://www.klm.nl/goedkoop'),
            ]],
        ]];

        $link = $this->sourceReturning($payload)->linkFor(self::ref());

        self::assertSame('https://www.klm.nl/goedkoop', $link->url);
    }

    public function test_equally_cheap_direct_links_keep_the_first(): void
    {
        $payload = ['booking_options' => [['legs' => ['outbound'], 'links' => [
            self::link('KLM', 'airline', 273.0, 'https://www.klm.nl/eerste'),
            self::link('KLM', 'airline', 273.0, 'https://www.klm.nl/tweede'),
        ]]]];

        $link = $this->sourceReturning($payload)->linkFor(self::ref());

        self::assertSame('https://www.klm.nl/eerste', $link->url);
    }

    public function test_a_direct_link_without_a_usable_price_counts_as_the_most_expensive(): void
    {
        $unpriced = self::link('Finnair', 'airline', 0.0, 'https://www.finnair.com/zonder-prijs');
        unset($unpriced['price']);
        $unreadable = self::link('Finnair', 'airline', 0.0, 'https://www.finnair.com/onleesbaar');
        $unreadable['price'] = ['amount' => 'n/a', 'currency' => 'EUR'];

        $payload = ['booking_options' => [['legs' => ['outbound'], 'links' => [
            $unpriced,
            $unreadable,
            self::link('Finnair', 'airline', 302.0, 'https://www.finnair.com/met-prijs'),
        ]]]];

        self::assertSame('https://www.finnair.com/met-prijs', $this->sourceReturning($payload)->linkFor(self::ref())->url);

        // Alone, a link without a price is still a direct link.
        $alone = ['booking_options' => [['legs' => ['outbound'], 'links' => [$unpriced]]]];
        self::assertSame('https://www.finnair.com/zonder-prijs', $this->sourceReturning($alone)->linkFor(self::ref())->url);
    }

    public function test_a_price_given_as_a_numeric_string_counts(): void
    {
        $cheap = self::link('KLM', 'airline', 0.0, 'https://www.klm.nl/goedkoop');
        $cheap['price'] = ['amount' => '199.50', 'currency' => 'EUR'];

        $payload = ['booking_options' => [['legs' => ['outbound'], 'links' => [
            self::link('KLM', 'airline', 273.0, 'https://www.klm.nl/duur'),
            $cheap,
        ]]]];

        self::assertSame('https://www.klm.nl/goedkoop', $this->sourceReturning($payload)->linkFor(self::ref())->url);
    }

    public function test_unusable_entries_are_skipped_not_the_end_of_the_list(): void
    {
        $withoutProvider = self::link('KLM', 'airline', 1.0, 'https://www.klm.nl/zonder-naam');
        unset($withoutProvider['provider_name']);

        $payload = ['booking_options' => [
            'not an option',
            ['legs' => ['outbound'], 'links' => 'not a list'],
            ['legs' => ['outbound'], 'links' => [
                'not a link',
                self::link('KLM', 'airline', 1.0, 'http://www.klm.nl/onveilig'),
                $withoutProvider,
                self::link('Budget', 'third_party', 1.0, 'https://ota.example/goedkoop'),
                self::link('KLM', 'airline', 273.0, 'https://www.klm.nl/bruikbaar'),
            ]],
        ]];

        $link = $this->sourceReturning($payload)->linkFor(self::ref());

        self::assertSame('KLM', $link->provider);
        self::assertSame('https://www.klm.nl/bruikbaar', $link->url);
    }

    // ------------------------------------------------------ no direct link

    /**
     * Measured 3 Oct 2026 for SK556+SK2728 on 26 Nov: SAS delivers only
     * http://www.flysas.com/nl/nl/ without price, KLM a codeshare-deeplink with price.
     *
     * @return array<mixed>
     */
    private function sasPayload(): array
    {
        return self::fixture('ignav-booking-links-sas.json');
    }

    public function test_the_measured_sas_http_homepage_loses_to_the_klm_deeplink(): void
    {
        $link = $this->sourceReturning($this->sasPayload())->linkFor(self::ref());

        self::assertSame('KLM', $link->provider);
        self::assertStringStartsWith('https://www.klm.nl/', (string) $link->url);
    }

    public function test_the_sas_http_homepage_alone_is_no_direct_link(): void
    {
        $payload = $this->sasPayload();
        $payload = self::withFirstOptionLinks($payload, array_values(array_filter(
            self::firstOptionLinks($payload),
            static fn (array $l): bool => 'KLM' !== $l['provider_name'],
        )));

        $link = $this->sourceReturning($payload)->linkFor(self::ref());

        self::assertFalse($link->isDirect());
    }

    public function test_ota_links_alone_give_no_direct_link(): void
    {
        $payload = $this->realPayload();
        $payload = self::withFirstOptionLinks($payload, array_values(array_filter(
            self::firstOptionLinks($payload),
            static fn (array $l): bool => 'airline' !== $l['provider_type'],
        )));

        $link = $this->sourceReturning($payload)->linkFor(self::ref());

        self::assertFalse($link->isDirect());
        self::assertNull($link->url);
    }

    public function test_no_booking_options_at_all_is_no_direct_link(): void
    {
        $link = $this->sourceReturning(['booking_options' => []])->linkFor(self::ref());

        self::assertFalse($link->isDirect());
    }

    public function test_a_javascript_url_is_never_used(): void
    {
        $payload = ['booking_options' => [['legs' => ['outbound'], 'links' => [
            self::link('Finnair', 'airline', 1.0, 'javascript:alert(1)'),
        ]]]];

        $link = $this->sourceReturning($payload)->linkFor(self::ref());

        self::assertFalse($link->isDirect());
    }
    // ---------------------------------------------------------------- errors

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function unusableResponses(): iterable
    {
        yield 'HTTP 500' => [new MockResponse('{"error":"boom"}', ['http_code' => 500])];
        yield 'HTTP 404 (possibly expired id)' => [new MockResponse('{"error":"not_found"}', ['http_code' => 404])];
        yield 'HTTP 429' => [new MockResponse('', ['http_code' => 429])];
        yield 'transport error' => [new MockResponse('', ['error' => 'Connection refused'])];
        yield 'HTML instead of JSON' => [new MockResponse('<html>Bad gateway</html>')];
        yield 'JSON without booking_options' => [new MockResponse('{"itinerary":{}}')];
        yield 'booking_options not a list' => [new MockResponse('{"booking_options":"oops"}')];
        yield 'JSON null' => [new MockResponse('null')];
    }

    #[DataProvider('unusableResponses')]
    public function test_an_unusable_answer_is_unavailable_not_no_direct_link(MockResponse $response): void
    {
        // "Could not ask" must never end as "there is no link": the latter
        // will be cached for half an hour.
        $logger = new CollectingLogger();
        $source = new IgnavBookingLinkSource(new MockHttpClient($response), new ArrayAdapter(), 'test-key', $logger);

        try {
            $source->linkFor(self::ref());
            self::fail('An unusable answer must be unavailable.');
        } catch (BookingLinkUnavailable) {
        }

        // One warning that names the ref, so the log says which click failed.
        self::assertCount(1, $logger->warnings);
        self::assertStringContainsString(self::REF, implode("\n", $logger->warnings));

        // The logger is optional: without one the answer is the same.
        $this->expectException(BookingLinkUnavailable::class);
        (new IgnavBookingLinkSource(new MockHttpClient($response), new ArrayAdapter(), 'test-key'))->linkFor(self::ref());
    }
    public function test_a_json_error_from_ignav_is_logged_as_its_status_not_what_ignav_said(): void
    {
        // Symfony's HTTP client puts an RFC 7807 body's title and detail into
        // the exception's message when the answer is JSON; ignav could echo
        // the key there.
        $logger = new CollectingLogger();
        $response = new MockResponse('{"title": "Unauthorized", "detail": "Invalid API key test-key"}', [
            'http_code' => 500,
            'response_headers' => ['content-type: application/json'],
        ]);
        $source = new IgnavBookingLinkSource(new MockHttpClient($response), new ArrayAdapter(), 'test-key', $logger);

        try {
            $source->linkFor(self::ref());
            self::fail('A failed call must be unavailable.');
        } catch (BookingLinkUnavailable) {
        }

        self::assertSame(
            ['ignav booking-links failed for '.self::REF.': HTTP 500 returned for "https://ignav.com/api/fares/booking-links".'],
            $logger->warnings,
        );
    }

    // ---------------------------------------------------------------- cache

    /**
     * @param list<MockResponse> $responses
     */
    private static function counting(array $responses, int &$calls): MockHttpClient
    {
        return new MockHttpClient(function () use (&$responses, &$calls): MockResponse {
            ++$calls;

            return array_shift($responses) ?? throw new \LogicException('More HTTP calls than expected.');
        });
    }

    public function test_a_second_request_is_served_from_cache(): void
    {
        $calls = 0;
        $body = json_encode($this->realPayload(), JSON_THROW_ON_ERROR);
        $source = new IgnavBookingLinkSource(
            self::counting([new MockResponse($body), new MockResponse($body)], $calls),
            new ArrayAdapter(),
            'test-key',
        );

        $first = $source->linkFor(self::ref());
        $second = $source->linkFor(self::ref());

        self::assertSame(1, $calls);
        self::assertSame($first->url, $second->url);
        self::assertSame('Finnair', $second->provider);
    }

    public function test_the_link_is_cached_for_half_an_hour_under_its_ref(): void
    {
        $spy = new SpyCacheItemPool();
        $source = new IgnavBookingLinkSource(
            new MockHttpClient(new MockResponse(json_encode($this->realPayload(), JSON_THROW_ON_ERROR))),
            $spy,
            'test-key',
        );

        $source->linkFor(self::ref());

        self::assertSame(['ignav.booking.'.self::REF => 1800], $spy->recordedTtls);
    }

    public function test_no_direct_link_is_cached_too(): void
    {
        $calls = 0;
        $empty = '{"booking_options":[]}';
        $source = new IgnavBookingLinkSource(
            self::counting([new MockResponse($empty), new MockResponse($empty)], $calls),
            new ArrayAdapter(),
            'test-key',
        );

        $source->linkFor(self::ref());
        $second = $source->linkFor(self::ref());

        self::assertSame(1, $calls);
        self::assertFalse($second->isDirect());
    }

    public function test_a_failure_is_not_cached(): void
    {
        $calls = 0;
        $source = new IgnavBookingLinkSource(
            self::counting([
                new MockResponse('', ['http_code' => 500]),
                new MockResponse(json_encode($this->realPayload(), JSON_THROW_ON_ERROR)),
            ], $calls),
            new ArrayAdapter(),
            'test-key',
        );

        try {
            $source->linkFor(self::ref());
            self::fail('The first request should have failed.');
        } catch (BookingLinkUnavailable) {
        }

        $second = $source->linkFor(self::ref());

        self::assertSame(2, $calls);
        self::assertSame('Finnair', $second->provider);
    }

    public function test_another_ref_is_not_served_from_the_first_refs_cache(): void
    {
        $calls = 0;
        $body = json_encode($this->realPayload(), JSON_THROW_ON_ERROR);
        $source = new IgnavBookingLinkSource(
            self::counting([new MockResponse($body), new MockResponse('{"booking_options":[]}')], $calls),
            new ArrayAdapter(),
            'test-key',
        );

        $source->linkFor(self::ref());
        $other = $source->linkFor(self::ref('f94653c4a76b4452b56fbee1337d6352'));

        self::assertSame(2, $calls);
        self::assertFalse($other->isDirect());
    }
}
