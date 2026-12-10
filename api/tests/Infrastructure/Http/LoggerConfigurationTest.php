<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Infrastructure\Observability\JsonLogFormatter;
use App\Infrastructure\Observability\RequestId;
use App\Infrastructure\Observability\RequestRecord;
use App\Tests\Support\LogLines;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Log\Logger;

/**
 * The logger: block in services.yaml, through the real container. Without it
 * Symfony's default logger keeps only error and above, as plain text: every
 * warning() of the adapters would vanish, and no line would carry the
 * request id.
 */
final class LoggerConfigurationTest extends KernelTestCase
{
    public function test_the_logger_is_the_kernel_logger_with_the_json_formatter(): void
    {
        self::bootKernel();

        $logger = self::getContainer()->get('test.logger');

        self::assertInstanceOf(Logger::class, $logger);
        $formatter = new \ReflectionProperty(Logger::class, 'formatter');
        $closure = $formatter->getValue($logger);
        self::assertInstanceOf(\Closure::class, $closure);
        self::assertInstanceOf(JsonLogFormatter::class, (new \ReflectionFunction($closure))->getClosureThis());
    }

    public function test_notice_and_above_reach_the_log_as_json_with_the_request_id_and_info_does_not(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $record = $container->get(RequestRecord::class);
        self::assertInstanceOf(RequestRecord::class, $record);
        $logger = $container->get('test.logger');
        self::assertInstanceOf(Logger::class, $logger);
        $id = RequestId::generate();
        $lines = LogLines::from($container);

        // The record the subscriber starts is the one the formatter reads.
        $record->start($id, microtime(true));
        $logger->info('below the threshold');
        $logger->notice('at the threshold');
        $logger->warning('above it');

        $logged = $lines->forRequest($id->value);
        self::assertSame(
            [['notice', 'at the threshold'], ['warning', 'above it']],
            array_map(static fn ($line): array => [$line->get('level'), $line->get('message')], $logged),
        );
    }
}
