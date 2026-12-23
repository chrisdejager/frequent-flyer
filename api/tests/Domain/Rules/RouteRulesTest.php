<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\AirportPair;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Direction;
use App\Domain\Route\ConditionOverrides;
use App\Domain\Route\PairOverride;
use App\Domain\Rules\RouteRules;
use App\Tests\Support\Itineraries;
use App\Tests\Support\Routes;
use PHPUnit\Framework\TestCase;

final class RouteRulesTest extends TestCase
{
    public function test_on_the_default_route_helsinki_with_a_connection_is_dropped(): void
    {
        self::assertSame(
            '1 connection(s), at most 0 allowed.',
            self::defaultRules()->rejectionReason(Itineraries::oneStop(Airport::Ams, Airport::Cph, Airport::Hel)),
        );
    }

    public function test_on_the_default_route_turku_with_one_connection_is_kept(): void
    {
        self::assertNull(self::defaultRules()->rejectionReason(Itineraries::oneStop(Airport::Ams, Airport::Arn, Airport::Tku)));
    }

    public function test_on_the_default_route_turku_via_helsinki_is_dropped(): void
    {
        self::assertSame(
            'Connection via HEL is not allowed (allowed: ARN, CPH).',
            self::defaultRules()->rejectionReason(Itineraries::oneStop(Airport::Ams, Airport::Hel, Airport::Tku)),
        );
    }

    public function test_on_the_default_route_turku_has_no_time_window(): void
    {
        $lateToTurku = Itineraries::direct(Airport::Ams, Airport::Tku, '2026-10-29T20:00:00Z', '2026-10-29T22:30:00Z', Carrier::Sas);

        self::assertNull(self::defaultRules()->rejectionReason($lateToTurku));
    }

    public function test_on_the_default_route_arriving_in_helsinki_after_21_local_is_dropped(): void
    {
        $late = Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T16:30:00Z', '2026-10-29T19:15:00Z');

        self::assertSame(
            'Arrival at HEL at 2026-10-29 21:15 local time, after 21:00.',
            self::defaultRules()->rejectionReason($late),
        );
    }

    public function test_on_the_default_route_the_return_from_helsinki_follows_its_exception(): void
    {
        $rules = RouteRules::for(Routes::defaultRoute(), Direction::BToA);
        $aroundNoon = Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-29T10:30:00Z', '2026-10-29T13:00:00Z');
        $morning = Itineraries::direct(Airport::Hel, Airport::Ams, '2026-10-29T08:00:00Z', '2026-10-29T10:30:00Z');

        self::assertNull($rules->rejectionReason($aroundNoon), '12:30 in Helsinki');
        self::assertSame('Departure from HEL at 2026-10-29 10:00 local time, before 12:00.', $rules->rejectionReason($morning));
    }

    public function test_the_general_conditions_hold_for_a_pair_without_an_exception(): void
    {
        $longConnection = Itineraries::oneStop(Airport::Ams, Airport::Arn, Airport::Tku, 121);
        $otherAirline = Itineraries::direct(Airport::Ams, Airport::Tku, '2026-10-29T09:00:00Z', '2026-10-29T12:00:00Z');
        $rules = RouteRules::for(Routes::route([Airport::Ams], [Airport::Tku], Routes::conditions(airlines: [Carrier::Sas])), Direction::AToB);

        self::assertSame('Connection time longer than 120 minutes.', $rules->rejectionReason($longConnection));
        self::assertSame('Airline AY is not allowed (allowed: SAS).', $rules->rejectionReason($otherAirline));
    }

    public function test_the_reason_is_that_of_the_itinerary_s_own_pair(): void
    {
        // Two pairs with different limits: each itinerary is judged by its own.
        $route = Routes::route(
            [Airport::Ams, Airport::Cph],
            [Airport::Hel],
            Routes::conditions(maxConnectionMinutes: 60),
            new PairOverride(new AirportPair(Airport::Cph, Airport::Hel), new ConditionOverrides(maxConnectionMinutes: 120)),
        );
        $rules = RouteRules::for($route, Direction::AToB);

        self::assertSame('Connection time longer than 60 minutes.', $rules->rejectionReason(Itineraries::oneStop(Airport::Ams, Airport::Arn, Airport::Hel, 90)));
        self::assertNull($rules->rejectionReason(Itineraries::oneStop(Airport::Cph, Airport::Arn, Airport::Hel, 90)));
    }

    public function test_another_airport_pair_is_the_first_reason(): void
    {
        // AMS→CPH→ARN breaks two rules: it serves no searched pair and it is a
        // self-transfer. The coarsest reason comes first.
        self::assertSame(
            'AMS→ARN is not one of the searched airport pairs (AMS→HEL, AMS→TKU).',
            self::defaultRules()->rejectionReason(Itineraries::oneStop(Airport::Ams, Airport::Cph, Airport::Arn, selfTransfer: true)),
        );
    }

    public function test_a_self_transfer_on_a_searched_pair_comes_before_its_own_rules(): void
    {
        // Also a connection of three hours: the self-transfer reason comes first.
        self::assertSame(
            'Self-transfer: separate tickets, bags are not checked through.',
            self::defaultRules()->rejectionReason(Itineraries::oneStop(Airport::Ams, Airport::Arn, Airport::Tku, 180, selfTransfer: true)),
        );
    }

    public function test_filter_keeps_only_valid_options_in_order_and_renumbers(): void
    {
        $good = Itineraries::direct(Airport::Ams, Airport::Hel, '2026-10-29T11:00:00Z', '2026-10-29T14:00:00Z');
        $alsoGood = Itineraries::oneStop(Airport::Ams, Airport::Arn, Airport::Tku);
        $bad = Itineraries::oneStop(Airport::Ams, Airport::Cph, Airport::Hel);

        $kept = self::defaultRules()->filter([$bad, $good, $bad, $alsoGood]);

        self::assertSame([$good, $alsoGood], $kept);
    }

    private static function defaultRules(): RouteRules
    {
        return RouteRules::for(Routes::defaultRoute(), Direction::AToB);
    }
}
