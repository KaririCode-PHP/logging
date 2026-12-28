<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use Closure;
use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sink;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Core\ChannelRegistry;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Exception\InvalidLevelException;
use KaririCode\Logging\Core\Formatter\JsonFormatter;
use KaririCode\Logging\Core\Formatter\LineFormatter;
use KaririCode\Logging\Core\Formatter\LogfmtFormatter;
use KaririCode\Logging\Core\Handler\RotatingFileHandler;
use KaririCode\Logging\Core\Handler\StreamHandler;
use KaririCode\Logging\Core\Processor\ExceptionProcessor;
use KaririCode\Logging\Core\Processor\HostProcessor;
use KaririCode\Logging\Core\Processor\MemoryProcessor;
use KaririCode\Logging\Core\Processor\SanitizationProcessor;
use KaririCode\Logging\Core\Processor\TimestampProcessor;
use KaririCode\Logging\Core\Processor\TraceContextProcessor;
use KaririCode\Logging\Core\Sink\NullSink;
use KaririCode\Logging\Core\Sink\SocketSink;
use KaririCode\Logging\Core\Sink\StdoutSink;
use KaririCode\Logging\Core\Sink\StreamSink;
use KaririCode\Logging\ValueObject\ChannelConfig;
use KaririCode\Logging\ValueObject\LogEntry;
use KaririCode\Logging\ValueObject\RotationPolicy;

// ── Integration: ConfiguratorBridge ──────────────────────────────────
// Channel loggers from the "logging" namespace of a configuration.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds channel loggers from plain configuration, the "logging"
 * namespace that LoggingConfigProvider declares to kariricode/configurator
 * (or any array of the same shape):
 *
 *     ['default' => 'app', 'channels' => ['app' => [
 *         'level' => 'info',
 *         'handlers' => [['type' => 'stream', 'path' => '/var/log/app.log', 'formatter' => 'json', 'level' => 'warning']],
 *         'processors' => ['trace', 'sanitize'],
 *     ]]]
 *
 * Handler types: stream (path, php://stderr by default), rotating (path,
 * max_files), stdout, stderr, socket (host, port) and null; formatters:
 * json, line and logfmt; built-in processors: timestamp, trace, memory,
 * host, exception and sanitize, plus the ones registered with
 * withProcessor(). Configuration names processors; it never names classes
 * to instantiate (ADR-007).
 *
 * Every channel redacts secrets, whether its processors name `sanitize` or
 * not (ADR-009): without it, a SanitizationProcessor runs last. Name it to
 * choose its place, or register another under that name; a channel that must
 * write raw values is built in code, with ChannelLogger.
 *
 * Preconditions: every key holds the type shown, and every `level` is a
 * PSR-3 name; ConfigurationException otherwise, while loggers are built.
 *
 * Thread-safety: immutable; withProcessor() returns a new bridge.
 *
 * Side effects: none; the loggers open their destinations on first write.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Integration\ConfiguratorBridge;
 *
 * $registry = new ConfiguratorBridge()->registry([
 *     'default' => 'app',
 *     'channels' => [
 *         'app' => ['level' => 'info', 'handlers' => [['type' => 'null', 'formatter' => 'json']]],
 *     ],
 * ]);
 * $registry->get('app')->info('Booted');
 *
 * assert($registry->channels() === ['app'] && $registry->get('other') === $registry->get('app'));
 * ```
 *
 * References: kariricode/contract Configuration\ConfigProvider; ADR-007.
 *
 * @see https://github.com/KaririCode-PHP/configurator
 *
 * @api
 */
final readonly class ConfiguratorBridge
{
    /**
     * @param array<string, Closure(): mixed>                    $processors factories of processors by name; each returns a Processor
     * @param (Closure(DeliveryException, ?LogEntry): void)|null $onFailure  given to every logger built
     */
    public function __construct(
        private array $processors = [],
        private ?Closure $onFailure = null,
    ) {}

    /** @param Closure(): mixed $factory returns a Processor */
    public function withProcessor(string $name, Closure $factory): self
    {
        return new self(processors: [...$this->processors, $name => $factory], onFailure: $this->onFailure);
    }

    /**
     * A registry with a logger for each entry of "channels"; "default", when
     * present, names the channel unknown names fall back to.
     *
     * @param array<array-key, mixed> $logging
     */
    public function registry(array $logging): ChannelRegistry
    {
        $channels = $logging['channels'] ?? [];
        $default = $logging['default'] ?? null;

        if (!is_array($channels) || ($default !== null && !is_string($default))) {
            throw ConfigurationException::channelsNotAMap();
        }

        $loggers = [];

        /** @var mixed $definition Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($channels as $key => $definition) {
            $name = (string) $key;
            $loggers[] = [$name, $this->logger($name, self::map($definition, $name))];
        }

        $registry = new ChannelRegistry(self::defaultLogger($loggers, $default));

        foreach ($loggers as [$name, $logger]) {
            $registry->register($name, $logger);
        }

        return $registry;
    }

    /** @param list<array{string, ChannelLogger}> $loggers */
    private static function defaultLogger(array $loggers, ?string $default): ?ChannelLogger
    {
        if ($default === null) {
            return null;
        }

        foreach ($loggers as [$name, $logger]) {
            if ($name === $default) {
                return $logger;
            }
        }

        throw ConfigurationException::defaultNotAChannel();
    }

    /** @param array<array-key, mixed> $definition */
    public function logger(string $name, array $definition): ChannelLogger
    {
        $config = $this->channel($name, $definition);

        return new ChannelLogger(
            channel: $config->name,
            handlers: $config->handlers,
            processors: $config->processors,
            minimumLevel: $config->minimumLevel,
            onFailure: $this->onFailure,
        );
    }

    /** @param array<array-key, mixed> $definition */
    public function channel(string $name, array $definition): ChannelConfig
    {
        $level = self::level($definition, $name);
        $names = self::items(definition: $definition, key: 'processors', channel: $name);
        $handlers = [];
        $processors = [];

        /** @var mixed $handler Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach (self::items(definition: $definition, key: 'handlers', channel: $name) as $handler) {
            $handlers[] = $this->handler(definition: self::map($handler, $name), channel: $name, channelLevel: $level);
        }

        /** @var mixed $processor Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($names as $processor) {
            $processors[] = $this->processor($processor, $name);
        }

        return new ChannelConfig(name: $name, minimumLevel: $level, handlers: $handlers, processors: self::redacting($processors, in_array(needle: 'sanitize', haystack: $names, strict: true)));
    }

    /**
     * The processors with redaction among them: last when the configuration
     * names none, so it also sees the fields the others add (ADR-009).
     *
     * @param list<Processor> $processors
     *
     * @return list<Processor>
     */
    private static function redacting(array $processors, bool $named): array
    {
        $redacts = $named || array_any($processors, static fn(Processor $processor): bool => $processor instanceof SanitizationProcessor);

        return $redacts ? $processors : [...$processors, new SanitizationProcessor()];
    }

    /** @param array<array-key, mixed> $definition */
    private function handler(array $definition, string $channel, LogLevel $channelLevel): Handler
    {
        $type = self::text(definition: $definition, key: 'type', default: '', channel: $channel);
        $formatter = self::formatter(self::text(definition: $definition, key: 'formatter', default: 'json', channel: $channel), $channel);
        $level = isset($definition['level']) ? self::level($definition, $channel) : $channelLevel;

        if ($type === 'rotating') {
            return new RotatingFileHandler(
                basePath: self::text(definition: $definition, key: 'path', default: '', channel: $channel),
                formatter: $formatter,
                minimumLevel: $level,
                policy: new RotationPolicy(maxFiles: self::integer(definition: $definition, key: 'max_files', default: 30, channel: $channel)),
            );
        }

        return new StreamHandler(sink: self::sink(type: $type, definition: $definition, channel: $channel), formatter: $formatter, minimumLevel: $level);
    }

    /** @param array<array-key, mixed> $definition */
    private static function sink(string $type, array $definition, string $channel): Sink
    {
        return match ($type) {
            'stream' => new StreamSink(self::text(definition: $definition, key: 'path', default: 'php://stderr', channel: $channel)),
            'stdout' => new StdoutSink(),
            'stderr' => new StdoutSink(useStderr: true),
            'socket' => new SocketSink(
                host: self::text(definition: $definition, key: 'host', default: '', channel: $channel),
                port: self::integer(definition: $definition, key: 'port', default: 0, channel: $channel),
            ),
            'null' => new NullSink(),
            default => throw ConfigurationException::handlerTypeUnknown($channel),
        };
    }

    private static function formatter(string $name, string $channel): Formatter
    {
        return match ($name) {
            'json' => new JsonFormatter(),
            'line' => new LineFormatter(),
            'logfmt' => new LogfmtFormatter(),
            default => throw ConfigurationException::formatterUnknown($channel),
        };
    }

    private function processor(mixed $name, string $channel): Processor
    {
        if (!is_string($name)) {
            throw ConfigurationException::processorNotNamed($channel);
        }

        $processor = isset($this->processors[$name]) ? ($this->processors[$name])() : self::builtIn($name, $channel);

        if (!$processor instanceof Processor) {
            throw ConfigurationException::processorFactoryInvalid($channel);
        }

        return $processor;
    }

    private static function builtIn(string $name, string $channel): Processor
    {
        return match ($name) {
            'timestamp' => new TimestampProcessor(),
            'trace' => new TraceContextProcessor(),
            'memory' => new MemoryProcessor(),
            'host' => new HostProcessor(),
            'exception' => new ExceptionProcessor(),
            'sanitize' => new SanitizationProcessor(),
            default => throw ConfigurationException::processorUnknown($channel),
        };
    }

    /** @return array<array-key, mixed> */
    private static function map(mixed $value, string $channel): array
    {
        if (!is_array($value)) {
            throw ConfigurationException::definitionNotAMap($channel);
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $definition
     *
     * @return list<mixed>
     */
    private static function items(array $definition, string $key, string $channel): array
    {
        $value = $definition[$key] ?? [];

        if (!is_array($value) || !array_is_list($value)) {
            throw ConfigurationException::settingNotAList($channel, $key);
        }

        return $value;
    }

    /** @param array<array-key, mixed> $definition */
    private static function text(array $definition, string $key, string $default, string $channel): string
    {
        $value = $definition[$key] ?? $default;

        if (!is_string($value)) {
            throw ConfigurationException::settingNotAString($channel, $key);
        }

        return $value;
    }

    /** @param array<array-key, mixed> $definition */
    private static function level(array $definition, string $channel): LogLevel
    {
        try {
            return LogLevel::fromPsr3String(self::text(definition: $definition, key: 'level', default: 'debug', channel: $channel));
        } catch (InvalidLevelException $exception) {
            throw ConfigurationException::levelNotAPsr3Name($channel, $exception);
        }
    }

    /** @param array<array-key, mixed> $definition */
    private static function integer(array $definition, string $key, int $default, string $channel): int
    {
        $value = $definition[$key] ?? $default;

        if (!is_int($value)) {
            throw ConfigurationException::settingNotAnInteger($channel, $key);
        }

        return $value;
    }
}
