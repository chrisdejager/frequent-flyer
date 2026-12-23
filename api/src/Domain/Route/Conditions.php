<?php

declare(strict_types=1);

namespace App\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Direction;

/**
 * What a flight must meet to be shown: the route's conditions, or those of an
 * airport pair with an exception. Every condition is set.
 */
final readonly class Conditions
{
    private const MAX_CONNECTION_MINUTES = 720;

    /** @var non-empty-list<Carrier> */
    public array $airlines;

    /**
     * @param list<Carrier> $airlines   at least one, no duplicates
     * @param int           $maxStops   0 or 1
     * @param list<Airport> $connectVia the airports a connection may be in; empty = any
     *
     * @throws InvalidRoute with the reason
     */
    public function __construct(
        array $airlines,
        public int $maxStops,
        public int $maxConnectionMinutes,
        /** @var list<Airport> */
        public array $connectVia,
        public TimeWindow $aToB,
        public TimeWindow $bToA,
    ) {
        if ([] === $airlines) {
            throw new InvalidRoute('A route needs at least one airline.');
        }

        self::noDuplicates($airlines, 'airlines');
        $this->airlines = $airlines;

        if ($maxStops < 0 || $maxStops > 1) {
            throw new InvalidRoute('"maxStops" must be 0 or 1.');
        }

        if ($maxConnectionMinutes < 1 || $maxConnectionMinutes > self::MAX_CONNECTION_MINUTES) {
            throw new InvalidRoute(\sprintf('"maxConnectionMinutes" must be 1 to %d.', self::MAX_CONNECTION_MINUTES));
        }

        self::noDuplicates($connectVia, 'connection airports');
    }

    public function window(Direction $direction): TimeWindow
    {
        return Direction::AToB === $direction ? $this->aToB : $this->bToA;
    }

    /**
     * @param list<Carrier>|list<Airport> $codes
     *
     * @throws InvalidRoute
     */
    private static function noDuplicates(array $codes, string $among): void
    {
        foreach ($codes as $i => $code) {
            if (\in_array($code, \array_slice($codes, 0, $i), true)) {
                throw new InvalidRoute(\sprintf('%s appears twice among the %s.', $code->value, $among));
            }
        }
    }
}
