<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Processor: HostProcessor ─────────────────────────────────────────
// Adds host name, process ID, PHP version and SAPI.
// ─────────────────────────────────────────────────────────────────────

/**
 * Adds to every entry's extra fields where it was written: host name,
 * process ID, PHP version and SAPI, read once when the processor is built,
 * so entries from several containers or workers can be told apart.
 *
 * Preconditions: none; an unknown host name is written as "unknown" and
 * an unknown process ID as 0.
 *
 * Thread-safety: immutable. A forked worker should build its own, or it
 * reports its parent's process ID.
 *
 * Side effects: reads the host name and process ID when built.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Processor\HostProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'Paid', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['order' => 42]);
 *
 * $extra = new HostProcessor()->process($entry)->extra;
 *
 * assert(in_array(gethostname(), $extra, true) && in_array(getmypid(), $extra, true));
 * ```
 *
 * References: ADR-001; OpenTelemetry semantic conventions (host.name, process.pid).
 *
 * @see https://opentelemetry.io/docs/specs/semconv/resource/host/
 *
 * @api
 */
final readonly class HostProcessor implements Processor
{
    private string $hostname;

    private int $pid;

    public function __construct()
    {
        $hostname = gethostname();
        $pid = getmypid();
        $this->hostname = $hostname === false || $hostname === '' ? 'unknown' : $hostname;
        $this->pid = $pid === false ? 0 : $pid;
    }

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        return $entry->withExtra([
            'hostname' => $this->hostname,
            'pid' => $this->pid,
            'php_version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
        ]);
    }
}
