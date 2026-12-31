<?php

declare(strict_types=1);

namespace KaririCode\Logging\ValueObject;

use DateTimeImmutable;
use DateTimeZone;
use KaririCode\Logging\Enum\LogLevel;
use Stringable;

// ── Value: LogEntry ──────────────────────────────────────────────────
// One log record, immutable from the call to the handlers.
// ─────────────────────────────────────────────────────────────────────

/**
 * One log record as it travels from the logging call through processors,
 * sampler and handlers: level, message, channel, time, the caller's
 * context, the extra fields processors add, and an optional trace
 * context. Processors return a changed copy. The entry keeps the objects
 * and PHP references of the caller's context, so BufferedHandler, which
 * writes later, holds a copy of their data (ADR-011).
 *
 * The message keeps its PSR-3 placeholders ("User {id} logged in"):
 * structured formatters write message and context apart, and
 * interpolatedMessage() fills the placeholders for readers who want one
 * line of text. Context keys from the caller are kept as given; extra keys
 * belong to processors.
 *
 * Preconditions: none; the channel logger validates the channel name and
 * the formatters escape every field they write.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = LogEntry::now(LogLevel::Info, 'User {id} logged in', 'auth', ['id' => 42]);
 * $copy = $entry->withExtra(['pid' => 311]);
 *
 * assert($entry->interpolatedMessage() === 'User 42 logged in');
 * assert($entry->extra === [] && $copy->extra === ['pid' => 311]);
 * ```
 *
 * References: PSR-3 §1.2 and §1.3; ADR-001, ADR-011; ARFA 1.3 P1 (immutable state).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class LogEntry
{
    /** As many as the items of a context that a record has. */
    private const int MAX_PLACEHOLDERS = 10_000;

    /**
     * @param array<array-key, mixed> $context the caller's context, kept as given
     * @param array<array-key, mixed> $extra   fields added by processors
     */
    public function __construct(
        public LogLevel $level,
        public string $message,
        public string $channel,
        public DateTimeImmutable $timestamp,
        public array $context = [],
        public array $extra = [],
        public ?TraceContext $trace = null,
    ) {}

    /**
     * An entry stamped with the current time in UTC.
     *
     * @param array<array-key, mixed> $context
     */
    public static function now(LogLevel $level, string $message, string $channel, array $context = []): self
    {
        return new self(
            level: $level,
            message: $message,
            channel: $channel,
            timestamp: new DateTimeImmutable('now', new DateTimeZone('UTC')),
            context: $context,
        );
    }

    /**
     * A copy whose context also holds $additional; its keys win.
     *
     * @param array<array-key, mixed> $additional
     */
    public function withContext(array $additional): self
    {
        return $this->copy(context: array_replace($this->context, $additional), extra: $this->extra);
    }

    /**
     * A copy whose context is $context.
     *
     * @param array<array-key, mixed> $context
     */
    public function withReplacedContext(array $context): self
    {
        return $this->copy(context: $context, extra: $this->extra);
    }

    /**
     * A copy whose extra fields also hold $additional; its keys win.
     *
     * @param array<array-key, mixed> $additional
     */
    public function withExtra(array $additional): self
    {
        return $this->copy(context: $this->context, extra: array_replace($this->extra, $additional));
    }

    /**
     * A copy whose extra fields are $extra.
     *
     * @param array<array-key, mixed> $extra
     */
    public function withReplacedExtra(array $extra): self
    {
        return $this->copy(context: $this->context, extra: $extra);
    }

    public function withTrace(TraceContext $trace): self
    {
        return new self(
            level: $this->level,
            message: $this->message,
            channel: $this->channel,
            timestamp: $this->timestamp,
            context: $this->context,
            extra: $this->extra,
            trace: $trace,
        );
    }

    /**
     * The message with each `{key}` placeholder replaced by the context
     * value cast to string (PSR-3 §1.2): strings, numbers, booleans, null
     * and Stringable objects; other values leave their placeholder. Only
     * the first 10,000 values that can fill one are read.
     */
    public function interpolatedMessage(): string
    {
        $replacements = [];

        /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($this->context as $key => $value) {
            if ($value === null || is_scalar($value) || $value instanceof Stringable) {
                // PHP 8.5 warns when it casts NAN; this is the text the cast gives.
                $replacements['{' . $key . '}'] = is_float($value) && is_nan($value) ? 'NAN' : (string) $value;

                // The body of a request can be the context, and has as many fields as a client sends.
                if (count($replacements) === self::MAX_PLACEHOLDERS) {
                    break;
                }
            }
        }

        return strtr($this->message, $replacements);
    }

    /**
     * @param array<array-key, mixed> $context
     * @param array<array-key, mixed> $extra
     */
    private function copy(array $context, array $extra): self
    {
        return new self(
            level: $this->level,
            message: $this->message,
            channel: $this->channel,
            timestamp: $this->timestamp,
            context: $context,
            extra: $extra,
            trace: $this->trace,
        );
    }
}
