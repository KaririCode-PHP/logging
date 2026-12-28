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
 *     $logger = $factory->create('payments');
 *     $logger->info('Charged', ['order' => 42]);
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
