<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Handler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\BufferedHandler;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class BufferedHandlerTest extends TestCase
{
    public function testBuffersEntriesBelowFlushLevel(): void
    {
        $handler = new BufferedHandler(
            targetHandler: new NullHandler(),
            bufferSize: 10,
        );

        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'b'));

        self::assertSame(2, $handler->getBufferCount());
    }

    public function testFlushesOnBufferOverflow(): void
    {
        $handler = new BufferedHandler(
            targetHandler: new NullHandler(),
            bufferSize: 3,
        );

        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'b'));
        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'c'));

        // Buffer should be empty after flush
        self::assertSame(0, $handler->getBufferCount());
    }

    public function testFlushesOnErrorLevel(): void
    {
        $handler = new BufferedHandler(
            targetHandler: new NullHandler(),
            bufferSize: 100,
            flushLevel: LogLevel::Error,
        );

        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'buffered'));
        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'buffered'));
        self::assertSame(2, $handler->getBufferCount());

        // Error triggers flush
        $handler->handle(new LogEntry(level: LogLevel::Error, message: 'flush trigger'));
        self::assertSame(0, $handler->getBufferCount());
    }

    public function testFlushOnClose(): void
    {
        $handler = new BufferedHandler(
            targetHandler: new NullHandler(),
            bufferSize: 100,
        );

        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'b'));
        self::assertSame(2, $handler->getBufferCount());

        $handler->close();
        self::assertSame(0, $handler->getBufferCount());
    }

    public function testExplicitFlush(): void
    {
        $handler = new BufferedHandler(
            targetHandler: new NullHandler(),
            bufferSize: 100,
        );

        $handler->handle(new LogEntry(level: LogLevel::Info, message: 'a'));
        $handler->flush();
        self::assertSame(0, $handler->getBufferCount());
    }

    public function testFlushOnEmptyBufferIsNoop(): void
    {
        $handler = new BufferedHandler(targetHandler: new NullHandler());
        $handler->flush(); // Should not throw
        self::assertSame(0, $handler->getBufferCount());
    }
}
