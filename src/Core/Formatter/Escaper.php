<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

// ── Formatter: Escaper ───────────────────────────────────────────────
// Writes control, separator and bidi characters as escapes.
// ─────────────────────────────────────────────────────────────────────

/**
 * Makes text safe to put on one log line: invalid UTF-8 becomes U+FFFD,
 * and every character that could end the line, start a forged one or
 * reorder what a terminal shows — C0 and C1 controls, DEL, the line and
 * paragraph separators, the bidirectional marks, embeddings and isolates —
 * is written as its JSON escape (`\n`, `\u202e`). The formatters run every
 * field they write through it (ADR-005).
 *
 * Preconditions: none; any byte string is accepted.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Escaper::text("paid\n[2026-11-28] app.INFO: refund"); // paid\n[2026-11-28] app.INFO: refund, one line
 *
 * References: CWE-117; CWE-150; Unicode TR #9 (bidi controls); ADR-005.
 *
 * @internal shared by the formatters of this package
 *
 * @see https://cwe.mitre.org/data/definitions/117.html
 */
final readonly class Escaper
{
    private const string UNSAFE = '/[\x{0}-\x{1F}\x{7F}-\x{9F}\x{61C}\x{200E}\x{200F}\x{2028}-\x{202E}\x{2066}-\x{2069}]/u';

    public static function text(string $text): string
    {
        // ENT_SUBSTITUTE turns invalid UTF-8 into U+FFFD, as JSON_INVALID_UTF8_SUBSTITUTE does. It copies the text twice, and nearly every text is valid.
        $valid = mb_check_encoding($text, 'UTF-8')
            ? $text
            : htmlspecialchars_decode(htmlspecialchars(string: $text, flags: ENT_NOQUOTES | ENT_SUBSTITUTE, encoding: 'UTF-8'), ENT_NOQUOTES);

        return preg_replace_callback(pattern: self::UNSAFE, callback: static fn(array $match): string => self::escape($match[0]), subject: $valid) ?? $valid;
    }

    private static function escape(string $character): string
    {
        $escaped = substr(string: json_encode($character, JSON_THROW_ON_ERROR), offset: 1, length: -1);

        // JSON leaves DEL as it is; write it as \u007f like the others.
        return $escaped === $character ? sprintf('\u%04x', ord($character)) : $escaped;
    }
}
