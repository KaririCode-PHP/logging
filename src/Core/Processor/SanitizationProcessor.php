<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Core\Redaction\SensitiveNames;
use KaririCode\Logging\ValueObject\LogEntry;

// ── Processor: SanitizationProcessor ─────────────────────────────────
// Redacts context and extra values under sensitive key names.
// ─────────────────────────────────────────────────────────────────────

/**
 * Replaces with `redactionMarker` every context and extra value whose key
 * names a secret or personal data, at any depth of nested arrays. Keys are
 * compared without case and without separators, and a key matches when it
 * ends with a sensitive name: "password", "user_password", "X-Api-Key",
 * "client_secret" and "csrf_token" are redacted, "token_count" is not.
 * Names too short to match by ending (auth, pin, rg) match whole keys
 * only. Objects are left to ContextNormalizer, which redacts the
 * properties with a built-in sensitive name and those marked
 * `#[SensitiveField]` (ADR-006, ADR-009).
 *
 * Preconditions: `additionalFields` are compared the same way, but only
 * with array keys: a property of an object, or a key of an array that an
 * object holds, needs `#[SensitiveField]` on the property.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Logging\Core\Processor\SanitizationProcessor;
 * use KaririCode\Logging\Enum\LogLevel;
 * use KaririCode\Logging\ValueObject\LogEntry;
 *
 * $entry = new LogEntry(LogLevel::Info, 'Signed in', 'app',
 *     new DateTimeImmutable('2026-11-28T13:14:15.123+00:00'),
 *     ['user' => 'ana', 'password' => 's3cret', 'iban' => 'DE89370400440532013000']);
 *
 * $context = new SanitizationProcessor(['iban'])->process($entry)->context;
 *
 * assert($context === ['user' => 'ana', 'password' => '***', 'iban' => '***']);
 * ```
 *
 * References: ADR-006; OWASP ASVS 5.0 V16.2.5; CWE-532; LGPD art. 46.
 *
 * @see https://cwe.mitre.org/data/definitions/532.html
 *
 * @api
 */
final readonly class SanitizationProcessor implements Processor
{
    /** Nested arrays deeper than this are replaced whole, which also stops reference cycles. */
    private const int MAX_DEPTH = 32;

    private SensitiveNames $sensitive;

    /** @param list<string> $additionalFields */
    public function __construct(
        array $additionalFields = [],
        private string $redactionMarker = '***',
    ) {
        $this->sensitive = new SensitiveNames($additionalFields);
    }

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $context = $this->redact($entry->context, 0);
        $extra = $this->redact($entry->extra, 0);

        if ($context === $entry->context && $extra === $entry->extra) {
            return $entry;
        }

        return $entry->withReplacedContext($context)->withReplacedExtra($extra);
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<array-key, mixed>
     */
    private function redact(array $fields, int $depth): array
    {
        $redacted = $fields;

        /** @var mixed $value Psalm reports MixedAssignment for any mixed value, even one narrowed next (E-077) */
        foreach ($fields as $key => $value) {
            if ($this->sensitive->contains((string) $key) || ($depth >= self::MAX_DEPTH && is_array($value))) {
                $redacted[$key] = $this->redactionMarker;
            } elseif (is_array($value)) {
                $redacted[$key] = $this->redact($value, $depth + 1);
            }
        }

        return $redacted;
    }
}
