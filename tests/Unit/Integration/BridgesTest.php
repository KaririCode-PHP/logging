<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Integration;

use KaririCode\Contract\Processor\Pipeline;
use KaririCode\Contract\Processor\Processor as ValueProcessor;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Integration\ObservabilityBridge;
use KaririCode\Logging\Integration\ProcessorPipelineBridge;
use KaririCode\Logging\Tests\Unit\Double\Entries;
use KaririCode\Logging\Tests\Unit\Double\RecordingHandler;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BridgesTest extends TestCase
{
    #[Test]
    public function observabilityBridgeCountsWhatTheHandlerWrites(): void
    {
        $bridge = new ObservabilityBridge(new RecordingHandler());

        $bridge->handle(Entries::at(level: LogLevel::Info));
        $bridge->handle(Entries::at(level: LogLevel::Info));
        $bridge->handle(Entries::at(level: LogLevel::Error));
        $metrics = $bridge->snapshot();

        self::assertSame(3, $metrics->entriesTotal);
        self::assertSame(3, $metrics->entriesHandled);
        self::assertSame(0, $metrics->entriesFailed);
        self::assertSame(['info' => 2, 'error' => 1], $metrics->levelCounts);
        self::assertGreaterThanOrEqual(0.0, $metrics->lastWriteMs);
        self::assertGreaterThanOrEqual($metrics->lastWriteMs, $metrics->totalWriteMs);
        self::assertLessThan(1_000.0, $metrics->totalWriteMs);
    }

    #[Test]
    public function observabilityBridgeCountsLostEntriesAndPassesExceptionsOn(): void
    {
        $failing = new ObservabilityBridge(new RecordingHandler(result: false));
        $throwing = new ObservabilityBridge(new RecordingHandler(failure: new \RuntimeException('disk full')));

        self::assertFalse($failing->handle(Entries::at()));

        try {
            $throwing->handle(Entries::at());
            self::fail('expected the handler exception');
        } catch (\RuntimeException $e) {
            self::assertSame('disk full', $e->getMessage());
        }

        self::assertSame(1, $failing->snapshot()->entriesFailed);
        self::assertSame(0, $failing->snapshot()->entriesHandled);
        self::assertSame(1, $throwing->snapshot()->entriesFailed);
        self::assertSame(1.0, $throwing->snapshot()->failureRate());
    }

    #[Test]
    public function observabilityBridgeTimesTheWrite(): void
    {
        $slow = new class implements \KaririCode\Logging\Contract\Handler {
            #[\Override]
            public function handle(\KaririCode\Logging\ValueObject\LogEntry $entry): bool
            {
                usleep(20_000);

                return true;
            }

            #[\Override]
            public function isHandling(\KaririCode\Logging\ValueObject\LogEntry $entry): bool
            {
                return true;
            }

            #[\Override]
            public function close(): void {}
        };
        $bridge = new ObservabilityBridge($slow);

        $bridge->handle(Entries::at());
        $bridge->handle(Entries::at());

        self::assertGreaterThan(15.0, $bridge->snapshot()->lastWriteMs);
        self::assertLessThan(1_000.0, $bridge->snapshot()->lastWriteMs);
        self::assertGreaterThan(30.0, $bridge->snapshot()->totalWriteMs);
        self::assertGreaterThan(15.0, $bridge->snapshot()->averageWriteMs());
    }

    #[Test]
    public function observabilityBridgeResetsAndDelegates(): void
    {
        $inner = new RecordingHandler(minimumLevel: LogLevel::Warning);
        $bridge = new ObservabilityBridge($inner);
        $bridge->handle(Entries::at(level: LogLevel::Error));

        $bridge->reset();
        $metrics = $bridge->snapshot();

        self::assertSame([0, 0, 0, 0.0, 0.0, []], [$metrics->entriesTotal, $metrics->entriesHandled, $metrics->entriesFailed, $metrics->lastWriteMs, $metrics->totalWriteMs, $metrics->levelCounts]);
        self::assertTrue($bridge->isHandling(Entries::at(level: LogLevel::Error)));
        self::assertFalse($bridge->isHandling(Entries::at(level: LogLevel::Info)));

        $bridge->close();
        self::assertSame(1, $inner->closed);
    }

    #[Test]
    public function processorPipelineBridgeRunsAPipelineOverTheContext(): void
    {
        $pipeline = new class implements Pipeline {
            #[\Override]
            public function addProcessor(ValueProcessor $processor): self
            {
                return $this;
            }

            #[\Override]
            public function process(mixed $input): mixed
            {
                return is_array($input) ? array_map(static fn(mixed $value): mixed => is_string($value) ? trim($value) : $value, $input) : $input;
            }
        };
        $entry = Entries::at(context: ['name' => '  Ana  ', 'age' => 30])->withTrace(Entries::trace());

        $processed = new ProcessorPipelineBridge($pipeline)->process($entry);

        self::assertSame(['name' => 'Ana', 'age' => 30], $processed->context);
        self::assertSame($entry->trace, $processed->trace);
    }

    #[Test]
    public function processorPipelineBridgeTakesASingleProcessor(): void
    {
        $processor = new class implements ValueProcessor {
            #[\Override]
            public function process(mixed $input): mixed
            {
                return ['replaced' => true];
            }
        };

        self::assertSame(['replaced' => true], new ProcessorPipelineBridge($processor)->process(Entries::at(context: ['a' => 1]))->context);
    }

    #[Test]
    public function aPipelineThatDoesNotReturnAnArrayIsAnError(): void
    {
        $processor = new class implements ValueProcessor {
            #[\Override]
            public function process(mixed $input): mixed
            {
                return 'not an array';
            }
        };

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::InvalidSetting->value);
        $this->expectExceptionMessage('Invalid ProcessorPipelineBridge setting');

        new ProcessorPipelineBridge($processor)->process(Entries::at());
    }
}
