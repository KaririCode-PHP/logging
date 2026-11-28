<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Handler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Formatter\JsonFormatter;
use KaririCode\Logging\Formatter\LineFormatter;
use KaririCode\Logging\Handler\StreamHandler;
use KaririCode\Logging\Sink\NullSink;
use KaririCode\Logging\Sink\StreamSink;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class StreamHandlerTest extends TestCase
{
    public function testHandlesEntryAboveMinimumLevel(): void
    {
        $handler = new StreamHandler(
            sink: new NullSink(),
            formatter: new JsonFormatter(),
            minimumLevel: LogLevel::Info,
        );

        $entry = new LogEntry(level: LogLevel::Error, message: 'test');
        self::assertTrue($handler->handle($entry));
    }

    public function testRejectsEntryBelowMinimumLevel(): void
    {
        $handler = new StreamHandler(
            sink: new NullSink(),
            formatter: new JsonFormatter(),
            minimumLevel: LogLevel::Warning,
        );

        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        self::assertFalse($handler->handle($entry));
    }

    public function testIsHandlingChecksLevel(): void
    {
        $handler = new StreamHandler(
            sink: new NullSink(),
            minimumLevel: LogLevel::Error,
        );

        $errorEntry = new LogEntry(level: LogLevel::Error, message: 'error');
        $infoEntry = new LogEntry(level: LogLevel::Info, message: 'info');

        self::assertTrue($handler->isHandling($errorEntry));
        self::assertFalse($handler->isHandling($infoEntry));
    }

    public function testWritesFormattedOutputToSink(): void
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'klog_');

        try {
            $sink = new StreamSink($tempFile);
            $handler = new StreamHandler(
                sink: $sink,
                formatter: new JsonFormatter(),
            );

            $entry = new LogEntry(level: LogLevel::Info, message: 'Hello World');
            $handler->handle($entry);
            $handler->close();

            $content = file_get_contents($tempFile);
            $decoded = json_decode(trim($content), true, 512, JSON_THROW_ON_ERROR);

            self::assertSame('info', $decoded['level']);
            self::assertSame('Hello World', $decoded['message']);
        } finally {
            @unlink($tempFile);
        }
    }

    public function testCloseFlushesAndClosesSink(): void
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'klog_');

        try {
            $sink = new StreamSink($tempFile);
            $handler = new StreamHandler(sink: $sink);

            $handler->handle(new LogEntry(level: LogLevel::Info, message: 'test'));
            $handler->close();

            // After close, file should have content
            self::assertNotEmpty(file_get_contents($tempFile));
        } finally {
            @unlink($tempFile);
        }
    }

    public function testBubbleDefaultTrue(): void
    {
        $handler = new StreamHandler(sink: new NullSink());
        self::assertTrue($handler->isBubbling());
    }

    public function testBubbleCanBeDisabled(): void
    {
        $handler = new StreamHandler(sink: new NullSink(), bubble: false);
        self::assertFalse($handler->isBubbling());
    }
}
