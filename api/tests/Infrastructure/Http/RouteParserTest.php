<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Http;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Route\ConditionOverrides;
use App\Domain\Route\InvalidRoute;
use App\Domain\Route\LocalTime;
use App\Domain\Route\NoLimit;
use App\Domain\Route\PairOverride;
use App\Infrastructure\Http\RouteParser;
use App\Tests\Support\RouteExamples;
use App\Tests\Support\Routes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

/** The shared route examples (contracts/route-examples.json), read by the backend's parser. */
final class RouteParserTest extends TestCase
{
    /** The default route's general conditions, as JSON. */
    private const CONDITIONS = '{"airlines":["AY","SK","KL"],"maxStops":1,"maxConnectionMinutes":120,"connectVia":["ARN","CPH"],"ab":{"leaveFrom":null,"arriveBy":null},"ba":{"leaveFrom":null,"arriveBy":null}}';

    #[DataProviderExternal(RouteExamples::class, 'valid')]
    public function test_every_valid_example_parses(string $raw): void
    {
        $this->expectNotToPerformAssertions();

        new RouteParser()->parse($raw);
    }

    public function test_the_default_route_has_its_airports_conditions_and_exception(): void
    {
        self::assertEquals(Routes::defaultRoute(), new RouteParser()->parse(RouteExamples::defaultRoute()));
    }

    public function test_every_condition_is_read_and_null_in_an_exception_is_no_limit(): void
    {
        $expected = Routes::route(
            [Airport::Ams, Airport::Cph],
            [Airport::Hel],
            Routes::conditions(
                airlines: [Carrier::Klm],
                maxStops: 0,
                maxConnectionMinutes: 720,
                connectVia: [],
                aToB: Routes::window('06:00', '23:59'),
                bToA: Routes::window('00:00', null),
            ),
            new PairOverride(new AirportPair(Airport::Cph, Airport::Hel), new ConditionOverrides(
                airlines: [Carrier::Sas, Carrier::Finnair],
                maxStops: 1,
                maxConnectionMinutes: 90,
                connectVia: [Airport::Arn],
                aToBEarliestDeparture: NoLimit::NoLimit,
                aToBLatestArrival: LocalTime::fromString('21:00'),
                bToAEarliestDeparture: LocalTime::fromString('12:00'),
                bToALatestArrival: NoLimit::NoLimit,
            )),
        );

        self::assertEquals($expected, new RouteParser()->parse(RouteExamples::named('every condition set, an exception with no limits')));
    }

    public function test_conditions_left_out_of_an_exception_are_as_the_route(): void
    {
        $route = new RouteParser()->parse(self::withException('{"pair":["AMS","HEL"],"conditions":{}}'));

        self::assertEquals(Routes::conditions(), $route->conditionsFor(new AirportPair(Airport::Ams, Airport::Hel)));
    }

    public function test_a_time_window_left_out_of_an_exception_is_as_the_route(): void
    {
        $route = new RouteParser()->parse(self::withException('{"pair":["AMS","HEL"],"conditions":{"ab":{},"maxStops":0}}'));

        self::assertEquals(Routes::conditions(maxStops: 0), $route->conditionsFor(new AirportPair(Airport::Ams, Airport::Hel)));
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
            '{"v":%s,"from":%s,"to":%s,"conditions":%s,"exceptions":[]}',
            $v,
            $from,
            $to,
            self::CONDITIONS,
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
        yield 'an airline that is not text' => [self::withConditions('"airlines":["AY",1]'), '"airlines" must be a list of airline codes.'];
        yield 'connectVia not a list' => [self::withConditions('"connectVia":"ARN"'), '"connectVia" must be a list of airport codes.'];
        yield 'a connection airport that is not text' => [self::withConditions('"connectVia":[null]'), '"connectVia" must be a list of airport codes.'];
        yield 'maxConnectionMinutes as a decimal number' => [self::withConditions('"maxConnectionMinutes":90.5'), '"maxConnectionMinutes" must be a whole number, written without a decimal point.'];
        yield 'ba not an object' => [self::withConditions('"ba":[]'), '"ba" must be an object.'];
        yield 'arriveBy as a number' => [self::withConditions('"ba":{"leaveFrom":null,"arriveBy":21}'), '"arriveBy" must be a time as "HH:MM" or null.'];
        yield 'an exception pair of three airports' => [self::withException('{"pair":["AMS","HEL","TKU"],"conditions":{}}'), 'An exception\'s "pair" must be two airport codes.'];
        yield 'an exception pair that is not a list' => [self::withException('{"pair":"AMS-HEL","conditions":{}}'), 'An exception\'s "pair" must be two airport codes.'];
        yield 'an exception pair with a number' => [self::withException('{"pair":["AMS",1],"conditions":{}}'), 'An exception\'s "pair" must be two airport codes.'];
        yield 'an exception pair as an object' => [self::withException('{"pair":{"from":"AMS","to":"HEL"},"conditions":{}}'), 'An exception\'s "pair" must be two airport codes.'];
        yield 'an exception\'s airlines with an unknown one' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"airlines":["XX"]}}'), 'In the exception for AMS→HEL: Unknown airline "XX".'];
        yield 'an exception\'s connectVia not a list' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"connectVia":"ARN"}}'), 'In the exception for AMS→HEL: "connectVia" must be a list of airport codes.'];
        yield 'an exception\'s maxConnectionMinutes as text' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"maxConnectionMinutes":"60"}}'), 'In the exception for AMS→HEL: "maxConnectionMinutes" must be a whole number.'];
        yield 'an exception\'s ba not an object' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ba":"12:00"}}'), 'In the exception for AMS→HEL: "ba" must be an object.'];
        yield 'an exception\'s ab not an object' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ab":[]}}'), 'In the exception for AMS→HEL: "ab" must be an object.'];
        yield 'an exception\'s time as a number' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ba":{"arriveBy":21}}}'), 'In the exception for AMS→HEL: "arriveBy" must be a time as "HH:MM" or null.'];
        yield 'an exception\'s leaveFrom 7:00' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ab":{"leaveFrom":"7:00"}}}'), 'In the exception for AMS→HEL: "7:00" is not a time: write HH:MM, from 00:00 to 23:59.'];
        yield 'an exception\'s ba leaveFrom 24:00' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ba":{"leaveFrom":"24:00"}}}'), 'In the exception for AMS→HEL: "24:00" is not a time: write HH:MM, from 00:00 to 23:59.'];
        yield 'an exception\'s ba arriveBy 24:00' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ba":{"arriveBy":"24:00"}}}'), 'In the exception for AMS→HEL: "24:00" is not a time: write HH:MM, from 00:00 to 23:59.'];
        yield 'an exception\'s connectVia null' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"connectVia":null}}'), 'In the exception for AMS→HEL: "connectVia" cannot be null: leave it out to use the route\'s.'];
        yield 'an exception\'s maxConnectionMinutes null' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"maxConnectionMinutes":null}}'), 'In the exception for AMS→HEL: "maxConnectionMinutes" cannot be null: leave it out to use the route\'s.'];
        yield 'an exception\'s ba null' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ba":null}}'), 'In the exception for AMS→HEL: "ba" cannot be null: leave it out to use the route\'s.'];
        yield 'maxStops true' => [self::withConditions('"maxStops":true'), '"maxStops" must be a whole number.'];
        yield 'maxConnectionMinutes null' => [self::withConditions('"maxConnectionMinutes":null'), '"maxConnectionMinutes" must be a whole number.'];
        yield 'an exception\'s unknown key in ba' => [self::withException('{"pair":["AMS","HEL"],"conditions":{"ba":{"x":1}}}'), 'In the exception for AMS→HEL: Unknown key "x" in "ba".'];
    }

    /** AMS to HEL and TKU with the default route's conditions, one of them replaced: '"key":value'. */
    private static function withConditions(string $replacement): string
    {
        $key = strstr($replacement, ':', true);
        self::assertIsString($key);
        $conditions = preg_replace('/'.preg_quote($key, '/').':(\[[^\]]*\]|\{[^}]*\}|[^,}]+)/', $replacement, self::CONDITIONS, 1, $count);
        self::assertSame(1, $count, $key.' is one of the conditions');

        return \sprintf('{"v":1,"from":["AMS"],"to":["HEL","TKU"],"conditions":%s,"exceptions":[]}', $conditions);
    }

    /** AMS to HEL and TKU with the default route's conditions and this one exception. */
    private static function withException(string $exception): string
    {
        return \sprintf('{"v":1,"from":["AMS"],"to":["HEL","TKU"],"conditions":%s,"exceptions":[%s]}', self::CONDITIONS, $exception);
    }
}
