<?php

declare(strict_types=1);

namespace App\Infrastructure\Source;

use App\Domain\Booking\BookingRef;
use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\FlightSourceUnavailable;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Route;
use App\Domain\Flight\Segment;
use App\Domain\Flight\TravelDate;
use App\Domain\Port\FlightPriceSource;
use App\Infrastructure\Observability\RequestRecord;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

final readonly class IgnavFlightSource implements FlightPriceSource
{
    private const ENDPOINT = 'https://ignav.com/api/fares/one-way';

    /** Country code by which ignav chooses the market and thus the currency. */
    private const MARKET = 'NL';

    /** The only currency we accept; the domain calculates in euro cents. */
    private const CURRENCY = 'EUR';

    /**
     * Upper limit for a flight ticket price in euros.
     * No ticket on our routes (AMS–HEL/TKU) comes close to this amount;
     * a higher value indicates a source artifact, not an expensive flight.
     * Also catches INF: json_decode converts 1e999 to an INF float.
     */
    private const MAX_TICKET_PRICE_EUROS = 1_000_000.0;

    public function __construct(
        private HttpClientInterface $http,
        private string $apiKey,
        private ?LoggerInterface $logger = null,
        private ?RequestRecord $record = null,
    ) {
    }

    public function search(array $routes, TravelDate $date): array
    {
        // Without a key ignav answers 401 to everything, which would surface as
        // "no flights". Fail before spending a request.
        if ('' === trim($this->apiKey)) {
            throw new FlightSourceUnavailable('Flight search is not configured: IGNAV_API_KEY is empty.');
        }

        // Send every request before reading any answer. Symfony's HttpClient is
        // lazy, so the transfers run concurrently: the wait is the slowest route,
        // not the sum (one call measured ~1.6 s on 20 Oct 2026).
        $pending = [];

        foreach ($routes as $route) {
            $pending[] = [$route, $this->request($route, $date)];
        }

        $found = [];
        $droppedRefs = 0;
        $rejected = null;

        foreach ($pending as [$route, $response]) {
            if (null === $response) {
                continue;
            }

            // Read every response before throwing: an unread error response
            // throws again when it is destroyed.
            try {
                [$itineraries, $dropped] = $this->read($response, $route->from, $route->to, $date);
                $found = [...$found, ...$itineraries];
                $droppedRefs += $dropped;
            } catch (FlightSourceUnavailable $e) {
                $rejected = $e;
            }
        }

        // Offers ignav sent whose ignav_id is not a booking reference, shown
        // or not; any that become options have no Book button. Many at once
        // mean ignav changed its id format (docs/debugging.md).
        if ($droppedRefs > 0) {
            $this->record?->note('bookingRefsDropped', $droppedRefs);
        }

        if (null !== $rejected) {
            throw $rejected;
        }

        return $found;
    }

    private function request(Route $route, TravelDate $date): ?ResponseInterface
    {
        try {
            return $this->http->request('POST', self::ENDPOINT, [
                'headers' => [
                    'X-Api-Key: '.$this->apiKey,
                    'Content-Type: application/json',
                ],
                'json' => [
                    'origin' => $route->from->value,
                    'destination' => $route->to->value,
                    'departure_date' => $date->value,
                    'market' => self::MARKET,
                ],
            ]);
        } catch (ExceptionInterface $e) {
            $this->logHttpError($route->from, $route->to, $date, $e);

            return null;
        }
    }

    /**
     * The route's itineraries, and how many of its offers had an ignav_id
     * that is not a booking reference.
     *
     * @return array{list<Itinerary>, int}
     */
    private function read(ResponseInterface $response, Airport $from, Airport $to, TravelDate $date): array
    {
        $payload = $this->decode($response, $from, $to, $date);

        if (null === $payload) {
            return [[], 0];
        }

        $offers = self::offersIn($payload);

        // Distinguish "no flights found" (a legitimate empty list) from "the source
        // changed its response format" (key missing or not an array).
        // The old adapter mixed the two and silently returned 0 results.
        if (null === $offers) {
            $this->logger?->warning('No itineraries collection in payload for route {from}→{to} ({date}).', self::routeContext($from, $to, $date));

            return [[], 0];
        }

        $observedAt = self::observedAt($payload['observed_at'] ?? null);
        $itineraries = [];

        foreach ($offers as $offer) {
            $itinerary = is_array($offer) ? $this->toItinerary($offer, $observedAt) : null;

            if (null !== $itinerary) {
                $itineraries[] = $itinerary;
            }
        }

        $skipped = count($offers) - count($itineraries);

        if ($skipped > 0) {
            $this->logger?->warning('{count} offer(s) skipped for route {from}→{to} ({date}).', ['count' => $skipped, ...self::routeContext($from, $to, $date)]);
        }

        return [$itineraries, self::droppedRefs($offers)];
    }

    /**
     * The offers whose ignav_id is there but not a booking reference: shown
     * without a Book button (bookingRef()), whether or not the rules keep
     * them. An offer without an ignav_id has nothing to drop.
     *
     * @param array<mixed> $offers
     */
    private static function droppedRefs(array $offers): int
    {
        $dropped = 0;

        foreach ($offers as $offer) {
            $id = is_array($offer) ? ($offer['ignav_id'] ?? null) : null;

            if (null !== $id && null === BookingRef::tryFrom($id)) {
                ++$dropped;
            }
        }

        return $dropped;
    }

    /**
     * The response body as JSON; null when there is none to read, after logging
     * why. A JSON value that is not an object or array is the empty payload: it
     * has no itineraries either, so read() logs it as a changed format.
     *
     * @return array<mixed>|null
     */
    private function decode(ResponseInterface $response, Airport $from, Airport $to, TravelDate $date): ?array
    {
        try {
            $payload = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        } catch (HttpExceptionInterface $e) {
            $this->logHttpError($from, $to, $date, $e);

            // 401 is a wrong or expired key (measured 27 Oct 2026): our
            // configuration, which must not look like "no flights".
            if (401 === $e->getResponse()->getStatusCode()) {
                throw new FlightSourceUnavailable('Flight search is not configured: ignav rejected IGNAV_API_KEY (HTTP 401).', previous: $e);
            }

            return null;
        } catch (ExceptionInterface $e) {
            $this->logHttpError($from, $to, $date, $e);

            return null;
        } catch (\JsonException $e) {
            $this->logger?->warning('ignav returned unreadable JSON for flights ({from}→{to}, {date}): {reason}', [...self::routeContext($from, $to, $date), 'reason' => $e->getMessage()]);

            return null;
        }

        return is_array($payload) ? $payload : [];
    }

    /**
     * @param array<mixed> $payload
     *
     * @return array<mixed>|null null: the payload has no itineraries collection
     */
    private static function offersIn(array $payload): ?array
    {
        $offers = $payload['itineraries'] ?? null;

        return is_array($offers) ? $offers : null;
    }

    /**
     * The offer in domain terms, or null when it cannot be expressed in them.
     * Only translation: whether you see it (a self-transfer, another airport
     * pair) is for the rules to decide.
     *
     * @param array<mixed> $offer
     */
    private function toItinerary(array $offer, ?\DateTimeImmutable $observedAt): ?Itinerary
    {
        $segments = self::segmentsOf($offer);
        $price = self::priceOf($offer);

        if (null === $segments || null === $price) {
            return null;
        }

        return new Itinerary(
            $segments,
            $price,
            self::bookingRef($offer),
            $observedAt,
            true === ($offer['requires_self_transfer'] ?? false),
        );
    }

    /**
     * The segments of the outbound journey; null if there are none, more than
     * two (an itinerary has one connection at most), or any segment cannot be
     * translated.
     *
     * @param array<mixed> $offer
     *
     * @return non-empty-list<Segment>|null
     */
    private static function segmentsOf(array $offer): ?array
    {
        $outbound = $offer['outbound'] ?? null;
        $rawSegments = is_array($outbound) ? ($outbound['segments'] ?? null) : null;

        if (!is_array($rawSegments) || [] === $rawSegments || count($rawSegments) > 2) {
            return null;
        }

        $segments = [];

        foreach ($rawSegments as $raw) {
            $segment = is_array($raw) ? self::segmentOf($raw) : null;

            if (null === $segment) {
                return null;
            }

            $segments[] = $segment;
        }

        return $segments;
    }

    /**
     * @param array<mixed> $raw one segment as ignav sends it
     */
    private static function segmentOf(array $raw): ?Segment
    {
        // Carrier::tryFrom only knows AY/SK/KL; BT (Air Baltic) and TK (Turkish)
        // from the real response fall away here. One airline outside
        // Finnair/SAS/KLM must not break the entire search.
        $airline = self::airline($raw['marketing_carrier_code'] ?? null);

        if (null === $airline) {
            return null;
        }

        // Connections outside AMS/HEL/TKU/ARN/CPH fall away here — the real
        // response contained RIX and IST.
        $from = self::airport($raw['departure_airport'] ?? null);
        $to = self::airport($raw['arrival_airport'] ?? null);
        $departAt = self::utcTime($raw['departure_time_utc'] ?? null);
        $arriveAt = self::utcTime($raw['arrival_time_utc'] ?? null);
        $flightNumber = self::flightNumber($airline, $raw['flight_number'] ?? null);

        if (null === $from || null === $to || null === $departAt || null === $arriveAt || null === $flightNumber) {
            return null;
        }

        // Segment throws InvalidArgumentException if arrival is not after departure;
        // that too should cause one offer to be dropped, not the entire search.
        try {
            return new Segment($from, $to, $departAt, $arriveAt, $flightNumber, $airline);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    private static function airline(mixed $raw): ?Carrier
    {
        return is_string($raw) ? Carrier::tryFrom($raw) : null;
    }

    private static function airport(mixed $raw): ?Airport
    {
        return is_string($raw) ? Airport::tryFrom($raw) : null;
    }

    private static function utcTime(mixed $raw): ?\DateTimeImmutable
    {
        // new \DateTimeImmutable('') throws no exception but returns "now";
        // an empty string must therefore be explicitly caught before the constructor.
        if (!is_string($raw) || '' === $raw) {
            return null;
        }

        try {
            return new \DateTimeImmutable($raw);
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * ignav provides the flight number without airline code ("1302"), the
     * domain expects "AY1302": the code of the airline that sells this segment.
     * A non-scalar value would silently produce "Array" when cast.
     */
    private static function flightNumber(Carrier $airline, mixed $raw): ?string
    {
        if (!is_string($raw) && !is_int($raw)) {
            return null;
        }

        return $airline->value.str_replace(' ', '', (string) $raw);
    }

    /**
     * @param array<mixed> $offer
     */
    private static function priceOf(array $offer): ?Money
    {
        // The domain calculates in euro cents; a different currency would silently
        // produce a wrong amount here.
        $price = $offer['price'] ?? null;

        if (!is_array($price) || self::CURRENCY !== ($price['currency'] ?? null)) {
            return null;
        }

        // price.amount is expressed in whole euros (measured: 248, 266, 273), not in
        // cents. is_numeric() rejects strings with comma as decimal separator, which
        // exactly excludes Dutch locale notation.
        $amount = $price['amount'] ?? null;
        $euros = is_numeric($amount) ? (float) $amount : null;

        if (null === $euros || $euros > self::MAX_TICKET_PRICE_EUROS) {
            return null;
        }

        $cents = self::cents($euros);

        // A price of zero cents or less is not a usable price. The check is at the
        // cent level because the ghost flight arises there: both 0, 0.004 and -0.004
        // round to 0 cents. It comes before the int cast: beyond the int range
        // (int) wraps, and a huge negative amount would become a large positive one.
        return $cents > 0 ? Money::fromCents((int) $cents) : null;
    }

    /** Whole cents, still as a float: the caller checks the sign before the int cast. */
    private static function cents(float $euros): float
    {
        return round($euros * 100);
    }

    /**
     * Without an id in the booking reference format the option remains as is,
     * just without a Book button: the Book click would refuse it anyway.
     *
     * @param array<mixed> $offer
     */
    private static function bookingRef(array $offer): ?BookingRef
    {
        return BookingRef::tryFrom($offer['ignav_id'] ?? null);
    }

    /**
     * Only an absolute UTC timestamp as ignav sends it ("2026-10-20T19:05:53.833840Z").
     * Anything else is null: the constructor would read "" or "yesterday" as a
     * relative time and make an unknown age look fresh.
     */
    private static function observedAt(mixed $raw): ?\DateTimeImmutable
    {
        if (!is_string($raw) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?Z\z/', $raw)) {
            return null;
        }

        try {
            return new \DateTimeImmutable($raw);
        } catch (\Exception) {
            return null;
        }
    }

    private function logHttpError(Airport $from, Airport $to, TravelDate $date, \Throwable $e): void
    {
        $this->logger?->warning('ignav HTTP error fetching flights ({from}→{to}, {date}): {reason}', [...self::routeContext($from, $to, $date), 'reason' => IgnavFailureReason::of($e, self::ENDPOINT)]);
    }

    /**
     * The route and date every warning names.
     *
     * @return array{from: string, to: string, date: string}
     */
    private static function routeContext(Airport $from, Airport $to, TravelDate $date): array
    {
        return [
            'from' => $from->value,
            'to'   => $to->value,
            'date' => $date->value,
        ];
    }
}
