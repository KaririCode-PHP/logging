<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Formatter\JsonFormatter;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\TestCase;

final class JsonFormatterTest extends TestCase
{
    private JsonFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new JsonFormatter();
    }

    public function testOutputEndsWithNewline(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $output = $this->formatter->format($entry);

        self::assertStringEndsWith("\n", $output);
    }

    public function testOutputIsValidJson(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Error,
            message: 'Something failed',
            channel: 'http',
            context: ['code' => 500],
        );

        $output = $this->formatter->format($entry);
        $decoded = json_decode(trim($output), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($decoded);
    }

    public function testContainsMandatoryFields(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $decoded = $this->decode($entry);

        self::assertArrayHasKey('timestamp', $decoded);
        self::assertArrayHasKey('level', $decoded);
        self::assertArrayHasKey('level_code', $decoded);
        self::assertArrayHasKey('channel', $decoded);
        self::assertArrayHasKey('message', $decoded);
    }

    public function testLevelFieldsAreCorrect(): void
    {
        $entry = new LogEntry(level: LogLevel::Warning, message: 'attention');
        $decoded = $this->decode($entry);

        self::assertSame('warning', $decoded['level']);
        self::assertSame(4, $decoded['level_code']);
    }

    public function testContextIncludedWhenPresent(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['user_id' => 42, 'action' => 'login'],
        );
        $decoded = $this->decode($entry);

        self::assertSame(42, $decoded['context']['user_id']);
        self::assertSame('login', $decoded['context']['action']);
    }

    public function testContextOmittedWhenEmpty(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $decoded = $this->decode($entry);

        self::assertArrayNotHasKey('context', $decoded);
    }

    public function testTraceFieldsIncluded(): void
    {
        $trace = new TraceContext(
            traceId: '4bf92f3577b34da6a3ce929d0e0e4736',
            spanId: '00f067aa0ba902b7',
            parentSpanId: 'abcdef1234567890',
        );

        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'traced',
            trace: $trace,
        );
        $decoded = $this->decode($entry);

        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $decoded['trace_id']);
        self::assertSame('00f067aa0ba902b7', $decoded['span_id']);
        self::assertSame('abcdef1234567890', $decoded['parent_span_id']);
    }

    public function testTraceFieldsOmittedWhenNoTrace(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'no trace');
        $decoded = $this->decode($entry);

        self::assertArrayNotHasKey('trace_id', $decoded);
        self::assertArrayNotHasKey('span_id', $decoded);
    }

    public function testTraceFieldsOmittedWhenDisabled(): void
    {
        $formatter = new JsonFormatter(includeTraceFields: false);
        $trace = new TraceContext(traceId: 'aabb', spanId: 'ccdd');
        $entry = new LogEntry(level: LogLevel::Info, message: 'test', trace: $trace);

        $decoded = json_decode(trim($formatter->format($entry)), true, 512, JSON_THROW_ON_ERROR);

        self::assertArrayNotHasKey('trace_id', $decoded);
    }

    public function testExtraIncludedWhenPresent(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            extra: ['hostname' => 'web-01'],
        );
        $decoded = $this->decode($entry);

        self::assertSame('web-01', $decoded['extra']['hostname']);
    }

    public function testExtraOmittedWhenEmpty(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $decoded = $this->decode($entry);

        self::assertArrayNotHasKey('extra', $decoded);
    }

    public function testFormatBatchConcatenatesLines(): void
    {
        $entries = [
            new LogEntry(level: LogLevel::Info, message: 'first'),
            new LogEntry(level: LogLevel::Error, message: 'second'),
        ];

        $output = $this->formatter->formatBatch($entries);
        $lines = array_filter(explode("\n", $output));

        self::assertCount(2, $lines);
        foreach ($lines as $line) {
            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            self::assertIsArray($decoded);
        }
    }

    public function testTimestampIsRfc3339Extended(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $decoded = $this->decode($entry);

        // RFC 3339 extended: 2026-02-28T12:34:56.789+00:00
        self::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}\+\d{2}:\d{2}$/',
            $decoded['timestamp'],
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function decode(LogEntry $entry): array
    {
        return json_decode(
            trim($this->formatter->format($entry)),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }
}
