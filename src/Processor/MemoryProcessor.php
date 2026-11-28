<?php

declare(strict_types=1);

namespace KaririCode\Logging\Processor;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Processor;

/**
 * Enriches log entries with current and peak memory usage.
 *
 * Adds memory_usage_bytes and memory_peak_bytes to the entry's extra
 * data. Useful for detecting memory leaks and profiling request lifecycles.
 *
 * @package KaririCode\Logging\Processor
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class MemoryProcessor implements Processor
{
    public function __construct(
        private readonly bool $realUsage = true,
        private readonly bool $formatAsReadable = false,
    ) {
    }

    public function process(LogEntry $entry): LogEntry
    {
        $current = memory_get_usage($this->realUsage);
        $peak = memory_get_peak_usage($this->realUsage);

        if ($this->formatAsReadable) {
            return $entry->withExtra([
                'memory_usage' => $this->formatBytes($current),
                'memory_peak' => $this->formatBytes($peak),
            ]);
        }

        return $entry->withExtra([
            'memory_usage_bytes' => $current,
            'memory_peak_bytes' => $peak,
        ]);
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $value = (float) $bytes;
        $unit = 0;

        while ($value >= 1024 && $unit < 3) {
            $value /= 1024;
            ++$unit;
        }

        return round($value, 2) . ' ' . $units[$unit];
    }
}
