<?php

declare(strict_types=1);

namespace KaririCode\Logging\Processor;

use KaririCode\Logging\Contract\LogEntry;
use KaririCode\Logging\Contract\Processor;

/**
 * Redacts sensitive PII fields from log entry context and extra data.
 *
 * Replaces values of configured field names with a redaction marker.
 * Operates recursively on nested arrays to catch deeply embedded PII.
 *
 * ## Default Sensitive Fields
 *
 * password, secret, token, api_key, authorization, credit_card,
 * ssn, cpf, cnpj, access_token, refresh_token
 *
 * ## Usage
 *
 * ```php
 * $processor = new SanitizationProcessor(
 *     additionalFields: ['phone', 'email'],
 *     redactionMarker: '***REDACTED***',
 * );
 * ```
 *
 * ## #[SensitiveField] Attribute
 *
 * The processor also respects the #[SensitiveField] attribute on context
 * objects when used with KaririCode ProcessorPipeline integration.
 *
 * @package KaririCode\Logging\Processor
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @since   4.0.0
 */
final class SanitizationProcessor implements Processor
{
    private const array DEFAULT_SENSITIVE_FIELDS = [
        'password',
        'secret',
        'token',
        'api_key',
        'authorization',
        'credit_card',
        'ssn',
        'cpf',
        'cnpj',
        'access_token',
        'refresh_token',
    ];

    /** @var array<string, true> */
    private readonly array $sensitiveFieldIndex;

    /** @param list<string> $additionalFields */
    public function __construct(
        array $additionalFields = [],
        private readonly string $redactionMarker = '***',
    ) {
        $allFields = [...self::DEFAULT_SENSITIVE_FIELDS, ...$additionalFields];
        $index = [];
        foreach ($allFields as $field) {
            $index[strtolower($field)] = true;
        }
        $this->sensitiveFieldIndex = $index;
    }

    public function process(LogEntry $entry): LogEntry
    {
        $context = $entry->getContext();
        $extra = $entry->getExtra();

        $sanitizedContext = [] !== $context ? $this->redactArray($context) : [];
        $sanitizedExtra = [] !== $extra ? $this->redactArray($extra) : [];

        if ($sanitizedContext === $context && $sanitizedExtra === $extra) {
            return $entry;
        }

        $result = $entry;

        if ($sanitizedContext !== $context) {
            // Rebuild with sanitized context via withContext on a clean base
            $result = new \KaririCode\Logging\ValueObject\LogEntry(
                level: $result->getLevel(),
                message: $result->getMessage(),
                channel: $result->getChannel(),
                context: $sanitizedContext,
                trace: $result->getTrace(),
                extra: $result->getExtra(),
                timestamp: $result->getTimestamp(),
            );
        }

        if ($sanitizedExtra !== $extra) {
            $result = new \KaririCode\Logging\ValueObject\LogEntry(
                level: $result->getLevel(),
                message: $result->getMessage(),
                channel: $result->getChannel(),
                context: $result->getContext(),
                trace: $result->getTrace(),
                extra: $sanitizedExtra,
                timestamp: $result->getTimestamp(),
            );
        }

        return $result;
    }

    // ── Redaction ─────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function redactArray(array $data): array
    {
        $redacted = [];
        foreach ($data as $key => $value) {
            if ($this->isSensitiveKey((string) $key)) {
                $redacted[$key] = $this->redactionMarker;
                continue;
            }

            $redacted[$key] = is_array($value)
                ? $this->redactArray($value)
                : $value;
        }

        return $redacted;
    }

    private function isSensitiveKey(string $key): bool
    {
        return isset($this->sensitiveFieldIndex[strtolower($key)]);
    }
}
