<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Domain\Booking\BookingRef;
use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;
use App\Domain\Flight\TravelDate;
use App\Domain\Port\FlightPriceSource;
use App\Tests\Double\InMemoryFlightPriceSource;
use App\Tests\Support\JsonBody;
use App\Tests\Support\RouteExamples;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SearchControllerTest extends WebTestCase
{
    public function test_it_returns_priced_options_as_json(): void
    {
        $client = static::createClient();

        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [self::aFinnairFlight()]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search());

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/json');

        $body = JsonBody::of($client->getResponse()->getContent());

        self::assertSame('default', $body->get('traveller.id'));
        self::assertSame(1, $body->count('options'));
        self::assertSame('AY', $body->get('options.0.carrier'));
        self::assertSame(['AY842'], $body->get('options.0.flightNumbers'));
        self::assertSame(
            ['basePrice' => 13400, 'total' => 13400, 'totalFormatted' => '€ 134,00'],
            $body->get('options.0.cost'),
            'the cost carries the flight price only: no transfer fields',
        );
    }

    public function test_response_includes_origin_and_destination_so_the_frontend_can_localise_times(): void
    {
        // The times in the response are UTC instants; without origin and
        // destination airport the frontend cannot show them in the correct local
        // time zone (AMS != HEL != TKU time).
        $client = static::createClient();

        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [self::aFinnairFlight()]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search());

        $body = JsonBody::of($client->getResponse()->getContent());

        self::assertSame('AMS', $body->get('options.0.origin'));
        self::assertSame('HEL', $body->get('options.0.destination'));
    }

    public function test_a_missing_date_is_a_bad_request(): void
    {
        $client = static::createClient();

        $client->request('GET', RouteExamples::search(['date' => null]));

        self::assertResponseStatusCodeSame(400);
    }

    public function test_an_unparseable_date_is_a_bad_request(): void
    {
        $client = static::createClient();

        $client->request('GET', RouteExamples::search(['date' => 'gisteren']));

        self::assertResponseStatusCodeSame(400);
        self::assertSame(
            'Provide a valid date as YYYY-MM-DD.',
            JsonBody::of($client->getResponse()->getContent())->get('error'),
        );
    }

    public function test_a_date_that_does_not_exist_is_a_bad_request_and_costs_no_call(): void
    {
        // Through the real wiring with a key set: without the check the real
        // adapter would ask ignav for 3 March (PHP rolls 31 February over).
        $originalKey = $_ENV['IGNAV_API_KEY'] ?? null;
        $_ENV['IGNAV_API_KEY'] = 'test-key';
        $_SERVER['IGNAV_API_KEY'] = 'test-key';

        try {
            $client = static::createClient();

            $calls = 0;
            static::getContainer()->set('http_client', new MockHttpClient(function () use (&$calls): MockResponse {
                ++$calls;

                return new MockResponse('{"itineraries": []}');
            }));

            $client->request('GET', RouteExamples::search(['date' => '2026-02-31']));

            self::assertResponseStatusCodeSame(400);
            self::assertSame(
                'That date does not exist. Pick a date as YYYY-MM-DD.',
                JsonBody::of($client->getResponse()->getContent())->get('error'),
            );
            self::assertSame(0, $calls, 'a date that does not exist must not spend an ignav call');
        } finally {
            $_ENV['IGNAV_API_KEY'] = $originalKey ?? '';
            $_SERVER['IGNAV_API_KEY'] = $originalKey ?? '';
        }
    }

    public function test_an_unknown_direction_is_a_bad_request(): void
    {
        $client = static::createClient();

        $client->request('GET', RouteExamples::search(['direction' => 'nl-de']));

        self::assertResponseStatusCodeSame(400);
    }

    public function test_a_direction_of_the_demo_route_is_a_bad_request(): void
    {
        $client = static::createClient();

        $client->request('GET', RouteExamples::search(['direction' => 'nl-fi']));

        self::assertResponseStatusCodeSame(400);
        self::assertSame(
            'Direction must be "ab" or "ba".',
            JsonBody::of($client->getResponse()->getContent())->get('error'),
        );
    }

    public function test_a_search_without_a_route_is_a_bad_request_and_costs_no_call(): void
    {
        $body = self::refusedWithoutCalls(RouteExamples::search(['route' => null]));

        self::assertSame('Provide a route.', $body->get('error'));
    }

    public function test_an_unreadable_route_is_a_bad_request_with_its_reason_and_costs_no_call(): void
    {
        $route = '{"v":1,"from":["AMS"],"to":["XXX"],"conditions":{},"exceptions":[]}';

        $body = self::refusedWithoutCalls(RouteExamples::search(['route' => $route]));

        self::assertSame('Unknown airport "XXX".', $body->get('error'));
        self::assertIsString($body->get('requestId'));
    }

    public function test_the_source_is_asked_for_the_airport_pairs_of_the_route_sent(): void
    {
        // Seam test: the route travels from the query through the parser to the
        // handler; the backend has no airport pairs of its own.
        $client = static::createClient();
        $flights = new InMemoryFlightPriceSource();
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search([
            'direction' => 'ba',
            'route' => RouteExamples::named('three origin airports'),
        ]));

        self::assertResponseIsSuccessful();
        self::assertSame([
            [Airport::Hel, Airport::Ams, '2026-10-29'], [Airport::Hel, Airport::Cph, '2026-10-29'], [Airport::Hel, Airport::Arn, '2026-10-29'],
            [Airport::Tku, Airport::Ams, '2026-10-29'], [Airport::Tku, Airport::Cph, '2026-10-29'], [Airport::Tku, Airport::Arn, '2026-10-29'],
        ], $flights->calls);
    }

    public function test_the_default_route_shows_helsinki_direct_only_and_turku_with_one_connection(): void
    {
        // Today's demo behaviour, now asked for through the default route.
        $client = static::createClient();
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [
            self::sasVia(Airport::Hel, 90),
            self::aFinnairFlight(),
        ]);
        $flights->give(Airport::Ams, Airport::Tku, [
            new Itinerary([
                new Segment(Airport::Ams, Airport::Hel, new \DateTimeImmutable('2026-10-29 09:00'), new \DateTimeImmutable('2026-10-29 12:00'), 'AY1', Carrier::Finnair),
                new Segment(Airport::Hel, Airport::Tku, new \DateTimeImmutable('2026-10-29 12:45'), new \DateTimeImmutable('2026-10-29 13:20'), 'AY2', Carrier::Finnair),
            ], Money::fromEuros(80)),
            self::sasVia(Airport::Tku, 140),
        ]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search());

        self::assertResponseIsSuccessful();
        $body = JsonBody::of($client->getResponse()->getContent());
        self::assertSame(2, $body->count('options'), 'HEL with a connection and TKU via HEL are not shown');
        self::assertSame(['HEL', 0], [$body->get('options.0.destination'), $body->get('options.0.stops')]);
        self::assertSame(['TKU', 1], [$body->get('options.1.destination'), $body->get('options.1.stops')]);
    }

    public function test_an_option_has_no_pattern(): void
    {
        // The demo route's two shapes are gone (Gate 2, decision 8).
        $client = static::createClient();
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [self::aFinnairFlight()]);
        $flights->give(Airport::Ams, Airport::Tku, [self::sasVia(Airport::Tku, 140)]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search());

        $body = JsonBody::of($client->getResponse()->getContent());
        self::assertSame(2, $body->count('options'));
        foreach ([0, 1] as $i) {
            $option = $body->get("options.$i");
            self::assertIsArray($option);
            self::assertArrayNotHasKey('pattern', $option);
        }
    }

    public function test_a_hand_written_route_gives_options_by_its_own_conditions(): void
    {
        // Seam test: the conditions travel from the query through the parser to
        // the rules. KLM only, direct only, arriving in Helsinki by 17:00; for
        // CPH⇄HEL an exception allows SAS too.
        $route = '{"v":1,"from":["AMS","CPH"],"to":["HEL"],'
            .'"conditions":{"airlines":["KL"],"maxStops":0,"maxConnectionMinutes":60,"connectVia":[],'
            .'"ab":{"leaveFrom":null,"arriveBy":"17:00"},"ba":{"leaveFrom":null,"arriveBy":null}},'
            .'"exceptions":[{"pair":["CPH","HEL"],"conditions":{"airlines":["KL","SK"]}}]}';
        $client = static::createClient();
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [
            self::direct(Airport::Ams, 'KL1', '12:00', '14:45'),  // 16:45 in Helsinki: shown
            self::direct(Airport::Ams, 'KL2', '12:30', '15:15'),  // 17:15 in Helsinki: too late
            self::direct(Airport::Ams, 'AY1', '10:00', '12:45'),  // Finnair
            self::sasVia(Airport::Hel, 90),                       // a connection
        ]);
        $flights->give(Airport::Cph, Airport::Hel, [
            self::direct(Airport::Cph, 'SK3', '11:00', '13:00'),  // SAS, allowed for CPH⇄HEL
        ]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search(['route' => $route]));

        self::assertResponseIsSuccessful();
        $body = JsonBody::of($client->getResponse()->getContent());
        self::assertSame(2, $body->count('options'));
        self::assertSame(['KL1'], $body->get('options.0.flightNumbers'));
        self::assertSame(['SK3'], $body->get('options.1.flightNumbers'));
    }

    public function test_b_to_a_uses_the_return_time_window(): void
    {
        // Seam test: the direction travels from the query to the rules. The
        // default route's AMS⇄HEL exception leaves Helsinki from 12:00 on
        // B → A; on 29 October (winter time) 09:30 UTC is 11:30 there,
        // 10:30 UTC is 12:30. A → B has no "leave from", so with ab both pass.
        $client = static::createClient();
        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Hel, Airport::Ams, [
            new Itinerary([new Segment(Airport::Hel, Airport::Ams, new \DateTimeImmutable('2026-10-29T09:30:00Z'), new \DateTimeImmutable('2026-10-29T12:15:00Z'), 'AY1', Carrier::Finnair)], Money::fromEuros(90)),
            new Itinerary([new Segment(Airport::Hel, Airport::Ams, new \DateTimeImmutable('2026-10-29T10:30:00Z'), new \DateTimeImmutable('2026-10-29T13:15:00Z'), 'AY2', Carrier::Finnair)], Money::fromEuros(110)),
        ]);
        $flights->give(Airport::Tku, Airport::Ams, []);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search(['direction' => 'ba']));

        self::assertResponseIsSuccessful();
        $body = JsonBody::of($client->getResponse()->getContent());
        self::assertSame(1, $body->count('options'), 'the cheaper flight leaving Helsinki at 11:30 is not shown');
        self::assertSame(['AY2'], $body->get('options.0.flightNumbers'));
    }

    public function test_a_flight_from_ignav_landing_at_22_15_helsinki_time_is_not_shown(): void
    {
        // Seam test: ignav sends UTC (20:15 on 29 October, winter time), the
        // adapter keeps it, the rule reads it in Helsinki time: 22:15, after
        // the default route's 21:00. The demo route's rule read 20:15.
        $body = self::searchAnsweredByIgnav([
            'HEL' => [
                self::ignavOffer(98, false, self::ignavSegment('AY', '1306', 'AMS', '17:30', 'HEL', '20:15')),
                self::ignavOffer(134, false, self::ignavSegment('AY', '842', 'AMS', '13:00', 'HEL', '16:45')),
            ],
        ]);

        self::assertSame(1, $body->count('options'), 'the cheaper late flight is not shown');
        self::assertSame(['AY842'], $body->get('options.0.flightNumbers'));
    }

    public function test_an_unknown_traveller_is_a_bad_request(): void
    {
        $client = static::createClient();

        $client->request('GET', RouteExamples::search(['traveller' => 'buurman']));

        self::assertResponseStatusCodeSame(400);
    }

    public function test_a_data_source_error_is_a_server_error(): void
    {
        $client = static::createClient();

        // A FlightPriceSource that throws InvalidArgumentException,
        // as if Money or Itinerary received corrupt source data.
        $broken = new class implements FlightPriceSource {
            public function search(array $pairs, TravelDate $date): array
            {
                throw new \InvalidArgumentException('Amount must not be negative.');
            }
        };

        static::getContainer()->set(FlightPriceSource::class, $broken);

        $client->request('GET', RouteExamples::search());

        self::assertResponseStatusCodeSame(500,
            'An InvalidArgumentException from the data source should be 500, not 400.');
    }

    public function test_options_are_ranked_cheapest_first_through_the_real_wiring(): void
    {
        // Through the real Symfony wiring: an earlier sort error was invisible in
        // unit tests. The source returns the Helsinki pair first, so the
        // cheaper SAS through ticket (€140) can only lead if the handler sorts.
        $client = static::createClient();

        // Finnair to HEL: €150
        $helFlight = new Itinerary(
            [new Segment(
                Airport::Ams,
                Airport::Hel,
                new \DateTimeImmutable('2026-10-29 13:00'),
                new \DateTimeImmutable('2026-10-29 16:45'),
                'AY842',
                Carrier::Finnair,
            )],
            Money::fromEuros(150),
        );

        // SAS through ticket to TKU: €140
        $tkuFlight = new Itinerary(
            [
                new Segment(
                    Airport::Ams,
                    Airport::Arn,
                    new \DateTimeImmutable('2026-10-29 09:00'),
                    new \DateTimeImmutable('2026-10-29 11:00'),
                    'SK552',
                    Carrier::Sas,
                ),
                new Segment(
                    Airport::Arn,
                    Airport::Tku,
                    new \DateTimeImmutable('2026-10-29 12:30'),
                    new \DateTimeImmutable('2026-10-29 14:10'),
                    'SK721',
                    Carrier::Sas,
                ),
            ],
            Money::fromEuros(140),
        );

        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [$helFlight]);
        $flights->give(Airport::Ams, Airport::Tku, [$tkuFlight]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search());

        self::assertResponseIsSuccessful();

        $body = JsonBody::of($client->getResponse()->getContent());

        self::assertSame(2, $body->count('options'));
        self::assertSame('SK', $body->get('options.0.carrier'), 'SAS through ticket, €140, is the cheapest.');
        self::assertSame('AY', $body->get('options.1.carrier'), 'Finnair to HEL, €150, comes second.');
    }

    public function test_each_option_exposes_its_booking_ref(): void
    {
        $client = static::createClient();

        $withRef = new Itinerary(
            [new Segment(
                Airport::Ams,
                Airport::Hel,
                new \DateTimeImmutable('2026-10-29 13:00'),
                new \DateTimeImmutable('2026-10-29 16:45'),
                'AY842',
                Carrier::Finnair,
            )],
            Money::fromEuros(120), // cheaper, so guaranteed options[0]
            BookingRef::tryFrom('0ea5aa41342f00000056346ef96d746d') ?? self::fail('not a booking ref'),
        );

        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [$withRef, self::aFinnairFlight()]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search());

        $body = JsonBody::of($client->getResponse()->getContent());

        self::assertSame('0ea5aa41342f00000056346ef96d746d', $body->get('options.0.bookingRef'));
        // Without a ref the key is present anyway, as null: the frontend then shows no button.
        // get() fails the test on a missing key, so this also checks the key is there.
        self::assertNull($body->get('options.1.bookingRef'));
    }

    public function test_each_option_exposes_when_the_source_observed_its_price(): void
    {
        $client = static::createClient();

        $observed = new Itinerary(
            [new Segment(
                Airport::Ams,
                Airport::Hel,
                new \DateTimeImmutable('2026-10-29 13:00'),
                new \DateTimeImmutable('2026-10-29 16:45'),
                'AY842',
                Carrier::Finnair,
            )],
            Money::fromEuros(120), // cheaper, so guaranteed options[0]
            observedAt: new \DateTimeImmutable('2026-10-20T19:05:53Z'),
        );

        $flights = new InMemoryFlightPriceSource();
        $flights->give(Airport::Ams, Airport::Hel, [$observed, self::aFinnairFlight()]);
        static::getContainer()->set(FlightPriceSource::class, $flights);

        $client->request('GET', RouteExamples::search());

        $body = JsonBody::of($client->getResponse()->getContent());

        self::assertSame('2026-10-20T19:05:53+00:00', $body->get('options.0.observedAt'));
        // Unknown is null, never "now": a made-up timestamp would look fresh.
        // get() fails the test on a missing key, so this also checks the key is there.
        self::assertNull($body->get('options.1.observedAt'));
    }

    /**
     * Through the real wiring: the key comes from the environment via
     * services.yaml, so a typo in the env name or a lost argument shows up here.
     */
    public function test_a_missing_ignav_key_gives_503_with_a_clear_message(): void
    {
        $originalKey = $_ENV['IGNAV_API_KEY'] ?? null;
        $_ENV['IGNAV_API_KEY'] = '';
        $_SERVER['IGNAV_API_KEY'] = '';

        try {
            $client = static::createClient();

            // Without the guard the real adapter would send requests: they must
            // land here, never on the network.
            $calls = 0;
            static::getContainer()->set('http_client', new MockHttpClient(function () use (&$calls): MockResponse {
                ++$calls;

                return new MockResponse('', ['http_code' => 401]);
            }));

            $client->request('GET', RouteExamples::search());

            self::assertResponseStatusCodeSame(503);
            $body = JsonBody::of($client->getResponse()->getContent());
            $error = $body->get('error');
            self::assertIsString($error);
            self::assertStringContainsString('IGNAV_API_KEY', $error);
            self::assertSame(0, $calls);
        } finally {
            // Restore, don't delete: see tearDown.
            $_ENV['IGNAV_API_KEY'] = $originalKey ?? '';
            $_SERVER['IGNAV_API_KEY'] = $originalKey ?? '';
        }
    }

    public function test_a_rejected_ignav_key_gives_503_with_a_clear_message(): void
    {
        $originalKey = $_ENV['IGNAV_API_KEY'] ?? null;
        $_ENV['IGNAV_API_KEY'] = 'wrong-key';
        $_SERVER['IGNAV_API_KEY'] = 'wrong-key';

        try {
            $client = static::createClient();

            $sentKeys = [];
            static::getContainer()->set('http_client', new MockHttpClient(function (string $method, string $url, array $options) use (&$sentKeys): MockResponse {
                $sentKeys[] = self::firstHeaderLine($options, 'x-api-key');

                return new MockResponse('{"detail": "Invalid API key"}', ['http_code' => 401]);
            }));

            $client->request('GET', RouteExamples::search());

            self::assertResponseStatusCodeSame(503);
            $body = JsonBody::of($client->getResponse()->getContent());
            $error = $body->get('error');
            self::assertIsString($error);
            self::assertStringContainsString('ignav rejected IGNAV_API_KEY', $error);
            // The key from the environment is the one that was sent.
            self::assertNotEmpty($sentKeys);
            self::assertSame(['X-Api-Key: wrong-key'], array_values(array_unique($sentKeys)));
        } finally {
            $_ENV['IGNAV_API_KEY'] = $originalKey ?? '';
            $_SERVER['IGNAV_API_KEY'] = $originalKey ?? '';
        }
    }

    public function test_a_self_transfer_from_ignav_is_not_shown(): void
    {
        // Seam test: the adapter marks the self-transfer, the rules drop it.
        $body = self::searchAnsweredByIgnav([
            'HEL' => [self::ignavOffer(134, false, self::ignavSegment('AY', '842', 'AMS', '13:00', 'HEL', '16:45'))],
            'TKU' => [self::ignavOffer(
                90,
                true,
                self::ignavSegment('SK', '552', 'AMS', '09:00', 'ARN', '11:00'),
                self::ignavSegment('AY', '721', 'ARN', '12:30', 'TKU', '14:10'),
            )],
        ]);

        self::assertSame(1, $body->count('options'), 'the cheaper self-transfer to Turku is not shown');
        self::assertSame('HEL', $body->get('options.0.destination'));
    }

    public function test_an_offer_for_another_airport_pair_from_ignav_is_not_shown(): void
    {
        // Seam test: ignav answers the search for Turku with a flight to
        // Stockholm that passes every other rule; the adapter keeps it, the
        // rules drop it.
        $body = self::searchAnsweredByIgnav([
            'TKU' => [
                self::ignavOffer(
                    90,
                    false,
                    self::ignavSegment('SK', '1', 'AMS', '09:00', 'CPH', '10:30'),
                    self::ignavSegment('SK', '2', 'CPH', '11:30', 'ARN', '12:40'),
                ),
                self::ignavOffer(
                    150,
                    false,
                    self::ignavSegment('SK', '552', 'AMS', '09:00', 'ARN', '11:00'),
                    self::ignavSegment('SK', '721', 'ARN', '12:30', 'TKU', '14:10'),
                ),
            ],
        ]);

        self::assertSame(1, $body->count('options'), 'the cheaper flight to Stockholm is not shown');
        self::assertSame('TKU', $body->get('options.0.destination'));
    }

    public function test_a_mixed_klm_finnair_itinerary_is_shown_as_klm(): void
    {
        // Seam test: each segment carries its own airline from the adapter,
        // Itinerary::airline() picks KLM (owner decision 1), and the presenter
        // gives the same JSON as before. Finnair sells the first segment, so
        // "the first segment's airline" would show AY.
        $body = self::searchAnsweredByIgnav([
            'TKU' => [self::ignavOffer(
                210,
                false,
                self::ignavSegment('AY', '1302', 'AMS', '09:00', 'ARN', '11:00'),
                self::ignavSegment('KL', '1171', 'ARN', '12:30', 'TKU', '14:10'),
            )],
        ]);

        self::assertSame(
            [
                'carrier' => 'KL',
                'carrierLabel' => 'KLM',
                'origin' => 'AMS',
                'destination' => 'TKU',
                'departAt' => '2026-10-29T09:00:00+00:00',
                'arriveAt' => '2026-10-29T14:10:00+00:00',
                'stops' => 1,
                'via' => 'ARN',
                'connectionMinutes' => 90,
                'flightNumbers' => ['AY1302', 'KL1171'],
                'cost' => ['basePrice' => 21000, 'total' => 21000, 'totalFormatted' => '€ 210,00'],
                'bookingRef' => null,
                'observedAt' => null,
            ],
            $body->get('options.0'),
        );
    }

    public function test_a_ref_that_ignav_sends_in_another_format_gives_no_booking_ref(): void
    {
        // Seam test: the adapter and the Book click check the same format
        // (BookingRef), so the app never shows a Book button whose click the
        // controller would refuse. The well-formed ref still comes through.
        $body = self::searchAnsweredByIgnav([
            'HEL' => [
                [...self::ignavOffer(120, false, self::ignavSegment('AY', '842', 'AMS', '13:00', 'HEL', '16:45')),
                    'ignav_id' => '0EA5AA41342F00000056346EF96D746D'],
                [...self::ignavOffer(134, false, self::ignavSegment('AY', '1302', 'AMS', '09:55', 'HEL', '12:15')),
                    'ignav_id' => '0ea5aa41342f00000056346ef96d746d'],
            ],
        ]);

        self::assertSame(2, $body->count('options'), 'an unusable ref does not hide the option');
        self::assertNull($body->get('options.0.bookingRef'));
        self::assertSame('0ea5aa41342f00000056346ef96d746d', $body->get('options.1.bookingRef'));
    }

    /**
     * One outbound search through the real container, with the real adapter
     * and rules; ignav is a mock that answers each destination with the given
     * offers (none for a destination not listed). The key is set, so the
     * adapter asks; it is restored afterwards.
     *
     * @param array<string, list<array<string, mixed>>> $offersByDestination
     */
    private static function searchAnsweredByIgnav(array $offersByDestination): JsonBody
    {
        $originalKey = $_ENV['IGNAV_API_KEY'] ?? null;
        $_ENV['IGNAV_API_KEY'] = 'test-key';
        $_SERVER['IGNAV_API_KEY'] = 'test-key';

        try {
            $client = static::createClient();

            static::getContainer()->set('http_client', new MockHttpClient(
                static function (string $method, string $url, array $options) use ($offersByDestination): MockResponse {
                    $body = $options['body'] ?? null;
                    self::assertIsString($body);
                    $destination = JsonBody::of($body)->get('destination');
                    self::assertIsString($destination);

                    return new MockResponse(json_encode(
                        ['itineraries' => $offersByDestination[$destination] ?? []],
                        JSON_THROW_ON_ERROR,
                    ));
                },
            ));

            $client->request('GET', RouteExamples::search());

            self::assertResponseIsSuccessful();

            return JsonBody::of($client->getResponse()->getContent());
        } finally {
            $_ENV['IGNAV_API_KEY'] = $originalKey ?? '';
            $_SERVER['IGNAV_API_KEY'] = $originalKey ?? '';
        }
    }

    /**
     * An offer as ignav sends it, without an ignav_id.
     *
     * @param array<string, string> ...$segments
     *
     * @return array<string, mixed>
     */
    private static function ignavOffer(int $euros, bool $selfTransfer, array ...$segments): array
    {
        return [
            'price' => ['amount' => $euros, 'currency' => 'EUR', 'status' => 'verified'],
            'requires_self_transfer' => $selfTransfer,
            'outbound' => ['segments' => $segments],
        ];
    }

    /**
     * One segment as ignav sends it, on 29 October 2026; times are UTC.
     *
     * @return array<string, string>
     */
    private static function ignavSegment(string $airline, string $number, string $from, string $departs, string $to, string $arrives): array
    {
        return [
            'marketing_carrier_code' => $airline,
            'flight_number' => $number,
            'departure_airport' => $from,
            'departure_time_utc' => '2026-10-29T'.$departs.':00Z',
            'arrival_airport' => $to,
            'arrival_time_utc' => '2026-10-29T'.$arrives.':00Z',
        ];
    }

    /**
     * The first line of a request header, from the options MockHttpClient
     * passes on: HttpClientTrait lower-cases every header name and keeps its
     * lines as a list of "Name: value" strings. Null when the header is absent.
     *
     * @param array<mixed> $options
     */
    private static function firstHeaderLine(array $options, string $name): ?string
    {
        $headers = $options['normalized_headers'] ?? null;
        $lines = \is_array($headers) ? ($headers[$name] ?? null) : null;
        $first = \is_array($lines) ? ($lines[0] ?? null) : null;

        return \is_string($first) ? $first : null;
    }

    /**
     * A search through the real container with a key set, refused with 400
     * before ignav is asked; its error body.
     */
    private static function refusedWithoutCalls(string $url): JsonBody
    {
        $originalKey = $_ENV['IGNAV_API_KEY'] ?? null;
        $_ENV['IGNAV_API_KEY'] = 'test-key';
        $_SERVER['IGNAV_API_KEY'] = 'test-key';

        try {
            $client = static::createClient();
            $ignav = new MockHttpClient(static fn (): MockResponse => new MockResponse('{"itineraries": []}'));
            static::getContainer()->set('http_client', $ignav);

            $client->request('GET', $url);

            self::assertResponseStatusCodeSame(400);
            self::assertSame(0, $ignav->getRequestsCount(), 'a refused search must not spend an ignav call');

            return JsonBody::of($client->getResponse()->getContent());
        } finally {
            $_ENV['IGNAV_API_KEY'] = $originalKey ?? '';
            $_SERVER['IGNAV_API_KEY'] = $originalKey ?? '';
        }
    }

    /** SAS from AMS to this airport with one connection in Stockholm, on 29 October 2026. */
    private static function sasVia(Airport $destination, int $euros): Itinerary
    {
        return new Itinerary(
            [
                new Segment(Airport::Ams, Airport::Arn, new \DateTimeImmutable('2026-10-29 09:00'), new \DateTimeImmutable('2026-10-29 11:00'), 'SK552', Carrier::Sas),
                new Segment(Airport::Arn, $destination, new \DateTimeImmutable('2026-10-29 12:30'), new \DateTimeImmutable('2026-10-29 14:10'), 'SK721', Carrier::Sas),
            ],
            Money::fromEuros($euros),
        );
    }

    /** Direct to HEL on 29 October; times are UTC. */
    private static function direct(Airport $from, string $flightNumber, string $departs, string $arrives): Itinerary
    {
        return new Itinerary(
            [new Segment($from, Airport::Hel, new \DateTimeImmutable('2026-10-29T'.$departs.':00Z'), new \DateTimeImmutable('2026-10-29T'.$arrives.':00Z'), $flightNumber, Carrier::from(substr($flightNumber, 0, 2)))],
            Money::fromEuros(100 + (int) substr($flightNumber, 2)),
        );
    }

    private static function aFinnairFlight(): Itinerary
    {
        return new Itinerary(
            [new Segment(
                Airport::Ams,
                Airport::Hel,
                new \DateTimeImmutable('2026-10-29 13:00'),
                new \DateTimeImmutable('2026-10-29 16:45'),
                'AY842',
                Carrier::Finnair,
            )],
            Money::fromEuros(134),
        );
    }
}
