<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Formatter\LogfmtFormatter;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\TestCase;

final class LogfmtFormatterTest extends TestCase
{
    private LogfmtFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new LogfmtFormatter();
    }

    public function testOutputEndsWithNewline(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        self::assertStringEndsWith("\n", $this->formatter->format($entry));
    }

    public function testContainsMandatoryKeys(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'hello', channel: 'app');
        $output = trim($this->formatter->format($entry));

        self::assertStringContainsString('ts=', $output);
        self::assertStringContainsString('level=info', $output);
        self::assertStringContainsString('channel=app', $output);
        self::assertStringContainsString('msg=hello', $output);
    }

    public function testMessageWithSpacesIsQuoted(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'hello world');
        $output = trim($this->formatter->format($entry));

        self::assertStringContainsString('msg="hello world"', $output);
    }

    public function testContextFieldsFlattened(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['user_id' => 42, 'action' => 'login'],
        );

        $output = trim($this->formatter->format($entry));

        self::assertStringContainsString('user_id=42', $output);
        self::assertStringContainsString('action=login', $output);
    }

    public function testTraceFieldsIncluded(): void
    {
        $trace = new TraceContext(traceId: 'aabb', spanId: 'ccdd');
        $entry = new LogEntry(level: LogLevel::Info, message: 'test', trace: $trace);

        $output = trim($this->formatter->format($entry));

        self::assertStringContainsString('trace_id=aabb', $output);
        self::assertStringContainsString('span_id=ccdd', $output);
    }

    public function testBooleanValues(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['active' => true, 'deleted' => false],
        );

        $output = trim($this->formatter->format($entry));
        self::assertStringContainsString('active=true', $output);
        self::assertStringContainsString('deleted=false', $output);
    }

    public function testFormatBatchConcatenates(): void
    {
        $entries = [
            new LogEntry(level: LogLevel::Info, message: 'first'),
            new LogEntry(level: LogLevel::Error, message: 'second'),
        ];

        $output = $this->formatter->formatBatch($entries);
        $lines = array_filter(explode("\n", $output));

        self::assertCount(2, $lines);
    }
}
