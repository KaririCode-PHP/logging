<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Redaction;

use Closure;
use DateTimeInterface;
use KaririCode\Logging\Attribute\SensitiveField;
use ReflectionObject;
use ReflectionProperty;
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
 * cycle found again elsewhere keeps the data written the first time. The
 * fields and the objects of the caller are never changed.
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
 * References: ADR-006, ADR-009; OWASP ASVS 5.0 V16.2.5; CWE-532.
 *
 * @see https://cwe.mitre.org/data/definitions/532.html
 *
 * @internal
 */
final class ContextRedactor
{
    /** Arrays and objects nested deeper than this are replaced whole, which also stops reference cycles. */
    private const int MAX_DEPTH = 32;

    /**
     * What each object became, by spl_object_id(). It holds the object too, so
     * that PHP does not give its id to another while the entry is redacted.
     *
     * @var array<int, array{object, object|array<array-key, mixed>|string}>
     */
    private array $seen = [];

    public function __construct(
        private readonly SensitiveNames $names,
        private readonly string $marker,
        private readonly bool $insideObjects,
    ) {}

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed> $fields itself when nothing is redacted
     */
    public function fields(array $fields, int $depth = 0): array
    {
        // Built key by key: a copy of $fields would share its PHP references with the caller, and a marker written there would reach the caller's variable.
        $redacted = [];
        $changed = false;

        /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($fields as $key => $value) {
            if ($this->names->contains((string) $key)) {
                $redacted[$key] = $this->marker;
                $changed = true;

                continue;
            }

            $redacted[$key] = $value;

            if (is_array($value) || (is_object($value) && $this->opens($value))) {
                $redacted[$key] = $this->nested($value, $depth);
                $changed = $changed || $redacted[$key] !== $value;
            }
        }

        return $changed ? $redacted : $fields;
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
     *
     * @return object|array<array-key, mixed>|string
     */
    private function nested(object|array $value, int $depth): object|array|string
    {
        if ($depth >= self::MAX_DEPTH) {
            return $this->marker;
        }

        return is_array($value) ? $this->fields($value, $depth + 1) : $this->object($value, $depth + 1);
    }

    /** @return object|array<array-key, mixed>|string */
    private function object(object $value, int $depth): object|array|string
    {
        $id = spl_object_id($value);

        if (!isset($this->seen[$id])) {
            // Found again below itself, the object is named: left as it is, it would carry its values out.
            $this->seen[$id] = [$value, '[circular ' . $value::class . ']'];
            $this->seen[$id] = [$value, $this->data($value, $depth) ?? $value];
        }

        return $this->seen[$id][1];
    }

    /** @return array<array-key, mixed>|null the redacted data of the object, or null when there is nothing to redact */
    private function data(object $value, int $depth): ?array
    {
        $held = [];
        $replaced = [];

        foreach ((new ReflectionObject($value))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            [$held[], $replaced[]] = $this->read($property, $value);
        }

        $fields = array_replace([], ...$held);
        $fixed = array_replace([], ...$replaced);
        $written = $this->fields($fields, $depth);

        if ($written === $fields && array_diff_key($fixed, $fields) === []) {
            return null;
        }

        return ['__class' => $value::class] + array_replace($written, $fixed);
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
