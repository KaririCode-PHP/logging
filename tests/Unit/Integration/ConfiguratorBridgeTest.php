<?php

declare(strict_types=1);

namespace KaririCode\Logging\Tests\Unit\Integration;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Exception\LogCode;
use KaririCode\Logging\Core\Handler\RotatingFileHandler;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Integration\ConfiguratorBridge;
use KaririCode\Logging\Integration\LoggingConfigProvider;
use KaririCode\Logging\Core\Processor\ExceptionProcessor;
use KaririCode\Logging\Core\Processor\HostProcessor;
use KaririCode\Logging\Core\Processor\MemoryProcessor;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Core\Processor\TimestampProcessor;
use KaririCode\Logging\Core\Processor\TraceContextProcessor;
use KaririCode\Logging\Tests\Unit\Double\Temporary;
use KaririCode\Logging\ValueObject\LogEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ConfiguratorBridgeTest extends TestCase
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
    public function buildsARegistryFromTheLoggingNamespace(): void
    {
        $registry = new ConfiguratorBridge()->registry([
            'default' => 'app',
            'channels' => [
                'app' => ['level' => 'info', 'handlers' => [['type' => 'stream', 'path' => $this->directory . '/app.log', 'formatter' => 'logfmt']]],
                'audit' => ['handlers' => [['type' => 'stream', 'path' => $this->directory . '/audit.log', 'formatter' => 'line']], 'processors' => ['sanitize']],
            ],
        ]);

        $registry->get('app')->debug('dropped');
        $registry->get('app')->info('kept');
        $registry->get('audit')->notice('Role changed', ['password' => 'x']);
        $registry->get('unknown')->warning('falls back');

        self::assertSame(['app', 'audit'], $registry->channels());
        self::assertSame(2, substr_count((string) file_get_contents($this->directory . '/app.log'), "\n"));
        self::assertStringContainsString('msg=kept', (string) file_get_contents($this->directory . '/app.log'));
        self::assertStringContainsString('msg="falls back"', (string) file_get_contents($this->directory . '/app.log'));
        self::assertStringContainsString('audit.NOTICE: Role changed {"password":"***"}', (string) file_get_contents($this->directory . '/audit.log'));
    }

    #[Group('fail-closed')]
    #[Test]
    public function withoutDefaultUnknownNamesAreRejected(): void
    {
        $registry = new ConfiguratorBridge()->registry(['channels' => ['app' => []]]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::UnknownChannel->value);

        $registry->get('other');
    }

    #[Test]
    public function anEmptyNamespaceGivesAnEmptyRegistry(): void
    {
        self::assertSame([], new ConfiguratorBridge()->registry([])->channels());
    }

    #[Test]
    public function theProviderDefaultsBuildALogger(): void
    {
        $provider = new LoggingConfigProvider();
        $registry = new ConfiguratorBridge()->registry($provider->defaults());

        self::assertSame('logging', $provider->namespace());
        self::assertSame(['default' => 'string', 'channels' => 'array'], $provider->schema());
        self::assertSame(['app'], $registry->channels());
        self::assertSame($registry->get('app'), $registry->get('anything'));
    }

    #[Test]
    public function channelReadsLevelHandlersAndProcessors(): void
    {
        $config = new ConfiguratorBridge()->channel('app', [
            'level' => 'warning',
            'handlers' => [
                ['type' => 'stdout'],
                ['type' => 'stderr', 'formatter' => 'line', 'level' => 'error'],
                ['type' => 'null'],
                ['type' => 'socket', 'host' => '127.0.0.1', 'port' => 5170],
                ['type' => 'rotating', 'path' => $this->directory . '/app', 'max_files' => 3],
                ['type' => 'stream'],
            ],
            'processors' => ['timestamp', 'trace', 'memory', 'host', 'exception', 'sanitize'],
        ]);

        self::assertSame('app', $config->name);
        self::assertSame(LogLevel::Warning, $config->minimumLevel);
        self::assertSame(
            [StreamHandler::class, StreamHandler::class, StreamHandler::class, StreamHandler::class, RotatingFileHandler::class, StreamHandler::class],
            array_map(static fn(object $handler): string => $handler::class, $config->handlers),
        );
        self::assertSame(
            [TimestampProcessor::class, TraceContextProcessor::class, MemoryProcessor::class, HostProcessor::class, ExceptionProcessor::class, SanitizationProcessor::class],
            array_map(static fn(object $processor): string => $processor::class, $config->processors),
        );
        self::assertTrue($config->handlers[0]->isHandling($this->entry(LogLevel::Warning)), 'handlers take the channel level');
        self::assertFalse($config->handlers[0]->isHandling($this->entry(LogLevel::Notice)));
        self::assertFalse($config->handlers[1]->isHandling($this->entry(LogLevel::Warning)), 'a handler may set its own level');
        self::assertTrue($config->handlers[1]->isHandling($this->entry(LogLevel::Error)));
        self::assertNull($config->sampler);
    }

    #[Test]
    public function aDefinitionWithoutSettingsLogsEverythingNowhere(): void
    {
        $config = new ConfiguratorBridge()->channel('app', []);

        self::assertSame(LogLevel::Debug, $config->minimumLevel);
        self::assertSame([], $config->handlers);
        self::assertEquals([new SanitizationProcessor()], $config->processors);
    }

    #[Test]
    public function registeredProcessorsAreBuiltByTheirFactoriesAndOverrideBuiltIns(): void
    {
        $processor = new class implements Processor {
            #[\Override]
            public function process(LogEntry $entry): LogEntry
            {
                return $entry->withExtra(['request_id' => 'r-1']);
            }
        };
        $base = new ConfiguratorBridge();
        $bridge = $base->withProcessor('request', static fn(): Processor => $processor)->withProcessor('host', static fn(): Processor => $processor);

        self::assertEquals([$processor, $processor, new SanitizationProcessor()], $bridge->channel('app', ['processors' => ['request', 'host']])->processors);
        self::assertSame([$processor], $base->withProcessor('sanitize', static fn(): Processor => $processor)->channel('app', ['processors' => ['sanitize']])->processors);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::UnknownProcessor->value);

        $base->channel('app', ['processors' => ['request']]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aFactoryMustReturnAProcessor(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionCode(LogCode::InvalidDefinition->value);
        $this->expectExceptionMessage('must return a Processor');

        new ConfiguratorBridge()->withProcessor('broken', static fn(): string => 'not a processor')->channel('app', ['processors' => ['broken']]);
    }

    #[Test]
    public function theFailureCallbackReachesEveryLogger(): void
    {
        $failures = [];
        $bridge = new ConfiguratorBridge(onFailure: static function (DeliveryException $failure) use (&$failures): void {
            $failures[] = $failure->errorCode;
        });
        $file = $this->directory . '/a-file';
        file_put_contents($file, '');

        $bridge->logger('app', ['handlers' => [['type' => 'stream', 'path' => $file . '/below.log']]])->error('lost');
        $bridge->withProcessor('x', static fn(): Processor => new TimestampProcessor())->logger('app', ['handlers' => [['type' => 'stream', 'path' => $file . '/below.log']]])->error('lost');

        self::assertSame([LogCode::EntryNotWritten, LogCode::EntryNotWritten], $failures);
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownNamesAreReported(): void
    {
        $cases = [
            [['handlers' => [['type' => 'kafka']]], LogCode::UnknownHandlerType, 'Channel "app": unknown handler type;', 'kafka', 'type'],
            [['handlers' => [['type' => 'stdout', 'formatter' => 'xml']]], LogCode::UnknownFormatter, 'Channel "app": unknown formatter;', 'xml', 'formatter'],
            [['handlers' => [[]]], LogCode::UnknownHandlerType, 'Channel "app": unknown handler type;', '""', 'type'],
            [['processors' => ['geo']], LogCode::UnknownProcessor, 'Channel "app": unknown processor;', 'geo', 'processors'],
        ];

        foreach ($cases as [$definition, $code, $message, $rejected, $key]) {
            try {
                new ConfiguratorBridge()->channel('app', $definition);
                self::fail('expected ConfigurationException: ' . $message);
            } catch (ConfigurationException $e) {
                self::assertSame($code, $e->errorCode);
                self::assertStringContainsString($message, $e->getMessage());
                // The rejected name stays out of the message; the channel and the key locate it (E-047; ADR-008).
                self::assertStringNotContainsString($rejected, $e->getMessage());
                self::assertSame('app', $e->channel);
                self::assertSame($key, $e->key);
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function definitionsOfTheWrongShapeAreReported(): void
    {
        $cases = [
            [['level' => 3], '"level" must be a string'],
            [['handlers' => 'stdout'], '"handlers" must be a list'],
            [['handlers' => ['a' => ['type' => 'stdout']]], '"handlers" must be a list'],
            [['handlers' => ['stdout']], 'each of its handlers must be a map'],
            [['handlers' => [['type' => 'stdout', 'formatter' => 1]]], '"formatter" must be a string'],
            [['handlers' => [['type' => 'stdout', 'level' => true]]], '"level" must be a string'],
            [['handlers' => [['type' => 'rotating', 'path' => '/tmp/x', 'max_files' => '3']]], '"max_files" must be an integer'],
            [['handlers' => [['type' => 'socket', 'host' => 'h', 'port' => '514']]], '"port" must be an integer'],
            [['handlers' => [['type' => 'stream', 'path' => 7]]], '"path" must be a string'],
            [['processors' => 'sanitize'], '"processors" must be a list'],
            [['processors' => [['sanitize']]], 'each processor must be given by name'],
        ];

        foreach ($cases as [$definition, $message]) {
            try {
                new ConfiguratorBridge()->channel('app', $definition);
                self::fail('expected ConfigurationException: ' . $message);
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidDefinition, $e->errorCode);
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function theNamespaceItselfMustHaveTheRightShape(): void
    {
        $cases = [
            [['channels' => 'app'], '"channels" must map names'],
            [['default' => 1, 'channels' => []], '"default" must be a channel name'],
            [['default' => 'missing', 'channels' => ['app' => []]], '"default" must name one of the channels'],
            [['channels' => ['app' => 'stdout']], 'a channel and each of its handlers must be a map'],
        ];

        foreach ($cases as [$logging, $message]) {
            try {
                new ConfiguratorBridge()->registry($logging);
                self::fail('expected ConfigurationException: ' . $message);
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidDefinition, $e->errorCode);
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function unknownLevels(): iterable
    {
        yield 'of a channel' => [['level' => 'verbose']];
        yield 'of a channel, empty' => [['level' => '']];
        yield 'of a stream handler' => [['handlers' => [['type' => 'stdout', 'level' => 'verbose']]]];
        yield 'of a rotating handler' => [['level' => 'info', 'handlers' => [['type' => 'rotating', 'path' => '/tmp/x', 'level' => 'verbose']]]];
        yield 'of a handler, empty' => [['handlers' => [['type' => 'null', 'level' => '']]]];
    }

    /** @param array<string, mixed> $definition */
    #[DataProvider('unknownLevels')]
    #[Group('fail-closed')]
    #[Test]
    public function anUnknownLevelNameIsRefusedAndNeverReplaced(array $definition): void
    {
        try {
            new ConfiguratorBridge()->registry(['channels' => ['app' => $definition]]);
            self::fail('expected ConfigurationException');
        } catch (ConfigurationException $e) {
            self::assertSame(LogCode::InvalidDefinition, $e->errorCode);
            self::assertSame('app', $e->channel);
            self::assertSame('level', $e->key);
            self::assertStringContainsString('"level" must be a PSR-3 level', $e->getMessage());
            self::assertStringNotContainsString('verbose', $e->getMessage());
            self::assertInstanceOf(InvalidLevelException::class, $e->getPrevious());
        }
    }

    #[Test]
    public function invalidHandlerSettingsReachTheirOwnChecks(): void
    {
        foreach ([[['type' => 'rotating'], 'RotatingFileHandler'], [['type' => 'socket'], 'SocketSink']] as [$handler, $component]) {
            try {
                new ConfiguratorBridge()->channel('app', ['handlers' => [$handler]]);
                self::fail('expected ConfigurationException');
            } catch (ConfigurationException $e) {
                self::assertSame(LogCode::InvalidSetting, $e->errorCode);
                self::assertSame($component, $e->component);
            }
        }
    }

    #[Test]
    public function numericChannelNamesAreNames(): void
    {
        $registry = new ConfiguratorBridge()->registry(['default' => '7', 'channels' => ['7' => [], 'app' => []]]);

        self::assertSame(['7', 'app'], $registry->channels());
        self::assertSame($registry->get('7'), $registry->get('unknown'));
    }

    #[Test]
    public function aRotatingHandlerKeepsThirtyFilesByDefault(): void
    {
        for ($day = 1; $day <= 31; ++$day) {
            touch(sprintf('%s/app-2026-10-%02d.log', $this->directory, $day));
        }

        $logger = new ConfiguratorBridge()->logger('app', ['handlers' => [['type' => 'rotating', 'path' => $this->directory . '/app']]]);
        $logger->info('x');
        $logger->close();

        self::assertCount(30, Temporary::listing($this->directory));
        self::assertNotContains('app-2026-10-02.log', Temporary::listing($this->directory));
        self::assertContains('app-2026-10-03.log', Temporary::listing($this->directory));
    }

    #[Test]
    public function aSocketHandlerWithoutAPortSuitsAUnixSocket(): void
    {
        $config = new ConfiguratorBridge()->channel('app', ['handlers' => [['type' => 'socket', 'host' => 'unix://' . $this->directory . '/log.sock']]]);

        self::assertCount(1, $config->handlers);
    }

    #[Test]
    public function theProviderDeclaresStandardErrorAsTheDefault(): void
    {
        self::assertSame(
            ['default' => 'app', 'channels' => ['app' => ['level' => 'debug', 'handlers' => [['type' => 'stderr', 'formatter' => 'json']], 'processors' => []]]],
            new LoggingConfigProvider()->defaults(),
        );
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function channelsThatDoNotNameRedaction(): iterable
    {
        yield 'no processors' => [[]];
        yield 'an empty list, as an application may write' => [['processors' => []]];
        yield 'other processors' => [['processors' => ['trace', 'host']]];
    }

    /** @param array<string, mixed> $definition */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('channelsThatDoNotNameRedaction')]
    public function aChannelRedactsSecretsWithoutNamingTheProcessor(array $definition): void
    {
        $path = $this->directory . '/app.log';
        $secret = bin2hex(random_bytes(16));
        $config = new readonly class ($secret) {
            public function __construct(public string $dsn, public string $dbPassword = '') {}
        };

        new ConfiguratorBridge()
            ->logger('app', $definition + ['handlers' => [['type' => 'stream', 'path' => $path]]])
            ->info('Connected', [
                'password' => $secret,
                'headers' => ['Authorization' => 'Basic ' . $secret, 'Cookie' => 'sid=' . $secret],
                'smtp' => ['credentials' => ['user' => 'ana', 'password' => $secret]],
                'private_key' => $secret,
                'connection' => new $config('sqlite::memory:', $secret),
            ]);

        $written = (string) file_get_contents($path);
        self::assertStringNotContainsString($secret, $written);
        self::assertStringContainsString('sqlite::memory:', $written);
    }

    #[Group('fail-closed')]
    #[Test]
    public function redactionRunsAfterTheProcessorsThatAddFields(): void
    {
        $bridge = new ConfiguratorBridge()->withProcessor('request', static fn(): Processor => new class implements Processor {
            #[\Override]
            public function process(LogEntry $entry): LogEntry
            {
                return $entry->withReplacedContext(['session_id' => 'abc']);
            }
        });

        $config = $bridge->channel('app', ['processors' => ['request']]);
        $entry = $this->entry(LogLevel::Info);
        foreach ($config->processors as $processor) {
            $entry = $processor->process($entry);
        }

        self::assertSame(['session_id' => '***'], $entry->context);
    }

    #[Test]
    public function aNamedRedactionKeepsItsPlaceAndIsNotRepeated(): void
    {
        $own = new SanitizationProcessor(['iban']);
        $config = new ConfiguratorBridge()
            ->withProcessor('strict', static fn(): Processor => $own)
            ->channel('app', ['processors' => ['strict', 'host']]);

        self::assertCount(2, $config->processors);
        self::assertSame($own, $config->processors[0]);
    }

    private function entry(LogLevel $level): LogEntry
    {
        return LogEntry::now(level: $level, message: 'x', channel: 'app');
    }
}
