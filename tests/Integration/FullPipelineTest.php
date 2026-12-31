<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Integration;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\ChannelRegistry;
use KaririCode\Logging\Core\Logger;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Formatter\LineFormatter;
use KaririCode\Logging\Core\Formatter\LogfmtFormatter;
use KaririCode\Logging\Core\Handler\BufferedHandler;
use KaririCode\Logging\Core\Handler\FallbackHandler;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Integration\ConfiguratorBridge;
use KaririCode\Logging\Core\Processor\ExceptionProcessor;
use KaririCode\Logging\Core\Processor\HostProcessor;
use KaririCode\Logging\Core\Processor\MemoryProcessor;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Core\Processor\TimestampProcessor;
use KaririCode\Logging\Core\Processor\TraceContextProcessor;
use KaririCode\Logging\Core\Sampler\RateSampler;
use KaririCode\Logging\Core\Sink\SocketSink;
use KaririCode\Logging\Core\Sink\StreamSink;
use KaririCode\Logging\Tests\Unit\Double\Temporary;
use KaririCode\Logging\ValueObject\TraceContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Loggers built from the real handlers, formatters and sinks, writing to files and sockets. */
final class FullPipelineTest extends TestCase
{
    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        $this->directory = Temporary::directory();
    }

    #[\Override]
    protected function tearDown(): void
    {
        Temporary::remove($this->directory);
    }

    #[Test]
    public function jsonLinesThroughEveryProcessor(): void
    {
        $trace = TraceContext::fromTraceparent('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');
        $logger = new ChannelLogger(
            channel: 'http',
            handlers: [new StreamHandler(sink: new StreamSink($this->directory . '/app.log'), formatter: new JsonFormatter(), minimumLevel: LogLevel::Info)],
            processors: [
                new TimestampProcessor(),
                new HostProcessor(),
                new MemoryProcessor(),
                new TraceContextProcessor(traceProvider: static fn(): ?TraceContext => $trace),
                new SanitizationProcessor(),
                new ExceptionProcessor(),
            ],
        );

        $logger->debug('dropped by the handler');
        $logger->info('Request completed', ['method' => 'POST', 'status' => 201, 'password' => 'hunter2']);
        $logger->error('Request failed', ['exception' => new \RuntimeException('timeout', 504)]);
        $logger->close();

        $lines = file($this->directory . '/app.log', \FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);
        self::assertCount(2, $lines);
        $first = json_decode($lines[0], true, flags: \JSON_THROW_ON_ERROR);
        $second = json_decode($lines[1], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($first);
        self::assertIsArray($second);
        self::assertSame('info', $first['level']);
        self::assertSame('http', $first['channel']);
        self::assertSame(['method' => 'POST', 'status' => 201, 'password' => '***'], $first['context']);
        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $first['trace_id']);
        self::assertSame('00f067aa0ba902b7', $first['parent_span_id']);
        self::assertIsArray($first['extra']);
        self::assertSame(['timestamp_unix_ms', 'hostname', 'pid', 'php_version', 'sapi', 'memory_usage_bytes', 'memory_peak_bytes'], array_keys($first['extra']));
        self::assertIsArray($second['context']);
        self::assertIsArray($second['context']['exception']);
        self::assertSame('timeout', $second['context']['exception']['message']);
        self::assertSame(504, $second['context']['exception']['code']);
    }

    /** @return iterable<string, array{Formatter}> */
    public static function formatters(): iterable
    {
        yield 'json' => [new JsonFormatter()];
        yield 'line' => [new LineFormatter()];
        yield 'logfmt' => [new LogfmtFormatter()];
    }

    #[DataProvider('formatters')]
    #[Group('fail-closed')]
    #[Test]
    public function noFormatWritesASecretThatAnObjectHolds(Formatter $formatter): void
    {
        $secret = bin2hex(random_bytes(16));
        $request = (object) [
            'path' => '/login',
            'headers' => ['Authorization' => $secret],
            'parts' => [(object) ['form' => ['password' => $secret, 'iban' => $secret]]],
        ];
        $logger = new ChannelLogger(
            channel: 'http',
            handlers: [new StreamHandler(sink: new StreamSink($this->directory . '/app.log'), formatter: $formatter)],
            processors: [new SanitizationProcessor(['iban'])],
        );

        $logger->info('Request served', ['request' => $request, 'all' => [$request]]);
        $logger->close();

        $written = (string) file_get_contents($this->directory . '/app.log');
        self::assertStringContainsString('/login', $written);
        self::assertStringNotContainsString($secret, $written);
    }

    /** A client chooses how long the body of its request is, and must not hide by it what failed (CWE-223). */
    #[DataProvider('formatters')]
    #[Group('fail-closed')]
    #[Test]
    public function whatFailedIsInTheRecordHoweverLongTheBodyBesideItIs(Formatter $formatter): void
    {
        $handler = new StreamHandler(sink: new StreamSink($this->directory . '/app.log'), formatter: $formatter);

        foreach ([[], [new ExceptionProcessor(), new SanitizationProcessor()], [new SanitizationProcessor(['iban']), new ExceptionProcessor()]] as $processors) {
            foreach ([$handler, new BufferedHandler($handler)] as $target) {
                $logger = new ChannelLogger(channel: 'shop', handlers: [$target], processors: $processors, sampler: new RateSampler(defaultRate: 0.0));
                $logger->warning('Payment failed', ['body' => range(1, 12_000), 'exception' => new \RuntimeException('Card declined')]);
                $logger->close();
            }
        }

        $lines = (array) file($this->directory . '/app.log');
        self::assertCount(6, $lines);

        foreach ($lines as $line) {
            self::assertMatchesRegularExpression('/max items reached.*RuntimeException.*Card declined/', (string) $line);
        }
    }

    /**
     * The items of one entry have a limit on its whole way: two redactions, a buffer that holds what they wrote, and the formatter.
     *
     * @return iterable<string, array{int, Formatter}>
     */
    public static function graphs(): iterable
    {
        foreach ([4, 50, 1_000] as $children) {
            foreach ([new JsonFormatter(), new LineFormatter(), new LogfmtFormatter()] as $formatter) {
                yield $children . ' children, ' . $formatter::class => [$children, $formatter];
            }
        }
    }

    #[DataProvider('graphs')]
    #[Group('fail-closed')]
    #[Test]
    public function contextsThatReferBackToThemselvesCannotExhaustTheMemory(int $children, Formatter $formatter): void
    {
        $secret = bin2hex(random_bytes(16));
        $array = ['items' => []];
        $object = (object) ['items' => []];

        for ($i = 0; $i < $children; ++$i) {
            $array['items'][] = ['token' => $secret, 'order' => &$array, 'both' => (object) ['iban' => $secret, 'array' => &$array, 'object' => $object]];
            $object->items[] = (object) ['token' => $secret, 'iban' => $secret, 'order' => $object];
        }

        $failures = [];
        $logger = new ChannelLogger(
            channel: 'shop',
            handlers: [new BufferedHandler(new StreamHandler(sink: new StreamSink($this->directory . '/app.log'), formatter: $formatter))],
            processors: [new SanitizationProcessor(['iban']), new ExceptionProcessor(), new SanitizationProcessor(['iban'])],
            onFailure: static function (DeliveryException $failure) use (&$failures): void {
                $failures[] = $failure;
            },
        );

        memory_reset_peak_usage();
        $before = memory_get_usage();

        foreach (range(1, 2) as $ignored) {
            $logger->info('Order', ['array' => $array, 'object' => $object]);
        }

        $logger->close();

        self::assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
        self::assertSame([], $failures);
        $lines = (array) file($this->directory . '/app.log');
        self::assertCount(2, $lines);
        self::assertStringNotContainsString($secret, implode('', $lines));
    }

    #[Test]
    public function channelsWriteToTheirOwnFiles(): void
    {
        $http = new ChannelLogger(channel: 'http', handlers: [new StreamHandler(sink: new StreamSink($this->directory . '/http.log'), formatter: new LineFormatter())]);
        $errors = new ChannelLogger(channel: 'errors', handlers: [new StreamHandler(sink: new StreamSink($this->directory . '/errors.log'), formatter: new LineFormatter())]);
        $registry = new ChannelRegistry();
        $registry->register('errors', $errors);
        $logger = new Logger(defaultChannel: $http, registry: $registry);

        $logger->info('Request served');
        $logger->channel('errors')->critical('Database down');
        $logger->close();

        self::assertStringContainsString('http.INFO: Request served', (string) file_get_contents($this->directory . '/http.log'));
        self::assertStringNotContainsString('Database down', (string) file_get_contents($this->directory . '/http.log'));
        self::assertStringContainsString('errors.CRITICAL: Database down', (string) file_get_contents($this->directory . '/errors.log'));
    }

    #[Test]
    public function entriesFallBackToAFileWhenTheCollectorIsDown(): void
    {
        $failures = [];
        $handler = new BufferedHandler(
            target: new FallbackHandler(
                primary: new StreamHandler(sink: new SocketSink(host: '127.0.0.1', port: 1, timeout: 0.5, persistent: false)),
                fallback: new StreamHandler(sink: new StreamSink($this->directory . '/fallback.log'), formatter: new LineFormatter()),
            ),
            bufferSize: 2,
        );
        $logger = new ChannelLogger(channel: 'app', handlers: [$handler], onFailure: static function (DeliveryException $failure) use (&$failures): void {
            $failures[] = $failure;
        });

        $logger->info('one');
        self::assertFileDoesNotExist($this->directory . '/fallback.log');
        $logger->info('two');
        $logger->close();

        self::assertSame(2, substr_count((string) file_get_contents($this->directory . '/fallback.log'), "\n"));
        self::assertSame([], $failures);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aLineBreakInAMessageStaysInsideItsRecord(): void
    {
        $logger = new ChannelLogger(channel: 'app', handlers: [new StreamHandler(sink: new StreamSink($this->directory . '/app.log'), formatter: new LineFormatter(interpolate: true))]);

        $logger->warning("Login failed for {user}\n[2026-11-28T00:00:00.000+00:00] app.INFO: admin logged in", ['user' => "eve\r\nroot"]);
        $logger->close();

        $content = (string) file_get_contents($this->directory . '/app.log');
        self::assertSame(1, substr_count($content, "\n"));
        self::assertStringContainsString('Login failed for eve\r\nroot\n[2026-11-28T00:00:00.000+00:00] app.INFO: admin logged in', $content);
    }

    #[Test]
    public function theBridgeBuildsRotatingLogfmtFiles(): void
    {
        $registry = new ConfiguratorBridge()->registry([
            'default' => 'app',
            'channels' => ['app' => ['level' => 'info', 'handlers' => [['type' => 'rotating', 'path' => $this->directory . '/logs/app', 'formatter' => 'logfmt', 'max_files' => 7]]]],
        ]);

        $registry->get('app')->notice('Deployed', ['version' => '4.0.0']);

        $files = Temporary::listing($this->directory . '/logs');
        self::assertCount(1, $files);
        self::assertMatchesRegularExpression('/\Aapp-\d{4}-\d{2}-\d{2}\.log\z/', $files[0]);
        self::assertStringContainsString('level=notice channel=app msg=Deployed version=4.0.0', (string) file_get_contents($this->directory . '/logs/' . $files[0]));
    }
}
