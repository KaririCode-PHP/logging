<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

// ── Formatter: StackFrame ────────────────────────────────────────────
// One frame of a stack trace as "file:line Class->method".
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes one frame of Throwable::getTrace() as text: "file:line" (or
 * "[internal]" for a frame PHP's engine added) and the call, class, call
 * type and function as present. It reads only the fields it writes, never
 * the frame's arguments, which may hold secrets.
 *
 * Preconditions: `$frame` is one element of getTrace(); fields of an
 * unexpected type are left out.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     StackFrame::describe(['file' => '/app/src/Pay.php', 'line' => 42, 'class' => 'Pay', 'type' => '->', 'function' => 'charge']);
 *     // "/app/src/Pay.php:42 Pay->charge"
 *
 * References: ADR-005; CWE-209 (arguments stay out).
 *
 * @internal shared by ContextNormalizer and ExceptionProcessor
 *
 * @see https://www.php.net/manual/en/exception.gettrace.php
 */
final readonly class StackFrame
{
    /** @param array<array-key, mixed> $frame */
    public static function describe(array $frame): string
    {
        $location = isset($frame['file']) && is_string($frame['file'])
            ? $frame['file'] . ':' . (isset($frame['line']) && is_int($frame['line']) ? $frame['line'] : '?')
            : '[internal]';
        $call = '';

        foreach (['class', 'type', 'function'] as $part) {
            if (isset($frame[$part]) && is_string($frame[$part])) {
                $call .= $frame[$part];
            }
        }

        return $location . ' ' . $call;
    }
}
