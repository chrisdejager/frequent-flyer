<?php

declare(strict_types=1);

namespace App\Tests\Domain\Flight;

use App\Domain\Flight\Airport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AirportTest extends TestCase
{
    #[DataProvider('timeZones')]
    public function test_every_airport_has_its_time_zone(Airport $airport, string $timeZone): void
    {
        self::assertSame($timeZone, $airport->timeZone()->getName());
    }

    /**
     * @return iterable<string, array{Airport, string}>
     */
    public static function timeZones(): iterable
    {
        yield 'Amsterdam' => [Airport::Ams, 'Europe/Amsterdam'];
        yield 'Helsinki' => [Airport::Hel, 'Europe/Helsinki'];
        yield 'Turku' => [Airport::Tku, 'Europe/Helsinki'];
        yield 'Stockholm' => [Airport::Arn, 'Europe/Stockholm'];
        yield 'Copenhagen' => [Airport::Cph, 'Europe/Copenhagen'];
    }

    public function test_every_airport_is_covered(): void
    {
        self::assertCount(\count(Airport::cases()), iterator_to_array(self::timeZones()));
    }
}
