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
 * ```php
 * use KaririCode\Logging\Core\Handler\NullHandler;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $handler = new NullHandler();
 *
 * assert($handler->handle(LogEntry::now(LogLevel::Debug, 'Ignored', 'debug')));
 * ```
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
