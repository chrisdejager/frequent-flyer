<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\RequestId;
use App\Infrastructure\Observability\RequestIdSubscriber;
use App\Infrastructure\Observability\RequestRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The behaviour is tested through the real container in
 * tests/Infrastructure/Http/RequestIdTest.php and ApiErrorTest.php. Here:
 * the priorities, which the container reads when it compiles, and answers no
 * request of the app gives.
 */
final class RequestIdSubscriberTest extends TestCase
{
    public function test_it_takes_the_id_before_the_framework_and_sends_it_after(): void
    {
        // Measured with `bin/console debug:event-dispatcher`: on kernel.request
        // only DebugHandlersListener (2048, PHP's error handlers) runs earlier,
        // ValidateRequestListener (256) and the router (32) later. On
        // kernel.response every listener that can replace the answer runs
        // earlier (ErrorListener at -128, DisallowRobotsIndexing at -255).
        self::assertSame(
            [
                KernelEvents::REQUEST => ['onRequest', 512],
                KernelEvents::RESPONSE => ['onResponse', -512],
            ],
            RequestIdSubscriber::getSubscribedEvents(),
        );
    }

    /**
     * Only a JSON answer of 400 or more with an "error" string gets the id in
     * its body; anything else keeps its body as it is (the header it gets).
     */
    #[DataProvider('answersWhoseBodyStays')]
    public function test_only_a_json_error_body_gets_the_request_id(Response $response): void
    {
        $body = $response->getContent();

        self::subscriber()->onResponse(self::responseEvent($response));

        self::assertSame($body, $response->getContent());
        self::assertSame('unit-test-id', $response->headers->get(RequestId::HEADER));
    }

    /**
     * @return iterable<string, array{Response}>
     */
    public static function answersWhoseBodyStays(): iterable
    {
        yield 'a success with an "error" key' => [new JsonResponse(['error' => 'not one'], 200)];
        yield 'a 3xx with an "error" key' => [new JsonResponse(['error' => 'not one'], 399)];
        yield 'an error that is not a JsonResponse' => [new Response('{"error":"plain"}', 500)];
        yield 'a JSON error without "error"' => [new JsonResponse(['status' => 'failed'], 500)];
        yield 'a JSON error whose "error" is not a string' => [new JsonResponse(['error' => ['code' => 1]], 500)];
        yield 'a JSON error that is a list' => [new JsonResponse(['error'], 500)];
        yield 'a JSON error that is a string' => [new JsonResponse('error', 500)];
    }

    public function test_a_json_error_body_keeps_its_fields_and_gets_the_id_last(): void
    {
        $response = new JsonResponse(['error' => 'Bad', 'field' => 'date'], 400);

        self::subscriber()->onResponse(self::responseEvent($response));

        self::assertSame('{"error":"Bad","field":"date","requestId":"unit-test-id"}', $response->getContent());
    }

    private static function subscriber(): RequestIdSubscriber
    {
        $record = new RequestRecord();
        $record->start(RequestId::fromHeader('unit-test-id') ?? RequestId::generate(), 0.0);

        return new RequestIdSubscriber($record);
    }

    private static function responseEvent(Response $response): ResponseEvent
    {
        return new ResponseEvent(
            self::createStub(HttpKernelInterface::class),
            Request::create('/api/search'),
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        );
    }
}
