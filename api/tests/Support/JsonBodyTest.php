<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

final class JsonBodyTest extends TestCase
{
    public function test_reads_a_nested_value_by_path(): void
    {
        $body = JsonBody::of('{"options": [{"origin": "AMS", "bookingRef": null}], "traveller": {"id": "default"}}');

        self::assertSame('AMS', $body->get('options.0.origin'));
        self::assertSame('default', $body->get('traveller.id'));
        self::assertNull($body->get('options.0.bookingRef'), 'a key present as null is read, not a missing path');
        self::assertSame(1, $body->count('options'));
    }

    public function test_a_missing_path_fails_the_test(): void
    {
        // A typo in a path must fail, not compare against null.
        $body = JsonBody::of('{"options": [{"origin": "AMS"}]}');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('options.0.orign');

        $body->get('options.0.orign');
    }

    public function test_count_on_an_object_fails_the_test(): void
    {
        // count() promises a list: an object with one key must not count as 1.
        $body = JsonBody::of('{"traveller": {"id": "default"}}');

        $this->expectException(AssertionFailedError::class);
        $this->expectExceptionMessage('traveller');

        $body->count('traveller');
    }
}
