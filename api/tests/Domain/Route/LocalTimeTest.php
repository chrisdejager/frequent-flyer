<?php

declare(strict_types=1);

namespace App\Tests\Domain\Route;

use App\Domain\Route\InvalidRoute;
use App\Domain\Route\LocalTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocalTimeTest extends TestCase
{
    #[DataProvider('validTimes')]
    public function test_it_accepts_a_time_of_day(string $written, int $minutesOfDay): void
    {
        $time = LocalTime::fromString($written);

        self::assertSame($minutesOfDay, $time->minutesOfDay);
        self::assertSame($written, $time->value());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function validTimes(): iterable
    {
        yield 'midnight' => ['00:00', 0];
        yield 'the last minute of the day' => ['23:59', 23 * 60 + 59];
        yield 'nine in the evening' => ['21:00', 21 * 60];
        yield 'before ten' => ['09:05', 9 * 60 + 5];
        yield 'ten past one in the afternoon' => ['13:10', 13 * 60 + 10];
    }

    #[DataProvider('invalidTimes')]
    public function test_it_refuses_anything_else(string $written): void
    {
        $this->expectException(InvalidRoute::class);
        $this->expectExceptionMessage(\sprintf('"%s" is not a time: write HH:MM, from 00:00 to 23:59.', $written));

        LocalTime::fromString($written);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTimes(): iterable
    {
        yield 'hour 24' => ['24:00'];
        yield 'minute 60' => ['12:60'];
        yield 'one digit for the hour' => ['7:00'];
        yield 'empty' => [''];
        yield 'text before' => ['x12:00'];
        yield 'text after' => ['12:00x'];
        yield 'a line break after' => ["12:00\n"];
        yield 'seconds' => ['12:00:00'];
        yield 'a dot' => ['12.00'];
    }
}
