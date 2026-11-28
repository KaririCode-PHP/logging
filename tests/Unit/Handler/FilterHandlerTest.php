<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Handler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\FilterHandler;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class FilterHandlerTest extends TestCase
{
    public function testPassesEntriesAboveMinimum(): void
    {
        $handler = new FilterHandler(
            inner: new NullHandler(),
            minimumLevel: LogLevel::Warning,
        );

        $entry = new LogEntry(level: LogLevel::Error, message: 'test');
        self::assertTrue($handler->handle($entry));
    }

    public function testRejectsEntriesBelowMinimum(): void
    {
        $handler = new FilterHandler(
            inner: new NullHandler(),
            minimumLevel: LogLevel::Warning,
        );

        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        self::assertFalse($handler->handle($entry));
    }

    public function testBandPassFiltering(): void
    {
        // Only Warning through Critical (exclude Emergency)
        $handler = new FilterHandler(
            inner: new NullHandler(),
            minimumLevel: LogLevel::Warning,
            maximumLevel: LogLevel::Critical,
        );

        // Emergency should be filtered (more severe than max)
        self::assertFalse($handler->isHandling(new LogEntry(level: LogLevel::Emergency, message: '')));

        // Alert should be filtered (more severe than max)
        self::assertFalse($handler->isHandling(new LogEntry(level: LogLevel::Alert, message: '')));

        // Critical should pass (equal to max)
        self::assertTrue($handler->isHandling(new LogEntry(level: LogLevel::Critical, message: '')));

        // Error should pass (between min and max)
        self::assertTrue($handler->isHandling(new LogEntry(level: LogLevel::Error, message: '')));

        // Warning should pass (equal to min)
        self::assertTrue($handler->isHandling(new LogEntry(level: LogLevel::Warning, message: '')));

        // Info should be filtered (less severe than min)
        self::assertFalse($handler->isHandling(new LogEntry(level: LogLevel::Info, message: '')));
    }

    public function testClosesDelegateToInner(): void
    {
        $handler = new FilterHandler(inner: new NullHandler());
        $handler->close(); // Should not throw
        self::assertTrue(true);
    }
}
