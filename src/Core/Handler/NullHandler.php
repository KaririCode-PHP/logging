<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Handler: NullHandler ─────────────────────────────────────────────
// Accepts every entry and writes none.
// ─────────────────────────────────────────────────────────────────────

/**
 * Accepts every entry and writes nothing, reporting success: a channel
 * that must exist but stay silent, or the fallback of a FallbackHandler
 * when losing an entry quietly is acceptable.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $registry->register('debug', new ChannelLogger(channel: 'debug', handlers: [new NullHandler()]));
 *
 * References: ADR-001.
 *
 * @see https://en.wikipedia.org/wiki/Null_object_pattern
 *
 * @api
 */
final readonly class NullHandler implements Handler
{
    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        return true;
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return true;
    }

    #[\Override]
    public function close(): void {}
}
