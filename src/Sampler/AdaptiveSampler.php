<?php

declare(strict_types=1);

namespace KaririCode\Logging\Sampler;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Sampler;

/**
 * Adaptive sampler — dynamically adjusts rates based on throughput (ARFA 1.3 P3).
 *
 * Monitors entries-per-second and reduces sampling when throughput exceeds
 * the configured threshold, preventing handler backpressure and buffer
 * overflow in high-traffic scenarios.
 *
 * ## Algorithm
 *
 * ```
 * effective_rate = min(1.0, target_eps / current_eps)
 * ```
 *
 * Where:
 * - target_eps: desired entries per second (configurable)
 * - current_eps: measured entries per second in the current window
 *
 * When current_eps < target_eps, rate is 1.0 (100%).
 * When current_eps > target_eps, rate drops proportionally.
 *
 * ## Guarantees
 *
 * - ERROR and above: ALWAYS sampled regardless of throughput
 * - Exception-carrying entries: ALWAYS sampled
 * - Window resets every N seconds (default: 10)
 *
 * ## Usage
 *
 * ```php
 * $sampler = new AdaptiveSampler(
 *     targetEntriesPerSecond: 1000,  // aim for 1k entries/sec
 *     windowSeconds: 10,             // measure over 10-second windows
 * );
 * ```
 *
 * @package KaririCode\Logging\Sampler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class AdaptiveSampler implements Sampler
{
    private int $windowEntryCount = 0;
    private float $windowStartTime;
    private float $currentRate = 1.0;

    public function __construct(
        private readonly int $targetEntriesPerSecond = 1_000,
        private readonly int $windowSeconds = 10,
        private readonly float $minimumRate = 0.01,
    ) {
        $this->windowStartTime = hrtime(true) / 1e9;
    }

    public function shouldSample(LogEntry $entry): bool
    {
        // Error and above bypass adaptive sampling
        if ($entry->getLevel()->isError()) {
            $this->recordEntry();

            return true;
        }

        // Exception context entries bypass adaptive sampling
        $context = $entry->getContext();
        if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
            $this->recordEntry();

            return true;
        }

        $this->maybeResetWindow();
        $this->recordEntry();

        if ($this->currentRate >= 1.0) {
            return true;
        }

        if ($this->currentRate <= 0.0) {
            return false;
        }

        return (mt_rand() / mt_getrandmax()) < $this->currentRate;
    }

    // ── Window Management ─────────────────────────────────────────────

    private function recordEntry(): void
    {
        ++$this->windowEntryCount;
    }

    private function maybeResetWindow(): void
    {
        $now = hrtime(true) / 1e9;
        $elapsed = $now - $this->windowStartTime;

        if ($elapsed < $this->windowSeconds) {
            // Recalculate rate based on current window
            $currentEps = $elapsed > 0 ? $this->windowEntryCount / $elapsed : 0;
            $this->currentRate = $currentEps > 0
                ? min(1.0, max($this->minimumRate, $this->targetEntriesPerSecond / $currentEps))
                : 1.0;

            return;
        }

        // Window expired — reset
        $this->windowEntryCount = 0;
        $this->windowStartTime = $now;
        $this->currentRate = 1.0;
    }

    // ── Observability ─────────────────────────────────────────────────

    public function getCurrentRate(): float
    {
        return $this->currentRate;
    }

    public function getWindowEntryCount(): int
    {
        return $this->windowEntryCount;
    }
}
