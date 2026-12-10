<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\RequestId;
use App\Infrastructure\Observability\RequestRecord;
use PHPUnit\Framework\TestCase;

final class RequestRecordTest extends TestCase
{
    public function test_there_is_no_id_outside_a_request(): void
    {
        self::assertNull((new RequestRecord())->id());
    }

    public function test_the_id_is_the_one_the_request_started_with(): void
    {
        $record = new RequestRecord();
        $id = RequestId::generate();

        $record->start($id);

        self::assertSame($id, $record->id());
    }

    public function test_reset_forgets_the_id(): void
    {
        $record = new RequestRecord();
        $record->start(RequestId::generate());

        $record->reset();

        self::assertNull($record->id());
    }
}
