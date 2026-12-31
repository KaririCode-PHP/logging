<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use KaririCode\Logging\ValueObject\LogEntry;
use Throwable;

// ── Handler: EntrySize ───────────────────────────────────────────────
// About how much memory a held entry takes.
// ─────────────────────────────────────────────────────────────────────

/**
 * Estimates the bytes that an entry takes while a buffer holds it, so that
 * the buffer writes before its entries take the memory of the process
 * (ADR-011). It reads the copy that EntryCopier made: arrays, scalars and
 * texts, and the exceptions, enums and dates that stay objects.
 *
 * On a 64-bit system, PHP takes 376 bytes for an array of up to eight
 * fields, and mostly less than 80 for each field of a larger one. A text
 * counts in full, also when the application holds it too. An exception is
 * no copy: it counts with its message, its causes, their frames and the
 * texts among the arguments, not with the arrays and objects that it holds.
 *
 * Preconditions: no array holds itself through a reference, as in a copy.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example: `EntrySize::of($entry)` is 804 for the message "Paid" without
 * context.
 *
 * References: ADR-011; CWE-770.
 *
 * @see https://cwe.mitre.org/data/definitions/770.html
 *
 * @internal used by BufferedHandler
 */
final class EntrySize
{
    /** A small array, or an object. */
    private const int STRUCTURE = 400;

    /** A field of a larger array, with the free places that PHP keeps beside it. */
    private const int FIELD = 80;

    public static function of(LogEntry $copy): int
    {
        return strlen($copy->message) + self::ofFields($copy->context) + self::ofFields($copy->extra);
    }

    /** @param array<array-key, mixed> $fields */
    private static function ofFields(array $fields): int
    {
        $bytes = max(self::STRUCTURE, self::FIELD * count($fields));

        /** @var mixed $field Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($fields as $name => $field) {
            $bytes += is_string($name) ? strlen($name) : 0;
            $bytes += match (true) {
                is_string($field) => strlen($field),
                is_array($field) => self::ofFields($field),
                $field instanceof Throwable => self::ofThrowable($field),
                is_object($field) => self::STRUCTURE,
                default => 0,
            };
        }

        return $bytes;
    }

    private static function ofThrowable(Throwable $throwable): int
    {
        $bytes = self::STRUCTURE + strlen($throwable->getMessage());

        foreach ($throwable->getTrace() as $frame) {
            $bytes += self::STRUCTURE;

            /** @var mixed $argument Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
            foreach ($frame['args'] ?? [] as $argument) {
                $bytes += is_string($argument) ? strlen($argument) : 0;
            }
        }

        $cause = $throwable->getPrevious();

        return $cause === null ? $bytes : $bytes + self::ofThrowable($cause);
    }
}
