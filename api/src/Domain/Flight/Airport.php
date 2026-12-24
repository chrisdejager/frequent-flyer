<?php

declare(strict_types=1);

namespace App\Domain\Flight;

enum Airport: string
{
    case Ams = 'AMS';
    case Hel = 'HEL';
    case Tku = 'TKU';
    case Arn = 'ARN';
    case Cph = 'CPH';

    /** The airport's own time zone: times of day in a route are local to the airport. */
    public function timeZone(): \DateTimeZone
    {
        return new \DateTimeZone(match ($this) {
            self::Ams => 'Europe/Amsterdam',
            self::Hel, self::Tku => 'Europe/Helsinki',
            self::Arn => 'Europe/Stockholm',
            self::Cph => 'Europe/Copenhagen',
        });
    }
}
