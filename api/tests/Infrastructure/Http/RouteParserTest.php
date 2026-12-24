<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Domain\Flight\Airport;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\Route;
use App\Infrastructure\Http\RouteParser;
use App\Tests\Support\RouteExamples;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

/** The shared route examples (contracts/route-examples.json), read by the backend's parser. */
final class RouteParserTest extends TestCase
{
    #[DataProviderExternal(RouteExamples::class, 'valid')]
    public function test_every_valid_example_parses(string $raw): void
    {
        $this->expectNotToPerformAssertions();

        new RouteParser()->parse($raw);
    }

    public function test_the_default_route_has_its_airports(): void
    {
        self::assertEquals(
            new Route([Airport::Ams], [Airport::Hel, Airport::Tku]),
            new RouteParser()->parse(RouteExamples::defaultRoute()),
        );
    }

    #[DataProviderExternal(RouteExamples::class, 'invalid')]
    public function test_every_invalid_example_is_refused_with_exactly_its_reason(string $raw, string $reason): void
    {
        try {
            new RouteParser()->parse($raw);
            self::fail('The route was accepted.');
        } catch (InvalidRoute $e) {
            self::assertSame($reason, $e->getMessage());
        }
    }

    /**
     * Shapes the shared examples leave out, each refused with its reason.
     */
    #[DataProvider('otherShapes')]
    public function test_other_shapes_are_refused(string $raw, string $reason): void
    {
        $this->expectException(InvalidRoute::class);
        $this->expectExceptionMessage($reason);

        new RouteParser()->parse($raw);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function otherShapes(): iterable
    {
        $route = static fn (string $v, string $from, string $to): string => \sprintf(
            '{"v":%s,"from":%s,"to":%s,"conditions":{},"exceptions":[]}',
            $v,
            $from,
            $to,
        );

        yield 'an empty string' => ['', 'The route is not valid JSON.'];
        yield 'a number' => ['1', 'The route must be a JSON object.'];
        yield 'no v' => ['{"from":["AMS"],"to":["HEL"],"conditions":{},"exceptions":[]}', 'The route has no "v".'];
        yield 'no from' => ['{"v":1,"to":["HEL"],"conditions":{},"exceptions":[]}', 'The route has no "from".'];
        yield 'no to' => ['{"v":1,"from":["AMS"],"conditions":{},"exceptions":[]}', 'The route has no "to".'];
        yield 'v as text' => [$route('"1"', '["AMS"]', '["HEL"]'), 'Only route version 1 is supported.'];
        yield 'destinations not a list' => [$route('1', '["AMS"]', '{"0":"HEL"}'), '"to" must be a list of airport codes.'];
        yield 'an airport that is not text' => [$route('1', '["AMS", 1]', '["HEL"]'), '"from" must be a list of airport codes.'];
        yield 'an unknown origin' => [$route('1', '["ams"]', '["HEL"]'), 'Unknown airport "ams".'];
        yield 'a numeric unknown key' => ['{"v":1,"from":["AMS"],"to":["HEL"],"conditions":{},"exceptions":[],"0":1}', 'Unknown key "0" in the route.'];
    }
}
