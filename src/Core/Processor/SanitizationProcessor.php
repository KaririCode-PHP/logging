<?php

declare(strict_types=1);

namespace KaririCode\Logging\Core\Processor;

use KaririCode\Logging\Contract\Processor;
use KaririCode\Logging\Core\Redaction\ContextRedactor;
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
 * only. Inside objects, ContextNormalizer redacts the built-in names and
 * the properties marked `#[SensitiveField]` (ADR-006, ADR-009). It does not
 * know `additionalFields`, so this processor looks for them there too: an
 * object that holds one, in a public property or deeper, is replaced by
 * its redacted public data, and so is one that refers back to itself; any
 * other stays an object. An array that holds itself through a PHP reference
 * is named "[circular array]" below itself. The arrays and objects of the
 * caller never change.
 *
 * Preconditions: `additionalFields` are compared the same way. Arrays and
 * objects nested deeper than 32 levels are replaced whole, and so are those
 * after the first 10,000 items of the context or of the extra fields, which
 * counts the elements and properties of every level. Of a longer array only
 * the first 10,003 items go on: a record has 10,000. An object with more than
 * 10,000 fields goes on as an array of as many at most, where this processor
 * reads objects. The exception of the entry always goes on, with 10,000 items
 * of its own.
 *
 * Thread-safety: immutable.
 *
 * Side effects: with `additionalFields`, reads the public properties of
 * objects, which may run property hooks.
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
 * References: ADR-006; OWASP ASVS 5.0 V16.2.5; CWE-532; CWE-770; LGPD art. 46.
 *
 * @see https://cwe.mitre.org/data/definitions/532.html
 *
 * @api
 */
final readonly class SanitizationProcessor implements Processor
{
    private SensitiveNames $sensitive;

    private bool $insideObjects;

    /** @param list<string> $additionalFields */
    public function __construct(
        array $additionalFields = [],
        private string $redactionMarker = '***',
    ) {
        $this->sensitive = new SensitiveNames($additionalFields);
        $this->insideObjects = $additionalFields !== [];
    }

    #[\Override]
    public function process(LogEntry $entry): LogEntry
    {
        $redactor = new ContextRedactor(names: $this->sensitive, marker: $this->redactionMarker, insideObjects: $this->insideObjects);
        $context = $redactor->fields($entry->context);
        $extra = $redactor->fields($entry->extra);

        if ($context === $entry->context && $extra === $entry->extra) {
            return $entry;
        }

        return $entry->withReplacedContext($context)->withReplacedExtra($extra);
    }
}
