<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

/**
 * Distributed trace context for log correlation.
 *
 * Carries OpenTelemetry-compatible identifiers that link log entries to
 * distributed traces across service boundaries. Injected into LogEntry
 * by TraceContextProcessor.
 *
 * ## W3C Trace Context
 *
 * - trace_id: 32-char lowercase hex (128-bit) — identifies the whole trace
 * - span_id: 16-char lowercase hex (64-bit) — identifies the current operation
 * - parent_span_id: 16-char lowercase hex — identifies the caller (nullable)
 *
 * ## Correlation in Log Aggregation
 *
 * ```
 * Query: trace_id = "4bf92f3577b34da6a3ce929d0e0e4736"
 * Result: All log entries across all services for this request
 * ```
 *
 * ## References
 *
 * - W3C Trace Context (https://www.w3.org/TR/trace-context/)
 * - OpenTelemetry Trace API
 *
 * @package KaririCode\Logging\ValueObject
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final readonly class TraceContext
{
    public function __construct(
        public string $traceId,
        public string $spanId,
        public ?string $parentSpanId = null,
    ) {
    }

    /**
     * Generates a new trace context with random identifiers.
     *
     * Useful when no external trace provider is available.
     * Uses random_bytes() for cryptographic randomness.
     */
    public static function generate(): self
    {
        return new self(
            traceId: bin2hex(random_bytes(16)),
            spanId: bin2hex(random_bytes(8)),
        );
    }

    /** @return array{trace_id: string, span_id: string, parent_span_id: ?string} */
    public function toArray(): array
    {
        return [
            'trace_id' => $this->traceId,
            'span_id' => $this->spanId,
            'parent_span_id' => $this->parentSpanId,
        ];
    }
}
