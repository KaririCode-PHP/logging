<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

/**
 * Sampling strategy — controls which log entries are actually processed.
 *
 * Samplers sit between the processor pipeline and handlers. They decide
 * whether a given entry should proceed to handlers or be discarded.
 * This controls log volume in high-throughput systems.
 *
 * ## ARFA 1.3 P3: Adaptive Context Awareness
 *
 * The AdaptiveSampler implementation dynamically adjusts sampling rates
 * based on system throughput, error rates, and handler backpressure.
 *
 * ## Sampling Guarantees
 *
 * - ERROR and above: ALWAYS sampled (100%)
 * - Entries with 'exception' context key: ALWAYS sampled
 * - Other levels: configurable per-level rates
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface Sampler
{
    /**
     * Determines whether the given log entry should be processed.
     */
    public function shouldSample(LogEntry $entry): bool;
}
