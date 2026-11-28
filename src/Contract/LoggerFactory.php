<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use Psr\Log\LoggerInterface;

/**
 * Logger factory — creates configured logger instances.
 *
 * Abstracts logger construction from configuration sources. Implementations
 * may read from arrays, Configurator, or DI containers.
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface LoggerFactory
{
    /**
     * Creates a logger for the given channel name.
     *
     * If no specific configuration exists for the channel, the factory
     * SHOULD return a logger with the default channel configuration.
     */
    public function create(string $channel = 'default'): LoggerInterface;
}
