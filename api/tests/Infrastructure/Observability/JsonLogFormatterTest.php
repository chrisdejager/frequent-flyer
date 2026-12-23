<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Observability;

use App\Infrastructure\Observability\JsonLogFormatter;
use App\Infrastructure\Observability\LongText;
use App\Infrastructure\Observability\RequestId;
use App\Infrastructure\Observability\RequestRecord;
use App\Tests\Support\JsonBody;
use PHPUnit\Framework\TestCase;

final class JsonLogFormatterTest extends TestCase
{
    public function test_a_line_is_one_json_object_with_time_level_message_and_context(): void
    {
        $line = (new JsonLogFormatter(new RequestRecord()))('warning', 'ignav said no', ['route' => 'AMS→HEL', 'url' => 'https://ignav.com/api', 'count' => 2]);

        $body = JsonBody::of($line);
        self::assertSame('warning', $body->get('level'));
        self::assertSame('ignav said no', $body->get('message'));
        self::assertSame(['route' => 'AMS→HEL', 'url' => 'https://ignav.com/api', 'count' => 2], $body->get('context'));
        self::assertStringContainsString('"route":"AMS→HEL","url":"https://ignav.com/api"', $line, 'readable in a terminal: no escapes');
        self::assertSame(
            ['time', 'level', 'message', 'context'],
            array_keys(self::decoded($line)),
            'the fields in this order, so a line reads left to right',
        );
    }

    public function test_the_time_is_utc_with_milliseconds_and_now(): void
    {
        $timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Helsinki');

        try {
            $before = new \DateTimeImmutable();
            $time = JsonBody::of((new JsonLogFormatter(new RequestRecord()))('notice', 'x', []))->get('time');
            $after = new \DateTimeImmutable();
        } finally {
            date_default_timezone_set($timezone);
        }

        self::assertIsString($time);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $time);
        $logged = new \DateTimeImmutable($time);
        // Whole milliseconds: the line may be up to 1 ms before $before.
        self::assertGreaterThanOrEqual($before->modify('-1 millisecond'), $logged);
        self::assertLessThanOrEqual($after, $logged);
    }

    public function test_placeholders_are_filled_and_the_line_has_no_newline(): void
    {
        $line = (new JsonLogFormatter(new RequestRecord()))(
            'warning',
            "{count} offer(s) skipped for {from}→{to}\non {date}, {missing} {flag}{none} {list} {when} {thing} {error}",
            [
                'count' => 3,
                'from' => 'AMS',
                'to' => 'HEL',
                'date' => new class implements \Stringable {
                    public function __toString(): string
                    {
                        return '2026-10-29';
                    }
                },
                'flag' => true,
                'none' => null,
                'list' => [1, 2],
                'when' => new \DateTimeImmutable('2026-10-29T13:00:00+02:00'),
                'thing' => new \stdClass(),
                'error' => new \RuntimeException('no'),
            ],
        );

        self::assertStringNotContainsString("\n", $line);
        self::assertSame(
            "3 offer(s) skipped for AMS→HEL\non 2026-10-29, {missing} 1 [array] 2026-10-29T13:00:00.000+02:00 [object stdClass] [RuntimeException]",
            JsonBody::of($line)->get('message'),
        );
    }

    public function test_a_message_without_placeholders_is_kept_as_it_is(): void
    {
        $line = (new JsonLogFormatter(new RequestRecord()))('notice', 'count is count', ['count' => 3]);

        self::assertSame('count is count', JsonBody::of($line)->get('message'));
    }

    public function test_context_values_become_json_a_person_can_read(): void
    {
        $line = (new JsonLogFormatter(new RequestRecord()))('notice', 'x', [
            'when' => new \DateTimeImmutable('2026-10-29T13:00:00.123+02:00'),
            'date' => new class implements \Stringable {
                public function __toString(): string
                {
                    return '2026-10-29';
                }
            },
            'thing' => new \stdClass(),
            'nested' => ['deeper' => [new \stdClass(), 1.5]],
            'none' => null,
        ]);

        $body = JsonBody::of($line);
        self::assertSame('2026-10-29T13:00:00.123+02:00', $body->get('context.when'));
        self::assertSame('2026-10-29', $body->get('context.date'));
        self::assertSame('[object stdClass]', $body->get('context.thing'));
        self::assertSame(['deeper' => ['[object stdClass]', 1.5]], $body->get('context.nested'));
        self::assertNull($body->get('context.none'));
    }

    public function test_arrays_deeper_than_9_levels_are_cut_off(): void
    {
        $deep = ['n' => 10];
        for ($n = 9; $n >= 1; --$n) {
            $deep = ['n' => $n, 'next' => $deep];
        }

        $body = JsonBody::of((new JsonLogFormatter(new RequestRecord()))('notice', 'x', ['deep' => $deep]));

        self::assertSame(1, $body->get('context.deep.n'));
        self::assertSame(9, $body->get('context.deep'.str_repeat('.next', 8).'.n'));
        self::assertSame('[more than 9 levels deep]', $body->get('context.deep'.str_repeat('.next', 9)));
    }

    public function test_an_array_that_holds_itself_does_not_bring_php_down(): void
    {
        $self = ['n' => 1];
        $self['self'] = &$self;

        $line = (new JsonLogFormatter(new RequestRecord()))('notice', 'a loop: {self}', ['self' => $self]);

        $body = JsonBody::of($line);
        self::assertSame('a loop: [array]', $body->get('message'));
        self::assertSame('[more than 9 levels deep]', $body->get('context.self'.str_repeat('.self', 9)));
    }

    public function test_no_context_means_no_context_field(): void
    {
        $line = (new JsonLogFormatter(new RequestRecord()))('notice', 'x', []);

        self::assertArrayNotHasKey('context', self::decoded($line));
    }

    public function test_the_request_id_is_there_during_a_request_and_absent_outside_one(): void
    {
        $record = new RequestRecord();
        $format = new JsonLogFormatter($record);

        self::assertArrayNotHasKey('requestId', self::decoded($format('notice', 'before', [])));

        $record->start(RequestId::generate(), microtime(true));
        $id = $record->id()?->value;
        $during = $format('notice', 'during', []);

        self::assertSame($id, JsonBody::of($during)->get('requestId'));
        self::assertSame(['time', 'level', 'requestId', 'message'], array_keys(self::decoded($during)));

        $record->reset();
        self::assertArrayNotHasKey('requestId', self::decoded($format('notice', 'after', [])));
    }

    public function test_an_exception_in_context_becomes_class_message_file_line(): void
    {
        $exception = new \LogicException('the flight source broke');

        $line = (new JsonLogFormatter(new RequestRecord()))('critical', 'Uncaught', ['exception' => $exception]);

        self::assertSame(
            [
                'class' => \LogicException::class,
                'message' => 'the flight source broke',
                'file' => __FILE__,
                'line' => $exception->getLine(),
            ],
            JsonBody::of($line)->get('context.exception'),
            'no trace: it would cut the line at 8192 bytes in PHP-FPM',
        );
    }

    public function test_text_json_cannot_encode_is_replaced_not_thrown(): void
    {
        $line = (new JsonLogFormatter(new RequestRecord()))('warning', "bad \xB1 byte", ['reason' => "also \xB1", 'ratio' => \INF]);

        $body = JsonBody::of($line);
        self::assertSame("bad \u{FFFD} byte", $body->get('message'));
        self::assertSame("also \u{FFFD}", $body->get('context.reason'));
        self::assertSame(0, $body->get('context.ratio'));
    }

    public function test_a_text_up_to_1024_bytes_is_kept_whole(): void
    {
        $text = str_repeat('a', 1024);

        $body = JsonBody::of((new JsonLogFormatter(new RequestRecord()))('error', $text, ['path' => $text]));

        self::assertSame($text, $body->get('message'));
        self::assertSame($text, $body->get('context.path'));
    }

    public function test_a_longer_text_is_cut_to_1024_bytes_on_a_character_boundary(): void
    {
        // 'a' and 600 × 'é' is 1201 bytes; byte 1024 falls inside an 'é'.
        $long = 'a'.str_repeat('é', 600);
        $cut = 'a'.str_repeat('é', 511).'…[cut: 1201 bytes]';
        $stringable = new class($long) implements \Stringable {
            public function __construct(private string $text)
            {
            }

            public function __toString(): string
            {
                return $this->text;
            }
        };

        $body = JsonBody::of((new JsonLogFormatter(new RequestRecord()))('error', $long, [
            'path' => $long,
            'list' => [$long],
            'text' => $stringable,
            'exception' => new \RuntimeException($long),
        ]));

        self::assertSame($cut, $body->get('message'));
        self::assertSame($cut, $body->get('context.path'));
        self::assertSame($cut, $body->get('context.list.0'));
        self::assertSame($cut, $body->get('context.text'));
        self::assertSame($cut, $body->get('context.exception.message'));
    }

    public function test_a_long_text_keeps_its_own_limit_next_to_other_texts(): void
    {
        $body = JsonBody::of((new JsonLogFormatter(new RequestRecord()))('notice', 'x', ['input' => [
            'route' => new LongText(str_repeat('r', 2048), 2048),
            'longer' => new LongText(str_repeat('l', 2049), 2048),
            'other' => str_repeat('o', 2048),
        ]]));

        self::assertSame(str_repeat('r', 2048), $body->get('context.input.route'), 'up to its limit: whole');
        self::assertSame(str_repeat('l', 2048).'…[cut: 2049 bytes]', $body->get('context.input.longer'));
        self::assertSame(str_repeat('o', 1024).'…[cut: 2048 bytes]', $body->get('context.input.other'), 'any other text: 1024');
    }

    public function test_a_filled_in_message_is_cut_as_a_whole(): void
    {
        $line = (new JsonLogFormatter(new RequestRecord()))('error', 'No route found for "GET {path}"', ['path' => str_repeat('a', 2000)]);

        self::assertSame(
            'No route found for "GET '.str_repeat('a', 1000).'…[cut: 2025 bytes]',
            JsonBody::of($line)->get('message'),
        );
    }

    public function test_a_line_too_long_for_php_fpm_leaves_its_context_out(): void
    {
        $context = array_fill_keys(range('a', 'j'), str_repeat('x', 1000));

        $line = (new JsonLogFormatter(new RequestRecord()))('warning', 'many long values', $context);

        $body = JsonBody::of($line);
        self::assertSame('many long values', $body->get('message'));
        $cut = $body->get('context.cut');
        self::assertIsString($cut);
        self::assertMatchesRegularExpression('/^left out: the line was 1\d{4} bytes$/', $cut);
        self::assertLessThanOrEqual(8000, \strlen($line));
        self::assertSame(['time', 'level', 'message', 'context'], array_keys(self::decoded($line)), 'in the same order');
    }

    public function test_a_line_of_8000_bytes_keeps_its_context(): void
    {
        $format = new JsonLogFormatter(new RequestRecord());
        $empty = \strlen($format('notice', 'm', ['a' => '', 'b' => '', 'c' => '', 'd' => '', 'e' => '', 'f' => '', 'g' => '', 'h' => '']));
        // Eight values of at most 1024 bytes each, filled up to 8000 bytes.
        $rest = 8000 - $empty;
        $context = [];
        foreach (range('a', 'h') as $key) {
            $context[$key] = str_repeat('x', min(1024, $rest));
            $rest -= \strlen($context[$key]);
        }

        $line = $format('notice', 'm', $context);

        self::assertSame(8000, \strlen($line));
        self::assertSame($context, JsonBody::of($line)->get('context'));
    }

    /**
     * @return array<mixed>
     */
    private static function decoded(string $line): array
    {
        $decoded = json_decode($line, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
