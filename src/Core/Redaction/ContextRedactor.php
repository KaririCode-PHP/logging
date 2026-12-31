<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Redaction;

use Closure;
use DateTimeInterface;
use KaririCode\Logging\Attribute\SensitiveField;
use ReflectionObject;
use ReflectionProperty;
use ReflectionReference;
use stdClass;
use Stringable;
use Throwable;
use UnitEnum;

// ── Redaction: ContextRedactor ───────────────────────────────────────
// Replaces the values under sensitive names in the fields of one entry.
// ─────────────────────────────────────────────────────────────────────

/**
 * Replaces with a marker every value under a sensitive name, in nested
 * arrays and, when `insideObjects` is on, in the public properties of the
 * objects they hold. A formatter does not know the names an application
 * added, so an object that holds one is replaced by the data
 * ContextNormalizer would write for it, redacted; an object with nothing
 * to redact stays the object it was. A property marked `#[SensitiveField]`
 * keeps its own replacement in that data, and one that cannot be read is
 * replaced by the marker. An object that refers back to itself is replaced
 * too, whatever it holds: below itself it is named, and a member of the
 * cycle found again elsewhere keeps the data written the first time. An
 * array held by a PHP reference follows the same rule. The fields and the
 * objects of the caller are never changed.
 *
 * It opens nested values until it has read 10,000 items, the elements and
 * properties of every level, with those of data written again counted
 * again; later ones are replaced whole, unread. Without this limit the work
 * would grow with the paths through the values, which has no practical end.
 * An array or an object with more items is cut after 10,003 of them, so what
 * it takes to redact an entry does not grow with the body of a request.
 *
 * Preconditions: one instance per entry; it remembers the objects it saw.
 *
 * Thread-safety: holds the state of one entry.
 *
 * Side effects: with `insideObjects`, reads public properties, which may
 * run property hooks; each object is read once.
 *
 * Example: `(new ContextRedactor(new SensitiveNames(), '***', false))->fields(['pin' => 1])`
 * is `['pin' => '***']`.
 *
 * References: ADR-006, ADR-009; OWASP ASVS 5.0 V16.2.5; CWE-223, CWE-532, CWE-770.
 *
 * @see https://cwe.mitre.org/data/definitions/532.html
 *
 * @internal
 */
final class ContextRedactor
{
    /** Arrays and objects nested deeper than this are replaced whole. */
    private const int MAX_DEPTH = 32;

    /** As many as ContextNormalizer writes of one value. */
    private const int MAX_ITEMS = 10_000;

    /** The items the current fields may still have read. */
    private int $left = self::MAX_ITEMS;

    /**
     * What each object and each array held by a reference became, and the
     * number of items written for it. It holds the object or the reference
     * too, so that PHP does not give its id to another while the entry is
     * redacted.
     *
     * @var array<array-key, array{object, object|array<array-key, mixed>|string, int}>
     */
    private array $seen = [];

    public function __construct(
        private readonly SensitiveNames $names,
        private readonly string $marker,
        private readonly bool $insideObjects,
    ) {}

    /**
     * The context or the extra fields of the entry; each has its own items.
     * Where the other fields leave too few for the exception, it has as many
     * of its own, because a sampler and a formatter look for it.
     *
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed> $fields itself when nothing is redacted
     */
    public function fields(array $fields): array
    {
        $written = $this->withOwnItems($fields);

        return $this->left <= 0 && isset($fields['exception'])
            ? array_replace($written, $this->withOwnItems(['exception' => $fields['exception']]))
            : $written;
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed> $fields itself when nothing is redacted
     */
    private function withOwnItems(array $fields): array
    {
        $this->left = self::MAX_ITEMS;

        return $this->items($fields, 0);
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed> $fields itself when nothing is redacted
     */
    private function items(array $fields, int $depth): array
    {
        $fields = count($fields) > self::MAX_ITEMS ? ContextStart::ofArray($fields) : $fields;
        $changed = [];

        /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($fields as $key => $value) {
            --$this->left;

            if ($this->names->contains((string) $key)) {
                $written = $this->marker;
            } elseif (is_array($value)) {
                $written = $this->nested(value: $value, holder: ReflectionReference::fromArrayElement($fields, $key), depth: $depth);
            } elseif (is_object($value) && $this->opens($value)) {
                $written = $this->nested(value: $value, holder: $value, depth: $depth);
            } else {
                continue;
            }

            // An array with nothing to redact is still the same one, so this never compares two whole graphs.
            if ($written !== $value) {
                $changed[$key] = $written;
            }
        }

        // Never `$fields[$key] = …`: an element that is a PHP reference is the caller's variable, which that would change.
        return $changed === [] ? $fields : array_replace($fields, $changed);
    }

    /** The objects ContextNormalizer writes by their properties; the others have a text of their own, exceptions included. */
    private function opens(object $value): bool
    {
        return $this->insideObjects && !(
            $value instanceof DateTimeInterface
            || $value instanceof UnitEnum
            || $value instanceof Stringable
            || $value instanceof Closure
        );
    }

    /**
     * @param object|array<array-key, mixed> $value
     * @param object|null                    $holder the object, or the reference that holds the array, if any
     *
     * @return object|array<array-key, mixed>|string
     */
    private function nested(object|array $value, ?object $holder, int $depth): object|array|string
    {
        if ($depth >= self::MAX_DEPTH || $this->left <= 0) {
            return $this->marker;
        }

        return $holder === null ? $this->written($value, $depth + 1) : $this->once(value: $value, holder: $holder, depth: $depth + 1);
    }

    /**
     * Reads the value the first time and remembers what it became.
     *
     * @param object|array<array-key, mixed> $value
     *
     * @return object|array<array-key, mixed>|string
     */
    private function once(object|array $value, object $holder, int $depth): object|array|string
    {
        $id = is_array($value) && $holder instanceof ReflectionReference ? $holder->getId() : spl_object_id($holder);

        if (isset($this->seen[$id])) {
            [, $written, $items] = $this->seen[$id];
            $this->left -= $items;

            return $this->left < 0 ? $this->marker : $written;
        }

        // Found again below itself, the value is named: left as it is, it would carry its values out.
        $this->seen[$id] = [$holder, '[circular ' . (is_array($value) ? 'array' : $value::class) . ']', 0];
        $left = $this->left;
        $written = $this->written($value, $depth);
        // A value with nothing to redact is not copied, so finding it again costs nothing.
        $this->seen[$id] = [$holder, $written, $written === $value ? 0 : $left - $this->left];

        return $written;
    }

    /**
     * @param object|array<array-key, mixed> $value
     *
     * @return object|array<array-key, mixed>
     */
    private function written(object|array $value, int $depth): object|array
    {
        return is_array($value) ? $this->items($value, $depth) : $this->data($value, $depth) ?? $value;
    }

    /** @return array<array-key, mixed>|null the redacted data of the object, or null when there is nothing to redact */
    private function data(object $value, int $depth): ?array
    {
        [$fields, $fixed] = $value::class === stdClass::class ? [ContextStart::ofObject($value), []] : $this->declared($value);
        $written = $this->items($fields, $depth);

        // With more fields than that, the object is replaced by the ones read here: a sensitive name may be among the others.
        if ($written === $fields && array_diff_key($fixed, $fields) === [] && count($fields) <= self::MAX_ITEMS) {
            return null;
        }

        return ['__class' => $value::class] + array_replace($written, $fixed);
    }

    /** @return array{array<array-key, mixed>, array<array-key, string>} the public properties by name, and the texts that replace some of them */
    private function declared(object $value): array
    {
        $held = [];
        $replaced = [];

        foreach ((new ReflectionObject($value))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            [$held[], $replaced[]] = $this->read($property, $value);
        }

        return [array_replace([], ...$held), array_replace([], ...$replaced)];
    }

    /**
     * The property by its name: the value it holds, and the text that must
     * replace it when it is marked or cannot be read.
     *
     * @return array{array<string, mixed>, array<string, string>}
     */
    private function read(ReflectionProperty $property, object $holder): array
    {
        $name = $property->getName();

        try {
            if ($property->isStatic() || !$property->isInitialized($holder)) {
                return [[], []];
            }

            $marked = $property->getAttributes(SensitiveField::class);

            if ($marked === []) {
                return [[$name => $property->getValue($holder)], []];
            }

            $replacement = [$name => $marked[0]->newInstance()->replacement];

            return [$replacement, $replacement];
        } catch (Throwable) {
            // A property hook failed: what it holds is unknown, so it is redacted.
            return [[], [$name => $this->marker]];
        }
    }
}
