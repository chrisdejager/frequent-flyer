<?php

declare(strict_types=1);

namespace App\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Direction;

/**
 * What you set up once: one to three origin airports and one to three
 * destination airports, none on both sides. A → B (ab) flies from the
 * origins to the destinations, B → A (ba) back.
 */
final readonly class Route
{
    private const MAX_AIRPORTS_PER_SIDE = 3;

    /** @var non-empty-list<Airport> */
    private array $origins;

    /** @var non-empty-list<Airport> */
    private array $destinations;

    /**
     * @param list<Airport> $origins      1 to 3, no duplicates
     * @param list<Airport> $destinations 1 to 3, no duplicates, none of them an origin
     *
     * @throws InvalidRoute with the reason
     */
    public function __construct(array $origins, array $destinations)
    {
        $this->origins = self::side($origins, 'origin');
        $this->destinations = self::side($destinations, 'destination');

        foreach ($this->origins as $origin) {
            if (\in_array($origin, $this->destinations, true)) {
                throw new InvalidRoute(\sprintf('%s is both an origin and a destination.', $origin->value));
            }
        }
    }

    /**
     * The airport pairs a search in this direction asks for, in the route's
     * order: ab every origin with every destination, ba every destination
     * with every origin.
     *
     * @return non-empty-list<AirportPair>
     */
    public function pairs(Direction $direction): array
    {
        [$from, $to] = Direction::AToB === $direction
            ? [$this->origins, $this->destinations]
            : [$this->destinations, $this->origins];

        return array_merge(...array_map(
            static fn (Airport $start): array => array_map(
                static fn (Airport $end): AirportPair => new AirportPair($start, $end),
                $to,
            ),
            $from,
        ));
    }

    /**
     * @param list<Airport> $airports
     *
     * @return non-empty-list<Airport>
     */
    private static function side(array $airports, string $side): array
    {
        if ([] === $airports || \count($airports) > self::MAX_AIRPORTS_PER_SIDE) {
            throw new InvalidRoute(\sprintf('A route needs 1 to %d %s airports.', self::MAX_AIRPORTS_PER_SIDE, $side));
        }

        foreach ($airports as $i => $airport) {
            if (\in_array($airport, \array_slice($airports, 0, $i), true)) {
                throw new InvalidRoute(\sprintf('%s appears twice among the %s airports.', $airport->value, $side));
            }
        }

        return $airports;
    }
}
