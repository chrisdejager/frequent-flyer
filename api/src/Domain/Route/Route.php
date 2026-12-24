<?php

declare(strict_types=1);

namespace App\Domain\Route;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Direction;

/**
 * What you set up once: one to three origin airports and one to three
 * destination airports, none on both sides, the conditions a flight must
 * meet, and exceptions: other conditions for one airport pair, both ways.
 * A → B (ab) flies from the origins to the destinations, B → A (ba) back.
 */
final readonly class Route
{
    private const MAX_AIRPORTS_PER_SIDE = 3;

    /** @var non-empty-list<Airport> */
    private array $origins;

    /** @var non-empty-list<Airport> */
    private array $destinations;

    /** @var list<array{AirportPair, Conditions}> each exception's pair with its conditions, applied */
    private array $exceptions;

    /**
     * @param list<Airport>      $origins      1 to 3, no duplicates
     * @param list<Airport>      $destinations 1 to 3, no duplicates, none of them an origin
     * @param list<PairOverride> $overrides    each for a pair of an origin and a destination, at most one per pair
     *
     * @throws InvalidRoute with the reason
     */
    public function __construct(array $origins, array $destinations, private Conditions $conditions, array $overrides)
    {
        $this->origins = self::side($origins, 'origin');
        $this->destinations = self::side($destinations, 'destination');

        foreach ($this->origins as $origin) {
            if (\in_array($origin, $this->destinations, true)) {
                throw new InvalidRoute(\sprintf('%s is both an origin and a destination.', $origin->value));
            }
        }

        $this->exceptions = $this->exceptions($overrides);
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
     * The conditions a flight between these airports must meet, either way
     * round: its exception's, else the route's.
     */
    public function conditionsFor(AirportPair $pair): Conditions
    {
        foreach ($this->exceptions as [$exceptionPair, $conditions]) {
            if ($exceptionPair->sameAirports($pair)) {
                return $conditions;
            }
        }

        return $this->conditions;
    }

    /**
     * Every exception checked, with its conditions applied, so a route that
     * cannot be searched is refused before any search.
     *
     * @param list<PairOverride> $overrides
     *
     * @return list<array{AirportPair, Conditions}>
     *
     * @throws InvalidRoute
     */
    private function exceptions(array $overrides): array
    {
        $exceptions = [];

        foreach ($overrides as $override) {
            $pair = $override->pair;

            if (!\in_array($pair->from, $this->origins, true) || !\in_array($pair->to, $this->destinations, true)) {
                throw new InvalidRoute(\sprintf('The exception for %s is not for an airport pair of the route.', $pair->name()));
            }

            foreach ($exceptions as [$earlier]) {
                if ($earlier->sameAirports($pair)) {
                    throw new InvalidRoute(\sprintf('There are two exceptions for %s.', $pair->name()));
                }
            }

            try {
                $exceptions[] = [$pair, $override->overrides->applyTo($this->conditions)];
            } catch (InvalidRoute $reason) {
                throw InvalidRoute::inException($pair, $reason);
            }
        }

        return $exceptions;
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
