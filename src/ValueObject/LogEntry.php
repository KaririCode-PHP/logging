<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

use KaririCode\Logging\Contract\LogEntry as LogEntryContract;
use KaririCode\Logging\Enum\LogLevel;

/**
 * Immutable structured log record.
 *
 * Central data structure for the entire logging pipeline. Once created,
 * a LogEntry cannot be modified — enrichment methods (withContext,
 * withTrace, withExtra) return new instances, preserving the original
 * (ARFA 1.3 P1: Immutable State Transformation).
 *
 * ## Creation
 *
 * ```php
 * $entry = new LogEntry(
 *     level: LogLevel::Info,
 *     message: 'Request completed',
 *     channel: 'http',
 *     context: ['method' => 'POST', 'status' => 201],
 * );
 * ```
 *
 * ## Pipeline Enrichment
 *
 * ```php
 * $enriched = $entry
 *     ->withTrace(TraceContext::generate())
 *     ->withExtra(['hostname' => gethostname()])
 *     ->withContext(['duration_ms' => 45]);
 *
 * // $entry is untouched — $enriched is a new instance
 * ```
 *
 * ## Wire Format (JsonFormatter output)
 *
 * ```json
 * {
 *   "timestamp": "2026-02-28T12:34:56.789123+00:00",
 *   "level": "info",
 *   "level_code": 6,
 *   "channel": "http",
 *   "message": "Request completed",
 *   "context": {"method": "POST", "status": 201, "duration_ms": 45},
 *   "trace_id": "4bf92f3577b34da6a3ce929d0e0e4736",
 *   "span_id": "00f067aa0ba902b7",
 *   "extra": {"hostname": "web-01"}
 * }
 * ```
 *
 * ## Performance
 *
 * | Operation         | Time     | Allocations |
 * |-------------------|----------|-------------|
 * | new LogEntry(...) | ~0.02ms  | 1 object    |
 * | withContext(...)   | ~0.01ms  | 1 object    |
 * | withTrace(...)    | ~0.005ms | 1 object    |
 * | withExtra(...)    | ~0.01ms  | 1 object    |
 *
 * ## References
 *
 * - PSR-3: Logger Interface
 * - OpenTelemetry Logs Data Model
 * - RFC 3339: Date and Time on the Internet
 * - ARFA 1.3 §4.1: Immutable State Transformation
 *
 * @package KaririCode\Logging\ValueObject
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final readonly class LogEntry implements LogEntryContract
{
    public \DateTimeImmutable $timestamp;

    /**
     * @param array<string, mixed> $context Domain-specific structured data
     * @param array<string, mixed> $extra   Infrastructure-level metadata
     */
    public function __construct(
        public LogLevel $level,
        public string $message,
        public string $channel = 'default',
        public array $context = [],
        public ?TraceContext $trace = null,
        public array $extra = [],
        ?\DateTimeImmutable $timestamp = null,
    ) {
        $this->timestamp = $timestamp ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    // ── Contract Implementation ───────────────────────────────────────

    public function getLevel(): LogLevel
    {
        return $this->level;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    /** @return array<string, mixed> */
    public function getContext(): array
    {
        return $this->context;
    }

    public function getTrace(): ?TraceContext
    {
        return $this->trace;
    }

    /** @return array<string, mixed> */
    public function getExtra(): array
    {
        return $this->extra;
    }

    public function getTimestamp(): \DateTimeImmutable
    {
        return $this->timestamp;
    }

    // ── Immutable Enrichment (P1) ─────────────────────────────────────

    /** @param array<string, mixed> $additionalContext */
    public function withContext(array $additionalContext): static
    {
        return new self(
            level: $this->level,
            message: $this->message,
            channel: $this->channel,
            context: [...$this->context, ...$additionalContext],
            trace: $this->trace,
            extra: $this->extra,
            timestamp: $this->timestamp,
        );
    }

    public function withTrace(TraceContext $trace): static
    {
        return new self(
            level: $this->level,
            message: $this->message,
            channel: $this->channel,
            context: $this->context,
            trace: $trace,
            extra: $this->extra,
            timestamp: $this->timestamp,
        );
    }

    /** @param array<string, mixed> $additionalExtra */
    public function withExtra(array $additionalExtra): static
    {
        return new self(
            level: $this->level,
            message: $this->message,
            channel: $this->channel,
            context: $this->context,
            trace: $this->trace,
            extra: [...$this->extra, ...$additionalExtra],
            timestamp: $this->timestamp,
        );
    }

    // ── PSR-3 Message Interpolation ───────────────────────────────────

    /**
     * Returns the message with PSR-3 placeholder interpolation.
     *
     * Replaces {placeholder} tokens in the message with corresponding
     * context values, per PSR-3 specification §1.2.
     *
     * ```php
     * $entry = new LogEntry(
     *     level: LogLevel::Info,
     *     message: 'User {user_id} logged in from {ip}',
     *     context: ['user_id' => 42, 'ip' => '10.0.0.1'],
     * );
     * $entry->interpolatedMessage(); // "User 42 logged in from 10.0.0.1"
     * ```
     */
    public function interpolatedMessage(): string
    {
        if ([] === $this->context) {
            return $this->message;
        }

        $replacements = [];
        foreach ($this->context as $key => $value) {
            if (is_string($value) || (is_object($value) && method_exists($value, '__toString'))) {
                $replacements['{' . $key . '}'] = (string) $value;
            } elseif (is_scalar($value) || null === $value) {
                $replacements['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($this->message, $replacements);
    }
}
