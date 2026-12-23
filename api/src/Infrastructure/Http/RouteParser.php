<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Route\ConditionOverrides;
use App\Domain\Route\Conditions;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\LocalTime;
use App\Domain\Route\NoLimit;
use App\Domain\Route\PairOverride;
use App\Domain\Route\Route;
use App\Domain\Route\TimeWindow;

/**
 * A route as the address, the API and the log hold it (route format version 1,
 * ADR-0009) → Route. The shape is checked here: JSON, the version, the keys,
 * types and known codes; what it means is checked by the domain. Every reason
 * is word for word the one in contracts/route-examples.json.
 */
final readonly class RouteParser
{
    private const KEYS = ['v', 'from', 'to', 'conditions', 'exceptions'];
    private const CONDITION_KEYS = ['airlines', 'maxStops', 'maxConnectionMinutes', 'connectVia', 'ab', 'ba'];
    private const WINDOW_KEYS = ['leaveFrom', 'arriveBy'];
    private const EXCEPTION_KEYS = ['pair', 'conditions'];

    /** @throws InvalidRoute with the reason */
    public function parse(string $json): Route
    {
        $route = self::object(self::decode($json), 'The route must be a JSON object.');
        self::checkKeys($route, self::KEYS, self::KEYS, 'the route');

        if (1 !== $route['v']) {
            throw new InvalidRoute('Only route version 1 is supported.');
        }

        return new Route(
            self::airports($route['from'], 'from'),
            self::airports($route['to'], 'to'),
            self::conditions($route['conditions']),
            self::exceptions($route['exceptions']),
        );
    }

    private static function decode(string $json): mixed
    {
        try {
            return json_decode($json, flags: \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new InvalidRoute('The route is not valid JSON.');
        }
    }

    /**
     * A JSON object's members; JSON is decoded as objects, so {} and [] differ.
     *
     * @return array<array-key, mixed>
     */
    private static function object(mixed $value, string $reason): array
    {
        if (!$value instanceof \stdClass) {
            throw new InvalidRoute($reason);
        }

        return get_object_vars($value);
    }

    /**
     * @param array<array-key, mixed> $object
     * @param list<string>            $known
     * @param list<string>            $required
     */
    private static function checkKeys(array $object, array $known, array $required, string $where): void
    {
        foreach (array_keys($object) as $key) {
            if (!\in_array($key, $known, true)) {
                throw new InvalidRoute(\sprintf('Unknown key "%s" in %s.', $key, $where));
            }
        }

        foreach ($required as $key) {
            if (!\array_key_exists($key, $object)) {
                throw new InvalidRoute(\sprintf('%s has no "%s".', ucfirst($where), $key));
            }
        }
    }

    private static function conditions(mixed $value): Conditions
    {
        $conditions = self::object($value, '"conditions" must be an object.');
        self::checkKeys($conditions, self::CONDITION_KEYS, self::CONDITION_KEYS, '"conditions"');

        return new Conditions(
            self::airlines($conditions['airlines'], 'airlines'),
            self::integer($conditions['maxStops'], 'maxStops'),
            self::integer($conditions['maxConnectionMinutes'], 'maxConnectionMinutes'),
            self::airports($conditions['connectVia'], 'connectVia'),
            self::window($conditions['ab'], 'ab'),
            self::window($conditions['ba'], 'ba'),
        );
    }

    private static function window(mixed $value, string $key): TimeWindow
    {
        $window = self::object($value, \sprintf('"%s" must be an object.', $key));
        self::checkKeys($window, self::WINDOW_KEYS, self::WINDOW_KEYS, \sprintf('"%s"', $key));

        return new TimeWindow(self::time($window['leaveFrom'], 'leaveFrom'), self::time($window['arriveBy'], 'arriveBy'));
    }

    /** null = no limit. */
    private static function time(mixed $value, string $key): ?LocalTime
    {
        if (null === $value) {
            return null;
        }

        if (!\is_string($value)) {
            throw new InvalidRoute(\sprintf('"%s" must be a time as "HH:MM" or null.', $key));
        }

        return LocalTime::fromString($value);
    }

    /**
     * @return list<PairOverride>
     */
    private static function exceptions(mixed $value): array
    {
        if (!\is_array($value)) {
            throw new InvalidRoute('"exceptions" must be a list.');
        }

        $exceptions = [];

        foreach ($value as $exception) {
            $exceptions[] = self::exception($exception);
        }

        return $exceptions;
    }

    private static function exception(mixed $value): PairOverride
    {
        $exception = self::object($value, 'An exception must be an object.');
        self::checkKeys($exception, self::EXCEPTION_KEYS, self::EXCEPTION_KEYS, 'an exception');

        $pair = self::pair($exception['pair']);

        try {
            return new PairOverride($pair, self::overrides($exception['conditions']));
        } catch (InvalidRoute $reason) {
            throw InvalidRoute::inException($pair, $reason);
        }
    }

    private static function pair(mixed $value): AirportPair
    {
        $reason = 'An exception\'s "pair" must be two airport codes.';

        if (!\is_array($value) || 2 !== \count($value)) {
            throw new InvalidRoute($reason);
        }

        [$from, $to] = self::codes($value, $reason, Airport::tryFrom(...), 'Unknown airport "%s".');

        return new AirportPair($from, $to);
    }

    /**
     * Each condition optional: absent = as the route; null = no limit, for a
     * time only. The reasons are the route's; the caller says which exception.
     */
    private static function overrides(mixed $value): ConditionOverrides
    {
        $conditions = self::object($value, '"conditions" must be an object.');
        self::checkKeys($conditions, self::CONDITION_KEYS, [], '"conditions"');
        [$aToBEarliest, $aToBLatest] = self::windowOverrides($conditions, 'ab');
        [$bToAEarliest, $bToALatest] = self::windowOverrides($conditions, 'ba');

        return new ConditionOverrides(
            self::override($conditions, 'airlines', self::airlines(...)),
            self::override($conditions, 'maxStops', self::integer(...)),
            self::override($conditions, 'maxConnectionMinutes', self::integer(...)),
            self::override($conditions, 'connectVia', self::airports(...)),
            $aToBEarliest,
            $aToBLatest,
            $bToAEarliest,
            $bToALatest,
        );
    }

    /**
     * @param array<array-key, mixed> $conditions
     *
     * @return array{LocalTime|NoLimit|null, LocalTime|NoLimit|null} leave from, arrive by
     */
    private static function windowOverrides(array $conditions, string $key): array
    {
        $window = self::override($conditions, $key, static fn (mixed $value, string $key): array => self::object(
            $value,
            \sprintf('"%s" must be an object.', $key),
        )) ?? [];
        self::checkKeys($window, self::WINDOW_KEYS, [], \sprintf('"%s"', $key));

        return [
            self::optional($window, 'leaveFrom', self::timeOverride(...)),
            self::optional($window, 'arriveBy', self::timeOverride(...)),
        ];
    }

    private static function timeOverride(mixed $value, string $key): LocalTime|NoLimit
    {
        return self::time($value, $key) ?? NoLimit::NoLimit;
    }

    /**
     * An exception's condition read by $read, or null when it is absent (as
     * the route). null is refused: only a time can be "no limit".
     *
     * @template T
     *
     * @param array<array-key, mixed>   $object
     * @param callable(mixed, string): T $read
     *
     * @return T|null
     */
    private static function override(array $object, string $key, callable $read): mixed
    {
        if (\array_key_exists($key, $object) && null === $object[$key]) {
            throw new InvalidRoute(\sprintf('"%s" cannot be null: leave it out to use the route\'s.', $key));
        }

        return self::optional($object, $key, $read);
    }

    /**
     * The member read by $read, or null when it is absent.
     *
     * @template T
     *
     * @param array<array-key, mixed>   $object
     * @param callable(mixed, string): T $read
     *
     * @return T|null
     */
    private static function optional(array $object, string $key, callable $read): mixed
    {
        return \array_key_exists($key, $object) ? $read($object[$key], $key) : null;
    }

    private static function integer(mixed $value, string $key): int
    {
        if (\is_int($value)) {
            return $value;
        }

        throw new InvalidRoute(\is_float($value)
            ? \sprintf('"%s" must be a whole number, written without a decimal point.', $key)
            : \sprintf('"%s" must be a whole number.', $key));
    }

    /**
     * @return list<Carrier>
     */
    private static function airlines(mixed $value, string $key): array
    {
        return self::codes($value, \sprintf('"%s" must be a list of airline codes.', $key), Carrier::tryFrom(...), 'Unknown airline "%s".');
    }

    /**
     * @return list<Airport>
     */
    private static function airports(mixed $value, string $key): array
    {
        return self::codes($value, \sprintf('"%s" must be a list of airport codes.', $key), Airport::tryFrom(...), 'Unknown airport "%s".');
    }

    /**
     * A JSON list of known codes.
     *
     * @template T of Airport|Carrier
     *
     * @param callable(string): ?T $tryFrom
     *
     * @return list<T>
     */
    private static function codes(mixed $value, string $notAList, callable $tryFrom, string $unknown): array
    {
        if (!\is_array($value)) {
            throw new InvalidRoute($notAList);
        }

        $known = [];

        foreach ($value as $code) {
            if (!\is_string($code)) {
                throw new InvalidRoute($notAList);
            }

            $known[] = $tryFrom($code) ?? throw new InvalidRoute(\sprintf($unknown, $code));
        }

        return $known;
    }
}
