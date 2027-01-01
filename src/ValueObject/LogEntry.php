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
 * line of text, up to a limit, because a message may hold what a client
 * sent (CWE-770). Context keys from the caller are kept as given; extra
 * keys belong to processors.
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
 * References: PSR-3 §1.2 and §1.3; ADR-001, ADR-006, ADR-011; ARFA 1.3 P1 (immutable state).
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final readonly class LogEntry
{
    /** A name between braces, without a brace in it. */
    private const string PLACEHOLDER = '/\{([^{}]*)\}/';

    /** The placeholders of one message that are filled: what a client sent can repeat one without end. */
    private const int MAX_FILLED = 100;

    /** The characters of a value that fill one, as many as ContextNormalizer writes by default. */
    private const int MAX_LENGTH = 10_000;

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
     * and Stringable objects; other values leave their placeholder. A value
     * is cut at 10,000 characters, and the first 100 placeholders that have
     * one are filled. An object gives its text at most once for each name.
     */
    public function interpolatedMessage(): string
    {
        $filled = 0;
        $texts = [];

        return preg_replace_callback(
            pattern: self::PLACEHOLDER,
            callback: function (array $match) use (&$filled, &$texts): string {
                [$placeholder, $name] = $match;
                $text = $filled < self::MAX_FILLED ? $texts[$name] ?? $this->text($name) : null;

                // Names that nothing fills are not kept: a client can send any number of them.
                if ($text === null) {
                    return $placeholder;
                }

                ++$filled;

                return $texts[$name] = $text;
            },
            subject: $this->message,
        ) ?? $this->message;
    }

    /** What fills the placeholder of that name, or null when nothing does. */
    private function text(string $name): ?string
    {
        if (!array_key_exists($name, $this->context)) {
            return null;
        }

        /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $value = $this->context[$name];

        if ($value !== null && !is_scalar($value) && !$value instanceof Stringable) {
            return null;
        }

        // PHP 8.5 warns when it casts NAN; this is the text the cast gives.
        $text = is_float($value) && is_nan($value) ? 'NAN' : (string) $value;

        return mb_strlen($text, 'UTF-8') <= self::MAX_LENGTH ? $text : mb_substr(string: $text, start: 0, length: self::MAX_LENGTH, encoding: 'UTF-8') . '...[truncated]';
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
