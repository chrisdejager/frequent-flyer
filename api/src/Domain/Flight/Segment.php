<?php

declare(strict_types=1);

namespace App\Domain\Flight;

final readonly class Segment
{
    public function __construct(
        public Airport $from,
        public Airport $to,
        public \DateTimeImmutable $departAt,
        public \DateTimeImmutable $arriveAt,
        public string $flightNumber,
        /** The airline that sells this segment (its marketing carrier). */
        public Carrier $airline,
    ) {
        if ($arriveAt <= $departAt) {
            throw new \InvalidArgumentException('Arrival must be after departure.');
        }
    }
}
