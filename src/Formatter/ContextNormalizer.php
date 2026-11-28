<?php

declare(strict_types=1);

namespace KaririCode\Logging\Formatter;

/**
 * Recursively normalizes log context values for safe serialization.
 *
 * Converts arbitrary PHP values into JSON-safe scalars and arrays.
 * Handles circular references, deep nesting, and non-serializable
 * objects (resources, closures, fibers).
 *
 * ## Normalization Rules
 *
 * | PHP Type        | Normalized To                          |
 * |-----------------|----------------------------------------|
 * | scalar / null   | Unchanged                              |
 * | array           | Recursively normalized                 |
 * | \Throwable      | Structured: class, message, code, file |
 * | \DateTimeInterface | ISO 8601 string                     |
 * | \Stringable     | (string) $value                        |
 * | \BackedEnum     | $value->value                          |
 * | \UnitEnum       | $value->name                           |
 * | object          | Class name + public properties          |
 * | resource        | "resource(type)"                       |
 * | Closure / Fiber | "Closure()" / "Fiber()"                |
 *
 * ## Depth Protection
 *
 * Recursion stops at the configured maxDepth (default: 9). Beyond that,
 * arrays/objects are replaced with "[max depth reached]".
 *
 * @package KaririCode\Logging\Formatter
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class ContextNormalizer
{
    private const int DEFAULT_MAX_DEPTH = 9;
    private const int DEFAULT_MAX_STRING_LENGTH = 10_000;

    public function __construct(
        private readonly int $maxDepth = self::DEFAULT_MAX_DEPTH,
        private readonly int $maxStringLength = self::DEFAULT_MAX_STRING_LENGTH,
    ) {
    }

    /**
     * Normalizes an arbitrary value for JSON-safe serialization.
     *
     * @param array<int, object> $objectRefs Circular reference tracker
     */
    public function normalize(mixed $value, int $depth = 0, array &$objectRefs = []): mixed
    {
        if ($depth > $this->maxDepth) {
            return '[max depth reached]';
        }

        if (null === $value || is_scalar($value)) {
            return $this->normalizeScalar($value);
        }

        if (is_array($value)) {
            return $this->normalizeArray($value, $depth, $objectRefs);
        }

        if ($value instanceof \Throwable) {
            return $this->normalizeThrowable($value, $depth, $objectRefs);
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::RFC3339_EXTENDED);
        }

        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \UnitEnum) {
            return $value->name;
        }

        if ($value instanceof \Stringable) {
            return $this->truncateString((string) $value);
        }

        if ($value instanceof \Closure) {
            return 'Closure()';
        }

        if ($value instanceof \Fiber) {
            return 'Fiber()';
        }

        if (is_object($value)) {
            return $this->normalizeObject($value, $depth, $objectRefs);
        }

        if (is_resource($value)) {
            return 'resource(' . get_resource_type($value) . ')';
        }

        return '[unknown type]';
    }

    // ── Scalar ────────────────────────────────────────────────────────

    private function normalizeScalar(null|bool|int|float|string $value): null|bool|int|float|string
    {
        if (is_float($value)) {
            if (is_infinite($value)) {
                return $value > 0 ? 'INF' : '-INF';
            }
            if (is_nan($value)) {
                return 'NaN';
            }
        }

        if (is_string($value)) {
            return $this->truncateString($value);
        }

        return $value;
    }

    // ── Array ─────────────────────────────────────────────────────────

    /**
     * @param array<mixed> $value
     * @param array<int, object> $objectRefs
     * @return array<mixed>
     */
    private function normalizeArray(array $value, int $depth, array &$objectRefs): array
    {
        $normalized = [];
        foreach ($value as $key => $item) {
            $normalized[$key] = $this->normalize($item, $depth + 1, $objectRefs);
        }

        return $normalized;
    }

    // ── Throwable ─────────────────────────────────────────────────────

    /**
     * @param array<int, object> $objectRefs
     * @return array<string, mixed>
     */
    private function normalizeThrowable(\Throwable $throwable, int $depth, array &$objectRefs): array
    {
        $result = [
            'class' => $throwable::class,
            'message' => $throwable->getMessage(),
            'code' => $throwable->getCode(),
            'file' => $throwable->getFile() . ':' . $throwable->getLine(),
        ];

        if ($depth < $this->maxDepth) {
            $result['trace'] = $this->normalizeStackTrace($throwable);
        }

        $previous = $throwable->getPrevious();
        if (null !== $previous && $depth < $this->maxDepth) {
            $result['previous'] = $this->normalizeThrowable($previous, $depth + 1, $objectRefs);
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function normalizeStackTrace(\Throwable $throwable): array
    {
        $frames = [];
        foreach ($throwable->getTrace() as $frame) {
            $entry = '';
            if (isset($frame['file'])) {
                $entry .= $frame['file'] . ':' . ($frame['line'] ?? '?');
            }
            if (isset($frame['class'])) {
                $entry .= ' ' . $frame['class'] . ($frame['type'] ?? '::') . ($frame['function'] ?? '');
            } elseif (isset($frame['function'])) {
                $entry .= ' ' . $frame['function'];
            }
            $frames[] = trim($entry);
        }

        return $frames;
    }

    // ── Object ────────────────────────────────────────────────────────

    /**
     * @param array<int, object> $objectRefs
     * @return array<string, mixed>
     */
    private function normalizeObject(object $value, int $depth, array &$objectRefs): array
    {
        $objectId = spl_object_id($value);

        foreach ($objectRefs as $refId => $ref) {
            if ($refId === $objectId) {
                return ['[circular: ' . $value::class . '#' . $objectId . ']'];
            }
        }

        $objectRefs[$objectId] = $value;

        $result = ['__class' => $value::class];

        try {
            $reflection = new \ReflectionClass($value);
            foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                if ($property->isInitialized($value)) {
                    $result[$property->getName()] = $this->normalize(
                        $property->getValue($value),
                        $depth + 1,
                        $objectRefs,
                    );
                }
            }
        } catch (\ReflectionException) {
            $result['__error'] = 'Cannot reflect object';
        }

        return $result;
    }

    // ── Helpers ───────────────────────────────────────────────────────

    private function truncateString(string $value): string
    {
        if (mb_strlen($value, 'UTF-8') <= $this->maxStringLength) {
            return $value;
        }

        return mb_substr($value, 0, $this->maxStringLength, 'UTF-8') . '...[truncated]';
    }
}
