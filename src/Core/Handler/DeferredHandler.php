<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use Closure;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Handler: DeferredHandler ─────────────────────────────────────────
// Tells who logged an entry when it is lost after the call returned.
// ─────────────────────────────────────────────────────────────────────

/**
 * A handler that may hold an entry and lose it later, or that wraps one
 * that may. The false of handle() can only speak of the entry of that
 * call; `onLoss` travels with the entry and speaks for it when a later
 * call, close() or the destructor fails to write it (ADR-002).
 *
 * Preconditions: `onLoss` does not throw. An entry is reported once: by
 * the false of the call that brought it, or by `onLoss`, not by both.
 *
 * Thread-safety: implementation-defined, as Handler says.
 *
 * Side effects: implementation-defined, as Handler says.
 *
 * Example: `$buffer->handleDeferred($entry, $tellTheChannelLogger)`
 *
 * References: ADR-002.
 *
 * @see https://github.com/KaririCode-PHP/logging/blob/main/docs/adr/ADR-002-logging-never-fails-the-caller.md
 *
 * @internal
 */
interface DeferredHandler extends Handler
{
    /**
     * True when the entry was written or is held.
     *
     * @param (Closure(DeliveryException, LogEntry): void)|null $onLoss null as handle() calls it
     */
    public function handleDeferred(LogEntry $entry, ?Closure $onLoss): bool;
}
