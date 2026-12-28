<?php

declare(strict_types=1);

namespace KaririCode\Logging\Attribute;

use Attribute;

// ── Attribute: SensitiveField ────────────────────────────────────────
// Keeps a public property's value out of every log record.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks a public property whose value must never reach a log record: when
 * the context normalizer writes an object, it writes `replacement` in
 * place of the value of every property that carries this attribute. It
 * complements SanitizationProcessor, which redacts by key name (ADR-006).
 *
 * Preconditions: placed on properties; only public properties are ever
 * written, so it matters on those.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Attribute\SensitiveField;
 * use KaririCode\Logging\Core\Formatter\ContextNormalizer;
 *
 * final class Customer
 * {
 *     public function __construct(
 *         public string $name,
 *         #[SensitiveField] public string $taxId,
 *     ) {}
 * }
 *
 * $written = new ContextNormalizer()->normalize(new Customer('Ana', '123.456.789-09'));
 *
 * assert($written['name'] === 'Ana' && $written['taxId'] === '***');
 * ```
 *
 * References: ADR-006; OWASP ASVS 5.0 V16.2.5; CWE-532.
 *
 * @see https://cwe.mitre.org/data/definitions/532.html
 *
 * @api
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class SensitiveField
{
    public function __construct(
        public string $replacement = '***',
    ) {}
}
