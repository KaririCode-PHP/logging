<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

use JsonException;
use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Formatter: LineFormatter ─────────────────────────────────────────
// One human-readable line per entry, for terminals and plain files.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes each entry as one line for people:
 * `[2026-11-28T13:14:15.123+00:00] app.INFO: Paid {"order":42} [trace:4bf9…]`,
 * with the context and the extra fields as JSON. Channel and message go
 * through Escaper, so a line break or a bidi control in a message cannot
 * end the line or forge the next one (ADR-005); `interpolate` fills the
 * message's PSR-3 placeholders from the context, the first 100 that have a
 * value, with at most 10,000 characters of each.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Formatter\LineFormatter;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'User {id} logged in', 'auth',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['id' => 42]);
 *
 * $line = new LineFormatter(interpolate: true)->format($entry);
 *
 * assert(str_starts_with($line, '[2026-11-28T13:14:15.123+00:00] auth.INFO: User 42 logged in'));
 * ```
 *
 * References: PSR-3 §1.2; ADR-005; CWE-117.
 *
 * @see https://cwe.mitre.org/data/definitions/117.html
 *
 * @api
 */
final readonly class LineFormatter implements Formatter
{
    private const string TIMESTAMP = 'Y-m-d\TH:i:s.vP';

    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    public function __construct(
        private ContextNormalizer $normalizer = new ContextNormalizer(),
        private bool $includeExtra = true,
        private bool $interpolate = false,
    ) {}

    #[\Override]
    public function format(LogEntry $entry): string
    {
        $line = sprintf(
            '[%s] %s.%s: %s',
            $entry->timestamp->format(self::TIMESTAMP),
            Escaper::text($entry->channel),
            strtoupper($entry->level->toPsr3String()),
            Escaper::text($this->interpolate ? $entry->interpolatedMessage() : $entry->message),
        );

        if ($entry->context !== []) {
            $line .= ' ' . $this->json($entry->context);
        }

        if ($this->includeExtra && $entry->extra !== []) {
            $line .= ' ' . $this->json($entry->extra);
        }

        if ($entry->trace !== null) {
            $line .= ' [trace:' . $entry->trace->traceId . ']';
        }

        return $line . "\n";
    }

    #[\Override]
    public function formatBatch(array $entries): string
    {
        return implode('', array_map($this->format(...), $entries));
    }

    /** @param array<array-key, mixed> $fields */
    private function json(array $fields): string
    {
        try {
            $json = json_encode($this->normalizer->normalize($fields), self::FLAGS);
        } catch (JsonException $exception) {
            $json = json_encode(['__encoding_error' => $exception->getMessage()], self::FLAGS);
        }

        return Escaper::text($json);
    }
}
