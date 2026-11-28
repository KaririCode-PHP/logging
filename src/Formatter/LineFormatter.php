<?php

declare(strict_types=1);

namespace KaririCode\Logging\Formatter;

use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\Contract\LogEntry;

/**
 * Human-readable line formatter for development and local debugging.
 *
 * ## Output Format
 *
 * ```
 * [2026-02-28T12:34:56.789+00:00] http.INFO: Request completed {"method":"POST","status":201} {"hostname":"web-01"}
 * ```
 *
 * Pattern: `[{timestamp}] {channel}.{LEVEL}: {message} {context} {extra}`
 *
 * Empty context/extra sections are omitted. Context and extra are
 * JSON-encoded inline for easy grep/awk processing.
 *
 * @package KaririCode\Logging\Formatter
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class LineFormatter implements Formatter
{
    private const string TIMESTAMP_FORMAT = 'Y-m-d\TH:i:s.vP';

    public function __construct(
        private readonly ContextNormalizer $normalizer = new ContextNormalizer(),
        private readonly bool $includeExtra = true,
        private readonly bool $allowInlineLineBreaks = false,
    ) {
    }

    public function format(LogEntry $entry): string
    {
        $timestamp = $entry->getTimestamp()->format(self::TIMESTAMP_FORMAT);
        $level = strtoupper($entry->getLevel()->toPsr3String());
        $channel = $entry->getChannel();
        $message = $entry->getMessage();

        if (!$this->allowInlineLineBreaks) {
            $message = str_replace(["\r\n", "\r", "\n"], ' ', $message);
        }

        $line = "[{$timestamp}] {$channel}.{$level}: {$message}";

        $context = $entry->getContext();
        if ([] !== $context) {
            $normalized = $this->normalizer->normalize($context);
            $line .= ' ' . json_encode(
                $normalized,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            );
        }

        if ($this->includeExtra) {
            $extra = $entry->getExtra();
            if ([] !== $extra) {
                $normalized = $this->normalizer->normalize($extra);
                $line .= ' ' . json_encode(
                    $normalized,
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                );
            }
        }

        $trace = $entry->getTrace();
        if (null !== $trace) {
            $line .= " [trace:{$trace->traceId}]";
        }

        return $line . "\n";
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
}
