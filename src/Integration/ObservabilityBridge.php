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
use WeakReference;

// ── Integration: ObservabilityBridge ─────────────────────────────────
// Counts and times what a handler writes, for a metrics exporter.
// ─────────────────────────────────────────────────────────────────────

/**
 * Wraps a handler and measures it for an observability system: entries
 * received, written and lost (a false return or an exception, which it
 * passes on), entries per level, and the time of each write. An entry that
 * a BufferedHandler inside it holds counts as written, and moves to lost
 * when the buffer could not write it. snapshot() returns the figures as
 * HandlerMetrics for an exporter to publish under its own names; reset()
 * starts over, for exporters that want deltas: an entry held before it and
 * lost after it adds to the lost entries of the new period alone.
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

    /** How many times reset() ran: a loss moves a count only within the period of its entry. */
    private int $period = 0;

    /** Entries lost after they were counted as written and given without `$onLoss`. */
    private int $unreported = 0;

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
        $unreported = $this->unreported;
        $start = hrtime(true);

        try {
            $written = Delivery::to(handler: $this->inner, entry: $entry, onLoss: $this->counting($onLoss));

            // A loss that no report told of is told by the result, as BufferedHandler does.
            return $written && $this->unreported === $unreported;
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

    /**
     * The report given to the inner handler: it counts the loss, then passes
     * it on. A buffer keeps it with the entry, so it holds this bridge weakly:
     * a cycle would delay the destructor that writes the buffer.
     *
     * @param (Closure(DeliveryException, LogEntry): void)|null $onLoss
     *
     * @return Closure(DeliveryException, LogEntry): void
     */
    private function counting(?Closure $onLoss): Closure
    {
        $bridge = WeakReference::create($this);
        $period = $this->period;

        return static function (DeliveryException $failure, LogEntry $entry) use ($bridge, $period, $onLoss): void {
            $bridge->get()?->countLoss(period: $period, reported: $onLoss !== null);

            if ($onLoss !== null) {
                $onLoss($failure, $entry);
            }
        };
    }

    private function countLoss(int $period, bool $reported): void
    {
        ++$this->failed;

        if ($period === $this->period) {
            --$this->handled;
        }

        if (!$reported) {
            ++$this->unreported;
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
        ++$this->period;
        $this->total = 0;
        $this->handled = 0;
        $this->failed = 0;
        $this->lastMs = 0.0;
        $this->totalMs = 0.0;
        $this->levels = [];
    }
}
