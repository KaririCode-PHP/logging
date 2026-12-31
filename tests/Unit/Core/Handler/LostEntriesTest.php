<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Core\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\Handler\BufferedHandler;
use KaririCode\Logging\Core\Handler\FallbackHandler;
use KaririCode\Logging\Core\Handler\FilterHandler;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Integration\ObservabilityBridge;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** onFailure hears of every entry that a buffer accepted and then lost, whatever made it write (ADR-002). */
#[Group('fail-closed')]
final class LostEntriesTest extends TestCase
{
    /** @var list<array{?string, LogCode, ?string}> the message of the entry, the code and the handler of each failure */
    private array $lost = [];

    #[Test]
    public function aBatchThatFailsReportsEachOfItsEntries(): void
    {
        $logger = $this->logger(new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 3));

        $logger->info('one');
        $logger->info('two');
        self::assertSame([], $this->lost);
        $logger->info('three');

        self::assertSame(
            [
                ['one', LogCode::EntryNotWritten, RecordingHandler::class],
                ['two', LogCode::EntryNotWritten, RecordingHandler::class],
                ['three', LogCode::EntryNotWritten, BufferedHandler::class],
            ],
            $this->lost,
        );
    }

    /** The entry that brings the buffer to its size is held like the others, so its loss is reported by the target too. */
    #[Test]
    public function aBatchWrittenForItsSizeReportsEachOfItsEntries(): void
    {
        $large = ['body' => str_repeat('x', 4_000_000)];
        $meter = new ObservabilityBridge(new BufferedHandler(target: $this->losing('one', 'two', 'four'), bufferSize: 10));
        $logger = $this->logger($meter);

        $logger->info('one', $large);
        self::assertSame([], $this->lost);
        $logger->info('two', $large);
        self::assertSame(['one', 'two'], array_column($this->lost, 0));
        $logger->info('three', $large);
        $logger->info('four', $large);

        self::assertSame(['one', 'two', 'four'], array_column($this->lost, 0));
        self::assertSame([4, 1, 3], self::figures($meter));
    }

    #[Test]
    public function onlyTheLostEntriesOfABatchAreReported(): void
    {
        $logger = $this->logger(new BufferedHandler(target: $this->losing('two'), bufferSize: 3));

        $logger->info('one');
        $logger->info('two');
        $logger->info('three');

        self::assertSame(['two'], array_column($this->lost, 0));
    }

    #[Test]
    public function closeReportsWhatItCouldNotWrite(): void
    {
        $logger = $this->logger(new BufferedHandler(target: new RecordingHandler(failure: new \RuntimeException('disk full')), bufferSize: 10));
        $logger->info('one');
        $logger->info('two');

        $logger->close();

        self::assertSame(
            [['one', LogCode::HandlerFailed, RecordingHandler::class], ['two', LogCode::HandlerFailed, RecordingHandler::class]],
            $this->lost,
        );
    }

    #[Test]
    public function theDestructorReportsWhatItCouldNotWrite(): void
    {
        $logger = $this->logger(new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 10));
        $logger->info('one');
        $logger->info('two');

        unset($logger);

        self::assertSame(['one', 'two'], array_column($this->lost, 0), 'the logger and its buffer hold no cycle, so they go away here');
    }

    #[Test]
    public function aCallbackThatThrowsDoesNotEscapeTheDestructorOrHideTheNextLoss(): void
    {
        $calls = 0;
        $logger = new ChannelLogger(
            channel: 'app',
            handlers: [new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 10)],
            onFailure: static function () use (&$calls): never {
                ++$calls;

                throw new \RuntimeException('callback broke');
            },
        );
        $logger->info('one');
        $logger->info('two');

        unset($logger);

        self::assertSame(2, $calls);
    }

    /** @return iterable<string, array{\Closure(Handler): Handler}> */
    public static function wrappers(): iterable
    {
        yield 'a band of levels' => [static fn(Handler $inner): Handler => new FilterHandler($inner)];
        yield 'a meter' => [static fn(Handler $inner): Handler => new ObservabilityBridge($inner)];
        yield 'a primary' => [static fn(Handler $inner): Handler => new FallbackHandler(primary: $inner, fallback: new RecordingHandler(result: false))];
        yield 'a fallback' => [static fn(Handler $inner): Handler => new FallbackHandler(primary: new RecordingHandler(result: false), fallback: $inner)];
        yield 'another buffer' => [static fn(Handler $inner): Handler => new BufferedHandler(target: $inner, bufferSize: 1)];
    }

    /** @param \Closure(Handler): Handler $wrap */
    #[DataProvider('wrappers')]
    #[Test]
    public function aBufferInsideAnotherHandlerStillReportsEachEntry(\Closure $wrap): void
    {
        $logger = $this->logger($wrap(new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 3)));

        foreach (['one', 'two', 'three', 'four'] as $message) {
            $logger->info($message);
        }

        self::assertSame(['one', 'two', 'three'], array_column($this->lost, 0));
        $logger->close();
        self::assertSame(['one', 'two', 'three', 'four'], array_column($this->lost, 0));
    }

    #[Test]
    public function aBufferThatTwoLoggersShareTellsEachOneOfItsOwnEntries(): void
    {
        $buffer = new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 10);
        $others = [];
        $other = new ChannelLogger(channel: 'audit', handlers: [$buffer], onFailure: static function (DeliveryException $failure, ?LogEntry $entry) use (&$others): void {
            $others[] = $entry?->message;
        });

        $this->logger($buffer)->info('mine');
        $other->info('theirs');
        $other->error('theirs too');

        self::assertSame(['mine'], array_column($this->lost, 0));
        self::assertSame(['theirs', 'theirs too'], $others);
    }

    #[Test]
    public function anEntryHandedOverWithoutACallbackIsReportedToTheLoggerThatMadeItWrite(): void
    {
        $buffer = new BufferedHandler(target: $this->losing('direct'), bufferSize: 10);
        self::assertTrue($buffer->handle(Entries::at(message: 'direct')));

        $this->logger($buffer)->error('logged');

        self::assertSame(['direct'], array_column($this->lost, 0));
    }

    /** @return iterable<string, array{bool}> */
    public static function withAndWithoutACallback(): iterable
    {
        yield 'with onFailure' => [true];
        yield 'without onFailure' => [false];
    }

    #[DataProvider('withAndWithoutACallback')]
    #[Test]
    public function aMeterAroundABufferCountsTheEntriesLostLater(bool $callback): void
    {
        $meter = new ObservabilityBridge(new BufferedHandler(target: $this->losing('one', 'two'), bufferSize: 3));
        $logger = $callback ? $this->logger($meter) : new ChannelLogger(channel: 'app', handlers: [$meter]);

        $logger->info('one');
        $logger->info('two');
        self::assertSame([2, 2, 0], self::figures($meter));
        $logger->info('three');

        self::assertSame([3, 1, 2], self::figures($meter));
        self::assertSame($callback ? ['one', 'two'] : [], array_column($this->lost, 0));
    }

    #[Test]
    public function aLossAfterAResetIsCountedInTheNewPeriod(): void
    {
        $meter = new ObservabilityBridge(new BufferedHandler(target: $this->losing('one'), bufferSize: 10));
        $this->logger($meter)->info('one');

        $meter->reset();
        $meter->close();

        self::assertSame([0, 0, 1], self::figures($meter), 'no figure goes below zero');
        self::assertSame(['one'], array_column($this->lost, 0));
    }

    #[Test]
    public function aMeterWithoutAReportStillAnswersForTheEntriesLostWithThisOne(): void
    {
        $meter = new ObservabilityBridge(new BufferedHandler(target: $this->losing('one'), bufferSize: 2));

        self::assertTrue($meter->handle(Entries::at(message: 'one')));
        self::assertFalse($meter->handle(Entries::at(message: 'two')), 'the only sign of the loss for a handler of the application');
        self::assertTrue($meter->handle(Entries::at(message: 'three')));

        self::assertSame([3, 2, 1], self::figures($meter));
    }

    #[Test]
    public function aMeteredBufferStillGoesAwayWithItsLogger(): void
    {
        $logger = $this->logger(new ObservabilityBridge(new BufferedHandler(target: new RecordingHandler(result: false), bufferSize: 10)));
        $logger->info('one');

        unset($logger);

        self::assertSame(['one'], array_column($this->lost, 0), 'what the meter gives the buffer makes no cycle');
    }

    /** @return array{int, int, int} received, written and lost */
    private static function figures(ObservabilityBridge $meter): array
    {
        $metrics = $meter->snapshot();

        return [$metrics->entriesTotal, $metrics->entriesHandled, $metrics->entriesFailed];
    }

    private function logger(Handler $handler): ChannelLogger
    {
        $lost = &$this->lost;

        return new ChannelLogger(channel: 'app', handlers: [$handler], onFailure: static function (DeliveryException $failure, ?LogEntry $entry) use (&$lost): void {
            $lost[] = [$entry?->message, $failure->errorCode, $failure->handler];
        });
    }

    private function losing(string ...$messages): Handler
    {
        return new class (array_values($messages)) implements Handler {
            /** @param list<string> $messages */
            public function __construct(private readonly array $messages) {}

            #[\Override]
            public function handle(LogEntry $entry): bool
            {
                return !in_array($entry->message, $this->messages, true);
            }

            #[\Override]
            public function isHandling(LogEntry $entry): bool
            {
                return true;
            }

            #[\Override]
            public function close(): void {}
        };
    }
}
