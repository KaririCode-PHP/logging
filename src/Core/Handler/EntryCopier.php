<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Handler;

use DateTimeInterface;
use KaririCode\Logging\Core\Formatter\ContextNormalizer;
use KaririCode\Logging\ValueObject\LogEntry;
use Throwable;
use UnitEnum;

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
 * `__class`. The formatter then writes the same record as in the log call.
 *
 * Preconditions: copyOf() throws what a property hook or a `__toString()` of
 * the entry throws, as a formatter does. Values nested deeper than 32 levels
 * are replaced whole. Where the context, or the extra fields, have more than
 * 10,000 items at that depth, nine levels are read, as a formatter does by
 * default, and what is still over the limit is left out.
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

    /** As many as ContextNormalizer writes of one value. */
    private const int MAX_ITEMS = 10_000;

    private ContextNormalizer $deep;

    private ContextNormalizer $usual;

    public function __construct()
    {
        // Strings are not cut here: only the formatter knows how long it writes them.
        $this->deep = new ContextNormalizer(maxDepth: self::MAX_DEPTH, maxStringLength: PHP_INT_MAX);
        $this->usual = new ContextNormalizer(maxStringLength: PHP_INT_MAX);
    }

    public function copyOf(LogEntry $entry): LogEntry
    {
        return $entry->withReplacedContext($this->fields($entry->context))->withReplacedExtra($this->fields($entry->extra));
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed>
     */
    private function fields(array $fields): array
    {
        $left = self::MAX_ITEMS;
        $held = $this->items(items: $fields, normalizer: $this->deep, depth: 0, left: $left);

        if ($left >= 0) {
            return $held;
        }

        // Levels that most formatters cut would take the place of items that they write.
        $left = self::MAX_ITEMS;

        return $this->items(items: $fields, normalizer: $this->usual, depth: 0, left: $left);
    }

    /**
     * Counts as ContextNormalizer does, so both leave out the same items.
     *
     * @param array<array-key, mixed> $items
     * @param int                     $left  the items the fields may still hold; below 0 when some were left out
     *
     * @return array<array-key, mixed> a new array: a copy of $items would share its PHP references
     */
    private function items(array $items, ContextNormalizer $normalizer, int $depth, int &$left): array
    {
        $held = [];

        /** @var mixed $item Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($items as $key => $item) {
            if ($left-- <= 0) {
                $held[$key] = '[max items reached]';

                break;
            }

            $held[$key] = match (true) {
                $item === null, is_scalar($item), $item instanceof Throwable, $item instanceof UnitEnum => $item,
                $item instanceof DateTimeInterface => clone $item,
                is_array($item) && $depth < $normalizer->maxDepth => $this->items(items: $item, normalizer: $normalizer, depth: $depth + 1, left: $left),
                default => $normalizer->normalizeWithin(value: $item, depth: $depth + 1, left: $left),
            };
        }

        return $held;
    }
}
