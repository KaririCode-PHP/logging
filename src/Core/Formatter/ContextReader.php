<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

use BackedEnum;
use Closure;
use DateTimeInterface;
use KaririCode\Logging\Attribute\SensitiveField;
use KaririCode\Logging\Core\Redaction\ContextStart;
use KaririCode\Logging\Core\Redaction\SensitiveNames;
use ReflectionObject;
use ReflectionProperty;
use stdClass;
use Stringable;
use Throwable;
use UnitEnum;

// ── Formatter: ContextReader ─────────────────────────────────────────
// Reads one value as the data of a record, up to its limits.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads a value of any type as the data of a record, by the rules that
 * ContextNormalizer states. A formatter and a buffer read through this one
 * class, so with the same limits they count the same items and leave out
 * the same ones.
 *
 * With `deferred`, the record is written later, by a formatter that reads
 * the data again. An enum, a number or a text cannot change until then, so
 * it stays the value it is, also inside an object. An exception stays too,
 * so that a handler still finds it. A date is copied (ADR-011).
 *
 * An object can build a long text again at each place that refers to it.
 * With `whole`, such a text is kept whole while those of the value take no
 * more than 8 MB together, and is cut at `maxStringLength` otherwise.
 *
 * Preconditions: `maxDepth` and `maxStringLength` are at least 1.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads public properties, which may run property hooks.
 *
 * Example: `(new ContextReader(maxDepth: 9, maxStringLength: 10_000))->read([\INF])`
 * is `['INF']`.
 *
 * References: RFC 3339; RFC 8259; ADR-005, ADR-006, ADR-011; CWE-223, CWE-770.
 *
 * @see https://cwe.mitre.org/data/definitions/770.html
 *
 * @internal shared by ContextNormalizer and EntryCopier
 */
final readonly class ContextReader
{
    /** Objects that refer to many others are written again on each path, so without it the depth allows output without practical end. */
    private const int MAX_ITEMS = 10_000;

    /** In place of the first item over the limit; the rest of its array or object is left out. */
    private const string CUT = '[max items reached]';

    /** A text that is kept whole takes one of the items for each 800 bytes, so all of them together take 8 MB at most. */
    private const int BYTES_PER_ITEM = 800;

    private SensitiveNames $sensitive;

    public function __construct(
        private int $maxDepth,
        private int $maxStringLength,
        private bool $deferred = false,
        private bool $whole = false,
    ) {
        $this->sensitive = new SensitiveNames();
    }

    /** @return null|bool|int|float|string|array<array-key, mixed> */
    public function read(mixed $value): bool|int|float|string|array|null
    {
        $visiting = [];
        $left = self::MAX_ITEMS;

        if (!is_array($value)) {
            return $this->walk(value: $value, depth: 0, visiting: $visiting, left: $left);
        }

        // Straight to the items of an array: nearly every value is the context of an entry, and one call less is 0.8% of a log call.
        $data = $this->items(items: $value, depth: 0, visiting: $visiting, left: $left);

        return $left < 0 ? $this->withException($data, $value) : $data;
    }

    /**
     * @param array<array-key, mixed> $fields the context or the extra fields of an entry
     *
     * @return array{array<array-key, mixed>, bool} their data, and whether some items were left out
     */
    public function fields(array $fields): array
    {
        $visiting = [];
        $left = self::MAX_ITEMS;
        $data = $this->items(items: $fields, depth: 0, visiting: $visiting, left: $left);

        return $left < 0 ? [$this->withException($data, $fields), true] : [$data, false];
    }

    /**
     * What failed is in the record, however long the body is that a client sent: the exception has items of its own.
     * A field that is left out is still announced by the mark.
     *
     * @param array<array-key, mixed> $data   what was read of the fields before the limit
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed>
     */
    private function withException(array $data, array $fields): array
    {
        if (!isset($fields['exception'])) {
            return $data;
        }

        // Where the exception was the first item over the limit, the mark goes to the field after it.
        if (array_key_last($data) === 'exception') {
            $next = array_find_key($fields, static fn(mixed $field, int|string $name): bool => !array_key_exists($name, $data));
            $data += $next === null ? [] : [$next => self::CUT];
        }

        $visiting = [];
        $left = self::MAX_ITEMS;

        return array_replace($data, $this->items(items: ['exception' => $fields['exception']], depth: 0, visiting: $visiting, left: $left));
    }

    /**
     * @param array<int, true> $visiting the objects on the current path, by spl_object_id()
     * @param int              $left     the items this value may still write; below 0 when some were left out
     *
     * @return null|bool|int|float|string|array<array-key, mixed>
     */
    private function walk(mixed $value, int $depth, array &$visiting, int &$left): bool|int|float|string|array|null
    {
        if ($depth > $this->maxDepth) {
            return '[max depth reached]';
        }

        if ($value === null || is_scalar($value)) {
            return $this->scalar($value);
        }

        if (is_array($value)) {
            return $this->items(items: $value, depth: $depth, visiting: $visiting, left: $left);
        }

        if (is_object($value)) {
            return $this->object(value: $value, depth: $depth, visiting: $visiting, left: $left);
        }

        return is_resource($value) ? 'resource(' . get_resource_type($value) . ')' : '[' . get_debug_type($value) . ']';
    }

    /**
     * The value itself when nothing can change what is written of it, and its data otherwise.
     *
     * @param array<int, true> $visiting
     *
     * @return null|bool|int|float|string|array<array-key, mixed>|DateTimeInterface|Throwable|UnitEnum
     */
    private function held(mixed $value, int $depth, array &$visiting, int &$left): bool|int|float|string|array|DateTimeInterface|Throwable|UnitEnum|null
    {
        return match (true) {
            $value === null, is_scalar($value), $value instanceof Throwable, $value instanceof UnitEnum => $value,
            $value instanceof DateTimeInterface => clone $value,
            default => $this->walk(value: $value, depth: $depth, visiting: $visiting, left: $left),
        };
    }

    private function scalar(bool|int|float|string|null $value): bool|int|float|string|null
    {
        if (is_string($value)) {
            return $this->truncate($value);
        }

        if (is_float($value) && !is_finite($value)) {
            return is_nan($value) ? 'NaN' : ($value === \INF ? 'INF' : '-INF');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $items
     * @param array<int, true>        $visiting
     *
     * @return array<array-key, mixed>
     */
    private function items(array $items, int $depth, array &$visiting, int &$left): array
    {
        $normalized = [];
        // $visiting holds the objects on the path: inside one, no processor may have seen the keys.
        $insideObject = $visiting !== [];
        $deferred = $this->deferred;

        // The data of an object that a processor or a buffer read: its class is no item and has no level, as in properties().
        if (isset($items['__class']) && is_string($items['__class']) && class_exists($items['__class'], autoload: false)) {
            $normalized['__class'] = $items['__class'];
            // Cut first: unset() alone would copy an array of any length.
            $items = ContextStart::ofArray($items);
            unset($items['__class']);
        }

        /** @var mixed $item Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($items as $key => $item) {
            if ($left-- <= 0) {
                $normalized[$key] = self::CUT;

                break;
            }

            if ($insideObject && is_string($key) && $this->sensitive->contains($key)) {
                $normalized[$key] = '***';
            } elseif ($deferred) {
                $normalized[$key] = $this->held(value: $item, depth: $depth + 1, visiting: $visiting, left: $left);
            } else {
                $normalized[$key] = $this->walk(value: $item, depth: $depth + 1, visiting: $visiting, left: $left);
            }
        }

        return $normalized;
    }

    /**
     * @param array<int, true> $visiting
     *
     * @return array<array-key, mixed>|int|string
     */
    private function object(object $value, int $depth, array &$visiting, int &$left): array|int|string
    {
        return match (true) {
            $value instanceof Throwable => $this->throwable(throwable: $value, depth: $depth, left: $left),
            $value instanceof DateTimeInterface => $value->format(DateTimeInterface::RFC3339_EXTENDED),
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof Stringable => $this->text((string) $value, $left),
            $value instanceof Closure => 'Closure',
            default => $this->properties(value: $value, depth: $depth, visiting: $visiting, left: $left),
        };
    }

    /**
     * @param array<int, true> $visiting
     *
     * @return array<array-key, mixed>|string
     */
    private function properties(object $value, int $depth, array &$visiting, int &$left): array|string
    {
        $id = spl_object_id($value);

        if (isset($visiting[$id])) {
            return '[circular ' . $value::class . ']';
        }

        $visiting[$id] = true;
        $fields = $value::class === stdClass::class
            ? $this->decoded(value: $value, depth: $depth, visiting: $visiting, left: $left)
            : $this->declared(value: $value, depth: $depth, visiting: $visiting, left: $left);
        unset($visiting[$id]);

        return $fields;
    }

    /**
     * What json_decode() or a cast made: nothing in it is declared, and it has as many fields as a client sent.
     *
     * @param array<int, true> $visiting
     *
     * @return array<array-key, mixed>
     */
    private function decoded(stdClass $value, int $depth, array &$visiting, int &$left): array
    {
        $fields = ['__class' => stdClass::class];

        /** @var mixed $field Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach (ContextStart::ofObject($value) as $name => $field) {
            if ($left-- <= 0) {
                $fields[$name] = self::CUT;

                break;
            }

            $fields[$name] = match (true) {
                $this->sensitive->contains((string) $name) => '***',
                $this->deferred => $this->held(value: $field, depth: $depth + 1, visiting: $visiting, left: $left),
                default => $this->walk(value: $field, depth: $depth + 1, visiting: $visiting, left: $left),
            };
        }

        return $fields;
    }

    /**
     * @param array<int, true> $visiting
     *
     * @return array<string, mixed>
     */
    private function declared(object $value, int $depth, array &$visiting, int &$left): array
    {
        $fields = ['__class' => $value::class];

        foreach ((new ReflectionObject($value))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || !$property->isInitialized($value)) {
                continue;
            }

            if ($left-- <= 0) {
                $fields[$property->getName()] = self::CUT;

                break;
            }

            $fields[$property->getName()] = $this->replacement($property) ?? ($this->deferred
                ? $this->held(value: $property->getValue($value), depth: $depth + 1, visiting: $visiting, left: $left)
                : $this->walk(value: $property->getValue($value), depth: $depth + 1, visiting: $visiting, left: $left));
        }

        return $fields;
    }

    /** What is written instead of the property, or null when its value is. */
    private function replacement(ReflectionProperty $property): ?string
    {
        $marked = $property->getAttributes(SensitiveField::class);

        if ($marked !== []) {
            return $marked[0]->newInstance()->replacement;
        }

        return $this->sensitive->contains($property->getName()) ? '***' : null;
    }

    /** @return array<string, mixed> */
    private function throwable(Throwable $throwable, int $depth, int &$left): array
    {
        $fields = [
            'class' => $throwable::class,
            'message' => $this->truncate($throwable->getMessage()),
            'code' => $throwable->getCode(),
            'file' => $throwable->getFile() . ':' . $throwable->getLine(),
        ];

        if ($depth < $this->maxDepth) {
            $fields['trace'] = self::frames($throwable, $left);
            $previous = $throwable->getPrevious();

            if ($previous !== null) {
                $fields['previous'] = $left-- <= 0 ? self::CUT : $this->throwable(throwable: $previous, depth: $depth + 1, left: $left);
            }
        }

        return $fields;
    }

    /** @return list<string> "file:line Class->method" per frame */
    private static function frames(Throwable $throwable, int &$left): array
    {
        $frames = [];

        foreach ($throwable->getTrace() as $frame) {
            if ($left-- <= 0) {
                $frames[] = self::CUT;

                break;
            }

            $frames[] = StackFrame::describe($frame);
        }

        return $frames;
    }

    /** What is written, or held, of the text that an object gave. */
    private function text(string $text, int &$left): string
    {
        $items = $this->whole ? intdiv(strlen($text), self::BYTES_PER_ITEM) : PHP_INT_MAX;

        if ($items > $left) {
            return $this->truncate($text);
        }

        $left -= $items;

        return $text;
    }

    private function truncate(string $text): string
    {
        return mb_strlen($text, 'UTF-8') <= $this->maxStringLength ? $text : mb_substr(string: $text, start: 0, length: $this->maxStringLength, encoding: 'UTF-8') . '...[truncated]';
    }
}
