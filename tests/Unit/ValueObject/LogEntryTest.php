<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\ValueObject;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class LogEntryTest extends TestCase
{
    public function testNowStampsTheCurrentTimeInUtc(): void
    {
        $before = new \DateTimeImmutable();
        $entry = LogEntry::now(level: LogLevel::Notice, message: 'Started', channel: 'worker', context: ['job' => 7]);
        $after = new \DateTimeImmutable();

        self::assertSame('UTC', $entry->timestamp->getTimezone()->getName());
        self::assertGreaterThanOrEqual($before->getTimestamp(), $entry->timestamp->getTimestamp());
        self::assertLessThanOrEqual($after->getTimestamp(), $entry->timestamp->getTimestamp());
        self::assertSame(LogLevel::Notice, $entry->level);
        self::assertSame('Started', $entry->message);
        self::assertSame('worker', $entry->channel);
        self::assertSame(['job' => 7], $entry->context);
        self::assertSame([], $entry->extra);
        self::assertNull($entry->trace);
    }

    public function testWithContextAddsKeysAndTheNewOnesWin(): void
    {
        $entry = Entries::at(context: ['a' => 1, 'b' => 2, 0 => 'zero'])->withTrace(Entries::trace());
        $merged = $entry->withContext(['b' => 3, 'c' => 4, 0 => 'replaced']);

        self::assertSame(['a' => 1, 'b' => 3, 0 => 'replaced', 'c' => 4], $merged->context);
        self::assertSame(['a' => 1, 'b' => 2, 0 => 'zero'], $entry->context, 'the original is unchanged');
        self::assertSame($entry->trace, $merged->trace);
        self::assertSame($entry->timestamp, $merged->timestamp);
        self::assertSame($entry->level, $merged->level);
        self::assertSame($entry->message, $merged->message);
        self::assertSame($entry->channel, $merged->channel);
    }

    public function testReplacingContextAndExtra(): void
    {
        $entry = Entries::at(context: ['a' => 1], extra: ['x' => 1]);

        self::assertSame(['b' => 2], $entry->withReplacedContext(['b' => 2])->context);
        self::assertSame(['x' => 1], $entry->withReplacedContext(['b' => 2])->extra);
        self::assertSame(['y' => 2], $entry->withReplacedExtra(['y' => 2])->extra);
        self::assertSame(['a' => 1], $entry->withReplacedExtra(['y' => 2])->context);
    }

    public function testWithExtraAddsFieldsAndTheNewOnesWin(): void
    {
        $entry = Entries::at(context: ['a' => 1], extra: ['pid' => 1, 'host' => 'a']);
        $merged = $entry->withExtra(['host' => 'b', 'memory' => 2]);

        self::assertSame(['pid' => 1, 'host' => 'b', 'memory' => 2], $merged->extra);
        self::assertSame(['a' => 1], $merged->context);
        self::assertSame(['pid' => 1, 'host' => 'a'], $entry->extra);
    }

    public function testWithTraceKeepsEverythingElse(): void
    {
        $entry = Entries::at(context: ['a' => 1], extra: ['x' => 2]);
        $traced = $entry->withTrace(Entries::trace());

        self::assertSame(Entries::TRACE_ID, $traced->trace?->traceId);
        self::assertNull($entry->trace);
        self::assertSame(['a' => 1], $traced->context);
        self::assertSame(['x' => 2], $traced->extra);
        self::assertSame($entry->timestamp, $traced->timestamp);
        self::assertSame('app', $traced->channel);
        self::assertSame('Paid', $traced->message);
        self::assertSame(LogLevel::Info, $traced->level);
    }

    public function testPlaceholdersTakeTheContextValuesCastToString(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string
            {
                return 'order #42';
            }
        };
        $entry = Entries::at(message: '{user} paid {amount} ({rate}) for {what}: {yes}/{no}/{nothing} {list} {missing}', context: [
            'user' => 'ana',
            'amount' => 10,
            'rate' => 1.5,
            'what' => $stringable,
            'yes' => true,
            'no' => false,
            'nothing' => null,
            'list' => [1, 2],
        ]);

        self::assertSame('ana paid 10 (1.5) for order #42: 1// {list} {missing}', $entry->interpolatedMessage());
    }

    public function testAMessageWithoutContextIsReturnedAsIs(): void
    {
        self::assertSame('Paid {amount}', Entries::at(message: 'Paid {amount}')->interpolatedMessage());
    }
}
