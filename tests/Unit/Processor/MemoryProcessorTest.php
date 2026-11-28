<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Processor;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Processor\MemoryProcessor;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class MemoryProcessorTest extends TestCase
{
    public function testAddsMemoryBytesToExtra(): void
    {
        $processor = new MemoryProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        $extra = $result->getExtra();

        self::assertArrayHasKey('memory_usage_bytes', $extra);
        self::assertArrayHasKey('memory_peak_bytes', $extra);
        self::assertIsInt($extra['memory_usage_bytes']);
        self::assertIsInt($extra['memory_peak_bytes']);
        self::assertGreaterThan(0, $extra['memory_usage_bytes']);
    }

    public function testHumanReadableFormat(): void
    {
        $processor = new MemoryProcessor(formatAsReadable: true);
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        $extra = $result->getExtra();

        self::assertArrayHasKey('memory_usage', $extra);
        self::assertArrayHasKey('memory_peak', $extra);
        self::assertIsString($extra['memory_usage']);
        self::assertMatchesRegularExpression('/\d+\.?\d*\s(B|KB|MB|GB)/', $extra['memory_usage']);
    }

    public function testPeakAlwaysGreaterOrEqualToCurrent(): void
    {
        $processor = new MemoryProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        $extra = $result->getExtra();

        self::assertGreaterThanOrEqual(
            $extra['memory_usage_bytes'],
            $extra['memory_peak_bytes'],
        );
    }
}
