<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sampler;

use Closure;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Exception\ConfigurationException;
use KaririCode\Logging\ValueObject\LogEntry;
use Throwable;

// ── Sampler: AdaptiveSampler ─────────────────────────────────────────
// Lowers the share of routine entries when the volume rises.
// ─────────────────────────────────────────────────────────────────────

/**
 * Keeps the volume of routine entries near `targetPerSecond`: at the end
 * of each window of `windowSeconds` it compares the entries the window saw
 * with the target and sets the share kept in the next window — all of
 * them below the target, `target / observed` above it, never less than
 * `minimumRate`. Within a window it keeps the first of every N routine
 * entries (N = 1 / rate), so the choice is even and needs no randomness.
 * Errors and above, and entries with a Throwable under `exception`, are
 * always kept and counted; ExceptionProcessor replaces that Throwable
 * before the sampler runs.
 *
 * Preconditions: `targetPerSecond` and `windowSeconds` are at least 1;
 * `minimumRate` is above 0.0 and at most 1.0; `clock`, when given,
 * returns monotonic seconds. ConfigurationException otherwise.
 *
 * Thread-safety: counts entries; one instance per process or worker.
 *
 * Side effects: reads the monotonic clock.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Sampler\AdaptiveSampler;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $now = 0.0;
 * $sampler = new AdaptiveSampler(targetPerSecond: 1, windowSeconds: 10,
 *     clock: function () use (&$now): float { return $now; });
 * $entry = LogEntry::now(LogLevel::Info, 'Request served', 'http');
 * for ($i = 0; $i < 100; ++$i) {
 *     $sampler->shouldSample($entry);   // 10 a second, ten times the target
 * }
 * $now = 10.0;
 * $sampler->shouldSample($entry);
 *
 * assert(abs($sampler->currentRate() - 0.1) < 0.001);
 * ```
 *
 * References: ADR-001.
 *
 * @see https://opentelemetry.io/docs/concepts/sampling/
 *
 * @api
 */
final class AdaptiveSampler implements Sampler
{
    private float $windowStart;

    private int $windowCount = 0;

    private int $routineSeen = 0;

    private float $rate = 1.0;

    /** @param (Closure(): float)|null $clock monotonic seconds; hrtime() when null */
    public function __construct(
        private readonly int $targetPerSecond = 1_000,
        private readonly int $windowSeconds = 10,
        private readonly float $minimumRate = 0.01,
        private readonly ?Closure $clock = null,
    ) {
        if ($targetPerSecond < 1 || $windowSeconds < 1 || !($minimumRate > 0.0 && $minimumRate <= 1.0)) {
            throw ConfigurationException::adaptiveSamplerOutOfRange();
        }

        $this->windowStart = $this->now();
    }

    #[\Override]
    public function shouldSample(LogEntry $entry): bool
    {
        $this->advance();
        ++$this->windowCount;

        if ($this->rate >= 1.0 || $entry->level->isError() || ($entry->context['exception'] ?? null) instanceof Throwable) {
            return true;
        }

        $stride = (int) round(1.0 / $this->rate);

        return $this->routineSeen++ % $stride === 0;
    }

    /** The share of routine entries kept in the current window. */
    public function currentRate(): float
    {
        return $this->rate;
    }

    private function advance(): void
    {
        $now = $this->now();
        $elapsed = $now - $this->windowStart;

        if ($elapsed < $this->windowSeconds) {
            return;
        }

        $observed = (float) $this->windowCount / $elapsed;
        $this->rate = $observed <= $this->targetPerSecond ? 1.0 : max($this->minimumRate, (float) $this->targetPerSecond / $observed);
        $this->windowStart = $now;
        $this->windowCount = 0;
        $this->routineSeen = 0;
    }

    private function now(): float
    {
        return $this->clock === null ? (float) hrtime(true) / 1e9 : ($this->clock)();
    }
}
