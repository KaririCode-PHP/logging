<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use KaririCode\Logging\Contract\Processor;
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
 * only. Objects are left to ContextNormalizer, which redacts properties
 * marked `#[SensitiveField]` (ADR-006).
 *
 * Preconditions: none; `additionalFields` are compared the same way.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $entry = (new SanitizationProcessor(['iban']))->process($entry);
 *     // ['user' => 'ana', 'password' => '***', 'payment' => ['iban' => '***']]
 *
 * References: ADR-006; OWASP ASVS 5.0 V16.2.5; CWE-532; LGPD art. 46.
 *
 * @see https://cwe.mitre.org/data/definitions/532.html
 *
 * @api
 */
final readonly class SanitizationProcessor implements Processor
{
    /** Matched at the end of a key without case and separators: "api_key" and "X-Api-Key" both end with "apikey". */
    private const array SENSITIVE = [
        'password', 'passwd', 'pwd', 'passphrase', 'secret', 'token', 'apikey', 'authorization', 'cookie',
        'sessionid', 'privatekey', 'credential', 'credentials', 'creditcard', 'cardnumber', 'cvv', 'ssn',
        'cpf', 'cnpj',
    ];

    /** Too short to match at the end of a key ("org" ends with "rg"): matched whole. */
    private const array SENSITIVE_WHOLE = ['auth', 'pin', 'rg'];

    /** Nested arrays deeper than this are replaced whole, which also stops reference cycles. */
    private const int MAX_DEPTH = 32;

    /** @var array<int, string> */
    private array $sensitive;

    /** @param list<string> $additionalFields */
    public function __construct(
        array $additionalFields = [],
        private string $redactionMarker = '***',
    ) {
        $names = array_map(self::normalized(...), [...self::SENSITIVE, ...$additionalFields]);
        $this->sensitive = array_filter($names, static fn(string $name): bool => $name !== '');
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
            if ($this->isSensitive((string) $key) || ($depth >= self::MAX_DEPTH && is_array($value))) {
                $redacted[$key] = $this->redactionMarker;
            } elseif (is_array($value)) {
                $redacted[$key] = $this->redact($value, $depth + 1);
            }
        }

        return $redacted;
    }

    private function isSensitive(string $key): bool
    {
        $name = self::normalized($key);

        if (in_array(needle: $name, haystack: self::SENSITIVE_WHOLE, strict: true)) {
            return true;
        }

        foreach ($this->sensitive as $sensitive) {
            if (str_ends_with($name, $sensitive)) {
                return true;
            }
        }

        return false;
    }

    private static function normalized(string $key): string
    {
        return strtolower((string) preg_replace(pattern: '/[^A-Za-z0-9]/', replacement: '', subject: $key));
    }
}
