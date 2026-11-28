<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Integration;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\Integration\ObservabilityBridge;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class ObservabilityBridgeTest extends TestCase
{
    public function testCountsEntries(): void
    {
        $bridge = new ObservabilityBridge(new NullHandler());

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $bridge->handle(new LogEntry(level: LogLevel::Error, message: 'b'));

        $snapshot = $bridge->snapshot();

        self::assertSame(2, $snapshot['entries_total']);
        self::assertSame(2, $snapshot['entries_handled']);
        self::assertSame(0, $snapshot['entries_failed']);
    }

    public function testTracksLevelDistribution(): void
    {
        $bridge = new ObservabilityBridge(new NullHandler());

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'b'));
        $bridge->handle(new LogEntry(level: LogLevel::Error, message: 'c'));

        $snapshot = $bridge->snapshot();

        self::assertSame(2, $snapshot['level_counts']['info']);
        self::assertSame(1, $snapshot['level_counts']['error']);
    }

    public function testTracksWriteTime(): void
    {
        $bridge = new ObservabilityBridge(new NullHandler());

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));

        $snapshot = $bridge->snapshot();

        self::assertGreaterThanOrEqual(0.0, $snapshot['write_time_last_ms']);
        self::assertGreaterThanOrEqual(0.0, $snapshot['write_time_total_ms']);
        self::assertGreaterThanOrEqual(0.0, $snapshot['write_time_avg_ms']);
    }

    public function testFailureRate(): void
    {
        $bridge = new ObservabilityBridge(new NullHandler());

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));

        $snapshot = $bridge->snapshot();
        self::assertSame(0.0, $snapshot['failure_rate']);
    }

    public function testResetClearsAll(): void
    {
        $bridge = new ObservabilityBridge(new NullHandler());

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $bridge->reset();

        $snapshot = $bridge->snapshot();

        self::assertSame(0, $snapshot['entries_total']);
        self::assertSame([], $snapshot['level_counts']);
    }

    public function testDelegatesToInnerHandler(): void
    {
        $bridge = new ObservabilityBridge(new NullHandler());
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        self::assertTrue($bridge->handle($entry));
        self::assertTrue($bridge->isHandling($entry));
    }
}
