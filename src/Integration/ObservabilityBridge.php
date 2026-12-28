<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use Closure;
use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Core\Handler\DeferredHandler;
use KaririCode\Logging\Core\Handler\Delivery;
use KaririCode\Logging\Exception\DeliveryException;
use KaririCode\Logging\ValueObject\HandlerMetrics;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Integration: ObservabilityBridge ─────────────────────────────────
// Counts and times what a handler writes, for a metrics exporter.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps a handler and measures it for an observability system: entries
 * received, written and lost (a false return or an exception, which it
 * passes on), entries per level, and the time of each write. snapshot()
 * returns the figures as HandlerMetrics for an exporter to publish under
 * its own names; reset() starts over, for exporters that want deltas.
 *
 * Preconditions: none.
 *
 * Thread-safety: counts entries; one instance per process or worker.
 *
 * Side effects: the inner handler's; reads the monotonic clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\ChannelLogger;
 * use KaririCode\Logging\Core\Handler\NullHandler;
 * use KaririCode\Logging\Integration\ObservabilityBridge;
 *
 * $metered = new ObservabilityBridge(new NullHandler());
 * $logger = new ChannelLogger(channel: 'app', handlers: [$metered]);
 * $logger->info('Paid');
 * $logger->error('Refund failed');
 *
 * assert($metered->snapshot()->entriesTotal === 2);
 * assert($metered->snapshot()->failureRate() === 0.0);
 * ```
 *
 * References: ADR-007; ARFA 1.3 P5 (observability).
 *
 * @see https://opentelemetry.io/docs/specs/otel/metrics/
 *
 * @api
 */
final class ObservabilityBridge implements DeferredHandler
{
    private int $total = 0;

    private int $handled = 0;

    private int $failed = 0;

    private float $lastMs = 0.0;

    private float $totalMs = 0.0;

    /** @var array<string, int> */
    private array $levels = [];

    public function __construct(
        private readonly Handler $inner,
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
        ++$this->total;
        $level = $entry->level->toPsr3String();
        $this->levels[$level] = ($this->levels[$level] ?? 0) + 1;
        $written = false;
        $start = hrtime(true);

        try {
            $written = Delivery::to(handler: $this->inner, entry: $entry, onLoss: $onLoss);

            return $written;
        } finally {
            $this->lastMs = (float) (hrtime(true) - $start) / 1e6;
            $this->totalMs += $this->lastMs;

            if ($written) {
                ++$this->handled;
            } else {
                ++$this->failed;
            }
        }
    }

    #[\Override]
    public function isHandling(LogEntry $entry): bool
    {
        return $this->inner->isHandling($entry);
    }

    #[\Override]
    public function close(): void
    {
        $this->inner->close();
    }

    public function snapshot(): HandlerMetrics
    {
        return new HandlerMetrics(
            entriesTotal: $this->total,
            entriesHandled: $this->handled,
            entriesFailed: $this->failed,
            lastWriteMs: $this->lastMs,
            totalWriteMs: $this->totalMs,
            levelCounts: $this->levels,
        );
    }

    public function reset(): void
    {
        $this->total = 0;
        $this->handled = 0;
        $this->failed = 0;
        $this->lastMs = 0.0;
        $this->totalMs = 0.0;
        $this->levels = [];
    }
}
