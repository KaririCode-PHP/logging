<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sampler;

use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Sampler: AlwaysSampler ───────────────────────────────────────────
// Keeps every entry: the default of a channel.
// ─────────────────────────────────────────────────────────────────────

/**
 * Keeps every entry; a channel logger uses it when no sampler is given,
 * so sampling is something a channel opts into.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $logger = new ChannelLogger(channel: 'audit', handlers: [$handler], sampler: new AlwaysSampler());
 *
 * References: ADR-001.
 *
 * @see https://opentelemetry.io/docs/concepts/sampling/
 *
 * @api
 */
final readonly class AlwaysSampler implements Sampler
{
    #[\Override]
    public function shouldSample(LogEntry $entry): bool
    {
        return true;
    }
}
