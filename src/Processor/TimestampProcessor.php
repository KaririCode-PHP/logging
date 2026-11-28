<?php

declare(strict_types=1);

namespace KaririCode\Logging\Processor;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Processor;

/**
 * Enriches log entries with a high-resolution UTC timestamp.
 *
 * Replaces the entry's timestamp with a microsecond-precision
 * \DateTimeImmutable in UTC. Useful when entries are created without
 * explicit timestamps or when clock normalization is required.
 *
 * @package KaririCode\Logging\Processor
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class TimestampProcessor implements Processor
{
    public function __construct(
        private readonly \DateTimeZone $timezone = new \DateTimeZone('UTC'),
    ) {
    }

    public function process(LogEntry $entry): LogEntry
    {
        $now = new \DateTimeImmutable('now', $this->timezone);

        return $entry->withExtra([
            'timestamp_unix_ms' => (int) ($now->format('U.u') * 1_000),
        ]);
    }
}
