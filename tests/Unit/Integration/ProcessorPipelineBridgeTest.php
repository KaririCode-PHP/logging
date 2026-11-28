<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Integration;

use KaririCode\Logging\Contract\LogEntry as LogEntryContract;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Integration\ProcessorPipelineBridge;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class ProcessorPipelineBridgeTest extends TestCase
{
    public function testEmptyPipelineReturnsSameEntry(): void
    {
        $bridge = new ProcessorPipelineBridge([]);
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        self::assertSame($entry, $bridge->process($entry));
    }

    public function testProcessorsAppliedSequentially(): void
    {
        $processor1 = $this->createMock(Processor::class);
        $processor1->expects(self::once())->method('process')
            ->willReturnCallback(fn (LogEntryContract $e) => $e->withExtra(['step' => 1]));

        $processor2 = $this->createMock(Processor::class);
        $processor2->expects(self::once())->method('process')
            ->willReturnCallback(fn (LogEntryContract $e) => $e->withExtra(['step' => 2]));

        $bridge = new ProcessorPipelineBridge([$processor1, $processor2]);
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $bridge->process($entry);

        // Both enrichments should be present — step 2 overwrites step 1 in extra merge
        self::assertSame(2, $result->getExtra()['step']);
        self::assertSame(1, count(array_keys($result->getExtra())));
    }

    public function testEachProcessorReceivesPreviousOutput(): void
    {
        $processorA = new class implements Processor {
            public function process(LogEntryContract $entry): LogEntryContract
            {
                return $entry->withExtra(['a' => true]);
            }
        };

        $processorB = new class implements Processor {
            public function process(LogEntryContract $entry): LogEntryContract
            {
                // Should see 'a' from previous processor
                $extra = $entry->getExtra();
                $extra['b'] = isset($extra['a']);

                return $entry->withExtra($extra);
            }
        };

        $bridge = new ProcessorPipelineBridge([$processorA, $processorB]);
        $result = $bridge->process(new LogEntry(level: LogLevel::Info, message: 'test'));

        self::assertTrue($result->getExtra()['a']);
        self::assertTrue($result->getExtra()['b']);
    }

    public function testImplementsProcessorContract(): void
    {
        $bridge = new ProcessorPipelineBridge([]);
        self::assertInstanceOf(Processor::class, $bridge);
    }
}
