<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use KaririCode\Logging\Contract\ChannelRegistry as ChannelRegistryContract;
use KaririCode\Logging\Exception\ConfigurationException;
use Psr\Log\LoggerInterface;

// ── Core: ChannelRegistry ────────────────────────────────────────────
// PSR-3 loggers by channel name, with an optional default.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds the PSR-3 logger of each channel, filled at boot (by hand or by
 * ConfiguratorBridge) and read by the components that log. Registering a
 * name again replaces its logger.
 *
 * Preconditions: get() of an unknown name returns `defaultLogger` when
 * set and throws ConfigurationException otherwise.
 *
 * Thread-safety: filled at boot, read afterwards; one instance per
 * process or worker.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelRegistry;
 * use KaririCode\Logging\Core\NullLogger;
 *
 * $app = new NullLogger();
 * $registry = new ChannelRegistry(defaultLogger: $app);
 * $registry->register('audit', new NullLogger());
 *
 * assert($registry->get('audit') !== $app);
 * assert($registry->get('billing') === $app);   // not registered: the default
 * ```
 *
 * References: ADR-001; PSR-3.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final class ChannelRegistry implements ChannelRegistryContract
{
    /** @var array<string, LoggerInterface> */
    private array $loggers = [];

    public function __construct(
        private readonly ?LoggerInterface $defaultLogger = null,
    ) {}

    #[\Override]
    public function register(string $name, LoggerInterface $logger): void
    {
        $this->loggers[$name] = $logger;
    }

    #[\Override]
    public function get(string $name): LoggerInterface
    {
        return $this->loggers[$name] ?? $this->defaultLogger ?? throw ConfigurationException::unknownChannel($name);
    }

    #[\Override]
    public function has(string $name): bool
    {
        return isset($this->loggers[$name]);
    }

    #[\Override]
    public function channels(): array
    {
        return array_map(strval(...), array_keys($this->loggers));
    }
}
