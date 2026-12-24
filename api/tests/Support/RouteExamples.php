<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;

/**
 * The route examples both test suites read (contracts/route-examples.json at
 * the repo root): /contracts in the php container, /repo/contracts in a gate.
 * A raw route is the string as ?route= holds it, decoded.
 */
final class RouteExamples
{
    private const FILE = __DIR__.'/../../../contracts/route-examples.json';

    /**
     * @return iterable<string, array{string}> name => [raw]
     */
    public static function valid(): iterable
    {
        for ($i = 0, $n = self::examples()->count('valid'); $i < $n; ++$i) {
            yield self::string("valid.$i.name") => [self::string("valid.$i.raw")];
        }
    }

    /**
     * @return iterable<string, array{string, string}> name => [raw, reason]
     */
    public static function invalid(): iterable
    {
        for ($i = 0, $n = self::examples()->count('invalid'); $i < $n; ++$i) {
            yield self::string("invalid.$i.name") => [self::string("invalid.$i.raw"), self::string("invalid.$i.reason")];
        }
    }

    /** The raw route of the valid example with this name. */
    public static function named(string $name): string
    {
        foreach (self::valid() as $exampleName => [$raw]) {
            if ($exampleName === $name) {
                return $raw;
            }
        }

        Assert::fail(\sprintf('No valid route example "%s".', $name));
    }

    /** The raw default route: the first valid example. */
    public static function defaultRoute(): string
    {
        Assert::assertSame('default route', self::string('valid.0.name'));

        return self::string('valid.0.raw');
    }

    /**
     * A search on the default route, as the frontend sends it; $query
     * replaces a parameter, or leaves it out when null.
     *
     * @param array<string, string|null> $query
     */
    public static function search(array $query = []): string
    {
        return '/api/search?'.http_build_query(array_filter(
            [...['date' => '2026-10-29', 'direction' => 'ab', 'route' => self::defaultRoute(), 'traveller' => 'default'], ...$query],
            static fn (?string $value): bool => null !== $value,
        ));
    }

    private static function string(string $path): string
    {
        $value = self::examples()->get($path);
        Assert::assertIsString($value, $path);

        return $value;
    }

    private static function examples(): JsonBody
    {
        $content = file_get_contents(self::FILE);
        Assert::assertIsString($content, 'contracts/route-examples.json is mounted (compose.yaml)');

        return JsonBody::of($content);
    }
}
