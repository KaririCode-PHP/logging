<?php

declare(strict_types=1);

namespace KaririCode\Logging\Sampler;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Sampler;

/**
 * Always-sample strategy — 100% of entries are processed.
 *
 * Default sampler for all channels. Use when log volume is manageable
 * or when no entries should be dropped.
 *
 * @package KaririCode\Logging\Sampler
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class AlwaysSampler implements Sampler
{
    public function shouldSample(LogEntry $entry): bool
    {
        return true;
    }
}
