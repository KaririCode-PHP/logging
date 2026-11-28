<?php

declare(strict_types=1);

namespace KaririCode\Logging\Formatter;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\LogEntry;

/**
 * Structured JSON log formatter — default for production environments.
 *
 * Outputs one JSON object per line (JSON Lines / NDJSON), compatible with
 * ELK Stack, Grafana Loki, Datadog, AWS CloudWatch, and all modern log
 * aggregators.
 *
 * ## Output Schema
 *
 * ```json
 * {
 *   "timestamp": "2026-02-28T12:34:56.789123+00:00",
 *   "level": "info",
 *   "level_code": 6,
 *   "channel": "http",
 *   "message": "Request completed",
 *   "context": {"method": "POST", "status": 201},
 *   "trace_id": "4bf92f3577b34da6a3ce929d0e0e4736",
 *   "span_id": "00f067aa0ba902b7",
 *   "extra": {"hostname": "web-01", "pid": 12345}
 * }
 * ```
 *
 * ## JSON Encoding
 *
 * Uses `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION`
 * for compact, human-scannable output. Pretty-print mode available for development.
 *
 * @package KaririCode\Logging\Formatter
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class JsonFormatter implements Formatter
{
    private const int DEFAULT_JSON_FLAGS = JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_THROW_ON_ERROR;

    private readonly int $jsonFlags;

    public function __construct(
        private readonly ContextNormalizer $normalizer = new ContextNormalizer(),
        private readonly bool $prettyPrint = false,
        private readonly bool $includeTraceFields = true,
    ) {
        $this->jsonFlags = self::DEFAULT_JSON_FLAGS
            | ($this->prettyPrint ? JSON_PRETTY_PRINT : 0);
    }

    public function format(LogEntry $entry): string
    {
        $record = $this->buildRecord($entry);

        try {
            return json_encode($record, $this->jsonFlags) . "\n";
        } catch (\JsonException $exception) {
            // Fallback: encode with sanitized values
            $record['context'] = ['__encoding_error' => $exception->getMessage()];
            $record['extra'] = [];

            return json_encode($record, $this->jsonFlags) . "\n";
        }
    }

    /** @param list<LogEntry> $entries */
    public function formatBatch(array $entries): string
    {
        $output = '';
        foreach ($entries as $entry) {
            $output .= $this->format($entry);
        }

        return $output;
    }

    // ── Record Assembly ───────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function buildRecord(LogEntry $entry): array
    {
        $record = [
            'timestamp' => $entry->getTimestamp()->format(\DateTimeInterface::RFC3339_EXTENDED),
            'level' => $entry->getLevel()->toPsr3String(),
            'level_code' => $entry->getLevel()->toSeverityCode(),
            'channel' => $entry->getChannel(),
            'message' => $entry->getMessage(),
        ];

        $context = $entry->getContext();
        if ([] !== $context) {
            $record['context'] = $this->normalizer->normalize($context);
        }

        if ($this->includeTraceFields) {
            $trace = $entry->getTrace();
            if (null !== $trace) {
                $record['trace_id'] = $trace->traceId;
                $record['span_id'] = $trace->spanId;
                if (null !== $trace->parentSpanId) {
                    $record['parent_span_id'] = $trace->parentSpanId;
                }
            }
        }

        $extra = $entry->getExtra();
        if ([] !== $extra) {
            $record['extra'] = $this->normalizer->normalize($extra);
        }

        return $record;
    }
}
