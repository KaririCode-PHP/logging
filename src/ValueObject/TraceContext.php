<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

use KaririCode\Logging\Exception\InvalidTraceContextException;

// ── Value: TraceContext ──────────────────────────────────────────────
// W3C trace and span IDs that tie log entries to a distributed trace.
// ─────────────────────────────────────────────────────────────────────

/**
 * Ties a log entry to a distributed trace with the IDs of W3C Trace
 * Context: a 32-digit trace ID shared by every service a request crosses,
 * the 16-digit ID of the span that logged, and the ID of its parent span.
 * fromTraceparent() starts a span under an incoming `traceparent` header;
 * generate() starts a new trace.
 *
 * Preconditions: IDs are lowercase hexadecimal of 32 (trace) and 16 (span,
 * parent span) digits and not all zero; the constructor throws
 * InvalidTraceContextException otherwise. fromTraceparent() returns null
 * for a header it cannot use instead of throwing, since headers come from
 * clients.
 *
 * Thread-safety: immutable.
 *
 * Side effects: generate() and fromTraceparent() read the system CSPRNG.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\ValueObject\TraceContext;
 *
 * $header = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';
 *
 * $trace = TraceContext::fromTraceparent($header) ?? TraceContext::generate();
 *
 * assert($trace->traceId === '4bf92f3577b34da6a3ce929d0e0e4736');
 * assert($trace->parentSpanId === '00f067aa0ba902b7' && $trace->spanId !== $trace->parentSpanId);
 * ```
 *
 * References: W3C Trace Context §3.2; ADR-001.
 *
 * @see https://www.w3.org/TR/trace-context/#traceparent-header
 *
 * @api
 */
final readonly class TraceContext
{
    private const string TRACE_ID = '/\A(?!0{32}\z)[0-9a-f]{32}\z/';

    private const string SPAN_ID = '/\A(?!0{16}\z)[0-9a-f]{16}\z/';

    /** version-traceid-parentid-flags; later versions may append fields (§3.2.4). */
    private const string TRACEPARENT = '/\A([0-9a-f]{2})-([0-9a-f]{32})-([0-9a-f]{16})-[0-9a-f]{2}(-.*)?\z/s';

    public function __construct(
        public string $traceId,
        public string $spanId,
        public ?string $parentSpanId = null,
    ) {
        if (preg_match(self::TRACE_ID, $traceId) !== 1) {
            throw InvalidTraceContextException::traceId();
        }

        if (preg_match(self::SPAN_ID, $spanId) !== 1) {
            throw InvalidTraceContextException::spanIdInvalid();
        }

        if ($parentSpanId !== null && preg_match(self::SPAN_ID, $parentSpanId) !== 1) {
            throw InvalidTraceContextException::parentSpanIdInvalid();
        }
    }

    /** A new trace with a new span. */
    public static function generate(): self
    {
        return new self(traceId: self::randomId(16), spanId: self::randomId(8));
    }

    /**
     * A new span in the trace of a `traceparent` header, with the header's
     * span as its parent; null when the header is absent or malformed, has
     * version ff, or carries an all-zero ID.
     */
    public static function fromTraceparent(string $header): ?self
    {
        if (preg_match(pattern: self::TRACEPARENT, subject: trim($header), matches: $field) !== 1) {
            return null;
        }

        $valid = $field[1] !== 'ff'
            && ($field[1] !== '00' || ($field[4] ?? '') === '')
            && preg_match(self::TRACE_ID, $field[2]) === 1
            && preg_match(self::SPAN_ID, $field[3]) === 1;

        return $valid ? new self(traceId: $field[2], spanId: self::randomId(8), parentSpanId: $field[3]) : null;
    }

    /** @param int<1, max> $bytes */
    private static function randomId(int $bytes): string
    {
        // A zero ID is invalid (§3.2.2.3); 2^-64 at worst, so retrying costs nothing.
        do {
            $id = bin2hex(random_bytes($bytes));
        } while (trim($id, '0') === '');

        return $id;
    }
}
