<?php

declare(strict_types=1);

namespace KaririCode\Logging\Contract;

use KaririCode\Logging\ValueObject\LogEntry;

// ── Contract: Processor ──────────────────────────────────────────────
// Enriches or rewrites an entry before sampling and handlers.
// ─────────────────────────────────────────────────────────────────────

/**
 * Returns an entry changed for every handler of a channel: extra fields
 * (host, memory, a timestamp), a trace context, a structured exception,
 * redacted context. Processors run in the order the channel lists them,
 * before the sampler.
 *
 * Preconditions: process() returns a LogEntry; it may throw, and the
 * channel logger then goes on with the entry it had (ADR-002).
 *
 * Thread-safety: implementations are stateless or read process-wide data.
 *
 * Side effects: implementation-defined; the built-in processors have none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Contract\Processor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $requestId = new class implements Processor {
 *     public function process(LogEntry $entry): LogEntry
 *     {
 *         return $entry->withExtra(['request_id' => 'req-7f3a']);
 *     }
 * };
 * $entry = new LogEntry(LogLevel::Info, 'Paid', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['order' => 42]);
 *
 * assert($requestId->process($entry)->extra === ['request_id' => 'req-7f3a']);
 * ```
 *
 * References: ADR-001, ADR-002.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
interface Processor
{
    public function process(LogEntry $entry): LogEntry;
}
