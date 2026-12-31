<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Core\Formatter\ContextNormalizer;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Handler\BufferedHandler;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\Tests\Unit\Double\RecordingSink;
use KaririCode\Logging\Tests\Unit\Double\Text;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BufferedHandlerTest extends TestCase
{
    #[Test]
    public function holdsEntriesUntilTheBufferIsFull(): void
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

    #[Test]
    public function aSeriousEntryWritesTheBufferWithIt(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 100, flushLevel: LogLevel::Warning);

        $buffered->handle(Entries::at(level: LogLevel::Info, message: 'context'));
        $buffered->handle(Entries::at(level: LogLevel::Notice, message: 'more context'));
        self::assertSame([], $target->entries);

        $buffered->handle(Entries::at(level: LogLevel::Warning, message: 'warning'));
        self::assertSame(['context', 'more context', 'warning'], $target->messages());
    }

    #[Test]
    public function defaultsFlushOnErrorsAndAtFiftyEntries(): void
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

    #[Test]
    public function entriesTheTargetDoesNotWantAreNotHeld(): void
    {
        $target = new RecordingHandler(minimumLevel: LogLevel::Error);
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);

        self::assertFalse($buffered->handle(Entries::at(level: LogLevel::Info)));
        self::assertFalse($buffered->isHandling(Entries::at(level: LogLevel::Info)));
        self::assertTrue($buffered->isHandling(Entries::at(level: LogLevel::Error)));
        self::assertCount(0, $buffered);
    }

    #[Test]
    public function flushWritesEveryEntryAndReportsAnyLoss(): void
    {
        $target = new RecordingHandler(result: false);
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'one'));
        $buffered->handle(Entries::at(message: 'two'));

        self::assertFalse($buffered->flush());
        self::assertSame(['one', 'two'], $target->messages());
        self::assertTrue($buffered->flush(), 'an empty buffer has nothing to lose');
    }

    #[Test]
    public function flushGoesOnPastATargetThatThrows(): void
    {
        $target = new RecordingHandler(failure: new \RuntimeException('disk full'));
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'one'));
        $buffered->handle(Entries::at(message: 'two'));

        self::assertFalse($buffered->flush());
        self::assertSame(['one', 'two'], $target->messages());
        self::assertCount(0, $buffered);
    }

    /** @return iterable<string, array{\Closure(): array<string, mixed>}> */
    public static function largeContexts(): iterable
    {
        $body = '{"items":[' . implode(',', array_fill(0, 9_900, '{}')) . ']}';

        yield 'a request of 30 KB with many objects' => [static fn(): array => ['request' => json_decode($body)]];
        yield 'an object that builds a long text' => [static fn(): array => ['message' => new Text(4_000_000)]];
        yield 'an object that builds a long text, at many places' => [static fn(): array => ['steps' => array_fill(0, 40, new Text(1_000_000))]];
        yield 'a long text of its own in each entry' => [static fn(): array => ['body' => str_repeat('x', 4_000_000)]];
        yield 'an exception with a long message' => [static fn(): array => ['exception' => new \RuntimeException(str_repeat('x', 4_000_000))]];
    }

    /**
     * A held entry takes memory of its own, so a buffer of large ones could end the process and lose them all (CWE-770).
     *
     * @param \Closure(): array<string, mixed> $context
     */
    #[DataProvider('largeContexts')]
    #[Test]
    #[Group('fail-closed')]
    public function largeEntriesAreWrittenBeforeTheyTakeTheMemoryOfTheProcess(\Closure $context): void
    {
        $sink = new RecordingSink();
        $short = new JsonFormatter(new ContextNormalizer(maxDepth: 1, maxStringLength: 10));
        $buffered = new BufferedHandler(target: new StreamHandler($sink, $short), bufferSize: 1_000);
        $before = memory_get_usage();
        memory_reset_peak_usage();

        foreach (range(1, 12) as $ignored) {
            self::assertTrue($buffered->handle(Entries::at(context: $context())));
        }

        $buffered->close();
        self::assertLessThan(24_000_000, memory_get_peak_usage() - $before);
        self::assertCount(12, $sink->writes);
    }

    #[Test]
    public function entriesThatTakeEightMegabytesTogetherAreWritten(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 1_000);
        // An entry takes 800 bytes and its message.
        $half = Entries::at(message: str_repeat('x', 3_999_200));
        $less = Entries::at(message: str_repeat('x', 3_999_199));

        self::assertTrue($buffered->handle($half));
        self::assertTrue($buffered->handle($less));
        self::assertCount(2, $buffered);
        self::assertTrue($buffered->flush());

        self::assertTrue($buffered->handle($half));
        self::assertCount(1, $buffered, 'a flush starts the count again');
        self::assertTrue($buffered->handle($half));
        self::assertCount(0, $buffered);
        self::assertCount(4, $target->entries);
    }

    #[Test]
    public function aFlushTriggeredByAnEntryReportsItsResult(): void
    {
        $buffered = new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 1);
        $large = new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 10);

        self::assertFalse($buffered->handle(Entries::at()));
        self::assertFalse($large->handle(Entries::at(message: str_repeat('x', 8_000_000))));
    }

    #[Test]
    public function oneLostEntryMakesTheFlushFailEvenIfLaterOnesAreWritten(): void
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

    #[Test]
    public function closeWritesTheBufferAndClosesTheTarget(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        $buffered->close();

        self::assertSame(['pending'], $target->messages());
        self::assertSame(1, $target->closed);
    }

    #[Test]
    public function theBufferIsWrittenWhenTheHandlerGoesAway(): void
    {
        $target = new RecordingHandler();
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        unset($buffered);

        self::assertSame(['pending'], $target->messages());
    }

    #[Test]
    public function aTargetThatThrowsDoesNotEscapeTheDestructor(): void
    {
        $target = new RecordingHandler(failure: new \RuntimeException('disk full'));
        $buffered = new BufferedHandler(target: $target, bufferSize: 10);
        $buffered->handle(Entries::at(message: 'pending'));

        unset($buffered);

        self::assertSame(['pending'], $target->messages());
    }

    #[Test]
    public function rejectsABufferSmallerThanOne(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::InvalidSetting->value);
        $this->expectExceptionMessage('Invalid BufferedHandler setting');

        new BufferedHandler(target: new RecordingHandler(), bufferSize: 0);
    }

    #[Test]
    public function aBufferOfOneWritesEachEntry(): void
    {
        $target = new RecordingHandler();
        new BufferedHandler(target: $target, bufferSize: 1)->handle(Entries::at(level: LogLevel::Debug));

        self::assertCount(1, $target->entries);
    }
}
