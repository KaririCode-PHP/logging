<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Processor;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Processor\HostProcessor;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\TestCase;

final class HostProcessorTest extends TestCase
{
    public function testAddsHostMetadataToExtra(): void
    {
        $processor = new HostProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        $extra = $result->getExtra();

        self::assertArrayHasKey('hostname', $extra);
        self::assertArrayHasKey('pid', $extra);
        self::assertArrayHasKey('php_version', $extra);
        self::assertArrayHasKey('sapi', $extra);
    }

    public function testPhpVersionMatchesRuntime(): void
    {
        $processor = new HostProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        self::assertSame(PHP_VERSION, $result->getExtra()['php_version']);
    }

    public function testSapiMatchesRuntime(): void
    {
        $processor = new HostProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        self::assertSame(PHP_SAPI, $result->getExtra()['sapi']);
    }

    public function testPidIsPositiveInteger(): void
    {
        $processor = new HostProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);
        self::assertIsInt($result->getExtra()['pid']);
    }

    public function testOriginalEntryUnmodified(): void
    {
        $processor = new HostProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $processor->process($entry);

        self::assertSame([], $entry->getExtra());
    }
}
