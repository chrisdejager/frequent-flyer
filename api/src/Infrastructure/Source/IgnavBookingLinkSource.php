<?php

declare(strict_types=1);

namespace App\Infrastructure\Source;

use App\Domain\Booking\BookingLink;
use App\Domain\Booking\BookingLinkUnavailable;
use App\Domain\Booking\BookingRef;
use App\Domain\Port\BookingLinkSource;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class IgnavBookingLinkSource implements BookingLinkSource
{
    private const ENDPOINT = 'https://ignav.com/api/fares/booking-links';
    /** Measured 2026-10-03: carrier itself = "airline", travel agency = "third_party". */
    private const DIRECT_PROVIDER_TYPE = 'airline';

    /** Half an hour: a second click on the same flight then costs no ignav call. */
    private const TTL_SECONDS = 1800;

    /** Stands in the cache for "no direct link", that also saves a call. */
    private const NO_DIRECT_SENTINEL = '__no_direct_link__';

    public function __construct(
        private HttpClientInterface $http,
        private CacheItemPoolInterface $cache,
        private string $apiKey,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function linkFor(BookingRef $bookingRef): BookingLink
    {
        $item = $this->cache->getItem('ignav.booking.'.$bookingRef->value);

        if ($item->isHit()) {
            $cached = $item->get();

            if (is_array($cached) && is_string($cached['url'] ?? null) && is_string($cached['provider'] ?? null)) {
                return BookingLink::direct($cached['url'], $cached['provider']);
            }

            if (self::NO_DIRECT_SENTINEL === $cached) {
                return BookingLink::noDirectLink();
            }
            // Unrecognized value: just ask again.
        }

        $link = $this->fetch($bookingRef);

        // Only a real response comes here; a failure has already thrown and will
        // thus never be cached.
        $item->set($link->isDirect() ? ['url' => $link->url, 'provider' => $link->provider] : self::NO_DIRECT_SENTINEL);
        $item->expiresAfter(self::TTL_SECONDS);
        $this->cache->save($item);

        return $link;
    }

    private function fetch(BookingRef $bookingRef): BookingLink
    {
        $response = $this->http->request('POST', self::ENDPOINT, [
            'headers' => [
                'X-Api-Key: '.$this->apiKey,
                'Content-Type: application/json',
            ],
            'body' => json_encode(['ignav_id' => $bookingRef->value], JSON_THROW_ON_ERROR),
        ]);

        try {
            $payload = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        } catch (ExceptionInterface|\JsonException $e) {
            // getContent() throws on every non-2xx and on transport errors; an expired
            // ignav_id falls here too (how ignav reports it is not measured).
            $this->logger?->warning('ignav booking-links failed for {ref}: {reason}', [
                'ref' => $bookingRef->value,
                'reason' => IgnavFailureReason::of($e, self::ENDPOINT),
            ]);

            throw new BookingLinkUnavailable('Booking link could not be retrieved.', 0, $e);
        }

        // An empty list is "no links"; a missing or other form is a
        // changed or broken response — that must not be cached as "no direct link".
        $options = is_array($payload) ? ($payload['booking_options'] ?? null) : null;

        if (!is_array($options)) {
            $this->logger?->warning('ignav booking-links missing booking_options for {ref}.', ['ref' => $bookingRef->value]);

            throw new BookingLinkUnavailable('Unexpected response from the booking source.');
        }

        return $this->pickDirect($options);
    }

    /**
     * The cheapest direct link of all options; the first of equally cheap ones.
     *
     * @param array<mixed> $options the response's booking_options
     */
    private function pickDirect(array $options): BookingLink
    {
        $cheapest = null;

        foreach ($options as $option) {
            foreach (self::linksOf($option) as $link) {
                $candidate = self::directLink($link);

                if (null !== $candidate && (null === $cheapest || $candidate['amount'] < $cheapest['amount'])) {
                    $cheapest = $candidate;
                }
            }
        }

        return null === $cheapest
            ? BookingLink::noDirectLink()
            : BookingLink::direct($cheapest['url'], $cheapest['provider']);
    }

    /**
     * @return array<mixed> the option's links; none if the option is not readable
     */
    private static function linksOf(mixed $option): array
    {
        $links = is_array($option) ? ($option['links'] ?? null) : null;

        return is_array($links) ? $links : [];
    }

    /**
     * The airline's own link over https; null for any other link.
     *
     * @return array{url: string, provider: string, amount: float}|null
     */
    private static function directLink(mixed $link): ?array
    {
        if (!is_array($link) || self::DIRECT_PROVIDER_TYPE !== ($link['provider_type'] ?? null)) {
            return null;
        }

        $url = $link['url'] ?? null;
        $provider = $link['provider_name'] ?? null;

        if (!is_string($url) || !str_starts_with($url, 'https://') || !is_string($provider)) {
            return null;
        }

        return ['url' => $url, 'provider' => $provider, 'amount' => self::amountOf($link)];
    }

    /**
     * Without a usable price, a link counts as most expensive, but remains a candidate.
     *
     * @param array<mixed> $link
     */
    private static function amountOf(array $link): float
    {
        $price = $link['price'] ?? null;
        $amount = is_array($price) ? ($price['amount'] ?? null) : null;

        return is_numeric($amount) ? (float) $amount : \INF;
    }
}
