<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Integration;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\Integration\AsyncBridge;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class AsyncBridgeTest extends TestCase
{
    public function testBuffersEntries(): void
    {
        $bridge = new AsyncBridge(
            inner: new NullHandler(),
            bufferCapacity: 10,
        );

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'b'));

        self::assertSame(2, $bridge->bufferSize());
    }

    public function testFlushesOnCapacity(): void
    {
        $bridge = new AsyncBridge(
            inner: new NullHandler(),
            bufferCapacity: 3,
        );

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'b'));
        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'c'));

        self::assertSame(0, $bridge->bufferSize());
    }

    public function testExplicitFlush(): void
    {
        $bridge = new AsyncBridge(
            inner: new NullHandler(),
            bufferCapacity: 100,
        );

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        self::assertSame(1, $bridge->bufferSize());

        $bridge->flush();
        self::assertSame(0, $bridge->bufferSize());
    }

    public function testCloseFlushesAndClosesInner(): void
    {
        $bridge = new AsyncBridge(
            inner: new NullHandler(),
            bufferCapacity: 100,
        );

        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $bridge->close();

        self::assertSame(0, $bridge->bufferSize());
    }

    public function testFailureCountTracked(): void
    {
        $bridge = new AsyncBridge(inner: new NullHandler());

        // NullHandler always succeeds, so failure count should be 0
        $bridge->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $bridge->flush();

        self::assertSame(0, $bridge->failureCount());
    }

    public function testDelegatesIsHandlingToInner(): void
    {
        $bridge = new AsyncBridge(inner: new NullHandler());
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        self::assertTrue($bridge->isHandling($entry));
    }
}
