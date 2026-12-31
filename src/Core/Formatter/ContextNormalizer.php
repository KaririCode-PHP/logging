<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Formatter;

use KaririCode\Logging\Exception\ConfigurationException;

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
 * all levels together. Where these leave too few for the exception of an
 * entry, the value under `exception`, it has 10,000 of its own. Cycles of
 * objects are named instead of followed, and INF and NaN become strings.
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
    private ContextReader $reader;

    public function __construct(
        public int $maxDepth = 9,
        public int $maxStringLength = 10_000,
    ) {
        if ($maxDepth < 1 || $maxStringLength < 1) {
            throw ConfigurationException::normalizerLimitBelowOne();
        }

        $this->reader = new ContextReader($maxDepth, $maxStringLength);
    }

    /**
     * The value as null, booleans, numbers, strings and arrays of them.
     *
     * @return null|bool|int|float|string|array<array-key, mixed>
     */
    public function normalize(mixed $value): bool|int|float|string|array|null
    {
        return $this->reader->read($value);
    }
}
