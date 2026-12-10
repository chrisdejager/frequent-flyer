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
 *     "search ended: 200 in 1630 ms" {useCase, status, durationMs, flightSourceCalls, input, options}
 */
final readonly class ClosingLineSubscriber implements EventSubscriberInterface
{
    /**
     * The query keys each use case logs, by route name. Only these, so
     * nothing else a client sends reaches the log.
     */
    private const INPUT = [
        'search' => ['date', 'direction', 'traveller'],
        'booking-link' => ['ref'],
    ];

    /** Long enough for any valid value; a longer one is cut. */
    private const MAX_INPUT_LENGTH = 64;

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

    /** The route's name; the path when no route matched (a 404, a 405). */
    private static function useCaseOf(Request $request): string
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) ? $route : $request->getPathInfo();
    }

    /**
     * The use case's query keys as strings, cut to MAX_INPUT_LENGTH; a key
     * that is missing or not a string (?ref[]=…) as empty.
     *
     * @return array<string, string>
     */
    private static function inputOf(Request $request, string $useCase): array
    {
        $query = $request->query->all();
        $input = [];

        foreach (self::INPUT[$useCase] ?? [] as $key) {
            $value = $query[$key] ?? null;
            $input[$key] = \is_string($value) ? mb_substr($value, 0, self::MAX_INPUT_LENGTH) : '';
        }

        return $input;
    }
}
