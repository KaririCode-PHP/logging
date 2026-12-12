<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Stringable;

// ── Core: NullLogger ─────────────────────────────────────────────────
// A PSR-3 logger that discards everything.
// ─────────────────────────────────────────────────────────────────────

/**
 * Discards every call, so code that takes a logger runs without one:
 * LoggerFactory returns it for a channel with no configuration, and tests
 * pass it where logging does not matter.
 *
 * Preconditions: none; it does not look at the level.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $service = new PaymentService(logger: new NullLogger());
 *
 * References: PSR-3; ADR-001.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class NullLogger implements LoggerInterface
{
    use LoggerTrait;

    /** @param array<mixed> $context */
    #[\Override]
    public function log(mixed $level, string|Stringable $message, array $context = []): void {}
}
