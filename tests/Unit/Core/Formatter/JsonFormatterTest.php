<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Core\Formatter\ContextNormalizer;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class JsonFormatterTest extends TestCase
{
    #[Test]
    public function writesOneJsonObjectPerLine(): void
    {
        $entry = Entries::at(level: LogLevel::Warning, message: 'Paid', context: ['order' => 42, 'ratio' => 1.0, 'path' => '/a/b'], extra: ['pid' => 7])
            ->withTrace(Entries::trace());

        self::assertSame(
            '{"timestamp":"2026-11-28T13:14:15.123+00:00","level":"warning","level_code":4,"channel":"app","message":"Paid",'
            . '"context":{"order":42,"ratio":1.0,"path":"/a/b"},"trace_id":"' . Entries::TRACE_ID . '","span_id":"' . Entries::SPAN_ID . '",'
            . '"parent_span_id":"' . Entries::PARENT_SPAN_ID . '","extra":{"pid":7}}' . "\n",
            new JsonFormatter()->format($entry),
        );
    }

    #[Test]
    public function emptyContextExtraAndTraceAreLeftOut(): void
    {
        self::assertSame(
            '{"timestamp":"2026-11-28T13:14:15.123+00:00","level":"info","level_code":6,"channel":"app","message":"Paid"}' . "\n",
            new JsonFormatter()->format(Entries::at()),
        );
    }

    #[Test]
    public function aParentlessSpanAndTraceFieldsSwitchedOff(): void
    {
        $entry = Entries::at()->withTrace(Entries::trace(withParent: false));

        self::assertStringNotContainsString('parent_span_id', new JsonFormatter()->format($entry));
        self::assertStringContainsString('"span_id"', new JsonFormatter()->format($entry));
        self::assertStringNotContainsString('trace_id', new JsonFormatter(includeTraceFields: false)->format($entry));
    }

    #[Group('fail-closed')]
    #[Test]
    public function valuesThatCouldBreakTheLineStayInside(): void
    {
        $line = new JsonFormatter()->format(Entries::at(message: "paid\n{\"level\":\"emergency\"} \u{202E}evil", context: ['note' => "a\u{2028}b"]));

        self::assertSame(1, substr_count($line, "\n"));
        self::assertStringEndsWith("\n", $line);
        self::assertStringContainsString('paid\n{\"level\":\"emergency\"} \u202eevil', $line);
        self::assertStringContainsString('a\u2028b', $line);
        $record = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($record);
        self::assertSame('info', $record['level']);
    }

    #[Test]
    public function invalidUtf8IsReplacedInsteadOfLosingTheEntry(): void
    {
        $line = new JsonFormatter()->format(Entries::at(message: "caf\xE9", context: ["k\xFF" => "v\xFF"]));
        $record = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($record);
        self::assertSame("caf\u{FFFD}", $record['message']);
        self::assertSame(["k\u{FFFD}" => "v\u{FFFD}"], $record['context']);
    }

    #[Test]
    public function whatJsonCannotEncodeIsReplacedByAMarker(): void
    {
        $deep = 'bottom';

        for ($i = 0; $i < 600; ++$i) {
            $deep = [$deep];
        }

        $line = new JsonFormatter(new ContextNormalizer(maxDepth: 1_000))->format(Entries::at(context: ['deep' => $deep], extra: ['pid' => 7]));
        $record = json_decode($line, true, flags: \JSON_THROW_ON_ERROR);

        self::assertIsArray($record);
        self::assertSame(['__encoding_error' => 'Maximum stack depth exceeded'], $record['context']);
        self::assertSame([], $record['extra']);
        self::assertSame('Paid', $record['message']);
    }

    #[Test]
    public function prettyPrintSpreadsTheRecordOverLines(): void
    {
        $text = new JsonFormatter(prettyPrint: true)->format(Entries::at(message: "two\nlines"));

        self::assertGreaterThan(5, substr_count($text, "\n"));
        self::assertStringContainsString('    "message": "two\nlines"', $text);
        $record = json_decode($text, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($record);
        self::assertSame('two' . "\n" . 'lines', $record['message']);
    }

    #[Test]
    public function aBatchIsTheRecordsInOrder(): void
    {
        $formatter = new JsonFormatter();
        $first = Entries::at(message: 'one');
        $second = Entries::at(message: 'two');

        self::assertSame($formatter->format($first) . $formatter->format($second), $formatter->formatBatch([$first, $second]));
        self::assertSame('', $formatter->formatBatch([]));
    }


    #[Test]
    public function markupIsWrittenAsItIs(): void
    {
        self::assertStringContainsString('"message":"<b>bold</b> & \'q\'"', new JsonFormatter()->format(Entries::at(message: "<b>bold</b> & 'q'")));
    }
}
