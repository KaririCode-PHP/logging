<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

// ── Value: HandlerMetrics ────────────────────────────────────────────
// Counters and write times that ObservabilityBridge took.
// ─────────────────────────────────────────────────────────────────────

/**
 * A snapshot of what ObservabilityBridge measured around a handler: how
 * many entries it received, how many the handler wrote and how many it
 * did not (a false return or an exception), the duration of the last
 * write and of all writes, and the entries per PSR-3 level. A metrics
 * exporter reads it and publishes it under its own names.
 *
 * Preconditions: built by ObservabilityBridge::snapshot().
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\ValueObject\HandlerMetrics;
 *
 * $metrics = new HandlerMetrics(
 *     entriesTotal: 4,
 *     entriesHandled: 3,
 *     entriesFailed: 1,
 *     lastWriteMs: 0.4,
 *     totalWriteMs: 2.0,
 *     levelCounts: ['info' => 4],
 * );
 *
 * assert($metrics->failureRate() === 0.25 && $metrics->averageWriteMs() === 0.5);
 * ```
 *
 * References: ADR-007; ARFA 1.3 P2 (immutable values), P5 (observability).
 *
 * @see https://opentelemetry.io/docs/specs/otel/metrics/
 *
 * @api
 */
final readonly class HandlerMetrics
{
    /** @param array<string, int> $levelCounts entries per PSR-3 level name */
    public function __construct(
        public int $entriesTotal,
        public int $entriesHandled,
        public int $entriesFailed,
        public float $lastWriteMs,
        public float $totalWriteMs,
        public array $levelCounts,
    ) {}

    /** Failed entries over received entries; 0.0 before the first entry. */
    public function failureRate(): float
    {
        return $this->entriesTotal === 0 ? 0.0 : $this->entriesFailed / $this->entriesTotal;
    }

    /** Mean duration of a write in milliseconds; 0.0 before the first entry. */
    public function averageWriteMs(): float
    {
        return $this->entriesTotal === 0 ? 0.0 : $this->totalWriteMs / (float) $this->entriesTotal;
    }
}
