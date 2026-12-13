<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\ApiExceptionSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The behaviour is tested through the real container in
 * tests/Infrastructure/Http/ApiErrorTest.php. Here: the priority, which the
 * container reads when it compiles, and what no request of the app reaches.
 */
final class ApiExceptionSubscriberTest extends TestCase
{
    public function test_it_answers_after_the_exception_is_logged_and_before_symfony_renders_it(): void
    {
        // Measured with `bin/console debug:event-dispatcher kernel.exception`
        // (test and prod): ErrorListener::logKernelException at 0, then
        // RouterListener at -64 (only for an app without routes), then
        // ErrorListener::onKernelException at -128, which renders the page.
        self::assertSame(
            [KernelEvents::EXCEPTION => ['onException', -64]],
            ApiExceptionSubscriber::getSubscribedEvents(),
        );
    }

    public function test_an_http_status_without_a_text_gets_a_neutral_one(): void
    {
        $event = new ExceptionEvent(
            self::createStub(HttpKernelInterface::class),
            Request::create('/api/search'),
            HttpKernelInterface::MAIN_REQUEST,
            new HttpException(499, 'Client closed the request at /app/src/Secret.php'),
        );

        (new ApiExceptionSubscriber())->onException($event);

        self::assertSame(499, $event->getResponse()?->getStatusCode());
        self::assertSame('{"error":"Something went wrong."}', $event->getResponse()->getContent());
    }
}
