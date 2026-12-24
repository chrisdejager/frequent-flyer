<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Flight\Airport;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\Route;

/**
 * A route as the address, the API and the log hold it (route format version 1,
 * ADR-0009) → Route. The shape is checked here: JSON, the version, the keys,
 * types and known codes; what it means is checked by the domain. Every reason
 * is word for word the one in contracts/route-examples.json.
 */
final readonly class RouteParser
{
    private const KEYS = ['v', 'from', 'to', 'conditions', 'exceptions'];

    /** @throws InvalidRoute with the reason */
    public function parse(string $json): Route
    {
        $route = self::object($json);
        self::checkKeys($route);

        if (1 !== $route['v']) {
            throw new InvalidRoute('Only route version 1 is supported.');
        }

        // conditions and exceptions are only required to be present yet: the
        // rules are still the default route's (Your own route, slice 2).
        return new Route(self::airports($route, 'from'), self::airports($route, 'to'));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function object(string $json): array
    {
        try {
            $decoded = json_decode($json, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidRoute('The route is not valid JSON.');
        }

        if (!$decoded instanceof \stdClass) {
            throw new InvalidRoute('The route must be a JSON object.');
        }

        return get_object_vars($decoded);
    }

    /**
     * @param array<array-key, mixed> $route
     */
    private static function checkKeys(array $route): void
    {
        foreach (array_keys($route) as $key) {
            if (!\in_array($key, self::KEYS, true)) {
                throw new InvalidRoute(\sprintf('Unknown key "%s" in the route.', $key));
            }
        }

        foreach (self::KEYS as $key) {
            if (!\array_key_exists($key, $route)) {
                throw new InvalidRoute(\sprintf('The route has no "%s".', $key));
            }
        }
    }

    /**
     * @param array<array-key, mixed> $route
     *
     * @return list<Airport>
     */
    private static function airports(array $route, string $side): array
    {
        $codes = $route[$side];

        if (!\is_array($codes)) {
            throw new InvalidRoute(\sprintf('"%s" must be a list of airport codes.', $side));
        }

        $airports = [];

        foreach ($codes as $code) {
            if (!\is_string($code)) {
                throw new InvalidRoute(\sprintf('"%s" must be a list of airport codes.', $side));
            }

            $airports[] = Airport::tryFrom($code) ?? throw new InvalidRoute(\sprintf('Unknown airport "%s".', $code));
        }

        return $airports;
    }
}
