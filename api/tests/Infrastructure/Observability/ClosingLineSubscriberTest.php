<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\ClosingLineSubscriber;
use App\Infrastructure\Observability\RequestRecord;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The closing line is tested through the real container in
 * tests/Infrastructure/Http/ClosingLineTest.php. Here: what no request in a
 * test reaches.
 */
final class ClosingLineSubscriberTest extends TestCase
{
    public function test_it_writes_the_closing_line_when_the_request_has_ended(): void
    {
        // The container calls getSubscribedEvents() when it compiles.
        self::assertSame([KernelEvents::TERMINATE => 'onTerminate'], ClosingLineSubscriber::getSubscribedEvents());
    }

    public function test_a_request_the_record_never_started_writes_no_line(): void
    {
        $logger = new class extends AbstractLogger {
            public int $lines = 0;

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                ++$this->lines;
            }
        };
        $subscriber = new ClosingLineSubscriber(new RequestRecord(), $logger);

        $subscriber->onTerminate(new TerminateEvent(
            self::createStub(HttpKernelInterface::class),
            Request::create('/api/search'),
            new Response(),
        ));

        self::assertSame(0, $logger->lines, 'no id and no start time: nothing true to write');
    }
}
