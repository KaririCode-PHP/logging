<?php

declare(strict_types=1);

namespace KaririCode\Logging\Formatter;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\LogEntry;

/**
 * Logfmt formatter — key=value pairs for 12-factor apps.
 *
 * ## Output Format
 *
 * ```
 * ts=2026-02-28T12:34:56.789Z level=info channel=http msg="Request completed" method=POST status=201 trace_id=4bf92f3577b34da6a3ce929d0e0e4736
 * ```
 *
 * Logfmt is widely supported by Grafana Loki, Heroku, and other
 * 12-factor infrastructure. Values containing spaces are double-quoted.
 *
 * ## References
 *
 * - https://brandur.org/logfmt
 * - https://grafana.com/docs/loki/latest/query/log_queries/#logfmt
 *
 * @package KaririCode\Logging\Formatter
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class LogfmtFormatter implements Formatter
{
    public function __construct(
        private readonly ContextNormalizer $normalizer = new ContextNormalizer(),
    ) {
    }

    public function format(LogEntry $entry): string
    {
        $pairs = [
            'ts' => $entry->getTimestamp()->format(\DateTimeInterface::RFC3339_EXTENDED),
            'level' => $entry->getLevel()->toPsr3String(),
            'channel' => $entry->getChannel(),
            'msg' => $entry->getMessage(),
        ];

        $context = $entry->getContext();
        if ([] !== $context) {
            $normalized = $this->normalizer->normalize($context);
            if (is_array($normalized)) {
                $pairs = array_merge($pairs, $this->flattenForLogfmt($normalized));
            }
        }

        $trace = $entry->getTrace();
        if (null !== $trace) {
            $pairs['trace_id'] = $trace->traceId;
            $pairs['span_id'] = $trace->spanId;
        }

        $extra = $entry->getExtra();
        if ([] !== $extra) {
            $normalized = $this->normalizer->normalize($extra);
            if (is_array($normalized)) {
                $pairs = array_merge($pairs, $this->flattenForLogfmt($normalized));
            }
        }

        return $this->encodePairs($pairs) . "\n";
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

    // ── Encoding ──────────────────────────────────────────────────────

    /** @param array<string, mixed> $pairs */
    private function encodePairs(array $pairs): string
    {
        $parts = [];
        foreach ($pairs as $key => $value) {
            $stringValue = match (true) {
                null === $value => '',
                is_bool($value) => $value ? 'true' : 'false',
                is_int($value), is_float($value) => (string) $value,
                is_array($value) => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]',
                default => (string) $value,
            };

            $parts[] = $this->needsQuoting($stringValue)
                ? $key . '="' . addcslashes($stringValue, '"\\') . '"'
                : $key . '=' . $stringValue;
        }

        return implode(' ', $parts);
    }

    private function needsQuoting(string $value): bool
    {
        if ('' === $value) {
            return true;
        }

        return str_contains($value, ' ')
            || str_contains($value, '"')
            || str_contains($value, '=')
            || str_contains($value, "\n");
    }

    /**
     * Flattens nested arrays into dot-separated keys for logfmt output.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function flattenForLogfmt(array $data, string $prefix = ''): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            $fullKey = '' === $prefix ? (string) $key : $prefix . '.' . $key;

            if (is_array($value) && !array_is_list($value)) {
                $result = array_merge($result, $this->flattenForLogfmt($value, $fullKey));
            } else {
                $result[$fullKey] = $value;
            }
        }

        return $result;
    }
}
