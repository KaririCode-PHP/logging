<?php

declare(strict_types=1);

namespace KaririCode\Logging\Integration;

use KaririCode\Logging\Contract\Handler;
use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Enum\LogLevel;

/**
 * Self-observability decorator for handlers (ARFA 1.3 P5).
 *
 * Wraps a handler to collect operational metrics about the logging
 * subsystem itself: entry counts, failure rates, write latency, and
 * level distribution. These metrics can be scraped by monitoring
 * systems (Prometheus, Grafana) to detect logging pipeline health.
 *
 * ## Collected Metrics
 *
 * | Metric              | Type    | Description                        |
 * |---------------------|---------|------------------------------------|
 * | entries_total       | counter | Total entries dispatched            |
 * | entries_handled     | counter | Successfully handled entries        |
 * | entries_failed      | counter | Failed handler writes               |
 * | write_time_ms       | gauge   | Last write duration in milliseconds |
 * | write_time_total_ms | counter | Cumulative write time               |
 * | level_counts        | map     | Per-level entry distribution        |
 *
 * ## Usage
 *
 * ```php
 * $observable = new ObservabilityBridge($streamHandler);
 *
 * // After logging...
 * $snapshot = $observable->snapshot();
 * // ['entries_total' => 1500, 'entries_handled' => 1498, 'entries_failed' => 2, ...]
 * ```
 *
 * @package KaririCode\Logging\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ObservabilityBridge implements Handler
{
    private int $entriesTotal = 0;
    private int $entriesHandled = 0;
    private int $entriesFailed = 0;
    private float $writeTimeTotalMs = 0.0;
    private float $lastWriteTimeMs = 0.0;

    /** @var array<string, int> */
    private array $levelCounts = [];

    public function __construct(
        private readonly Handler $inner,
    ) {
    }

    public function handle(LogEntry $entry): bool
    {
        ++$this->entriesTotal;
        $levelKey = $entry->getLevel()->toPsr3String();
        $this->levelCounts[$levelKey] = ($this->levelCounts[$levelKey] ?? 0) + 1;

        $startTime = hrtime(true);
        $result = $this->inner->handle($entry);
        $elapsedNs = hrtime(true) - $startTime;

        $this->lastWriteTimeMs = $elapsedNs / 1_000_000;
        $this->writeTimeTotalMs += $this->lastWriteTimeMs;

        if ($result) {
            ++$this->entriesHandled;
        } else {
            ++$this->entriesFailed;
        }

        return $result;
    }

    public function isHandling(LogEntry $entry): bool
    {
        return $this->inner->isHandling($entry);
    }

    public function close(): void
    {
        $this->inner->close();
    }

    // ── Metrics Access ────────────────────────────────────────────────

    /**
     * Returns a point-in-time snapshot of all collected metrics.
     *
     * @return array{
     *     entries_total: int,
     *     entries_handled: int,
     *     entries_failed: int,
     *     failure_rate: float,
     *     write_time_last_ms: float,
     *     write_time_total_ms: float,
     *     write_time_avg_ms: float,
     *     level_counts: array<string, int>,
     * }
     */
    public function snapshot(): array
    {
        return [
            'entries_total' => $this->entriesTotal,
            'entries_handled' => $this->entriesHandled,
            'entries_failed' => $this->entriesFailed,
            'failure_rate' => $this->entriesTotal > 0
                ? $this->entriesFailed / $this->entriesTotal
                : 0.0,
            'write_time_last_ms' => $this->lastWriteTimeMs,
            'write_time_total_ms' => $this->writeTimeTotalMs,
            'write_time_avg_ms' => $this->entriesTotal > 0
                ? $this->writeTimeTotalMs / $this->entriesTotal
                : 0.0,
            'level_counts' => $this->levelCounts,
        ];
    }

    /**
     * Resets all counters to zero.
     */
    public function reset(): void
    {
        $this->entriesTotal = 0;
        $this->entriesHandled = 0;
        $this->entriesFailed = 0;
        $this->writeTimeTotalMs = 0.0;
        $this->lastWriteTimeMs = 0.0;
        $this->levelCounts = [];
    }
}
