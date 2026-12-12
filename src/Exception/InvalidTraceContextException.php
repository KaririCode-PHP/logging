<?php

declare(strict_types=1);

namespace KaririCode\Logging\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidTraceContextException ──────────────────────────
// A trace or span ID that W3C Trace Context does not allow.
// ─────────────────────────────────────────────────────────────────────

/**
 * Rejects a trace context whose IDs are not those of W3C Trace Context: a
 * trace ID that is not 32 lowercase hexadecimal digits, a span or parent
 * span ID that is not 16, or an ID of zeros only, which the standard
 * reserves as invalid. The message names the rule, never the value, which
 * may come from a request header.
 *
 * Preconditions: built only through its named constructors.
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $trace = new TraceContext(traceId: $traceId, spanId: $spanId);
 *     } catch (InvalidTraceContextException) {
 *         $trace = TraceContext::generate();
 *     }
 *
 * References: W3C Trace Context §3.2.2.3 and §3.2.2.4; ADR-004; Spec
 * V4.3.3 §8.4 (Validation family).
 *
 * @see https://www.w3.org/TR/trace-context/#trace-id
 *
 * @api
 */
final class InvalidTraceContextException extends ValidationException implements LoggingException
{
    public static function traceId(): self
    {
        return new self(LogCode::InvalidTraceId, 'A trace ID must be 32 lowercase hexadecimal digits, not all zero (W3C Trace Context).');
    }

    /** $field is "span" or "parent span". */
    public static function spanId(string $field): self
    {
        return new self(LogCode::InvalidSpanId, "A {$field} ID must be 16 lowercase hexadecimal digits, not all zero (W3C Trace Context).");
    }
}
