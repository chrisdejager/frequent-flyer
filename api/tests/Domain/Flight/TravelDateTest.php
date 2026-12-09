<?php

declare(strict_types=1);

namespace App\Tests\Domain\Flight;

use App\Domain\Flight\InvalidTravelDate;
use App\Domain\Flight\TravelDate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TravelDateTest extends TestCase
{
    public function test_a_real_date_keeps_its_value(): void
    {
        self::assertSame('2026-10-29', TravelDate::fromString('2026-10-29')->value);
    }

    public function test_29_february_exists_in_a_leap_year(): void
    {
        self::assertSame('2028-02-29', TravelDate::fromString('2028-02-29')->value);
    }

    #[DataProvider('daysThatDoNotExist')]
    public function test_a_day_that_does_not_exist_is_refused(string $raw): void
    {
        $this->expectException(InvalidTravelDate::class);
        $this->expectExceptionMessage('That date does not exist. Pick a date as YYYY-MM-DD.');

        TravelDate::fromString($raw);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function daysThatDoNotExist(): iterable
    {
        yield '31 February' => ['2026-02-31'];
        yield '29 February outside a leap year' => ['2027-02-29'];
        yield 'month 13' => ['2026-13-01'];
        yield 'month 0' => ['2026-00-10'];
        yield '31 April' => ['2026-04-31'];
        yield 'day 0' => ['2026-04-00'];
    }

    #[DataProvider('malformedDates')]
    public function test_a_malformed_date_is_refused(string $raw): void
    {
        $this->expectException(InvalidTravelDate::class);
        $this->expectExceptionMessage('Provide a valid date as YYYY-MM-DD.');

        TravelDate::fromString($raw);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedDates(): iterable
    {
        yield 'empty' => [''];
        yield 'day first' => ['29-10-2026'];
        yield 'trailing newline' => ["2026-10-29\n"];
        yield 'no leading zeros' => ['2026-1-9'];
        yield 'with a time' => ['2026-10-29T00:00'];
        yield 'a word' => ['tomorrow'];
        yield 'leading text' => ['x2026-10-29'];
    }
}
