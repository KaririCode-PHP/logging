<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\FallbackHandler;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\ValueObject\LogEntry as LogEntryVO;
use PHPUnit\Framework\TestCase;

final class FallbackHandlerTest extends TestCase
{
    public function testUsesPrimaryWhenSuccessful(): void
    {
        $primary = $this->createMock(Handler::class);
        $primary->method('handle')->willReturn(true);

        $fallback = $this->createMock(Handler::class);
        $fallback->expects(self::never())->method('handle');

        $handler = new FallbackHandler(primary: $primary, fallback: $fallback);
        $entry = new LogEntryVO(level: LogLevel::Info, message: 'test');

        self::assertTrue($handler->handle($entry));
    }

    public function testUsesFallbackWhenPrimaryFails(): void
    {
        $primary = $this->createMock(Handler::class);
        $primary->method('handle')->willReturn(false);

        $fallback = $this->createMock(Handler::class);
        $fallback->expects(self::once())->method('handle')->willReturn(true);

        $handler = new FallbackHandler(primary: $primary, fallback: $fallback);
        $entry = new LogEntryVO(level: LogLevel::Info, message: 'test');

        self::assertTrue($handler->handle($entry));
    }

    public function testReturnsFalseWhenBothFail(): void
    {
        $primary = $this->createMock(Handler::class);
        $primary->method('handle')->willReturn(false);

        $fallback = $this->createMock(Handler::class);
        $fallback->method('handle')->willReturn(false);

        $handler = new FallbackHandler(primary: $primary, fallback: $fallback);
        $entry = new LogEntryVO(level: LogLevel::Info, message: 'test');

        self::assertFalse($handler->handle($entry));
    }

    public function testIsHandlingReturnsTrueIfEitherHandles(): void
    {
        $primary = $this->createMock(Handler::class);
        $primary->method('isHandling')->willReturn(false);

        $fallback = $this->createMock(Handler::class);
        $fallback->method('isHandling')->willReturn(true);

        $handler = new FallbackHandler(primary: $primary, fallback: $fallback);
        $entry = new LogEntryVO(level: LogLevel::Info, message: 'test');

        self::assertTrue($handler->isHandling($entry));
    }

    public function testCloseCallsBoth(): void
    {
        $primary = $this->createMock(Handler::class);
        $primary->expects(self::once())->method('close');

        $fallback = $this->createMock(Handler::class);
        $fallback->expects(self::once())->method('close');

        $handler = new FallbackHandler(primary: $primary, fallback: $fallback);
        $handler->close();
    }
}
