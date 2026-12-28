<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Processor: MemoryProcessor ───────────────────────────────────────
// Adds the current and peak memory of the process.
// ─────────────────────────────────────────────────────────────────────

/**
 * Adds the memory the process uses now and at its peak: in bytes under
 * `memory_usage_bytes` and `memory_peak_bytes`, or, with
 * `formatAsReadable`, as text such as "12.5 MB" under `memory_usage` and
 * `memory_peak`. `realUsage` counts the memory taken from the system
 * rather than the memory PHP's allocator has handed out.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads the process's memory counters.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Processor\MemoryProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'Paid', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['order' => 42]);
 *
 * $entry = new MemoryProcessor(formatAsReadable: true)->process($entry);
 *
 * assert(str_ends_with($entry->extra['memory_peak'], 'MB'));
 * assert(MemoryProcessor::readable(1536) === '1.5 KB');
 * ```
 *
 * References: ADR-001; PHP manual, memory_get_usage().
 *
 * @see https://www.php.net/manual/en/function.memory-get-usage.php
 *
 * @api
 */
final readonly class MemoryProcessor implements Processor
{
    private const array LARGER_UNITS = ['KB', 'MB', 'GB', 'TB'];

    public function __construct(
        private bool $realUsage = true,
        private bool $formatAsReadable = false,
    ) {}

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $current = memory_get_usage($this->realUsage);
        $peak = memory_get_peak_usage($this->realUsage);

        if ($this->formatAsReadable) {
            return $entry->withExtra(['memory_usage' => self::readable($current), 'memory_peak' => self::readable($peak)]);
        }

        return $entry->withExtra(['memory_usage_bytes' => $current, 'memory_peak_bytes' => $peak]);
    }

    /** A size as MemoryProcessor writes it: "512 B", "1.5 KB", "12.25 MB". */
    public static function readable(int $bytes): string
    {
        $value = (float) $bytes;
        $unit = 'B';

        foreach (self::LARGER_UNITS as $larger) {
            if ($value < 1024.0) {
                break;
            }

            $value /= 1024.0;
            $unit = $larger;
        }

        return (string) round($value, 2) . ' ' . $unit;
    }
}
