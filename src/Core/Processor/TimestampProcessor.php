<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Processor: TimestampProcessor ────────────────────────────────────
// Adds the entry's time as Unix milliseconds.
// ─────────────────────────────────────────────────────────────────────

/**
 * Adds the entry's own time as an integer of Unix milliseconds under
 * `timestamp_unix_ms`, the form most collectors index and sort by, next
 * to the RFC 3339 time the formatters already write. It reads the entry,
 * not the clock, so both fields name the same instant.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Processor\TimestampProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'Paid', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['order' => 42]);
 *
 * $entry = new TimestampProcessor()->process($entry);
 *
 * assert($entry->extra['timestamp_unix_ms'] === 1795871655123);
 * ```
 *
 * References: ADR-001.
 *
 * @see https://www.php.net/manual/en/datetime.format.php
 *
 * @api
 */
final readonly class TimestampProcessor implements Processor
{
    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        // "U" is seconds and "v" milliseconds: their digits together are the milliseconds.
        return $entry->withExtra(['timestamp_unix_ms' => (int) $entry->timestamp->format('Uv')]);
    }
}
