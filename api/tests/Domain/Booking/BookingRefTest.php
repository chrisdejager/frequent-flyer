<?php

declare(strict_types=1);

namespace App\Tests\Domain\Booking;

use App\Domain\Booking\BookingRef;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BookingRefTest extends TestCase
{
    /** An ignav_id as measured in a search response. */
    private const REF = '0ea5aa41342f00000056346ef96d746d';

    public function test_32_lowercase_hex_is_a_ref(): void
    {
        self::assertSame(self::REF, BookingRef::tryFrom(self::REF)?->value);
    }

    #[DataProvider('notRefs')]
    public function test_anything_else_is_not_a_ref(mixed $raw): void
    {
        self::assertNull(BookingRef::tryFrom($raw));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notRefs(): iterable
    {
        yield 'empty' => [''];
        yield '31 characters' => [substr(self::REF, 1)];
        yield '33 characters, one more in front' => ['a'.self::REF];
        yield '33 characters, one more behind' => [self::REF.'a'];
        yield 'upper case' => [strtoupper(self::REF)];
        yield 'not hex' => ['0ea5aa41342f00000056346ef96d746z'];
        yield 'trailing newline' => [self::REF."\n"];
        yield 'a list' => [['x']];
        yield 'null' => [null];
        yield 'a number' => [123];
    }
}
