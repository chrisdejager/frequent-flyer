<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\RequestId;
use App\Infrastructure\Observability\RequestRecord;
use PHPUnit\Framework\Attributes\DataProvider;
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

        $record->start($id, 100.0);

        self::assertSame($id, $record->id());
    }

    public function test_the_closing_context_holds_use_case_status_input_calls_and_notes(): void
    {
        $record = new RequestRecord();
        $record->start(RequestId::generate(), 100.0);
        $record->countFlightSourceCall();
        $record->countFlightSourceCall();
        $record->note('options', 3);
        $record->note('bookingRefsDropped', 1);

        $context = $record->closingContext('search', 200, ['date' => '2026-10-29'], 100.25);

        self::assertSame([
            'useCase' => 'search',
            'status' => 200,
            'durationMs' => 250,
            'flightSourceCalls' => 2,
            'input' => ['date' => '2026-10-29'],
            'options' => 3,
            'bookingRefsDropped' => 1,
        ], $context);
    }

    public function test_a_note_with_the_name_of_a_field_does_not_replace_the_field(): void
    {
        $record = new RequestRecord();
        $record->start(RequestId::generate(), 100.0);
        $record->note('status', 'made up');
        $record->note('link', 'none');
        $record->note('link', 'direct');

        $context = $record->closingContext('booking-link', 502, [], 100.0);

        self::assertSame(502, $context['status']);
        self::assertSame('direct', $context['link'], 'a later note replaces an earlier one of the same name');
    }

    #[DataProvider('durations')]
    public function test_duration_is_whole_milliseconds_from_start_to_end(float $endedAt, int $durationMs): void
    {
        $record = new RequestRecord();
        $record->start(RequestId::generate(), 100.0);

        self::assertSame($durationMs, $record->closingContext('search', 200, [], $endedAt)['durationMs']);
    }

    /**
     * @return iterable<string, array{float, int}>
     */
    public static function durations(): iterable
    {
        yield 'none' => [100.0, 0];
        yield '0.4 ms rounds down' => [100.0004, 0];
        yield '1.6 ms rounds up' => [100.0016, 2];
        yield '412 ms' => [100.412, 412];
        yield '2.5 s' => [102.5, 2500];
    }

    public function test_reset_forgets_id_calls_and_notes(): void
    {
        $record = new RequestRecord();
        $record->start(RequestId::generate(), 100.0);
        $record->countFlightSourceCall();
        $record->note('options', 3);

        $record->reset();

        self::assertNull($record->id());
        $record->start(RequestId::generate(), 200.0);
        self::assertSame([
            'useCase' => 'search',
            'status' => 200,
            'durationMs' => 0,
            'flightSourceCalls' => 0,
            'input' => [],
        ], $record->closingContext('search', 200, [], 200.0));
    }

    public function test_a_new_start_begins_a_new_record(): void
    {
        $record = new RequestRecord();
        $record->start(RequestId::generate(), 100.0);
        $record->countFlightSourceCall();
        $record->note('options', 3);

        $record->start(RequestId::generate(), 200.0);

        self::assertSame(
            ['useCase' => 'search', 'status' => 200, 'durationMs' => 5, 'flightSourceCalls' => 0, 'input' => []],
            $record->closingContext('search', 200, [], 200.005),
        );
    }
}
