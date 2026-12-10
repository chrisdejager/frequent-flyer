<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Gives every request its id before anything else runs, and every /api
 * answer, success or error, the id in its X-Request-Id header.
 */
final readonly class RequestIdSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private RequestRecord $record,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Early, so every later listener and its log lines see the id.
            KernelEvents::REQUEST => ['onRequest', 512],
            // Late, so the header is on the answer however it was made.
            KernelEvents::RESPONSE => ['onResponse', -512],
        ];
    }

    /**
     * Starts the request's record: its id and the time the closing line
     * measures from. A sub-request (such as Symfony's error page) keeps the
     * main request's record.
     */
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $header = $event->getRequest()->headers->get(RequestId::HEADER);
        $this->record->start(RequestId::fromHeader($header) ?? RequestId::generate(), microtime(true));
    }

    public function onResponse(ResponseEvent $event): void
    {
        $id = $this->record->id();

        if (null === $id || !str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $event->getResponse()->headers->set(RequestId::HEADER, $id->value);
    }
}
