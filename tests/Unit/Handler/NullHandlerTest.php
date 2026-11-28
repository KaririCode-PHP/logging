<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Handler;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Handler\NullHandler;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class NullHandlerTest extends TestCase
{
    public function testAlwaysHandles(): void
    {
        $handler = new NullHandler();
        $entry = new LogEntry(level: LogLevel::Debug, message: 'test');

        self::assertTrue($handler->handle($entry));
        self::assertTrue($handler->isHandling($entry));
    }

    public function testCloseDoesNotThrow(): void
    {
        $handler = new NullHandler();
        $handler->close();
        self::assertTrue(true);
    }
}
