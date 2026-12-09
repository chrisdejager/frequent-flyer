<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Source;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\FlightSourceUnavailable;
use App\Domain\Flight\Route;
use App\Domain\Flight\RoutePattern;
use App\Domain\Flight\TravelDate;
use App\Infrastructure\Source\IgnavFlightSource;
use App\Tests\Support\JsonBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class IgnavFlightSourceTest extends TestCase
{
    // ---------------------------------------------------------------- helpers

    /**
     * @param array<mixed>                                          $payload
     * @param (\Closure(string, string, array<mixed>): void)|null $inspect
     */
    private function sourceReturning(array $payload, ?\Closure $inspect = null): IgnavFlightSource
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($payload, $inspect): MockResponse {
            if (null !== $inspect) {
                $inspect($method, $url, $options);
            }

            return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR));
        });

        return new IgnavFlightSource($client, 'test-key');
    }

    /**
     * The real response from ignav, as measured on 17 Sep 2026 for AMS→HEL.
     * This is the anchor point of this test suite: not invented form.
     *
     * @return array<mixed>
     */
    private function realPayload(): array
    {
        $payload = json_decode(
            (string) file_get_contents(__DIR__.'/fixtures/ignav-ams-hel.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($payload);

        return $payload;
    }

    /**
     * One valid offer (Finnair AMS→HEL), with targeted overrides; its one
     * segment is leg().
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<mixed>
     */
    private function offer(array $overrides = []): array
    {
        return array_replace_recursive(self::offerWithSegments([self::leg()]), $overrides);
    }

    /**
     * The valid offer of offer(), with its outbound segments replaced whole
     * (any value, so a broken one can be tested too).
     *
     * @return array<string, mixed>
     */
    private static function offerWithSegments(mixed $segments): array
    {
        return [
            'price' => ['amount' => 266, 'currency' => 'EUR', 'status' => 'verified'],
            'cabin_class' => 'economy',
            'requires_self_transfer' => false,
            'ignav_id' => 'test',
            'outbound' => [
                'carrier' => 'Finnair',
                'duration_minutes' => 140,
                'segments' => $segments,
            ],
        ];
    }

    /**
     * The one segment of offer(): Finnair AY1302 AMS→HEL, with targeted overrides.
     *
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function leg(array $overrides = []): array
    {
        return array_replace([
            'marketing_carrier_code' => 'AY',
            'flight_number' => '1302',
            'operating_carrier_name' => 'Finnair',
            'departure_airport' => 'AMS',
            'departure_time_utc' => '2026-10-17T09:55:00Z',
            'arrival_airport' => 'HEL',
            'arrival_time_utc' => '2026-10-17T12:15:00Z',
            'duration_minutes' => 140,
            'aircraft' => 'Airbus A350',
        ], $overrides);
    }

    /**
     * One offer with two legs, so carrier choice over mixed legs is testable.
     *
     * @return array<string, mixed>
     */
    private function twoLegOffer(string $firstCode, string $secondCode): array
    {
        return [
            'price' => ['amount' => 442, 'currency' => 'EUR', 'status' => 'verified'],
            'requires_self_transfer' => false,
            'outbound' => [
                'segments' => [
                    [
                        'marketing_carrier_code' => $firstCode,
                        'flight_number' => '548',
                        'departure_airport' => 'AMS',
                        'departure_time_utc' => '2026-10-17T12:55:00Z',
                        'arrival_airport' => 'CPH',
                        'arrival_time_utc' => '2026-10-17T14:20:00Z',
                    ],
                    [
                        'marketing_carrier_code' => $secondCode,
                        'flight_number' => '1716',
                        'departure_airport' => 'CPH',
                        'departure_time_utc' => '2026-10-17T15:50:00Z',
                        'arrival_airport' => 'HEL',
                        'arrival_time_utc' => '2026-10-17T17:25:00Z',
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<mixed> $offer
     *
     * @return \App\Domain\Flight\Itinerary[] as the FlightPriceSource port gives them
     */
    private function searchWith(array $offer): array
    {
        return $this->sourceReturning(['itineraries' => [$offer]])
            ->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-17'));
    }

    /**
     * @return \App\Domain\Flight\Itinerary[] as the FlightPriceSource port gives them
     */
    private function searchRealPayload(): array
    {
        return $this->sourceReturning($this->realPayload())
            ->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-17'));
    }

    // ------------------------------------------------- map the real response

    public function test_maps_the_real_response_to_allowed_carriers_only(): void
    {
        $itineraries = $this->searchRealPayload();

        // Eight itineraries in, two out: Air Baltic (BT) and Turkish (TK) fall away
        // on carrier — and those are exactly the two with a connection via RIX/IST.
        self::assertCount(6, $itineraries);

        self::assertSame(
            [Carrier::Finnair, Carrier::Finnair, Carrier::Klm, Carrier::Klm, Carrier::Klm, Carrier::Sas],
            array_map(static fn ($i) => $i->carrier, $itineraries),
        );
    }

    public function test_price_amount_is_whole_euros_not_cents(): void
    {
        $itineraries = $this->searchRealPayload();

        // Finnair in the fixture is at amount 266 with currency EUR.
        // 266 euros is 26600 cents. A factor-100 error makes this 266 or 2660000.
        self::assertSame(26600, $itineraries[0]->basePrice->cents);
    }

    public function test_flight_number_gets_the_carrier_code_as_prefix(): void
    {
        $itineraries = $this->searchRealPayload();

        // ignav delivers flight_number "1302" without airline code.
        self::assertSame('AY1302', $itineraries[0]->segments[0]->flightNumber);
    }

    public function test_each_leg_gets_its_own_carrier_code_as_prefix(): void
    {
        // Not the itinerary's carrier (KLM here, by baggage priority): the
        // second leg is an SAS flight and must say so.
        $itineraries = $this->searchWith($this->twoLegOffer('KL', 'SK'));

        self::assertCount(1, $itineraries);
        self::assertSame('KL548', $itineraries[0]->segments[0]->flightNumber);
        self::assertSame('SK1716', $itineraries[0]->segments[1]->flightNumber);
    }

    public function test_times_are_read_from_the_utc_fields(): void
    {
        $itineraries = $this->searchRealPayload();

        // departure_time_local is 11:55 Amsterdam, departure_time_utc is 09:55Z.
        // If we accidentally read the local field, 11:55 shows here.
        self::assertSame('2026-10-17T09:55:00+00:00', $itineraries[0]->segments[0]->departAt->format('c'));
        self::assertSame('2026-10-17T12:15:00+00:00', $itineraries[0]->segments[0]->arriveAt->format('c'));
    }

    public function test_it_carries_the_ignav_id_as_booking_ref(): void
    {
        $itineraries = $this->searchRealPayload();

        // The first allowed option in the fixture is Finnair (BT before it falls away);
        // a shifted index gives the id of Air Baltic or the second Finnair here.
        self::assertSame('0ea5aa41342f00000056346ef96d746d', $itineraries[0]->bookingRef);
        self::assertSame('f60792e7dede000000cac361c3234ba8', $itineraries[2]->bookingRef);
    }

    public function test_a_missing_ignav_id_gives_a_null_booking_ref(): void
    {
        $offer = $this->offer();
        unset($offer['ignav_id']);

        $itineraries = $this->searchWith($offer);

        self::assertCount(1, $itineraries);
        self::assertNull($itineraries[0]->bookingRef);
    }

    public function test_a_non_string_ignav_id_gives_a_null_booking_ref(): void
    {
        $itineraries = $this->searchWith($this->offer(['ignav_id' => ['x']]));

        self::assertCount(1, $itineraries);
        self::assertNull($itineraries[0]->bookingRef);
    }

    public function test_an_empty_ignav_id_gives_a_null_booking_ref(): void
    {
        $itineraries = $this->searchWith($this->offer(['ignav_id' => '']));

        self::assertCount(1, $itineraries);
        self::assertNull($itineraries[0]->bookingRef);
    }

    public function test_a_helsinki_endpoint_gets_the_helsinki_pattern(): void
    {
        $itineraries = $this->searchRealPayload();

        // Helsinki is the endpoint of this ticket.
        self::assertSame(RoutePattern::Helsinki, $itineraries[0]->pattern);
    }

    public function test_a_ticket_with_no_helsinki_endpoint_gets_the_through_ticket_pattern(): void
    {
        $found = $this->sourceReturning(['itineraries' => [$this->tkuOffer()]])
            ->search([new Route(Airport::Ams, Airport::Tku)], TravelDate::fromString('2026-10-17'));

        self::assertCount(1, $found);
        self::assertSame(RoutePattern::ThroughTicket, $found[0]->pattern);
    }

    public function test_request_carries_the_api_key_and_the_search_parameters(): void
    {
        $seenMethod = $seenUrl = null;
        $seenOptions = [];
        $source = $this->sourceReturning(
            ['itineraries' => []],
            function (string $method, string $url, array $options) use (&$seenMethod, &$seenUrl, &$seenOptions): void {
                [$seenMethod, $seenUrl, $seenOptions] = [$method, $url, $options];
            },
        );

        $source->search([new Route(Airport::Ams, Airport::Tku)], TravelDate::fromString('2026-10-17'));

        self::assertSame('POST', $seenMethod);
        self::assertSame('https://ignav.com/api/fares/one-way', $seenUrl);

        // Symfony normalizes headers; flatten so form doesn't matter.
        $headers = $seenOptions['headers'] ?? null;
        self::assertIsArray($headers);
        $flatHeaders = [];
        array_walk_recursive(
            $headers,
            static function ($value) use (&$flatHeaders): void { $flatHeaders[] = $value; },
        );
        self::assertContains('X-Api-Key: test-key', $flatHeaders);

        $sentBody = $seenOptions['body'] ?? null;
        self::assertIsString($sentBody);
        $body = json_decode($sentBody, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(
            ['origin' => 'AMS', 'destination' => 'TKU', 'departure_date' => '2026-10-17', 'market' => 'NL'],
            $body,
        );
    }

    public function test_the_travel_date_is_sent_as_departure_date(): void
    {
        $sentBodies = [];
        $source = $this->sourceReturning(
            ['itineraries' => []],
            function (string $method, string $url, array $options) use (&$sentBodies): void {
                $sentBodies[] = $options['body'] ?? null;
            },
        );

        $source->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2028-02-29'));

        self::assertCount(1, $sentBodies);
        self::assertIsString($sentBodies[0]);
        self::assertSame('2028-02-29', JsonBody::of($sentBodies[0])->get('departure_date'));
    }

    // -------------------------------------------------------- several routes

    public function test_all_routes_are_requested_before_the_first_answer_is_read(): void
    {
        // Measured 20 Oct 2026: one ignav call takes ~1.6 s. If the adapter waits
        // for the HEL answer before sending the TKU request, the two add up.
        $requested = 0;
        $requestedWhenFirstRead = null;

        $client = new MockHttpClient(function () use (&$requested, &$requestedWhenFirstRead): MockResponse {
            ++$requested;

            return new MockResponse((static function () use (&$requested, &$requestedWhenFirstRead): \Generator {
                $requestedWhenFirstRead ??= $requested;
                yield '{"itineraries":[]}';
            })());
        });

        (new IgnavFlightSource($client, 'test-key'))->search(
            [new Route(Airport::Ams, Airport::Hel), new Route(Airport::Ams, Airport::Tku)],
            TravelDate::fromString('2026-10-17'),
        );

        self::assertSame(2, $requestedWhenFirstRead, 'both requests must be out before either answer is read');
    }

    public function test_results_of_all_routes_are_combined(): void
    {
        $client = new MockHttpClient($this->answerPerDestination([
            'HEL' => new MockResponse(json_encode(['itineraries' => [$this->offer()]], JSON_THROW_ON_ERROR)),
            'TKU' => new MockResponse(json_encode(['itineraries' => [$this->tkuOffer()]], JSON_THROW_ON_ERROR)),
        ]));

        $found = (new IgnavFlightSource($client, 'test-key'))->search(
            [new Route(Airport::Ams, Airport::Hel), new Route(Airport::Ams, Airport::Tku)],
            TravelDate::fromString('2026-10-17'),
        );

        self::assertSame(
            [Airport::Hel, Airport::Tku],
            array_map(static fn ($i) => $i->destination(), $found),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function missingKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace only' => [" \n"];
    }

    /**
     * Without a key every request is a guaranteed 401, which used to end up as
     * an empty list: "no flights" instead of "not configured".
     */
    #[DataProvider('missingKeys')]
    public function test_a_missing_api_key_fails_loudly_without_calling_ignav(string $key): void
    {
        $calls = 0;
        $client = new MockHttpClient(function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse('{"itineraries": []}');
        });

        try {
            (new IgnavFlightSource($client, $key))->search(
                [new Route(Airport::Ams, Airport::Hel)],
                TravelDate::fromString('2026-10-17'),
            );
            self::fail('Expected FlightSourceUnavailable.');
        } catch (FlightSourceUnavailable $e) {
            self::assertStringContainsString('IGNAV_API_KEY', $e->getMessage());
        }

        self::assertSame(0, $calls);
    }

    /**
     * A wrong or expired key: ignav answers 401 (measured 27 Oct 2026 with a
     * dummy key). That is our configuration, not "no flights".
     */
    public function test_a_rejected_api_key_fails_loudly(): void
    {
        $client = new MockHttpClient($this->answerPerDestination([
            'HEL' => new MockResponse('{"detail": "Invalid API key"}', ['http_code' => 401]),
            'TKU' => new MockResponse('{"detail": "Invalid API key"}', ['http_code' => 401]),
        ]));

        $this->expectException(FlightSourceUnavailable::class);
        $this->expectExceptionMessage('ignav rejected IGNAV_API_KEY');

        (new IgnavFlightSource($client, 'wrong-key'))->search(
            [new Route(Airport::Ams, Airport::Hel), new Route(Airport::Ams, Airport::Tku)],
            TravelDate::fromString('2026-10-17'),
        );
    }

    public function test_a_failing_route_does_not_drop_the_other(): void
    {
        $client = new MockHttpClient($this->answerPerDestination([
            'HEL' => new MockResponse('', ['http_code' => 429]),
            'TKU' => new MockResponse(json_encode(['itineraries' => [$this->tkuOffer()]], JSON_THROW_ON_ERROR)),
        ]));

        $found = (new IgnavFlightSource($client, 'test-key'))->search(
            [new Route(Airport::Ams, Airport::Hel), new Route(Airport::Ams, Airport::Tku)],
            TravelDate::fromString('2026-10-17'),
        );

        self::assertCount(1, $found);
        self::assertSame(Airport::Tku, $found[0]->destination());
    }

    /**
     * @param array<string, MockResponse> $byDestination
     */
    private function answerPerDestination(array $byDestination): \Closure
    {
        return static function (string $method, string $url, array $options) use ($byDestination): MockResponse {
            $body = $options['body'] ?? null;
            self::assertIsString($body);
            $destination = JsonBody::of($body)->get('destination');
            self::assertIsString($destination);

            return $byDestination[$destination];
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function tkuOffer(): array
    {
        return self::offerWithSegments([self::leg(['arrival_airport' => 'TKU'])]);
    }

    // ------------------------------------------------------------ observed_at

    public function test_observed_at_is_carried_onto_every_itinerary(): void
    {
        $found = $this->sourceReturning([
            'observed_at' => '2026-10-20T19:05:53.833840Z',
            'itineraries' => [$this->offer(), $this->offer()],
        ])->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-17'));

        self::assertCount(2, $found);
        foreach ($found as $itinerary) {
            self::assertSame('2026-10-20T19:05:53+00:00', $itinerary->observedAt?->format(\DATE_ATOM));
        }
    }

    public function test_missing_or_unreadable_observed_at_is_null_not_now(): void
    {
        // new \DateTimeImmutable('') would silently mean "now" — exactly the
        // false freshness this field exists to expose.
        foreach ([null, '', 'yesterday', '2026-10-20 19:05', 12345] as $raw) {
            $found = $this->sourceReturning(['observed_at' => $raw, 'itineraries' => [$this->offer()]])
                ->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-17'));

            self::assertCount(1, $found, var_export($raw, true));
            self::assertNull($found[0]->observedAt, var_export($raw, true));
        }
    }

    // ------------------------------------------------------------ rejection rules

    public function test_self_transfer_offer_is_rejected(): void
    {
        self::assertCount(0, $this->searchWith($this->offer(['requires_self_transfer' => true])));
    }

    public function test_an_offer_without_the_self_transfer_flag_is_kept(): void
    {
        $offer = $this->offer();
        unset($offer['requires_self_transfer']);

        self::assertCount(1, $this->searchWith($offer));
    }

    public function test_non_euro_currency_is_rejected(): void
    {
        self::assertCount(0, $this->searchWith($this->offer(['price' => ['currency' => 'USD']])));
    }

    public function test_zero_price_is_rejected(): void
    {
        self::assertCount(0, $this->searchWith($this->offer(['price' => ['amount' => 0]])));
    }

    /**
     * @return iterable<string, array{float|int|string}>
     */
    public static function negativeAmounts(): iterable
    {
        yield 'small' => [-20];
        // Beyond the int range in cents: an (int) cast wraps these to a large
        // positive number of cents (measured: -1e17 gave 8446744073709551616).
        yield 'huge' => [-1e17];
        yield 'huge, as a string' => ['-9e18'];
    }

    #[DataProvider('negativeAmounts')]
    public function test_negative_price_is_rejected(float|int|string $amount): void
    {
        self::assertCount(0, $this->searchWith($this->offer(['price' => ['amount' => $amount]])));
    }

    public function test_non_numeric_price_is_rejected(): void
    {
        // Dutch locale notation must not silently be read as a number.
        self::assertCount(0, $this->searchWith($this->offer(['price' => ['amount' => '1.234,00']])));
    }

    public function test_absurd_price_is_rejected(): void
    {
        self::assertCount(0, $this->searchWith($this->offer(['price' => ['amount' => 5_000_000]])));
    }

    public function test_a_price_at_the_limit_is_kept(): void
    {
        $itineraries = $this->searchWith($this->offer(['price' => ['amount' => 1_000_000]]));

        self::assertCount(1, $itineraries);
        self::assertSame(100_000_000, $itineraries[0]->basePrice->cents);
    }

    public function test_a_numeric_string_amount_is_read_as_euros(): void
    {
        $itineraries = $this->searchWith($this->offer(['price' => ['amount' => '266.50']]));

        self::assertCount(1, $itineraries);
        self::assertSame(26650, $itineraries[0]->basePrice->cents);
    }

    /**
     * @return iterable<string, array{float, int}>
     */
    public static function fractionalCents(): iterable
    {
        yield 'below half a cent rounds down' => [248.994, 24899];
        yield 'above half a cent rounds up' => [248.996, 24900];
    }

    #[DataProvider('fractionalCents')]
    public function test_an_amount_is_rounded_to_the_nearest_cent(float $euros, int $cents): void
    {
        $itineraries = $this->searchWith($this->offer(['price' => ['amount' => $euros]]));

        self::assertCount(1, $itineraries);
        self::assertSame($cents, $itineraries[0]->basePrice->cents);
    }

    public function test_missing_price_object_is_rejected(): void
    {
        $offer = $this->offer();
        $offer['price'] = 'oops';

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_unknown_carrier_is_rejected(): void
    {
        // Air Baltic was in the first real response.
        $offer = self::offerWithSegments([self::leg(['marketing_carrier_code' => 'BT'])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_unknown_airport_is_rejected(): void
    {
        // RIX was in the first real response as a connection.
        $offer = self::offerWithSegments([self::leg(['arrival_airport' => 'RIX'])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_unknown_departure_airport_is_rejected(): void
    {
        $offer = self::offerWithSegments([self::leg(['departure_airport' => 'RIX'])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_offer_that_does_not_serve_the_requested_route_is_rejected(): void
    {
        // Requested AMS→HEL, delivered AMS→ARN. This was Critical C1: a flight to
        // Stockholm was presented as the cheapest trip to Turku.
        $offer = self::offerWithSegments([self::leg(['arrival_airport' => 'ARN'])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_offer_with_more_than_two_segments_is_rejected(): void
    {
        $offer = self::offerWithSegments([self::leg(), self::leg(), self::leg()]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_empty_segment_list_is_rejected(): void
    {
        $offer = self::offerWithSegments([]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_non_array_segments_does_not_crash(): void
    {
        $offer = self::offerWithSegments('oops');

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_non_array_leg_does_not_crash(): void
    {
        $offer = self::offerWithSegments(['oops']);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_empty_departure_time_is_rejected(): void
    {
        // new \DateTimeImmutable('') returns "now" instead of throwing.
        $offer = self::offerWithSegments([self::leg(['departure_time_utc' => ''])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_empty_arrival_time_is_rejected(): void
    {
        // Read as "now", '' would be after this departure and give a valid segment.
        $offer = self::offerWithSegments([self::leg(['arrival_time_utc' => ''])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_a_non_string_time_is_rejected(): void
    {
        $offer = self::offerWithSegments([self::leg(['arrival_time_utc' => 1_792_243_200])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_unparseable_departure_time_is_rejected(): void
    {
        $offer = self::offerWithSegments([self::leg(['departure_time_utc' => 'N/A'])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_arrival_before_departure_is_rejected(): void
    {
        $offer = self::offerWithSegments([self::leg(['arrival_time_utc' => '2026-10-17T08:00:00Z'])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_array_flight_number_is_rejected_instead_of_becoming_the_string_Array(): void
    {
        // Minor M2 from the old adapter: a cast made "Array" silently here.
        $offer = self::offerWithSegments([self::leg(['flight_number' => ['1302']])]);

        self::assertCount(0, $this->searchWith($offer));
    }

    public function test_an_integer_flight_number_is_read(): void
    {
        $offer = self::offerWithSegments([self::leg(['flight_number' => 1302])]);

        $itineraries = $this->searchWith($offer);

        self::assertCount(1, $itineraries);
        self::assertSame('AY1302', $itineraries[0]->segments[0]->flightNumber);
    }

    public function test_spaces_in_the_flight_number_are_removed(): void
    {
        // "AY 1302" and "AY1302" are the same flight; the domain gets one form.
        $offer = self::offerWithSegments([self::leg(['flight_number' => ' 1 302 '])]);

        $itineraries = $this->searchWith($offer);

        self::assertCount(1, $itineraries);
        self::assertSame('AY1302', $itineraries[0]->segments[0]->flightNumber);
    }

    // ------------------------------------------- airline with mixed legs

    public function test_mixed_legs_pick_klm_when_it_is_on_the_first_leg(): void
    {
        // The mirror that was missing before: without this test, the mutation
        // "take the last leg" remains green.
        $itineraries = $this->searchWith($this->twoLegOffer('KL', 'SK'));

        self::assertCount(1, $itineraries);
        self::assertSame(Carrier::Klm, $itineraries[0]->carrier);
    }

    public function test_mixed_legs_pick_klm_when_it_is_on_the_last_leg(): void
    {
        $itineraries = $this->searchWith($this->twoLegOffer('SK', 'KL'));

        self::assertCount(1, $itineraries);
        self::assertSame(Carrier::Klm, $itineraries[0]->carrier);
    }

    public function test_mixed_legs_pick_finnair_over_sas(): void
    {
        $itineraries = $this->searchWith($this->twoLegOffer('SK', 'AY'));

        self::assertCount(1, $itineraries);
        self::assertSame(Carrier::Finnair, $itineraries[0]->carrier);
    }

    public function test_one_unknown_carrier_on_either_leg_rejects_the_whole_offer(): void
    {
        self::assertCount(0, $this->searchWith($this->twoLegOffer('BT', 'AY')));
        self::assertCount(0, $this->searchWith($this->twoLegOffer('AY', 'BT')));
    }

    // ---------------------------------------------- transport and reshaping

    public function test_http_error_yields_no_results_and_does_not_throw(): void
    {
        $client = new MockHttpClient(new MockResponse('', ['http_code' => 429]));
        $source = new IgnavFlightSource($client, 'test-key');

        self::assertSame([], $source->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-17')));
    }

    public function test_an_http_error_is_logged_with_route_and_reason(): void
    {
        $logger = new CollectingLogger();

        self::assertSame([], $this->searchAnswered(new MockResponse('', ['http_code' => 429]), $logger));
        self::assertSame(
            ['ignav HTTP error fetching flights (AMS→HEL, 2026-10-17): HTTP 429 returned for "https://ignav.com/api/fares/one-way".'],
            $logger->warnings,
        );
    }

    public function test_a_transport_error_yields_no_results_and_is_logged(): void
    {
        $logger = new CollectingLogger();

        self::assertSame([], $this->searchAnswered(new MockResponse('', ['error' => 'host unreachable']), $logger));
        self::assertSame(
            ['ignav HTTP error fetching flights (AMS→HEL, 2026-10-17): host unreachable'],
            $logger->warnings,
        );
    }

    public function test_html_body_yields_no_results_and_does_not_throw(): void
    {
        $client = new MockHttpClient(new MockResponse('<html>rate limited</html>'));
        $source = new IgnavFlightSource($client, 'test-key');

        self::assertSame([], $source->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-17')));
    }

    public function test_unreadable_json_is_logged_with_route_and_reason(): void
    {
        $logger = new CollectingLogger();

        self::assertSame([], $this->searchAnswered(new MockResponse('<html>rate limited</html>'), $logger));
        self::assertSame(
            ['ignav returned unreadable JSON for flights (AMS→HEL, 2026-10-17): Syntax error'],
            $logger->warnings,
        );
    }

    public function test_missing_itineraries_key_is_logged_as_a_shape_change(): void
    {
        $logger = new CollectingLogger();

        self::assertSame([], $this->searchAnswered(new MockResponse('{"error":"quota exceeded"}'), $logger));
        self::assertSame(
            ['No itineraries collection in payload for route AMS→HEL (2026-10-17).'],
            $logger->warnings,
        );
    }

    public function test_a_json_body_that_is_no_object_yields_no_results(): void
    {
        // Without a logger too: the shape change is then not logged, not a crash.
        self::assertSame([], $this->searchAnswered(new MockResponse('"quota exceeded"')));

        $logger = new CollectingLogger();
        $this->searchAnswered(new MockResponse('"quota exceeded"'), $logger);
        self::assertSame(
            ['No itineraries collection in payload for route AMS→HEL (2026-10-17).'],
            $logger->warnings,
        );
    }

    public function test_empty_itineraries_list_is_not_logged_as_an_error(): void
    {
        // No flights on this date is a legitimate answer, not a shape change.
        $logger = new CollectingLogger();

        self::assertSame([], $this->searchAnswered(new MockResponse('{"itineraries":[]}'), $logger));
        self::assertSame([], $logger->warnings);
    }

    public function test_skipped_offers_are_logged(): void
    {
        $logger = new CollectingLogger();
        $unknownCarrier = self::offerWithSegments([self::leg(['marketing_carrier_code' => 'BT'])]);

        $found = $this->searchAnswered(
            new MockResponse(json_encode(['itineraries' => [$this->offer(), $unknownCarrier, 'not an offer']], JSON_THROW_ON_ERROR)),
            $logger,
        );

        self::assertCount(1, $found);
        self::assertSame(['2 offer(s) skipped for route AMS→HEL (2026-10-17).'], $logger->warnings);
    }

    /**
     * @return \App\Domain\Flight\Itinerary[] as the FlightPriceSource port gives them
     */
    private function searchAnswered(MockResponse $response, ?CollectingLogger $logger = null): array
    {
        return (new IgnavFlightSource(new MockHttpClient($response), 'test-key', $logger))
            ->search([new Route(Airport::Ams, Airport::Hel)], TravelDate::fromString('2026-10-17'));
    }
}

/**
 * Records warnings as a PSR-3 logger would show them: the placeholders
 * replaced by their context values, so a test sees a missing context value.
 */
final class CollectingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $warnings = [];

    public function log($level, \Stringable|string $message, array $context = []): void
    {
        if (LogLevel::WARNING !== $level) {
            return;
        }

        $replacements = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value)) {
                $replacements['{'.$key.'}'] = (string) $value;
            }
        }

        $this->warnings[] = strtr((string) $message, $replacements);
    }
}
