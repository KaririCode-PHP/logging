<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

use DateTimeInterface;
use JsonException;
use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Formatter: JsonFormatter ─────────────────────────────────────────
// One JSON object per line, for collectors and log pipelines.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes each entry as one JSON object on one line (JSON Lines): time
 * (RFC 3339 with milliseconds), level name and RFC 5424 code, channel,
 * message, the normalized context, the trace and span IDs at the top
 * level, and the extra fields. Invalid UTF-8 becomes U+FFFD; a value JSON
 * still cannot encode replaces the context and extra fields with a marker
 * instead of losing the entry; characters that could reorder a terminal
 * are escaped (ADR-005).
 *
 * Preconditions: none. `prettyPrint` spreads a record over several lines,
 * for reading in development, not for collectors.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Formatter\JsonFormatter;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'Paid', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['order' => 42]);
 *
 * $line = new JsonFormatter()->format($entry);
 *
 * $record = json_decode($line, true);
 * assert($record['level'] === 'info' && $record['context'] === ['order' => 42]);
 * assert(substr_count($line, "\n") === 1);
 * ```
 *
 * References: RFC 8259; JSON Lines; W3C Trace Context; ADR-005.
 *
 * @see https://jsonlines.org/
 *
 * @api
 */
final readonly class JsonFormatter implements Formatter
{
    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    public function __construct(
        private ContextNormalizer $normalizer = new ContextNormalizer(),
        private bool $prettyPrint = false,
        private bool $includeTraceFields = true,
    ) {}

    #[\Override]
    public function format(LogEntry $entry): string
    {
        $record = $this->record($entry);

        try {
            $json = $this->encode($record);
        } catch (JsonException $exception) {
            $json = $this->encode([...$record, 'context' => ['__encoding_error' => $exception->getMessage()], 'extra' => []]);
        }

        return ($this->prettyPrint ? $json : Escaper::text($json)) . "\n";
    }

    #[\Override]
    public function formatBatch(array $entries): string
    {
        return implode('', array_map($this->format(...), $entries));
    }

    /** @return array<string, mixed> */
    private function record(LogEntry $entry): array
    {
        $record = [
            'timestamp' => $entry->timestamp->format(DateTimeInterface::RFC3339_EXTENDED),
            'level' => $entry->level->toPsr3String(),
            'level_code' => $entry->level->toSeverityCode(),
            'channel' => $entry->channel,
            'message' => $entry->message,
        ];

        if ($entry->context !== []) {
            $record['context'] = $this->normalizer->normalize($entry->context);
        }

        if ($this->includeTraceFields && $entry->trace !== null) {
            $record['trace_id'] = $entry->trace->traceId;
            $record['span_id'] = $entry->trace->spanId;

            if ($entry->trace->parentSpanId !== null) {
                $record['parent_span_id'] = $entry->trace->parentSpanId;
            }
        }

        if ($entry->extra !== []) {
            $record['extra'] = $this->normalizer->normalize($entry->extra);
        }

        return $record;
    }

    /**
     * @param array<string, mixed> $record
     *
     * @throws JsonException
     */
    private function encode(array $record): string
    {
        return json_encode($record, self::FLAGS | ($this->prettyPrint ? JSON_PRETTY_PRINT : 0));
    }
}
