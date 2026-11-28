<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Formatter;

use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Formatter\LineFormatter;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\TestCase;

final class LineFormatterTest extends TestCase
{
    private LineFormatter $formatter;

    protected function setUp(): void
    {
        $this->formatter = new LineFormatter();
    }

    public function testOutputEndsWithNewline(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        self::assertStringEndsWith("\n", $this->formatter->format($entry));
    }

    public function testOutputContainsChannelAndLevel(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Warning,
            message: 'attention',
            channel: 'http',
        );

        $output = $this->formatter->format($entry);

        self::assertStringContainsString('http.WARNING:', $output);
    }

    public function testOutputContainsMessage(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'Hello World');
        $output = $this->formatter->format($entry);

        self::assertStringContainsString('Hello World', $output);
    }

    public function testContextAppearsAsJson(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            context: ['user' => 'admin'],
        );

        $output = $this->formatter->format($entry);
        self::assertStringContainsString('"user":"admin"', $output);
    }

    public function testEmptyContextOmitted(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $output = $this->formatter->format($entry);

        // Should just be: [timestamp] default.INFO: test\n
        // No JSON objects
        self::assertStringNotContainsString('{', $output);
    }

    public function testExtraAppearsWhenEnabled(): void
    {
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            extra: ['pid' => 1234],
        );

        $output = $this->formatter->format($entry);
        self::assertStringContainsString('"pid":1234', $output);
    }

    public function testExtraOmittedWhenDisabled(): void
    {
        $formatter = new LineFormatter(includeExtra: false);
        $entry = new LogEntry(
            level: LogLevel::Info,
            message: 'test',
            extra: ['pid' => 1234],
        );

        $output = $formatter->format($entry);
        self::assertStringNotContainsString('pid', $output);
    }

    public function testTraceIdAppended(): void
    {
        $trace = new TraceContext(traceId: 'abc123', spanId: 'def456');
        $entry = new LogEntry(level: LogLevel::Info, message: 'test', trace: $trace);

        $output = $this->formatter->format($entry);
        self::assertStringContainsString('[trace:abc123]', $output);
    }

    public function testNewlinesReplacedByDefault(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: "line1\nline2\r\nline3");
        $output = $this->formatter->format($entry);

        // Should be single line (except trailing \n)
        $lines = explode("\n", trim($output));
        self::assertCount(1, $lines);
    }

    public function testNewlinesPreservedWhenAllowed(): void
    {
        $formatter = new LineFormatter(allowInlineLineBreaks: true);
        $entry = new LogEntry(level: LogLevel::Info, message: "line1\nline2");
        $output = $formatter->format($entry);

        self::assertStringContainsString("line1\nline2", $output);
    }

    public function testTimestampFormat(): void
    {
        $entry = new LogEntry(level: LogLevel::Info, message: 'test');
        $output = $this->formatter->format($entry);

        // Starts with [timestamp]
        self::assertMatchesRegularExpression('/^\[\d{4}-\d{2}-\d{2}T/', $output);
    }

    public function testFormatBatchConcatenates(): void
    {
        $entries = [
            new LogEntry(level: LogLevel::Info, message: 'first'),
            new LogEntry(level: LogLevel::Error, message: 'second'),
        ];

        $output = $this->formatter->formatBatch($entries);
        self::assertStringContainsString('first', $output);
        self::assertStringContainsString('second', $output);
        self::assertStringContainsString('INFO', $output);
        self::assertStringContainsString('ERROR', $output);
    }
}
