<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\RequestId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestIdTest extends TestCase
{
    #[DataProvider('validHeaders')]
    public function test_a_valid_header_is_taken_as_is(string $header): void
    {
        self::assertSame($header, RequestId::fromHeader($header)?->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validHeaders(): iterable
    {
        yield 'a generated one' => ['9b3f6e02d1c84a55'];
        yield '8 characters, the shortest' => ['abcdefgh'];
        yield '64 characters, the longest' => [str_repeat('a', 64)];
        yield 'every allowed kind of character' => ['Az09._-x'];
        yield 'a UUID' => ['0f8fad5b-d9cb-469f-a165-70867728950e'];
    }

    #[DataProvider('invalidHeaders')]
    public function test_a_header_too_short_too_long_or_with_other_characters_is_refused(?string $header): void
    {
        self::assertNull(RequestId::fromHeader($header));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function invalidHeaders(): iterable
    {
        yield '7 characters' => ['abcdefg'];
        yield '65 characters' => [str_repeat('a', 65)];
        yield 'a space' => ['abcd efgh'];
        yield 'a trailing newline' => ["abcdefgh\n"];
        yield 'a brace' => ['abcd{efgh'];
        yield 'a brace before 8 valid characters' => ['{abcdefgh'];
        yield 'a brace after 8 valid characters' => ['abcdefgh{'];
        yield 'empty' => [''];
        yield 'no header' => [null];
    }

    public function test_a_generated_id_is_16_lowercase_hex_and_differs_each_time(): void
    {
        $first = RequestId::generate()->value;
        $second = RequestId::generate()->value;

        self::assertMatchesRegularExpression('/^[0-9a-f]{16}\z/', $first);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}\z/', $second);
        self::assertNotSame($first, $second);
    }

    public function test_a_generated_id_is_itself_a_valid_header(): void
    {
        $id = RequestId::generate()->value;

        self::assertSame($id, RequestId::fromHeader($id)?->value);
    }
}
