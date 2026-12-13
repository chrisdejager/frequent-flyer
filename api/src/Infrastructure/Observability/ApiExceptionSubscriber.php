<?php

declare(strict_types=1);

namespace App\Infrastructure\Observability;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * An exception under /api answers in the app's own error form, {"error": …},
 * instead of Symfony's error page; RequestIdSubscriber adds its requestId.
 * The body names only the status, never the exception: no message, trace,
 * path or ignav answer, with debug on or off. The exception itself is in the
 * log, under the same request id (docs/debugging.md).
 */
final readonly class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public const string UNEXPECTED = 'Something went wrong on our side.';

    /** For an HTTP status Symfony has no text for. */
    public const string UNKNOWN_STATUS = 'Something went wrong.';

    public static function getSubscribedEvents(): array
    {
        return [
            // After ErrorListener logs the exception (0), before it renders
            // its error page in a sub-request (-128).
            KernelEvents::EXCEPTION => ['onException', -64],
        ];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $event->setResponse(self::answerTo($event->getThrowable()));
    }

    /**
     * An HTTP exception keeps its status and headers (Allow for a 405), with
     * the status text as the error: a 404, a 405, or a 400 for a request
     * Symfony refuses (?date[]=…, which HttpKernel turns into a
     * BadRequestHttpException). Anything else is a 500.
     */
    private static function answerTo(\Throwable $throwable): JsonResponse
    {
        if (!$throwable instanceof HttpExceptionInterface) {
            return new JsonResponse(['error' => self::UNEXPECTED], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $status = $throwable->getStatusCode();

        return new JsonResponse(
            ['error' => Response::$statusTexts[$status] ?? self::UNKNOWN_STATUS],
            $status,
            $throwable->getHeaders(),
        );
    }
}
