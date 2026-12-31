<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\ValueObject;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\Text;
use KaririCode\Logging\Tests\Unit\Double\Unreadable;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogEntryTest extends TestCase
{
    #[Test]
    public function nowStampsTheCurrentTimeInUtc(): void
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

    #[Test]
    public function withContextAddsKeysAndTheNewOnesWin(): void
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

    #[Test]
    public function replacingContextAndExtra(): void
    {
        $entry = Entries::at(context: ['a' => 1], extra: ['x' => 1]);

        self::assertSame(['b' => 2], $entry->withReplacedContext(['b' => 2])->context);
        self::assertSame(['x' => 1], $entry->withReplacedContext(['b' => 2])->extra);
        self::assertSame(['y' => 2], $entry->withReplacedExtra(['y' => 2])->extra);
        self::assertSame(['a' => 1], $entry->withReplacedExtra(['y' => 2])->context);
    }

    #[Test]
    public function withExtraAddsFieldsAndTheNewOnesWin(): void
    {
        $entry = Entries::at(context: ['a' => 1], extra: ['pid' => 1, 'host' => 'a']);
        $merged = $entry->withExtra(['host' => 'b', 'memory' => 2]);

        self::assertSame(['pid' => 1, 'host' => 'b', 'memory' => 2], $merged->extra);
        self::assertSame(['a' => 1], $merged->context);
        self::assertSame(['pid' => 1, 'host' => 'a'], $entry->extra);
    }

    #[Test]
    public function withTraceKeepsEverythingElse(): void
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

    #[Test]
    public function placeholdersTakeTheContextValuesCastToString(): void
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

    /** PHP 8.5 warns when it casts NAN, and an error handler that throws would then lose the entry. */
    #[Test]
    public function numbersThatAreNotFiniteFillTheirPlaceholdersWithoutAWarning(): void
    {
        $entry = Entries::at(message: '{ratio} {highest} {lowest}', context: ['ratio' => \NAN, 'highest' => \INF, 'lowest' => -\INF]);

        self::assertSame('NAN INF -INF', $entry->interpolatedMessage());
    }

    #[Test]
    public function aPlaceholderIsFilledUnderAnyNameWithoutBraces(): void
    {
        $context = ['user id' => 7, 'ação' => 'paga', 3 => 'three', '' => 'empty', 'a.b' => '{user id}'];

        self::assertSame('7 paga three empty {user id}', Entries::at(message: '{user id} {ação} {3} {} {a.b}', context: $context)->interpolatedMessage(), 'a value is not read again');
        self::assertSame('{7 {open', Entries::at(message: '{{user id} {open', context: $context)->interpolatedMessage());
    }

    #[Test]
    public function onlyTheValuesThatTheMessageNamesAreRead(): void
    {
        $body = array_fill_keys(range(1, 12_000), 'x');
        $context = $body + ['ledger' => new Unreadable(new \RuntimeException('the ledger is closed')), 'id' => 7];

        self::assertSame('Request 7 failed', Entries::at(message: 'Request {id} failed', context: $context)->interpolatedMessage());
    }

    #[Test]
    public function anObjectGivesItsTextOnceForAllItsPlaceholders(): void
    {
        $body = new class implements \Stringable {
            private int $read = 0;

            public function __toString(): string
            {
                return 'read ' . ++$this->read;
            }
        };

        self::assertSame('read 1 and read 1', Entries::at(message: '{body} and {body}', context: ['body' => $body])->interpolatedMessage());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aValueIsCutInTheMessageAsInTheContext(): void
    {
        $whole = '»' . str_repeat('é', 9_999);
        $context = ['whole' => $whole, 'long' => $whole . 'é', 'text' => new Text(20_000)];

        self::assertSame($whole, Entries::at(message: '{whole}', context: $context)->interpolatedMessage());
        self::assertSame($whole . '...[truncated]', Entries::at(message: '{long}', context: $context)->interpolatedMessage());
        self::assertSame(10_000 + strlen('...[truncated]'), strlen(Entries::at(message: '{text}', context: $context)->interpolatedMessage()));
    }

    /** A message can hold what a client sent, such as the name of an unknown field, and repeat a placeholder in it. */
    #[Test]
    #[Group('fail-closed')]
    public function theFirstHundredPlaceholdersWithAValueAreFilled(): void
    {
        $entry = Entries::at(message: str_repeat('{none}{list}{x}', 102), context: ['x' => 'y', 'list' => [1]]);

        self::assertSame(str_repeat('{none}{list}y', 100) . str_repeat('{none}{list}{x}', 2), $entry->interpolatedMessage());
    }

    #[Test]
    public function aMessageWithoutContextIsReturnedAsIs(): void
    {
        self::assertSame('Paid {amount}', Entries::at(message: 'Paid {amount}')->interpolatedMessage());
    }
}
