<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\RequestIdSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The container calls getSubscribedEvents() when it compiles, so no request
 * in a test runs it. Its priorities are pinned here; the behaviour is tested
 * through the real container in tests/Infrastructure/Http/RequestIdTest.php.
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
}
