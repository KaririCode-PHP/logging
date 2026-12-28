<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Sampler;

use KaririCode\Logging\ValueObject\LogEntry;
use Throwable;

// ── Sampler: AlwaysKept ──────────────────────────────────────────────
// The entries that no built-in sampler drops.
// ─────────────────────────────────────────────────────────────────────

/**
 * Tells whether an entry is one the built-in samplers promise to keep: an
 * error or above, or an entry with an exception. Samplers run after the
 * processors, so the exception under `exception` is still the Throwable
 * or already the structure that ExceptionProcessor put in its place, whose
 * values redaction may have replaced.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example: `AlwaysKept::includes(LogEntry::now(LogLevel::Error, 'Disk full', 'app'))` is true.
 *
 * References: PSR-3 §1.3 (the "exception" key); ADR-001.
 *
 * @see https://www.php-fig.org/psr/psr-3/#13-context
 *
 * @internal
 */
final readonly class AlwaysKept
{
    public static function includes(LogEntry $entry): bool
    {
        if ($entry->level->isError()) {
            return true;
        }

        /** @var mixed $exception Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        $exception = $entry->context['exception'] ?? null;

        return $exception instanceof Throwable
            || (is_array($exception) && isset($exception['class'], $exception['message'], $exception['trace']));
    }
}
