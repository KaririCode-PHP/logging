<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use KaririCode\Logging\Contract\ChannelRegistry as ChannelRegistryContract;
use KaririCode\Logging\Exception\ConfigurationException;
use Psr\Log\LoggerInterface;

/**
 * In-memory registry of named logger channels.
 *
 * Provides channel isolation: each domain concern (http, security,
 * database, etc.) gets its own logger with independent handlers,
 * processors, and minimum levels.
 *
 * ## Thread Safety
 *
 * This registry is NOT thread-safe. In async/parallel contexts, build
 * the registry during bootstrap and treat it as read-only at runtime.
 *
 * @package KaririCode\Logging\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ChannelRegistry implements ChannelRegistryContract
{
    /** @var array<string, LoggerInterface> */
    private array $loggers = [];

    public function __construct(
        private readonly ?LoggerInterface $defaultLogger = null,
    ) {
    }

    public function register(string $name, LoggerInterface $logger): void
    {
        $this->loggers[$name] = $logger;
    }

    public function get(string $name): LoggerInterface
    {
        if (isset($this->loggers[$name])) {
            return $this->loggers[$name];
        }

        if (null !== $this->defaultLogger) {
            return $this->defaultLogger;
        }

        throw ConfigurationException::unknownChannel($name);
    }

    public function has(string $name): bool
    {
        return isset($this->loggers[$name]);
    }

    /** @return list<string> */
    public function channels(): array
    {
        return array_keys($this->loggers);
    }
}
