<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Processor;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Processor\TimestampProcessor;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class TimestampProcessorTest extends TestCase
{
    public function testAddsTimestampUnixMsToExtra(): void
    {
        $processor = new TimestampProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);

        self::assertArrayHasKey('timestamp_unix_ms', $result->getExtra());
        self::assertIsInt($result->getExtra()['timestamp_unix_ms']);
    }

    public function testOriginalEntryUnmodified(): void
    {
        $processor = new TimestampProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $processor->process($entry);

        self::assertSame([], $entry->getExtra());
    }

    public function testTimestampReasonable(): void
    {
        $processor = new TimestampProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        $unixMs = $result->getExtra()['timestamp_unix_ms'];

        // Should be within a few seconds of now
        $nowMs = (int) (microtime(true) * 1_000);
        self::assertLessThan(5_000, abs($nowMs - $unixMs));
    }
}
