<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use Closure;
use KaririCode\Logging\Contract\LoggerFactory as LoggerFactoryContract;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\Core\Sampler\AlwaysSampler;
use KaririCode\Logging\ValueObject\ChannelConfig;
use KaririCode\Logging\ValueObject\LogEntry;
use Psr\Log\LoggerInterface;

// ── Core: LoggerFactory ──────────────────────────────────────────────
// Builds channel loggers from ChannelConfig on first use.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds the ChannelLogger of a channel from its ChannelConfig the first
 * time it is asked for, and returns the same logger afterwards. A channel
 * without a configuration uses the "default" configuration under its own
 * name, so its entries still say where they came from; with no default
 * either, it gets a NullLogger.
 *
 * Preconditions: no two configurations share a name (ConfigurationException
 * otherwise); create() validates the channel name as ChannelLogger does.
 *
 * Thread-safety: caches loggers; one instance per process or worker.
 *
 * Side effects: none until a logger writes; `onFailure` goes to every
 * logger it builds.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\NullHandler;
 * use KaririCode\Logging\Core\LoggerFactory;
 * use KaririCode\Logging\Core\NullLogger;
 * use KaririCode\Logging\ValueObject\ChannelConfig;
 *
 * $factory = new LoggerFactory([new ChannelConfig(name: 'default', handlers: [new NullHandler()])]);
 *
 * $payments = $factory->create('payments');   // the "default" settings under its own name
 * $payments->info('Charged', ['order' => 42]);
 *
 * assert($payments instanceof ChannelLogger && $factory->create('payments') === $payments);
 * assert(new LoggerFactory()->create('payments') instanceof NullLogger);
 * ```
 *
 * References: ADR-001; PSR-3.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final class LoggerFactory implements LoggerFactoryContract
{
    /** @var array<string, ChannelConfig> */
    private readonly array $configs;

    /** @var array<string, LoggerInterface> */
    private array $loggers = [];

    /**
     * @param list<ChannelConfig>                                $channels
     * @param (Closure(DeliveryException, ?LogEntry): void)|null $onFailure
     */
    public function __construct(
        array $channels = [],
        private readonly ?Closure $onFailure = null,
    ) {
        $configs = [];

        foreach ($channels as $config) {
            if (isset($configs[$config->name])) {
                throw ConfigurationException::duplicateChannel($config->name);
            }

            $configs[$config->name] = $config;
        }

        $this->configs = $configs;
    }

    #[\Override]
    public function create(string $channel = 'default'): LoggerInterface
    {
        return $this->loggers[$channel] ??= $this->build($channel);
    }

    private function build(string $channel): LoggerInterface
    {
        $config = $this->configs[$channel] ?? $this->configs['default'] ?? null;

        if ($config === null) {
            return new NullLogger();
        }

        return new ChannelLogger(
            channel: $channel,
            handlers: $config->handlers,
            processors: $config->processors,
            minimumLevel: $config->minimumLevel,
            sampler: $config->sampler ?? new AlwaysSampler(),
            onFailure: $this->onFailure,
        );
    }
}
