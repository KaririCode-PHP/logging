<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Handler\BufferedHandler;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class BufferedHandlerTest extends TestCase
{
    public function testHoldsEntriesUntilTheBufferIsFull(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 3);

        self::assertTrue($buffered->handle(Entries::at(message: 'one')));
        self::assertTrue($buffered->handle(Entries::at(message: 'two')));
        self::assertSame([], $target->entries);
        self::assertCount(2, $buffered);

        self::assertTrue($buffered->handle(Entries::at(message: 'three')));
        self::assertSame(['one', 'two', 'three'], $target->messages());
        self::assertCount(0, $buffered);
    }

    public function testASeriousEntryWritesTheBufferWithIt(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 100, flushLevel: LogLevel::Warning);

        $buffered->handle(Entries::at(level: LogLevel::Info, message: 'context'));
        $buffered->handle(Entries::at(level: LogLevel::Notice, message: 'more context'));
        self::assertSame([], $target->entries);

        $buffered->handle(Entries::at(level: LogLevel::Warning, message: 'warning'));
        self::assertSame(['context', 'more context', 'warning'], $target->messages());
    }

    public function testDefaultsFlushOnErrorsAndAtFiftyEntries(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target);

        $buffered->handle(Entries::at(level: LogLevel::Warning));
        self::assertSame([], $target->entries);
        $buffered->handle(Entries::at(level: LogLevel::Error));
        self::assertCount(2, $target->entries);

        for ($i = 0; $i < 49; ++$i) {
            $buffered->handle(Entries::at(level: LogLevel::Debug));
        }

        self::assertCount(2, $target->entries);
        $buffered->handle(Entries::at(level: LogLevel::Debug));
        self::assertCount(52, $target->entries);
    }

    public function testEntriesTheTargetDoesNotWantAreNotHeld(): void
    {
        $target = new RecordingHandler(minimumLevel: LogLevel::Error);
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);

        self::assertFalse($buffered->handle(Entries::at(level: LogLevel::Info)));
        self::assertFalse($buffered->isHandling(Entries::at(level: LogLevel::Info)));
        self::assertTrue($buffered->isHandling(Entries::at(level: LogLevel::Error)));
        self::assertCount(0, $buffered);
    }

    public function testFlushWritesEveryEntryAndReportsAnyLoss(): void
    {
        $target = new RecordingHandler(result: false);
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'one'));
        $buffered->handle(Entries::at(message: 'two'));

        self::assertFalse($buffered->flush());
        self::assertSame(['one', 'two'], $target->messages());
        self::assertTrue($buffered->flush(), 'an empty buffer has nothing to lose');
    }

    public function testFlushGoesOnPastATargetThatThrows(): void
    {
        $target = new RecordingHandler(failure: new \RuntimeException('disk full'));
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'one'));
        $buffered->handle(Entries::at(message: 'two'));

        self::assertFalse($buffered->flush());
        self::assertSame(['one', 'two'], $target->messages());
        self::assertCount(0, $buffered);
    }

    public function testAFlushTriggeredByAnEntryReportsItsResult(): void
    {
        $buffered = new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 1);

        self::assertFalse($buffered->handle(Entries::at()));
    }

    public function testOneLostEntryMakesTheFlushFailEvenIfLaterOnesAreWritten(): void
    {
        $flaky = new class implements Handler {
            /** @var list<string> */
            public array $written = [];

            #[\Override]
            public function handle(LogEntry $entry): bool
            {
                if ($entry->message === 'lost') {
                    return false;
                }

                $this->written[] = $entry->message;

                return true;
            }

            #[\Override]
            public function isHandling(LogEntry $entry): bool
            {
                return true;
            }

            #[\Override]
            public function close(): void {}
        };
        $buffered = new BufferedHandler(target: $flaky, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'lost'));
        $buffered->handle(Entries::at(message: 'written'));

        self::assertFalse($buffered->flush());
        self::assertSame(['written'], $flaky->written);
    }

    public function testCloseWritesTheBufferAndClosesTheTarget(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        $buffered->close();

        self::assertSame(['pending'], $target->messages());
        self::assertSame(1, $target->closed);
    }

    public function testTheBufferIsWrittenWhenTheHandlerGoesAway(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        unset($buffered);

        self::assertSame(['pending'], $target->messages());
    }

    public function testATargetThatThrowsDoesNotEscapeTheDestructor(): void
    {
        $target = new RecordingHandler(failure: new \RuntimeException('disk full'));
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        unset($buffered);

        self::assertSame(['pending'], $target->messages());
    }

    public function testRejectsABufferSmallerThanOne(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::InvalidSetting->value);

        new BufferedHandler(target: new RecordingHandler(), bufferSize: 0);
    }

    public function testABufferOfOneWritesEachEntry(): void
    {
        $target = new RecordingHandler();
        new BufferedHandler(target: $target, bufferSize: 1)->handle(Entries::at(level: LogLevel::Debug));

        self::assertCount(1, $target->entries);
    }
}
