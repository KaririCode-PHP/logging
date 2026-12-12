<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use KaririCode\Logging\ValueObject\LogEntry;

// ── Contract: Formatter ──────────────────────────────────────────────
// Turns an entry into the text a sink writes.
// ─────────────────────────────────────────────────────────────────────

/**
 * Turns an entry into one record of text, newline included: JSON, a
 * human-readable line, logfmt. A formatter writes every field so that no
 * value can end the record or start a forged one (ADR-005).
 *
 * Preconditions: format() never throws for an entry the package built;
 * values it cannot encode are replaced by a marker.
 *
 * Thread-safety: implementations are stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $line = (new LogfmtFormatter())->format($entry); // ts=… level=info channel=app msg="Paid" order=42\n
 *
 * References: ADR-005; CWE-117.
 *
 * @see https://cwe.mitre.org/data/definitions/117.html
 *
 * @api
 */
interface Formatter
{
    /** One record, ending in "\n". */
    public function format(LogEntry $entry): string;

    /** @param list<LogEntry> $entries the records one after another */
    public function formatBatch(array $entries): string;
}
