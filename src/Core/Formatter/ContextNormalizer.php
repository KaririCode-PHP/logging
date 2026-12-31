<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

use BackedEnum;
use Closure;
use DateTimeInterface;
use KaririCode\Logging\Attribute\SensitiveField;
use KaririCode\Logging\Core\Redaction\SensitiveNames;
use KaririCode\Logging\Exception\ConfigurationException;
use ReflectionObject;
use ReflectionProperty;
use Stringable;
use Throwable;
use UnitEnum;

// ── Formatter: ContextNormalizer ─────────────────────────────────────
// Turns any context value into data a formatter can encode.
// ─────────────────────────────────────────────────────────────────────

/**
 * Turns context and extra values of any type into scalars, strings and
 * arrays that JSON and logfmt can encode: exceptions become class,
 * message, code, location, frames and previous exceptions; dates become
 * RFC 3339 strings; enums their value or name; Stringable objects their
 * text; other objects their public properties, with `#[SensitiveField]`
 * properties replaced by their marker (ADR-006) and those whose name
 * announces a secret by "***" (ADR-009), as is every such key of an array
 * inside an object, at any depth. The keys of an array outside an object
 * are SanitizationProcessor's to redact. An array with a class under
 * `__class`, which a processor or a buffer left in place of an object, is
 * written like that object (ADR-011). Strings are cut at
 * `maxStringLength`, nesting at `maxDepth`, and one value at 10,000 items:
 * array elements, properties, and the frames and causes of exceptions, at
 * all levels together. Cycles of objects are named instead of followed, and
 * INF and NaN become strings.
 *
 * Preconditions: `maxDepth` and `maxStringLength` are at least 1;
 * ConfigurationException otherwise.
 *
 * Thread-safety: immutable.
 *
 * Side effects: reads public properties, which may run property hooks.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Formatter\ContextNormalizer;
 *
 * $context = new ContextNormalizer()->normalize([
 *     'at' => new DateTimeImmutable('2026-11-28T00:00:00Z'),
 *     'error' => new RuntimeException('Card declined'),
 * ]);
 *
 * assert($context['at'] === '2026-11-28T00:00:00.000+00:00');
 * assert($context['error']['class'] === 'RuntimeException');
 * ```
 *
 * References: RFC 3339; RFC 8259; ADR-005, ADR-006, ADR-011.
 *
 * @see https://www.rfc-editor.org/rfc/rfc8259
 *
 * @api
 */
final readonly class ContextNormalizer
{
    /** Objects that refer to many others are written again on each path, so without it the depth allows output without practical end. */
    private const int MAX_ITEMS = 10_000;

    /** In place of the first item over the limit; the rest of its array or object is left out. */
    private const string CUT = '[max items reached]';

    private SensitiveNames $sensitive;

    public function __construct(
        public int $maxDepth = 9,
        public int $maxStringLength = 10_000,
    ) {
        if ($maxDepth < 1 || $maxStringLength < 1) {
            throw ConfigurationException::normalizerLimitBelowOne();
        }

        $this->sensitive = new SensitiveNames();
    }

    /**
     * The value as null, booleans, numbers, strings and arrays of them.
     *
     * @return null|bool|int|float|string|array<array-key, mixed>
     */
    public function normalize(mixed $value): bool|int|float|string|array|null
    {
        $visiting = [];
        $left = self::MAX_ITEMS;

        return $this->walk(value: $value, depth: 0, visiting: $visiting, left: $left);
    }

    /**
     * The value as normalize() writes it `$depth` levels below the top of a larger one.
     *
     * @internal EntryCopier reads the objects of an entry with it; an application calls normalize()
     *
     * @param int $left the items the larger value may still write; below 0 when some were left out
     *
     * @return null|bool|int|float|string|array<array-key, mixed>
     */
    public function normalizeWithin(mixed $value, int $depth, int &$left): bool|int|float|string|array|null
    {
        $visiting = [];

        return $this->walk(value: $value, depth: $depth, visiting: $visiting, left: $left);
    }

    /**
     * @param array<int, true> $visiting the objects on the current path, by spl_object_id()
     * @param int              $left     the items this value may still write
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

        // The data of an object that a processor or a buffer read: its class is no item and has no level, as in properties().
        if (isset($items['__class']) && is_string($items['__class']) && class_exists($items['__class'], autoload: false)) {
            $normalized['__class'] = $items['__class'];
            unset($items['__class']);
        }

        /** @var mixed $item Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($items as $key => $item) {
            if ($left-- <= 0) {
                $normalized[$key] = self::CUT;

                break;
            }

            $normalized[$key] = $insideObject && is_string($key) && $this->sensitive->contains($key)
                ? '***'
                : $this->walk(value: $item, depth: $depth + 1, visiting: $visiting, left: $left);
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
            $value instanceof Stringable => $this->truncate((string) $value),
            $value instanceof Closure => 'Closure',
            default => $this->properties(value: $value, depth: $depth, visiting: $visiting, left: $left),
        };
    }

    /**
     * @param array<int, true> $visiting
     *
     * @return array<string, mixed>|string
     */
    private function properties(object $value, int $depth, array &$visiting, int &$left): array|string
    {
        $id = spl_object_id($value);

        if (isset($visiting[$id])) {
            return '[circular ' . $value::class . ']';
        }

        $visiting[$id] = true;
        $fields = ['__class' => $value::class];

        foreach ((new ReflectionObject($value))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic() || !$property->isInitialized($value)) {
                continue;
            }

            if ($left-- <= 0) {
                $fields[$property->getName()] = self::CUT;

                break;
            }

            $fields[$property->getName()] = $this->replacement($property)
                ?? $this->walk(value: $property->getValue($value), depth: $depth + 1, visiting: $visiting, left: $left);
        }

        unset($visiting[$id]);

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

    private function truncate(string $text): string
    {
        return mb_strlen($text, 'UTF-8') <= $this->maxStringLength ? $text : mb_substr(string: $text, start: 0, length: $this->maxStringLength, encoding: 'UTF-8') . '...[truncated]';
    }
}
