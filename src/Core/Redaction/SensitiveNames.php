<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Redaction;

// ── Redaction: SensitiveNames ────────────────────────────────────────
// Tells whether a field name announces a secret or personal data.
// ─────────────────────────────────────────────────────────────────────

/**
 * The one list of names that announce a secret or personal data, for the
 * keys of the context (SanitizationProcessor) and the objects in it, with
 * the arrays they hold (ContextNormalizer). Names are compared without case and
 * without separators, and one matches when it ends with a sensitive name:
 * "user_password" and "X-Api-Key" do, "token_count" does not. Names too
 * short to match by ending (auth, pin, rg) match whole ones only.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example: `(new SensitiveNames(['iban']))->contains('customer_iban')` is true.
 *
 * References: ADR-006, ADR-009; OWASP ASVS 5.0 V16.2.5; CWE-532.
 *
 * @see https://cwe.mitre.org/data/definitions/532.html
 *
 * @internal
 */
final readonly class SensitiveNames
{
    /** Matched at the end of a name without case and separators: "api_key" and "X-Api-Key" both end with "apikey". */
    private const array ENDINGS = [
        'password', 'passwd', 'pwd', 'passphrase', 'secret', 'token', 'apikey', 'authorization', 'cookie',
        'sessionid', 'privatekey', 'credential', 'credentials', 'creditcard', 'cardnumber', 'cvv', 'ssn',
        'cpf', 'cnpj',
    ];

    /** Too short to match at the end of a name ("org" ends with "rg"): matched whole. */
    private const array WHOLE = ['auth', 'pin', 'rg'];

    /** @var array<array-key, non-empty-list<string>> the endings by their last character, so that a name is compared with few of them */
    private array $endings;

    /** @param list<string> $additional compared by their ending too */
    public function __construct(array $additional = [])
    {
        $endings = [];

        foreach ([...self::ENDINGS, ...$additional] as $name) {
            $ending = self::normalized($name);

            if ($ending !== '') {
                $endings[$ending[-1]][] = $ending;
            }
        }

        $this->endings = $endings;
    }

    public function contains(string $name): bool
    {
        $normalized = self::normalized($name);

        if (in_array(needle: $normalized, haystack: self::WHOLE, strict: true)) {
            return true;
        }

        foreach ($this->endings[substr($normalized, -1)] ?? [] as $ending) {
            if (str_ends_with($normalized, $ending)) {
                return true;
            }
        }

        return false;
    }

    private static function normalized(string $name): string
    {
        return strtolower((string) preg_replace(pattern: '/[^A-Za-z0-9]/', replacement: '', subject: $name));
    }
}
