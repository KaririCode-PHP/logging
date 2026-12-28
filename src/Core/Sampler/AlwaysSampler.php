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
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\NullHandler;
 * use KaririCode\Logging\Core\Sampler\AlwaysSampler;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $logger = new ChannelLogger('audit', [new NullHandler()], sampler: new AlwaysSampler());
 * $logger->info('Role changed');
 *
 * assert(new AlwaysSampler()->shouldSample(LogEntry::now(LogLevel::Debug, 'Trace', 'audit')));
 * ```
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
