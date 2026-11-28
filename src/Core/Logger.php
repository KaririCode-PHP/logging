<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use KaririCode\Logging\Contract\ChannelRegistry as ChannelRegistryContract;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Enum\LogLevel;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;

/**
 * Main PSR-3 logger — orchestrates channels, processors, and handlers.
 *
 * ## Architecture
 *
 * Logger is the entry point for all logging in a KaririCode application.
 * It delegates to the default channel by default, but can route entries
 * to named channels via the channel() method.
 *
 * ```
 * Application code
 *   → Logger::info(message, context)
 *     → ChannelLogger (default or named)
 *       → Processor pipeline (enrichment)
 *       → Sampler gate
 *       → Handler stack (format + sink)
 * ```
 *
 * ## Multi-Channel Usage
 *
 * ```php
 * $logger = new Logger(defaultChannel: $httpLogger, registry: $registry);
 *
 * // Uses default channel
 * $logger->info('Request completed', ['duration_ms' => 45]);
 *
 * // Uses named channel
 * $logger->channel('security')->warning('Failed login', ['ip' => $ip]);
 * ```
 *
 * ## Quick Construction
 *
 * ```php
 * // Minimal — single handler, no processors
 * $logger = Logger::withHandler(
 *     new StreamHandler(new StreamSink('/var/log/app.log')),
 * );
 *
 * // Full — handlers + processors + sampler
 * $logger = Logger::create(
 *     channel: 'app',
 *     handlers: [$fileHandler, $stdoutHandler],
 *     processors: [new HostProcessor(), new MemoryProcessor()],
 *     minimumLevel: LogLevel::Info,
 * );
 * ```
 *
 * ## ARFA 1.3 Compliance
 *
 * - P1: Immutable LogEntry instances throughout pipeline
 * - P2: Composable processor pipeline via ChannelLogger
 * - P3: Adaptive sampling via Sampler contract
 * - P4: Protocol-agnostic via Sink abstraction
 * - P5: Self-observable via ObservabilityBridge integration
 *
 * @package KaririCode\Logging\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class Logger implements LoggerInterface
{
    use LoggerTrait;

    public function __construct(
        private readonly LoggerInterface $defaultChannel,
        private readonly ?ChannelRegistryContract $registry = null,
    ) {
    }

    // ── Static Factories ──────────────────────────────────────────────

    /**
     * Creates a logger with a single handler — minimal configuration.
     */
    public static function withHandler(
        Handler $handler,
        string $channel = 'default',
        LogLevel $minimumLevel = LogLevel::Debug,
    ): self {
        return new self(
            defaultChannel: new ChannelLogger(
                channel: $channel,
                handlers: [$handler],
                minimumLevel: $minimumLevel,
            ),
        );
    }

    /**
     * Creates a fully-configured logger.
     *
     * @param list<Handler>   $handlers
     * @param list<Processor> $processors
     */
    public static function create(
        string $channel = 'default',
        array $handlers = [],
        array $processors = [],
        LogLevel $minimumLevel = LogLevel::Debug,
        ?Sampler $sampler = null,
        ?ChannelRegistryContract $registry = null,
    ): self {
        return new self(
            defaultChannel: new ChannelLogger(
                channel: $channel,
                handlers: $handlers,
                processors: $processors,
                minimumLevel: $minimumLevel,
                sampler: $sampler,
            ),
            registry: $registry,
        );
    }

    // ── Channel Access ────────────────────────────────────────────────

    /**
     * Returns a logger for the named channel.
     *
     * Falls back to the default channel if the registry is absent or
     * the channel is not registered.
     */
    public function channel(string $name): LoggerInterface
    {
        if (null === $this->registry) {
            return $this->defaultChannel;
        }

        return $this->registry->has($name)
            ? $this->registry->get($name)
            : $this->defaultChannel;
    }

    // ── PSR-3 LoggerInterface ─────────────────────────────────────────

    /** @param array<string, mixed> $context */
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        $this->defaultChannel->log($level, $message, $context);
    }

    // ── Lifecycle ─────────────────────────────────────────────────────

    /**
     * Closes the default channel and all registered channels.
     */
    public function close(): void
    {
        if ($this->defaultChannel instanceof ChannelLogger) {
            $this->defaultChannel->close();
        }

        if (null === $this->registry) {
            return;
        }

        foreach ($this->registry->channels() as $channelName) {
            $logger = $this->registry->get($channelName);
            if ($logger instanceof ChannelLogger) {
                $logger->close();
            }
        }
    }
}
