<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use Closure;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Handler: Delivery ────────────────────────────────────────────────
// Hands an entry to a handler, with its loss report when it takes one.
// ─────────────────────────────────────────────────────────────────────

/**
 * Hands an entry to the next handler. One that may lose it later gets the
 * report of the loss too; any other handler, those of an application
 * included, gets handle(), whose result is final.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: the handler's.
 *
 * Example: `Delivery::to($handler, $entry, $onLoss)`
 *
 * References: ADR-002.
 *
 * @see https://github.com/KaririCode-PHP/logging/blob/main/docs/adr/ADR-002-logging-never-fails-the-caller.md
 *
 * @internal
 */
final readonly class Delivery
{
    /** @param (Closure(DeliveryException, LogEntry): void)|null $onLoss */
    public static function to(Handler $handler, LogEntry $entry, ?Closure $onLoss): bool
    {
        return $handler instanceof DeferredHandler ? $handler->handleDeferred($entry, $onLoss) : $handler->handle($entry);
    }
}
