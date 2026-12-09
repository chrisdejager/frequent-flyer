<?php

declare(strict_types=1);

namespace App\Tests\Domain\Rules;

use App\Domain\Flight\Airport;
use App\Domain\Flight\Carrier;
use App\Domain\Flight\Itinerary;
use App\Domain\Flight\Money;
use App\Domain\Flight\Segment;
use App\Domain\Rules\NoSelfTransfer;
use PHPUnit\Framework\TestCase;

final class NoSelfTransferTest extends TestCase
{
    public function test_a_self_transfer_is_rejected_with_its_reason(): void
    {
        $selfTransfer = self::amsArnTku(selfTransfer: true);

        self::assertFalse((new NoSelfTransfer())->isSatisfiedBy($selfTransfer));
        self::assertSame(
            'Self-transfer: separate tickets, bags are not checked through.',
            (new NoSelfTransfer())->reasonFor($selfTransfer),
        );
    }

    public function test_a_through_ticket_is_accepted(): void
    {
        self::assertTrue((new NoSelfTransfer())->isSatisfiedBy(self::amsArnTku(selfTransfer: false)));
    }

    private static function amsArnTku(bool $selfTransfer): Itinerary
    {
        return new Itinerary(
            [
                new Segment(Airport::Ams, Airport::Arn, new \DateTimeImmutable('2026-10-29 09:00'), new \DateTimeImmutable('2026-10-29 11:00'), 'SK552', Carrier::Sas),
                new Segment(Airport::Arn, Airport::Tku, new \DateTimeImmutable('2026-10-29 12:30'), new \DateTimeImmutable('2026-10-29 14:10'), 'AY721', Carrier::Finnair),
            ],
            Money::fromEuros(150),
            selfTransfer: $selfTransfer,
        );
    }
}
