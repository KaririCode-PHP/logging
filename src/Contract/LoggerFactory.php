<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use Psr\Log\LoggerInterface;

// ── Contract: LoggerFactory ──────────────────────────────────────────
// Builds the PSR-3 logger of a channel on first use.
// ─────────────────────────────────────────────────────────────────────

/**
 * Builds the PSR-3 logger of a channel when a component first asks for
 * it, from configuration the factory holds; asking twice returns the same
 * logger.
 *
 * Preconditions: none; the built-in factory falls back to the "default"
 * channel and then to a logger that discards everything.
 *
 * Thread-safety: the built-in factory caches loggers; one instance per
 * process or worker.
 *
 * Side effects: none until a logger writes.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Contract\LoggerFactory;
 * use KaririCode\Logging\Core\Handler\NullHandler;
 * use KaririCode\Logging\Core\LoggerFactory as ConfiguredFactory;
 * use KaririCode\Logging\ValueObject\ChannelConfig;
 * use Psr\Log\LoggerInterface;
 *
 * function paymentsLogger(LoggerFactory $factory): LoggerInterface
 * {
 *     return $factory->create('payments');
 * }
 *
 * $factory = new ConfiguredFactory([new ChannelConfig('payments', handlers: [new NullHandler()])]);
 *
 * assert(paymentsLogger($factory) === paymentsLogger($factory));
 * ```
 *
 * References: ADR-001; PSR-3.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
interface LoggerFactory
{
    public function create(string $channel = 'default'): LoggerInterface;
}
