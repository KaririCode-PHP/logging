<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Processor;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Processor\TraceContextProcessor;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\TestCase;

final class TraceContextProcessorTest extends TestCase
{
    public function testAutoGeneratesTraceWhenMissing(): void
    {
        $processor = new TraceContextProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);

        self::assertNotNull($result->getTrace());
        self::assertSame(32, strlen($result->getTrace()->traceId));
        self::assertSame(16, strlen($result->getTrace()->spanId));
    }

    public function testPreservesExistingTrace(): void
    {
        $existingTrace = new TraceContext(traceId: 'existing_trace', spanId: 'existing_span');
        $processor = new TraceContextProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test', trace: $existingTrace);

        $result = $processor->process($entry);

        self::assertSame($existingTrace, $result->getTrace());
    }

    public function testUsesExternalProvider(): void
    {
        $providedTrace = new TraceContext(traceId: 'provider_trace', spanId: 'provider_span');
        $processor = new TraceContextProcessor(
            traceProvider: fn () => $providedTrace,
        );
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);

        self::assertSame($providedTrace, $result->getTrace());
    }

    public function testProviderReturningNullFallsBackToGenerate(): void
    {
        $processor = new TraceContextProcessor(
            traceProvider: fn () => null,
            generateIfMissing: true,
        );
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);

        self::assertNotNull($result->getTrace());
    }

    public function testNoGenerationWhenDisabled(): void
    {
        $processor = new TraceContextProcessor(
            traceProvider: null,
            generateIfMissing: false,
        );
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');

        $result = $processor->process($entry);

        self::assertNull($result->getTrace());
    }

    public function testOriginalEntryUnmodified(): void
    {
        $processor = new TraceContextProcessor();
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $processor->process($entry);

        self::assertNull($entry->getTrace());
    }
}
