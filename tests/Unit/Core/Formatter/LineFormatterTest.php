<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Core\Formatter\ContextNormalizer;
use KaririCode\Logging\Core\Formatter\LineFormatter;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LineFormatterTest extends TestCase
{
    #[Test]
    public function writesOneLineForPeople(): void
    {
        self::assertSame(
            '[2026-11-28T13:14:15.123+00:00] app.ERROR: Paid {"order":42,"path":"/a"} {"pid":7}' . "\n",
            new LineFormatter()->format(Entries::at(level: LogLevel::Error, context: ['order' => 42, 'path' => '/a'], extra: ['pid' => 7])),
        );
    }

    #[Test]
    public function withoutContextOrExtraTheLineEndsAfterTheMessage(): void
    {
        self::assertSame('[2026-11-28T13:14:15.123+00:00] app.INFO: Paid' . "\n", new LineFormatter()->format(Entries::at()));
    }

    #[Test]
    public function extraFieldsCanBeLeftOut(): void
    {
        self::assertSame(
            '[2026-11-28T13:14:15.123+00:00] app.INFO: Paid {"a":1}' . "\n",
            new LineFormatter(includeExtra: false)->format(Entries::at(context: ['a' => 1], extra: ['pid' => 7])),
        );
    }

    #[Test]
    public function theTraceIdClosesTheLine(): void
    {
        self::assertSame(
            '[2026-11-28T13:14:15.123+00:00] app.INFO: Paid [trace:' . Entries::TRACE_ID . ']' . "\n",
            new LineFormatter()->format(Entries::at()->withTrace(Entries::trace())),
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function aMessageCannotEndTheLineOrForgeTheNext(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: "paid\n[2026-11-28T13:14:15.123+00:00] app.EMERGENCY: forged \u{202E}",
            channel: "odd\rchannel",
            timestamp: new \DateTimeImmutable(Entries::TIME),
            context: ['note' => "a\u{2066}b"],
        );

        $line = new LineFormatter()->format($entry);

        self::assertSame(1, substr_count($line, "\n"));
        self::assertSame(0, substr_count($line, "\r"));
        self::assertSame(
            '[2026-11-28T13:14:15.123+00:00] odd\rchannel.INFO: paid\n[2026-11-28T13:14:15.123+00:00] app.EMERGENCY: forged \u202e {"note":"a\u2066b"}' . "\n",
            $line,
        );
    }

    #[Test]
    public function placeholdersAreFilledWhenAsked(): void
    {
        $entry = Entries::at(message: 'User {id} logged in', context: ['id' => 42]);

        self::assertStringContainsString('app.INFO: User 42 logged in {"id":42}', new LineFormatter(interpolate: true)->format($entry));
        self::assertStringContainsString('app.INFO: User {id} logged in', new LineFormatter()->format($entry));
    }

    #[Test]
    public function whatJsonCannotEncodeIsReplacedByAMarker(): void
    {
        $deep = 'bottom';

        for ($i = 0; $i < 600; ++$i) {
            $deep = [$deep];
        }

        $line = new LineFormatter(new ContextNormalizer(maxDepth: 1_000))->format(Entries::at(context: ['deep' => $deep]));

        self::assertSame('[2026-11-28T13:14:15.123+00:00] app.INFO: Paid {"__encoding_error":"Maximum stack depth exceeded"}' . "\n", $line);
    }

    #[Test]
    public function invalidUtf8IsReplaced(): void
    {
        self::assertStringContainsString("caf\u{FFFD} {\"k\":\"v\u{FFFD}\"}", new LineFormatter()->format(Entries::at(message: "caf\xE9", context: ['k' => "v\xFF"])));
    }

    #[Test]
    public function aBatchIsTheLinesInOrder(): void
    {
        $formatter = new LineFormatter();

        self::assertSame(
            $formatter->format(Entries::at(message: 'one')) . $formatter->format(Entries::at(message: 'two')),
            $formatter->formatBatch([Entries::at(message: 'one'), Entries::at(message: 'two')]),
        );
    }
}
