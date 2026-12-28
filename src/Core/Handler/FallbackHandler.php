<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use Closure;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\ValueObject\LogEntry;
use Throwable;

// ── Handler: FallbackHandler ─────────────────────────────────────────
// A second destination for the entries the first one loses.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes each entry to the primary handler and, when the primary does not
 * want it, reports it was not written, or throws, to the fallback: a
 * collector socket with a local file behind it. The entry is lost only
 * when both fail; an exception from the fallback reaches the channel
 * logger, which reports it.
 *
 * Preconditions: the primary holds no BufferedHandler. A buffer accepts
 * entries that it may lose later, when the fallback can no longer take
 * them: `onFailure` hears of them, but the fallback does not write them.
 * Put the buffer around this handler instead.
 *
 * Thread-safety: immutable; both handlers keep their own state.
 *
 * Side effects: the handlers'.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\FallbackHandler;
 * use KaririCode\Logging\Core\Handler\StreamHandler;
 * use KaririCode\Logging\Core\Sink\StreamSink;
 *
 * $file = tempnam(sys_get_temp_dir(), 'log');
 * $unreachable = new StreamSink('/proc/nowhere/app.log', directoryPermissions: null);
 * $handler = new FallbackHandler(
 *     primary: new StreamHandler($unreachable),
 *     fallback: new StreamHandler(new StreamSink($file)),
 * );
 * new ChannelLogger('app', [$handler])->warning('Collector is down');
 *
 * assert(str_contains((string) file_get_contents($file), 'Collector is down'));
 * unlink($file);
 * ```
 *
 * References: ADR-002.
 *
 * @see https://learn.microsoft.com/en-us/azure/architecture/patterns/retry
 *
 * @api
 */
final readonly class FallbackHandler implements DeferredHandler
{
    public function __construct(
        private Handler $primary,
        private Handler $fallback,
    ) {}

    #[\Override]
    public function handle(LogEntry $entry): bool
    {
        return $this->handleDeferred($entry, null);
    }

    /**
     * @param (Closure(DeliveryException, LogEntry): void)|null $onLoss
     *
     * @internal the channel logger hands `$onLoss` over; an application calls handle()
     */
    #[\Override]
    public function handleDeferred(LogEntry $entry, ?Closure $onLoss): bool
    {
        try {
            if ($this->primary->isHandling($entry) && Delivery::to(handler: $this->primary, entry: $entry, onLoss: $onLoss)) {
                return true;
            }
        } catch (Throwable) {
            // The fallback exists for this case.
        }

        return $this->fallback->isHandling($entry) && Delivery::to(handler: $this->fallback, entry: $entry, onLoss: $onLoss);
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return $this->primary->isHandling($entry) || $this->fallback->isHandling($entry);
    }

    #[\Override]
    public function close(): void
    {
        $this->primary->close();
        $this->fallback->close();
    }
}
