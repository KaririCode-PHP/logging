<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use KaririCode\Logging\ValueObject\LogEntry;

// ── Contract: Sampler ────────────────────────────────────────────────
// Decides which entries of a busy channel reach the handlers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a busy channel keep a share of its routine entries: a fixed rate
 * per level, or a rate that follows the volume. The built-in samplers keep
 * every error and every entry with an exception.
 *
 * Preconditions: shouldSample() runs after the processors; it may throw,
 * and the channel logger then keeps the entry (ADR-002).
 *
 * Thread-safety: implementations may count entries; one instance per
 * process or worker.
 *
 * Side effects: implementation-defined; the built-in samplers have none.
 *
 * Example:
 *
 *     $logger = new ChannelLogger(channel: 'http', handlers: [$handler], sampler: new RateSampler(['debug' => 0.1]));
 *
 * References: ADR-001.
 *
 * @see https://opentelemetry.io/docs/concepts/sampling/
 *
 * @api
 */
interface Sampler
{
    public function shouldSample(LogEntry $entry): bool;
}
