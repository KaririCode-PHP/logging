<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Redaction;

use stdClass;

// ── Redaction: ContextStart ──────────────────────────────────────────
// As much of an array or a decoded object as one record can have.
// ─────────────────────────────────────────────────────────────────────

/**
 * Cuts an array, or the fields of a stdClass, after the items that one
 * entry can write, and does not read the rest. Whoever sends the body of a
 * request chooses how many items it has. A copy of all of them, or an
 * object of reflection for each, can take the memory of the process.
 *
 * ContextNormalizer writes 10,000 items of a value. Three more stay here:
 * one because it writes `[max items reached]` in the place of the next one,
 * one because it writes the exception of an entry also where the limit falls
 * on it, and one because the class of an object is no item.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example: `count(ContextStart::ofArray(range(1, 20_000)))` is 10,003.
 *
 * References: ADR-006; CWE-770.
 *
 * @see https://cwe.mitre.org/data/definitions/770.html
 *
 * @internal
 */
final class ContextStart
{
    private const int ITEMS = 10_003;

    /**
     * @template TKey of array-key
     * @template TItem
     *
     * @param array<TKey, TItem> $items
     *
     * @return array<TKey, TItem> $items itself when it has no more
     */
    public static function ofArray(array $items): array
    {
        return count($items) <= self::ITEMS ? $items : array_slice(array: $items, offset: 0, length: self::ITEMS, preserve_keys: true);
    }

    /** @return array<array-key, mixed> its fields by their names */
    public static function ofObject(stdClass $object): array
    {
        $fields = [];

        // One by one, because a cast to an array copies every field when one of the names is a number.
        /**
         * @var array-key $name
         * @var mixed     $field
         *
         * @psalm-suppress RawObjectIteration PHP gives the fields of any object to foreach, and Psalm warns of each such loop (E-077)
         *
         * @phpstan-ignore foreach.nonIterable (PHP gives the fields of any object to foreach, and PHPStan has no type for it; E-077)
         */
        foreach ($object as $name => $field) {
            $fields += [$name => $field];

            if (count($fields) === self::ITEMS) {
                break;
            }
        }

        return $fields;
    }
}
