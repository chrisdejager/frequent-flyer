<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Gives every request its id before anything else runs, and every /api
 * answer, success or error, the id in its X-Request-Id header; an error body
 * {"error": …} also gets it as "requestId".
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

        $response = $event->getResponse();
        $response->headers->set(RequestId::HEADER, $id->value);
        self::addToErrorBody($response, $id);
    }

    /**
     * In one place, after the fact, so the controllers' errors (400, 502,
     * 503) and ApiExceptionSubscriber's need not know the id. Only a JSON
     * error answer whose body has an "error" string; a success body never
     * changes.
     */
    private static function addToErrorBody(Response $response, RequestId $id): void
    {
        if (!$response instanceof JsonResponse || $response->getStatusCode() < Response::HTTP_BAD_REQUEST) {
            return;
        }

        $body = json_decode((string) $response->getContent(), true);

        if (!\is_array($body) || !\is_string($body['error'] ?? null)) {
            return;
        }

        $response->setData([...$body, 'requestId' => $id->value]);
    }
}
