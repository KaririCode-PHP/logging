<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Integration;

use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\ChannelRegistry;
use KaririCode\Logging\Core\Logger;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Formatter\JsonFormatter;
use KaririCode\Logging\Formatter\LineFormatter;
use KaririCode\Logging\Handler\BufferedHandler;
use KaririCode\Logging\Handler\FilterHandler;
use KaririCode\Logging\Handler\StreamHandler;
use KaririCode\Logging\Integration\ObservabilityBridge;
use KaririCode\Logging\Processor\ExceptionProcessor;
use KaririCode\Logging\Processor\HostProcessor;
use KaririCode\Logging\Processor\MemoryProcessor;
use KaririCode\Logging\Processor\SanitizationProcessor;
use KaririCode\Logging\Processor\TimestampProcessor;
use KaririCode\Logging\Processor\TraceContextProcessor;
use KaririCode\Logging\Sampler\AlwaysSampler;
use KaririCode\Logging\Sink\StreamSink;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end integration test exercising the complete ARFA 1.3 logging pipeline.
 *
 * Pipeline: Logger → ChannelLogger → Processors → Sampler → Handlers → Formatters → Sinks
 */
final class FullPipelineTest extends TestCase
{
    private string $logFile;
    private string $errorLogFile;

    protected function setUp(): void
    {
        $this->logFile = tempnam(sys_get_temp_dir(), 'klog_int_');
        $this->errorLogFile = tempnam(sys_get_temp_dir(), 'klog_err_');
    }

    protected function tearDown(): void
    {
        @unlink($this->logFile);
        @unlink($this->errorLogFile);
    }

    // ── Full Pipeline ─────────────────────────────────────────────────

    public function testFullPipelineWithProcessorsAndJsonOutput(): void
    {
        $logger = new ChannelLogger(
            channel: 'http',
            handlers: [
                new StreamHandler(
                    sink: new StreamSink($this->logFile),
                    formatter: new JsonFormatter(),
                    minimumLevel: LogLevel::Info,
                ),
            ],
            processors: [
                new TimestampProcessor(),
                new HostProcessor(),
                new MemoryProcessor(),
                new TraceContextProcessor(),
                new SanitizationProcessor(),
                new ExceptionProcessor(),
            ],
            minimumLevel: LogLevel::Info,
        );

        $logger->info('Request completed', [
            'method' => 'POST',
            'path' => '/api/v1/users',
            'status' => 201,
            'duration_ms' => 45,
            'password' => 'should_be_redacted',
        ]);

        $logger->close();

        // Verify output
        $content = file_get_contents($this->logFile);
        self::assertNotEmpty($content);

        $record = json_decode(trim($content), true, 512, JSON_THROW_ON_ERROR);

        // Mandatory fields
        self::assertSame('info', $record['level']);
        self::assertSame(6, $record['level_code']);
        self::assertSame('http', $record['channel']);
        self::assertSame('Request completed', $record['message']);

        // Context preserved (except PII)
        self::assertSame('POST', $record['context']['method']);
        self::assertSame(201, $record['context']['status']);
        self::assertSame('***', $record['context']['password'], 'PII should be redacted');

        // Extra from processors
        self::assertArrayHasKey('extra', $record);
        self::assertArrayHasKey('hostname', $record['extra']);
        self::assertArrayHasKey('pid', $record['extra']);
        self::assertArrayHasKey('memory_usage_bytes', $record['extra']);
        self::assertArrayHasKey('timestamp_unix_ms', $record['extra']);

        // Trace from TraceContextProcessor
        self::assertArrayHasKey('trace_id', $record);
        self::assertSame(32, strlen($record['trace_id']));
    }

    // ── Exception Logging ─────────────────────────────────────────────

    public function testExceptionProcessorStructuresThrowable(): void
    {
        $logger = new ChannelLogger(
            channel: 'app',
            handlers: [
                new StreamHandler(
                    sink: new StreamSink($this->logFile),
                    formatter: new JsonFormatter(),
                ),
            ],
            processors: [new ExceptionProcessor()],
        );

        $logger->error('Something failed', [
            'exception' => new \RuntimeException('DB connection timeout', 500),
        ]);

        $logger->close();

        $record = json_decode(trim(file_get_contents($this->logFile)), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($record['context']['exception']);
        self::assertSame('RuntimeException', $record['context']['exception']['class']);
        self::assertSame('DB connection timeout', $record['context']['exception']['message']);
        self::assertSame(500, $record['context']['exception']['code']);
    }

    // ── Multi-Channel ─────────────────────────────────────────────────

    public function testMultiChannelRouting(): void
    {
        $httpLogger = new ChannelLogger(
            channel: 'http',
            handlers: [new StreamHandler(sink: new StreamSink($this->logFile), formatter: new JsonFormatter())],
        );

        $errorLogger = new ChannelLogger(
            channel: 'errors',
            handlers: [new StreamHandler(sink: new StreamSink($this->errorLogFile), formatter: new JsonFormatter())],
        );

        $registry = new ChannelRegistry();
        $registry->register('http', $httpLogger);
        $registry->register('errors', $errorLogger);

        $logger = new Logger(defaultChannel: $httpLogger, registry: $registry);

        // Default channel
        $logger->info('Request served');

        // Named channel
        $logger->channel('errors')->error('Critical failure');

        $logger->close();

        // Verify HTTP log
        $httpContent = file_get_contents($this->logFile);
        $httpRecord = json_decode(trim($httpContent), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('http', $httpRecord['channel']);

        // Verify error log
        $errorContent = file_get_contents($this->errorLogFile);
        $errorRecord = json_decode(trim($errorContent), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('errors', $errorRecord['channel']);
        self::assertSame('error', $errorRecord['level']);
    }

    // ── Buffered + Filtered Pipeline ──────────────────────────────────

    public function testBufferedHandlerFlushesOnClose(): void
    {
        $streamHandler = new StreamHandler(
            sink: new StreamSink($this->logFile),
            formatter: new JsonFormatter(),
        );

        $bufferedHandler = new BufferedHandler(
            targetHandler: $streamHandler,
            bufferSize: 100, // Large buffer — won't auto-flush
        );

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$bufferedHandler],
        );

        $logger->info('Entry 1');
        $logger->info('Entry 2');
        $logger->info('Entry 3');

        // Before close — file might be empty (buffered)
        $logger->close();

        // After close — buffer flushed, entries written
        $lines = array_filter(explode("\n", file_get_contents($this->logFile)));
        self::assertCount(3, $lines);
    }

    // ── Observability ─────────────────────────────────────────────────

    public function testObservabilityBridgeCollectsMetrics(): void
    {
        $innerHandler = new StreamHandler(
            sink: new StreamSink($this->logFile),
            formatter: new JsonFormatter(),
        );

        $observableHandler = new ObservabilityBridge($innerHandler);

        $logger = new ChannelLogger(
            channel: 'test',
            handlers: [$observableHandler],
        );

        $logger->info('entry 1');
        $logger->info('entry 2');
        $logger->error('entry 3');

        $snapshot = $observableHandler->snapshot();

        self::assertSame(3, $snapshot['entries_total']);
        self::assertSame(3, $snapshot['entries_handled']);
        self::assertSame(0.0, $snapshot['failure_rate']);
        self::assertSame(2, $snapshot['level_counts']['info']);
        self::assertSame(1, $snapshot['level_counts']['error']);
        self::assertGreaterThan(0.0, $snapshot['write_time_total_ms']);

        $logger->close();
    }

    // ── Line Formatter ────────────────────────────────────────────────

    public function testLineFormatterOutput(): void
    {
        $logger = new ChannelLogger(
            channel: 'app',
            handlers: [
                new StreamHandler(
                    sink: new StreamSink($this->logFile),
                    formatter: new LineFormatter(),
                ),
            ],
        );

        $logger->info('Application started', ['version' => '4.0.0']);
        $logger->close();

        $output = file_get_contents($this->logFile);
        self::assertStringContainsString('app.INFO:', $output);
        self::assertStringContainsString('Application started', $output);
        self::assertStringContainsString('"version":"4.0.0"', $output);
    }
}
