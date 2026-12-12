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
 *     final class RequestIdProcessor implements Processor
 *     {
 *         public function __construct(private readonly string $requestId) {}
 *         public function process(LogEntry $entry): LogEntry { return $entry->withExtra(['request_id' => $this->requestId]); }
 *     }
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
