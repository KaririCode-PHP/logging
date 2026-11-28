<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Core\ChannelLogger;
use KaririCode\Logging\Enum\FormatterType;
use KaririCode\Logging\Enum\LogLevel;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Formatter\JsonFormatter;
use KaririCode\Logging\Formatter\LineFormatter;
use KaririCode\Logging\Formatter\LogfmtFormatter;
use KaririCode\Logging\Handler\StreamHandler;
use KaririCode\Logging\Sampler\AlwaysSampler;
use KaririCode\Logging\Sink\StdoutSink;
use KaririCode\Logging\Sink\StreamSink;
use KaririCode\Logging\ValueObject\ChannelConfig;
use Psr\Log\LoggerInterface;

/**
 * Bridges kariricode/configurator configuration arrays to logger instances.
 *
 * Transforms array-based channel definitions into fully wired ChannelLogger
 * instances. Designed to work with the Configurator component when available,
 * but operates standalone with plain arrays.
 *
 * ## Configuration Schema
 *
 * ```php
 * $config = [
 *     'default_channel' => 'app',
 *     'channels' => [
 *         'app' => [
 *             'level' => 'info',
 *             'handlers' => [
 *                 [
 *                     'type' => 'stream',
 *                     'path' => '/var/log/app.log',
 *                     'formatter' => 'json',
 *                 ],
 *             ],
 *             'processors' => ['timestamp', 'host', 'memory'],
 *         ],
 *         'security' => [
 *             'level' => 'warning',
 *             'handlers' => [
 *                 ['type' => 'stream', 'path' => '/var/log/security.log', 'formatter' => 'json'],
 *                 ['type' => 'stdout', 'formatter' => 'line'],
 *             ],
 *             'processors' => ['timestamp', 'trace', 'sanitization'],
 *         ],
 *     ],
 * ];
 * ```
 *
 * ## Soft Dependency
 *
 * This bridge is always available. When kariricode/configurator is installed,
 * configuration can be loaded from YAML/JSON files via the Configurator
 * component. Without it, arrays are passed directly.
 *
 * @package KaririCode\Logging\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ConfiguratorBridge
{
    /** @var array<string, class-string<Processor>> */
    private array $processorRegistry = [];

    /** @var array<string, Processor> */
    private array $processorInstances = [];

    public function __construct()
    {
    }

    /**
     * Registers a named processor type for configuration resolution.
     *
     * @param class-string<Processor> $className
     */
    public function registerProcessorType(string $name, string $className): self
    {
        $this->processorRegistry[$name] = $className;

        return $this;
    }

    /**
     * Registers a pre-built processor instance by name.
     */
    public function registerProcessor(string $name, Processor $processor): self
    {
        $this->processorInstances[$name] = $processor;

        return $this;
    }

    /**
     * Builds a ChannelConfig from an array definition.
     *
     * @param array{
     *     level?: string,
     *     handlers?: list<array{type: string, path?: string, formatter?: string}>,
     *     processors?: list<string>,
     *     sampler?: array{type: string, rate?: float},
     * } $channelDefinition
     */
    public function buildChannelConfig(string $name, array $channelDefinition): ChannelConfig
    {
        $level = LogLevel::fromPsr3String($channelDefinition['level'] ?? 'debug');

        $handlers = array_map(
            fn (array $handlerDef): Handler => $this->buildHandler($handlerDef, $level),
            $channelDefinition['handlers'] ?? [],
        );

        $processors = array_map(
            fn (string $processorName): Processor => $this->resolveProcessor($processorName),
            $channelDefinition['processors'] ?? [],
        );

        return new ChannelConfig(
            name: $name,
            minimumLevel: $level,
            handlers: $handlers,
            processors: $processors,
        );
    }

    /**
     * Builds a complete logger from an array channel definition.
     */
    public function buildLogger(string $name, array $channelDefinition): LoggerInterface
    {
        $config = $this->buildChannelConfig($name, $channelDefinition);

        return new ChannelLogger(
            channel: $config->name,
            handlers: $config->handlers,
            processors: $config->processors,
            minimumLevel: $config->minimumLevel,
            sampler: $config->sampler,
        );
    }

    // ── Handler Construction ──────────────────────────────────────────

    /**
     * @param array{type: string, path?: string, formatter?: string} $definition
     */
    private function buildHandler(array $definition, LogLevel $minimumLevel): Handler
    {
        $formatter = $this->buildFormatter($definition['formatter'] ?? 'json');

        $sink = match ($definition['type']) {
            'stream' => new StreamSink($definition['path'] ?? 'php://stderr'),
            'stdout' => new StdoutSink(),
            'stderr' => new StdoutSink('php://stderr'),
            default => throw ConfigurationException::missingHandler($definition['type']),
        };

        return new StreamHandler(
            sink: $sink,
            formatter: $formatter,
            minimumLevel: $minimumLevel,
        );
    }

    private function buildFormatter(string $type): Formatter
    {
        return match ($type) {
            'json', FormatterType::Json->name => new JsonFormatter(),
            'line', FormatterType::Line->name => new LineFormatter(),
            'logfmt', FormatterType::Logfmt->name => new LogfmtFormatter(),
            default => new JsonFormatter(),
        };
    }

    // ── Processor Resolution ──────────────────────────────────────────

    private function resolveProcessor(string $name): Processor
    {
        if (isset($this->processorInstances[$name])) {
            return $this->processorInstances[$name];
        }

        if (isset($this->processorRegistry[$name])) {
            $instance = new ($this->processorRegistry[$name])();
            $this->processorInstances[$name] = $instance;

            return $instance;
        }

        // Attempt built-in processor resolution
        $builtIn = $this->resolveBuiltInProcessor($name);
        if (null !== $builtIn) {
            $this->processorInstances[$name] = $builtIn;

            return $builtIn;
        }

        throw new ConfigurationException("Unknown processor: '{$name}'");
    }

    private function resolveBuiltInProcessor(string $name): ?Processor
    {
        $classMap = [
            'timestamp' => \KaririCode\Logging\Processor\TimestampProcessor::class,
            'trace' => \KaririCode\Logging\Processor\TraceContextProcessor::class,
            'memory' => \KaririCode\Logging\Processor\MemoryProcessor::class,
            'host' => \KaririCode\Logging\Processor\HostProcessor::class,
            'exception' => \KaririCode\Logging\Processor\ExceptionProcessor::class,
        ];

        if (isset($classMap[$name])) {
            return new $classMap[$name]();
        }

        return null;
    }
}
