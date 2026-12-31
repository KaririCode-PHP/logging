<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use KaririCode\Logging\Core\Formatter\ContextReader;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Handler: EntryCopier ─────────────────────────────────────────────
// Copies the data of an entry, so that no later change reaches it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Copies an entry for a handler that writes it after the log call. The
 * context and the extra fields of the copy hold the values of the PHP
 * references and the data of the objects, so what the application changes
 * later is not in the record, where no redaction would see it (ADR-011).
 *
 * It takes only what can change, and leaves the cuts to the formatter: long
 * strings stay whole, exceptions and enums stay the objects they are, and a
 * date is a copy. Any other object becomes what ContextNormalizer writes for
 * it: its text, or its public properties, redacted, with its class under
 * `__class`. Both read through ContextReader, so the formatter then writes
 * the record of the log call.
 *
 * Preconditions: copyOf() throws what a property hook or a `__toString()` of
 * the entry throws, as a formatter does. Values nested deeper than 32 levels
 * are replaced whole. The texts that the objects of the context give take
 * 8 MB together, and one that does not fit is cut at 10,000 characters.
 * Where the context has more than 10,000 items at 32 levels, 800 bytes of
 * those texts counting as one, nine levels are read and each of the texts is
 * cut, as a formatter does by default, and what is still over the limit is
 * left out, but not the exception. The same holds for the extra fields.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads public properties, which may run property hooks.
 *
 * Example: `(new EntryCopier())->copyOf($entry)`
 *
 * References: ADR-006, ADR-011; CWE-367, CWE-532, CWE-770.
 *
 * @see https://cwe.mitre.org/data/definitions/367.html
 *
 * @internal
 */
final readonly class EntryCopier
{
    /** As deep as SanitizationProcessor reads: a formatter may be set to write more than its default. */
    private const int MAX_DEPTH = 32;

    /** As deep as the formatters write by default. */
    private const int USUAL_DEPTH = 9;

    /** As much of a text as they write by default. */
    private const int USUAL_LENGTH = 10_000;

    private ContextReader $deep;

    private ContextReader $usual;

    public function __construct()
    {
        $this->deep = new ContextReader(maxDepth: self::MAX_DEPTH, maxStringLength: self::USUAL_LENGTH, deferred: true, whole: true);
        $this->usual = new ContextReader(maxDepth: self::USUAL_DEPTH, maxStringLength: self::USUAL_LENGTH, deferred: true);
    }

    public function copyOf(LogEntry $entry): LogEntry
    {
        return $entry->withReplacedContext($this->fields($entry->context))->withReplacedExtra($this->fields($entry->extra));
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed> a new array: a copy of $fields would share its PHP references
     */
    private function fields(array $fields): array
    {
        [$held, $isCut] = $this->deep->fields($fields);

        // Levels that most formatters cut would take the place of items that they write.
        return $isCut ? $this->usual->fields($fields)[0] : $held;
    }
}
