<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

/**
 * Log entry formatter — converts LogEntry to a serialized string.
 *
 * Formatters are stateless transformers: LogEntry → string. Each handler
 * owns one formatter. The formatter controls the wire format (JSON, line,
 * logfmt) while the handler controls the destination.
 *
 * ## Format Responsibility
 *
 * | Formatter       | Output Format              | Use Case              |
 * |-----------------|----------------------------|-----------------------|
 * | JsonFormatter   | `{"level":"info",...}\n`   | Production, ELK/Loki  |
 * | LineFormatter   | `[2026-02-28 12:00] INFO`  | Development, humans   |
 * | LogfmtFormatter | `level=info msg=...`       | 12-factor, Heroku     |
 *
 * @package KaririCode\Logging\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
interface Formatter
{
    /**
     * Formats a log entry into a string representation.
     *
     * The returned string MUST include a trailing newline unless the
     * formatter explicitly documents otherwise.
     */
    public function format(LogEntry $entry): string;

    /**
     * Formats a batch of log entries.
     *
     * Default behavior: concatenate individual format() calls.
     * Batch-aware formatters (e.g., JSON array) MAY override.
     *
     * @param list<LogEntry> $entries
     */
    public function formatBatch(array $entries): string;
}
