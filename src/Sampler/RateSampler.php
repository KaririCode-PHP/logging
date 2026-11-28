<?php

declare(strict_types=1);

namespace KaririCode\Logging\Sampler;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Sampler;
use KaririCode\Logging\Enum\LogLevel;

/**
 * Rate-based sampler — percentage-based per-level sampling.
 *
 * Configures a sampling rate (0.0–1.0) per log level. Entries at ERROR
 * and above are always sampled (100%) regardless of configuration.
 *
 * ## Configuration Example
 *
 * ```php
 * $sampler = new RateSampler([
 *     LogLevel::Debug   => 0.01,  // 1% of debug entries
 *     LogLevel::Info    => 0.10,  // 10% of info entries
 *     LogLevel::Warning => 0.50,  // 50% of warnings
 * ]);
 * ```
 *
 * Levels not configured use the default rate (1.0 = 100%).
 *
 * @package KaririCode\Logging\Sampler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class RateSampler implements Sampler
{
    /** @var array<string, float> Level name → sampling rate */
    private readonly array $rates;

    /** @param array<LogLevel, float> $levelRates */
    public function __construct(
        array $levelRates = [],
        private readonly float $defaultRate = 1.0,
    ) {
        $rates = [];
        foreach ($levelRates as $level => $rate) {
            $rates[$level->toPsr3String()] = max(0.0, min(1.0, $rate));
        }
        $this->rates = $rates;
    }

    public function shouldSample(LogEntry $entry): bool
    {
        $level = $entry->getLevel();

        // Error and above are always sampled
        if ($level->isError()) {
            return true;
        }

        // Entries with exception context are always sampled
        $context = $entry->getContext();
        if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
            return true;
        }

        $rate = $this->rates[$level->toPsr3String()] ?? $this->defaultRate;

        if ($rate >= 1.0) {
            return true;
        }

        if ($rate <= 0.0) {
            return false;
        }

        return (mt_rand() / mt_getrandmax()) < $rate;
    }
}
