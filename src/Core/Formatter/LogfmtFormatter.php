<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

use DateTimeInterface;
use KaririCode\Logging\Contract\Formatter;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Formatter: LogfmtFormatter ───────────────────────────────────────
// key=value pairs on one line, for Loki, Grafana and grep.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes each entry as logfmt: `ts=… level=info channel=app msg=Paid
 * order=42`. Nested context maps become dotted keys (`user.id=7`); lists,
 * and maps under a key longer than 1,000 bytes, become JSON. Keys keep letters, digits, ".", "_" and "-"; other
 * characters become "_". A value is written bare only when it is printable
 * ASCII without spaces, quotes, "=" or "\"; otherwise it is quoted, with
 * quotes, backslashes and control characters escaped. A context or extra
 * key never replaces ts, level, channel, msg, the trace fields or an
 * earlier key: it is written as `context.<key>` or `extra.<key>`, and with
 * a number after it when that name is taken too (`context.<key>.2`), so
 * `{"level": "emergency"}` in a context cannot forge the level (ADR-005).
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
 * use KaririCode\Logging\Core\Formatter\LogfmtFormatter;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'User logged in', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'), ['user' => ['id' => 7]]);
 *
 * $line = new LogfmtFormatter()->format($entry);
 *
 * assert(str_contains($line, 'level=info channel=app msg="User logged in" user.id=7'));
 * ```
 *
 * References: logfmt (Brandur Leach, 2013); ADR-005; CWE-117.
 *
 * @see https://brandur.org/logfmt
 *
 * @api
 */
final readonly class LogfmtFormatter implements Formatter
{
    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /** Printable ASCII except space, quote, "=" and backslash. */
    private const string BARE = '/\A[!#-<>-\[\]-~]+\z/';

    private const string KEY_UNSAFE = '/[^A-Za-z0-9_.-]/';

    /** The bytes of a dotted key before a map under it is written as JSON: each pair repeats the key, so a long one would multiply. */
    private const int LONGEST_PREFIX = 1_000;

    public function __construct(
        private ContextNormalizer $normalizer = new ContextNormalizer(),
    ) {}

    #[\Override]
    public function format(LogEntry $entry): string
    {
        $pairs = [
            'ts' => $entry->timestamp->format(DateTimeInterface::RFC3339_EXTENDED),
            'level' => $entry->level->toPsr3String(),
            'channel' => $entry->channel,
            'msg' => $entry->message,
        ];

        if ($entry->trace !== null) {
            $pairs['trace_id'] = $entry->trace->traceId;
            $pairs['span_id'] = $entry->trace->spanId;
        }

        $pairs = $this->merge(pairs: $pairs, fields: $entry->context, prefix: 'context');
        $pairs = $this->merge(pairs: $pairs, fields: $entry->extra, prefix: 'extra');

        $parts = [];

        foreach ($pairs as $key => $value) {
            $parts[] = $key . '=' . self::value($value);
        }

        return implode(' ', $parts) . "\n";
    }

    #[\Override]
    public function formatBatch(array $entries): string
    {
        return implode('', array_map($this->format(...), $entries));
    }

    /**
     * @param array<string, string>   $pairs
     * @param array<array-key, mixed> $fields
     *
     * @return array<string, string>
     */
    private function merge(array $pairs, array $fields, string $prefix): array
    {
        $normalized = $this->normalizer->normalize($fields);
        // How far the search for a free name went, by key: from the start each time, many equal keys would cost their square.
        $tried = [];

        foreach (self::flatten(is_array($normalized) ? $normalized : [], '') as [$key, $value]) {
            $name = $key;
            $try = $tried[$key] ?? 1;

            while (array_key_exists($name, $pairs)) {
                $name = $prefix . '.' . $key . ($try === 1 ? '' : '.' . $try);
                ++$try;
            }

            $tried[$key] = $try;
            $pairs[$name] = $value;
        }

        return $pairs;
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return list<array{string, string}> dotted keys and the text of their values; two may have the same key
     */
    private static function flatten(array $fields, string $prefix): array
    {
        $flat = [];

        /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($fields as $key => $value) {
            $name = $prefix . self::key((string) $key);

            if (is_array($value) && !array_is_list($value) && strlen($name) <= self::LONGEST_PREFIX) {
                // Appended pair by pair: spreading into $flat would copy it once per nested map (KC-PERF-007).
                foreach (self::flatten($value, $name . '.') as $pair) {
                    $flat[] = $pair;
                }
            } else {
                $flat[] = [$name, self::text($value)];
            }
        }

        return $flat;
    }

    private static function key(string $key): string
    {
        $safe = preg_replace(pattern: self::KEY_UNSAFE, replacement: '_', subject: $key) ?? '_';

        return $safe === '' ? '_' : $safe;
    }

    private static function text(mixed $value): string
    {
        // Booleans, integers and lists are written as JSON writes them: true, -3, ["a"].
        return match (true) {
            $value === null => '',
            is_string($value) => $value,
            is_float($value) => (string) $value,
            default => json_encode($value, self::FLAGS),
        };
    }

    private static function value(string $text): string
    {
        return preg_match(self::BARE, $text) === 1 ? $text : '"' . Escaper::text(addcslashes($text, '"\\')) . '"';
    }
}
