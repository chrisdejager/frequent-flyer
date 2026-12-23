<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * One closing line per /api request, however it ended: what was asked, the
 * status, the duration, the ignav calls it spent and the notes the
 * controllers and adapters added (docs/debugging.md).
 *
 *     "search ended: 200 in 1630 ms" {useCase, status, durationMs, flightSourceCalls, input, pairs, options}
 */
final readonly class ClosingLineSubscriber implements EventSubscriberInterface
{
    /**
     * The query keys each use case logs, by route name, each with the most
     * characters it keeps (null: a LongText of MAX_ROUTE_BYTES). Only these,
     * so nothing else a client sends reaches the log.
     */
    private const INPUT = [
        'search' => [
            'date' => self::MAX_LENGTH,
            'direction' => self::MAX_LENGTH,
            'traveller' => self::MAX_LENGTH,
            'route' => null,
        ],
        'booking-link' => ['ref' => self::MAX_LENGTH],
    ];

    /**
     * Long enough for any valid input value or path of ours; a longer one is
     * cut, so the line stays well under PHP-FPM's 8192 bytes, past which it
     * would no longer be JSON.
     */
    private const MAX_LENGTH = 64;

    /**
     * A search's route is logged whole, so a failing search can be reproduced
     * by pasting it into the address (docs/debugging.md). The largest valid
     * version-1 route (3 × 2 airports, six exceptions, every condition at its
     * longest) is 1746 bytes; a longer route is cut by JsonLogFormatter and
     * marked ("…[cut: N bytes]"), so a cut route never looks whole. Even if
     * every byte doubled in JSON (all quotes), the line stays under 8000.
     */
    private const MAX_ROUTE_BYTES = 2048;

    public function __construct(
        private RequestRecord $record,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onTerminate'];
    }

    /**
     * Written after the answer was sent. Notice below 500, warning from 500:
     * a failure on our side stands out in the log.
     */
    public function onTerminate(TerminateEvent $event): void
    {
        $request = $event->getRequest();

        if (null === $this->record->id() || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        $status = $event->getResponse()->getStatusCode();
        $useCase = self::useCaseOf($request);

        $this->logger->log(
            $status >= 500 ? LogLevel::WARNING : LogLevel::NOTICE,
            '{useCase} ended: {status} in {durationMs} ms',
            $this->record->closingContext($useCase, $status, self::inputOf($request, $useCase), microtime(true)),
        );
    }

    /**
     * The route's name; the path, cut to MAX_LENGTH, when no route matched
     * (a 404, a 405).
     */
    private static function useCaseOf(Request $request): string
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) ? $route : mb_substr($request->getPathInfo(), 0, self::MAX_LENGTH);
    }

    /**
     * The use case's query keys as strings, each cut to its length; the route
     * as a LongText; a key that is missing or not a string (?ref[]=…) as empty.
     *
     * @return array<string, string|LongText>
     */
    private static function inputOf(Request $request, string $useCase): array
    {
        $query = $request->query->all();
        $input = [];

        foreach (self::INPUT[$useCase] ?? [] as $key => $length) {
            $value = $query[$key] ?? null;
            $text = \is_string($value) ? $value : '';
            $input[$key] = null === $length ? new LongText($text, self::MAX_ROUTE_BYTES) : mb_substr($text, 0, $length);
        }

        return $input;
    }
}
